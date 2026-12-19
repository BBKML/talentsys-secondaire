<?php

namespace App\Domaine\Forum\Support;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Forum\Services\GroupesForum;
use Illuminate\Contracts\Session\Session;

/**
 * Compteur du menu « Forum » (lot 2) : les groupes où un message attend ce compte. Le calcul lit
 * plusieurs tables : il est gardé une minute dans la session (sans requête de plus à chaque page) et
 * oublié dès que le compte lit un groupe.
 */
final class CompteurForum
{
    private const CLE = 'forum_a_lire';

    /** Secondes pendant lesquelles le compteur gardé sert. */
    public const DUREE = 60;

    /**
     * Groupes à lire dans cet établissement, ou dans ceux-ci (lot 3 : un parent dont les enfants sont dans
     * deux établissements du groupe) : la somme.
     *
     * @param  int|list<int>  $entites
     */
    public static function pour(User $compte, int|array $entites): int
    {
        $session = self::session();
        $memo = $session?->get(self::CLE);
        $memo = is_array($memo) && ($memo['compte'] ?? null) === $compte->id && is_array($memo['entites'] ?? null)
            ? $memo : ['compte' => $compte->id, 'entites' => []];
        $total = 0;
        foreach ((array) $entites as $entiteId) {
            $garde = $memo['entites'][$entiteId] ?? null;
            if (! is_array($garde) || ($garde['jusqua'] ?? 0) <= time()) {
                $garde = ['valeur' => app(GroupesForum::class)->aLire($compte, $entiteId), 'jusqua' => time() + self::DUREE];
                $memo['entites'][$entiteId] = $garde;
            }
            $total += (int) $garde['valeur'];
        }
        $session?->put(self::CLE, $memo);

        return $total;
    }

    /** Le compte vient de lire ou d'écrire : le compteur se recalcule à la page suivante. */
    public static function oublier(int $compteId): void
    {
        $session = self::session();
        if ($session === null) {
            return;
        }
        $memo = $session->get(self::CLE);
        if (is_array($memo) && ($memo['compte'] ?? null) === $compteId) {
            $session->forget(self::CLE);
        }
    }

    private static function session(): ?Session
    {
        $requete = request();

        return $requete->hasSession() ? $requete->session() : null;
    }
}
