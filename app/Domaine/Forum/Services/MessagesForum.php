<?php

namespace App\Domaine\Forum\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Forum\Modeles\GroupeForum;
use App\Domaine\Forum\Modeles\MentionForum;
use App\Domaine\Forum\Modeles\MessageForum;
use App\Domaine\Forum\Modeles\ParticipationForum;
use App\Domaine\Forum\Modeles\PieceForum;
use App\Domaine\Forum\Modeles\QuestionForum;
use App\Domaine\Forum\Support\CompteurForum;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Support\FichierLisible;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

/**
 * Messages du forum : la conversation d'un groupe, l'envoi d'un message (texte, photos, PDF, réponse à
 * un autre message, question, mentions), ce que chacun a lu, la recherche. Chaque action revérifie
 * l'accès du compte au groupe (GroupesForum::acces) : une page ouverte avant un changement ne permet
 * rien de plus.
 */
final class MessagesForum
{
    /** Messages affichés d'un coup ; « Messages plus anciens » en montre autant de plus. */
    public const PAR_PAGE = 40;

    /** Messages qu'un compte envoie au plus par minute (un élève qui inonde le groupe). */
    public const PAR_MINUTE = 15;

    /** Résultats de la recherche dans un groupe, au plus. */
    public const RESULTATS = 30;

    public function __construct(
        private readonly GroupesForum $groupes,
        private readonly QuestionsForum $questions,
        private readonly MentionsForum $mentions,
    ) {}

    /**
     * Ce qu'affiche une bulle : auteur, pièces, message cité, modérateur, personnes citées, la question
     * (sa matière, son cours, ses réponses) et, pour une réponse, la fiche de sa question (bonne réponse).
     *
     * @return array<int|string, mixed>
     */
    public static function avec(): array
    {
        return ['auteur', 'pieces', 'reponseA.auteur', 'moderateur', 'mentions.utilisateur',
            'fiche' => fn ($q) => $q->withCount(['reponses' => fn ($r) => $r->whereNull('masque_le')]),
            'fiche.matiere', 'fiche.cours', 'fiche.exercice', 'question.fiche'];
    }

    /**
     * Les derniers messages du groupe, du plus ancien au plus récent, avec leurs pièces et le message
     * auquel ils répondent.
     *
     * @return Collection<int, MessageForum>
     */
    public function fil(GroupeForum $groupe, int $nombre = self::PAR_PAGE): Collection
    {
        return MessageForum::query()->with(self::avec())
            ->where('groupe_id', $groupe->id)->orderByDesc('id')->limit(max(1, $nombre))->get()->reverse()->values();
    }

    /** Un message de ce groupe (celui auquel on répond, celui qu'on modère), ou null. */
    public function message(GroupeForum $groupe, int $id): ?MessageForum
    {
        return MessageForum::query()->with(['auteur', 'pieces', 'fiche'])->where('groupe_id', $groupe->id)->find($id);
    }

    /**
     * Messages du groupe qui contiennent ce texte, les plus récents d'abord (deux lettres au moins). Les
     * messages masqués ne se retrouvent que pour un modérateur.
     *
     * @return Collection<int, MessageForum>
     */
    public function rechercher(GroupeForum $groupe, string $recherche, bool $moderateur, int $limite = self::RESULTATS): Collection
    {
        $recherche = trim($recherche);
        if (mb_strlen($recherche) < 2) {
            return new Collection;
        }

        return MessageForum::query()->with(self::avec())->where('groupe_id', $groupe->id)
            ->when(! $moderateur, fn ($q) => $q->whereNull('masque_le'))
            ->where('texte', 'like', '%'.self::echapper($recherche).'%')
            ->orderByDesc('id')->limit($limite)->get();
    }

    /**
     * Messages à afficher pour voir celui-ci dans la conversation (lui et tous les suivants) ; null s'il
     * n'est pas du groupe.
     */
    public function rang(GroupeForum $groupe, int $messageId): ?int
    {
        if (! MessageForum::query()->where('groupe_id', $groupe->id)->whereKey($messageId)->exists()) {
            return null;
        }

        return MessageForum::query()->where('groupe_id', $groupe->id)->where('id', '>=', $messageId)->count();
    }

