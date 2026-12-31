<?php

namespace App\Livewire\Gestion;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Finances\Enums\ModeReglement;
use App\Domaine\Gestion\Enums\TypeContrat;
use App\Domaine\Gestion\Modeles\BulletinPaie;
use App\Domaine\Gestion\Modeles\CongePersonnel;
use App\Domaine\Gestion\Modeles\Contrat;
use App\Domaine\Gestion\Modeles\Grade;
use App\Domaine\Gestion\Services\Conges;
use App\Domaine\Gestion\Services\Contrats;
use App\Domaine\Gestion\Services\Grades;
use App\Domaine\Gestion\Services\Paie;
use App\Domaine\Gestion\Services\TauxPaie;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Personnel et paie (GES-06, GES-07) : contrats, fins de contrat à 30 jours, fiches de vacation du
 * mois et liste des permanents déclarés à la CNPS. RG-GES-06 : comptable et directeur seulement.
 * 30/12/2026 : quatre pages au menu (Contrats, Grades, Congés, Salaires), chacune avec ses onglets.
 */
class PersonnelPaie extends Component
{
    use WithFileUploads;

    /** Pages du menu : route, titre et onglets de chacune ; le premier onglet s'ouvre par défaut. */
    public const PAGES = [
        'contrats' => ['route' => 'personnel-paie', 'titre' => 'Contrats', 'onglets' => ['contrats' => 'Contrats', 'echeances' => 'Fins de contrat'],
            'texte' => 'Contrats du personnel et fins de contrat à prévoir.'],
        'grades' => ['route' => 'personnel-paie.grades', 'titre' => 'Grades', 'onglets' => ['grades' => 'Grades'],
            'texte' => 'Grades de l’établissement et montants proposés dans les contrats.'],
        'conges' => ['route' => 'personnel-paie.conges', 'titre' => 'Congés', 'onglets' => ['conges' => 'Congés'],
            'texte' => 'Jours acquis, jours pris et jours restants de chaque personne.'],
        'salaires' => ['route' => 'personnel-paie.salaires', 'titre' => 'Salaires', 'onglets' => ['salaires' => 'Salaires du mois', 'vacations' => 'Vacations du mois', 'cnps' => 'Déclarés à la CNPS', 'taux' => 'Taux de paie'],
            'texte' => 'Bulletins des permanents, fiches des vacataires, déclarations et taux.'],
    ];

    #[Url]
    public string $onglet = 'contrats';

    #[Url]
    public string $mois = '';

    public string $statut = Contrat::ACTIF;

    public string $recherche = '';

    /** contrat | grade | cloture | fiche */
    public ?string $panneau = null;

    #[Locked]
    public ?int $cible = null;

    /** @var array<string, string> */
    public array $contrat = [];

    public ?TemporaryUploadedFile $piece = null;

    /** @var array<string, string> */
    public array $grade = [];

    /** @var array<string, string> */
    public array $conge = [];

    /** @var array<string, mixed> */
    public array $anciennete = [];

    public string $congesParMois = '';

    /** @var array<int, string> contrats à qui appliquer le tarif du grade */
    public array $aAligner = [];

    /** @var array<string, string> */
    public array $cloture = [];

    /** @var array<string, string> */
    public array $retenue = ['libelle' => '', 'montant' => ''];

    public string $modeReglement = 'banque';

    public string $motifRectification = '';

    /** @var list<array<string, string>> */
    public array $primesFixes = [];

    /** @var array<string, string> */
    public array $prime = ['libelle' => '', 'montant' => '', 'type' => 'imposable'];

    /** @var array<string, mixed> */
    public array $tauxSaisie = [];

    public function mount(): void
    {
        $this->authorize('contrats.voir');
        $page = collect(self::PAGES)->firstWhere('route', request()->route()?->getName());
        if ($page !== null && ! isset($page['onglets'][$this->onglet])) {
            // Ancienne adresse (« Personnel et paie » avec tous ses onglets) : la page de cet onglet.
            if ($page['route'] === 'personnel-paie' && $this->page() !== null) {
                $this->redirectRoute($this->page()['route'], ['onglet' => $this->onglet, 'mois' => $this->mois ?: null], navigate: true);
            } else {
                $this->onglet = (string) array_key_first($page['onglets']);
            }
        } elseif ($this->page() === null) {
            $this->onglet = 'contrats';
        }
        if (preg_match('/^\d{4}-\d{2}$/', $this->mois) !== 1) {
            // Les vacations se paient le mois suivant : le mois écoulé par défaut.
            $this->mois = now()->subMonthNoOverflow()->format('Y-m');
        }
        $this->chargerTaux();
    }

