<?php

namespace App\Domaine\Forum\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Forum\Modeles\CharteAcceptee;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\JournalAudit;
use App\Domaine\Socle\Services\Parametres;
use Carbon\CarbonImmutable;

/**
 * Réglages du forum (Paramètres › Forum) : la charte, les heures d'écriture des élèves et, lot 3, les
 * groupes de parents et de clubs. Chaque élève accepte la charte de son établissement avant d'écrire,
 * chaque parent la charte des parents ; une charte modifiée est à accepter de nouveau (sa version est
 * l'empreinte du texte). Le personnel écrit à toute heure et n'a pas de charte à accepter ; les parents
 * écrivent à toute heure aussi.
 */
final class CharteForum
{
    /** Longueur de la charte, en caractères. */
    public const LONGUEUR = 3000;

    public function __construct(
        private readonly Parametres $parametres,
    ) {}

    /** Compte d'un parent (et non d'un élève) : il accepte la charte des parents. */
    public static function estParent(User $compte): bool
    {
        return $compte->eleve_id === null && $compte->tuteur_id !== null;
    }

    public function texte(int $entiteId, bool $parents = false): string
    {
        return trim((string) $this->parametres->valeur($parents ? 'forum.charte_parents' : 'forum.charte', $entiteId));
    }

    public function version(int $entiteId, bool $parents = false): string
    {
        return substr(sha1($this->texte($entiteId, $parents)), 0, 16);
    }

    /** Ce compte (élève ou parent) a-t-il accepté la charte en vigueur qui le concerne ? */
    public function acceptee(User $compte, int $entiteId): bool
    {
        return CharteAcceptee::query()->where('entite_id', $entiteId)->where('user_id', $compte->id)
            ->where('version', $this->version($entiteId, self::estParent($compte)))->exists();
    }

    public function accepter(User $compte, int $entiteId): void
    {
        if (! $compte->exists || ($compte->eleve_id === null && ! self::estParent($compte))) {
            throw new RegleMetierException('Seuls les élèves et les parents acceptent la charte du forum, depuis leur propre compte.');
        }
        CharteAcceptee::query()->updateOrCreate(
            ['entite_id' => $entiteId, 'user_id' => $compte->id],
            ['version' => $this->version($entiteId, self::estParent($compte)), 'acceptee_le' => CarbonImmutable::now()],
        );
    }

    /** Nouveau texte de la charte (des élèves, ou des parents) : chacun l'accepte de nouveau avant d'écrire. */
    public function modifier(int $entiteId, string $texte, bool $parents = false): void
    {
        $texte = trim(str_replace("\r\n", "\n", $texte));
        if (mb_strlen($texte) < 20) {
            throw new RegleMetierException($parents
                ? 'Écrivez la charte des parents : quelques règles simples qu’ils acceptent avant d’écrire.'
                : 'Écrivez la charte : quelques règles simples que l’élève accepte avant d’écrire.');
        }
        if (mb_strlen($texte) > self::LONGUEUR) {
            throw new RegleMetierException('Charte trop longue : '.number_format(self::LONGUEUR, 0, ',', ' ').' caractères au plus.');
        }
        $avant = $this->texte($entiteId, $parents);
        if ($avant === $texte) {
            return;
        }
        $this->parametres->definir($parents ? 'forum.charte_parents' : 'forum.charte', $texte, $entiteId);
        app(JournalAudit::class)->noter(Entite::query()->findOrFail($entiteId), $parents ? 'charte_forum_parents' : 'charte_forum', null, ['version' => $this->version($entiteId, $parents)]);
    }

