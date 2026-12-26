<?php

namespace App\Livewire\EmploisDuTemps;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\EmploisDuTemps\Modeles\CoursPlanifie;
use App\Domaine\EmploisDuTemps\Modeles\Creneau;
use App\Domaine\EmploisDuTemps\Modeles\EmploiDuTemps;
use App\Domaine\EmploisDuTemps\Services\EmploisDuTemps;
use App\Domaine\EmploisDuTemps\Services\Publication;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Pedagogie\Modeles\Programme;
use App\Domaine\Pedagogie\Modeles\Salle;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Parametres;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Emplois du temps (ENS-01) : grille par classe (saisie du censeur), par enseignant et par
 * salle ; versions datées et publication ; créneaux de l'établissement. L'enseignant n'y voit
 * que le sien, publié.
 */
#[Title('Emplois du temps')]
class Grille extends Component
{
    #[Url(as: 'edt', except: null)]
    public ?int $emploiId = null;

    /** classe | enseignant | salle | creneaux | generation */
    #[Url(except: 'classe')]
    public string $vue = 'classe';

    #[Url(except: null)]
    public ?int $cible = null;

    /** null | emploi | cours | creneau */
    public ?string $panneau = null;

    /** @var array<string, mixed> */
    public array $emploi = [];

    /** @var array<string, mixed> */
    public array $cours = [];

    #[Locked]
    public ?int $coursId = null;

    /** @var array<string, mixed> */
    public array $creneau = [];

    #[Locked]
    public ?int $creneauId = null;

    public bool $nouvelleVersion = false;

    public function mount(): void
    {
        $utilisateur = $this->auteur();
        abort_unless($utilisateur->can('emplois-du-temps.voir') || $utilisateur->can('emplois-du-temps.mien'), 403);
        if (! $utilisateur->can('emplois-du-temps.voir')) {
            // L'enseignant : son emploi du temps, sans choix de vue.
            $this->vue = 'enseignant';
            $this->cible = $utilisateur->personnel_id;
        }
    }

    public function updatedVue(): void
    {
        if (! $this->auteur()->can('emplois-du-temps.voir')) {
            $this->vue = 'enseignant';
        }
        if (in_array($this->vue, ['creneaux', 'generation'], true) && ! $this->auteur()->can('emplois-du-temps.gerer')) {
            $this->vue = 'classe';
        }
        $this->cible = null;
        $this->panneau = null;
    }

    /**
     * Changement d'onglet demandé par un écran inclus : « Corriger » des créneaux dans la préparation
     * de la génération. La préparation est dans Calcul, lui-même dans la grille : son `$parent` est
     * Calcul, qui n'a pas de `vue` (PublicPropertyNotFoundException) ; d'où l'événement.
     */
    #[On('afficher-vue')]
    public function afficherVue(string $vue): void
    {
        if (! in_array($vue, ['classe', 'enseignant', 'salle', 'creneaux', 'generation'], true)) {
            return;
        }
        $this->vue = $vue;
        $this->updatedVue();
    }

    public function updatedEmploiId(): void
    {
        $this->panneau = null;
    }

    // ── Versions ──────────────────────────────────────────────

    public function nouvelEmploi(bool $copier = false): void
    {
        $this->authorize('emplois-du-temps.gerer');
        $this->resetErrorBag();
        $annee = AnneeScolaire::active();
        $actuel = $this->emploiChoisi();
        $this->nouvelleVersion = $copier && $actuel !== null;
        $debut = $this->nouvelleVersion ? CarbonImmutable::today()->next('Monday') : ($annee->date_debut ?? CarbonImmutable::today());
        $this->emploi = [
            'libelle' => $this->nouvelleVersion ? 'Emploi du temps à partir du '.$debut->format('d/m/Y') : 'Emploi du temps '.($annee->libelle ?? ''),
            'valide_du' => $debut->toDateString(), 'valide_au' => '', 'alternance' => (bool) ($actuel->alternance ?? false), 'lundi_semaine_a' => '',
        ];
        $this->panneau = 'emploi';
    }