    // --- Contrats ---------------------------------------------------------------------------------

    public function nouveauContrat(): void
    {
        $this->authorize('contrats.gerer');
        $this->cible = null;
        $this->contrat = ['personnel_id' => '', 'grade_id' => '', 'type' => TypeContrat::Permanent->value, 'date_debut' => now()->format('Y-m-d'), 'date_fin' => '',
            'salaire_base' => '', 'taux_horaire' => '', 'taux_horaire_lycee' => '', 'numero_cnps' => '', 'declare_cnps_le' => '', 'parts_fiscales' => '1'];
        $this->primesFixes = [];
        $this->piece = null;
        $this->ouvrir('contrat');
    }

    public function modifierContrat(int $id): void
    {
        $this->authorize('contrats.gerer');
        $contrat = Contrat::query()->findOrFail($id);
        $this->cible = $contrat->id;
        $this->contrat = [
            'personnel_id' => (string) $contrat->personnel_id, 'grade_id' => (string) $contrat->grade_id, 'type' => $contrat->type->value,
            'date_debut' => $contrat->date_debut->format('Y-m-d'), 'date_fin' => (string) $contrat->date_fin?->format('Y-m-d'),
            'salaire_base' => (string) $contrat->salaire_base, 'taux_horaire' => (string) $contrat->taux_horaire,
            'taux_horaire_lycee' => (string) $contrat->taux_horaire_lycee,
            'numero_cnps' => (string) $contrat->numero_cnps, 'declare_cnps_le' => (string) $contrat->declare_cnps_le?->format('Y-m-d'),
            'parts_fiscales' => str_replace('.0', '', $contrat->parts_fiscales),
        ];
        $this->primesFixes = array_map(fn (array $p) => ['libelle' => $p['libelle'], 'montant' => (string) $p['montant'], 'type' => $p['type']], $contrat->primes_fixes ?? []);
        $this->piece = null;
        $this->ouvrir('contrat');
    }

    /** Le grade choisi, ou un autre type de contrat, remplit les montants ; ils restent modifiables. */
    public function updatedContrat(mixed $valeur, string $champ): void
    {
        if (! in_array($champ, ['grade_id', 'type'], true) || blank($this->contrat['grade_id'] ?? null)) {
            return;
        }
        $this->authorize('contrats.gerer');
        $type = TypeContrat::tryFrom($this->contrat['type'] ?? '');
        $tarif = $type === null ? [] : (Grade::query()->find((int) $this->contrat['grade_id'])?->tarif($type) ?? []);
        foreach ($tarif as $cle => $montant) {
            $this->contrat[$cle] = (string) $montant;
        }
    }

    // --- Congés (30/12/2026) ----------------------------------------------------------------------

    public function ouvrirConge(int $contratId): void
    {
        $this->authorize('contrats.gerer');
        $this->cible = Contrat::query()->findOrFail($contratId)->id;
        $this->conge = ['du' => '', 'au' => '', 'jours' => ''];
        $this->ouvrir('conge');
    }

    /** Les dates choisies proposent le nombre de jours (lundi à samedi) ; il reste modifiable. */
    public function updatedConge(mixed $valeur, string $champ): void
    {
        if ($champ === 'jours' || blank($this->conge['du'] ?? '') || blank($this->conge['au'] ?? '')) {
            return;
        }
        $du = CarbonImmutable::make($this->conge['du']);
        $au = CarbonImmutable::make($this->conge['au']);
        $this->conge['jours'] = $du !== null && $au !== null && $au->gte($du) ? (string) Conges::joursOuvrables($du, $au) : '';
    }

    public function noterConge(Conges $conges): void
    {
        $this->executer(fn () => $conges->noter(Contrat::query()->findOrFail($this->cible), AnneeScolaire::active() ?? throw new RegleMetierException('Aucune année scolaire active.'),
            $this->conge['du'] ?? '', $this->conge['au'] ?? '', $this->conge['jours'] ?? '', $this->utilisateur()), 'Congé noté.');
    }

