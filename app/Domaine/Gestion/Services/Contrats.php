<?php

namespace App\Domaine\Gestion\Services;

use App\Domaine\Communication\Notifications\NotificationInterne;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Gestion\Enums\TypeContrat;
use App\Domaine\Gestion\Modeles\Contrat;
use App\Domaine\Gestion\Modeles\Grade;
use App\Domaine\Gestion\Paie\Calcul;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Documents\Pdf;
use App\Domaine\Socle\Enums\DocumentSigne;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Modules;
use App\Domaine\Socle\Services\Signatures;
use App\Domaine\Socle\Support\Classeur;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Contrats du personnel (GES-06) : un seul contrat actif par personne et par établissement, alerte
 * 30 jours avant la fin, liste des permanents déclarés à la CNPS. RG-GES-06 : réservés au comptable
 * (qui les tient) et au directeur.
 */
final class Contrats
{
    public function __construct(
        private readonly EntiteCourante $entite,
        private readonly Pdf $pdf,
        private readonly Paie $paie,
        private readonly Signatures $signatures,
    ) {}

    /**
     * Crée un contrat (aucun autre actif pour la personne) ou corrige le contrat actif.
     *
     * @param  array<string, mixed>  $donnees
     */
    public function enregistrer(Personnel $personnel, ?Contrat $contrat, array $donnees, User $auteur, ?string $piece = null): Contrat
    {
        try {
            return $this->enregistrerSansNettoyage($personnel, $contrat, $donnees, $auteur, $piece);
        } catch (RegleMetierException $erreur) {
            // Refusé : la pièce déjà déposée ne reste pas orpheline.
            if ($piece !== null) {
                Storage::disk('local')->delete($piece);
            }
            throw $erreur;
        }
    }

    /** @param  array<string, mixed>  $donnees */
    private function enregistrerSansNettoyage(Personnel $personnel, ?Contrat $contrat, array $donnees, User $auteur, ?string $piece): Contrat
    {
        $this->exigerGestion($auteur);
        if (! Personnel::query()->deLEntiteCourante()->whereKey($personnel->id)->exists()) {
            throw new RegleMetierException("{$personnel->nomComplet()} ne travaille pas dans cet établissement.");
        }
        if ($contrat !== null && ($contrat->personnel_id !== $personnel->id || $contrat->statut !== Contrat::ACTIF)) {
            throw new RegleMetierException('Seul le contrat en cours se corrige. Pour un nouveau contrat, clôturez d’abord celui-ci.');
        }
        $valeurs = $this->valider($donnees, $contrat);

        return DB::transaction(function () use ($personnel, $contrat, $valeurs, $auteur, $piece) {
            $entiteId = $this->entite->pourSaisie();
            if ($contrat === null) {
                $actif = Contrat::query()->where('personnel_id', $personnel->id)->where('statut', Contrat::ACTIF)->lockForUpdate()->first();
                if ($actif !== null) {
                    throw new RegleMetierException("{$personnel->nomComplet()} a déjà un contrat en cours ({$actif->type->libelle()}). Clôturez-le avant d’en saisir un nouveau.");
                }
                $contrat = Contrat::query()->create($valeurs + [
                    'entite_id' => $entiteId, 'personnel_id' => $personnel->id, 'statut' => Contrat::ACTIF, 'piece_chemin' => $piece, 'saisi_par' => $auteur->id,
                ]);
            } else {
                $ancienne = $contrat->piece_chemin;
                // Une nouvelle date de fin relance l'alerte des 30 jours.
                $relancer = $contrat->date_fin?->toDateString() !== $valeurs['date_fin'];
                $contrat->update($valeurs + ($piece !== null ? ['piece_chemin' => $piece] : []) + ($relancer ? ['alerte_envoyee_le' => null] : []));
                if ($piece !== null && $ancienne !== null) {
                    Storage::disk('local')->delete($ancienne);
                }
            }
            $personnel->update(['statut_contrat' => $contrat->type->statutPersonnel()]);

            return $contrat->refresh();
        });
    }