    public function modifierEmploi(): void
    {
        $this->authorize('emplois-du-temps.gerer');
        $emploi = $this->emploiChoisi() ?? abort(404);
        $this->resetErrorBag();
        $this->nouvelleVersion = false;
        $this->emploi = [
            'id' => $emploi->id, 'libelle' => $emploi->libelle, 'valide_du' => $emploi->valide_du->toDateString(),
            'valide_au' => $emploi->valide_au?->toDateString() ?? '', 'alternance' => $emploi->alternance,
            'lundi_semaine_a' => $emploi->lundi_semaine_a?->toDateString() ?? '',
        ];
        $this->panneau = 'emploi';
    }

    public function enregistrerEmploi(EmploisDuTemps $service, EntiteCourante $entite): void
    {
        $this->authorize('emplois-du-temps.gerer');
        $this->resetErrorBag();
        try {
            if (isset($this->emploi['id'])) {
                $service->modifier(EmploiDuTemps::query()->findOrFail($this->emploi['id']), $this->emploi, $this->auteur());
                $message = 'Emploi du temps modifié.';
            } else {
                $copie = $this->nouvelleVersion ? $this->emploiChoisi()?->load('cours') : null;
                $this->emploiId = $service->creer($this->emploi, $entite->pourSaisie(), $this->auteur(), $copie)->id;
                $message = $copie ? 'Nouvelle version créée avec les cours de la précédente : ajustez-la, puis publiez-la.' : 'Emploi du temps créé : placez les cours, puis publiez-le.';
            }
        } catch (RegleMetierException $erreur) {
            $this->addError('emploi', $erreur->getMessage());

            return;
        }
        $this->panneau = null;
        $this->dispatch('notifier', message: $message);
    }

    /** @param  bool  $demain  la date d'effet annoncée (demain) a été confirmée dans la fenêtre */
    public function publier(EmploisDuTemps $service, bool $demain = false): void
    {
        $this->authorize('emplois-du-temps.gerer');
        $this->executer(fn () => $service->publier($this->emploiChoisi() ?? abort(404), $this->auteur(), null, $demain), 'Emploi du temps publié : les enseignants, les parents et l’appel l’utilisent désormais.');
    }

    public function supprimerEmploi(EmploisDuTemps $service): void
    {
        $this->authorize('emplois-du-temps.gerer');
        if ($this->executer(fn () => $service->supprimer($this->emploiChoisi() ?? abort(404), $this->auteur()), 'Brouillon supprimé.')) {
            $this->emploiId = null;
        }
    }

    public function suivreAffectations(EmploisDuTemps $service): void
    {
        $this->authorize('emplois-du-temps.gerer');
        $resultat = $service->suivreAffectations($this->emploiChoisi() ?? abort(404), $this->auteur());
        $this->dispatch('notifier', ton: $resultat['refuses'] === [] ? 'succes' : 'erreur',
            message: $resultat['faits'].' cours mis à jour.'.($resultat['refuses'] !== [] ? ' En conflit : '.implode(' ; ', $resultat['refuses']) : ''));
    }

    // ── Cours ─────────────────────────────────────────────────

    public function case(int $jour, int $creneauId, ?int $coursId = null): void
    {
        $this->authorize('emplois-du-temps.gerer');
        $emploi = $this->emploiChoisi() ?? abort(404);
        $this->resetErrorBag();
        if ($emploi->estPublie()) {
            $this->dispatch('notifier', ton: 'erreur', message: 'Cet emploi du temps est publié : ses cours ne changent plus. Créez une nouvelle version à partir de la date voulue.');

            return;
        }
        $existant = $coursId ? CoursPlanifie::query()->where('emploi_du_temps_id', $emploi->id)->find($coursId) : null;
        $classe = $existant ? Classe::query()->find($existant->classe_id) : ($this->vue === 'classe' ? Classe::query()->find($this->cible) : null);
        if ($classe === null) {
            return;
        }
        // Un cours de deux heures s'ouvre en entier : du premier au dernier de ses créneaux.
        $bloc = $existant ? app(EmploisDuTemps::class)->bloc($existant) : null;
        $this->coursId = $existant?->id;
        $this->cours = [
            'classe_id' => $classe->id, 'jour' => $existant->jour ?? $jour,
            'creneau_id' => $bloc?->first()->creneau_id ?? $creneauId, 'creneau_fin_id' => $bloc?->last()->creneau_id ?? $creneauId,
            'matiere_id' => $existant?->matiere_id, 'salle_id' => $existant ? $existant->salle_id : $classe->salle_id, 'semaine' => $existant->semaine ?? '',
        ];
        $this->panneau = 'cours';
    }

