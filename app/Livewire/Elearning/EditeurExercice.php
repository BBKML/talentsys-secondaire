<?php

namespace App\Livewire\Elearning;

use App\Domaine\CahierTextes\Modeles\Chapitre;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Elearning\Modeles\Cours;
use App\Domaine\Elearning\Modeles\Critere;
use App\Domaine\Elearning\Modeles\Exercice;
use App\Domaine\Elearning\Modeles\Question;
use App\Domaine\Elearning\Modeles\Tentative;
use App\Domaine\Elearning\Services\AidesALaCorrection;
use App\Domaine\Elearning\Services\CoursEnLigne;
use App\Domaine\Elearning\Services\ExercicesEnLigne;
use App\Domaine\Elearning\Services\ReponsesAValider;
use App\Domaine\Elearning\Services\ReportDesNotes;
use App\Domaine\Elearning\Support\AideCorrection;
use App\Domaine\Evaluations\Modeles\TypeEvaluation;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Support\FichierLisible;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Exercice en ligne (E-learning, demande du 17/12/2026) : l'enseignant écrit ses questions, le met en
 * ligne, puis suit les résultats de ses classes. Demande du 18/12/2026 : chaque question a son type
 * (choix multiple, réponse courte, nombre, rédaction), son barème et une image facultative ; l'onglet
 * Résultats liste les copies et l'enseignant corrige les rédactions dans un panneau. Qui suit
 * l'e-learning (censeur, directeur) voit tout, sans modifier. Après le premier essai d'un élève, les
 * questions ne changent plus. Demande du 18/12/2026 (suite) : la même page fait une interrogation en
 * temps limité ou un devoir à rendre ; l'enseignant y montre les notes aux élèves et les reporte au
 * cahier de notes (panneau « Reporter dans le cahier de notes »). Lot 3 du 23/12/2026 : grille de
 * correction des rédactions (critères cochés, mots repérés surlignés), commentaires en un clic,
 * correction question par question et copies presque identiques signalées (AidesALaCorrection).
 */
class EditeurExercice extends Component
{
    use WithFileUploads;

    public const ONGLETS = ['questions' => 'Questions', 'resultats' => 'Résultats et copies'];

    #[Locked]
    public ?int $exerciceId = null;

    #[Url(except: 'questions')]
    public string $onglet = 'questions';

    /** @var array<string, mixed> */
    public array $fiche = [];

    /** @var list<string> */
    public array $classesChoisies = [];

    /** @var list<string> cours sur lesquels porte un devoir (23/12/2026) */
    public array $coursCouverts = [];

    /** @var list<array<string, mixed>> type, enonce, explication, points, tolerance, valeur, acceptees, choix, image_de */
    public array $questions = [];

    /** @var array<int, TemporaryUploadedFile> nouvelle image, par rang de question */
    public array $images = [];

    /** Copie ouverte dans le panneau de correction. */
    #[Locked]
    public ?int $copieOuverte = null;

    /** @var array<int|string, string> points donnés, par question */
    public array $pointsDonnes = [];

    /** @var array<int|string, string> commentaire, par question */
    public array $commentaires = [];

    /** @var array<int|string, list<string>> critères de la grille cochés, par question (lot 3 du 23/12/2026) */
    public array $atteints = [];

    /** Question corrigée de copie en copie (lot 3 du 23/12/2026) ; null : la copie entière. */
    #[Locked]
    public ?int $questionSuivie = null;

    /** Panneau « Reporter dans le cahier de notes » ouvert. */
    #[Locked]
    public bool $reportOuvert = false;

    /** @var array{type?: string, coefficient?: string, bareme?: string, sans_copie?: string, classes?: list<string>} */
    public array $report = [];

