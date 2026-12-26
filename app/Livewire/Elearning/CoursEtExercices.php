<?php

namespace App\Livewire\Elearning;

use App\Domaine\CahierTextes\Modeles\Chapitre;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Elearning\Modeles\Cours;
use App\Domaine\Elearning\Modeles\Exercice;
use App\Domaine\Elearning\Modeles\Support;
use App\Domaine\Elearning\Services\CoursEnLigne;
use App\Domaine\Elearning\Services\ExercicesEnLigne;
use App\Domaine\Elearning\Services\MatieresEnLigne;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Support\FichierLisible;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * E-learning, espace du personnel (demande du responsable du 17/12/2026) : l'enseignant met en ligne ses
 * leçons et ses exercices pour ses classes ; le censeur et le directeur suivent tout, sans modifier.
 * Demande du 18/12/2026 : l'écran s'ouvre sur les cartes des matières ; une carte ouvre les cours et
 * les exercices de la matière. Un cours porte un texte et plusieurs supports (fichiers et liens).
 * Demande du 21/12/2026 : qui voit tout l'établissement (administration, directeur, censeur) choisit
 * d'abord le niveau, puis la matière, et trouve alors la même liste que l'enseignant.
 * Présentation du 23/12/2026 (d'après les modules de TalentSys Supérieur) : la liste des cours est rangée
 * par leçon. On clique sur une leçon pour entrer dedans : ses cours dans l'ordre, chacun suivi de son exercice
 * ou de son interrogation, puis ce qui vaut pour toute la leçon. L'onglet « Devoirs » réunit les devoirs, qui
 * portent sur plusieurs cours.
 * Politique du 24/12/2026 : d'abord la leçon, puis ses cours dedans. « Nouvelle leçon » ne crée que la leçon
 * (titre, thème) et l'ouvre ; « Ajouter un cours », dans la leçon, y met ses cours un à un.
 * Toute écriture passe par les services CoursEnLigne et ExercicesEnLigne.
 */
class CoursEtExercices extends Component
{
    use WithFileUploads;

    public const ONGLETS = ['cours' => 'Cours', 'devoirs' => 'Devoirs'];

    #[Url]
    public string $onglet = 'cours';

    /** Niveau ouvert, pour qui voit tout l'établissement ; null : les cartes des niveaux. */
    #[Url(except: null)]
    public ?int $niveau = null;

    /** Matière ouverte (carte choisie) ; null : les cartes des matières. */
    #[Url(except: null)]
    public ?int $matiere = null;

    /** Leçon ouverte (dans la matière ouverte) : ses cours et leurs exercices ; null : la liste des leçons. */
    #[Url(except: null)]
    public ?int $lecon = null;

    /** Filtre des classes, dans la matière ouverte. */
    #[Url(except: null)]
    public ?int $classe = null;

    public bool $panneau = false;

    /** Panneau « Nouvelle leçon » : la leçon seule, ses cours viennent ensuite. */
    public bool $panneauLecon = false;

    /** @var array<string, mixed> la leçon à créer : groupe (« matière-niveau »), titre, thème ; venus du navigateur, revérifiés par le service */
    public array $leconACreer = ['groupe' => '', 'titre' => '', 'theme' => ''];

    #[Locked]
    public ?int $coursEdite = null;

    /** Leçon à laquelle « Ajouter un cours » ajoute ce cours : fixée, elle ne se choisit pas dans le panneau. */
    #[Locked]
    public ?int $leconFixee = null;

    /** @var array<string, mixed> */
    public array $fiche = [];

    /** @var list<string> */
    public array $classesChoisies = [];

    /** @var array<int, TemporaryUploadedFile> fichiers envoyés pour le cours */
    public array $fichiers = [];

    /** @var array<int, TemporaryUploadedFile> dernier choix de fichiers, ajouté aux précédents */
    public array $ajoutFichiers = [];

    /** @var array<int|string, string> titre facultatif de chaque fichier envoyé */
    public array $titresFichiers = [];

    /** @var list<array{lien: string, titre: string}> liens ajoutés au cours */
    public array $liens = [];

    /** @var array<int|string, string> titre des supports déjà enregistrés (identifiant => titre) */
    public array $titresSupports = [];

    /** @var list<int> supports du cours à retirer à l'enregistrement */
    public array $supportsARetirer = [];

    public function mount(): void
    {
        abort_unless($this->peutPublier() || $this->utilisateur()->can('elearning.suivre'), 403);
        if (! array_key_exists($this->onglet, self::ONGLETS)) {
            $this->onglet = 'cours';
        }
    }

    public function changerOnglet(string $onglet): void
    {
        $this->onglet = array_key_exists($onglet, self::ONGLETS) ? $onglet : 'cours';
        $this->lecon = null;
    }

    /** Revenir aux cartes (niveaux ou matières). */
    public function toutesLesMatieres(): void
    {
        $this->niveau = null;
        $this->matiere = null;
        $this->lecon = null;
        $this->classe = null;
        $this->onglet = 'cours';
    }

    /** « Nouvelle leçon » : son titre et son thème seulement ; ses cours s'y ajoutent ensuite, dedans. */
    public function nouvelleLecon(): void
    {
        abort_unless(app(CoursEnLigne::class)->peutCreerLecon($this->utilisateur()), 403);
        $groupes = collect(app(CoursEnLigne::class)->groupesDe($this->utilisateur()));
        // Dans une matière ou un niveau ouvert, la leçon est d'abord proposée pour lui.
        $duNiveau = $groupes->where('niveau_id', $this->niveau);
        $premier = $duNiveau->firstWhere('matiere_id', $this->matiere) ?? $duNiveau->first() ?? $groupes->firstWhere('matiere_id', $this->matiere) ?? $groupes->first();
        $this->fermerPanneau();
        $this->leconACreer = ['groupe' => $premier['cle'] ?? '', 'titre' => '', 'theme' => ''];
        $this->panneauLecon = true;
    }

    /** La leçon créée s'ouvre : « Ajouter un cours » y met son premier cours. */
    public function creerLecon(CoursEnLigne $service): void
    {
        try {
            $chapitre = $service->creerLecon($this->utilisateur(), $this->leconACreer['groupe'] ?? '', $this->leconACreer['titre'] ?? '', $this->leconACreer['theme'] ?? '');
        } catch (RegleMetierException $erreur) {
            $this->addError('leconACreer', $erreur->getMessage());

            return;
        }
        $this->fermerPanneau();
        $this->matiere = $chapitre->matiere_id;
        $this->niveau = $this->niveau !== null || $service->voitTout($this->utilisateur()) ? $chapitre->niveau_id : null;
        $this->lecon = $chapitre->id;
        $this->onglet = 'cours';
        $this->dispatch('notifier', message: 'Leçon '.$chapitre->ordre.' créée : '.$chapitre->titre.'. Ajoutez-lui maintenant ses cours avec « Ajouter un cours ».');
    }

    /**
     * « Ajouter un cours » d'une leçon : la suite de la leçon, à la séance suivante. La leçon, sa matière et
     * son niveau sont fixés ; les classes de ses cours sont cochées d'avance.
     */
    public function ajouterCours(int $lecon): void
    {
        abort_unless($this->peutPublier(), 403);
        $service = app(CoursEnLigne::class);
        $annee = AnneeScolaire::active();
        $chapitre = $annee !== null ? Chapitre::query()->where('annee_scolaire_id', $annee->id)->find($lecon) : null;
        $groupe = $chapitre !== null ? collect($service->groupesDe($this->utilisateur()))->firstWhere('cle', $chapitre->matiere_id.'-'.$chapitre->niveau_id) : null;
        abort_if($chapitre === null || $groupe === null, 404);
        $deja = $service->pourEcran($this->utilisateur())->where('chapitre_id', $chapitre->id)->get()
            ->flatMap(fn (Cours $cours) => $cours->classes->pluck('id'))->map(fn ($id) => (int) $id)->unique()->all();
        $classes = array_values(array_intersect(array_keys($groupe['classes']), $deja));
        if ($classes === [] && count($groupe['classes']) === 1) {
            $classes = array_keys($groupe['classes']);
        }
        $this->fiche = ['groupe' => $groupe['cle'], 'chapitre_id' => (string) $chapitre->id, 'titre' => '', 'contenu' => ''];
        $this->classesChoisies = array_map('strval', $classes);
        $this->ouvrir(null, $chapitre->id);
        $this->liens = [['lien' => '', 'titre' => '']];
    }

    public function editerCours(int $id): void
    {
        $cours = app(CoursEnLigne::class)->pourEcran($this->utilisateur())->findOrFail($id);
        abort_unless(app(CoursEnLigne::class)->peutModifier($this->utilisateur(), $cours), 403);
        $this->fiche = [
            'groupe' => $cours->matiere_id.'-'.$cours->niveau_id, 'chapitre_id' => (string) ($cours->chapitre_id ?? ''),
            'titre' => $cours->titre, 'contenu' => (string) $cours->contenu,
        ];
        $this->classesChoisies = $cours->classes->pluck('id')->map(fn ($id) => (string) $id)->all();
        $this->ouvrir($cours->id);
        $this->titresSupports = $cours->supports()->get()->mapWithKeys(fn ($support) => [$support->id => (string) $support->titre])->all();
        $this->liens = [];
    }

    /** Autre matière ou niveau : les classes et la leçon choisies ne valent plus. */
    public function updatedFicheGroupe(): void
    {
        $groupe = collect(app(CoursEnLigne::class)->groupesDe($this->utilisateur()))->firstWhere('cle', (string) ($this->fiche['groupe'] ?? ''));
        $this->classesChoisies = $groupe !== null && count($groupe['classes']) === 1 ? array_map('strval', array_keys($groupe['classes'])) : [];
        $this->fiche['chapitre_id'] = '';
    }

    public function ajouterLien(): void
    {
        if (count($this->liens) < Support::MAXIMUM) {
            $this->liens[] = ['lien' => '', 'titre' => ''];
        }
    }

    public function retirerLien(int $rang): void
    {
        if (isset($this->liens[$rang])) {
            array_splice($this->liens, $rang, 1);
        }
    }

    /** Fichiers choisis : ils s'ajoutent à ceux déjà choisis (plusieurs envois possibles). */
    public function updatedAjoutFichiers(): void
    {
        $this->validate(['ajoutFichiers.*' => ['file', 'max:'.intdiv(FichierLisible::POIDS_MAXIMUM_MEDIA, 1024)]], [
            'ajoutFichiers.*.max' => 'Fichier trop lourd : 50 Mo au plus pour une vidéo ou un son, 10 Mo pour un document.',
            'ajoutFichiers.*.uploaded' => 'Un fichier n’a pas pu être envoyé : 50 Mo au plus pour une vidéo ou un son, 10 Mo pour un document.',
        ]);
        foreach ($this->ajoutFichiers as $fichier) {
            if (count($this->fichiers) < Support::MAXIMUM) {
                $this->fichiers[] = $fichier;
            }
        }
        $this->ajoutFichiers = [];
    }

    /** Fichier choisi par erreur : il ne part pas avec le cours. */
    public function retirerFichierEnvoye(int $rang): void
    {
        if (isset($this->fichiers[$rang])) {
            unset($this->fichiers[$rang], $this->titresFichiers[$rang]);
            $this->fichiers = array_values($this->fichiers);
            $this->titresFichiers = array_values($this->titresFichiers);
        }
    }

    /** Support enregistré à retirer (effacé à l'enregistrement du cours ; « Garder » l'annule). */
    public function basculerSupport(int $id): void
    {
        $this->supportsARetirer = in_array($id, $this->supportsARetirer, true)
            ? array_values(array_diff($this->supportsARetirer, [$id]))
            : [...$this->supportsARetirer, $id];
    }

    public function enregistrerCours(CoursEnLigne $service): void
    {
        // Plafond commun ici (50 Mo) ; le service applique ensuite 10 Mo aux documents.
        $this->validate(['fichiers.*' => ['file', 'max:'.intdiv(FichierLisible::POIDS_MAXIMUM_MEDIA, 1024)]], [
            'fichiers.*.max' => 'Fichier trop lourd : 50 Mo au plus pour une vidéo ou un son, 10 Mo pour un document.',
            'fichiers.*.uploaded' => 'Un fichier n’a pas pu être envoyé : 50 Mo au plus pour une vidéo ou un son, 10 Mo pour un document.',
        ]);
        if ($this->leconFixee !== null) {
            // « Ajouter un cours » : la leçon (et donc sa matière et son niveau) ne change pas.
            $chapitre = Chapitre::query()->findOrFail($this->leconFixee);
            $this->fiche['chapitre_id'] = (string) $chapitre->id;
            $this->fiche['groupe'] = $chapitre->matiere_id.'-'.$chapitre->niveau_id;
        }
        try {
            $cours = $this->coursEdite ? $service->pourEcran($this->utilisateur())->findOrFail($this->coursEdite) : null;
            $enregistre = $service->enregistrer($cours, $this->fiche + [
                'classes' => $this->classesChoisies, 'liens' => $this->liens,
                'titres_fichiers' => $this->titresFichiers, 'titres_supports' => $this->titresSupports,
            ], $this->fichiers, $this->supportsARetirer, $this->utilisateur());
        } catch (RegleMetierException $erreur) {
            $this->addError('panneau', $erreur->getMessage());

            return;
        }
        $this->fermerPanneau();
        // Rangé dans une autre leçon : elle s'ouvre, on continue dedans (cours suivant, exercice, interrogation).
        if ($enregistre->chapitre_id !== null && $this->lecon !== $enregistre->chapitre_id) {
            $this->matiere = $enregistre->matiere_id;
            $this->niveau = $this->niveau !== null || $service->voitTout($this->utilisateur()) ? $enregistre->niveau_id : null;
            $this->lecon = $enregistre->chapitre_id;
            $this->onglet = 'cours';
        }
        $this->dispatch('notifier', message: $enregistre->etat() === Cours::BROUILLON
            ? 'Cours enregistré. Cliquez sur « Mettre en ligne » quand il est prêt : les élèves le verront alors sur leur portail.'
            : 'Cours modifié : les élèves voient déjà la nouvelle version.');
    }

    /** « En faire une leçon » : le cours hors progression entre dans la leçon de son titre, qui s'ouvre. */
    public function rangerEnLecon(int $id, CoursEnLigne $service): void
    {
        try {
            $chapitre = $service->rangerEnLecon($service->pourEcran($this->utilisateur())->findOrFail($id), $this->utilisateur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->lecon = $chapitre->id;
        $this->onglet = 'cours';
        $this->dispatch('notifier', message: 'Le cours est rangé dans la leçon '.$chapitre->ordre.' : '.$chapitre->titre.'. Ajoutez-lui ses autres cours avec « Ajouter un cours ».');
    }

    public function publierCours(int $id, CoursEnLigne $service): void
    {
        $this->agir(fn () => $service->publier($service->pourEcran($this->utilisateur())->findOrFail($id), $this->utilisateur()), 'Cours en ligne : les élèves des classes choisies le trouvent sur leur portail.');
    }

    public function retirerCours(int $id, CoursEnLigne $service): void
    {
        $this->agir(fn () => $service->retirer($service->pourEcran($this->utilisateur())->findOrFail($id), $this->utilisateur()), 'Cours retiré du portail. Rien n’est effacé : vous pouvez le remettre en ligne.');
    }

    public function publierExercice(int $id, ExercicesEnLigne $service): void
    {
        $this->agir(fn () => $service->publier($service->pourEcran($this->utilisateur())->findOrFail($id), $this->utilisateur()), 'Exercice en ligne : les élèves des classes choisies peuvent le faire.');
    }

    public function retirerExercice(int $id, ExercicesEnLigne $service): void
    {
        $this->agir(fn () => $service->retirer($service->pourEcran($this->utilisateur())->findOrFail($id), $this->utilisateur()), 'Exercice retiré du portail. Les notes déjà obtenues restent.');
    }

    public function fermerPanneau(): void
    {
        $this->panneau = false;
        $this->panneauLecon = false;
        $this->leconACreer = ['groupe' => '', 'titre' => '', 'theme' => ''];
        $this->coursEdite = null;
        $this->leconFixee = null;
        $this->viderSupports();
        $this->resetErrorBag();
    }

    public function render(CoursEnLigne $cours, ExercicesEnLigne $exercices, MatieresEnLigne $matieres)
    {
        $utilisateur = $this->utilisateur();
        $suivi = $cours->voitTout($utilisateur);
        $groupes = $this->peutPublier() ? $cours->groupesDe($utilisateur) : [];
        $groupe = collect($groupes)->firstWhere('cle', (string) ($this->fiche['groupe'] ?? ''));
        $annee = AnneeScolaire::active();
        // Qui voit tout l'établissement choisit le niveau, puis la matière ; l'enseignant part de ses matières.
        $niveaux = $suivi ? $matieres->niveaux($utilisateur) : [];
        $niveau = $this->niveau !== null ? collect($niveaux)->firstWhere('id', $this->niveau) : null;
        $cartes = $suivi ? ($niveau['matieres'] ?? []) : $matieres->pourEcran($utilisateur);
        $carte = $this->matiere !== null ? collect($cartes)->firstWhere('id', $this->matiere) : null;
        $duNiveau = fn (Builder $requete) => $niveau !== null ? $requete->where('niveau_id', $niveau['id']) : $requete;
        $coursEnCours = $this->panneau && $this->coursEdite ? $cours->pourEcran($utilisateur)->with('supports')->find($this->coursEdite) : null;
        $lecons = $carte !== null && $this->onglet === 'cours' ? $cours->parLecon(
            $cours->pourEcran($utilisateur, $this->classe, $carte['id'])->tap($duNiveau)->with(['supports', 'chapitre'])->orderByDesc('updated_at')->limit(300)->get(),
            $exercices->pourEcran($utilisateur, $this->classe, $carte['id'])->tap($duNiveau)->with('chapitre')
                ->where('nature', '!=', Exercice::DEVOIR)->orderBy('id')->limit(300)->get(),
            $this->leconsDeLaProgression($annee, $carte['id'], $niveau['id'] ?? null, $groupes),
        ) : [];
        $leconOuverte = $carte !== null && $this->onglet === 'cours' ? $this->leconOuverte($lecons, $carte['id'], $niveau['id'] ?? null) : null;
        $devoirs = $exercices->pourEcran($utilisateur, $this->classe, $carte['id'] ?? 0)->tap($duNiveau)->where('nature', Exercice::DEVOIR);

        return view('livewire.elearning.cours-et-exercices', [
            'onglets' => self::ONGLETS,
            'peutPublier' => $this->peutPublier(),
            'suivi' => $suivi,
            'groupes' => $groupes,
            'groupe' => $groupe,
            'niveaux' => $niveaux,
            'niveauOuvert' => $niveau,
            'cartes' => $cartes,
            'carte' => $carte,
            // Modifier un cours : il se range dans une des leçons de la progression.
            'leconsChoix' => ! $this->panneau || $this->coursEdite === null || $groupe === null || $annee === null ? collect()
                : Chapitre::query()->where('annee_scolaire_id', $annee->id)->where('niveau_id', $groupe['niveau_id'])->where('matiere_id', $groupe['matiere_id'])->orderBy('ordre')->get(),
            'leconFixe' => $this->panneau && $this->leconFixee !== null ? Chapitre::query()->find($this->leconFixee) : null,
            'peutCreerLecon' => $cours->peutCreerLecon($utilisateur),
            'coursEnCours' => $coursEnCours,
            'lecons' => $lecons,
            'leconOuverte' => $leconOuverte,
            // Les devoirs qui portent sur des cours de la leçon ouverte (ils se créent dans l'onglet « Devoirs »).
            'devoirsDeLaLecon' => $leconOuverte !== null ? (clone $devoirs)->with('coursCouverts.chapitre')
                ->whereHas('coursCouverts', fn (Builder $c) => $c->where('chapitre_id', $leconOuverte['chapitre']->id))->orderByDesc('id')->get() : collect(),
            'listeDevoirs' => $carte !== null && $this->onglet === 'devoirs' ? (clone $devoirs)->with('coursCouverts.chapitre')->orderByDesc('updated_at')->limit(200)->get() : collect(),
            'nombreDevoirs' => $carte !== null ? (clone $devoirs)->count() : 0,
            'classesFiltre' => $niveau['classes'] ?? ($carte !== null ? $matieres->classes($utilisateur, $carte['id']) : []),
            'service' => $cours,
            'utilisateur' => $utilisateur,
            'maximumSupports' => Support::MAXIMUM,
        ])->title(implode(' · ', array_filter([$carte['libelle'] ?? null, $niveau['libelle'] ?? null, 'Cours en ligne'])));
    }

    /**
     * La leçon ouverte par l'adresse (?lecon=…), si elle est de la matière ouverte cette année : son bloc, ou un
     * bloc vide quand rien n'y est visible (une classe filtrée, par exemple) ; null sinon (liste des leçons).
     *
     * @param  list<array<string, mixed>>  $lecons
     * @return array<string, mixed>|null
     */
    private function leconOuverte(array $lecons, int $matiereId, ?int $niveauId): ?array
    {
        if ($this->lecon === null) {
            return null;
        }
        $trouvee = collect($lecons)->firstWhere('cle', 'lecon-'.$this->lecon);
        if ($trouvee !== null) {
            return $trouvee;
        }
        $chapitre = Chapitre::query()->where('annee_scolaire_id', AnneeScolaire::active()->id ?? 0)->where('matiere_id', $matiereId)
            ->when($niveauId, fn (Builder $q) => $q->where('niveau_id', $niveauId))->with('niveau')->find($this->lecon);

        return $chapitre === null ? null
            : ['cle' => 'lecon-'.$chapitre->id, 'chapitre' => $chapitre, 'niveau' => $chapitre->niveau->libelle, 'cours' => [], 'exercices' => collect()];
    }

    private function ouvrir(?int $coursId, ?int $leconFixee = null): void
    {
        $this->resetErrorBag();
        $this->coursEdite = $coursId;
        $this->leconFixee = $leconFixee;
        $this->viderSupports();
        $this->panneauLecon = false;
        $this->panneau = true;
    }

    /**
     * Les leçons de la progression de la matière ouverte, montrées même sans cours (24/12/2026) : on y entre pour
     * leur ajouter des cours. Pour le niveau ouvert par la direction, sinon pour les niveaux où l'enseignant a la
     * matière ; la classe filtrée garde son niveau seul.
     *
     * @param  list<array{cle: string, matiere_id: int, niveau_id: int, libelle: string, classes: array<int, string>}>  $groupes
     * @return Collection<int, Chapitre>
     */
    private function leconsDeLaProgression(?AnneeScolaire $annee, int $matiereId, ?int $niveauId, array $groupes): Collection
    {
        $niveaux = $niveauId !== null ? [$niveauId] : collect($groupes)->where('matiere_id', $matiereId)
            ->filter(fn (array $g) => $this->classe === null || isset($g['classes'][$this->classe]))->pluck('niveau_id')->unique()->values()->all();
        if ($annee === null || $niveaux === []) {
            return new Collection;
        }

        return Chapitre::query()->where('annee_scolaire_id', $annee->id)->where('matiere_id', $matiereId)->whereIn('niveau_id', $niveaux)
            ->with('niveau')->orderBy('ordre')->get();
    }

    private function viderSupports(): void
    {
        $this->fichiers = [];
        $this->ajoutFichiers = [];
        $this->titresFichiers = [];
        $this->liens = [];
        $this->titresSupports = [];
        $this->supportsARetirer = [];
    }

    private function agir(callable $action, string $message): void
    {
        try {
            $action();
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: $message);
    }

    private function peutPublier(): bool
    {
        return app(CoursEnLigne::class)->peutPublier($this->utilisateur());
    }

    private function utilisateur(): User
    {
        $utilisateur = Auth::user();
        abort_unless($utilisateur instanceof User, 403);

        return $utilisateur;
    }
}