    /** Texte cherché par LIKE : « % » et « _ » s'y lisent tels quels. */
    public static function echapper(string $texte): string
    {
        return addcslashes($texte, '\\%_');
    }

    /** Y a-t-il des messages avant le premier affiché ? */
    public function plusAnciens(GroupeForum $groupe, int $nombre): bool
    {
        return MessageForum::query()->where('groupe_id', $groupe->id)->count() > $nombre;
    }

    /**
     * Envoie un message dans le groupe : réponse à un autre message (et au fil de sa question), ou
     * question ($question : matière, cours ou exercice en ligne, vérifiés par QuestionsForum::preparer).
     * Les membres cités par « @Prénom Nom » sont retrouvés dans le texte.
     *
     * @param  array<int, mixed>  $fichiers  photos JPG ou PNG, ou PDF, reçus du navigateur (seuls les fichiers envoyés comptent)
     * @param  array<string, mixed>|null  $question  null : un message ; sinon matiere_id, cours_id, exercice_id (facultatifs)
     */
    public function envoyer(GroupeForum $groupe, User $auteur, ?string $texte, array $fichiers = [], ?int $reponseA = null, ?array $question = null): MessageForum
    {
        $acces = $this->groupes->acces($groupe, $auteur) ?? throw new RegleMetierException('Vous ne faites pas partie de ce groupe.');
        if (! $acces->peutEcrire()) {
            throw new RegleMetierException((string) $acces->refus);
        }
        $texte = self::nettoyer($texte);
        $fichiers = array_values(array_filter($fichiers, fn ($f) => $f instanceof UploadedFile));
        foreach ($fichiers as $fichier) {
            if (! $fichier->isValid()) {
                throw new RegleMetierException('Un fichier n’a pas pu être envoyé : 10 Mo au plus, photo (JPG, PNG) ou PDF.');
            }
        }
        if ($texte === '' && $fichiers === []) {
            throw new RegleMetierException($question === null ? 'Écrivez un message ou joignez une photo.' : 'Écrivez votre question.');
        }
        if ($question !== null && $texte === '') {
            throw new RegleMetierException('Écrivez votre question en quelques mots : vos camarades la retrouveront par ce texte (la photo de l’exercice reste jointe).');
        }
        if (mb_strlen($texte) > MessageForum::LONGUEUR) {
            throw new RegleMetierException('Message trop long : '.number_format(MessageForum::LONGUEUR, 0, ',', ' ').' caractères au plus. Coupez-le en deux messages.');
        }
        if (count($fichiers) > PieceForum::MAXIMUM) {
            throw new RegleMetierException(PieceForum::MAXIMUM.' photos ou PDF au plus par message.');
        }
        $fiche = $question === null ? null : $this->questions->preparer($groupe, $question);
        $repondu = null;
        if ($reponseA !== null && $fiche === null) {
            $repondu = MessageForum::query()->with('fiche')->where('groupe_id', $groupe->id)->find($reponseA)
                ?? throw new RegleMetierException('Le message auquel vous répondez n’est plus dans ce groupe.');
        }
        // Réponse à une question, ou à l'une de ses réponses : elle rejoint le fil de la question.
        $filId = $repondu === null ? null : ($repondu->fiche !== null ? $repondu->id : $repondu->question_id);
        $cites = $this->mentions->detecter($groupe, $texte, $auteur);
        $cle = 'forum-envoi:'.$auteur->id;
        if (RateLimiter::tooManyAttempts($cle, self::PAR_MINUTE)) {
            throw new RegleMetierException('Vous écrivez très vite : attendez une minute avant d’envoyer un autre message.');
        }
        RateLimiter::hit($cle, 60);

        // Fichiers vérifiés et enregistrés d'abord : un fichier refusé n'envoie rien.
        $pieces = [];
        try {
            foreach ($fichiers as $fichier) {
                $pieces[] = FichierLisible::stockerPieceDeForum($fichier, 'forum/'.$groupe->id);
            }
        } catch (RegleMetierException $erreur) {
            Storage::disk('local')->delete(array_column($pieces, 'fichier_chemin'));
            throw $erreur;
        }

        $message = DB::transaction(function () use ($groupe, $auteur, $texte, $repondu, $filId, $fiche, $cites, $pieces) {
            $message = MessageForum::query()->create([
                'groupe_id' => $groupe->id, 'auteur_id' => $auteur->id,
                'texte' => $texte === '' ? null : $texte, 'reponse_a_id' => $repondu?->id, 'question_id' => $filId,
            ]);
            foreach ($pieces as $ordre => $piece) {
                PieceForum::query()->create(['message_id' => $message->id, 'ordre' => $ordre + 1] + $piece);
            }
            if ($fiche !== null) {
                QuestionForum::query()->create(['message_id' => $message->id, 'groupe_id' => $groupe->id] + $fiche);
            }
            foreach ($cites as $compteId) {
                MentionForum::query()->create(['message_id' => $message->id, 'user_id' => $compteId]);
            }
            GroupeForum::changer($groupe->id, ['dernier_message_id' => $message->id, 'dernier_message_le' => $message->created_at]);
            $this->marquerLuJusqua($groupe->id, $auteur->id, $message->id);

            return $message;
        });
        $this->mentions->prevenir($groupe, $auteur, $cites, $filId === null ? null : MessageForum::query()->with('auteur')->find($filId));

        return $message;
    }