    public function mount(?int $exercice = null): void
    {
        $utilisateur = $this->utilisateur();
        abort_unless(app(CoursEnLigne::class)->peutOuvrir($utilisateur), 403);
        if (! array_key_exists($this->onglet, self::ONGLETS)) {
            $this->onglet = 'questions';
        }
        if ($exercice === null) {
            abort_unless(app(CoursEnLigne::class)->peutPublier($utilisateur), 403);
            $groupes = collect(app(CoursEnLigne::class)->groupesDe($utilisateur));
            // Ouvert depuis une matière ou un niveau (?matiere=…, ?niveau=…) : l'exercice lui est d'abord proposé.
            $duNiveau = $groupes->where('niveau_id', request()->integer('niveau'));
            $matiere = request()->integer('matiere');
            $premier = $duNiveau->firstWhere('matiere_id', $matiere) ?? $duNiveau->first() ?? $groupes->firstWhere('matiere_id', $matiere) ?? $groupes->first();
            $nature = (string) request()->query('nature', Exercice::ENTRAINEMENT);
            // Ouvert depuis une leçon (?lecon=…) ou sous un cours (?cours=…) : l'exercice leur est rattaché
            // d'avance, s'ils sont de ce groupe.
            $lecon = request()->integer('lecon') > 0 ? Chapitre::query()->where('annee_scolaire_id', AnneeScolaire::active()->id ?? 0)->find(request()->integer('lecon')) : null;
            $lecon = $lecon !== null && $premier !== null && $premier['cle'] === $lecon->matiere_id.'-'.$lecon->niveau_id ? $lecon : null;
            $cours = request()->integer('cours') > 0 ? app(CoursEnLigne::class)->pourEcran($utilisateur)->find(request()->integer('cours')) : null;
            $cours = $cours !== null && $premier !== null && $premier['cle'] === $cours->matiere_id.'-'.$cours->niveau_id
                && ($lecon === null || $cours->chapitre_id === $lecon->id) ? $cours : null;
            $this->fiche = ['groupe' => $premier['cle'] ?? '', 'chapitre_id' => (string) ($lecon->id ?? $cours->chapitre_id ?? ''), 'cours_id' => (string) ($cours->id ?? ''), 'nature' => array_key_exists($nature, Exercice::NATURES) ? $nature : Exercice::ENTRAINEMENT,
                'titre' => '', 'consigne' => '', 'essais' => '1', 'date_limite' => '', 'ouvre_le' => '', 'duree' => '30'];
            $this->classesChoisies = $premier !== null && count($premier['classes']) === 1 ? array_map('strval', array_keys($premier['classes'])) : [];
            $this->questions = [$this->nouvelleQuestion()];
            $this->onglet = 'questions';

            return;
        }
        $modele = app(ExercicesEnLigne::class)->pourEcranParId($utilisateur, $exercice) ?? abort(404);
        $modele->load(['classes', 'questions.choix', 'questions.criteres', 'coursCouverts']);
        $this->exerciceId = $modele->id;
        $this->fiche = [
            'groupe' => $modele->matiere_id.'-'.$modele->niveau_id, 'chapitre_id' => (string) ($modele->chapitre_id ?? ''), 'cours_id' => (string) ($modele->cours_id ?? ''),
            'nature' => $modele->nature, 'titre' => $modele->titre, 'consigne' => (string) $modele->consigne, 'essais' => (string) $modele->essais,
            'date_limite' => $modele->date_limite?->format('Y-m-d\TH:i') ?? '',
            'ouvre_le' => $modele->ouvre_le?->format('Y-m-d\TH:i') ?? '', 'duree' => (string) ($modele->duree ?? '30'),
        ];
        $this->classesChoisies = $modele->classes->pluck('id')->map(fn ($id) => (string) $id)->all();
        $this->coursCouverts = $modele->coursCouverts->pluck('id')->map(fn ($id) => (string) $id)->all();
        $this->questions = $modele->questions->map(function (Question $q) {
            $question = $this->nouvelleQuestion($q->type);

            return array_merge($question, [
                'enonce' => $q->enonce, 'explication' => (string) $q->explication, 'points' => ExercicesEnLigne::points($q->points),
                'tolerance' => ExercicesEnLigne::points($q->tolerance), 'image_de' => $q->image_chemin !== null ? $q->id : null,
                'image_nom' => $q->image_nom, 'petits_mots' => (bool) $q->petits_mots_ignores, 'faute' => (bool) $q->faute_acceptee,
                'mots_cles' => $q->mots_cles ? '1' : '0',
                'criteres' => $this->grilleEnregistree($q),
            ], match ($q->type) {
                Question::CHOIX => ['choix' => $q->choix->map(fn ($c) => ['libelle' => $c->libelle, 'correct' => (bool) $c->correct])->values()->all()],
                Question::COURTE => ['acceptees' => array_pad($q->reponsesAttendues(), 2, '')],
                Question::NOMBRE => ['valeur' => $q->reponsesAttendues()[0] ?? ''],
                default => [],
            });
        })->values()->all();
    }

    public function changerOnglet(string $onglet): void
    {
        $this->onglet = array_key_exists($onglet, self::ONGLETS) && ($onglet === 'questions' || $this->exerciceId) ? $onglet : 'questions';
    }

