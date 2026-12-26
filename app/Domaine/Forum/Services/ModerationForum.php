<?php

namespace App\Domaine\Forum\Services;

use App\Domaine\Communication\Notifications\NotificationInterne;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Forum\Modeles\GroupeForum;
use App\Domaine\Forum\Modeles\MessageForum;
use App\Domaine\Forum\Modeles\ParticipationForum;
use App\Domaine\Forum\Modeles\QuestionForum;
use App\Domaine\Forum\Modeles\SignalementForum;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\JournalAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Modération du forum : un message n'est jamais effacé, il est masqué (date, modérateur, motif) et peut
 * être rétabli ; un membre signale un message, les modérateurs du groupe sont prévenus dans leur cloche
 * et le masquent ou le laissent ; un membre ou tout le groupe passe en lecture seule pour un temps.
 * Chaque décision est gardée au journal d'audit.
 */
final class ModerationForum
{
    /** Durées proposées pour une lecture seule : clé => [libellé, minutes]. */
    public const DUREES = [
        'heure' => ['Une heure', 60],
        'jour' => ['Un jour', 1440],
        'trois-jours' => ['Trois jours', 4320],
        'semaine' => ['Une semaine', 10080],
    ];

    public function __construct(
        private readonly GroupesForum $groupes,
        private readonly JournalAudit $journal,
    ) {}

    public function masquer(MessageForum $message, User $moderateur, string $motif): void
    {
        $groupe = $this->groupeModere($message, $moderateur);
        if ($message->estMasque()) {
            throw new RegleMetierException('Ce message est déjà masqué.');
        }
        $motif = $this->motif($motif, 'Donnez le motif : l’auteur le voit à la place de son message.');
        $maintenant = CarbonImmutable::now();
        DB::transaction(function () use ($message, $moderateur, $motif, $maintenant, $groupe) {
            $message->update(['masque_le' => $maintenant, 'masque_par' => $moderateur->id, 'masque_motif' => $motif]);
            SignalementForum::query()->where('message_id', $message->id)->whereNull('traite_le')
                ->update(['traite_le' => $maintenant, 'traite_par' => $moderateur->id, 'decision' => SignalementForum::MASQUE]);
            // Une réponse masquée n'est plus la bonne réponse de sa question.
            QuestionForum::query()->where('groupe_id', $groupe->id)->where('bonne_reponse_id', $message->id)
                ->update(['bonne_reponse_id' => null, 'bonne_reponse_par' => null]);
            GroupeForum::changer($groupe->id);
        });
        $this->journal->noter($message, 'masquage', $motif, ['groupe' => $groupe->id, 'auteur' => $message->auteur_id]);
    }

    public function retablir(MessageForum $message, User $moderateur): void
    {
        $groupe = $this->groupeModere($message, $moderateur);
        if (! $message->estMasque()) {
            throw new RegleMetierException('Ce message n’est pas masqué.');
        }
        $message->update(['masque_le' => null, 'masque_par' => null, 'masque_motif' => null]);
        GroupeForum::changer($groupe->id);
        $this->journal->noter($message, 'retablissement', null, ['groupe' => $groupe->id]);
    }

    /** Un membre signale un message : les modérateurs du groupe sont prévenus dans leur cloche. */
    public function signaler(MessageForum $message, User $membre, string $motif, ?string $precision = null): SignalementForum
    {
        $groupe = $this->groupes->trouver($message->groupe_id) ?? throw new RegleMetierException('Ce message n’existe plus.');
        if ($this->groupes->acces($groupe, $membre) === null) {
            throw new RegleMetierException('Vous ne faites pas partie de ce groupe.');
        }
        if ($message->auteur_id === $membre->id) {
            throw new RegleMetierException('Vous ne pouvez pas signaler votre propre message.');
        }
        if ($message->estMasque()) {
            throw new RegleMetierException('Ce message est déjà masqué par un modérateur.');
        }
        if (! isset(SignalementForum::MOTIFS[$motif])) {
            throw new RegleMetierException('Choisissez la raison du signalement.');
        }
        $precision = Str::squish((string) $precision);
        if (mb_strlen($precision) > 300) {
            throw new RegleMetierException('Précision trop longue : 300 caractères au plus.');
        }
        if (SignalementForum::query()->where('message_id', $message->id)->where('signale_par', $membre->id)->exists()) {
            throw new RegleMetierException('Vous avez déjà signalé ce message : les modérateurs l’examinent.');
        }
        $signalement = SignalementForum::query()->create([
            'message_id' => $message->id, 'signale_par' => $membre->id, 'motif' => $motif, 'precision' => $precision === '' ? null : $precision,
        ]);
        $auteur = $message->auteur;
        foreach ($this->aPrevenir($groupe)->reject(fn (User $u) => in_array($u->id, [$membre->id, $message->auteur_id], true)) as $destinataire) {
            $destinataire->notify(new NotificationInterne(
                'Message signalé dans le forum',
                $membre->nomComplet().' a signalé un message de '.$auteur->nomComplet().' dans « '.$groupe->titre().' » : '.mb_strtolower(SignalementForum::MOTIFS[$motif]).'.',
                'forum', 'attention', ['groupe' => $groupe->id],
            ));
        }

        return $signalement;
    }