    /** Changer l'heure de début déplace le cours en gardant sa durée (raccourcie avant une longue pause). */
    public function updatingCours(mixed $valeur, string $cle): void
    {
        $emploi = $this->emploiChoisi();
        if ($cle !== 'creneau_id' || $emploi === null) {
            return;
        }
        $service = app(EmploisDuTemps::class);
        try {
            $duree = count($service->plage($emploi, (int) ($this->cours['creneau_id'] ?? 0), (int) ($this->cours['creneau_fin_id'] ?? 0)));
        } catch (RegleMetierException) {
            $duree = 1;
        }
        $fins = $service->finsPossibles($emploi, (int) $valeur);
        $this->cours['creneau_fin_id'] = $fins === [] ? null : $fins[min($duree, count($fins)) - 1]->id;
    }

    /**
     * L'EPS : elle ne garde pas la salle de la classe (un terrain, ou sans salle) et se place
     * d'office sur 2 h, sa séance unique de la semaine.
     */
    public function updatedCours(mixed $valeur, string $cle): void
    {
        if ($cle !== 'matiere_id' || ! Matiere::query()->find((int) $valeur)?->estEps()) {
            return;
        }
        if (($this->cours['salle_id'] ?? null) && ! Salle::query()->find((int) $this->cours['salle_id'])?->typeSalle()->accueilleEps()) {
            $this->cours['salle_id'] = null;
        }
        $emploi = $this->emploiChoisi();
        if ($emploi !== null && (int) ($this->cours['creneau_fin_id'] ?? 0) === (int) ($this->cours['creneau_id'] ?? 0)) {
            $fins = app(EmploisDuTemps::class)->finsPossibles($emploi, (int) ($this->cours['creneau_id'] ?? 0));
            if (count($fins) > 1) {
                $this->cours['creneau_fin_id'] = $fins[1]->id;
            }
        }
    }

    public function placer(EmploisDuTemps $service): void
    {
        $this->authorize('emplois-du-temps.gerer');
        $this->resetErrorBag();
        $emploi = $this->emploiChoisi() ?? abort(404);
        try {
            $existant = $this->coursId ? CoursPlanifie::query()->where('emploi_du_temps_id', $emploi->id)->findOrFail($this->coursId) : null;
            $service->placer($emploi, $this->cours, $this->auteur(), $existant);
        } catch (RegleMetierException $erreur) {
            $this->addError('cours', $erreur->getMessage());

            return;
        }
        $this->panneau = null;
        $this->dispatch('notifier', message: $this->coursId ? 'Cours modifié.' : 'Cours placé.');
    }

    public function retirerCours(EmploisDuTemps $service): void
    {
        $this->authorize('emplois-du-temps.gerer');
        $emploi = $this->emploiChoisi() ?? abort(404);
        $cours = CoursPlanifie::query()->where('emploi_du_temps_id', $emploi->id)->findOrFail($this->coursId);
        if ($this->executer(fn () => $service->retirer($cours, $this->auteur()), 'Cours retiré de la grille.')) {
            $this->panneau = null;
        }
    }

    public function epinglerCours(EmploisDuTemps $service): void
    {
        $this->authorize('emplois-du-temps.gerer');
        $emploi = $this->emploiChoisi() ?? abort(404);
        $cours = CoursPlanifie::query()->where('emploi_du_temps_id', $emploi->id)->findOrFail($this->coursId);
        $this->executer(fn () => $service->epingler($cours, ! $cours->epingle, $this->auteur()),
            $cours->epingle ? 'Cours libéré : le calcul pourra le déplacer.' : 'Cours épinglé : le calcul ne le déplacera pas.');
    }

