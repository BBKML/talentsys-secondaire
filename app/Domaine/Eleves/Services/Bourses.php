<?php

namespace App\Domaine\Eleves\Services;

use App\Domaine\Communication\Notifications\NotificationInterne;
use App\Domaine\Communication\Services\Destinataires;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Enums\TypeBourse;
use App\Domaine\Eleves\Modeles\Bourse;
use App\Domaine\Eleves\Modeles\BourseEtablissement;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Finances\Enums\EtatObligation;
use App\Domaine\Finances\Enums\ModeRemise;
use App\Domaine\Finances\Enums\NatureFrais;
use App\Domaine\Finances\Enums\StatutRemise;
use App\Domaine\Finances\Enums\TypeRemise;
use App\Domaine\Finances\Modeles\Obligation;
use App\Domaine\Finances\Modeles\Remise;
use App\Domaine\Finances\Services\Remises;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Support\Classeur;
use App\Domaine\Socle\Support\Montant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Registre des bourses par année (ELV-16). RG-ELV-11 : une bourse de l'État est versée à la
 * famille et ne change pas les frais dus ; une bourse de l'établissement est une remise sur la
 * scolarité (FIN-05). Depuis le 25/12/2026, la direction crée les bourses de l'établissement
 * (nom et montant, ou pourcentage) ; attribuée à un élève, la remise s'applique tout de suite.
 */
final class Bourses
{
    public function __construct(
        private readonly Remises $remises,
        private readonly EntiteCourante $entiteCourante,
    ) {}

    /**
     * Filtre « type » : un type de bourse (etat_entiere…), « etablissement » pour toutes les bourses
     * de l'établissement, ou « etablissement:12 » pour une seule d'entre elles.
     *
     * @param  array{type?: ?string, classe?: ?int, dossier?: ?string}  $filtres
     * @return Collection<int, Bourse>
     */
    public function liste(AnneeScolaire $annee, array $filtres = []): Collection
    {
        $type = (string) ($filtres['type'] ?? '');
        $bourseEtablissement = str_starts_with($type, 'etablissement:') ? (int) substr($type, 14) : null;

        return Bourse::query()->with(['inscription.eleve', 'inscription.classe', 'remise', 'bourseEtablissement'])->enVigueur()
            ->where('annee_scolaire_id', $annee->id)
            ->when($bourseEtablissement !== null, fn ($q) => $q->where('bourse_etablissement_id', $bourseEtablissement))
            ->when($bourseEtablissement === null && $type !== '', fn ($q) => $q->where('type', $type))
            ->when($filtres['classe'] ?? null, fn ($q, $classe) => $q->whereHas('inscription', fn ($i) => $i->where('classe_id', $classe)))
            ->when(($filtres['dossier'] ?? null) === 'incomplet', fn ($q) => $q->where('dossier_complet', false))
            ->get()
            ->sortBy(fn (Bourse $b) => [$b->inscription->classe->nom, mb_strtoupper($b->inscription->eleve->nom.' '.$b->inscription->eleve->prenoms)])->values();
    }

    /** @return Collection<int, Bourse> bourses en vigueur d'une inscription */
    public function de(Inscription $inscription): Collection
    {
        return Bourse::query()->with('bourseEtablissement')->enVigueur()->where('inscription_id', $inscription->id)->orderBy('id')->get();
    }

    /**
     * Remises de l'année accordées hors du registre, depuis la fiche élève, avant les bourses de
     * l'établissement (fratrie, enfant du personnel, remise exceptionnelle…) : montrées sous le
     * registre pour que toutes les remises de l'année restent visibles au même endroit.
     *
     * @return Collection<int, Remise>
     */
    public function remisesHorsRegistre(AnneeScolaire $annee): Collection
    {
        return Remise::query()->with(['obligation.inscription.eleve', 'obligation.inscription.classe'])
            ->whereIn('statut', [StatutRemise::Validee, StatutRemise::Demandee])
            ->whereNotIn('id', Bourse::query()->whereNotNull('remise_id')->select('remise_id'))
            ->whereHas('obligation', fn ($o) => $o->whereHas('inscription', fn ($i) => $i->where('annee_scolaire_id', $annee->id)))
            ->orderBy('id')->get();
    }

    /**
     * Bourses de l'établissement : les actives d'abord, par nom.
     *
     * @return Collection<int, BourseEtablissement>
     */
    public function boursesEtablissement(bool $activesSeulement = false): Collection
    {
        return BourseEtablissement::query()
            ->when($activesSeulement, fn ($q) => $q->where('actif', true))
            ->orderByDesc('actif')->orderBy('libelle')->get();
    }

