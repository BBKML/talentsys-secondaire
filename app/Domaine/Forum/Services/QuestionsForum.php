<?php

namespace App\Domaine\Forum\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Elearning\Modeles\Cours;
use App\Domaine\Elearning\Modeles\Exercice;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Forum\Modeles\GroupeForum;
use App\Domaine\Forum\Modeles\MessageForum;
use App\Domaine\Forum\Modeles\QuestionForum;
use App\Domaine\Pedagogie\Modeles\Affectation;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\Modules;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Questions du forum (lot 2) : l'élève pose une question sur un exercice (sa matière, une photo, le
 * cours ou l'exercice en ligne dont il part) ; ses camarades répondent dans le fil de la question ; son
 * auteur ou un modérateur la marque « résolue » ; un modérateur (ses enseignants) met en avant la bonne
 * réponse. L'onglet « Questions » les retrouve par matière : les réponses ne se perdent pas dans la
 * conversation. Chaque action revérifie l'accès au groupe.
 */
final class QuestionsForum
{
    /** Questions affichées d'un coup ; « Questions plus anciennes » en montre autant de plus. */
    public const PAR_PAGE = 20;

    /** Filtre de l'onglet « Questions ». */
    public const ETATS = ['ouvertes' => 'À résoudre', 'resolues' => 'Résolues', 'toutes' => 'Toutes'];

    public function __construct(
        private readonly GroupesForum $groupes,
    ) {}

    /**
     * Matières qu'on choisit pour une question : celles qu'on enseigne dans la classe du groupe (ou de
     * ses parents) ; lot 5, dans les classes du niveau (ou de ses parents), la matière du groupe d'une
     * discipline ; dans un autre groupe, toutes les matières actives.
     *
     * @return Collection<int, Matiere>
     */
    public function matieres(GroupeForum $groupe): Collection
    {
        $requete = Matiere::query()->where('actif', true)->orderBy('libelle');
        if (in_array($groupe->type, [GroupeForum::CLASSE, GroupeForum::PARENTS], true)) {
            $requete->whereIn('id', Affectation::query()->select('matiere_id')->where('classe_id', (int) $groupe->classe_id)
                ->enCoursOuAVenir(CarbonImmutable::today()));
        } elseif (in_array($groupe->type, [GroupeForum::NIVEAU, GroupeForum::PARENTS_NIVEAU], true)) {
            $requete->whereIn('id', Affectation::query()->select('matiere_id')->whereIn('classe_id', $this->groupes->classesDuNiveau($groupe)->pluck('id'))
                ->enCoursOuAVenir(CarbonImmutable::today()));
        } elseif ($groupe->type === GroupeForum::DISCIPLINE) {
            $requete->whereKey((int) $groupe->matiere_id);
        }

        return $requete->get(['id', 'libelle', 'libelle_court']);
    }

    /**
     * Ce qu'on joint à une nouvelle question, vérifié : une matière de la classe (ou aucune), ou le cours
     * ou l'exercice d'entraînement en ligne pour la classe du groupe (sa matière est alors celle de la
     * question).
     *
     * @param  array<string, mixed>  $donnees  matiere_id, cours_id, exercice_id (reçus du navigateur)
     * @return array{matiere_id: ?int, cours_id: ?int, exercice_id: ?int}
     */
    public function preparer(GroupeForum $groupe, array $donnees): array
    {
        $matiere = self::entier($donnees['matiere_id'] ?? null);
        $cours = self::entier($donnees['cours_id'] ?? null);
        $exercice = $cours === null ? self::entier($donnees['exercice_id'] ?? null) : null;
        if ($cours !== null || $exercice !== null) {
            $ressource = $this->ressource($groupe, $cours, $exercice)
                ?? throw new RegleMetierException('Ce cours ou cet exercice n’est plus en ligne pour la classe : posez votre question sans lui.');

            return ['matiere_id' => (int) $ressource->matiere_id, 'cours_id' => $cours, 'exercice_id' => $exercice];
        }
        if ($matiere !== null && ! $this->matieres($groupe)->contains('id', $matiere)) {
            throw new RegleMetierException('Choisissez une matière de la classe, ou aucune.');
        }

        return ['matiere_id' => $matiere, 'cours_id' => null, 'exercice_id' => null];
    }