    /**
     * Fin normale (terminé) ou anticipée (résilié, motif obligatoire), même en retard : la date de fin
     * peut être passée. Les fiches de paie encore en préparation suivent (Paie::apresCloture).
     *
     * @return array{contrat: Contrat, fiches: array{enlevees: int, recalculees: int, a_rectifier: int}}
     */
    public function cloturer(Contrat $contrat, string $statut, string $date, ?string $motif, User $auteur): array
    {
        $this->exigerGestion($auteur);
        if (! in_array($statut, [Contrat::TERMINE, Contrat::RESILIE], true)) {
            throw new RegleMetierException('Choisissez « terminé » ou « résilié ».');
        }
        $fin = $this->date($date) ?? throw new RegleMetierException('Indiquez la date de fin du contrat.');
        $motif = trim((string) $motif);
        if ($statut === Contrat::RESILIE && $motif === '') {
            throw new RegleMetierException('Indiquez le motif de la résiliation.');
        }

        return DB::transaction(function () use ($contrat, $statut, $fin, $motif, $auteur) {
            $contrat = Contrat::query()->lockForUpdate()->findOrFail($contrat->id);
            if ($contrat->statut !== Contrat::ACTIF) {
                throw new RegleMetierException('Ce contrat est déjà clôturé.');
            }
            if ($fin->lt($contrat->date_debut)) {
                throw new RegleMetierException('La fin ne peut pas précéder le début du contrat ('.$contrat->date_debut->format('d/m/Y').').');
            }
            $contrat->update(['statut' => $statut, 'cloture_le' => $fin->toDateString(), 'motif_fin' => $motif === '' ? null : mb_substr($motif, 0, 255), 'cloture_par' => $auteur->id]);

            return ['contrat' => $contrat, 'fiches' => $this->paie->apresCloture($contrat)];
        });
    }

    /**
     * Contrats de l'établissement : en cours d'abord, puis les plus récents.
     *
     * @return Collection<int, Contrat>
     */
    public function liste(User $utilisateur, string $statut = Contrat::ACTIF, string $recherche = ''): Collection
    {
        $this->exigerConsultation($utilisateur);
        $recherche = trim($recherche);

        return Contrat::query()->with(['personnel', 'grade'])
            ->when($statut !== '', fn (Builder $q) => $statut === Contrat::ACTIF ? $q->where('statut', Contrat::ACTIF) : $q->where('statut', '!=', Contrat::ACTIF))
            ->when($recherche !== '', fn (Builder $q) => $q->whereHas('personnel', fn (Builder $p) => $p->where(fn (Builder $w) => $w->where('nom', 'like', "%$recherche%")->orWhere('prenoms', 'like', "%$recherche%")->orWhere('matricule', 'like', "%$recherche%"))))
            ->orderByDesc('date_debut')->orderByDesc('id')->get();
    }

    /**
     * Contrats en cours qui finissent dans 30 jours ou moins, ou déjà échus (à clôturer).
     *
     * @return Collection<int, Contrat>
     */
    public function aEcheance(User $utilisateur): Collection
    {
        $this->exigerConsultation($utilisateur);

        return Contrat::query()->with('personnel')->where('statut', Contrat::ACTIF)->whereNotNull('date_fin')
            ->where('date_fin', '<=', CarbonImmutable::today()->addDays(Contrat::JOURS_ALERTE)->toDateString())
            ->orderBy('date_fin')->get();
    }

    /**
     * Contrats terminés ou résiliés, la fin la plus récente d'abord : la seconde partie de l'onglet
     * « Fins de contrat » (demande du client du 14/12/2026 : un contrat clôturé y reste visible).
     *
     * @return Collection<int, Contrat>
     */
    public function clos(User $utilisateur): Collection
    {
        $this->exigerConsultation($utilisateur);

        return Contrat::query()->with('personnel')->where('statut', '!=', Contrat::ACTIF)
            ->orderByDesc('cloture_le')->orderByDesc('id')->get();
    }

    /**
     * Tâche quotidienne : prévient une fois le comptable et le directeur de chaque contrat qui finit
     * dans 30 jours ou moins.
     */
    public function signalerEcheances(): int
    {
        return $this->entite->sansCloisonnement(function () {
            $contrats = Contrat::query()->with('personnel')->where('statut', Contrat::ACTIF)->whereNull('alerte_envoyee_le')
                ->whereBetween('date_fin', [CarbonImmutable::today()->toDateString(), CarbonImmutable::today()->addDays(Contrat::JOURS_ALERTE)->toDateString()])
                ->orderBy('date_fin')->get();
            // S2-10 : module « Contrats et paie » désactivé : pas d'alerte (elle partira à la réactivation).
            $contrats = $contrats->filter(fn (Contrat $c) => app(Modules::class)->actif('paie', $c->entite_id))->values();
            foreach ($contrats as $contrat) {
                $contrat->update(['alerte_envoyee_le' => now()]);
                foreach ($this->destinataires($contrat->entite_id) as $destinataire) {
                    $destinataire->notify(new NotificationInterne(
                        'Contrat bientôt terminé',
                        'Le contrat '.mb_strtolower($contrat->type->libelle()).' de '.$contrat->personnel->nomComplet().' se termine le '.$contrat->date_fin?->format('d/m/Y').'. Renouvelez-le ou préparez sa clôture.',
                        'personnel-paie',
                        'attention',
                    ));
                }
            }

            return $contrats->count();
        });
    }