    /**
     * Crée ou modifie une bourse de l'établissement (réservé à la direction). Les bourses déjà
     * attribuées gardent leur montant.
     *
     * @param  array<string, mixed>  $donnees  libelle, mode (montant|pourcentage), montant, pourcentage, actif
     */
    public function enregistrerBourseEtablissement(?BourseEtablissement $bourse, array $donnees, User $auteur): BourseEtablissement
    {
        if (! $auteur->can('bourses.parametrer')) {
            throw new RegleMetierException('Votre rôle ne permet pas de créer les bourses de l’établissement : demandez à la direction.');
        }
        $libelle = trim((string) preg_replace('/\s+/u', ' ', (string) ($donnees['libelle'] ?? '')));
        if (mb_strlen($libelle) < 3) {
            throw new RegleMetierException('Donnez un nom à la bourse, par exemple « Bourse sociale ».');
        }
        if (mb_strlen($libelle) > 100) {
            throw new RegleMetierException('Le nom de la bourse tient en 100 caractères.');
        }
        $mode = ModeRemise::tryFrom((string) ($donnees['mode'] ?? '')) ?? throw new RegleMetierException('Choisissez : un montant en francs ou un pourcentage de la scolarité.');
        $montant = null;
        $pourcentage = null;
        if ($mode === ModeRemise::Montant) {
            $montant = Montant::lire($donnees['montant'] ?? null);
            if ($montant === null || $montant <= 0) {
                throw new RegleMetierException('Indiquez le montant de la bourse, en francs CFA, par exemple 25 000.');
            }
        } else {
            $saisie = trim(str_replace([',', '%', ' '], ['.', '', ''], (string) ($donnees['pourcentage'] ?? '')));
            if (! is_numeric($saisie) || (float) $saisie <= 0 || (float) $saisie > 100) {
                throw new RegleMetierException('Indiquez le pourcentage de la scolarité retiré, entre 1 et 100.');
            }
            $pourcentage = number_format((float) $saisie, 2, '.', '');
        }
        $existe = BourseEtablissement::query()->when($bourse, fn ($q) => $q->whereKeyNot($bourse->id))->get()
            ->first(fn (BourseEtablissement $b) => mb_strtolower($b->libelle) === mb_strtolower($libelle));
        if ($existe !== null) {
            throw new RegleMetierException("Une bourse s’appelle déjà « {$existe->libelle} » : modifiez-la plutôt.");
        }

        $valeurs = ['libelle' => $libelle, 'mode' => $mode, 'montant' => $montant, 'pourcentage' => $pourcentage, 'actif' => (bool) ($donnees['actif'] ?? true)];
        if ($bourse !== null) {
            $bourse->update($valeurs);

            return $bourse;
        }

        return BourseEtablissement::query()->create($valeurs + ['entite_id' => $this->entiteCourante->pourSaisie(), 'creee_par' => $auteur->id]);
    }

    /**
     * Attribue une bourse à un élève. Bourse de l'établissement : « type » = etablissement et
     * « bourse_etablissement_id » ; sa remise s'applique tout de suite sur la scolarité.
     *
     * @param  array<string, mixed>  $donnees  type, bourse_etablissement_id, organisme, montant, dossier_complet, versement_attendu_le
     */
    public function enregistrer(Inscription $inscription, array $donnees, User $auteur): Bourse
    {
        if (! $auteur->can('bourses.gerer')) {
            throw new RegleMetierException('Votre rôle ne permet pas de tenir le registre des bourses.');
        }
        $inscription->loadMissing(['anneeScolaire', 'eleve']);
        $inscription->anneeScolaire->exigerModifiable();
        if ($inscription->etat !== EtatInscription::Active) {
            throw new RegleMetierException("{$inscription->eleve->prenoms} a quitté l’établissement : aucune bourse à enregistrer.");
        }
        $type = TypeBourse::tryFrom((string) ($donnees['type'] ?? '')) ?? throw new RegleMetierException('Choisissez la bourse.');
        if ($type->estRemise()) {
            return $this->attribuerBourseEtablissement($inscription, $donnees, $auteur);
        }
        $montant = Montant::lire($donnees['montant'] ?? null);
        if ($montant === null || $montant <= 0) {
            throw new RegleMetierException('Indiquez le montant annuel de la bourse, en francs CFA.');
        }
        $organisme = trim((string) ($donnees['organisme'] ?? '')) ?: null;
        if ($type === TypeBourse::Autre && $organisme === null) {
            throw new RegleMetierException('Indiquez l’organisme qui attribue la bourse.');
        }
        $attendu = $this->date($donnees['versement_attendu_le'] ?? null);
        if (Bourse::query()->enVigueur()->where('inscription_id', $inscription->id)->where('type', $type)->exists()) {
            throw new RegleMetierException("{$inscription->eleve->prenoms} a déjà une {$type->libelle()} cette année : corrigez-la plutôt.");
        }

        return Bourse::query()->create([
            'entite_id' => $inscription->entite_id, 'annee_scolaire_id' => $inscription->annee_scolaire_id, 'inscription_id' => $inscription->id,
            'type' => $type, 'organisme' => $organisme === null ? null : mb_substr($organisme, 0, 150), 'montant' => $montant,
            'dossier_complet' => (bool) ($donnees['dossier_complet'] ?? false), 'versement_attendu_le' => $attendu?->toDateString(),
            'saisie_par' => $auteur->id,
        ]);
    }