    /** Autre matière ou niveau : les classes et le cours choisis ne valent plus. */
    public function updatedFicheGroupe(): void
    {
        $groupe = collect(app(CoursEnLigne::class)->groupesDe($this->utilisateur()))->firstWhere('cle', (string) ($this->fiche['groupe'] ?? ''));
        $this->classesChoisies = $groupe !== null && count($groupe['classes']) === 1 ? array_map('strval', array_keys($groupe['classes'])) : [];
        $this->fiche['cours_id'] = '';
        $this->fiche['chapitre_id'] = '';
        $this->coursCouverts = [];
    }

    /** Autre leçon : le cours qu'accompagnait l'exercice ne vaut plus. */
    public function updatedFicheChapitreId(): void
    {
        $this->fiche['cours_id'] = '';
    }

    public function ajouterQuestion(string $type = Question::CHOIX): void
    {
        if (count($this->questions) < ExercicesEnLigne::QUESTIONS_MAXIMUM) {
            $this->questions[] = $this->nouvelleQuestion(array_key_exists($type, Question::TYPES) ? $type : Question::CHOIX);
        }
    }

    public function retirerQuestion(int $rang): void
    {
        if (count($this->questions) > 1 && isset($this->questions[$rang])) {
            array_splice($this->questions, $rang, 1);
            // Les images suivent leur question.
            $images = [];
            foreach ($this->images as $cle => $image) {
                if ((int) $cle !== $rang) {
                    $images[(int) $cle > $rang ? (int) $cle - 1 : (int) $cle] = $image;
                }
            }
            $this->images = $images;
        }
    }

    /** Monte ou descend une question d'un rang (son image la suit). */
    public function deplacerQuestion(int $rang, int $sens): void
    {
        $cible = $rang + ($sens < 0 ? -1 : 1);
        if (! isset($this->questions[$rang], $this->questions[$cible])) {
            return;
        }
        [$this->questions[$rang], $this->questions[$cible]] = [$this->questions[$cible], $this->questions[$rang]];
        $image = $this->images[$rang] ?? null;
        $autre = $this->images[$cible] ?? null;
        unset($this->images[$rang], $this->images[$cible]);
        if ($autre !== null) {
            $this->images[$rang] = $autre;
        }
        if ($image !== null) {
            $this->images[$cible] = $image;
        }
    }

    public function retirerImage(int $rang): void
    {
        unset($this->images[$rang]);
        if (isset($this->questions[$rang])) {
            $this->questions[$rang]['image_de'] = null;
            $this->questions[$rang]['image_nom'] = null;
        }
    }

    public function ajouterAcceptee(int $rang): void
    {
        if (isset($this->questions[$rang]) && count($this->questions[$rang]['acceptees']) < ExercicesEnLigne::ACCEPTEES_MAXIMUM) {
            $this->questions[$rang]['acceptees'][] = '';
        }
    }

    public function retirerAcceptee(int $rang, int $position): void
    {
        if (isset($this->questions[$rang]['acceptees'][$position]) && count($this->questions[$rang]['acceptees']) > 1) {
            array_splice($this->questions[$rang]['acceptees'], $position, 1);
        }
    }

    /** Grille de correction d'une rédaction ou d'une copie : un critère de plus (1 point d'avance). */
    public function ajouterCritere(int $rang): void
    {
        if (in_array($this->questions[$rang]['type'] ?? null, [Question::REDACTION, Question::COPIE], true)
            && count($this->questions[$rang]['criteres'] ?? []) < ExercicesEnLigne::CRITERES_MAXIMUM) {
            $this->questions[$rang]['criteres'][] = ['id' => null, 'libelle' => '', 'points' => '1', 'mots' => ''];
        }
    }

    public function retirerCritere(int $rang, int $position): void
    {
        if (isset($this->questions[$rang]['criteres'][$position])) {
            array_splice($this->questions[$rang]['criteres'], $position, 1);
        }
    }

    public function ajouterChoix(int $rang): void
    {
        if (isset($this->questions[$rang]) && count($this->questions[$rang]['choix']) < ExercicesEnLigne::CHOIX_MAXIMUM) {
            $this->questions[$rang]['choix'][] = ['libelle' => '', 'correct' => false];
        }
    }

    public function retirerChoix(int $rang, int $choix): void
    {
        if (isset($this->questions[$rang]['choix'][$choix]) && count($this->questions[$rang]['choix']) > ExercicesEnLigne::CHOIX_MINIMUM) {
            array_splice($this->questions[$rang]['choix'], $choix, 1);
        }
    }

