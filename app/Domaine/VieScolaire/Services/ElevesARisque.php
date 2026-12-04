<?php

namespace App\Domaine\VieScolaire\Services;

use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\Parametres;
use Carbon\CarbonImmutable;

/**
 * Élèves à risque (VIE-08, P-SUR-5) : calculés depuis le début de l'année, dès qu'un
 * seuil réglé est atteint (heures d'absence non justifiées, retards, sanctions).
 */
final class ElevesARisque
{
    public function __construct(
        private readonly Absences $absences,
        private readonly Sanctions $sanctions,
        private readonly Parametres $parametres,
    ) {}

    /** @return array{heures: int, retards: int, sanctions: int} */
    public function seuils(?int $entiteId): array
    {
        return [
            'heures' => $this->parametres->entier('vie_scolaire.risque_heures', $entiteId),
            'retards' => $this->parametres->entier('vie_scolaire.risque_retards', $entiteId),
            'sanctions' => $this->parametres->entier('vie_scolaire.risque_sanctions', $entiteId),
        ];
    }

    /**
     * Les plus exposés d'abord (nombre de seuils atteints, puis heures non justifiées).
     *
     * @return list<array{inscription: Inscription, minutes_non_justifiees: int, retards: int, sanctions: int, raisons: list<string>}>
     */
    public function liste(AnneeScolaire $annee, int $entiteId): array
    {
        $inscriptions = Inscription::query()->actives()->with(['eleve', 'classe'])->where('annee_scolaire_id', $annee->id)
            ->where('entite_id', $entiteId)->get()->keyBy('id');
        if ($inscriptions->isEmpty()) {
            return [];
        }
        $ids = $inscriptions->keys()->map(fn ($id) => (int) $id)->all();
        $fin = CarbonImmutable::today()->min($annee->date_fin);
        $cumuls = $this->absences->cumuls($ids, $annee->date_debut, $fin, $entiteId);
        $sanctions = $this->sanctions->nombres($ids, $annee->date_debut, $fin);
        $seuils = $this->seuils($entiteId);

        $liste = [];
        foreach ($ids as $id) {
            $minutes = $cumuls[$id]['non_justifiees'];
            $retards = $cumuls[$id]['retards'];
            $nombre = $sanctions[$id] ?? 0;
            $raisons = [];
            if ($seuils['heures'] > 0 && $minutes >= $seuils['heures'] * 60) {
                $raisons[] = Absences::heures($minutes).' d’absence non justifiée';
            }
            if ($seuils['retards'] > 0 && $retards >= $seuils['retards']) {
                $raisons[] = $retards.' retards';
            }
            if ($seuils['sanctions'] > 0 && $nombre >= $seuils['sanctions']) {
                $raisons[] = $nombre.' sanctions';
            }
            if ($raisons !== []) {
                $liste[] = ['inscription' => $inscriptions[$id], 'minutes_non_justifiees' => $minutes, 'retards' => $retards, 'sanctions' => $nombre, 'raisons' => $raisons];
            }
        }
        usort($liste, fn ($a, $b) => [count($b['raisons']), $b['minutes_non_justifiees']] <=> [count($a['raisons']), $a['minutes_non_justifiees']]);

        return $liste;
    }
}