    /**
     * Bourse de l'établissement attribuée à un élève : son montant (ou son pourcentage de la
     * scolarité) devient une remise appliquée tout de suite. Plusieurs bourses différentes se
     * cumulent, jamais deux fois la même la même année.
     *
     * @param  array<string, mixed>  $donnees
     */
    private function attribuerBourseEtablissement(Inscription $inscription, array $donnees, User $auteur): Bourse
    {
        if (! $auteur->can('remises.demander')) {
            throw new RegleMetierException('Une bourse de l’établissement réduit la scolarité : elle est attribuée par la comptabilité.');
        }
        $bourse = BourseEtablissement::query()->where('actif', true)->find((int) ($donnees['bourse_etablissement_id'] ?? 0))
            ?? throw new RegleMetierException('Choisissez une des bourses de l’établissement.');
        if (Bourse::query()->enVigueur()->where('inscription_id', $inscription->id)->where('bourse_etablissement_id', $bourse->id)->exists()) {
            throw new RegleMetierException("{$inscription->eleve->prenoms} a déjà la bourse « {$bourse->libelle} » cette année.");
        }
        $obligation = Obligation::query()->where('inscription_id', $inscription->id)->where('etat', EtatObligation::Active)
            ->whereHas('typeFrais', fn ($q) => $q->where('nature', NatureFrais::Scolarite))->first()
            ?? throw new RegleMetierException('Aucun frais de scolarité dû pour cet élève : la bourse n’a rien à réduire.');

        $attribuee = DB::transaction(function () use ($inscription, $donnees, $auteur, $bourse, $obligation) {
            $remise = $this->remises->demander(
                $obligation, TypeRemise::Bourse, $bourse->mode,
                $bourse->mode === ModeRemise::Pourcentage ? (string) $bourse->pourcentage : (string) $bourse->montant,
                $bourse->libelle, $auteur,
            );

            return Bourse::query()->create([
                'entite_id' => $inscription->entite_id, 'annee_scolaire_id' => $inscription->annee_scolaire_id, 'inscription_id' => $inscription->id,
                'type' => TypeBourse::Etablissement, 'montant' => $remise->montant,
                'dossier_complet' => (bool) ($donnees['dossier_complet'] ?? false),
                'remise_id' => $remise->id, 'bourse_etablissement_id' => $bourse->id, 'saisie_par' => $auteur->id,
            ]);
        });
        $this->prevenirDirection($attribuee, $auteur, true);

        return $attribuee;
    }

    /**
     * Audit A-05 du 26/12/2026 : la remise d'une bourse s'applique sans validation (décision du client du
     * 25/12/2026) ; la direction, qui fixe les bourses, est prévenue de chaque attribution et de chaque
     * retrait (cloche), pour garder un second regard sur ce qui réduit la scolarité.
     */
    private function prevenirDirection(Bourse $bourse, User $auteur, bool $attribuee): void
    {
        $bourse->loadMissing(['inscription.eleve', 'inscription.classe', 'bourseEtablissement']);
        $inscription = $bourse->inscription;
        $eleve = $inscription->eleve->nomComplet().' ('.$inscription->classe->nom.')';
        $notification = new NotificationInterne(
            $attribuee ? 'Bourse attribuée' : 'Bourse retirée',
            $attribuee
                ? $auteur->nomComplet().' a attribué « '.$bourse->libelle().' » à '.$eleve.' : '.Montant::formater($bourse->montant).' de moins sur la scolarité.'
                : $auteur->nomComplet().' a retiré « '.$bourse->libelle().' » à '.$eleve.' : '.Montant::formater($bourse->montant).' de nouveau dus sur la scolarité.',
            'bourses',
            'info',
        );
        app(Destinataires::class)->avecPermission('bourses.parametrer', (int) $bourse->entite_id, $auteur)
            ->each(fn (User $compte) => $compte->notify($notification));
    }

