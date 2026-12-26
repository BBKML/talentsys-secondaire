<?php

namespace App\Domaine\Jeux\Services;

use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Jeux\Modeles\CoupDefi;
use App\Domaine\Jeux\Modeles\DefiJeu;
use App\Domaine\Jeux\Support\CatalogueJeux;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Parties entre élèves d'une même classe (jeux éducatifs, lot 2 du 25/12/2026) : awalé, dames, échecs.
 * Un élève propose un défi à un camarade qui a son compte élève ; le camarade l'accepte ou le refuse ;
 * chacun joue à son tour, depuis son téléphone, à son rythme (la page regarde toutes les 4 secondes si
 * l'autre a joué). Rien ne compte dans les notes et il n'y a pas de classement : ce sont des parties
 * amicales. Le serveur garde les coups dans l'ordre et vérifie le tour de chacun, pas les règles du jeu
 * (elles sont dans le jeu du téléphone, le même pour les deux joueurs).
 */
final class DefisJeux
{
    /** Défis ouverts (proposés ou en cours) au plus, par élève. */
    public const OUVERTS_MAX = 10;

    public const JOURS_POUR_ACCEPTER = 7;

    public const JOURS_SANS_COUP = 14;

    /** Au-delà, la partie ne finit plus : elle s'arrête. */
    public const COUPS_MAX = 1000;

    /** dateDeLaPartie() en SQL, pour l'historique de l'administration. */
    private const DATE_DE_LA_PARTIE = "(CASE WHEN statut = 'termine' THEN termine_le ELSE COALESCE(dernier_coup_le, accepte_le, propose_le) END)";

    public function __construct(private readonly JeuxEducatifs $jeux) {}

    /**
     * Camarades à défier : la même classe cette année, avec un compte élève actif, par ordre alphabétique.
     *
     * @return Collection<int, Inscription>
     */
    public function adversaires(Inscription $moi): Collection
    {
        return Inscription::query()->actives()
            ->where('classe_id', $moi->classe_id)->where('annee_scolaire_id', $moi->annee_scolaire_id)
            ->whereKeyNot($moi->id)
            ->whereHas('eleve.compte', fn (Builder $q) => $q->where('actif', true))
            ->with('eleve')->get()
            ->sortBy(fn (Inscription $i) => mb_strtolower($i->eleve->nom.' '.$i->eleve->prenoms))->values();
    }

    public static function nom(Inscription $inscription): string
    {
        return $inscription->eleve->prenoms.' '.$inscription->eleve->nom;
    }

    public function proposer(Inscription $moi, string $jeu, int $adversaireId, ?CarbonImmutable $maintenant = null): DefiJeu
    {
        $maintenant ??= CarbonImmutable::now();
        $this->verifierJeu($moi, $jeu, $maintenant, 0);
        $adversaire = $this->adversaires($moi)->firstWhere('id', $adversaireId)
            ?? throw new RegleMetierException('Choisissez un camarade de votre classe qui a son compte élève.');
        $this->expirer($moi, $maintenant);

        return DB::transaction(function () use ($moi, $jeu, $adversaire, $maintenant) {
            // Audit A-12 du 26/12/2026 : l'index unique ne vaut que dans un sens (A défie B) ; les deux
            // inscriptions verrouillées, deux défis croisés envoyés au même instant ne s'ouvrent pas tous les deux.
            Inscription::query()->whereKey([$moi->id, $adversaire->id])->orderBy('id')->lockForUpdate()->get();
            $dejaOuvert = DefiJeu::query()->where('jeu', $jeu)->whereIn('statut', [DefiJeu::PROPOSE, DefiJeu::EN_COURS])
                ->where(fn (Builder $q) => $q->where(fn (Builder $a) => $a->where('inscription_id', $moi->id)->where('adversaire_inscription_id', $adversaire->id))
                    ->orWhere(fn (Builder $b) => $b->where('inscription_id', $adversaire->id)->where('adversaire_inscription_id', $moi->id)))
                ->lockForUpdate()->exists();
            if ($dejaOuvert) {
                throw new RegleMetierException('Une partie de '.mb_strtolower(CatalogueJeux::JEUX[$jeu]['libelle']).' est déjà ouverte avec '.self::nom($adversaire).' : retrouvez-la dans « Mes défis ».');
            }
            if (DefiJeu::query()->de($moi->id)->whereIn('statut', [DefiJeu::PROPOSE, DefiJeu::EN_COURS])->count() >= self::OUVERTS_MAX) {
                throw new RegleMetierException('Vous avez déjà '.self::OUVERTS_MAX.' défis ouverts : terminez ou annulez-en un avant d’en proposer un autre.');
            }

            return DefiJeu::query()->create([
                'entite_id' => $moi->entite_id,
                'jeu' => $jeu,
                'inscription_id' => $moi->id,
                'adversaire_inscription_id' => $adversaire->id,
                'statut' => DefiJeu::PROPOSE,
                'trait' => 0,
                'propose_le' => $maintenant,
            ]);
        });
    }

    public function accepter(Inscription $moi, int $defiId, ?CarbonImmutable $maintenant = null): DefiJeu
    {
        $maintenant ??= CarbonImmutable::now();
        $defi = $this->ouvrir($moi, $defiId, $maintenant);
        if ($defi->statut !== DefiJeu::PROPOSE || $defi->adversaire_inscription_id !== $moi->id) {
            throw new RegleMetierException('Ce défi ne peut plus être accepté.');
        }
        $this->verifierJeu($moi, $defi->jeu, $maintenant, 0);
        $defi->update(['statut' => DefiJeu::EN_COURS, 'accepte_le' => $maintenant]);

        return $defi;
    }

    public function refuser(Inscription $moi, int $defiId, ?CarbonImmutable $maintenant = null): DefiJeu
    {
        $maintenant ??= CarbonImmutable::now();
        $defi = $this->ouvrir($moi, $defiId, $maintenant);
        if ($defi->statut !== DefiJeu::PROPOSE || $defi->adversaire_inscription_id !== $moi->id) {
            throw new RegleMetierException('Ce défi ne peut plus être refusé.');
        }
        $defi->update(['statut' => DefiJeu::REFUSE, 'termine_le' => $maintenant]);

        return $defi;
    }

    public function annuler(Inscription $moi, int $defiId, ?CarbonImmutable $maintenant = null): DefiJeu
    {
        $maintenant ??= CarbonImmutable::now();
        $defi = $this->ouvrir($moi, $defiId, $maintenant);
        if ($defi->statut !== DefiJeu::PROPOSE || $defi->inscription_id !== $moi->id) {
            throw new RegleMetierException('Ce défi ne peut plus être annulé.');
        }
        $defi->update(['statut' => DefiJeu::ANNULE, 'termine_le' => $maintenant]);

        return $defi;
    }

    /** L'élève arrête une partie en cours : son adversaire la gagne. */
    public function abandonner(Inscription $moi, int $defiId, ?CarbonImmutable $maintenant = null): DefiJeu
    {
        $maintenant ??= CarbonImmutable::now();
        $defi = $this->ouvrir($moi, $defiId, $maintenant);
        if ($defi->statut !== DefiJeu::EN_COURS) {
            throw new RegleMetierException('Cette partie n’est plus en cours.');
        }
        $defi->update(['statut' => DefiJeu::TERMINE, 'fin_par' => 'abandon', 'termine_le' => $maintenant,
            'resultat' => $defi->joueurDe($moi->id) === 0 ? DefiJeu::SECOND : DefiJeu::PREMIER]);

        return $defi;
    }

    /**
     * Coup joué par l'élève : le numéro attendu (le suivant), à son tour. « fin » : le gagnant, quand ce
     * coup termine la partie (premier, second ou nul).
     */
    public function jouer(Inscription $moi, int $defiId, int $numero, string $coup, ?string $fin = null, ?CarbonImmutable $maintenant = null): DefiJeu
    {
        $maintenant ??= CarbonImmutable::now();

        return DB::transaction(function () use ($moi, $defiId, $numero, $coup, $fin, $maintenant) {
            $defi = DefiJeu::query()->de($moi->id)->lockForUpdate()->find($defiId) ?? throw new RegleMetierException('Cette partie n’existe plus.');
            $this->expirerSiBesoin($defi, $maintenant);
            if ($defi->statut !== DefiJeu::EN_COURS) {
                throw new RegleMetierException('Cette partie est terminée : la page se met à jour.');
            }
            $this->verifierJeu($moi, $defi->jeu, $maintenant, JeuxEducatifs::GRACE_MINUTES);
            $joueur = $defi->joueurDe($moi->id);
            if ($defi->trait !== $joueur) {
                throw new RegleMetierException('Ce n’est pas à vous de jouer : attendez le coup de votre adversaire.');
            }
            if ($numero !== $defi->nombre_coups + 1) {
                throw new RegleMetierException('La partie a avancé sur un autre appareil : la page se met à jour.');
            }
            if (preg_match('/^[a-z0-9-]{1,80}$/', $coup) !== 1 || ($fin !== null && ! in_array($fin, [DefiJeu::PREMIER, DefiJeu::SECOND, DefiJeu::NUL], true))) {
                throw new RegleMetierException('Ce coup n’a pas pu être lu : rechargez la page.');
            }
            CoupDefi::query()->create(['defi_id' => $defi->id, 'numero' => $numero, 'joueur' => $joueur, 'coup' => $coup, 'joue_le' => $maintenant]);
            $arret = $fin === null && $numero >= self::COUPS_MAX;
            $defi->update([
                'nombre_coups' => $numero,
                'trait' => 1 - $joueur,
                'dernier_coup_le' => $maintenant,
            ] + ($fin !== null || $arret ? ['statut' => DefiJeu::TERMINE, 'resultat' => $fin ?? DefiJeu::NUL, 'fin_par' => 'partie', 'termine_le' => $maintenant] : []));

            return $defi;
        });
    }

    /**
     * Le défi, s'il est à cet élève (d'un côté ou de l'autre), à jour de son expiration ; sinon null.
     */
    public function trouver(Inscription $moi, int $defiId, ?CarbonImmutable $maintenant = null): ?DefiJeu
    {
        $defi = DefiJeu::query()->de($moi->id)->with(['inscription.eleve', 'adversaire.eleve'])->find($defiId);
        if ($defi !== null) {
            $this->expirerSiBesoin($defi, $maintenant ?? CarbonImmutable::now());
        }

        return $defi;
    }

    /**
     * Les coups joués après le numéro « depuis », dans l'ordre, tels que le jeu les a codés.
     *
     * @return list<string>
     */
    public function coupsDepuis(DefiJeu $defi, int $depuis = 0): array
    {
        return $defi->coups()->where('numero', '>', $depuis)->pluck('coup')->map(fn ($coup) => (string) $coup)->values()->all();
    }

    /**
     * Défis de l'élève, pour la page des jeux : à accepter, en cours (à son tour d'abord), envoyés en
     * attente de réponse, et les 8 derniers terminés.
     *
     * @return array{a_accepter: Collection<int, DefiJeu>, en_cours: Collection<int, DefiJeu>, envoyes: Collection<int, DefiJeu>, termines: Collection<int, DefiJeu>}
     */
    public function mesDefis(Inscription $moi, ?CarbonImmutable $maintenant = null): array
    {
        $this->expirer($moi, $maintenant ?? CarbonImmutable::now());
        $ouverts = $this->jeux->ouverts((int) $moi->entite_id);
        $base = fn () => DefiJeu::query()->de($moi->id)->whereIn('jeu', $ouverts)->with(['inscription.eleve', 'adversaire.eleve']);
        $ouvertsDeMoi = $base()->whereIn('statut', [DefiJeu::PROPOSE, DefiJeu::EN_COURS])->orderByDesc('id')->get();

        return [
            'a_accepter' => $ouvertsDeMoi->filter(fn (DefiJeu $d) => $d->statut === DefiJeu::PROPOSE && $d->adversaire_inscription_id === $moi->id)->values(),
            'en_cours' => $ouvertsDeMoi->filter(fn (DefiJeu $d) => $d->statut === DefiJeu::EN_COURS)
                ->sortBy(fn (DefiJeu $d) => $d->trait === $d->joueurDe($moi->id) ? 0 : 1)->values(),
            'envoyes' => $ouvertsDeMoi->filter(fn (DefiJeu $d) => $d->statut === DefiJeu::PROPOSE && $d->inscription_id === $moi->id)->values(),
            'termines' => $base()->whereNotIn('statut', [DefiJeu::PROPOSE, DefiJeu::EN_COURS])->orderByDesc('termine_le')->orderByDesc('id')->limit(8)->get(),
        ];
    }

    /** Défis qui attendent l'élève (à accepter, ou à son tour de jouer) : la pastille du menu « Jeux ». */
    public function aTraiter(Inscription $moi): int
    {
        $ouverts = $this->jeux->ouverts((int) $moi->entite_id);
        if (array_intersect($ouverts, CatalogueJeux::jeuxDeDefi()) === []) {
            return 0;
        }

        return DefiJeu::query()->whereIn('jeu', $ouverts)->where(fn (Builder $q) => $q
            ->where(fn (Builder $a) => $a->where('statut', DefiJeu::PROPOSE)->where('adversaire_inscription_id', $moi->id))
            ->orWhere(fn (Builder $b) => $b->where('statut', DefiJeu::EN_COURS)->where('inscription_id', $moi->id)->where('trait', 0))
            ->orWhere(fn (Builder $c) => $c->where('statut', DefiJeu::EN_COURS)->where('adversaire_inscription_id', $moi->id)->where('trait', 1)))
            ->count();
    }

    /** L'autre joueur du défi, vu de cet élève. */
    public static function autre(DefiJeu $defi, Inscription $moi): Inscription
    {
        return $defi->inscription_id === $moi->id ? $defi->adversaire : $defi->inscription;
    }

    /** « Vous avez gagné », « Awa Koné a abandonné : vous gagnez », « Défi expiré : pas de réponse en 7 jours »… */
    public static function issue(DefiJeu $defi, Inscription $moi): string
    {
        $autre = self::nom(self::autre($defi, $moi));
        $moiPremier = $defi->inscription_id === $moi->id;

        return match ($defi->statut) {
            DefiJeu::TERMINE => match (true) {
                $defi->resultat === DefiJeu::NUL => 'Match nul',
                ($defi->resultat === DefiJeu::PREMIER) === $moiPremier => $defi->fin_par === 'abandon' ? $autre.' a abandonné : vous gagnez' : 'Vous avez gagné',
                default => $defi->fin_par === 'abandon' ? 'Vous avez abandonné : '.$autre.' gagne' : $autre.' a gagné',
            },
            DefiJeu::REFUSE => $moiPremier ? $autre.' a refusé le défi' : 'Vous avez refusé le défi',
            DefiJeu::ANNULE => $moiPremier ? 'Vous avez annulé le défi' : $autre.' a annulé le défi',
            DefiJeu::EXPIRE => $defi->accepte_le === null ? 'Défi expiré : pas de réponse en '.self::JOURS_POUR_ACCEPTER.' jours' : 'Partie arrêtée : aucun coup en '.self::JOURS_SANS_COUP.' jours',
            DefiJeu::PROPOSE => $moiPremier ? 'En attente de la réponse de '.$autre : $autre.' vous défie',
            default => $defi->trait === $defi->joueurDe($moi->id) ? 'À vous de jouer' : 'Au tour de '.$autre,
        };
    }

    /**
     * Parties entre camarades de l'établissement, pour l'historique de l'administration : celles qui ont
     * commencé (en cours, terminées, arrêtées faute de coups), les plus récentes d'abord. Les défis refusés,
     * annulés ou restés sans réponse n'en sont pas.
     *
     * @return LengthAwarePaginator<int, DefiJeu>
     */
    public function historique(int $anneeId, ?string $jeu, ?int $classeId, string $periode, string $recherche, ?CarbonImmutable $maintenant = null): LengthAwarePaginator
    {
        $debut = JeuxEducatifs::debutPeriode($periode, $maintenant);
        $mots = JeuxEducatifs::mots($recherche);

        return DefiJeu::query()
            ->where(fn (Builder $q) => $q->whereIn('statut', [DefiJeu::EN_COURS, DefiJeu::TERMINE])
                ->orWhere(fn (Builder $r) => $r->where('statut', DefiJeu::EXPIRE)->whereNotNull('accepte_le')))
            ->whereHas('inscription', fn (Builder $q) => $q->where('annee_scolaire_id', $anneeId)
                ->when($classeId !== null, fn (Builder $c) => $c->where('classe_id', $classeId)))
            ->when($jeu !== null, fn (Builder $q) => $q->where('jeu', $jeu))
            ->when($debut !== null, fn (Builder $q) => $q->whereRaw(self::DATE_DE_LA_PARTIE.' >= ?', [$debut->toDateTimeString()]))
            ->when($mots !== [], fn (Builder $q) => $q->where(fn (Builder $joueurs) => $joueurs
                ->whereHas('inscription.eleve', fn (Builder $e) => JeuxEducatifs::chercherNoms($e, $mots))
                ->orWhereHas('adversaire.eleve', fn (Builder $e) => JeuxEducatifs::chercherNoms($e, $mots))))
            ->with(['inscription.eleve', 'inscription.classe', 'adversaire.eleve'])
            ->orderByRaw(self::DATE_DE_LA_PARTIE.' DESC')->orderByDesc('id')
            ->paginate(10, pageName: 'defis');
    }

    /** Date d'une partie entre camarades : sa fin si elle est terminée, sinon son dernier coup (ou son début). */
    public static function dateDeLaPartie(DefiJeu $defi): CarbonImmutable
    {
        return ($defi->statut === DefiJeu::TERMINE ? $defi->termine_le : null) ?? $defi->dernier_coup_le ?? $defi->accepte_le ?? $defi->propose_le;
    }

    /**
     * Issue d'une partie entre camarades vue de l'administration : « Awa BAMBA a gagné », « Match nul »,
     * « En cours · 12 coups ». Une partie sans coup depuis trop longtemps est dite arrêtée, même si aucun
     * des deux élèves n'a rouvert la page depuis (l'expiration ne s'écrit qu'à ce moment-là).
     */
    public static function issuePourLEtablissement(DefiJeu $defi, ?CarbonImmutable $maintenant = null): string
    {
        $maintenant ??= CarbonImmutable::now();
        $arretee = 'Partie arrêtée : aucun coup en '.self::JOURS_SANS_COUP.' jours';
        if ($defi->statut === DefiJeu::EXPIRE) {
            return $arretee;
        }
        if ($defi->statut === DefiJeu::EN_COURS) {
            $dernier = $defi->dernier_coup_le ?? $defi->accepte_le ?? $defi->propose_le;

            return $dernier->lt($maintenant->subDays(self::JOURS_SANS_COUP))
                ? $arretee
                : 'En cours · '.$defi->nombre_coups.' coup'.($defi->nombre_coups > 1 ? 's' : '');
        }
        if ($defi->resultat === DefiJeu::NUL) {
            return 'Match nul';
        }
        [$gagnant, $perdant] = $defi->resultat === DefiJeu::PREMIER ? [$defi->inscription, $defi->adversaire] : [$defi->adversaire, $defi->inscription];

        return $defi->fin_par === 'abandon' ? self::nom($perdant).' a abandonné : '.self::nom($gagnant).' gagne' : self::nom($gagnant).' a gagné';
    }

    /** Défi de l'élève à modifier : à jour de son expiration, sinon refusé. */
    private function ouvrir(Inscription $moi, int $defiId, CarbonImmutable $maintenant): DefiJeu
    {
        return $this->trouver($moi, $defiId, $maintenant) ?? throw new RegleMetierException('Ce défi n’existe plus.');
    }

    private function verifierJeu(Inscription $moi, string $jeu, CarbonImmutable $maintenant, int $grace): void
    {
        if (! in_array($jeu, CatalogueJeux::jeuxDeDefi(), true) || ! in_array($jeu, $this->jeux->ouverts((int) $moi->entite_id), true)) {
            throw new RegleMetierException('Ce jeu ne se joue pas entre camarades dans votre établissement.');
        }
        if (! $this->jeux->ouvertMaintenant((int) $moi->entite_id, $maintenant, $grace)) {
            throw new RegleMetierException('Les jeux sont fermés à cette heure : vous reprendrez plus tard.');
        }
    }

    /** Un défi sans réponse depuis 7 jours, ou une partie sans coup depuis 14 jours, expire. */
    private function expirerSiBesoin(DefiJeu $defi, CarbonImmutable $maintenant): void
    {
        $sansReponse = $defi->statut === DefiJeu::PROPOSE && $defi->propose_le->lt($maintenant->subDays(self::JOURS_POUR_ACCEPTER));
        $sansCoup = $defi->statut === DefiJeu::EN_COURS && ($defi->dernier_coup_le ?? $defi->accepte_le ?? $defi->propose_le)->lt($maintenant->subDays(self::JOURS_SANS_COUP));
        if ($sansReponse || $sansCoup) {
            $defi->update(['statut' => DefiJeu::EXPIRE, 'fin_par' => 'expire', 'termine_le' => $maintenant]);
        }
    }

    private function expirer(Inscription $moi, CarbonImmutable $maintenant): void
    {
        $fin = ['statut' => DefiJeu::EXPIRE, 'fin_par' => 'expire', 'termine_le' => $maintenant];
        DefiJeu::query()->de($moi->id)->where('statut', DefiJeu::PROPOSE)->where('propose_le', '<', $maintenant->subDays(self::JOURS_POUR_ACCEPTER))->update($fin);
        $limite = $maintenant->subDays(self::JOURS_SANS_COUP);
        DefiJeu::query()->de($moi->id)->where('statut', DefiJeu::EN_COURS)
            ->where(fn (Builder $q) => $q->where('dernier_coup_le', '<', $limite)->orWhere(fn (Builder $r) => $r->whereNull('dernier_coup_le')->where('accepte_le', '<', $limite)))
            ->update($fin);
    }
}