    /**
     * Sortes de groupes que Paramètres › Forum ouvre en plus de ceux des classes et du personnel, et leur
     * réglage : lot 3, parents de chaque classe et clubs ; lot 5, élèves d'un niveau, parents d'un niveau,
     * enseignants d'une discipline et d'une discipline dans un niveau.
     */
    public const GROUPES = [
        'parents' => 'forum.groupes_parents',
        'clubs' => 'forum.groupes_clubs',
        'niveaux' => 'forum.groupes_niveaux',
        'parents_niveaux' => 'forum.groupes_parents_niveaux',
        'disciplines' => 'forum.groupes_disciplines',
        'disciplines_niveaux' => 'forum.groupes_disciplines_niveaux',
    ];

    /**
     * Groupes ouverts en plus de ceux des classes et du personnel.
     *
     * @return array{parents: bool, clubs: bool, niveaux: bool, parents_niveaux: bool, disciplines: bool, disciplines_niveaux: bool}
     */
    public function groupes(int $entiteId): array
    {
        /** @var array{parents: bool, clubs: bool, niveaux: bool, parents_niveaux: bool, disciplines: bool, disciplines_niveaux: bool} $groupes */
        $groupes = array_map(fn (string $cle) => (bool) $this->parametres->valeur($cle, $entiteId), self::GROUPES);

        return $groupes;
    }

    /**
     * Ouvre ou ferme des sortes de groupes (celles qui ne sont pas données gardent leur réglage). Fermés,
     * ils disparaissent des listes ; leurs conversations sont gardées et reviennent si on les rouvre.
     *
     * @param  array<string, bool>  $choix  sorte (clé de GROUPES) => ouverte
     */
    public function modifierGroupes(int $entiteId, array $choix): void
    {
        $actuels = $this->groupes($entiteId);
        $nouveaux = array_replace($actuels, array_map('boolval', array_intersect_key($choix, self::GROUPES)));
        if ($nouveaux === $actuels) {
            return;
        }
        foreach (self::GROUPES as $sorte => $cle) {
            if ($nouveaux[$sorte] !== $actuels[$sorte]) {
                $this->parametres->definir($cle, $nouveaux[$sorte], $entiteId);
            }
        }
        app(JournalAudit::class)->noter(Entite::query()->findOrFail($entiteId), 'groupes_forum', null, $nouveaux);
    }

    /** @return array{debut: string, fin: string} heures « HH:MM » */
    public function horaires(int $entiteId): array
    {
        $valeur = $this->parametres->valeur('forum.horaires_eleves', $entiteId);
        $debut = is_array($valeur) ? (string) ($valeur['debut'] ?? '06:00') : '06:00';
        $fin = is_array($valeur) ? (string) ($valeur['fin'] ?? '21:00') : '21:00';

        return ['debut' => $debut, 'fin' => $fin];
    }

    public function modifierHoraires(int $entiteId, string $debut, string $fin): void
    {
        foreach ([$debut, $fin] as $heure) {
            if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $heure) !== 1) {
                throw new RegleMetierException('Indiquez les heures au format 06:00.');
            }
        }
        if ($debut >= $fin) {
            throw new RegleMetierException('L’heure de fin vient après l’heure de début.');
        }
        $this->parametres->definir('forum.horaires_eleves', ['debut' => $debut, 'fin' => $fin], $entiteId);
        app(JournalAudit::class)->noter(Entite::query()->findOrFail($entiteId), 'horaires_forum', null, ['debut' => $debut, 'fin' => $fin]);
    }

    /** Un élève écrit-il maintenant ? */
    public function dansLesHoraires(int $entiteId, ?CarbonImmutable $maintenant = null): bool
    {
        $heure = ($maintenant ?? CarbonImmutable::now())->format('H:i');
        ['debut' => $debut, 'fin' => $fin] = $this->horaires($entiteId);

        return $heure >= $debut && $heure < $fin;
    }

    /** « 6 h », « 21 h 30 ». */
    public static function heureLisible(string $heure): string
    {
        [$h, $m] = array_map('intval', explode(':', $heure.':0'));

        return $h.' h'.($m > 0 ? ' '.str_pad((string) $m, 2, '0', STR_PAD_LEFT) : '');
    }
}
