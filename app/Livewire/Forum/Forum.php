<?php

namespace App\Livewire\Forum;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Forum\Modeles\GroupeForum;
use App\Domaine\Forum\Modeles\MessageForum;
use App\Domaine\Forum\Modeles\PieceForum;
use App\Domaine\Forum\Modeles\SignalementForum;
use App\Domaine\Forum\Services\AccesForum;
use App\Domaine\Forum\Services\GroupesForum;
use App\Domaine\Forum\Services\MentionsForum;
use App\Domaine\Forum\Services\MessagesForum;
use App\Domaine\Forum\Services\ModerationForum;
use App\Domaine\Forum\Services\QuestionsForum;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Support\FichierLisible;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Forum du personnel (demande du responsable du 18/12/2026) : à gauche ses groupes (classes, enseignants,
 * personnel, groupes libres), les plus actifs d'abord, avec les messages non lus ; à droite la
 * conversation, comme sur WhatsApp. La page ouverte demande toutes les quelques secondes si le groupe a
 * changé (une seule petite requête) et ne se redessine que dans ce cas. Les modérateurs masquent ou
 * rétablissent un message, traitent les signalements, mettent un membre ou le groupe en lecture seule ;
 * l'administration (forum.gerer) crée les groupes libres et choisit leurs membres.
 *
 * Lot 2 : onglet « Questions » (par matière, à résoudre ou résolues, fil d'une question, bonne réponse
 * choisie par un modérateur), question posée depuis la zone d'écriture, suggestions « @ » des membres,
 * recherche dans la conversation.
 */
#[Title('Forum')]
class Forum extends Component
{
    use WithFileUploads;

    /** Groupe ouvert (revérifié à chaque action : le compte doit le lire). */
    #[Url]
    public ?int $groupe = null;

    /** Révision du groupe affichée : la page se redessine quand elle change. */
    #[Locked]
    public int $revision = 0;

    /** Nombre de messages affichés (« Messages plus anciens » en ajoute). */
    #[Locked]
    public int $nombre = MessagesForum::PAR_PAGE;

    /** Tours d'actualisation sans changement : la liste des groupes se redessine un tour sur cinq. */
    #[Locked]
    public int $tours = 0;

    /** Message auquel on répond (revérifié à l'envoi : il doit être du groupe). */
    #[Locked]
    public ?int $reponseA = null;

    public string $texte = '';

    /** Onglet du groupe ouvert : conversation ou questions. */
    #[Url]
    public string $vue = 'conversation';

    /** Le message à envoyer est une question (lot 2), avec sa matière (facultatif, revérifiée). */
    public bool $question = false;

    public ?int $matiereQuestion = null;

    /** Filtres de l'onglet « Questions » (matière revérifiée par le filtre du groupe). */
    public ?int $filtreMatiere = null;

    public string $filtreEtat = 'ouvertes';

    public string $rechercheQuestions = '';

    #[Locked]
    public int $nombreQuestions = QuestionsForum::PAR_PAGE;

    /** Texte cherché dans la conversation (panneau « Rechercher »). */
    public string $rechercheMessages = '';

    /** @var array<int, TemporaryUploadedFile> photos et PDF joints au message */
    public array $pieces = [];

    /** @var array<int, TemporaryUploadedFile> dernier choix de fichiers, ajouté aux précédents */
    public array $ajoutPieces = [];

    public string $recherche = '';

    /** Groupes fermés (administration seulement). */
    public bool $archives = false;

    /** Panneau ouvert : infos, masquer, signaler, sourdine, lecture-seule, groupe, membres. */
    public ?string $panneau = null;

    #[Locked]
    public ?int $messageCible = null;

    #[Locked]
    public ?int $compteCible = null;

    public string $motif = '';

    public string $raison = 'moquerie';

    public string $precision = '';

    public string $duree = 'jour';

    /** @var array{nom: string, description: string, ecriture_moderateurs: bool} */
    public array $fiche = ['nom' => '', 'description' => '', 'ecriture_moderateurs' => false];

    /** Groupe libre modifié dans le panneau ; null = nouveau groupe. */
    #[Locked]
    public ?int $groupeEdite = null;

    public string $rechercheMembre = '';

    public ?int $classeAAjouter = null;

    public function mount(GroupesForum $groupes, MessagesForum $messages): void
    {
        abort_unless($groupes->estDuPersonnel($this->utilisateur(), $this->entite()), 403);
        if ($this->groupe !== null) {
            $acces = $this->accesOuvert($groupes, false);
            if ($acces === null) {
                $this->groupe = null;

                return;
            }
            $messages->marquerLu($acces->groupe, $this->utilisateur());
            $this->revision = $acces->groupe->version();
        }
    }