    public function annulerConge(Conges $conges, int $id): void
    {
        $this->authorize('contrats.gerer');
        $conges->annuler(CongePersonnel::query()->findOrFail($id), $this->utilisateur());
        $this->dispatch('notifier', message: 'Congé annulé : ses jours sont rendus.');
    }

    public function enregistrerAnciennete(TauxPaie $taux, Conges $conges): void
    {
        try {
            $taux->enregistrerAnciennete($this->anciennete, $this->utilisateur());
            $conges->reglerJoursParMois($this->congesParMois, $this->utilisateur());
        } catch (RegleMetierException $erreur) {
            $this->addError('anciennete', $erreur->getMessage());

            return;
        }
        $this->resetErrorBag();
        $this->dispatch('notifier', message: 'Réglages enregistrés. Préparez de nouveau les bulletins du mois encore en préparation.');
    }

    // --- Grades (30/12/2026) ----------------------------------------------------------------------

    public function nouveauGrade(): void
    {
        $this->authorize('contrats.gerer');
        $this->cible = null;
        $this->grade = ['libelle' => '', 'salaire_base' => '', 'taux_horaire' => '', 'taux_horaire_lycee' => ''];
        $this->ouvrir('grade');
    }

    public function modifierGrade(int $id): void
    {
        $this->authorize('contrats.gerer');
        $grade = Grade::query()->findOrFail($id);
        $this->cible = $grade->id;
        $this->grade = ['libelle' => $grade->libelle, 'salaire_base' => (string) $grade->salaire_base,
            'taux_horaire' => (string) $grade->taux_horaire, 'taux_horaire_lycee' => (string) $grade->taux_horaire_lycee];
        $this->ouvrir('grade');
    }

    public function enregistrerGrade(Grades $grades): void
    {
        try {
            $grade = $grades->enregistrer($this->cible ? Grade::query()->findOrFail($this->cible) : null, $this->grade, $this->utilisateur());
        } catch (RegleMetierException $erreur) {
            $this->addError('panneau', $erreur->getMessage());

            return;
        }
        $this->fermerPanneau();
        $this->dispatch('notifier', message: 'Grade enregistré.');
        // Le tarif a changé : les contrats concernés ne bougent pas seuls, l'écran propose de les mettre à jour.
        if ($grades->ecarts($grade, $this->utilisateur())->isNotEmpty()) {
            $this->ouvrirEcarts($grade->id);
        }
    }

    public function ouvrirEcarts(int $id): void
    {
        $this->authorize('contrats.gerer');
        $this->cible = Grade::query()->findOrFail($id)->id;
        $this->aAligner = [];
        $this->ouvrir('ecarts');
    }

    public function appliquerGrade(Grades $grades): void
    {
        try {
            $nombre = $grades->appliquer(Grade::query()->findOrFail($this->cible), $this->aAligner, $this->utilisateur());
        } catch (RegleMetierException $erreur) {
            $this->addError('panneau', $erreur->getMessage());

            return;
        }
        $this->fermerPanneau();
        $this->dispatch('notifier', message: $nombre.' contrat(s) mis au tarif du grade. Préparez de nouveau les fiches du mois encore en préparation.');
    }

    public function basculerGrade(Grades $grades, int $id): void
    {
        $this->authorize('contrats.gerer');
        $grade = $grades->basculer(Grade::query()->findOrFail($id), $this->utilisateur());
        $this->dispatch('notifier', message: $grade->actif ? 'Grade de nouveau proposé.' : 'Grade retiré : il n’est plus proposé, les contrats en cours le gardent.');
    }

    public function enregistrerContrat(Contrats $contrats): void
    {
        $this->authorize('contrats.gerer');
        $this->validate(['piece' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120']], [
            'piece.mimes' => 'Joignez le contrat en PDF, ou sa photo en JPG ou PNG.',
            'piece.max' => 'La pièce ne doit pas dépasser 5 Mo.',
        ]);
        $this->executer(function () use ($contrats) {
            $existant = $this->cible ? Contrat::query()->findOrFail($this->cible) : null;
            $personnel = Personnel::query()->find((int) ($existant->personnel_id ?? $this->contrat['personnel_id'] ?? 0))
                ?? throw new RegleMetierException('Choisissez la personne concernée.');
            $chemin = $this->piece?->store('contrats', 'local');
            $contrats->enregistrer($personnel, $existant, $this->contrat + ['primes_fixes' => $this->primesFixes], $this->utilisateur(), $chemin ?: null);
        }, 'Contrat enregistré.');
    }