    public function enregistrer(ExercicesEnLigne $service): void
    {
        $nouveau = $this->exerciceId === null;
        // Image de 2 Mo ou sujet PDF de 10 Mo : le service vérifie le poids selon le format.
        $this->validate(['images.*' => ['nullable', 'file', 'max:'.intdiv(FichierLisible::POIDS_MAXIMUM, 1024)]], [
            'images.*.max' => 'Fichier trop lourd : 2 Mo au plus pour une image, 10 Mo pour un PDF.',
            'images.*.uploaded' => 'Un fichier n’a pas pu être envoyé : 2 Mo au plus pour une image, 10 Mo pour un PDF.',
        ]);
        try {
            $exercice = $service->enregistrer($this->modele(), $this->fiche + ['classes' => $this->classesChoisies, 'cours_couverts' => $this->coursCouverts, 'questions' => $this->questions], $this->utilisateur(), $this->images);
        } catch (RegleMetierException $erreur) {
            $this->addError('exercice', $erreur->getMessage());

            return;
        }
        $this->resetErrorBag();
        $this->images = [];
        if ($nouveau) {
            session()->flash('succes', match ($exercice->nature) {
                Exercice::INTERROGATION => 'Interrogation enregistrée. Vérifiez-la, puis cliquez sur « Mettre en ligne » : les élèves la verront et pourront la faire à l’heure prévue.',
                Exercice::DEVOIR => 'Devoir enregistré. Vérifiez-le, puis cliquez sur « Mettre en ligne » : les élèves pourront rendre leur copie jusqu’à la date limite.',
                default => 'Exercice enregistré. Vérifiez-le, puis cliquez sur « Mettre en ligne » : les élèves pourront alors le faire.',
            });
            $this->redirectRoute('elearning.exercice', ['exercice' => $exercice->id], navigate: true);

            return;
        }
        // Les images enregistrées se gardent par l'identifiant de leur nouvelle question ; les critères de la
        // grille, par le leur (un critère gardé garde ses cases cochées dans les copies).
        $enregistrees = $exercice->questions()->with('criteres')->get()->keyBy('ordre');
        $this->questions = collect($this->questions)->values()->map(function (array $question, int $rang) use ($enregistrees) {
            $enregistree = $enregistrees->get($rang + 1);

            return ['image_de' => $enregistree?->image_chemin !== null ? $enregistree->id : null, 'image_nom' => $enregistree?->image_nom,
                'criteres' => $enregistree !== null ? $this->grilleEnregistree($enregistree) : []] + $question;
        })->all();
        $this->dispatch('notifier', message: 'Enregistré.');
    }

    public function publier(ExercicesEnLigne $service): void
    {
        $modele = $this->modele();
        $this->agir(fn (Exercice $e) => $service->publier($e, $this->utilisateur()), match ($modele?->nature) {
            Exercice::INTERROGATION => 'Interrogation en ligne : les élèves la voient sur leur portail ; les questions s’afficheront le '.$modele->ouvre_le?->translatedFormat('j F à H\hi').'.',
            Exercice::DEVOIR => 'Devoir en ligne : les élèves peuvent rendre leur copie sur leur portail jusqu’au '.$modele->date_limite?->translatedFormat('j F à H\hi').'.',
            default => 'Exercice en ligne : les élèves des classes choisies peuvent le faire sur leur portail.',
        });
    }

    /** Interrogation ou devoir : les élèves voient leur note et la correction. */
    public function publierResultats(ExercicesEnLigne $service): void
    {
        $this->agir(fn (Exercice $e) => $service->publierResultats($e, $this->utilisateur()), 'Notes montrées : chaque élève voit sa note, la correction et vos commentaires sur son portail.');
    }

    public function ouvrirReport(ReportDesNotes $reports): void
    {
        $modele = $this->modele() ?? abort(404);
        $possibles = collect($reports->etat($modele, $this->utilisateur()))->where('possible', true);
        $code = $modele->nature === Exercice::INTERROGATION ? 'IE' : 'DS';
        $this->report = [
            'type' => (string) (TypeEvaluation::query()->where('actif', true)->where('code', $code)->value('id') ?? ''),
            'coefficient' => '1', 'bareme' => ExercicesEnLigne::points($reports->baremePropose($modele)), 'sans_copie' => 'a',
            'classes' => $possibles->map(fn (array $e) => (string) $e['classe']->id)->values()->all(),
        ];
        $this->copieOuverte = null;
        $this->reportOuvert = true;
        $this->resetErrorBag();
    }