    /**
     * Le cours, ou l'exercice d'entraînement, en ligne pour la classe de ce groupe ; sinon null (autre
     * classe, retiré, interrogation ou devoir noté : on ne demande pas la réponse à ses camarades).
     */
    public function ressource(GroupeForum $groupe, ?int $cours, ?int $exercice): Cours|Exercice|null
    {
        if ($groupe->type !== GroupeForum::CLASSE || $groupe->classe_id === null) {
            return null;
        }
        $deLaClasse = fn (Builder $c) => $c->where('classes.id', $groupe->classe_id);
        if ($cours !== null) {
            return Cours::query()->enLigne()->where('entite_id', $groupe->entite_id)->where('annee_scolaire_id', $groupe->annee_scolaire_id)
                ->whereHas('classes', $deLaClasse)->with(['matiere', 'chapitre'])->find($cours);
        }

        return $exercice === null ? null : Exercice::query()->enLigne()->where('entite_id', $groupe->entite_id)->where('annee_scolaire_id', $groupe->annee_scolaire_id)
            ->where('nature', Exercice::ENTRAINEMENT)->whereHas('classes', $deLaClasse)->with('matiere')->find($exercice);
    }

    /**
     * Adresse du bouton « Poser une question à la classe » d'un cours ou d'un exercice d'entraînement du
     * portail : l'élève lui-même (jamais un parent), forum ouvert, groupe de sa classe où il peut écrire
     * (ou dont il doit d'abord accepter la charte). Null sinon : pas de bouton pendant une interrogation,
     * en dehors des heures, pour une interrogation ou un devoir noté.
     */
    public function adresseDepuis(User $compte, Inscription $inscription, Cours|Exercice $ressource): ?string
    {
        if (! $compte->exists || $compte->eleve_id === null || $compte->eleve_id !== $inscription->eleve_id
            || ($ressource instanceof Exercice && $ressource->nature !== Exercice::ENTRAINEMENT)
            || ! app(Modules::class)->actif('forum', $inscription->entite_id) || $inscription->classe === null) {
            return null;
        }
        $groupe = $this->groupes->groupeDeClasse($inscription->classe);
        $acces = $this->groupes->acces($groupe, $compte);
        if ($acces === null || (! $acces->peutEcrire() && ! $acces->charteAAccepter)) {
            return null;
        }

        return route('portail.forum.groupe', ['groupe' => $groupe->id, $ressource instanceof Cours ? 'cours' : 'exercice' => $ressource->id]).'#ecrire';
    }

    /**
     * Les questions du groupe, les plus récentes d'abord, avec le nombre de réponses visibles. Un
     * message masqué n'apparaît qu'aux modérateurs.
     *
     * @param  array{matiere?: ?int, etat?: ?string, recherche?: ?string}  $filtres
     * @return array{questions: Collection<int, QuestionForum>, plus: bool}
     */
    public function liste(GroupeForum $groupe, bool $moderateur, array $filtres = [], int $nombre = self::PAR_PAGE): array
    {
        $etat = $filtres['etat'] ?? 'ouvertes';
        $matiere = $filtres['matiere'] ?? null;
        $recherche = trim((string) ($filtres['recherche'] ?? ''));
        $questions = QuestionForum::query()->where('groupe_id', $groupe->id)
            ->with(['message.auteur', 'message.pieces', 'matiere', 'cours.chapitre', 'exercice'])
            ->withCount(['reponses' => fn (Builder $q) => $q->whereNull('masque_le')])
            ->when(! $moderateur, fn (Builder $q) => $q->whereHas('message', fn (Builder $m) => $m->whereNull('masque_le')))
            ->when($etat === 'ouvertes', fn (Builder $q) => $q->whereNull('resolue_le'))
            ->when($etat === 'resolues', fn (Builder $q) => $q->whereNotNull('resolue_le'))
            ->when($matiere !== null, fn (Builder $q) => $q->where('matiere_id', $matiere))
            ->when(mb_strlen($recherche) >= 2, fn (Builder $q) => $q->whereHas('message', fn (Builder $m) => $m->where('texte', 'like', '%'.MessagesForum::echapper($recherche).'%')))
            ->orderByDesc('id')->limit(max(1, $nombre) + 1)->get();

        return ['questions' => $questions->take(max(1, $nombre))->values(), 'plus' => $questions->count() > max(1, $nombre)];
    }

    /** Questions à résoudre du groupe (onglet « Questions »). */
    public function aResoudre(GroupeForum $groupe): int
    {
        return QuestionForum::query()->where('groupe_id', $groupe->id)->whereNull('resolue_le')
            ->whereHas('message', fn (Builder $m) => $m->whereNull('masque_le'))->count();
    }

