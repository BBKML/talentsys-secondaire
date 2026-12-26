<?php

namespace App\Domaine\Jeux\Services;

use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Jeux\Modeles\PartieJeu;
use App\Domaine\Jeux\Support\BanquesPaires;
use App\Domaine\Jeux\Support\CatalogueJeux;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\JournalAudit;
use App\Domaine\Socle\Services\Modules;
use App\Domaine\Socle\Services\Parametres;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Jeux éducatifs du portail élève (demande du 25/12/2026) : les jeux proposés dans l'établissement, les
 * parties terminées et les records de l'élève. Tout le contenu est livré avec le logiciel (CatalogueJeux,
 * BanquesPaires) ; l'établissement choisit seulement les jeux qu'il propose (Paramètres › Jeux éducatifs).
 * Le jeu tourne sur le téléphone : le serveur ne garde qu'un résultat vraisemblable (bornes du jeu) et
 * ne s'en sert jamais pour une note.
 */
final class JeuxEducatifs
{
    public const MODULE = 'jeux';

    /** Minutes après la fermeture pendant lesquelles une partie commencée se termine et se garde encore. */
    public const GRACE_MINUTES = 30;

    /** Classement et historique de l'administration : période => [libellé, nombre de jours, ou null pour toute l'année]. */
    public const PERIODES = [
        'semaine' => ['7 derniers jours', 7],
        'mois' => ['30 derniers jours', 30],
        'annee' => ['Toute l’année', null],
    ];

    /** Lignes par page du classement et de l'historique. */
    public const PAR_PAGE = 25;

    public function __construct(
        private readonly Parametres $parametres,
        private readonly Modules $modules,
        private readonly JournalAudit $journal,
    ) {}

    /** @return list<string> jeux retirés par l'établissement */
    public function fermes(int $entiteId): array
    {
        $valeur = $this->parametres->valeur('jeux.fermes', $entiteId);

        return array_values(array_intersect(is_array($valeur) ? $valeur : [], array_keys(CatalogueJeux::JEUX)));
    }

    /** @return array<string, bool> jeu => proposé aux élèves (le module actif ou non) */
    public function choix(int $entiteId): array
    {
        $fermes = $this->fermes($entiteId);
        $choix = [];
        foreach (array_keys(CatalogueJeux::JEUX) as $cle) {
            $choix[$cle] = ! in_array($cle, $fermes, true);
        }

        return $choix;
    }

    /** @return list<string> jeux auxquels les élèves de l'établissement jouent maintenant */
    public function ouverts(int $entiteId): array
    {
        if (! $this->modules->actif(self::MODULE, $entiteId)) {
            return [];
        }

        return array_keys(array_filter($this->choix($entiteId)));
    }

    /**
     * Jeux proposés aux élèves (ceux qui ne sont pas donnés gardent leur réglage). Un jeu retiré disparaît
     * du portail ; les records des élèves sont gardés et reviennent s'il est de nouveau proposé.
     *
     * @param  array<string, bool>  $choix  jeu => proposé
     */
    public function modifierChoix(int $entiteId, array $choix): void
    {
        $actuels = $this->choix($entiteId);
        $nouveaux = array_replace($actuels, array_map('boolval', array_intersect_key($choix, CatalogueJeux::JEUX)));
        if ($nouveaux === $actuels) {
            return;
        }
        $this->parametres->definir('jeux.fermes', array_keys(array_filter($nouveaux, fn (bool $propose) => ! $propose)), $entiteId);
        $this->journal->noter(Entite::query()->findOrFail($entiteId), 'jeux_proposes', null, $nouveaux);
    }

    /** La variante proposée d'abord : le niveau de calcul de sa classe, sinon la première. */
    public function varianteConseillee(string $jeu, Inscription $inscription): string
    {
        $variantes = array_keys(CatalogueJeux::JEUX[$jeu]['variantes']);
        if ($jeu === 'calcul-mental') {
            // 6e et 5e : niveau 1 ; 4e et 3e : niveau 2 ; second cycle : niveau 3.
            $ordre = (int) ($inscription->classe->niveau->ordre ?? 1);

            return $ordre <= 2 ? 'niveau-1' : ($ordre <= 4 ? 'niveau-2' : 'niveau-3');
        }

        return $variantes[0];
    }