    public function ajouterLignePrime(): void
    {
        $this->primesFixes[] = ['libelle' => '', 'montant' => '', 'type' => 'imposable'];
    }

    public function retirerLignePrime(int $rang): void
    {
        unset($this->primesFixes[$rang]);
        $this->primesFixes = array_values($this->primesFixes);
    }

    public function ouvrirCloture(int $id): void
    {
        $this->authorize('contrats.gerer');
        $contrat = Contrat::query()->findOrFail($id);
        $this->cible = $contrat->id;
        $this->cloture = ['statut' => Contrat::TERMINE, 'date' => ($contrat->date_fin ?? now())->format('Y-m-d'), 'motif' => ''];
        $this->ouvrir('cloture');
    }

    public function cloturer(Contrats $contrats): void
    {
        try {
            $fiches = $contrats->cloturer(Contrat::query()->findOrFail($this->cible), $this->cloture['statut'] ?? '', $this->cloture['date'] ?? '',
                $this->cloture['motif'] ?? null, $this->utilisateur())['fiches'];
        } catch (RegleMetierException $erreur) {
            $this->addError('panneau', $erreur->getMessage());

            return;
        }
        $this->fermerPanneau();
        // Clôture en retard : ce que la paie a fait des fiches après la date de fin.
        $this->dispatch('notifier', message: 'Contrat clôturé.'
            .($fiches['enlevees'] ? ' '.$fiches['enlevees'].' fiche(s) de paie en préparation après la date de fin enlevée(s).' : '')
            .($fiches['recalculees'] ? ' '.$fiches['recalculees'].' fiche(s) en préparation recalculée(s) jusqu’à la date de fin.' : '')
            .($fiches['a_rectifier'] ? ' Attention : '.$fiches['a_rectifier'].' fiche(s) déjà validée(s) ou payée(s) au-delà de la date de fin : rectifiez-les dans « Salaires du mois » ou « Vacations du mois ».' : ''));
    }

    // --- Fiches de vacation -----------------------------------------------------------------------

    public function preparer(Paie $paie): void
    {
        try {
            $bilan = $this->onglet === 'salaires' ? $paie->preparerSalaires($this->mois, $this->utilisateur()) : $paie->preparerVacations($this->mois, $this->utilisateur());
        } catch (RegleMetierException $erreur) {
            $this->addError('mois', $erreur->getMessage());

            return;
        }
        $this->resetErrorBag();
        $this->dispatch('notifier', message: $bilan['preparees'].($this->onglet === 'salaires' ? ' bulletin(s) préparé(s).' : ' fiche(s) préparée(s) d’après les heures effectuées.')
            .($bilan['figees'] ? ' '.$bilan['figees'].' fiche(s) déjà validée(s), inchangée(s).' : '')
            .($bilan['enlevees'] ? ' '.$bilan['enlevees'].' fiche(s) en préparation enlevée(s) : leur contrat a pris fin avant ce mois.' : ''));
    }

    public function ouvrirFiche(int $id): void
    {
        $this->authorize('paie.voir');
        $this->cible = BulletinPaie::query()->findOrFail($id)->id;
        $this->retenue = ['libelle' => '', 'montant' => ''];
        $this->prime = ['libelle' => '', 'montant' => '', 'type' => 'imposable'];
        $this->modeReglement = ModeReglement::Banque->value;
        $this->motifRectification = '';
        $this->ouvrir('fiche');
    }

    public function ajouterRetenue(Paie $paie): void
    {
        $this->agirSurFiche(function () use ($paie) {
            $paie->ajouterRetenue($this->fiche(), $this->retenue['libelle'] ?? '', $this->retenue['montant'] ?? '', $this->utilisateur());
            $this->retenue = ['libelle' => '', 'montant' => ''];
        }, 'Retenue ajoutée.');
    }

    public function retirerRetenue(Paie $paie, int $rang): void
    {
        $this->agirSurFiche(fn () => $paie->retirerRetenue($this->fiche(), $rang, $this->utilisateur()), 'Retenue retirée.');
    }