    public function reporterNotes(ReportDesNotes $reports): void
    {
        $modele = $this->modele() ?? abort(404);
        try {
            $bilan = $reports->reporter($modele, (array) ($this->report['classes'] ?? []), $this->report['type'] ?? '', $this->report['coefficient'] ?? '1',
                $this->report['bareme'] ?? '', (string) ($this->report['sans_copie'] ?? 'a'), $this->utilisateur());
        } catch (RegleMetierException $erreur) {
            $this->addError('report', $erreur->getMessage());

            return;
        }
        $this->fermerPanneau();
        $this->dispatch('notifier', message: 'Notes reportées dans le cahier de notes : '.collect($bilan)
            ->map(fn (array $b) => $b['classe'].' ('.$b['notees'].' note'.($b['notees'] > 1 ? 's' : '').')')->implode(', ')
            .'. Elles comptent désormais dans les moyennes ; changez-les au besoin dans Notes.');
    }

    public function retirer(ExercicesEnLigne $service): void
    {
        $this->agir(fn (Exercice $e) => $service->retirer($e, $this->utilisateur()), 'Exercice retiré du portail. Les notes déjà obtenues restent.');
    }

    /**
     * Réponses à valider (lot 2 du 23/12/2026) : accepte ou laisse fausse une réponse courte regroupée,
     * pour toutes les copies qui l'ont.
     */
    public function validerReponse(int $question, string $cle, bool $accepter, ReponsesAValider $reponses): void
    {
        $modele = $this->modele() ?? abort(404);
        try {
            $bilan = $reponses->valider($modele, $question, $cle, $accepter, $this->utilisateur());
        } catch (RegleMetierException $erreur) {
            $this->addError('validation', $erreur->getMessage());

            return;
        }
        $this->resetErrorBag();
        $copies = $bilan['copies'].' copie'.($bilan['copies'] > 1 ? 's' : '');
        $this->dispatch('notifier', message: ($accepter
            ? '« '.$bilan['texte'].' » acceptée : '.$copies.' recorrigée'.($bilan['copies'] > 1 ? 's' : '').'. Les élèves suivants qui l’écrivent l’auront juste.'
            : '« '.$bilan['texte'].' » laissée fausse ('.$copies.') : elle ne vous est plus proposée.').$this->ecartees($bilan['ecartees']));
    }

    /** Revient sur une réponse acceptée ou laissée fausse : la correction de la plateforme revient. */
    public function revenirSurReponse(int $question, string $cle, ReponsesAValider $reponses): void
    {
        $modele = $this->modele() ?? abort(404);
        try {
            $bilan = $reponses->revenir($modele, $question, $cle, $this->utilisateur());
        } catch (RegleMetierException $erreur) {
            $this->addError('validation', $erreur->getMessage());

            return;
        }
        $this->resetErrorBag();
        $this->dispatch('notifier', message: '« '.$bilan['texte'].' » est de nouveau à valider : ses copies ont la correction de la plateforme.'.$this->ecartees($bilan['ecartees']));
    }

    /** @param  list<string>  $classes */
    private function ecartees(array $classes): string
    {
        return $classes === [] ? '' : ' Les copies de '.implode(', ', $classes).', déjà reportées au cahier de notes, ne changent pas : changez ces notes dans Notes.';
    }