    /** Le compte a lu le groupe jusqu'au dernier message. */
    public function marquerLu(GroupeForum $groupe, User $lecteur): void
    {
        $dernier = (int) GroupeForum::query()->whereKey($groupe->id)->value('dernier_message_id');
        if ($dernier > 0) {
            $this->marquerLuJusqua($groupe->id, $lecteur->id, $dernier);
        }
    }

    private function marquerLuJusqua(int $groupeId, int $compteId, int $messageId): void
    {
        $participation = ParticipationForum::query()->where('groupe_id', $groupeId)->where('user_id', $compteId)->first();
        if ($participation === null) {
            ParticipationForum::query()->create(['groupe_id' => $groupeId, 'user_id' => $compteId, 'dernier_lu_id' => $messageId]);
        } elseif ($participation->dernier_lu_id < $messageId) {
            $participation->update(['dernier_lu_id' => $messageId]);
        } else {
            return;
        }
        CompteurForum::oublier($compteId);
    }

    /**
     * La pièce jointe demandée, si ce compte lit son groupe (et son message n'est pas masqué, sauf pour
     * un modérateur) ; sinon null.
     */
    public function piece(int $pieceId, User $lecteur): ?PieceForum
    {
        $piece = PieceForum::query()->with('message')->find($pieceId);
        $groupe = $piece === null ? null : $this->groupes->trouver($piece->message->groupe_id);
        $acces = $groupe === null ? null : $this->groupes->acces($groupe, $lecteur);
        if ($acces === null || ($piece->message->estMasque() && ! $acces->moderateur)) {
            return null;
        }

        return $piece;
    }

    /** Texte d'un message : retours à la ligne uniformes, sans caractère invisible, trois lignes vides au plus. */
    public static function nettoyer(?string $texte): string
    {
        $texte = str_replace(["\r\n", "\r"], "\n", (string) $texte);
        $texte = (string) preg_replace('/[^\P{C}\n\t]/u', '', $texte);
        $texte = (string) preg_replace("/\n{3,}/", "\n\n", $texte);

        return trim($texte);
    }

    /** « Photo », « 2 photos et un PDF » : l'aperçu d'un message sans texte. */
    public static function resumePieces(MessageForum $message): string
    {
        $photos = $message->pieces->filter(fn (PieceForum $p) => $p->estUneImage())->count();
        $pdf = $message->pieces->count() - $photos;
        $parties = array_filter([
            $photos === 0 ? null : ($photos === 1 ? 'Photo' : $photos.' photos'),
            $pdf === 0 ? null : ($pdf === 1 ? 'PDF' : $pdf.' PDF'),
        ]);

        return implode(' et ', $parties);
    }

    /** « Aujourd’hui », « Hier », « Lundi 14 décembre » : séparateur de jour de la conversation. */
    public static function jour(CarbonImmutable $date): string
    {
        return match (true) {
            $date->isToday() => 'Aujourd’hui',
            $date->isYesterday() => 'Hier',
            default => ucfirst($date->translatedFormat($date->year === CarbonImmutable::now()->year ? 'l j F' : 'l j F Y')),
        };
    }
}