    /** Appelé toutes les quelques secondes par la page : redessine seulement si le groupe a changé. */
    public function actualiser(GroupesForum $groupes, MessagesForum $messages): void
    {
        $this->tours++;
        if ($this->groupe === null) {
            // Aucune conversation ouverte : la liste (messages non lus) se redessine un tour sur trois.
            if ($this->tours % 3 !== 0) {
                $this->skipRender();
            }

            return;
        }
        $revision = $groupes->revision($this->groupe);
        if ($revision === $this->revision) {
            if ($this->tours % 5 !== 0) {
                $this->skipRender();
            }

            return;
        }
        $acces = $this->accesOuvert($groupes, false);
        if ($acces !== null) {
            $messages->marquerLu($acces->groupe, $this->utilisateur());
        }
        $this->revision = $revision;
        $this->dispatch('forum-nouveaux');
    }

    // ——— Écrire ———

    public function updatedAjoutPieces(): void
    {
        $this->validate(['ajoutPieces.*' => ['file', 'max:'.intdiv(FichierLisible::POIDS_MAXIMUM, 1024)]], [
            'ajoutPieces.*.max' => 'Fichier trop lourd : 10 Mo au plus.',
            'ajoutPieces.*.uploaded' => 'Un fichier n’a pas pu être envoyé : 10 Mo au plus, photo ou PDF.',
        ]);
        foreach ($this->ajoutPieces as $fichier) {
            if (count($this->pieces) < PieceForum::MAXIMUM) {
                $this->pieces[] = $fichier;
            }
        }
        $this->ajoutPieces = [];
    }

    public function retirerPiece(int $rang): void
    {
        unset($this->pieces[$rang]);
        $this->pieces = array_values($this->pieces);
    }

    public function repondre(int $message, GroupesForum $groupes, MessagesForum $messages): void
    {
        $acces = $this->accesOuvert($groupes);
        $this->reponseA = $messages->message($acces->groupe, $message)?->id;
        $this->question = false;
        $this->dispatch('forum-ecrire');
    }

    public function annulerReponse(): void
    {
        $this->reponseA = null;
    }

    /**
     * Membres du groupe ouvert qu'on peut citer (suggestions « @ » de la zone d'écriture).
     *
     * @return list<array{id: int, nom: string, role: string}>
     */
    #[Renderless]
    public function mentionnables(GroupesForum $groupes, MentionsForum $mentions): array
    {
        $acces = $this->accesOuvert($groupes, false);

        return $acces === null ? [] : $mentions->mentionnables($acces->groupe, $this->utilisateur());
    }

    public function envoyer(GroupesForum $groupes, MessagesForum $messages): void
    {
        $this->validate(['pieces.*' => ['file', 'max:'.intdiv(FichierLisible::POIDS_MAXIMUM, 1024)]], [
            'pieces.*.max' => 'Fichier trop lourd : 10 Mo au plus.',
            'pieces.*.uploaded' => 'Un fichier n’a pas pu être envoyé : 10 Mo au plus, photo ou PDF.',
        ]);
        $acces = $this->accesOuvert($groupes);
        try {
            $messages->envoyer($acces->groupe, $this->utilisateur(), $this->texte, $this->pieces, $this->question ? null : $this->reponseA,
                $this->question ? ['matiere_id' => $this->matiereQuestion] : null);
        } catch (RegleMetierException $erreur) {
            $this->addError('texte', $erreur->getMessage());

            return;
        }
        $this->reset('texte', 'pieces', 'reponseA', 'question', 'matiereQuestion');
        $this->revision = $groupes->revision($acces->groupe->id);
        $this->dispatch('forum-envoye');
    }

    public function plusAnciens(): void
    {
        $this->nombre += MessagesForum::PAR_PAGE;
    }

    // ——— Questions (lot 2) ———

    public function voirVue(string $vue): void
    {
        $this->vue = $vue === 'questions' ? 'questions' : 'conversation';
        $this->nombreQuestions = QuestionsForum::PAR_PAGE;
    }

    /** Depuis l'onglet « Questions » : la zone d'écriture s'ouvre en mode question. */
    public function poserUneQuestion(): void
    {
        $this->vue = 'conversation';
        $this->question = true;
        $this->reponseA = null;
        $this->dispatch('forum-ecrire');
    }