    public function render(ExercicesEnLigne $service, CoursEnLigne $cours, ReponsesAValider $reponses, AidesALaCorrection $aides)
    {
        $utilisateur = $this->utilisateur();
        $modele = $this->modele();
        $modele?->loadMissing('questions.criteres');
        $verrouille = $modele !== null && $modele->tentatives()->exists();
        $aValider = $verrouille ? $reponses->pourExercice($modele) : [];
        $modifiable = $modele === null || $service->peutModifier($utilisateur, $modele);
        $groupes = $modifiable ? $cours->groupesDe($utilisateur) : [];
        $groupe = collect($groupes)->firstWhere('cle', (string) ($this->fiche['groupe'] ?? ''));
        $annee = AnneeScolaire::active();
        $copie = $modele !== null && $this->copieOuverte !== null ? $service->copie($modele, $this->copieOuverte) : null;
        $correctionCopie = $copie !== null ? $service->correction($copie->exercice, $copie) : [];
        // Question par question : l'ordre des copies et la place de celle-ci.
        $suivie = $modele !== null && $this->questionSuivie !== null ? $modele->questions->firstWhere('id', $this->questionSuivie) : null;
        $ordreQuestion = $suivie !== null ? $aides->copiesDeLaQuestion($modele, $suivie) : [];
        $coursDuGroupe = $groupe !== null ? $cours->pourEcran($utilisateur)->setEagerLoads([])->with('chapitre')->where('matiere_id', $groupe['matiere_id'])
            ->where('niveau_id', $groupe['niveau_id'])->get()->sortBy(fn (Cours $c) => [$c->chapitre->ordre ?? PHP_INT_MAX, $c->id])->values() : collect();

        return view('livewire.elearning.editeur-exercice', [
            'onglets' => self::ONGLETS,
            'exercice' => $modele,
            'suivi' => $cours->voitTout($utilisateur),
            'modifiable' => $modifiable,
            'verrouille' => $verrouille,
            'aValider' => $aValider,
            'nombreAValider' => collect($aValider)->sum(fn (array $q) => collect($q['groupes'])->where('etat', ReponsesAValider::A_VALIDER)->count()),
            'groupes' => $groupes,
            'groupe' => $groupe,
            'leconsDuGroupe' => $groupe !== null && $annee !== null
                ? Chapitre::query()->where('annee_scolaire_id', $annee->id)->where('niveau_id', $groupe['niveau_id'])->where('matiere_id', $groupe['matiere_id'])->orderBy('ordre')->get()
                : collect(),
            // Les cours du groupe, dans l'ordre des leçons : celui qu'accompagne l'exercice, ceux d'un devoir.
            'coursDuGroupe' => $coursDuGroupe,
            'coursAuChoix' => $coursDuGroupe->filter(fn (Cours $c) => (string) ($c->chapitre_id ?? '') === (string) ($this->fiche['chapitre_id'] ?? ''))->values(),
            'resultats' => $modele !== null && $this->onglet === 'resultats' ? $service->resultats($modele) : null,
            'copies' => $modele !== null && $this->onglet === 'resultats' ? $service->copies($modele) : collect(),
            'copie' => $copie,
            'correctionCopie' => $correctionCopie,
            // Aides à la correction (lot 3 du 23/12/2026).
            'aidesParQuestion' => $modele !== null && $this->onglet === 'resultats' ? $aides->parQuestion($modele) : [],
            'ressemblances' => $modele !== null && $verrouille && ($this->onglet === 'resultats' || $copie !== null) ? $aides->ressemblances($modele) : [],
            'commentairesProposes' => $copie !== null && $modifiable ? $aides->commentairesProposes($utilisateur) : [],
            'reperages' => collect($correctionCopie)->filter(fn (array $ligne) => $ligne['question']->type === Question::REDACTION)
                ->mapWithKeys(fn (array $ligne) => [$ligne['question']->id => AideCorrection::reperer((string) $ligne['texte'], $ligne['question']->criteres)])->all(),
            'questionEnCours' => $suivie,
            'ordreQuestion' => $ordreQuestion,
            'rangCopie' => (int) array_search($this->copieOuverte, array_column($ordreQuestion, 'id'), true),
            'sommesGrilles' => array_map(fn (array $question) => $this->sommeGrille($question), $this->questions),
            'aCorriger' => $modele !== null ? (int) $modele->a_corriger_count : 0,
            'bareme' => $this->bareme(),
            'types' => Question::TYPES,
            'reports' => $modele !== null && $modele->notee() && $this->onglet === 'resultats' ? app(ReportDesNotes::class)->etat($modele, $utilisateur) : [],
            'typesEvaluation' => $this->reportOuvert ? TypeEvaluation::query()->where('actif', true)->orderBy('ordre')->pluck('libelle', 'id') : collect(),
            'sansCopie' => ReportDesNotes::SANS_COPIE,
        ])->title($modele->titre ?? 'Nouvelle épreuve');
    }

    /** Ouvre une copie dans le panneau : réponses, points et commentaires. */
    public function ouvrirCopie(int $id, ExercicesEnLigne $service): void
    {
        $modele = $this->modele() ?? abort(404);
        $this->questionSuivie = null;
        $this->chargerCopie($modele, $service->copie($modele, $id) ?? abort(404));
    }