    /**
     * Ce que le jeu reçoit pour une partie : pour « Paires », toute la liste du thème (le téléphone tire les
     * 8 paires) ; pour le défi chrono, les listes d'où viennent les questions ; pour la carte muette, la
     * capitale de chaque pays.
     *
     * @return array<string, mixed>
     */
    public function donneesDuJeu(string $jeu, string $variante): array
    {
        return match ($jeu) {
            'paires' => ['cotes' => BanquesPaires::THEMES[$variante]['cotes'], 'paires' => BanquesPaires::THEMES[$variante]['paires']],
            'defi-chrono' => ['themes' => $variante === 'melange' ? BanquesPaires::THEMES : [$variante => BanquesPaires::THEMES[$variante]]],
            'carte-muette' => ['capitales' => array_column(BanquesPaires::THEMES['capitales']['paires'], 1, 0)],
            default => [],
        };
    }

    /**
     * Heures de jeu choisies par l'établissement, ou null : à toute heure.
     *
     * @return array{debut: string, fin: string, week_end: bool}|null
     */
    public function horaires(int $entiteId): ?array
    {
        $valeur = $this->parametres->valeur('jeux.horaires', $entiteId);
        if (! is_array($valeur) || ! self::heureValide($valeur['debut'] ?? null) || ! self::heureValide($valeur['fin'] ?? null)) {
            return null;
        }

        return ['debut' => $valeur['debut'], 'fin' => $valeur['fin'], 'week_end' => (bool) ($valeur['week_end'] ?? true)];
    }

    /**
     * Heures de jeu : de « debut » à « fin » chaque jour (le samedi et le dimanche toute la journée si
     * week_end) ; null : à toute heure.
     *
     * @param  array{debut: string, fin: string, week_end: bool}|null  $horaires
     */
    public function modifierHoraires(int $entiteId, ?array $horaires): void
    {
        if ($horaires !== null) {
            if (! self::heureValide($horaires['debut']) || ! self::heureValide($horaires['fin'])) {
                throw new RegleMetierException('Indiquez les heures au format 17:00.');
            }
            if ($horaires['debut'] >= $horaires['fin']) {
                throw new RegleMetierException('L’heure de fin doit venir après l’heure de début (par exemple de 16:00 à 21:00).');
            }
            $horaires = ['debut' => $horaires['debut'], 'fin' => $horaires['fin'], 'week_end' => (bool) $horaires['week_end']];
        }
        if ($horaires === $this->horaires($entiteId)) {
            return;
        }
        $this->parametres->definir('jeux.horaires', $horaires, $entiteId);
        $this->journal->noter(Entite::query()->findOrFail($entiteId), 'jeux_horaires', null, $horaires ?? ['a_toute_heure' => true]);
    }

    /** Les élèves peuvent-ils jouer à cette heure ? Avec une grâce, pour finir et garder une partie commencée. */
    public function ouvertMaintenant(int $entiteId, ?CarbonImmutable $maintenant = null, int $graceMinutes = 0): bool
    {
        $horaires = $this->horaires($entiteId);
        $maintenant ??= CarbonImmutable::now();
        if ($horaires === null || ($horaires['week_end'] && $maintenant->isWeekend())) {
            return true;
        }
        $heure = $maintenant->format('H:i');
        $fin = CarbonImmutable::createFromFormat('H:i', $horaires['fin'])->addMinutes($graceMinutes)->format('H:i');
        // Une grâce qui passe minuit (fin à 23:45) ne se compte pas au-delà : la partie se garde jusqu'à 23:59.
        if ($fin < $horaires['fin']) {
            $fin = '23:59';
        }

        return $heure >= $horaires['debut'] && $heure < $fin;
    }

    /** « de 16 h à 21 h en semaine, toute la journée le samedi et le dimanche ». */
    public static function texteHoraires(array $horaires): string
    {
        $heure = fn (string $h) => (int) substr($h, 0, 2).' h'.(substr($h, 3, 2) === '00' ? '' : ' '.substr($h, 3, 2));
        $plage = 'de '.$heure($horaires['debut']).' à '.$heure($horaires['fin']);

        return $horaires['week_end'] ? $plage.' en semaine, toute la journée le samedi et le dimanche' : $plage.', tous les jours';
    }