    /** Une question ne répond pas à un message : cocher « Question » retire la réponse en cours. */
    public function updatedQuestion(bool $valeur): void
    {
        if ($valeur) {
            $this->reponseA = null;
        } else {
            $this->matiereQuestion = null;
        }
    }

    public function questionsPlusAnciennes(): void
    {
        $this->nombreQuestions += QuestionsForum::PAR_PAGE;
    }

    public function ouvrirQuestion(int $question): void
    {
        $this->ouvrirSurMessage('question', $question);
    }

    /** Répondre à la question du panneau : la zone d'écriture la cite, la conversation s'affiche. */
    public function repondreALaQuestion(GroupesForum $groupes, MessagesForum $messages): void
    {
        $acces = $this->accesOuvert($groupes);
        $this->reponseA = $messages->message($acces->groupe, (int) $this->messageCible)?->id;
        $this->question = false;
        $this->fermerPanneau();
        $this->vue = 'conversation';
        $this->dispatch('forum-ecrire');
    }

    public function resoudre(bool $resolue, QuestionsForum $questions, GroupesForum $groupes): void
    {
        $this->agir(fn () => $questions->resoudre($this->accesOuvert($groupes)->groupe, $this->utilisateur(), (int) $this->messageCible, $resolue),
            $resolue ? 'Question marquée résolue.' : 'Question rouverte : elle attend de nouveau une réponse.');
    }

    public function choisirBonneReponse(int $reponse, QuestionsForum $questions, GroupesForum $groupes): void
    {
        $this->agir(fn () => $questions->choisirBonneReponse($this->accesOuvert($groupes)->groupe, $this->utilisateur(), (int) $this->messageCible, $reponse),
            'Bonne réponse mise en avant : la question est résolue.');
    }

    public function retirerBonneReponse(QuestionsForum $questions, GroupesForum $groupes): void
    {
        $this->agir(fn () => $questions->choisirBonneReponse($this->accesOuvert($groupes)->groupe, $this->utilisateur(), (int) $this->messageCible, null),
            'Bonne réponse retirée.');
    }

    // ——— Recherche (lot 2) ———

    public function ouvrirRecherche(): void
    {
        $this->resetErrorBag();
        $this->rechercheMessages = '';
        $this->panneau = 'recherche';
    }

    /** Montre ce message dans la conversation : assez de messages chargés, puis la page s'y place. */
    public function allerA(int $message, GroupesForum $groupes, MessagesForum $messages): void
    {
        $rang = $messages->rang($this->accesOuvert($groupes)->groupe, $message);
        if ($rang === null) {
            $this->dispatch('notifier', ton: 'erreur', message: 'Ce message n’est plus dans le groupe.');

            return;
        }
        $this->nombre = max($this->nombre, (int) (ceil(($rang + 5) / MessagesForum::PAR_PAGE) * MessagesForum::PAR_PAGE));
        $this->fermerPanneau();
        $this->vue = 'conversation';
        $this->dispatch('forum-aller', id: $message);
    }

    // ——— Modérer ———

    public function ouvrirMasquer(int $message): void
    {
        $this->ouvrirSurMessage('masquer', $message);
    }

    public function ouvrirSignaler(int $message): void
    {
        $this->ouvrirSurMessage('signaler', $message);
        $this->raison = 'moquerie';
    }

    public function masquer(ModerationForum $moderation, GroupesForum $groupes, MessagesForum $messages): void
    {
        $this->agir(fn () => $moderation->masquer($this->messageVise($groupes, $messages), $this->utilisateur(), $this->motif),
            'Message masqué : son auteur voit le motif, les modérateurs le lisent encore.', true);
    }

    public function retablir(int $message, ModerationForum $moderation, GroupesForum $groupes, MessagesForum $messages): void
    {
        $this->messageCible = $message;
        $this->agir(fn () => $moderation->retablir($this->messageVise($groupes, $messages), $this->utilisateur()), 'Message rétabli : tout le groupe le voit de nouveau.');
    }

    public function laisser(int $message, ModerationForum $moderation, GroupesForum $groupes, MessagesForum $messages): void
    {
        $this->messageCible = $message;
        $this->agir(fn () => $moderation->laisser($this->messageVise($groupes, $messages), $this->utilisateur()), 'Signalement traité : le message reste en place.');
    }