    /**
     * Une question de ce groupe et ses réponses, de la plus ancienne à la plus récente ; null si elle
     * n'est pas du groupe (ou masquée, sauf pour un modérateur).
     *
     * @return array{question: MessageForum, fiche: QuestionForum, reponses: Collection<int, MessageForum>}|null
     */
    public function fil(GroupeForum $groupe, int $questionId, bool $moderateur): ?array
    {
        $fiche = QuestionForum::query()->where('groupe_id', $groupe->id)->where('message_id', $questionId)
            ->with(['message' => fn ($q) => $q->with(MessagesForum::avec()), 'matiere', 'cours.chapitre', 'exercice', 'resolueParCompte', 'bonneReponseParCompte'])
            ->withCount(['reponses' => fn (Builder $q) => $q->whereNull('masque_le')])
            ->first();
        if ($fiche === null || ($fiche->message->estMasque() && ! $moderateur)) {
            return null;
        }
        $fiche->message->setRelation('fiche', $fiche);
        $reponses = MessageForum::query()->with(MessagesForum::avec())->where('groupe_id', $groupe->id)->where('question_id', $questionId)->orderBy('id')->get();

        return ['question' => $fiche->message, 'fiche' => $fiche, 'reponses' => $reponses];
    }

    /** L'auteur de la question ou un modérateur la marque résolue, ou la rouvre. */
    public function resoudre(GroupeForum $groupe, User $compte, int $questionId, bool $resolue): void
    {
        $acces = $this->acces($groupe, $compte);
        $fiche = $this->fiche($groupe, $questionId);
        if ($fiche->message->auteur_id !== $compte->id && ! $acces->moderateur) {
            throw new RegleMetierException('Seuls l’auteur de la question et les enseignants du groupe la marquent résolue.');
        }
        if ($fiche->estResolue() === $resolue) {
            return;
        }
        $fiche->update($resolue ? ['resolue_le' => CarbonImmutable::now(), 'resolue_par' => $compte->id] : ['resolue_le' => null, 'resolue_par' => null]);
        GroupeForum::changer($groupe->id);
    }

    /**
     * Un modérateur met en avant la bonne réponse (la question devient résolue), ou la retire (null).
     */
    public function choisirBonneReponse(GroupeForum $groupe, User $compte, int $questionId, ?int $reponseId): void
    {
        $acces = $this->acces($groupe, $compte);
        if (! $acces->moderateur) {
            throw new RegleMetierException('Seuls les enseignants et les modérateurs du groupe choisissent la bonne réponse.');
        }
        $fiche = $this->fiche($groupe, $questionId);
        if ($reponseId === null) {
            $fiche->update(['bonne_reponse_id' => null, 'bonne_reponse_par' => null]);
        } else {
            $reponse = MessageForum::query()->where('groupe_id', $groupe->id)->where('question_id', $questionId)->find($reponseId)
                ?? throw new RegleMetierException('Cette réponse ne fait pas partie de la question.');
            if ($reponse->estMasque()) {
                throw new RegleMetierException('Une réponse masquée ne peut pas être la bonne réponse.');
            }
            $fiche->update(['bonne_reponse_id' => $reponse->id, 'bonne_reponse_par' => $compte->id]
                + ($fiche->estResolue() ? [] : ['resolue_le' => CarbonImmutable::now(), 'resolue_par' => $compte->id]));
        }
        GroupeForum::changer($groupe->id);
    }

    private function acces(GroupeForum $groupe, User $compte): AccesForum
    {
        $acces = $this->groupes->acces($groupe, $compte) ?? throw new RegleMetierException('Vous ne faites pas partie de ce groupe.');
        if ($groupe->estArchive(AnneeScolaire::active()?->id)) {
            throw new RegleMetierException('Ce groupe est fermé : on le relit, plus rien n’y change.');
        }

        return $acces;
    }

    private function fiche(GroupeForum $groupe, int $questionId): QuestionForum
    {
        return QuestionForum::query()->with('message')->where('groupe_id', $groupe->id)->where('message_id', $questionId)->first()
            ?? throw new RegleMetierException('Cette question n’est plus dans le groupe.');
    }

    private static function entier(mixed $valeur): ?int
    {
        return is_numeric($valeur) && (int) $valeur > 0 ? (int) $valeur : null;
    }
}
