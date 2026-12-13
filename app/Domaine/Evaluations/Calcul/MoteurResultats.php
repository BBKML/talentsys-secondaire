<?php

namespace App\Domaine\Evaluations\Calcul;

use App\Domaine\Evaluations\Enums\Distinction;
use App\Domaine\Evaluations\Enums\Sanction;

/**
 * Résultats d'une période (§6.3 et paramètres du §6), sans accès à la base : moyenne
 * générale, classement, distinctions et sanctions de travail proposées, tranches de
 * moyennes. Les valeurs ⚠ du §6 sont des paramètres de l'établissement (D14).
 */
final class MoteurResultats
{
    private const ECHELLE = 24;

    /**
     * @param  string  $seuilClassement  pourcentage des coefficients à noter pour être classé
     * @param  bool  $facultativeEnBonus  une matière facultative n'apporte que ses points au-dessus de 10
     * @param  array{tableau_honneur: string, encouragements: string, felicitations: string}  $distinctions  seuils minimaux
     * @param  array{avertissement: string, blame: string}  $sanctions  seuils en dessous desquels la sanction est proposée
     */
    public function __construct(
        private readonly MoteurMoyennes $moyennes = new MoteurMoyennes,
        private readonly string $seuilClassement = '50',
        private readonly bool $facultativeEnBonus = true,
        private readonly array $distinctions = ['tableau_honneur' => '12', 'encouragements' => '14', 'felicitations' => '16'],
        private readonly array $sanctions = ['avertissement' => '8.5', 'blame' => '7'],
    ) {}

    public function moyennes(): MoteurMoyennes
    {
        return $this->moyennes;
    }

    /** Points d'une matière (moyenne × coefficient), imprimés : calculés sur la moyenne retenue. */
    public function points(string $exacte, string $coefficient): string
    {
        return $this->moyennes->arrondir(bcmul($this->moyennes->retenue($exacte), $coefficient, self::ECHELLE));
    }

    /**
     * Moyenne générale (§6.3) : Σ(moyenne × coefficient) / Σ coefficients des seules
     * matières notées ; une matière « NC » sort du calcul avec son coefficient. Chaque
     * moyenne de matière y entre pour sa valeur retenue (imprimée par défaut, comme sur
     * le bulletin officiel : 251,58 / 23 = 10,938 imprimé 10,93).
     *
     * @param  list<array{moyenne: ?string, coefficient: string, facultative: bool}>  $matieres  moyennes exactes
     * @return array{exacte: ?string, classe: bool, points: string, coefficients_notes: string, coefficients: string}
     */
    public function moyenneGenerale(array $matieres): array
    {
        $points = '0';
        $coefficientsNotes = '0';
        $coefficients = '0';
        foreach ($matieres as $matiere) {
            $moyenne = $matiere['moyenne'] === null ? null : $this->moyennes->retenue($matiere['moyenne']);
            if ($matiere['facultative'] && $this->facultativeEnBonus) {
                // Seuls les points au-dessus de 10 s'ajoutent ; le coefficient ne compte pas au dénominateur.
                if ($moyenne !== null && bccomp($moyenne, '10', self::ECHELLE) > 0) {
                    $points = bcadd($points, bcmul(bcsub($moyenne, '10', self::ECHELLE), $matiere['coefficient'], self::ECHELLE), self::ECHELLE);
                }

                continue;
            }
            $coefficients = bcadd($coefficients, $matiere['coefficient'], self::ECHELLE);
            if ($moyenne === null) {
                continue;
            }
            $points = bcadd($points, bcmul($moyenne, $matiere['coefficient'], self::ECHELLE), self::ECHELLE);
            $coefficientsNotes = bcadd($coefficientsNotes, $matiere['coefficient'], self::ECHELLE);
        }

        $exacte = bccomp($coefficientsNotes, '0', self::ECHELLE) > 0 ? bcdiv($points, $coefficientsNotes, self::ECHELLE) : null;
        $part = bccomp($coefficients, '0', self::ECHELLE) > 0 ? bcdiv(bcmul($coefficientsNotes, '100', self::ECHELLE), $coefficients, self::ECHELLE) : '0';

        return [
            'exacte' => $exacte,
            'classe' => $exacte !== null && bccomp($part, $this->seuilClassement, self::ECHELLE) >= 0,
            'points' => $points,
            'coefficients_notes' => $coefficientsNotes,
            'coefficients' => $coefficients,
        ];
    }

    /**
     * Moyenne annuelle (§6.4) : moyenne des moyennes générales des périodes suivies,
     * pondérées par le poids de chaque période (égaux par défaut). Chaque moyenne y
     * entre pour sa valeur retenue, comme dans la moyenne générale.
     *
     * @param  list<array{moyenne: ?string, poids: string}>  $periodes  moyennes générales exactes
     */
    public function moyenneAnnuelle(array $periodes): ?string
    {
        $somme = '0';
        $poids = '0';
        foreach ($periodes as $periode) {
            if ($periode['moyenne'] === null) {
                continue;
            }
            $somme = bcadd($somme, bcmul($this->moyennes->retenue($periode['moyenne']), $periode['poids'], self::ECHELLE), self::ECHELLE);
            $poids = bcadd($poids, $periode['poids'], self::ECHELLE);
        }

        return bccomp($poids, '0', self::ECHELLE) > 0 ? bcdiv($somme, $poids, self::ECHELLE) : null;
    }

    /** Distinction proposée sur la moyenne imprimée ; aucune en cas de blâme de conduite (§6). */
    public function distinction(?string $affichee, Sanction $conduite = Sanction::Aucune): Distinction
    {
        if ($affichee === null || $conduite === Sanction::Blame) {
            return Distinction::Aucune;
        }

        return match (true) {
            bccomp($affichee, $this->distinctions['felicitations'], 2) >= 0 => Distinction::Felicitations,
            bccomp($affichee, $this->distinctions['encouragements'], 2) >= 0 => Distinction::Encouragements,
            bccomp($affichee, $this->distinctions['tableau_honneur'], 2) >= 0 => Distinction::TableauHonneur,
            default => Distinction::Aucune,
        };
    }

    /** Sanction de travail proposée sur la moyenne imprimée (§6). */
    public function sanctionTravail(?string $affichee): Sanction
    {
        if ($affichee === null) {
            return Sanction::Aucune;
        }

        return match (true) {
            bccomp($affichee, $this->sanctions['blame'], 2) < 0 => Sanction::Blame,
            bccomp($affichee, $this->sanctions['avertissement'], 2) < 0 => Sanction::Avertissement,
            default => Sanction::Aucune,
        };
    }

    /**
     * Répartition des moyennes imprimées par tranche (EVA-14, procès-verbal du conseil).
     *
     * @param  list<string>  $affichees
     * @return array<string, int> libellé de la tranche => nombre d'élèves
     */
    public function tranches(array $affichees): array
    {
        $bornes = ['Moins de 8,5' => ['0', '8.5'], 'De 8,5 à 10' => ['8.5', '10'], 'De 10 à 12' => ['10', '12'],
            'De 12 à 14' => ['12', '14'], 'De 14 à 16' => ['14', '16'], '16 et plus' => ['16', null]];
        $resultat = array_fill_keys(array_keys($bornes), 0);
        foreach ($affichees as $valeur) {
            foreach ($bornes as $libelle => [$min, $max]) {
                if (bccomp($valeur, $min, 2) >= 0 && ($max === null || bccomp($valeur, $max, 2) < 0)) {
                    $resultat[$libelle]++;

                    break;
                }
            }
        }

        return $resultat;
    }
}