    /** Le modérateur a lu les signalements du message et le laisse en place. */
    public function laisser(MessageForum $message, User $moderateur): void
    {
        $groupe = $this->groupeModere($message, $moderateur);
        $traites = SignalementForum::query()->where('message_id', $message->id)->whereNull('traite_le')
            ->update(['traite_le' => CarbonImmutable::now(), 'traite_par' => $moderateur->id, 'decision' => SignalementForum::MAINTENU]);
        if ($traites === 0) {
            throw new RegleMetierException('Aucun signalement n’attend sur ce message.');
        }
        GroupeForum::changer($groupe->id);
        $this->journal->noter($message, 'signalement_laisse', null, ['groupe' => $groupe->id]);
    }

    /**
     * Signalements qui attendent un modérateur, par message du groupe.
     *
     * @return array<int, list<array{qui: string, motif: string, precision: ?string}>> identifiant du message => signalements
     */
    public function enAttente(GroupeForum $groupe): array
    {
        return SignalementForum::query()->with('auteur')->whereNull('traite_le')
            ->whereHas('message', fn ($q) => $q->where('groupe_id', $groupe->id))->orderBy('id')->get()
            ->groupBy('message_id')
            ->map(fn ($lignes) => $lignes->map(fn (SignalementForum $s) => ['qui' => $s->auteur->nomComplet(), 'motif' => $s->libelleMotif(), 'precision' => $s->precision])->values()->all())
            ->all();
    }

    /**
     * Nombre de signalements en attente dans chacun de ces groupes.
     *
     * @param  list<int>  $groupes
     * @return array<int, int> identifiant du groupe => nombre de messages signalés
     */
    public function nombresEnAttente(array $groupes): array
    {
        if ($groupes === []) {
            return [];
        }

        return DB::table('forum_signalements as s')->join('forum_messages as m', 'm.id', '=', 's.message_id')
            ->whereIn('m.groupe_id', $groupes)->whereNull('s.traite_le')
            ->groupBy('m.groupe_id')->selectRaw('m.groupe_id, COUNT(DISTINCT s.message_id) AS n')
            ->pluck('n', 'groupe_id')->map(fn ($n) => (int) $n)->all();
    }

    /** Ce membre n'écrit plus dans le groupe pendant ce temps (il lit toujours). */
    public function mettreEnSourdine(GroupeForum $groupe, User $moderateur, int $compteId, string $duree, string $motif): void
    {
        $this->exigerModerateur($groupe, $moderateur);
        $cible = User::query()->find($compteId);
        $acces = $cible === null ? null : $this->groupes->acces($groupe, $cible);
        if ($cible === null || $acces === null) {
            throw new RegleMetierException('Cette personne ne fait pas partie du groupe.');
        }
        if ($acces->moderateur) {
            throw new RegleMetierException('Un modérateur du groupe ne se met pas en lecture seule.');
        }
        $jusqua = CarbonImmutable::now()->addMinutes($this->minutes($duree));
        $motif = $this->motif($motif, 'Donnez le motif : la personne le voit à la place de la zone d’écriture.');
        ParticipationForum::query()->updateOrCreate(['groupe_id' => $groupe->id, 'user_id' => $cible->id],
            ['muet_jusqu_au' => $jusqua, 'muet_motif' => $motif, 'muet_par' => $moderateur->id]);
        GroupeForum::changer($groupe->id);
        $this->journal->noter($groupe, 'sourdine', $motif, ['compte' => $cible->id, 'jusqu_au' => $jusqua->toDateTimeString()]);
    }

    public function leverSourdine(GroupeForum $groupe, User $moderateur, int $compteId): void
    {
        $this->exigerModerateur($groupe, $moderateur);
        $participation = ParticipationForum::query()->where('groupe_id', $groupe->id)->where('user_id', $compteId)->first();
        if ($participation === null || ! $participation->estMuet()) {
            throw new RegleMetierException('Cette personne peut déjà écrire.');
        }
        $participation->update(['muet_jusqu_au' => null, 'muet_motif' => null, 'muet_par' => null]);
        GroupeForum::changer($groupe->id);
        $this->journal->noter($groupe, 'sourdine_levee', null, ['compte' => $compteId]);
    }

    /**
     * Membres en lecture seule dans le groupe en ce moment.
     *
     * @return array<int, array{jusqua: CarbonImmutable, motif: ?string}> identifiant du compte => fin
     */
    public function enSourdine(GroupeForum $groupe): array
    {
        return ParticipationForum::query()->where('groupe_id', $groupe->id)->where('muet_jusqu_au', '>', CarbonImmutable::now())->get()
            ->mapWithKeys(fn (ParticipationForum $p) => [$p->user_id => ['jusqua' => $p->muet_jusqu_au, 'motif' => $p->muet_motif]])->all();
    }

