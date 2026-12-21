<?php

namespace App\Domaine\Eleves\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Enums\TypeBourse;
use App\Domaine\Eleves\Modeles\Bourse;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Finances\Enums\EtatObligation;
use App\Domaine\Finances\Enums\ModeRemise;
use App\Domaine\Finances\Enums\NatureFrais;
use App\Domaine\Finances\Enums\TypeRemise;
use App\Domaine\Finances\Modeles\Obligation;
use App\Domaine\Finances\Services\Remises;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Support\Classeur;
use App\Domaine\Socle\Support\Montant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Registre des bourses par année (ELV-16). RG-ELV-11 : une bourse de l'État est versée à la
 * famille et ne change pas les frais dus ; une bourse d'établissement est une remise sur la
 * scolarité (FIN-05), validée au-delà du seuil comme toute remise.
 */
final class Bourses
{
    public function __construct(private readonly Remises $remises) {}

    /**
     * @param  array{type?: ?string, classe?: ?int, dossier?: ?string}  $filtres
     * @return Collection<int, Bourse>
     */
    public function liste(AnneeScolaire $annee, array $filtres = []): Collection
    {
        return Bourse::query()->with(['inscription.eleve', 'inscription.classe', 'remise'])->enVigueur()
            ->where('annee_scolaire_id', $annee->id)
            ->when($filtres['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->when($filtres['classe'] ?? null, fn ($q, $classe) => $q->whereHas('inscription', fn ($i) => $i->where('classe_id', $classe)))
            ->when(($filtres['dossier'] ?? null) === 'incomplet', fn ($q) => $q->where('dossier_complet', false))
            ->get()
            ->sortBy(fn (Bourse $b) => [$b->inscription->classe->nom, mb_strtoupper($b->inscription->eleve->nom.' '.$b->inscription->eleve->prenoms)])->values();
    }

    /** @return Collection<int, Bourse> bourses en vigueur d'une inscription */
    public function de(Inscription $inscription): Collection
    {
        return Bourse::query()->enVigueur()->where('inscription_id', $inscription->id)->orderBy('id')->get();
    }

    /**
     * @param  array<string, mixed>  $donnees  type, organisme, montant, dossier_complet, versement_attendu_le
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
        $type = TypeBourse::tryFrom((string) ($donnees['type'] ?? '')) ?? throw new RegleMetierException('Choisissez le type de bourse.');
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
        $obligation = null;
        if ($type->estRemise()) {
            if (! $auteur->can('remises.demander')) {
                throw new RegleMetierException('Une bourse d’établissement est une remise sur la scolarité : elle est saisie par la comptabilité.');
            }
            $obligation = Obligation::query()->where('inscription_id', $inscription->id)->where('etat', EtatObligation::Active)
                ->whereHas('typeFrais', fn ($q) => $q->where('nature', NatureFrais::Scolarite))->first()
                ?? throw new RegleMetierException('Aucun frais de scolarité dû pour cet élève : la bourse d’établissement n’a rien à réduire.');
        }

        return DB::transaction(function () use ($inscription, $type, $organisme, $montant, $donnees, $attendu, $auteur, $obligation) {
            $remise = $obligation === null ? null
                : $this->remises->demander($obligation, TypeRemise::Bourse, ModeRemise::Montant, (string) $montant, 'Bourse d’établissement', $auteur);

            return Bourse::query()->create([
                'entite_id' => $inscription->entite_id, 'annee_scolaire_id' => $inscription->annee_scolaire_id, 'inscription_id' => $inscription->id,
                'type' => $type, 'organisme' => $organisme === null ? null : mb_substr($organisme, 0, 150), 'montant' => $montant,
                'dossier_complet' => (bool) ($donnees['dossier_complet'] ?? false), 'versement_attendu_le' => $attendu?->toDateString(),
                'remise_id' => $remise?->id, 'saisie_par' => $auteur->id,
            ]);
        });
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

    /** Bourse saisie par erreur ou retirée : annulée, jamais effacée. La remise accordée reste à annuler dans les finances. */
    public function annuler(Bourse $bourse, string $motif, User $auteur): void
    {
        if (! $auteur->can('bourses.gerer')) {
            throw new RegleMetierException('Votre rôle ne permet pas de tenir le registre des bourses.');
        }
        if (mb_strlen(trim($motif)) < 3) {
            throw new RegleMetierException('Indiquez le motif de l’annulation.');
        }
        if ($bourse->annulee_le !== null) {
            throw new RegleMetierException('Cette bourse est déjà annulée.');
        }
        $bourse->update(['annulee_le' => now(), 'annulee_par' => $auteur->id, 'motif_annulation' => mb_substr(trim($motif), 0, 255)]);
    }

    /** Liste des boursiers exportable (ELV-16). */
    /** @param  array{type?: ?string, classe?: ?int, dossier?: ?string}  $filtres */
    public function excel(?AnneeScolaire $annee, array $filtres = []): string
    {
        $classeur = new Spreadsheet;
        $feuille = $classeur->getActiveSheet();
        $feuille->setTitle(trim('Boursiers '.$annee?->libelle));
        $feuille->fromArray(['Classe', 'Matricule', 'Nom', 'Prénoms', 'Type', 'Organisme', 'Montant', 'Dossier complet', 'Versement attendu le', 'Montant reçu', 'Reçu le'], null, 'A1');
        foreach ($annee === null ? [] : $this->liste($annee, $filtres) as $i => $bourse) {
            $eleve = $bourse->inscription->eleve;
            $feuille->fromArray([
                $bourse->inscription->classe->nom, $eleve->matricule, $eleve->nom, $eleve->prenoms, $bourse->type->libelle(), $bourse->organisme,
                $bourse->montant, $bourse->dossier_complet ? 'Oui' : 'Non', $bourse->versement_attendu_le?->format('d/m/Y'),
                $bourse->montant_recu, $bourse->recu_le?->format('d/m/Y'),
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