    /**
     * Permanents (contrat permanent en cours) déclarés à la CNPS : dossier d'homologation (GES-06).
     *
     * @return Collection<int, Contrat>
     */
    public function declaresCnps(User $utilisateur): Collection
    {
        $this->exigerConsultation($utilisateur);

        return Contrat::query()->with('personnel')->where('statut', Contrat::ACTIF)->where('type', TypeContrat::Permanent)
            ->whereNotNull('numero_cnps')->whereNotNull('declare_cnps_le')->get()
            ->sortBy(fn (Contrat $c) => $c->personnel->nom.' '.$c->personnel->prenoms)->values();
    }

    public function excelCnps(User $utilisateur): string
    {
        $classeur = new Spreadsheet;
        $feuille = $classeur->getActiveSheet();
        $feuille->setTitle('Déclarés CNPS');
        $feuille->fromArray(['Matricule', 'Nom', 'Prénoms', 'Fonction', 'Entrée (contrat)', 'N° CNPS', 'Déclaré le'], null, 'A1');
        $ligne = 2;
        foreach ($this->declaresCnps($utilisateur) as $c) {
            $feuille->fromArray([$c->personnel->matricule, $c->personnel->nom, $c->personnel->prenoms, $c->personnel->fonction->libelle(),
                $c->date_debut->format('d/m/Y'), $c->numero_cnps, $c->declare_cnps_le?->format('d/m/Y')], null, 'A'.$ligne++, true);
        }
        Classeur::presenter($feuille, formats: ['Entrée (contrat)' => Classeur::DATE, 'Déclaré le' => Classeur::DATE], titre: 'Personnel déclaré à la CNPS');

        ob_start();
        (new Xlsx($classeur))->save('php://output');

        return (string) ob_get_clean();
    }

    public function pdfCnps(User $utilisateur): string
    {
        $entite = Entite::query()->findOrFail($this->entite->pourSaisie());

        return $this->pdf->depuisVue('pdf.gestion.declares-cnps', [
            'contrats' => $this->declaresCnps($utilisateur),
            'entite' => $entite,
            'signature' => $this->signatures->pour(DocumentSigne::DeclarationCnps, $entite->id),
            'cachet' => $this->signatures->cachet($entite),
        ]);
    }

    /**
     * Contrat pré-rempli à imprimer et à faire signer (demande du client du 14/12/2026) : parties,
     * fonction, durée, rémunération et primes fixes, d'après la fiche du contrat ; texte type proposé.
     */
    public function pdfContrat(Contrat $contrat, User $utilisateur): string
    {
        $this->exigerConsultation($utilisateur);

        $entite = Entite::query()->findOrFail($contrat->entite_id);

        return $this->pdf->depuisVue('pdf.gestion.contrat', [
            'contrat' => $contrat->loadMissing(['personnel', 'grade']),
            'entite' => $entite,
            'signature' => $this->signatures->pour(DocumentSigne::Contrat, $entite->id),
            'cachet' => $this->signatures->cachet($entite),
        ]);
    }

    public function exigerConsultation(User $utilisateur): void
    {
        if (! $utilisateur->can('contrats.voir')) {
            throw new RegleMetierException('Les contrats et les salaires sont réservés au comptable et au directeur.');
        }
    }

    // --- Interne ----------------------------------------------------------------------------------

    private function exigerGestion(User $auteur): void
    {
        if (! $auteur->can('contrats.gerer')) {
            throw new RegleMetierException('Seul le comptable tient les contrats du personnel.');
        }
    }

