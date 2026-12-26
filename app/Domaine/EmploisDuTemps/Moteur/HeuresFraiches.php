<?php

namespace App\Domaine\EmploisDuTemps\Moteur;

/**
 * Heures fraîches de l'EPS (règle C9, décision du 22/12/2026) : un bloc est classé par sa
 * position dans la journée du campus, quels que soient les horaires.
 */
final class HeuresFraiches
{
    /** Rangs : 0 et 1 sont les bons moments. */
    public const RANGS = [
        0 => 'en fin d’après-midi',
        1 => 'tôt le matin',
        2 => 'en cours de matinée',
        3 => 'en début d’après-midi',
    ];

    /**
     * 0 : finit au dernier créneau de l'après-midi ; 1 : commence au premier créneau du matin ;
     * 2 : ailleurs dans la matinée (fin de matinée comprise) ; 3 : ailleurs l'après-midi, au plus chaud.
     *
     * @param  list<bool>  $apresMidi  pour chaque créneau du campus, dans l'ordre : est-il l'après-midi ?
     */
    public static function rang(int $debut, int $fin, array $apresMidi): int
    {
        $soir = (bool) ($apresMidi[$debut] ?? false);
        $siens = array_keys(array_filter($apresMidi, fn (bool $a) => $a === $soir));
        if ($siens === []) {
            return 3;
        }
        if ($soir) {
            return $fin === max($siens) ? 0 : 3;
        }

        return $debut === min($siens) ? 1 : 2;
    }
}