    public function signaler(ModerationForum $moderation, GroupesForum $groupes, MessagesForum $messages): void
    {
        $this->agir(fn () => $moderation->signaler($this->messageVise($groupes, $messages), $this->utilisateur(), $this->raison, $this->precision),
            'Merci : les modérateurs du groupe sont prévenus.', true);
    }

    public function ouvrirSourdine(int $compte): void
    {
        $this->resetErrorBag();
        $this->compteCible = $compte;
        $this->motif = '';
        $this->duree = 'jour';
        $this->panneau = 'sourdine';
    }

    public function mettreEnSourdine(ModerationForum $moderation, GroupesForum $groupes): void
    {
        $this->agir(fn () => $moderation->mettreEnSourdine($this->accesOuvert($groupes)->groupe, $this->utilisateur(), (int) $this->compteCible, $this->duree, $this->motif),
            'Cette personne lit toujours le groupe, mais n’y écrit plus pendant ce temps.', 'infos');
    }

    public function leverSourdine(int $compte, ModerationForum $moderation, GroupesForum $groupes): void
    {
        $this->agir(fn () => $moderation->leverSourdine($this->accesOuvert($groupes)->groupe, $this->utilisateur(), $compte), 'Cette personne peut de nouveau écrire.');
    }

    public function ouvrirLectureSeule(): void
    {
        $this->resetErrorBag();
        $this->motif = '';
        $this->duree = 'heure';
        $this->panneau = 'lecture-seule';
    }

    public function mettreEnLectureSeule(ModerationForum $moderation, GroupesForum $groupes): void
    {
        $this->agir(fn () => $moderation->mettreEnLectureSeule($this->accesOuvert($groupes)->groupe, $this->utilisateur(), $this->duree, $this->motif),
            'Groupe en lecture seule : seuls les modérateurs y écrivent pendant ce temps.', true);
    }

    public function rouvrirEcriture(ModerationForum $moderation, GroupesForum $groupes): void
    {
        $this->agir(fn () => $moderation->rouvrirEcriture($this->accesOuvert($groupes)->groupe, $this->utilisateur()), 'Tous les membres peuvent de nouveau écrire.');
    }

    /**
     * Lot 5 : l'administration réserve l'écriture d'un groupe automatique aux modérateurs, ou l'ouvre à
     * tous ses membres (les groupes de niveau naissent réservés).
     */
    public function changerEcriture(bool $moderateursSeulement, GroupesForum $groupes): void
    {
        $this->agir(fn () => $groupes->changerEcriture($this->accesOuvert($groupes)->groupe, $this->utilisateur(), $moderateursSeulement),
            $moderateursSeulement ? 'Seuls les modérateurs écrivent maintenant dans ce groupe : les autres membres le lisent.' : 'Tous les membres écrivent maintenant dans ce groupe.', 'infos');
    }

    // ——— Groupes libres (administration) ———

    public function nouveauGroupe(): void
    {
        $this->resetErrorBag();
        $this->groupeEdite = null;
        $this->fiche = ['nom' => '', 'description' => '', 'ecriture_moderateurs' => false];
        $this->panneau = 'groupe';
    }

    public function modifierGroupe(GroupesForum $groupes): void
    {
        $groupe = $this->accesOuvert($groupes)->groupe;
        $this->resetErrorBag();
        $this->groupeEdite = $groupe->id;
        $this->fiche = ['nom' => $groupe->nom, 'description' => (string) $groupe->description, 'ecriture_moderateurs' => $groupe->ecriture_moderateurs];
        $this->panneau = 'groupe';
    }

    public function enregistrerGroupe(GroupesForum $groupes): void
    {
        try {
            if ($this->groupeEdite === null) {
                $groupe = $groupes->creer($this->entite(), $this->utilisateur(), $this->fiche);
                $this->groupe = $groupe->id;
                $this->revision = $groupe->version();
                $this->panneau = 'membres';
                $this->rechercheMembre = '';
                $this->dispatch('notifier', message: 'Groupe créé. Ajoutez maintenant ses membres : des personnes, ou toute une classe.');

                return;
            }
            $groupes->modifier($this->groupeLibre($groupes), $this->utilisateur(), $this->fiche);
        } catch (RegleMetierException $erreur) {
            $this->addError('panneau', $erreur->getMessage());

            return;
        }
        $this->panneau = 'infos';
        $this->dispatch('notifier', message: 'Groupe modifié.');
    }

    public function ouvrirMembres(): void
    {
        $this->resetErrorBag();
        $this->rechercheMembre = '';
        $this->classeAAjouter = null;
        $this->panneau = 'membres';
    }