    public function ajouterPrime(Paie $paie): void
    {
        $this->agirSurFiche(function () use ($paie) {
            $paie->ajouterPrime($this->fiche(), $this->prime['libelle'] ?? '', $this->prime['montant'] ?? '', $this->prime['type'] ?? '', $this->utilisateur());
            $this->prime = ['libelle' => '', 'montant' => '', 'type' => 'imposable'];
        }, 'Prime ajoutée.');
    }

    public function retirerPrime(Paie $paie, int $rang): void
    {
        $this->agirSurFiche(fn () => $paie->retirerPrime($this->fiche(), $rang, $this->utilisateur()), 'Prime retirée.');
    }

    // --- Taux de la paie (D22) --------------------------------------------------------------------

    public function ajouterTranche(): void
    {
        $this->tauxSaisie['its_bareme'][] = ['', ''];
    }

    public function enregistrerTaux(TauxPaie $taux): void
    {
        $saisie = $this->tauxSaisie;
        $saisie['its_ricf'] = collect($saisie['its_ricf'] ?? [])->filter(fn (array $l) => trim((string) ($l['parts'] ?? '')) !== '')
            ->mapWithKeys(fn (array $l) => [str_replace(',', '.', trim((string) $l['parts'])) => $l['montant'] ?? ''])->all();
        $saisie['its_bareme'] = array_values(array_filter($saisie['its_bareme'] ?? [], fn (array $t) => trim((string) ($t[0] ?? '')) !== '' || trim((string) ($t[1] ?? '')) !== ''));
        try {
            $taux->enregistrer($saisie, $this->utilisateur());
        } catch (RegleMetierException $erreur) {
            $this->addError('taux', $erreur->getMessage());

            return;
        }
        $this->resetErrorBag();
        $this->chargerTaux();
        $this->dispatch('notifier', message: 'Taux enregistrés. Ils restent à faire valider par un expert-comptable.');
    }