    private static function heureValide(mixed $heure): bool
    {
        return is_string($heure) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $heure) === 1;
    }

    /**
     * Garde une partie terminée et dit si c'est un record.
     *
     * @return array{partie: PartieJeu, record: bool, meilleur: int}
     */
    public function enregistrer(Inscription $inscription, string $jeu, string $variante, int $score, int $duree, ?string $resultat = null, ?CarbonImmutable $maintenant = null): array
    {
        $definition = CatalogueJeux::jeu($jeu);
        if ($definition === null || ! in_array($jeu, $this->ouverts((int) $inscription->entite_id), true)) {
            throw new RegleMetierException('Ce jeu n’est plus proposé par l’établissement.');
        }
        $maintenant ??= CarbonImmutable::now();
        if (! $this->ouvertMaintenant((int) $inscription->entite_id, $maintenant, self::GRACE_MINUTES)) {
            throw new RegleMetierException('Les jeux sont fermés à cette heure : la partie n’a pas été gardée.');
        }
        if (! array_key_exists($variante, $definition['variantes'])) {
            throw new RegleMetierException('Choisissez une des parties proposées pour ce jeu.');
        }
        $resultat = match ($definition['resultat'] ?? null) {
            'graines' => self::resultat($score),
            'transmis' => in_array($resultat, [PartieJeu::VICTOIRE, PartieJeu::NUL, PartieJeu::DEFAITE], true) ? $resultat : false,
            default => null,
        };
        if ($resultat === false || $score < $definition['score_min'] || $score > $definition['score_max'] || $duree < $definition['duree_min'] || $duree > $definition['duree_max']) {
            throw new RegleMetierException('Ce résultat n’a pas pu être gardé : rejouez la partie jusqu’au bout.');
        }
        $avant = $this->meilleur($inscription, $jeu, $variante);
        $partie = PartieJeu::query()->create([
            'entite_id' => $inscription->entite_id,
            'inscription_id' => $inscription->id,
            'jeu' => $jeu,
            'variante' => $variante,
            'score' => $score,
            'resultat' => $resultat,
            'duree_secondes' => $duree,
            'jouee_le' => $maintenant,
        ]);
        $record = $avant === null || ($definition['record'] === 'moins' ? $score < $avant : $score > $avant);

        return ['partie' => $partie, 'record' => $record, 'meilleur' => $record ? $score : $avant];
    }

    /** Awalé : 48 graines en tout ; plus de 24, c'est gagné ; 24 partout, match nul. */
    public static function resultat(int $graines): string
    {
        return $graines > 24 ? PartieJeu::VICTOIRE : ($graines === 24 ? PartieJeu::NUL : PartieJeu::DEFAITE);
    }

    /** Meilleur score de l'élève cette année pour ce jeu et cette variante, ou null s'il n'y a jamais joué. */
    public function meilleur(Inscription $inscription, string $jeu, string $variante): ?int
    {
        $requete = PartieJeu::query()->where('inscription_id', $inscription->id)->where('jeu', $jeu)->where('variante', $variante);
        $valeur = CatalogueJeux::JEUX[$jeu]['record'] === 'moins' ? $requete->min('score') : $requete->max('score');

        return $valeur === null ? null : (int) $valeur;
    }

    /**
     * Records de l'élève cette année, par jeu et par variante : meilleur score, parties, victoires.
     *
     * @return array<string, array<string, array{meilleur: int, parties: int, victoires: int}>>
     */
    public function records(Inscription $inscription): array
    {
        $lignes = PartieJeu::query()->where('inscription_id', $inscription->id)
            ->groupBy('jeu', 'variante')
            ->get(['jeu', 'variante', DB::raw('MAX(score) AS plus_haut'), DB::raw('MIN(score) AS plus_bas'), DB::raw('COUNT(*) AS parties'),
                DB::raw("SUM(CASE WHEN resultat = 'victoire' THEN 1 ELSE 0 END) AS victoires")]);
        $records = [];
        foreach ($lignes as $ligne) {
            $jeu = (string) $ligne->getAttribute('jeu');
            if (! isset(CatalogueJeux::JEUX[$jeu])) {
                continue;
            }
            $records[$jeu][(string) $ligne->getAttribute('variante')] = [
                'meilleur' => (int) $ligne->getAttribute(CatalogueJeux::JEUX[$jeu]['record'] === 'moins' ? 'plus_bas' : 'plus_haut'),
                'parties' => (int) $ligne->getAttribute('parties'),
                'victoires' => (int) $ligne->getAttribute('victoires'),
            ];
        }

        return $records;
    }

    /**
     * « Record : 23 calculs justes » ou, contre l'ordinateur, « 3 victoires sur 7 parties » (awalé : « · au
     * mieux 30 graines »).
     *
     * @param  array{meilleur: int, parties: int, victoires: int}  $record
     */
    public static function texteRecord(string $jeu, array $record): string
    {
        $definition = CatalogueJeux::jeu($jeu);
        if ($definition['contre_ordinateur'] ?? false) {
            return $record['victoires'].' victoire'.($record['victoires'] > 1 ? 's' : '').' sur '.$record['parties'].' partie'.($record['parties'] > 1 ? 's' : '')
                .(($definition['resultat'] ?? null) === 'graines' ? ' · au mieux '.CatalogueJeux::score($jeu, $record['meilleur']) : '');
        }

        return 'Record : '.CatalogueJeux::score($jeu, $record['meilleur']).' · '.$record['parties'].' partie'.($record['parties'] > 1 ? 's' : '');
    }

    /**
     * Utilisation, pour Paramètres › Jeux éducatifs : parties et joueurs des 7 derniers jours, parties depuis le début.
     *
     * @return array{parties_semaine: int, eleves_semaine: int, parties: int}
     */
    public function chiffres(int $entiteId, ?CarbonImmutable $maintenant = null): array
    {
        $depuis = ($maintenant ?? CarbonImmutable::now())->subDays(7);
        $base = fn () => PartieJeu::query()->where('entite_id', $entiteId);

        return [
            'parties_semaine' => $base()->where('jouee_le', '>=', $depuis)->count(),
            'eleves_semaine' => (int) $base()->where('jouee_le', '>=', $depuis)->distinct()->count('inscription_id'),
            'parties' => $base()->count(),
        ];
    }

    /**
     * Classement des élèves à un jeu et une variante (demande du 25/12/2026), pour l'administration seulement :
     * l'élève ne voit que ses records. Jeux de score : le record de chaque élève (le plus haut, ou le plus bas
     * en coups pour les paires) ; contre l'ordinateur : le nombre de victoires. Deux élèves au même record
     * ont le même rang (« ex æquo »), puis viennent par ordre alphabétique.
     *
     * Chaque ligne porte : inscription_id, mesure (record ou victoires), meilleur (score), parties, victoires,
     * derniere (dernière partie), rang, meme_rang (élèves à ce rang).
     *
     * @return LengthAwarePaginator<int, PartieJeu>
     */
    public function classement(int $anneeId, string $jeu, string $variante, ?int $classeId, string $periode, ?CarbonImmutable $maintenant = null): LengthAwarePaginator
    {
        $definition = CatalogueJeux::jeu($jeu) ?? throw new RegleMetierException('Choisissez un des jeux de la liste.');
        $victoires = "SUM(CASE WHEN jeux_parties.resultat = 'victoire' THEN 1 ELSE 0 END)";
        $meilleur = $definition['record'] === 'moins' ? 'MIN(jeux_parties.score)' : 'MAX(jeux_parties.score)';
        $contreOrdinateur = $definition['contre_ordinateur'] ?? false;
        $mesure = $contreOrdinateur ? $victoires : $meilleur;
        $sens = ! $contreOrdinateur && $definition['record'] === 'moins' ? 'ASC' : 'DESC';

        return $this->parties($anneeId, $classeId, $periode, $maintenant)
            ->join('eleves', 'eleves.id', '=', 'inscriptions.eleve_id')
            ->where('jeux_parties.jeu', $jeu)->where('jeux_parties.variante', $variante)
            ->groupBy('jeux_parties.inscription_id')
            ->select('jeux_parties.inscription_id')
            ->selectRaw("$mesure AS mesure, $meilleur AS meilleur, COUNT(*) AS parties, $victoires AS victoires, MAX(jeux_parties.jouee_le) AS derniere")
            ->selectRaw("RANK() OVER (ORDER BY $mesure $sens) AS rang, COUNT(*) OVER (PARTITION BY $mesure) AS meme_rang")
            ->orderByRaw("$mesure $sens")->orderByRaw('MIN(eleves.nom), MIN(eleves.prenoms), jeux_parties.inscription_id')
            ->with(['inscription.eleve', 'inscription.classe'])
            ->paginate(self::PAR_PAGE, pageName: 'classement');
    }

    /**
     * Historique des parties de l'établissement, les plus récentes d'abord (pour l'administration) : un jeu ou
     * tous, une classe ou toutes, une période, un élève cherché par son nom.
     *
     * @return LengthAwarePaginator<int, PartieJeu>
     */
    public function historique(int $anneeId, ?string $jeu, ?int $classeId, string $periode, string $recherche, ?CarbonImmutable $maintenant = null): LengthAwarePaginator
    {
        $mots = self::mots($recherche);

        return $this->parties($anneeId, $classeId, $periode, $maintenant)
            ->when($jeu !== null, fn (Builder $q) => $q->where('jeux_parties.jeu', $jeu))
            ->when($mots !== [], fn (Builder $q) => $q->join('eleves', 'eleves.id', '=', 'inscriptions.eleve_id')
                ->where(fn (Builder $noms) => self::chercherNoms($noms, $mots, 'eleves.')))
            ->select('jeux_parties.*')
            ->with(['inscription.eleve', 'inscription.classe'])
            ->orderByDesc('jeux_parties.jouee_le')->orderByDesc('jeux_parties.id')
            ->paginate(self::PAR_PAGE, pageName: 'historique');
    }

    /** Début de la période (null : toute l'année). */
    public static function debutPeriode(string $periode, ?CarbonImmutable $maintenant = null): ?CarbonImmutable
    {
        $jours = (self::PERIODES[$periode] ?? self::PERIODES['annee'])[1];

        return $jours === null ? null : ($maintenant ?? CarbonImmutable::now())->subDays($jours - 1)->startOfDay();
    }

    /**
     * Mots cherchés dans un nom, les jokers de LIKE neutralisés.
     *
     * @return list<string>
     */
    public static function mots(string $recherche): array
    {
        $mots = preg_split('/\s+/u', trim($recherche), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_map(fn (string $mot) => addcslashes($mot, '\\%_'), array_slice($mots, 0, 5));
    }

    /**
     * Chaque mot dans le nom ou les prénoms de l'élève, dans n'importe quel ordre.
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $requete
     * @param  list<string>  $mots
     */
    public static function chercherNoms(Builder $requete, array $mots, string $prefixe = ''): void
    {
        foreach ($mots as $mot) {
            $requete->where(fn (Builder $m) => $m->where($prefixe.'nom', 'like', "%$mot%")->orWhere($prefixe.'prenoms', 'like', "%$mot%"));
        }
    }

    /** « 1er », « 1re », « 2e », suivis de « ex æquo » quand un autre élève a le même rang. */
    public static function texteRang(int $rang, bool $exAequo, ?string $sexe = null): string
    {
        return ($rang === 1 ? ($sexe === 'F' ? '1re' : '1er') : $rang.'e').($exAequo ? ' ex æquo' : '');
    }

    /** « 45 s », « 1 min 05 s », « 12 min », « 1 h 05 ». */
    public static function texteDuree(int $secondes): string
    {
        if ($secondes < 60) {
            return $secondes.' s';
        }
        if ($secondes < 600) {
            return intdiv($secondes, 60).' min '.str_pad((string) ($secondes % 60), 2, '0', STR_PAD_LEFT).' s';
        }
        if ($secondes < 3600) {
            return intdiv($secondes, 60).' min';
        }

        return intdiv($secondes, 3600).' h '.str_pad((string) intdiv($secondes % 3600, 60), 2, '0', STR_PAD_LEFT);
    }

    /** Résultat d'une partie pour l'historique : « 23 calculs justes », « Victoire · 12 pièces prises ». */
    public static function texteResultat(PartieJeu $partie): string
    {
        $score = CatalogueJeux::score($partie->jeu, (int) $partie->score);

        return match ($partie->resultat) {
            PartieJeu::VICTOIRE => 'Victoire · '.$score,
            PartieJeu::NUL => 'Match nul · '.$score,
            PartieJeu::DEFAITE => 'Défaite · '.$score,
            default => $score,
        };
    }

    /**
     * Parties de l'année dans l'établissement ouvert (cloisonnement de jeux_parties), d'une classe ou de
     * toutes, sur la période.
     *
     * @return Builder<PartieJeu>
     */
    private function parties(int $anneeId, ?int $classeId, string $periode, ?CarbonImmutable $maintenant): Builder
    {
        $debut = self::debutPeriode($periode, $maintenant);

        return PartieJeu::query()
            ->join('inscriptions', 'inscriptions.id', '=', 'jeux_parties.inscription_id')
            ->where('inscriptions.annee_scolaire_id', $anneeId)
            ->when($classeId !== null, fn (Builder $q) => $q->where('inscriptions.classe_id', $classeId))
            ->when($debut !== null, fn (Builder $q) => $q->where('jeux_parties.jouee_le', '>=', $debut));
    }
}