    /**
     * Suivi du dossier et du versement : dossier complet, date attendue, montant et date de réception.
     *
     * @param  array<string, mixed>  $donnees
     */
    public function suivre(Bourse $bourse, array $donnees, User $auteur): void
    {
        if (! $auteur->can('bourses.gerer')) {
            throw new RegleMetierException('Votre rôle ne permet pas de tenir le registre des bourses.');
        }
        if ($bourse->annulee_le !== null) {
            throw new RegleMetierException('Cette bourse est annulée.');
        }
        $saisieRecu = trim((string) ($donnees['montant_recu'] ?? ''));
        $recu = $saisieRecu === '' ? null : (Montant::lire($saisieRecu) ?? throw new RegleMetierException('Montant reçu invalide.'));
        $recuLe = $this->date($donnees['recu_le'] ?? null);
        if ($recu !== null && $recuLe === null) {
            throw new RegleMetierException('Indiquez la date à laquelle le versement a été reçu.');
        }
        if ($recuLe !== null && $recuLe->gt(CarbonImmutable::today())) {
            throw new RegleMetierException('La date de réception ne peut pas être dans le futur.');
        }

        $bourse->update([
            'dossier_complet' => (bool) ($donnees['dossier_complet'] ?? false),
            'versement_attendu_le' => $this->date($donnees['versement_attendu_le'] ?? null)?->toDateString(),
            'montant_recu' => $recu,
            'recu_le' => $recu === null ? null : $recuLe->toDateString(),
        ]);
    }

    /**
     * Bourse retirée à l'élève (un bouton et sa confirmation, sans motif : demande du 25/12/2026) :
     * marquée retirée (date, auteur), jamais effacée. Sa remise est retirée en même temps : la
     * scolarité due revient à son montant.
     */
    public function retirer(Bourse $bourse, User $auteur): void
    {
        if (! $auteur->can('bourses.gerer')) {
            throw new RegleMetierException('Votre rôle ne permet pas de tenir le registre des bourses.');
        }
        if ($bourse->annulee_le !== null) {
            throw new RegleMetierException('Cette bourse est déjà retirée.');
        }
        $bourse->loadMissing('remise', 'bourseEtablissement');
        if ($bourse->remise !== null && ! $auteur->can('remises.demander')) {
            throw new RegleMetierException('Cette bourse réduit la scolarité : elle est retirée par la comptabilité.');
        }

        DB::transaction(function () use ($bourse, $auteur) {
            if ($bourse->remise !== null) {
                $this->remises->annuler($bourse->remise, "Bourse « {$bourse->libelle()} » retirée", $auteur);
            }
            $bourse->update(['annulee_le' => now(), 'annulee_par' => $auteur->id, 'motif_annulation' => 'Retirée du registre des bourses']);
        });
        if ($bourse->remise !== null) {
            $this->prevenirDirection($bourse, $auteur, false);
        }
    }

    /** Liste des boursiers exportable (ELV-16). */
    /** @param  array{type?: ?string, classe?: ?int, dossier?: ?string}  $filtres */
    public function excel(?AnneeScolaire $annee, array $filtres = []): string
    {
        $classeur = new Spreadsheet;
        $feuille = $classeur->getActiveSheet();
        $feuille->setTitle(trim('Boursiers '.$annee?->libelle));
        $feuille->fromArray(['Classe', 'Matricule', 'Nom', 'Prénoms', 'Bourse', 'Organisme', 'Montant', 'Remise sur la scolarité', 'Dossier complet', 'Versement attendu le', 'Montant reçu', 'Reçu le'], null, 'A1');
        foreach ($annee === null ? [] : $this->liste($annee, $filtres) as $i => $bourse) {
            $eleve = $bourse->inscription->eleve;
            $feuille->fromArray([
                $bourse->inscription->classe->nom, $eleve->matricule, $eleve->nom, $eleve->prenoms, $bourse->libelle(), $bourse->organisme,
                $bourse->montant, $bourse->remise?->statut->libelle() ?? 'Non (versée à la famille)', $bourse->dossier_complet ? 'Oui' : 'Non',
                $bourse->versement_attendu_le?->format('d/m/Y'), $bourse->montant_recu, $bourse->recu_le?->format('d/m/Y'),
            ], null, 'A'.($i + 2), true);
        }
        Classeur::presenter($feuille, formats: [
            'Montant' => Classeur::MONTANT, 'Montant reçu' => Classeur::MONTANT,
            'Versement attendu le' => Classeur::DATE, 'Reçu le' => Classeur::DATE,
        ], titre: 'Boursiers');

        ob_start();
        (new Xlsx($classeur))->save('php://output');

        return (string) ob_get_clean();
    }

    private function date(mixed $saisie): ?CarbonImmutable
    {
        $saisie = trim((string) $saisie);
        if ($saisie === '') {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m-d', $saisie) ?: throw new RegleMetierException('Date invalide.');
    }
}