    public function confirmerTaux(TauxPaie $taux): void
    {
        try {
            $taux->confirmer($this->utilisateur());
        } catch (RegleMetierException $erreur) {
            $this->addError('taux', $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: 'Vérification des taux confirmée : la mention « à valider » disparaît des prochains bulletins.');
    }

    public function valider(Paie $paie): void
    {
        $this->agirSurFiche(fn () => $paie->valider($this->fiche(), $this->utilisateur()), 'Fiche validée : elle est figée et peut être imprimée.');
    }

    public function payer(Paie $paie): void
    {
        $this->agirSurFiche(function () use ($paie) {
            $mode = ModeReglement::tryFrom($this->modeReglement) ?? throw new RegleMetierException('Choisissez le mode de règlement.');
            $paie->payer($this->fiche(), $mode, $this->utilisateur());
        }, 'Paiement enregistré dans les dépenses.');
    }

    public function rectifier(Paie $paie): void
    {
        $this->agirSurFiche(function () use ($paie) {
            $this->cible = $paie->rectifier($this->fiche(), $this->motifRectification, $this->utilisateur())->id;
            $this->motifRectification = '';
        }, 'Fiche rectificative créée : vérifiez-la, puis faites-la valider.');
    }

    public function fermerPanneau(): void
    {
        $this->panneau = null;
        $this->cible = null;
        $this->piece = null;
        $this->aAligner = [];
        $this->resetErrorBag();
    }

    public function render(Contrats $contrats, Paie $paie, Grades $grades)
    {
        $utilisateur = $this->utilisateur();
        $fiche = $this->panneau === 'fiche' && $this->cible
            ? BulletinPaie::query()->with(['personnel', 'contrat', 'depense', 'remplace', 'validePar'])->find($this->cible) : null;

        $annee = AnneeScolaire::active();
        $gradeCible = in_array($this->panneau, ['grade', 'ecarts'], true) && $this->cible ? Grade::query()->find($this->cible) : null;
        $gradesProposes = $this->panneau === 'contrat' ? $grades->liste($utilisateur, true) : collect();

        $page = $this->page() ?? self::PAGES['contrats'];

        return view('livewire.gestion.personnel-paie', [
            'page' => $page,
            'conges' => $this->onglet === 'conges' && $annee !== null ? app(Conges::class)->bilan($annee, $utilisateur) : collect(),
            'anneeConges' => $annee,
            'grades' => $this->onglet === 'grades' ? $grades->liste($utilisateur) : collect(),
            'gradesProposes' => $gradesProposes,
            'gradeCible' => $gradeCible,
            'ecarts' => $this->panneau === 'ecarts' && $gradeCible ? $grades->ecarts($gradeCible, $utilisateur) : collect(),
            'contrats' => $this->onglet === 'contrats' ? $contrats->liste($utilisateur, $this->statut, $this->recherche) : collect(),
            'echeances' => $contrats->aEcheance($utilisateur),
            'clos' => $this->onglet === 'echeances' ? $contrats->clos($utilisateur) : collect(),
            'fiches' => in_array($this->onglet, ['vacations', 'salaires'], true) && $utilisateur->can('paie.voir') && preg_match('/^\d{4}-\d{2}$/', $this->mois) === 1
                ? $paie->fichesDuMois($this->mois, $utilisateur, $this->onglet === 'vacations') : collect(),
            'tauxValides' => app(TauxPaie::class)->valides(),
            'declares' => $this->onglet === 'cnps' ? $contrats->declaresCnps($utilisateur) : collect(),
            'personnels' => $this->panneau === 'contrat' && $this->cible === null
                ? Personnel::query()->deLEntiteCourante()->where('actif', true)->orderBy('nom')->orderBy('prenoms')->get() : collect(),
            'contratCible' => in_array($this->panneau, ['contrat', 'cloture', 'conge'], true) && $this->cible ? Contrat::query()->with(['personnel', 'grade'])->find($this->cible) : null,
            'fiche' => $fiche,
            'moisFiche' => $fiche ? $paie->moisEnTexte($fiche->mois) : '',
            'libelleMois' => preg_match('/^\d{4}-\d{2}$/', $this->mois) === 1 ? $paie->moisEnTexte($this->mois) : '',
        ])->title($page['titre']);
    }

    // --- Interne ----------------------------------------------------------------------------------

    /** @return array{route: string, titre: string, onglets: array<string, string>, texte: string}|null page de l'onglet ouvert */
    private function page(): ?array
    {
        return collect(self::PAGES)->first(fn (array $page) => isset($page['onglets'][$this->onglet]));
    }

    private function chargerTaux(): void
    {
        $taux = app(TauxPaie::class)->taux();
        $taux['its_bareme'] = array_map(fn (array $t) => [$t[0] === null ? '' : (string) $t[0], str_replace('.', ',', $t[1])], $taux['its_bareme']);
        $taux['its_ricf'] = collect($taux['its_ricf'])->map(fn ($montant, $parts) => ['parts' => str_replace('.', ',', (string) $parts), 'montant' => (string) $montant])->values()->all();
        foreach (['cnps_retraite_salarie', 'cnps_retraite_employeur', 'cnps_prestations_familiales', 'cnps_accident_travail', 'its_employeur', 'taxe_apprentissage', 'formation_continue'] as $cle) {
            $taux[$cle] = str_replace('.', ',', $taux[$cle]);
        }
        foreach (['cnps_retraite_plafond', 'cnps_plafond_pf_at', 'transport_exonere'] as $cle) {
            $taux[$cle] = (string) $taux[$cle];
        }
        $this->tauxSaisie = $taux;
        $this->anciennete = array_map(fn ($v) => is_bool($v) ? $v : str_replace('.', ',', (string) $v), app(TauxPaie::class)->anciennete());
        $this->congesParMois = str_replace('.', ',', app(Conges::class)->joursParMois());
    }

    private function fiche(): BulletinPaie
    {
        return BulletinPaie::query()->findOrFail($this->cible);
    }

    private function ouvrir(string $panneau): void
    {
        $this->resetErrorBag();
        $this->panneau = $panneau;
    }

    /** Action sur la fiche ouverte : le panneau reste ouvert pour suivre son nouvel état. */
    private function agirSurFiche(callable $action, string $message): void
    {
        try {
            $action();
        } catch (RegleMetierException $erreur) {
            $this->addError('panneau', $erreur->getMessage());

            return;
        }
        $this->resetErrorBag();
        $this->dispatch('notifier', message: $message);
    }

    private function executer(callable $action, string $message): void
    {
        try {
            $action();
        } catch (RegleMetierException $erreur) {
            $this->addError('panneau', $erreur->getMessage());

            return;
        }
        $this->fermerPanneau();
        $this->dispatch('notifier', message: $message);
    }

    private function utilisateur(): User
    {
        $utilisateur = Auth::user();
        abort_unless($utilisateur instanceof User, 403);

        return $utilisateur;
    }
}