    /**
     * Corrige une rédaction ou une copie à rendre de copie en copie (lot 3 du 23/12/2026), en commençant par
     * la première qui attend encore ses points.
     */
    public function corrigerQuestion(int $question, ExercicesEnLigne $service, AidesALaCorrection $aides): void
    {
        $modele = $this->modele() ?? abort(404);
        try {
            $suivie = $aides->question($modele, $question);
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', message: $erreur->getMessage(), ton: 'erreur');

            return;
        }
        $ordre = $aides->copiesDeLaQuestion($modele, $suivie);
        if ($ordre === []) {
            $this->dispatch('notifier', message: 'Aucune copie n’a encore répondu à cette question.');

            return;
        }
        $this->questionSuivie = $suivie->id;
        $premiere = collect($ordre)->firstWhere('a_corriger', true) ?? $ordre[0];
        $this->chargerCopie($modele, $service->copie($modele, $premiere['id']) ?? abort(404));
    }

    /**
     * Question par question : copie précédente (-1) ou suivante (1). L'enseignant qui corrige enregistre
     * d'abord la copie ouverte ; qui suit seulement l'e-learning passe d'une copie à l'autre.
     */
    public function copieVoisine(int $sens, ExercicesEnLigne $service, AidesALaCorrection $aides): void
    {
        $modele = $this->modele() ?? abort(404);
        if ($this->questionSuivie === null) {
            return;
        }
        if ($service->peutModifier($this->utilisateur(), $modele) && $this->sauverCopie($modele, $service) === null) {
            return;
        }
        $this->passerA($sens, $modele, $service, $aides);
    }

    public function enregistrerCorrection(ExercicesEnLigne $service, AidesALaCorrection $aides): void
    {
        $modele = $this->modele() ?? abort(404);
        $corrigee = $this->sauverCopie($modele, $service);
        if ($corrigee === null) {
            return;
        }
        if ($this->questionSuivie !== null) {
            $this->passerA(1, $modele, $service, $aides);

            return;
        }
        $this->fermerPanneau();
        $this->dispatch('notifier', message: $corrigee->note !== null
            ? 'Copie corrigée : '.str_replace('.', ',', $corrigee->note).' / 20. L’élève voit sa note et vos commentaires.'
            : 'Correction enregistrée. Une rédaction reste sans points : la note s’affichera quand elle sera corrigée.');
    }

    public function fermerPanneau(): void
    {
        $this->copieOuverte = null;
        $this->questionSuivie = null;
        $this->reportOuvert = false;
        $this->report = [];
        $this->pointsDonnes = [];
        $this->commentaires = [];
        $this->atteints = [];
        $this->resetErrorBag();
    }

    /** Met la copie dans le panneau : points, commentaires et critères cochés de chaque question. */
    private function chargerCopie(Exercice $modele, Tentative $copie): void
    {
        $copie->loadMissing('corrections.criteresAtteints');
        $corrections = $copie->corrections->keyBy('question_id');
        $this->reportOuvert = false;
        $this->copieOuverte = $copie->id;
        $this->pointsDonnes = $copie->corrections->mapWithKeys(fn ($c) => [$c->question_id => ExercicesEnLigne::points($c->points)])->all();
        $this->commentaires = $copie->corrections->mapWithKeys(fn ($c) => [$c->question_id => (string) $c->commentaire])->all();
        $this->atteints = $modele->questions()->has('criteres')->pluck('id')->mapWithKeys(fn ($id) => [$id => $corrections->get($id)?->criteresAtteints
            ->pluck('id')->map(fn ($critere) => (string) $critere)->values()->all() ?? []])->all();
        $this->resetErrorBag();
    }

    /** Enregistre la copie ouverte ; question par question, seulement la question suivie. Null si refusé. */
    private function sauverCopie(Exercice $modele, ExercicesEnLigne $service): ?Tentative
    {
        $copie = $this->copieOuverte !== null ? $service->copie($modele, $this->copieOuverte) : null;
        abort_if($copie === null, 404);
        $garder = fn (array $valeurs) => $this->questionSuivie === null ? $valeurs : array_intersect_key($valeurs, [$this->questionSuivie => true]);
        try {
            return $service->corriger($copie, $garder($this->pointsDonnes), $garder($this->commentaires), $this->utilisateur(), $garder($this->atteints));
        } catch (RegleMetierException $erreur) {
            $this->addError('correction', $erreur->getMessage());

            return null;
        }
    }