    /** Seuls les modérateurs écrivent dans le groupe pendant ce temps (un conflit qui s'envenime, un examen). */
    public function mettreEnLectureSeule(GroupeForum $groupe, User $moderateur, string $duree, ?string $motif): void
    {
        $this->exigerModerateur($groupe, $moderateur);
        $motif = Str::squish((string) $motif);
        if (mb_strlen($motif) > 300) {
            throw new RegleMetierException('Motif trop long : 300 caractères au plus.');
        }
        $groupe->update(['lecture_seule_jusqu_au' => CarbonImmutable::now()->addMinutes($this->minutes($duree)), 'lecture_seule_motif' => $motif === '' ? null : $motif]);
        GroupeForum::changer($groupe->id);
    }

    public function rouvrirEcriture(GroupeForum $groupe, User $moderateur): void
    {
        $this->exigerModerateur($groupe, $moderateur);
        if (! $groupe->enLectureSeule()) {
            throw new RegleMetierException('Le groupe n’est pas en lecture seule.');
        }
        $groupe->update(['lecture_seule_jusqu_au' => null, 'lecture_seule_motif' => null]);
        GroupeForum::changer($groupe->id);
    }

    /** Le message, d'un groupe de l'établissement ouvert, s'il existe. */
    public function message(int $id): ?MessageForum
    {
        $message = MessageForum::query()->find($id);

        return $message !== null && $this->groupes->trouver($message->groupe_id) !== null ? $message : null;
    }

    /**
     * Qui prévenir d'un signalement : pour une classe ou ses parents, son professeur principal, son
     * éducateur et la vie scolaire ; pour un niveau ou ses parents (lot 5), les professeurs principaux et
     * éducateurs de ses classes et la vie scolaire ; pour un club, son encadreur et la vie scolaire ; pour
     * un groupe libre, ses modérateurs ; à défaut (et pour les autres groupes), l'administration du forum.
     *
     * @return Collection<int, User>
     */
    private function aPrevenir(GroupeForum $groupe): Collection
    {
        $comptes = new Collection;
        if (in_array($groupe->type, [GroupeForum::CLASSE, GroupeForum::PARENTS], true) && $groupe->classe !== null) {
            $personnels = array_filter([$groupe->classe->professeur_principal_id, $groupe->classe->educateur_id]);
            $comptes = User::query()->whereIn('personnel_id', $personnels)->where('actif', true)->get()
                ->merge($this->groupes->titulairesDuDroit('forum.moderer', $groupe->entite_id));
        } elseif (in_array($groupe->type, [GroupeForum::NIVEAU, GroupeForum::PARENTS_NIVEAU], true)) {
            $classes = $this->groupes->classesDuNiveau($groupe);
            $personnels = array_filter([...$classes->pluck('professeur_principal_id')->all(), ...$classes->pluck('educateur_id')->all()]);
            $comptes = User::query()->whereIn('personnel_id', $personnels)->where('actif', true)->get()
                ->merge($this->groupes->titulairesDuDroit('forum.moderer', $groupe->entite_id));
        } elseif ($groupe->type === GroupeForum::CLUB && $groupe->club !== null) {
            $comptes = User::query()->whereIn('personnel_id', array_filter([$groupe->club->encadreur_id]))->where('actif', true)->get()
                ->merge($this->groupes->titulairesDuDroit('forum.moderer', $groupe->entite_id));
        } elseif ($groupe->type === GroupeForum::LIBRE) {
            $comptes = User::query()->where('actif', true)->whereIn('id', $groupe->membres()->whereNull('retire_le')->where('moderateur', true)->select('user_id'))->get();
        }
        if ($comptes->isEmpty()) {
            $comptes = $this->groupes->titulairesDuDroit('forum.gerer', $groupe->entite_id);
        }

        return $comptes->unique('id')->values();
    }

    private function groupeModere(MessageForum $message, User $moderateur): GroupeForum
    {
        $groupe = $this->groupes->trouver($message->groupe_id) ?? throw new RegleMetierException('Ce message n’existe plus.');
        $this->exigerModerateur($groupe, $moderateur);

        return $groupe;
    }

    private function exigerModerateur(GroupeForum $groupe, User $moderateur): void
    {
        $acces = $this->groupes->acces($groupe, $moderateur);
        if ($acces === null || ! $acces->moderateur) {
            throw new RegleMetierException('Seuls les modérateurs du groupe font cela.');
        }
    }

    private function minutes(string $duree): int
    {
        return self::DUREES[$duree][1] ?? throw new RegleMetierException('Choisissez une durée.');
    }

    private function motif(string $motif, string $siVide): string
    {
        $motif = Str::squish($motif);
        if (mb_strlen($motif) < 3) {
            throw new RegleMetierException($siVide);
        }
        if (mb_strlen($motif) > 300) {
            throw new RegleMetierException('Motif trop long : 300 caractères au plus.');
        }

        return $motif;
    }
}
