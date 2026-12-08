<?php

namespace App\Domaine\EmploisDuTemps\Services;

use App\Domaine\EmploisDuTemps\Modeles\CoursPlanifie;
use App\Domaine\EmploisDuTemps\Modeles\Creneau;
use App\Domaine\Pedagogie\Enums\RythmeClasse;
use App\Domaine\Pedagogie\Modeles\Classe;

/**
 * O8 : la seule fonction qui décide si une classe peut avoir cours à un moment de la semaine.
 * Elle sert au placement à la main, à la publication, au diagnostic et au calcul. Fermés : le
 * samedi, le mercredi après-midi, et la demi-journée hors du rythme de la classe (double vacation).
 *
 * Matin et après-midi sont séparés par la longue pause : le premier écart de plus de 30 minutes
 * entre deux créneaux. Sans longue pause, l'après-midi commence à 12 h 00.
 * Fonction pure : elle ne lit pas la base, les créneaux du campus lui sont donnés.
 */
final class Ouvertures
{
    public const SAMEDI = 6;

    public const MERCREDI = 3;

    private const PAUSE_LONGUE = 30;

    private const MIDI = '12:00:00';

    /**
     * L'heure où commence l'après-midi (« HH:MM:SS »).
     *
     * @param  iterable<Creneau>  $creneaux  tous les créneaux du campus
     */
    public function debutApresMidi(iterable $creneaux): string
    {
        $tries = collect($creneaux)->sortBy('heure_debut')->values();
        for ($i = 1; $i < $tries->count(); $i++) {
            if (self::minutes($tries[$i]->heure_debut) - self::minutes($tries[$i - 1]->heure_fin) > self::PAUSE_LONGUE) {
                return $tries[$i]->heure_debut;
            }
        }

        return self::MIDI;
    }

    /** @param  iterable<Creneau>  $creneaux */
    public function estApresMidi(Creneau $creneau, iterable $creneaux): bool
    {
        return $creneau->heure_debut >= $this->debutApresMidi($creneaux);
    }

    /**
     * Null si le moment est ouvert pour cette classe ; sinon la raison, en clair.
     *
     * @param  iterable<Creneau>  $creneaux  tous les créneaux du campus
     */
    public function raisonFermeture(int $jour, Creneau $creneau, Classe $classe, iterable $creneaux): ?string
    {
        if ($jour === self::SAMEDI) {
            return 'Pas de cours le samedi.';
        }
        $apresMidi = $this->estApresMidi($creneau, $creneaux);
        if ($jour === self::MERCREDI && $apresMidi) {
            return 'Pas de cours le mercredi après-midi.';
        }
        $rythme = $classe->rythme ?? RythmeClasse::Journee;
        if ($rythme === RythmeClasse::Matin && $apresMidi) {
            return $classe->nom.' a cours le matin seulement (double vacation) : choisissez un créneau du matin.';
        }
        if ($rythme === RythmeClasse::ApresMidi && ! $apresMidi) {
            return $classe->nom.' a cours l’après-midi seulement (double vacation) : choisissez un créneau de l’après-midi.';
        }

        return null;
    }

    /**
     * Les moments ouverts d'une classe : [jour => [créneau_id, …]], du lundi au vendredi.
     *
     * @param  iterable<Creneau>  $creneaux
     * @return array<int, list<int>>
     */
    public function ouverts(Classe $classe, iterable $creneaux): array
    {
        $creneaux = collect($creneaux)->sortBy('heure_debut')->values();
        $ouverts = [];
        foreach (array_keys(CoursPlanifie::JOURS) as $jour) {
            foreach ($creneaux as $creneau) {
                if ($this->raisonFermeture($jour, $creneau, $classe, $creneaux) === null) {
                    $ouverts[$jour][] = $creneau->id;
                }
            }
        }

        return $ouverts;
    }

    private static function minutes(string $heure): int
    {
        [$h, $m] = array_map('intval', explode(':', $heure));

        return $h * 60 + $m;
    }
}