    // ── Créneaux ──────────────────────────────────────────────

    public function editerCreneau(?int $id = null): void
    {
        $this->authorize('emplois-du-temps.gerer');
        $this->resetErrorBag();
        $existant = $id ? Creneau::query()->findOrFail($id) : null;
        $this->creneauId = $existant?->id;
        $this->creneau = ['libelle' => $existant->libelle ?? '', 'heure_debut' => $existant?->debut() ?? '', 'heure_fin' => $existant?->fin() ?? ''];
        $this->panneau = 'creneau';
    }

    public function enregistrerCreneau(EmploisDuTemps $service, EntiteCourante $entite): void
    {
        $this->authorize('emplois-du-temps.gerer');
        $this->resetErrorBag();
        try {
            $service->enregistrerCreneau($this->creneau, $entite->pourSaisie(), $this->auteur(), $this->creneauId ? Creneau::query()->findOrFail($this->creneauId) : null);
        } catch (RegleMetierException $erreur) {
            $this->addError('creneau', $erreur->getMessage());

            return;
        }
        $this->panneau = null;
        $this->dispatch('notifier', message: 'Créneau enregistré.');
    }

    public function supprimerCreneau(EmploisDuTemps $service): void
    {
        $this->authorize('emplois-du-temps.gerer');
        if ($this->executer(fn () => $service->supprimerCreneau(Creneau::query()->findOrFail($this->creneauId), $this->auteur()), 'Créneau supprimé.')) {
            $this->panneau = null;
        }
    }

    public function creneauxHabituels(EmploisDuTemps $service, EntiteCourante $entite): void
    {
        $this->authorize('emplois-du-temps.gerer');
        $this->executer(fn () => $service->creneauxHabituels($entite->pourSaisie(), $this->auteur()), 'Créneaux habituels créés : ajustez-les si vos horaires diffèrent.');
    }

    public function fermerPanneau(): void
    {
        $this->panneau = null;
    }

    private function executer(callable $action, string $succes): bool
    {
        try {
            $action();
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return false;
        }
        $this->dispatch('notifier', message: $succes);

        return true;
    }

    /**
     * Les versions visibles : toutes pour qui les gère, les publiées pour les autres. Une version
     * terminée (remplacée par la suivante) se retire d'elle-même : seul le super administrateur la voit encore.
     */
    private function versions()
    {
        $annee = AnneeScolaire::active();
        $aujourdhui = CarbonImmutable::today()->toDateString();

        return EmploiDuTemps::query()->where('annee_scolaire_id', $annee->id ?? 0)
            ->when(! $this->auteur()->can('emplois-du-temps.gerer'), fn ($q) => $q->whereNotNull('publie_le'))
            ->when(! app(Comptes::class)->estSuperAdministrateur($this->auteur()), fn ($q) => $q
                ->where(fn ($q) => $q->whereNull('publie_le')->orWhereNull('valide_au')->orWhere('valide_au', '>=', $aujourdhui)))
            ->orderByDesc('valide_du')->get();
    }

    private function emploiChoisi(): ?EmploiDuTemps
    {
        $versions = $this->versions();
        if ($this->emploiId !== null && ($choisi = $versions->firstWhere('id', $this->emploiId)) !== null) {
            return $choisi;
        }
        $aujourdhui = CarbonImmutable::today();

        // Par défaut : la version publiée valable aujourd'hui, sinon la prochaine publiée, sinon la plus récente.
        return $versions->first(fn (EmploiDuTemps $e) => $e->estPublie() && $e->couvre($aujourdhui))
            ?? $versions->filter(fn (EmploiDuTemps $e) => $e->estPublie() && $e->valide_du->gt($aujourdhui))->sortBy('valide_du')->first()
            ?? $versions->first();
    }