    /**
     * @param  array<string, mixed>  $donnees
     * @return array<string, mixed>
     */
    private function valider(array $donnees, ?Contrat $contrat): array
    {
        $type = TypeContrat::tryFrom((string) ($donnees['type'] ?? '')) ?? throw new RegleMetierException('Choisissez le type de contrat.');
        $debut = $this->date($donnees['date_debut'] ?? null) ?? throw new RegleMetierException('Indiquez la date de début du contrat.');
        $fin = $this->date($donnees['date_fin'] ?? null);
        if ($type === TypeContrat::Temporaire && $fin === null) {
            throw new RegleMetierException('Un contrat temporaire a une date de fin.');
        }
        if ($fin !== null && $fin->lt($debut)) {
            throw new RegleMetierException('La date de fin doit suivre la date de début.');
        }
        $grade = null;
        if (filled($donnees['grade_id'] ?? null)) {
            $grade = Grade::query()->find((int) $donnees['grade_id']);
            if ($grade === null || (! $grade->actif && $grade->id !== $contrat?->grade_id)) {
                throw new RegleMetierException('Choisissez un grade de la liste.');
            }
        }
        $montant = self::montant($donnees[$type->estVacation() ? 'taux_horaire' : 'salaire_base'] ?? null);
        $montantLycee = $type->estVacation() ? self::montant($donnees['taux_horaire_lycee'] ?? null) : null;
        // Montant laissé vide : celui du grade.
        if ($montant === null && $grade !== null) {
            $tarif = $grade->tarif($type);
            $montant = $tarif['taux_horaire'] ?? $tarif['salaire_base'] ?? null;
            $montantLycee ??= $tarif['taux_horaire_lycee'] ?? null;
        }
        if ($montant === null) {
            throw new RegleMetierException($type->estVacation() ? 'Indiquez le taux horaire, en francs CFA.' : 'Indiquez le salaire de base mensuel, en francs CFA.');
        }
        $numero = trim((string) ($donnees['numero_cnps'] ?? ''));
        $declare = $this->date($donnees['declare_cnps_le'] ?? null);
        if ($declare !== null && $numero === '') {
            throw new RegleMetierException('Indiquez le numéro CNPS de la personne déclarée.');
        }
        if ($declare !== null && $declare->isFuture()) {
            throw new RegleMetierException('La date de déclaration à la CNPS ne peut pas être dans le futur.');
        }
        if (mb_strlen($numero) > 30) {
            throw new RegleMetierException('Le numéro CNPS tient en 30 caractères.');
        }

        $parts = str_replace(',', '.', trim((string) ($donnees['parts_fiscales'] ?? '1')));
        if (preg_match('/^[1-5](\.[05])?$/', $parts) !== 1) {
            throw new RegleMetierException('Le nombre de parts va de 1 à 5, par demi-part (1 ; 1,5 ; 2…).');
        }

        return [
            'primes_fixes' => $type->estVacation() ? null : $this->primes($donnees['primes_fixes'] ?? []),
            'parts_fiscales' => $type->estVacation() ? '1' : $parts,
            'type' => $type, 'date_debut' => $debut->toDateString(), 'date_fin' => $fin?->toDateString(),
            'salaire_base' => $type->estVacation() ? null : $montant, 'taux_horaire' => $type->estVacation() ? $montant : null,
            'taux_horaire_lycee' => $montantLycee, 'grade_id' => $grade?->id,
            'numero_cnps' => $numero === '' ? null : $numero, 'declare_cnps_le' => $declare?->toDateString(),
        ];
    }

    /**
     * Primes fixes mensuelles (GES-08) : lignes vides ignorées ; type « imposable » ou « transport ».
     *
     * @return list<array{libelle: string, montant: int, type: string}>
     */
    public function primes(mixed $lignes): array
    {
        $primes = [];
        foreach (is_array($lignes) ? $lignes : [] as $ligne) {
            $libelle = trim((string) ($ligne['libelle'] ?? ''));
            $saisie = trim((string) ($ligne['montant'] ?? ''));
            if ($libelle === '' && $saisie === '') {
                continue;
            }
            if ($libelle === '') {
                throw new RegleMetierException('Donnez un libellé à chaque prime (transport, logement, ancienneté…).');
            }
            $type = (string) ($ligne['type'] ?? Calcul::IMPOSABLE);
            if (! in_array($type, [Calcul::IMPOSABLE, Calcul::TRANSPORT], true)) {
                throw new RegleMetierException("Prime « $libelle » : choisissez « imposable » ou « transport ».");
            }
            $primes[] = ['libelle' => mb_substr($libelle, 0, 80), 'montant' => self::montant($saisie) ?? throw new RegleMetierException("Indiquez le montant de la prime « $libelle »."), 'type' => $type];
        }

        return $primes;
    }

    /** Montant saisi, null s'il est vide (contrats et grades). */
    public static function montant(mixed $saisie): ?int
    {
        $texte = str_replace([' ', "\u{202F}", "\u{A0}"], '', (string) $saisie);
        if ($texte === '') {
            return null;
        }
        if (preg_match('/^\d{1,12}$/', $texte) !== 1 || (int) $texte <= 0) {
            throw new RegleMetierException('Saisissez un montant entier en francs CFA, sans décimales.');
        }

        return (int) $texte;
    }

    private function date(mixed $saisie): ?CarbonImmutable
    {
        $texte = trim((string) $saisie);
        if ($texte === '') {
            return null;
        }
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $texte) === 1 ? CarbonImmutable::createFromFormat('!Y-m-d', $texte) : false;

        return $date ?: throw new RegleMetierException('Date invalide : utilisez le calendrier.');
    }

    /** @return Collection<int, User> */
    private function destinataires(int $entiteId): Collection
    {
        $ids = DB::table('model_has_roles')
            ->join('role_has_permissions', 'role_has_permissions.role_id', '=', 'model_has_roles.role_id')
            ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->where('permissions.name', 'contrats.voir')
            ->where('model_has_roles.'.config('permission.column_names.team_foreign_key'), $entiteId)
            ->where('model_has_roles.model_type', (new User)->getMorphClass())
            ->distinct()->pluck('model_has_roles.model_id');

        return User::query()->whereIn('id', $ids)->where('actif', true)->get();
    }
}