    public function ajouterMembre(int $compte, GroupesForum $groupes): void
    {
        $this->agirSurMembres(fn () => $groupes->ajouterMembres($this->groupeLibre($groupes), $this->utilisateur(), [$compte]), 'Membre ajouté.');
    }

    public function ajouterClasse(GroupesForum $groupes): void
    {
        $this->agirSurMembres(function () use ($groupes) {
            $ajoutes = $groupes->ajouterClasse($this->groupeLibre($groupes), $this->utilisateur(), (int) $this->classeAAjouter);
            $this->classeAAjouter = null;

            return $ajoutes;
        }, null);
    }

    public function retirerMembre(int $compte, GroupesForum $groupes): void
    {
        $this->agirSurMembres(fn () => $groupes->retirerMembre($this->groupeLibre($groupes), $this->utilisateur(), $compte), 'Membre retiré : il ne voit plus le groupe.');
    }

    public function basculerModerateur(int $compte, bool $moderateur, GroupesForum $groupes): void
    {
        $this->agirSurMembres(fn () => $groupes->changerModerateur($this->groupeLibre($groupes), $this->utilisateur(), $compte, $moderateur),
            $moderateur ? 'Cette personne modère maintenant le groupe.' : 'Cette personne ne modère plus le groupe.');
    }

    public function archiverGroupe(GroupesForum $groupes): void
    {
        $this->agir(fn () => $groupes->archiver($this->groupeLibre($groupes), $this->utilisateur()), 'Groupe fermé : ses membres le relisent, plus personne n’y écrit.', true);
    }

    public function rouvrirGroupe(GroupesForum $groupes): void
    {
        $this->agir(fn () => $groupes->rouvrir($this->groupeLibre($groupes), $this->utilisateur()), 'Groupe rouvert : ses membres y écrivent de nouveau.', true);
    }

    public function ouvrirInfos(): void
    {
        $this->resetErrorBag();
        $this->panneau = 'infos';
    }

    public function fermerPanneau(): void
    {
        $this->resetErrorBag();
        $this->panneau = null;
        $this->rechercheMessages = '';
        $this->messageCible = null;
        $this->compteCible = null;
        $this->motif = '';
        $this->precision = '';
    }

    public function render(GroupesForum $groupes, MessagesForum $messages, ModerationForum $moderation, QuestionsForum $questions)
    {
        $moi = $this->utilisateur();
        $entiteId = $this->entite();
        $liste = $groupes->visibles($moi, $entiteId, $this->archives);
        $recherche = mb_strtolower(trim($this->recherche));
        if ($recherche !== '') {
            $liste = $liste->filter(fn (GroupeForum $g) => str_contains(mb_strtolower($g->titre().' '.$g->libelleType()), $recherche))->values();
        }
        $acces = $this->groupe === null ? null : $this->accesOuvert($groupes, false);
        $groupe = $acces?->groupe;
        $questionsVues = $groupe !== null && $this->vue === 'questions';
        $matieres = $groupe !== null && ($questionsVues || $this->question) ? $questions->matieres($groupe) : collect();

        return view('livewire.forum.forum', [
            'moi' => $moi,
            'liste' => $liste,
            'nonLus' => $groupes->nonLus($moi, $liste),
            'pourMoi' => $groupes->pourMoi($moi, $liste),
            'aResoudre' => $groupe ? $questions->aResoudre($groupe) : 0,
            'matieres' => $matieres,
            'questions' => $questionsVues ? $questions->liste($groupe, $acces->moderateur, [
                'etat' => $this->filtreEtat,
                'matiere' => $matieres->contains('id', $this->filtreMatiere) ? $this->filtreMatiere : null,
                'recherche' => $this->rechercheQuestions,
            ], $this->nombreQuestions) : ['questions' => collect(), 'plus' => false],
            'etats' => QuestionsForum::ETATS,
            'filQuestion' => $groupe && $this->panneau === 'question' && $this->messageCible ? $questions->fil($groupe, $this->messageCible, $acces->moderateur) : null,
            'resultats' => $groupe && $this->panneau === 'recherche' ? $messages->rechercher($groupe, $this->rechercheMessages, $acces->moderateur) : collect(),
            'derniers' => $groupes->derniersMessages($liste),
            'moderes' => $moderes = $groupes->moderes($moi, $entiteId, $liste),
            'signales' => $moderation->nombresEnAttente($moderes),
            'gere' => $groupes->gere($moi, $entiteId),
            'anneeActive' => AnneeScolaire::active()?->id,
            'acces' => $acces,
            'fil' => $groupe ? $messages->fil($groupe, $this->nombre) : collect(),
            'plusAnciens' => $groupe ? $messages->plusAnciens($groupe, $this->nombre) : false,
            'etiquettes' => $groupe ? $groupes->etiquettes($groupe) : [],
            'enAttente' => $groupe && $acces->moderateur ? $moderation->enAttente($groupe) : [],
            'reponse' => $groupe && $this->reponseA ? $messages->message($groupe, $this->reponseA) : null,
            'cible' => $groupe && $this->messageCible && in_array($this->panneau, ['masquer', 'signaler'], true) ? $messages->message($groupe, $this->messageCible) : null,
            'membres' => $groupe && in_array($this->panneau, ['infos', 'membres', 'sourdine'], true) ? $groupes->membres($groupe) : [],
            'sourdines' => $groupe && $this->panneau === 'infos' && $acces->moderateur ? $moderation->enSourdine($groupe) : [],
            'candidats' => $groupe && $this->panneau === 'membres' ? $groupes->candidats($entiteId, $this->rechercheMembre, $groupe) : [],
            'classes' => $groupe && $this->panneau === 'membres' ? $this->classes($entiteId) : collect(),
            'motifs' => SignalementForum::MOTIFS,
            'durees' => ModerationForum::DUREES,
        ]);
    }

