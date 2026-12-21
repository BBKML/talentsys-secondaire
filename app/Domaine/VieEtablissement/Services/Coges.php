<?php

namespace App\Domaine\VieEtablissement\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Finances\Enums\NatureFrais;
use App\Domaine\Finances\Enums\StatutEncaissement;
use App\Domaine\Finances\Services\MontantEnLettres;
use App\Domaine\Socle\Documents\Pdf;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Parametres;
use App\Domaine\Socle\Services\Sequences;
use App\Domaine\Socle\Support\Montant;
use App\Domaine\VieEtablissement\Enums\CategorieCoges;
use App\Domaine\VieEtablissement\Enums\FonctionCoges;
use App\Domaine\VieEtablissement\Enums\SensOperationCoges;
use App\Domaine\VieEtablissement\Modeles\BudgetCoges;
use App\Domaine\VieEtablissement\Modeles\LigneBudgetCoges;
use App\Domaine\VieEtablissement\Modeles\MembreCoges;
use App\Domaine\VieEtablissement\Modeles\OperationCoges;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * COGES d'un établissement public (ETB-01). RG-ETB-01 : ses fonds ne passent jamais par la caisse
 * de l'établissement (ni `encaissements`, ni `mouvements_caisse`, ni `depenses`) ; ses reçus ont leur
 * propre séquence (« recu_coges »). RG-ETB-02 : la quote-part des inscriptions se calcule sur les
 * frais d'inscription encaissés et se verse au COGES par versements ponctuels.
 * CA-ETB-01 : le rapport annuel égale les recettes moins les dépenses de l'année.
 */
final class Coges
{
    public const POURCENTAGE = 'pourcentage';

    public const MONTANT = 'montant';

    public function __construct(
        private readonly EntiteCourante $entiteCourante,
        private readonly Parametres $parametres,
        private readonly Sequences $sequences,
        private readonly Pdf $pdf,
    ) {}

    // --- Activation et réglages -------------------------------------------------------------------

    public function actif(?int $entiteId = null): bool
    {
        return (bool) $this->parametres->valeur('coges.actif', $entiteId ?? $this->entiteCourante->principale());
    }

    public function activer(bool $actif, User $auteur): void
    {
        $this->exigerDroit($auteur, 'coges.parametrer', 'Seule la direction active ou désactive le COGES.');
        $this->parametres->definir('coges.actif', $actif, $this->entiteCourante->pourSaisie());
    }

    /** @return array{mode: string, valeur: string} */
    public function regleQuotePart(?int $entiteId = null): array
    {
        $regle = (array) $this->parametres->valeur('coges.quote_part', $entiteId ?? $this->entiteCourante->principale());

        return ['mode' => (string) ($regle['mode'] ?? self::POURCENTAGE), 'valeur' => (string) ($regle['valeur'] ?? '0')];
    }

    /** RG-ETB-02 : un pourcentage des frais d'inscription encaissés, ou un montant par élève. */
    public function parametrerQuotePart(string $mode, mixed $valeur, User $auteur): void
    {
        $this->exigerDroit($auteur, 'coges.parametrer', 'Seule la direction fixe la quote-part du COGES.');
        if (! in_array($mode, [self::POURCENTAGE, self::MONTANT], true)) {
            throw new RegleMetierException('Choisissez un pourcentage ou un montant par élève.');
        }
        if ($mode === self::POURCENTAGE) {
            $saisie = str_replace([',', ' ', '%'], ['.', '', ''], trim((string) $valeur));
            if (! is_numeric($saisie) || (float) $saisie < 0 || (float) $saisie > 100) {
                throw new RegleMetierException('Le pourcentage est un nombre entre 0 et 100, par exemple 20 ou 12,5.');
            }
            $propre = rtrim(rtrim((string) BigDecimal::of($saisie)->toScale(2, RoundingMode::HalfUp), '0'), '.');
        } else {
            $montant = Montant::lire($valeur);
            if ($montant === null) {
                throw new RegleMetierException('Indiquez le montant par élève, en francs CFA, sans décimales.');
            }
            $propre = (string) $montant;
        }
        $this->parametres->definir('coges.quote_part', ['mode' => $mode, 'valeur' => $propre], $this->entiteCourante->pourSaisie());
    }