    private function auteur(): User
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }

        return $utilisateur;
    }

    public function render(EmploisDuTemps $service, Parametres $parametres, EntiteCourante $entite)
    {
        $utilisateur = $this->auteur();
        $gestion = $utilisateur->can('emplois-du-temps.gerer');
        $versions = $this->versions();
        $emploi = $this->emploiChoisi();
        $this->emploiId = $emploi?->id;
        $annee = AnneeScolaire::active();
        $entiteId = $entite->principale();

        $choix = match ($this->vue) {
            'classe' => Classe::query()->with('niveau')->where('annee_scolaire_id', $annee->id ?? 0)->where('archivee', false)->get()
                ->sortBy(fn (Classe $c) => [$c->niveau->ordre, $c->nom])->mapWithKeys(fn (Classe $c) => [$c->id => $c->nom])->all(),
            'enseignant' => $utilisateur->can('emplois-du-temps.voir')
                ? Personnel::query()->whereIn('id', $emploi?->cours()->distinct()->pluck('personnel_id') ?? [])->orderBy('nom')->get()
                    ->mapWithKeys(fn (Personnel $p) => [$p->id => $p->nomComplet()])->all()
                : [],
            'salle' => Salle::query()->orderBy('nom')->pluck('nom', 'id')->all(),
            default => [],
        };
        // Par salle : nombre de séances de la version dans chaque salle ; aucune, on montre la version qui en a.
        $seancesParSalle = $this->vue === 'salle' && $emploi ? $emploi->cours()->whereNotNull('salle_id')->groupBy('salle_id')->pluck(DB::raw('count(*)'), 'salle_id')->all() : [];
        if ($this->vue === 'salle') {
            foreach ($choix as $id => $nom) {
                $n = (int) ($seancesParSalle[$id] ?? 0);
                $choix[$id] = $nom.' · '.($n > 0 ? $n.' séance'.($n > 1 ? 's' : '') : 'libre');
            }
        }
        $versionAvecSalles = $this->vue === 'salle' && $emploi && $seancesParSalle === []
            ? $versions->filter(fn (EmploiDuTemps $v) => $v->id !== $emploi->id)->sortByDesc('id')
                ->first(fn (EmploiDuTemps $v) => $v->cours()->whereNotNull('salle_id')->exists())
            : null;
        if (in_array($this->vue, ['creneaux', 'generation'], true) && ! $gestion) {
            $this->vue = 'classe';
        }
        if (! in_array($this->vue, ['creneaux', 'generation'], true) && $utilisateur->can('emplois-du-temps.voir') && ($this->cible === null || ! array_key_exists($this->cible, $choix))) {
            $this->cible = array_key_first($choix);
        }

        $cours = $emploi && $this->cible && ! in_array($this->vue, ['creneaux', 'generation'], true) ? $service->grille($emploi, $this->vue, $this->cible) : collect();
        $classeEnCours = $this->panneau === 'cours' ? Classe::query()->find($this->cours['classe_id'] ?? 0) : null;
        // L'EPS : seulement les terrains (et salles polyvalentes), ou sans salle.
        $coursEps = $classeEnCours !== null && (bool) Matiere::query()->find((int) ($this->cours['matiere_id'] ?? 0))?->estEps();
        $salles = Salle::query()->orderBy('nom')->get();
        $creneaux = $service->creneaux($entiteId);
        $cases = $service->parCase($cours);
        $secondCours = $this->secondCours($cases, $emploi);

        // Panneau du cours : les fins possibles après le début choisi, et la durée qui en résulte.
        $fins = $classeEnCours && $emploi ? $service->finsPossibles($emploi, (int) ($this->cours['creneau_id'] ?? 0)) : [];
        $fin = collect($fins)->firstWhere('id', (int) ($this->cours['creneau_fin_id'] ?? 0));
        $duree = null;
        if ($fin !== null && $fins !== []) {
            [$h1, $m1] = array_map('intval', explode(':', $fins[0]->heure_debut));
            [$h2, $m2] = array_map('intval', explode(':', $fin->heure_fin));
            $minutes = ($h2 * 60 + $m2) - ($h1 * 60 + $m1);
            $seances = array_search($fin, $fins, true) + 1;
            $duree = intdiv($minutes, 60).' h '.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT).($seances > 1 ? ' · '.$seances.' séances, comptées chacune à l’appel' : '');
        }

        return view('livewire.emplois-du-temps.grille', [
            'gestion' => $gestion,
            'modifiable' => $gestion && $emploi !== null && ! $emploi->estPublie(),
            'coursEnCours' => $this->panneau === 'cours' && $this->coursId ? CoursPlanifie::query()->find($this->coursId) : null,
            'avertissements' => $classeEnCours && $emploi && ($this->cours['matiere_id'] ?? null) ? $service->avertissements($emploi, $this->cours, $this->coursId) : [],
            'lectureGlobale' => $utilisateur->can('emplois-du-temps.voir'),
            'versions' => $versions,
            'emploiCourant' => $emploi,
            // Date réelle d'effet si le brouillon était publié maintenant (date passée : demain).
            'dateEffet' => $gestion && $emploi !== null && ! $emploi->estPublie() ? app(Publication::class)->dateEffective($emploi) : null,
            'sansSalles' => $this->vue === 'salle' && $emploi && $seancesParSalle === [],
            'versionAvecSalles' => $versionAvecSalles,
            'choix' => $choix,
            'jours' => array_intersect_key(CoursPlanifie::JOURS, array_flip(array_map('intval', (array) $parametres->valeur('vie_scolaire.jours', $entiteId)))),
            'creneaux' => $creneaux,
            'cases' => $cases,
            'fusions' => $service->fusions($cases, $creneaux),
            'secondCours' => $secondCours,
            'fins' => $fins,
            'duree' => $duree,
            'bilan' => $emploi && $this->vue === 'classe' && $this->cible ? $service->bilan($emploi, Classe::query()->findOrFail($this->cible)) : [],
            'ecarts' => $gestion && $emploi && ! $emploi->estPublie() ? $service->ecartsAffectations($emploi)->count() : 0,
            'placables' => $classeEnCours && $emploi ? $service->affectationsPlacables($classeEnCours, $emploi) : collect(),
            'salles' => $coursEps ? $salles->filter(fn (Salle $s) => $s->typeSalle()->accueilleEps())->values() : $salles,
            'coursEps' => $coursEps,
            'classeEnCours' => $classeEnCours,
            'conflits' => $classeEnCours && $emploi && ($this->cours['matiere_id'] ?? null) ? $service->apercuConflits($emploi, $this->cours, $this->coursId) : [],
        ]);
    }

    /**
     * Le cours occupe toute sa case : une case occupée n'offre un second cours que dans les deux
     * cas permis, une autre option en parallèle (LV2) ou l'autre semaine d'un cours A/B.
     *
     * @param  array<int, array<int, list<CoursPlanifie>>>  $cases
     * @return array<int, array<int, string>> [jour][créneau] => libellé du bouton
     */
    private function secondCours(array $cases, ?EmploiDuTemps $emploi): array
    {
        $classe = $this->vue === 'classe' && $this->cible ? Classe::query()->find($this->cible) : null;
        if ($classe === null || $emploi === null) {
            return [];
        }
        $options = Programme::query()->where('annee_scolaire_id', $classe->annee_scolaire_id)->where('niveau_id', $classe->niveau_id)
            ->where(fn ($q) => $q->whereNull('serie_id')->orWhere('serie_id', $classe->serie_id))
            ->whereNotNull('option_id')->pluck('matiere_id')->map(fn ($id) => (int) $id)->all();
        $boutons = [];
        foreach ($cases as $jour => $parCreneau) {
            foreach ($parCreneau as $creneauId => $liste) {
                $semaines = array_values(array_unique(array_map(fn (CoursPlanifie $c) => $c->semaine, $liste)));
                if ($options !== [] && collect($liste)->every(fn (CoursPlanifie $c) => in_array($c->matiere_id, $options, true))) {
                    $boutons[$jour][$creneauId] = '+ Autre option en même temps';
                } elseif ($emploi->alternance && count($semaines) === 1 && $semaines[0] !== null) {
                    $boutons[$jour][$creneauId] = '+ Cours de la semaine '.($semaines[0] === 'A' ? 'B' : 'A');
                }
            }
        }

        return $boutons;
    }
}
