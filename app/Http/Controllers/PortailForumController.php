<?php

namespace App\Http\Controllers;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Forum\Modeles\QuestionForum;
use App\Domaine\Forum\Modeles\SignalementForum;
use App\Domaine\Forum\Services\AccesForum;
use App\Domaine\Forum\Services\CharteForum;
use App\Domaine\Forum\Services\GroupesForum;
use App\Domaine\Forum\Services\MentionsForum;
use App\Domaine\Forum\Services\MessagesForum;
use App\Domaine\Forum\Services\ModerationForum;
use App\Domaine\Forum\Services\ParentsEtClubsForum;
use App\Domaine\Forum\Services\QuestionsForum;
use App\Domaine\Portail\Services\Portail;
use App\Domaine\Portail\Support\MenuPortail;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\Modules;
use App\Http\Controllers\Concerns\SertUnFichierLisible;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Forum dans le portail élève (demande du responsable du 18/12/2026) : l'élève, depuis son propre compte
 * (jamais un parent, jamais l'aperçu du super administrateur), lit et écrit dans le groupe de sa classe
 * et dans les groupes libres dont il est membre. Pages sans JavaScript (CA-POR-02) : on écrit avec le
 * formulaire, « Actualiser » recharge la conversation. resources/js/forum.js ajoute seulement la mise à
 * jour toute seule et l'envoi sans recharger la page. Toute adresse d'un groupe que l'élève ne lit pas
 * est introuvable (404).
 *
 * Lot 2 : onglet « Questions » (filtres par matière et par état), page d'une question et de ses réponses,
 * question posée depuis un cours ou un exercice en ligne (?cours= ou ?exercice=), recherche dans le
 * groupe, liste des membres pour les suggestions « @ ».
 *
 * Lot 3 : le parent, depuis son propre compte (jamais l'aperçu du super administrateur), retrouve ici le
 * groupe des parents de la classe de chacun de ses enfants, quand l'établissement l'a ouvert ; l'élève y
 * retrouve aussi les groupes de ses clubs. Mêmes pages, mêmes règles ; le parent accepte la charte des
 * parents et écrit à toute heure.
 */
class PortailForumController extends Controller
{
    use SertUnFichierLisible;

    public function index(Request $requete, Portail $portail, GroupesForum $groupes, CharteForum $charte): View
    {
        [$compte, $enfants, $inscription, $entites] = $this->lecteur($requete, $portail);
        // Un parent dont les enfants sont dans deux établissements du groupe lit les groupes des deux.
        $liste = collect($entites)->flatMap(fn (int $entite) => $groupes->visibles($compte, $entite))
            ->sortBy(fn ($g) => [$g->dernier_message_le === null ? 1 : 0, -($g->dernier_message_le?->getTimestamp() ?? 0), $g->titre()])->values();
        $aAccepter = collect($entites)->first(fn (int $entite) => ! $charte->acceptee($compte, $entite));
        $parent = $inscription === null;

        return view('portail.forum', [
            'menuPortail' => MenuPortail::pour($enfants, $inscription?->eleve_id, 'forum'),
            'moi' => $compte,
            'parent' => $parent,
            'liste' => $liste,
            'nonLus' => $groupes->nonLus($compte, $liste),
            'pourMoi' => $groupes->pourMoi($compte, $liste),
            'derniers' => $groupes->derniersMessages($liste),
            'charte' => $aAccepter === null ? null : $charte->texte($aAccepter, $parent),
            'entiteCharte' => $aAccepter,
            'horaires' => $charte->horaires($entites[0]),
        ]);
    }

    public function groupe(Request $requete, int $groupe, Portail $portail, GroupesForum $groupes, MessagesForum $messages, CharteForum $charte, QuestionsForum $questions): View
    {
        [$eleve, $enfants, $inscription, $entites] = $this->lecteur($requete, $portail);
        $acces = $this->acces($groupe, $eleve, $groupes, $entites);
        $messages->marquerLu($acces->groupe, $eleve);
        $nombre = $this->nombre($requete);
        // Question posée depuis un cours ou un exercice en ligne de la classe (bouton de l'E-learning, élève seulement).
        $ressource = $inscription !== null && $acces->peutEcrire() && ($requete->filled('cours') || $requete->filled('exercice'))
            ? $questions->ressource($acces->groupe, $requete->integer('cours') ?: null, $requete->integer('cours') ? null : ($requete->integer('exercice') ?: null))
            : null;

        return view('portail.forum-groupe', [
            'menuPortail' => MenuPortail::pour($enfants, $inscription?->eleve_id, 'forum'),
            'charte' => $acces->charteAAccepter ? $charte->texte($acces->groupe->entite_id, $acces->parent) : null,
            'reponse' => $requete->filled('repondre') && $acces->peutEcrire() ? $messages->message($acces->groupe, (int) $requete->query('repondre')) : null,
            'revision' => $acces->groupe->version(),
            'matieres' => $questions->matieres($acces->groupe),
            'ressource' => $ressource,
            'enQuestion' => $ressource !== null || $requete->boolean('question') || old('question') === '1',
            'aResoudre' => $questions->aResoudre($acces->groupe),
        ] + $this->donneesDuFil($acces, $eleve, $inscription, $nombre, $groupes, $messages));
    }

    /** Onglet « Questions » : les questions du groupe, filtrées par état, matière et texte. */
    public function questions(Request $requete, int $groupe, Portail $portail, GroupesForum $groupes, QuestionsForum $questions): View
    {
        [$eleve, $enfants, $inscription, $entites] = $this->lecteur($requete, $portail);
        $acces = $this->acces($groupe, $eleve, $groupes, $entites);
        $matieres = $questions->matieres($acces->groupe);
        $etat = array_key_exists((string) $requete->query('etat'), QuestionsForum::ETATS) ? (string) $requete->query('etat') : 'ouvertes';
        $matiere = $matieres->contains('id', $requete->integer('matiere')) ? $requete->integer('matiere') : null;
        $nombre = min(10 * QuestionsForum::PAR_PAGE, max(QuestionsForum::PAR_PAGE, $requete->integer('nombre', QuestionsForum::PAR_PAGE)));

        return view('portail.forum-questions', [
            'menuPortail' => MenuPortail::pour($enfants, $inscription?->eleve_id, 'forum'),
            'acces' => $acces,
            'groupe' => $acces->groupe,
            'matieres' => $matieres,
            'etats' => QuestionsForum::ETATS,
            'filtres' => ['etat' => $etat, 'matiere' => $matiere, 'q' => trim((string) $requete->query('q'))],
            'nombre' => $nombre,
            'aResoudre' => $questions->aResoudre($acces->groupe),
        ] + $questions->liste($acces->groupe, $acces->moderateur, ['etat' => $etat, 'matiere' => $matiere, 'recherche' => (string) $requete->query('q')], $nombre));
    }

    /** Une question et ses réponses, avec le formulaire pour y répondre. */
    public function question(Request $requete, int $groupe, int $question, Portail $portail, GroupesForum $groupes, MessagesForum $messages, QuestionsForum $questions): View
    {
        [$eleve, $enfants, $inscription, $entites] = $this->lecteur($requete, $portail);
        $acces = $this->acces($groupe, $eleve, $groupes, $entites);
        $fil = $questions->fil($acces->groupe, $question, $acces->moderateur) ?? abort(404);
        $messages->marquerLu($acces->groupe, $eleve);

        return view('portail.forum-question', [
            'menuPortail' => MenuPortail::pour($enfants, $inscription?->eleve_id, 'forum'),
            'acces' => $acces,
            'groupe' => $acces->groupe,
            'moi' => $eleve,
            'etiquettes' => $groupes->etiquettes($acces->groupe),
            'motifs' => SignalementForum::MOTIFS,
            'lienRessource' => $this->adresseRessource($inscription),
            'aResoudre' => $questions->aResoudre($acces->groupe),
        ] + $fil);
    }

    /** L'auteur de la question la marque résolue, ou la rouvre. */
    public function resoudre(Request $requete, int $groupe, int $question, Portail $portail, GroupesForum $groupes, QuestionsForum $questions): RedirectResponse
    {
        [$eleve, , , $entites] = $this->lecteur($requete, $portail);
        $acces = $this->acces($groupe, $eleve, $groupes, $entites);
        $resolue = $requete->boolean('resolue');
        try {
            $questions->resoudre($acces->groupe, $eleve, $question, $resolue);
        } catch (RegleMetierException $erreur) {
            return redirect()->route('portail.forum.question', ['groupe' => $acces->groupe->id, 'question' => $question])->with('erreur', $erreur->getMessage());
        }

        return redirect()->route('portail.forum.question', ['groupe' => $acces->groupe->id, 'question' => $question])
            ->with('succes', $resolue ? 'Question marquée résolue : merci à ceux qui vous ont aidé.' : 'Question rouverte : vos camarades peuvent de nouveau y répondre.');
    }

    /** Recherche dans les messages du groupe. */
    public function recherche(Request $requete, int $groupe, Portail $portail, GroupesForum $groupes, MessagesForum $messages): View
    {
        [$eleve, $enfants, $inscription, $entites] = $this->lecteur($requete, $portail);
        $acces = $this->acces($groupe, $eleve, $groupes, $entites);
        $recherche = trim((string) $requete->query('q'));

        return view('portail.forum-recherche', [
            'menuPortail' => MenuPortail::pour($enfants, $inscription?->eleve_id, 'forum'),
            'acces' => $acces,
            'groupe' => $acces->groupe,
            'moi' => $eleve,
            'recherche' => $recherche,
            'resultats' => $messages->rechercher($acces->groupe, $recherche, $acces->moderateur),
            'etiquettes' => $groupes->etiquettes($acces->groupe),
            'lienRessource' => $this->adresseRessource($inscription),
        ]);
    }

    /** Membres du groupe qu'on peut citer : suggestions « @ » de la zone d'écriture (forum.js). */
    public function membres(Request $requete, int $groupe, Portail $portail, GroupesForum $groupes, MentionsForum $mentions): JsonResponse
    {
        [$eleve, , , $entites] = $this->lecteur($requete, $portail);
        $acces = $this->acces($groupe, $eleve, $groupes, $entites);

        return response()->json($mentions->mentionnables($acces->groupe, $eleve), 200, ['Cache-Control' => 'no-store, private']);
    }

    /**
     * La conversation seule, pour la mise à jour sans recharger la page : rien (204) si le groupe n'a pas
     * changé depuis la révision affichée.
     */
    public function fil(Request $requete, int $groupe, Portail $portail, GroupesForum $groupes, MessagesForum $messages): Response
    {
        [$eleve, , $inscription, $entites] = $this->lecteur($requete, $portail);
        $acces = $this->acces($groupe, $eleve, $groupes, $entites);
        $revision = $groupes->revision($acces->groupe->id);
        if ((int) $requete->query('depuis', '-1') === $revision) {
            return response()->noContent();
        }
        $messages->marquerLu($acces->groupe, $eleve);

        return response()->view('portail.partiels.forum-fil', $this->donneesDuFil($acces, $eleve, $inscription, $this->nombre($requete), $groupes, $messages), 200, [
            'X-Forum-Revision' => (string) $revision,
            // La page se recharge quand l'élève gagne ou perd le droit d'écrire (lecture seule, heures).
            'X-Forum-Ecriture' => $acces->peutEcrire() ? '1' : '0',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function envoyer(Request $requete, int $groupe, Portail $portail, GroupesForum $groupes, MessagesForum $messages): RedirectResponse|JsonResponse
    {
        [$eleve, , , $entites] = $this->lecteur($requete, $portail);
        $acces = $this->acces($groupe, $eleve, $groupes, $entites);
        $fichiers = $requete->file('pieces');
        $question = $requete->boolean('question') ? $requete->only(['matiere_id', 'cours_id', 'exercice_id']) : null;
        $reponseA = $question === null && $requete->filled('reponse_a') ? (int) $requete->input('reponse_a') : null;
        // Réponse écrite depuis la page d'une question : on y revient.
        $retour = $requete->integer('retour_question') ?: null;
        try {
            $messages->envoyer($acces->groupe, $eleve, (string) $requete->input('texte'), is_array($fichiers) ? array_values($fichiers) : [], $reponseA, $question);
        } catch (RegleMetierException $erreur) {
            if ($requete->expectsJson()) {
                return response()->json(['message' => $erreur->getMessage()], 422);
            }
            $page = $retour !== null
                ? route('portail.forum.question', ['groupe' => $acces->groupe->id, 'question' => $retour])
                : route('portail.forum.groupe', ['groupe' => $acces->groupe->id] + ($reponseA !== null ? ['repondre' => $reponseA] : [])
                    + array_filter(['cours' => $question['cours_id'] ?? null, 'exercice' => $question['exercice_id'] ?? null]));

            return redirect()->to($page.'#ecrire')->with('erreur', $erreur->getMessage())->withInput($requete->only('texte', 'question', 'matiere_id'));
        }

        return $requete->expectsJson()
            ? response()->json(['envoye' => true])
            : redirect()->route($retour !== null ? 'portail.forum.question' : 'portail.forum.groupe', ['groupe' => $acces->groupe->id] + ($retour !== null ? ['question' => $retour] : []))
                ->with('succes', $question === null ? null : ($acces->parent
                    ? 'Question posée : les autres parents et le professeur principal peuvent y répondre.'
                    : 'Question posée : vos camarades et vos enseignants peuvent y répondre.'));
    }

    public function signaler(Request $requete, int $message, Portail $portail, ModerationForum $moderation): RedirectResponse
    {
        [$eleve] = $this->lecteur($requete, $portail);
        $modele = $moderation->message($message) ?? abort(404);
        try {
            $moderation->signaler($modele, $eleve, (string) $requete->input('motif'), (string) $requete->input('precision'));
        } catch (RegleMetierException $erreur) {
            return redirect()->route('portail.forum.groupe', ['groupe' => $modele->groupe_id])->with('erreur', $erreur->getMessage());
        }

        return redirect()->route('portail.forum.groupe', ['groupe' => $modele->groupe_id])
            ->with('succes', 'Merci : les adultes qui surveillent le groupe sont prévenus. Celui qui a écrit le message ne sait pas que c’est vous.');
    }

    public function accepterCharte(Request $requete, Portail $portail, CharteForum $charte, GroupesForum $groupes): RedirectResponse
    {
        [$eleve, , , $entites] = $this->lecteur($requete, $portail);
        $retour = (int) $requete->input('groupe');
        $groupe = $retour > 0 ? $groupes->trouver($retour) : null;
        $groupe = $groupe !== null && in_array($groupe->entite_id, $entites, true) && $groupes->acces($groupe, $eleve) !== null ? $groupe : null;
        // La charte de l'établissement du groupe, ou de celui choisi par la page (parent de deux établissements).
        $entite = $groupe->entite_id ?? (in_array($requete->integer('entite'), $entites, true) ? $requete->integer('entite') : $entites[0]);
        $charte->accepter($eleve, $entite);

        return ($groupe !== null
            ? redirect()->route('portail.forum.groupe', ['groupe' => $groupe->id])
            : redirect()->route('portail.forum'))->with('succes', 'Charte acceptée : vous pouvez écrire dans vos groupes.');
    }

    public function piece(Request $requete, int $piece, Portail $portail, MessagesForum $messages): BinaryFileResponse
    {
        [$eleve] = $this->lecteur($requete, $portail);

        return $this->servirPieceDeForum($messages->piece($piece, $eleve) ?? abort(404));
    }

    /**
     * Ce qu'affiche la conversation (page entière ou mise à jour).
     *
     * @return array<string, mixed>
     */
    private function donneesDuFil(AccesForum $acces, User $eleve, ?Inscription $inscription, int $nombre, GroupesForum $groupes, MessagesForum $messages): array
    {
        return [
            'acces' => $acces,
            'groupe' => $acces->groupe,
            'moi' => $eleve,
            'fil' => $messages->fil($acces->groupe, $nombre),
            'nombre' => $nombre,
            'plusAnciens' => $messages->plusAnciens($acces->groupe, $nombre),
            'etiquettes' => $groupes->etiquettes($acces->groupe),
            'motifs' => SignalementForum::MOTIFS,
            'lienRessource' => $this->adresseRessource($inscription),
        ];
    }

    /**
     * Adresse du cours ou de l'exercice dont part une question, dans le portail de l'élève ; null quand
     * l'E-learning est fermé.
     *
     * @return (\Closure(QuestionForum): ?string)|null
     */
    private function adresseRessource(?Inscription $inscription): ?\Closure
    {
        if ($inscription === null || ! app(Modules::class)->actif('elearning', $inscription->entite_id)) {
            return null;
        }

        return fn (QuestionForum $fiche) => match (true) {
            $fiche->cours_id !== null => route('portail.elearning.cours', ['eleve' => $inscription->eleve_id, 'cours' => $fiche->cours_id]),
            $fiche->exercice_id !== null => route('portail.elearning.exercice', ['eleve' => $inscription->eleve_id, 'exercice' => $fiche->exercice_id]),
            default => null,
        };
    }

    private function nombre(Request $requete): int
    {
        return min(10 * MessagesForum::PAR_PAGE, max(MessagesForum::PAR_PAGE, (int) $requete->query('nombre', (string) MessagesForum::PAR_PAGE)));
    }

    /** @param  list<int>  $entites  établissements où ce compte lit le forum */
    private function acces(int $groupe, User $compte, GroupesForum $groupes, array $entites): AccesForum
    {
        $modele = $groupes->trouver($groupe);

        return ($modele === null || ! in_array($modele->entite_id, $entites, true) ? null : $groupes->acces($modele, $compte)) ?? abort(404);
    }

    /**
     * Le compte connecté et ses « enfants » : l'élève (lui-même, avec son inscription), ou, lot 3, le parent
     * (sans inscription choisie), avec les établissements où il lit le forum. Sinon l'adresse est introuvable :
     * forum fermé, groupes de parents fermés, aperçu du super administrateur.
     *
     * @return array{0: User, 1: list<array{eleve: Eleve, inscription: Inscription, financier: bool}>, 2: ?Inscription, 3: non-empty-list<int>}
     */
    private function lecteur(Request $requete, Portail $portail): array
    {
        $compte = $requete->attributes->get('parent_portail');
        abort_unless($compte instanceof User && $compte->exists, 404);
        $enfants = $portail->enfants($compte);
        if ($portail->estEleve($compte)) {
            $inscription = $enfants[0]['inscription'] ?? abort(404);
            $portail->exigerModule($inscription, 'forum');

            return [$compte, $enfants, $inscription, [(int) $inscription->entite_id]];
        }
        abort_unless(CharteForum::estParent($compte), 404);
        $entites = app(ParentsEtClubsForum::class)->entitesDuParent($enfants);

        return $entites === [] ? abort(404) : [$compte, $enfants, null, $entites];
    }
}