    // --- Membres ----------------------------------------------------------------------------------

    /** @return Collection<int, MembreCoges> membres en mandat d'abord, puis anciens */
    public function membres(): Collection
    {
        $ordre = array_flip(array_map(fn (FonctionCoges $f) => $f->value, FonctionCoges::cases()));

        return MembreCoges::query()->orderByDesc('debut_mandat')->get()
            ->sortBy(fn (MembreCoges $m) => [$m->fin_mandat !== null && $m->fin_mandat->lt(CarbonImmutable::today()) ? 1 : 0, $ordre[$m->fonction->value], mb_strtoupper($m->nom)])
            ->values();
    }

    /** @param  array<string, mixed>  $donnees  nom, prenoms, telephone, email, fonction, debut_mandat, fin_mandat */
    public function enregistrerMembre(array $donnees, User $auteur): MembreCoges
    {
        $this->exigerGestion($auteur);
        $nom = trim((string) ($donnees['nom'] ?? ''));
        $prenoms = trim((string) ($donnees['prenoms'] ?? ''));
        if ($nom === '' || $prenoms === '') {
            throw new RegleMetierException('Indiquez le nom et les prénoms du membre.');
        }
        $fonction = FonctionCoges::tryFrom((string) ($donnees['fonction'] ?? '')) ?? throw new RegleMetierException('Choisissez la fonction du membre.');
        $debut = $this->date($donnees['debut_mandat'] ?? null) ?? throw new RegleMetierException('Indiquez le début du mandat.');
        $fin = $this->date($donnees['fin_mandat'] ?? null);
        if ($fin !== null && $fin->lt($debut)) {
            throw new RegleMetierException('La fin du mandat ne peut pas précéder son début.');
        }
        $email = trim((string) ($donnees['email'] ?? '')) ?: null;
        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new RegleMetierException('L’adresse e-mail du membre n’est pas valide.');
        }
        if ($fonction->estUnique()) {
            $occupe = MembreCoges::query()->where('fonction', $fonction)->enMandat($debut)->first();
            if ($occupe !== null) {
                throw new RegleMetierException("{$occupe->nomComplet()} est déjà {$fonction->libelle()} du COGES : terminez d’abord son mandat.");
            }
        }