    // ——— Aides ———

    /**
     * Le groupe ouvert, si le compte le lit encore. Sans $exiger, null quand il ne le lit plus (page
     * ouverte avant un changement) ; avec, 404.
     *
     * @return ($exiger is true ? AccesForum : AccesForum|null)
     */
    private function accesOuvert(GroupesForum $groupes, bool $exiger = true): ?AccesForum
    {
        $groupe = $this->groupe === null ? null : $groupes->trouver($this->groupe);
        $acces = $groupe === null ? null : $groupes->acces($groupe, $this->utilisateur());
        if ($acces === null && $exiger) {
            abort(404);
        }

        return $acces;
    }

    private function groupeLibre(GroupesForum $groupes): GroupeForum
    {
        return $this->accesOuvert($groupes)->groupe;
    }

    private function messageVise(GroupesForum $groupes, MessagesForum $messages): MessageForum
    {
        return $messages->message($this->accesOuvert($groupes)->groupe, (int) $this->messageCible)
            ?? throw new RegleMetierException('Ce message n’est plus dans le groupe.');
    }

    private function ouvrirSurMessage(string $panneau, int $message): void
    {
        $this->resetErrorBag();
        $this->messageCible = $message;
        $this->motif = '';
        $this->precision = '';
        $this->panneau = $panneau;
    }

    /** Action de modération : erreur dans le panneau ouvert, ou en message ; ferme le panneau (ou en ouvre un autre) si tout va bien. */
    private function agir(callable $action, string $message, bool|string $apres = false): void
    {
        try {
            $action();
        } catch (RegleMetierException $erreur) {
            if ($this->panneau !== null && $this->panneau !== 'infos') {
                $this->addError('panneau', $erreur->getMessage());
            } else {
                $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());
            }

            return;
        }
        if ($apres === true) {
            $this->fermerPanneau();
        } elseif (is_string($apres)) {
            $this->resetErrorBag();
            $this->panneau = $apres;
        }
        $this->dispatch('notifier', message: $message);
    }

    private function agirSurMembres(callable $action, ?string $message): void
    {
        try {
            $resultat = $action();
        } catch (RegleMetierException $erreur) {
            $this->addError('panneau', $erreur->getMessage());

            return;
        }
        $this->resetErrorBag();
        $this->dispatch('notifier', message: $message ?? ($resultat === 0 ? 'Ces élèves font déjà partie du groupe.' : $resultat.' élève'.($resultat > 1 ? 's ajoutés' : ' ajouté').' au groupe.'));
    }

    /** @return Collection<int, Classe> */
    private function classes(int $entiteId): Collection
    {
        $annee = AnneeScolaire::active();

        return $annee === null ? collect() : Classe::query()->where('entite_id', $entiteId)->where('annee_scolaire_id', $annee->id)
            ->enService()->orderBy('nom')->get(['id', 'nom']);
    }

    private function entite(): int
    {
        return (int) app(EntiteCourante::class)->principale();
    }

    private function utilisateur(): User
    {
        $utilisateur = Auth::user();
        abort_unless($utilisateur instanceof User, 403);

        return $utilisateur;
    }
}