    /**
     * Question par question : ouvre la copie voisine. Après la dernière, revient à la première qui attend
     * encore ses points ; s'il n'y en a plus, ferme le panneau.
     */
    private function passerA(int $sens, Exercice $modele, ExercicesEnLigne $service, AidesALaCorrection $aides): void
    {
        $suivie = $aides->question($modele, (int) $this->questionSuivie);
        $ordre = $aides->copiesDeLaQuestion($modele, $suivie);
        $ids = array_column($ordre, 'id');
        $rang = array_search($this->copieOuverte, $ids, true);
        $cible = $rang === false ? 0 : $rang + ($sens < 0 ? -1 : 1);
        if ($cible < 0) {
            $cible = 0;
        } elseif ($cible >= count($ids)) {
            $reste = collect($ordre)->firstWhere('a_corriger', true);
            $numero = $modele->questions()->where('ordre', '<=', $suivie->ordre)->count();
            if ($reste === null) {
                $this->fermerPanneau();
                $this->dispatch('notifier', message: 'Question '.$numero.' corrigée sur toutes les copies.');

                return;
            }
            $cible = (int) array_search($reste['id'], $ids, true);
            $this->dispatch('notifier', message: 'Dernière copie atteinte : retour à la première qui attend encore ses points.');
        }
        $this->chargerCopie($modele, $service->copie($modele, $ids[$cible]) ?? abort(404));
    }

    /** Total des points des questions saisies (les barèmes mal écrits ne comptent pas). */
    private function bareme(): string
    {
        $total = '0';
        foreach ($this->questions as $question) {
            $grille = $this->sommeGrille($question);
            if ($grille !== null) {
                $total = bcadd($total, str_replace(',', '.', $grille), 2);

                continue;
            }
            $texte = str_replace([',', ' '], ['.', ''], trim((string) ($question['points'] ?? '')));
            $texte = $texte === '' ? '1' : $texte;
            if (preg_match('/^\d{1,3}(\.\d{1,2})?$/', $texte) === 1) {
                $total = bcadd($total, $texte, 2);
            }
        }

        return ExercicesEnLigne::points($total);
    }

    /** @return list<array{id: int, libelle: string, points: string, mots: string}> */
    private function grilleEnregistree(Question $question): array
    {
        return $question->criteres->map(fn (Critere $c) => ['id' => $c->id, 'libelle' => $c->libelle, 'points' => ExercicesEnLigne::points($c->points), 'mots' => (string) $c->mots])->values()->all();
    }

    /**
     * Barème donné par la grille de correction d'une rédaction ou d'une copie (« 4 » ou « 2,5 ») ; null
     * sans grille. Les points mal écrits ne comptent pas.
     *
     * @param  array<string, mixed>  $question
     */
    private function sommeGrille(array $question): ?string
    {
        if (! in_array($question['type'] ?? null, [Question::REDACTION, Question::COPIE], true)) {
            return null;
        }
        $total = null;
        foreach ((array) ($question['criteres'] ?? []) as $critere) {
            $texte = str_replace([',', ' '], ['.', ''], trim((string) ($critere['points'] ?? '')));
            if (preg_match('/^\d{1,3}(\.\d{1,2})?$/', $texte) === 1) {
                $total = bcadd($total ?? '0', $texte, 2);
            }
        }

        return $total === null ? null : ExercicesEnLigne::points($total);
    }

    /** @return array<string, mixed> */
    private function nouvelleQuestion(string $type = Question::CHOIX): array
    {
        return [
            'type' => $type, 'enonce' => '', 'explication' => '', 'points' => '1', 'tolerance' => '', 'valeur' => '',
            'acceptees' => ['', ''], 'image_de' => null, 'image_nom' => null,
            // Réponse courte (lot 2 du 23/12/2026) : petits mots ignorés d'emblée ; faute de frappe et mots-clés au choix.
            'petits_mots' => true, 'faute' => false, 'mots_cles' => '0', 'criteres' => [],
            'choix' => [['libelle' => '', 'correct' => false], ['libelle' => '', 'correct' => false], ['libelle' => '', 'correct' => false]],
        ];
    }

    private function modele(): ?Exercice
    {
        return $this->exerciceId === null ? null : (app(ExercicesEnLigne::class)->pourEcranParId($this->utilisateur(), $this->exerciceId) ?? abort(404));
    }

    /** @param  callable(Exercice): void  $action */
    private function agir(callable $action, string $message): void
    {
        $modele = $this->modele();
        abort_if($modele === null, 404);
        try {
            $action($modele);
        } catch (RegleMetierException $erreur) {
            $this->addError('exercice', $erreur->getMessage());

            return;
        }
        $this->resetErrorBag();
        $this->dispatch('notifier', message: $message);
    }

    private function utilisateur(): User
    {
        $utilisateur = Auth::user();
        abort_unless($utilisateur instanceof User, 403);

        return $utilisateur;
    }
}