        return MembreCoges::query()->create([
            'entite_id' => $this->entiteCourante->pourSaisie(),
            'nom' => mb_substr($nom, 0, 80), 'prenoms' => mb_substr($prenoms, 0, 120),
            'telephone' => mb_substr(trim((string) ($donnees['telephone'] ?? '')), 0, 20) ?: null,
            'email' => $email === null ? null : mb_substr($email, 0, 150),
            'fonction' => $fonction, 'debut_mandat' => $debut->toDateString(), 'fin_mandat' => $fin?->toDateString(),
        ]);
    }

    public function terminerMandat(MembreCoges $membre, mixed $le, User $auteur): void
    {
        $this->exigerGestion($auteur);
        $fin = $this->date($le) ?? throw new RegleMetierException('Indiquez la date de fin du mandat.');
        if ($fin->lt($membre->debut_mandat)) {
            throw new RegleMetierException('La fin du mandat ne peut pas précéder son début ('.$membre->debut_mandat->format('d/m/Y').').');
        }
        $membre->update(['fin_mandat' => $fin->toDateString()]);
    }

    // --- Budget -----------------------------------------------------------------------------------

    public function budget(AnneeScolaire $annee): ?BudgetCoges
    {
        return BudgetCoges::query()->where('annee_scolaire_id', $annee->id)->first();
    }

    /**
     * Budget prévu par catégorie. Une ligne vide ou à zéro est ignorée (retirée si elle existait).
     * Chaque ligne est une ligne de lignes_budget_coges (audit B-07) : ses changements sont au journal.
     *
     * @param  array<string, mixed>  $prevus  [« recette » => [« don » => « 150 000 »], …]
     */
    public function enregistrerBudget(AnneeScolaire $annee, array $prevus, mixed $adopteLe, User $auteur): BudgetCoges
    {
        $this->exigerGestion($auteur);
        $this->exigerOuvert($annee);
        $lignes = [];
        foreach ($prevus as $cleSens => $parCategorie) {
            foreach ((array) $parCategorie as $cleCategorie => $saisie) {
                $sens = SensOperationCoges::tryFrom((string) $cleSens);
                $categorie = CategorieCoges::tryFrom((string) $cleCategorie);
                if ($sens === null || $categorie === null || ! $categorie->convientA($sens)) {
                    throw new RegleMetierException('Ligne de budget inconnue.');
                }
                if (trim((string) $saisie) === '') {
                    continue;
                }
                $montant = Montant::lire($saisie) ?? throw new RegleMetierException("Montant invalide pour « {$categorie->libelle()} » : un nombre entier de francs CFA.");
                if ($montant > 0) {
                    $lignes[$sens->value.'.'.$categorie->value] = ['sens' => $sens, 'categorie' => $categorie, 'montant' => $montant];
                }
            }
        }

        return DB::transaction(function () use ($annee, $lignes, $adopteLe) {
            $budget = BudgetCoges::query()->updateOrCreate(
                ['entite_id' => $this->entiteCourante->pourSaisie(), 'annee_scolaire_id' => $annee->id],
                ['adopte_le' => $this->date($adopteLe)?->toDateString()],
            );
            foreach ($budget->lignesBudget()->get() as $existante) {
                $nouvelle = $lignes[$existante->sens->value.'.'.$existante->categorie->value] ?? null;
                if ($nouvelle === null) {
                    $existante->delete();
                } else {
                    $existante->update(['montant' => $nouvelle['montant']]);
                }
                unset($lignes[$existante->sens->value.'.'.$existante->categorie->value]);
            }
            foreach ($lignes as $ligne) {
                LigneBudgetCoges::query()->create($ligne + ['entite_id' => $budget->entite_id, 'budget_coges_id' => $budget->id]);
            }

            return $budget->load('lignesBudget');
        });
    }

    // --- Opérations -------------------------------------------------------------------------------

    /** @return Collection<int, OperationCoges> */
    public function operations(AnneeScolaire $annee, ?SensOperationCoges $sens = null, bool $avecAnnulees = true): Collection
    {
        return OperationCoges::query()->with('auteur')->where('annee_scolaire_id', $annee->id)
            ->when($sens, fn ($q) => $q->where('sens', $sens))
            ->when(! $avecAnnulees, fn ($q) => $q->valides())
            ->orderByDesc('date_operation')->orderByDesc('id')->get();
    }

    /**
     * Recette ou dépense, numérotée dans la séquence du COGES (RG-ETB-01). Une dépense exige sa pièce.
     *
     * @param  array<string, mixed>  $donnees  sens, categorie, libelle, montant, date_operation
     */
    public function enregistrerOperation(AnneeScolaire $annee, array $donnees, User $auteur, ?string $piece = null): OperationCoges
    {
        $this->exigerGestion($auteur);
        $this->exigerOuvert($annee);
        $sens = SensOperationCoges::tryFrom((string) ($donnees['sens'] ?? '')) ?? throw new RegleMetierException('Choisissez recette ou dépense.');
        $categorie = CategorieCoges::tryFrom((string) ($donnees['categorie'] ?? ''));
        if ($categorie === null || ! $categorie->convientA($sens)) {
            throw new RegleMetierException('Choisissez la catégorie de la '.mb_strtolower($sens->libelle()).'.');
        }
        if ($categorie === CategorieCoges::QuotePartInscription) {
            throw new RegleMetierException('La quote-part des inscriptions s’enregistre par « Verser la quote-part », qui la calcule.');
        }
        $libelle = trim((string) ($donnees['libelle'] ?? ''));
        if ($libelle === '') {
            throw new RegleMetierException('Indiquez l’objet de l’opération.');
        }
        $montant = Montant::lire($donnees['montant'] ?? null);
        if ($montant === null || $montant <= 0) {
            throw new RegleMetierException('Indiquez le montant, en francs CFA, sans décimales.');
        }
        if ($sens === SensOperationCoges::Depense && ($piece === null || $piece === '')) {
            throw new RegleMetierException('Joignez la pièce justificative de la dépense (facture, reçu, bon).');
        }

        return $this->creerOperation($annee, $sens, $categorie, $libelle, $montant, $this->dateDansAnnee($annee, $donnees['date_operation'] ?? null), $auteur, $piece);
    }

    public function annulerOperation(OperationCoges $operation, string $motif, User $auteur): void
    {
        $this->exigerGestion($auteur);
        $this->exigerOuvert(AnneeScolaire::query()->findOrFail($operation->annee_scolaire_id));
        if (mb_strlen(trim($motif)) < 3) {
            throw new RegleMetierException('Indiquez le motif de l’annulation.');
        }
        if ($operation->statut === OperationCoges::ANNULE) {
            throw new RegleMetierException("L’opération {$operation->numero} est déjà annulée.");
        }
        $operation->update(['statut' => OperationCoges::ANNULE, 'annule_le' => now(), 'annule_par' => $auteur->id, 'motif_annulation' => mb_substr(trim($motif), 0, 255)]);
    }

    // --- Quote-part des inscriptions (RG-ETB-02) --------------------------------------------------

    /**
     * Ce que l'établissement doit au COGES sur les frais d'inscription encaissés de l'année.
     *
     * @return array{mode: string, valeur: string, eleves: int, encaisse: int, calculee: int, versee: int, due: int}
     */
    public function quotePart(AnneeScolaire $annee): array
    {
        $entiteId = $this->entiteCourante->pourSaisie();
        $regle = $this->regleQuotePart($entiteId);
        $parEleve = DB::table('allocations')
            ->join('encaissements', 'encaissements.id', '=', 'allocations.encaissement_id')
            ->join('echeances', 'echeances.id', '=', 'allocations.echeance_id')
            ->join('obligations', 'obligations.id', '=', 'echeances.obligation_id')
            ->join('types_frais', 'types_frais.id', '=', 'obligations.type_frais_id')
            ->join('inscriptions', 'inscriptions.id', '=', 'obligations.inscription_id')
            ->where('encaissements.entite_id', $entiteId)
            ->where('encaissements.statut', StatutEncaissement::Valide->value)
            ->where('types_frais.nature', NatureFrais::Inscription->value)
            ->where('inscriptions.annee_scolaire_id', $annee->id)
            ->groupBy('obligations.inscription_id')
            ->selectRaw('obligations.inscription_id, SUM(allocations.montant) AS encaisse')
            ->pluck('encaisse', 'inscription_id')
            ->map(fn ($m) => (int) $m)
            ->filter(fn (int $m) => $m > 0);

        $encaisse = (int) $parEleve->sum();
        $calculee = $regle['mode'] === self::MONTANT
            // Un montant par élève, jamais plus que ce que l'élève a payé pour son inscription.
            ? (int) $parEleve->sum(fn (int $m) => min($m, (int) $regle['valeur']))
            : BigDecimal::of($encaisse)->multipliedBy($regle['valeur'])->dividedBy(100, 0, RoundingMode::HalfUp)->toInt();
        $versee = (int) OperationCoges::query()->valides()->where('annee_scolaire_id', $annee->id)
            ->where('categorie', CategorieCoges::QuotePartInscription)->sum('montant');

        return $regle + ['eleves' => $parEleve->count(), 'encaisse' => $encaisse, 'calculee' => $calculee, 'versee' => $versee, 'due' => $calculee - $versee];
    }

    /** Versement de la quote-part par l'établissement : une recette du COGES, au plus égale au reste dû. */
    public function verserQuotePart(AnneeScolaire $annee, mixed $montant, mixed $le, User $auteur): OperationCoges
    {
        $this->exigerGestion($auteur);
        $this->exigerOuvert($annee);
        $quotePart = $this->quotePart($annee);
        $somme = Montant::lire($montant);
        if ($somme === null || $somme <= 0) {
            throw new RegleMetierException('Indiquez le montant versé, en francs CFA, sans décimales.');
        }
        if ($somme > $quotePart['due']) {
            throw new RegleMetierException('Il reste '.Montant::formater(max(0, $quotePart['due'])).' de quote-part à verser : le versement ne peut pas dépasser ce montant.');
        }
        $date = $this->dateDansAnnee($annee, $le);

        return $this->creerOperation($annee, SensOperationCoges::Recette, CategorieCoges::QuotePartInscription,
            'Quote-part des inscriptions versée par l’établissement', $somme, $date, $auteur, null);
    }

    // --- Rapport financier annuel (CA-ETB-01) -----------------------------------------------------

    /**
     * @return array{recettes: array<string, int>, depenses: array<string, int>, total_recettes: int, total_depenses: int, solde: int,
     *               prevu: array<string, int>, operations: int, annulees: int}
     */
    public function rapport(AnneeScolaire $annee): array
    {
        $valides = OperationCoges::query()->valides()->where('annee_scolaire_id', $annee->id)
            ->groupBy('sens', 'categorie')->selectRaw('sens, categorie, SUM(montant) AS total, COUNT(*) AS nombre')->get();
        $parSens = fn (SensOperationCoges $sens) => $valides->where('sens', $sens)
            ->mapWithKeys(fn ($l) => [$l->categorie->value => (int) $l->getAttribute('total')])->all();
        $recettes = $parSens(SensOperationCoges::Recette);
        $depenses = $parSens(SensOperationCoges::Depense);
        $prevu = [];
        foreach ($this->budget($annee)?->lignesBudget()->orderBy('id')->get() ?? [] as $ligne) {
            $prevu[$ligne->sens->value.'.'.$ligne->categorie->value] = $ligne->montant;
        }

        return [
            'recettes' => $recettes,
            'depenses' => $depenses,
            'total_recettes' => array_sum($recettes),
            'total_depenses' => array_sum($depenses),
            'solde' => array_sum($recettes) - array_sum($depenses),
            'prevu' => $prevu,
            'operations' => (int) $valides->sum('nombre'),
            'annulees' => OperationCoges::query()->where('annee_scolaire_id', $annee->id)->where('statut', OperationCoges::ANNULE)->count(),
        ];
    }

    /** PDF du rapport : celui qui a été visé, ou un projet calculé à l'instant. */
    public function pdfRapport(AnneeScolaire $annee): string
    {
        $budget = $this->budget($annee);
        if ($budget?->rapport_chemin !== null) {
            $contenu = Storage::disk('local')->get($budget->rapport_chemin);
            if ($contenu === null || hash('sha256', $contenu) !== $budget->rapport_empreinte) {
                throw new RegleMetierException('Le fichier du rapport visé est introuvable ou a été modifié : demandez à votre technicien de le restaurer depuis la sauvegarde de l’hébergement.');
            }

            return $contenu;
        }

        return $this->genererPdf($annee, null);
    }

    /** Visa du directeur : le rapport est figé (PDF et empreinte) et les opérations de l'année aussi. */
    public function validerRapport(AnneeScolaire $annee, User $auteur): BudgetCoges
    {
        $this->exigerDroit($auteur, 'coges.valider', 'Seul le directeur vise le rapport financier du COGES.');
        $this->exigerActif();
        $this->exigerOuvert($annee);

        return DB::transaction(function () use ($annee, $auteur) {
            $entiteId = $this->entiteCourante->pourSaisie();
            $budget = BudgetCoges::query()->lockForUpdate()->firstOrCreate(
                ['entite_id' => $entiteId, 'annee_scolaire_id' => $annee->id],
            );
            if ($budget->rapport_valide_le !== null) {
                throw new RegleMetierException('Le rapport de '.$annee->libelle.' est déjà visé.');
            }
            $maintenant = CarbonImmutable::now();
            $pdf = $this->genererPdf($annee, ['par' => $auteur, 'le' => $maintenant]);
            $chemin = 'coges/'.$entiteId.'/rapport-'.str($annee->libelle)->slug().'.pdf';
            Storage::disk('local')->put($chemin, $pdf);
            $budget->update([
                'rapport_valide_le' => $maintenant, 'rapport_valide_par' => $auteur->id,
                'rapport_chemin' => $chemin, 'rapport_empreinte' => hash('sha256', $pdf),
            ]);

            return $budget->refresh();
        });
    }

    /** Reçu d'une recette du COGES, distinct des reçus de l'établissement (RG-ETB-01). */
    public function pdfRecu(OperationCoges $operation): string
    {
        if ($operation->sens !== SensOperationCoges::Recette) {
            throw new RegleMetierException('Seule une recette donne un reçu.');
        }

        return $this->pdf->depuisVue('pdf.coges.recu', [
            'entite' => Entite::query()->findOrFail($operation->entite_id),
            'annee' => AnneeScolaire::query()->findOrFail($operation->annee_scolaire_id),
            'operation' => $operation->loadMissing('auteur'),
            // Même format que le reçu de la caisse : A5, montant en lettres (critique des documents du 20/12/2026).
            'montantEnLettres' => app(MontantEnLettres::class)->formater((int) $operation->montant),
        ], papier: 'a5', numeroterPages: false);
    }

    public function exigerActif(): void
    {
        if (! $this->actif()) {
            throw new RegleMetierException('Le COGES n’est pas activé pour cet établissement : la direction l’active dans l’écran COGES.');
        }
    }

    // --- Interne ----------------------------------------------------------------------------------

    private function creerOperation(AnneeScolaire $annee, SensOperationCoges $sens, CategorieCoges $categorie, string $libelle, int $montant, CarbonImmutable $date, User $auteur, ?string $piece): OperationCoges
    {
        $entiteId = $this->entiteCourante->pourSaisie();
        $numero = 'CG-'.substr($annee->libelle, 0, 4).'-'.str_pad((string) $this->sequences->suivant('recu_coges', $entiteId, $annee->libelle), 6, '0', STR_PAD_LEFT);

        return OperationCoges::query()->create([
            'entite_id' => $entiteId, 'annee_scolaire_id' => $annee->id, 'sens' => $sens, 'categorie' => $categorie,
            'libelle' => mb_substr($libelle, 0, 150), 'montant' => $montant, 'numero' => $numero, 'piece_chemin' => $piece,
            'date_operation' => $date->toDateString(), 'statut' => OperationCoges::VALIDE, 'saisie_par' => $auteur->id,
        ]);
    }

    /** @param  array{par: User, le: CarbonImmutable}|null  $visa */
    private function genererPdf(AnneeScolaire $annee, ?array $visa): string
    {
        return $this->pdf->depuisVue('pdf.coges.rapport', [
            'entite' => Entite::query()->findOrFail($this->entiteCourante->pourSaisie()),
            'annee' => $annee,
            'rapport' => $this->rapport($annee),
            'budget' => $this->budget($annee),
            'membres' => MembreCoges::query()->enMandat()->get()->filter(fn (MembreCoges $m) => $m->fonction->estUnique())->sortBy(fn (MembreCoges $m) => $m->fonction->value)->values(),
            'visa' => $visa,
        ]);
    }

    private function exigerGestion(User $auteur): void
    {
        $this->exigerDroit($auteur, 'coges.gerer', 'Seul le trésorier du COGES tient ses comptes.');
        $this->exigerActif();
    }

    private function exigerDroit(User $auteur, string $permission, string $message): void
    {
        if (! $auteur->can($permission)) {
            throw new RegleMetierException($message);
        }
    }

    private function exigerOuvert(AnneeScolaire $annee): void
    {
        $annee->exigerModifiable();
        if ($this->budget($annee)?->rapport_valide_le !== null) {
            throw new RegleMetierException("Le rapport du COGES de {$annee->libelle} est visé : les comptes de l’année sont arrêtés.");
        }
    }

    private function dateDansAnnee(AnneeScolaire $annee, mixed $saisie): CarbonImmutable
    {
        $date = $this->date($saisie) ?? CarbonImmutable::today();
        if ($date->gt(CarbonImmutable::today())) {
            throw new RegleMetierException('La date de l’opération ne peut pas être dans le futur.');
        }
        if ($date->lt($annee->date_debut) || $date->gt($annee->date_fin)) {
            throw new RegleMetierException("La date doit tomber dans l’année {$annee->libelle} (du {$annee->date_debut->format('d/m/Y')} au {$annee->date_fin->format('d/m/Y')}).");
        }

        return $date;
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
