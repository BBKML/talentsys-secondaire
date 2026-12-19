<?php

namespace App\Domaine\Forum\Services;

use App\Domaine\Communication\Notifications\NotificationInterne;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Forum\Modeles\GroupeForum;
use App\Domaine\Forum\Modeles\MentionForum;
use App\Domaine\Forum\Modeles\MessageForum;
use Illuminate\Support\HtmlString;

/**
 * Mentions du forum (lot 2) : « @Prénom Nom » cite un membre du groupe. La saisie propose les membres
 * dès qu'on tape « @ » ; à l'envoi, on retrouve les noms cités dans le texte. La personne citée voit un
 * « @ » sur le groupe ; un membre du personnel reçoit aussi une notification (cloche), une seule tant
 * qu'il ne l'a pas lue. Les élèves n'ont pas de cloche : jamais d'e-mail ni de SMS pour un message.
 */
final class MentionsForum
{
    public function __construct(
        private readonly GroupesForum $groupes,
    ) {}

    /**
     * Membres qu'on peut citer dans ce groupe (suggestions après « @ »), sans soi-même.
     *
     * @return list<array{id: int, nom: string, role: string}>
     */
    public function mentionnables(GroupeForum $groupe, User $moi): array
    {
        return collect($this->groupes->membres($groupe))
            ->reject(fn (array $m) => $m['utilisateur']->id === $moi->id)
            ->map(fn (array $m) => ['id' => (int) $m['utilisateur']->id, 'nom' => $m['utilisateur']->nomComplet(), 'role' => $m['role']])
            ->values()->all();
    }

    /**
     * Membres du groupe cités dans le texte par « @Prénom Nom » (majuscules indifférentes), au plus
     * MentionForum::MAXIMUM, sans l'auteur.
     *
     * @return list<int>
     */
    public function detecter(GroupeForum $groupe, string $texte, User $auteur): array
    {
        if (! str_contains($texte, '@')) {
            return [];
        }
        $cites = [];
        // Les noms les plus longs d'abord, retirés du texte une fois trouvés : « @Awa Koné Traoré » ne
        // cite pas aussi « Awa Koné ».
        $membres = collect($this->groupes->membres($groupe))->map(fn (array $m) => $m['utilisateur'])
            ->reject(fn (User $compte) => $compte->id === $auteur->id)
            ->sortByDesc(fn (User $compte) => mb_strlen($compte->nomComplet()));
        foreach ($membres as $compte) {
            $motif = self::motif($compte->nomComplet());
            if ($motif !== null && preg_match($motif, $texte) === 1) {
                $cites[] = (int) $compte->id;
                $texte = (string) preg_replace($motif, '', $texte);
                if (count($cites) >= MentionForum::MAXIMUM) {
                    break;
                }
            }
        }

        return $cites;
    }

    /**
     * Texte d'un message, échappé, les personnes citées en gras.
     *
     * @param  iterable<User>  $cites
     */
    public static function html(string $texte, iterable $cites): HtmlString
    {
        $html = e($texte);
        $reperes = [];
        foreach (collect($cites)->sortByDesc(fn (User $compte) => mb_strlen($compte->nomComplet())) as $compte) {
            $motif = self::motif(e($compte->nomComplet()));
            if ($motif === null) {
                continue;
            }
            $html = (string) preg_replace_callback($motif, function (array $trouve) use (&$reperes) {
                $reperes[] = '<span class="font-semibold text-encre-700">'.$trouve[0].'</span>';

                return "\u{E000}".(count($reperes) - 1)."\u{E001}";
            }, $html);
        }
        $html = (string) preg_replace_callback("/\u{E000}(\\d+)\u{E001}/u", fn (array $r) => $reperes[(int) $r[1]] ?? '', $html);

        return new HtmlString($html);
    }

    /**
     * Prévient par la cloche les membres du personnel cités, et l'auteur (du personnel) d'une question
     * à laquelle on vient de répondre. Les élèves et les parents n'ont pas de cloche : le « @ » de leur
     * liste des groupes les prévient.
     *
     * @param  list<int>  $cites
     */
    public function prevenir(GroupeForum $groupe, User $auteur, array $cites, ?MessageForum $question): void
    {
        // Un compte de parent (fiche de responsable, sans rôle du personnel) n'a pas de cloche.
        $personnel = $cites === [] && $question === null ? collect() : $this->groupes->idsDuPersonnel($groupe->entite_id);
        $aUneCloche = fn (User $compte) => $compte->eleve_id === null && $compte->actif && ($compte->tuteur_id === null || $personnel->contains((int) $compte->id));
        if ($cites !== []) {
            foreach (User::query()->whereIn('id', $cites)->get()->filter($aUneCloche) as $compte) {
                $this->notifier($compte, $groupe, 'Vous êtes cité dans le forum', $auteur->nomComplet().' vous a cité dans « '.$groupe->titre().' ».');
            }
        }
        $demandeur = $question?->auteur;
        if ($demandeur !== null && $demandeur->id !== $auteur->id && ! in_array((int) $demandeur->id, $cites, true)
            && $aUneCloche($demandeur)) {
            $this->notifier($demandeur, $groupe, 'Réponse à votre question', $auteur->nomComplet().' a répondu à votre question dans « '.$groupe->titre().' ».');
        }
    }

    /** Une seule notification non lue par groupe et par sujet : une conversation animée ne remplit pas la cloche. */
    private function notifier(User $compte, GroupeForum $groupe, string $titre, string $texte): void
    {
        $deja = $compte->unreadNotifications()->where('data->route', 'forum')->where('data->parametres->groupe', $groupe->id)
            ->where('data->titre', $titre)->exists();
        if (! $deja) {
            $compte->notify(new NotificationInterne($titre, $texte, 'forum', 'info', ['groupe' => $groupe->id]));
        }
    }

    /** Motif d'une mention de ce nom : « @ », le nom, puis rien qui prolonge le mot. */
    private static function motif(string $nom): ?string
    {
        $nom = trim($nom);

        return $nom === '' ? null : '/@'.preg_quote($nom, '/').'(?![\p{L}\p{N}])/iu';
    }
}
