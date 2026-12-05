<?php

namespace App\Domaine\Gestion\Paie;

use App\Domaine\Socle\Exceptions\RegleMetierException;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Calcul d'un bulletin de paie de permanent (GES-08), isolé de la base : montants entiers en francs
 * CFA, taux lus dans les paramètres (D22, à valider par un expert-comptable). Chaque montant est
 * arrondi au franc le plus proche, ligne par ligne. CA-GES-04 rejoue ici le jeu d'essai.
 *
 * Brut = salaire de base (au prorata des jours sous contrat) + primes. Le transport est exonéré
 * jusqu'au plafond ; le reste est le brut imposable, assiette de la CNPS (plafonnée) et de l'impôt
 * (barème par tranches, moins la réduction pour charges de famille). Net = brut − CNPS salariale −
 * impôt − retenues.
 */
final class Calcul
{
    public const IMPOSABLE = 'imposable';

    public const TRANSPORT = 'transport';

    /**
     * @param  array<string, mixed>  $taux
     * @param  list<array{libelle: string, montant: int, type: string}>  $primesFixes  au prorata des jours
     * @param  list<array{libelle: string, montant: int, type: string}>  $primesExceptionnelles
     * @param  list<array{libelle: string, montant: int}>  $retenues
     * @return array<string, mixed>
     */
    public function bulletin(array $taux, int $salaireBase, int $jours, int $joursMois, array $primesFixes, array $primesExceptionnelles, string $parts, array $retenues): array
    {
        $taux = self::normaliserTaux($taux);
        if ($jours < 0 || $joursMois <= 0 || $jours > $joursMois) {
            throw new RegleMetierException('Nombre de jours sous contrat invalide.');
        }
        $prorata = fn (int $montant) => $jours === $joursMois ? $montant : BigDecimal::of($montant)->multipliedBy($jours)->dividedBy($joursMois, 0, RoundingMode::HalfUp)->toInt();

        $baseDue = $prorata($salaireBase);
        $primes = [];
        foreach ($primesFixes as $p) {
            $primes[] = ['libelle' => $p['libelle'], 'montant' => $prorata($p['montant']), 'type' => $p['type'], 'fixe' => true];
        }
        foreach ($primesExceptionnelles as $p) {
            $primes[] = ['libelle' => $p['libelle'], 'montant' => $p['montant'], 'type' => $p['type'], 'fixe' => false];
        }
        $totalPrimes = array_sum(array_column($primes, 'montant'));
        $brut = $baseDue + $totalPrimes;
        $transport = array_sum(array_column(array_filter($primes, fn (array $p) => $p['type'] === self::TRANSPORT), 'montant'));
        $exonere = min($transport, $taux['transport_exonere']);
        $imposable = $brut - $exonere;

        $assietteRetraite = min($imposable, $taux['cnps_retraite_plafond']);
        $assiettePfAt = min($imposable, $taux['cnps_plafond_pf_at']);
        $cnpsSalarie = $this->pourcentage($assietteRetraite, $taux['cnps_retraite_salarie']);

        $itsBrut = $this->bareme($imposable, $taux['its_bareme']);
        $parts = preg_match('/^\d{1,2}(\.\d)?$/', $parts) === 1 ? self::sansZeros((string) BigDecimal::of($parts)) : $parts;
        if (! array_key_exists($parts, $taux['its_ricf'])) {
            throw new RegleMetierException("Le barème ne prévoit pas $parts part(s) : vérifiez le nombre de parts du contrat.");
        }
        $ricf = min($itsBrut, (int) $taux['its_ricf'][$parts]);
        $its = $itsBrut - $ricf;

        $totalRetenues = array_sum(array_column($retenues, 'montant'));
        $net = $brut - $cnpsSalarie - $its - $totalRetenues;
        if ($net < 0) {
            throw new RegleMetierException('Les retenues dépassent le salaire disponible : réduisez-les ou étalez-les sur plusieurs mois.');
        }

        $employeur = [
            'cnps_retraite' => $this->pourcentage($assietteRetraite, $taux['cnps_retraite_employeur']),
            'prestations_familiales' => $this->pourcentage($assiettePfAt, $taux['cnps_prestations_familiales']),
            'accident_travail' => $this->pourcentage($assiettePfAt, $taux['cnps_accident_travail']),
            'its_employeur' => $this->pourcentage($imposable, $taux['its_employeur']),
            'taxe_apprentissage' => $this->pourcentage($imposable, $taux['taxe_apprentissage']),
            'formation_continue' => $this->pourcentage($imposable, $taux['formation_continue']),
        ];

        return [
            'nature' => 'salaire',
            'salaire_base' => $salaireBase, 'jours' => $jours, 'jours_mois' => $joursMois, 'base_due' => $baseDue,
            'primes' => $primes, 'brut' => $brut, 'transport_exonere' => $exonere, 'brut_imposable' => $imposable,
            'assiette_retraite' => $assietteRetraite, 'assiette_pf_at' => $assiettePfAt,
            'cnps_salarie' => $cnpsSalarie, 'its_brut' => $itsBrut, 'parts' => $parts, 'ricf' => $ricf, 'its' => $its,
            'retenues' => $retenues, 'net' => $net,
            'employeur' => $employeur, 'charges_employeur' => array_sum($employeur), 'cout_total' => $brut + array_sum($employeur),
            'taux' => $taux,
        ];
    }

    /**
     * Contrôle et met en forme les taux saisis (pourcentages en texte décimal, montants entiers).
     *
     * @param  array<string, mixed>  $taux
     * @return array<string, mixed>
     */
    public static function normaliserTaux(array $taux): array
    {
        $pourcentage = function (string $cle, string $libelle) use ($taux): string {
            $texte = str_replace(',', '.', trim((string) ($taux[$cle] ?? '')));
            if (preg_match('/^\d{1,2}(\.\d{1,3})?$/', $texte) !== 1) {
                throw new RegleMetierException("$libelle : saisissez un pourcentage entre 0 et 99, par exemple 6,3.");
            }

            return self::sansZeros((string) BigDecimal::of($texte));
        };
        $montant = function (mixed $valeur, string $libelle): int {
            $texte = str_replace([' ', "\u{202F}", "\u{A0}"], '', (string) $valeur);
            if (preg_match('/^\d{1,12}$/', $texte) !== 1) {
                throw new RegleMetierException("$libelle : saisissez un montant entier en francs CFA.");
            }

            return (int) $texte;
        };

        $bareme = [];
        $precedent = 0;
        $tranches = array_values((array) ($taux['its_bareme'] ?? []));
        foreach ($tranches as $rang => $tranche) {
            $plafond = $tranche[0] ?? null;
            $dernier = $rang === count($tranches) - 1;
            if ($dernier !== ($plafond === null || $plafond === '')) {
                throw new RegleMetierException('Barème de l’impôt : seule la dernière tranche est sans plafond.');
            }
            $plafond = $dernier ? null : $montant($plafond, 'Barème de l’impôt');
            if ($plafond !== null && $plafond <= $precedent) {
                throw new RegleMetierException('Barème de l’impôt : les plafonds des tranches doivent croître.');
            }
            $bareme[] = [$plafond, self::tauxTranche($tranche[1] ?? '')];
            $precedent = $plafond ?? $precedent;
        }
        if ($bareme === []) {
            throw new RegleMetierException('Le barème de l’impôt est vide.');
        }
        $ricf = [];
        foreach ((array) ($taux['its_ricf'] ?? []) as $parts => $reduction) {
            $ricf[(string) $parts] = $montant($reduction, 'Réduction pour charges de famille');
        }

        return [
            'cnps_retraite_salarie' => $pourcentage('cnps_retraite_salarie', 'CNPS retraite, part salariale'),
            'cnps_retraite_employeur' => $pourcentage('cnps_retraite_employeur', 'CNPS retraite, part patronale'),
            'cnps_retraite_plafond' => $montant($taux['cnps_retraite_plafond'] ?? '', 'Plafond de la retraite'),
            'cnps_prestations_familiales' => $pourcentage('cnps_prestations_familiales', 'Prestations familiales'),
            'cnps_accident_travail' => $pourcentage('cnps_accident_travail', 'Accidents du travail'),
            'cnps_plafond_pf_at' => $montant($taux['cnps_plafond_pf_at'] ?? '', 'Plafond des prestations familiales'),
            'its_bareme' => $bareme,
            'its_ricf' => $ricf,
            'transport_exonere' => $montant($taux['transport_exonere'] ?? '', 'Transport exonéré'),
            'its_employeur' => $pourcentage('its_employeur', 'Impôt sur salaire, part patronale'),
            'taxe_apprentissage' => $pourcentage('taxe_apprentissage', 'Taxe d’apprentissage'),
            'formation_continue' => $pourcentage('formation_continue', 'Formation professionnelle continue'),
        ];
    }

    private static function tauxTranche(mixed $valeur): string
    {
        $texte = str_replace(',', '.', trim((string) $valeur));
        if (preg_match('/^\d{1,2}(\.\d{1,3})?$/', $texte) !== 1) {
            throw new RegleMetierException('Barème de l’impôt : saisissez le taux de chaque tranche, par exemple 16.');
        }

        return self::sansZeros((string) BigDecimal::of($texte));
    }

    /** « 6.30 » → « 6.3 », « 10 » reste « 10 ». */
    private static function sansZeros(string $decimal): string
    {
        return str_contains($decimal, '.') ? rtrim(rtrim($decimal, '0'), '.') : $decimal;
    }

    private function pourcentage(int $assiette, string $taux): int
    {
        return BigDecimal::of($assiette)->multipliedBy($taux)->dividedBy(100, 0, RoundingMode::HalfUp)->toInt();
    }

    /** @param  list<array{0: int|null, 1: string}>  $bareme */
    private function bareme(int $imposable, array $bareme): int
    {
        $impot = BigDecimal::zero();
        $plancher = 0;
        foreach ($bareme as [$plafond, $taux]) {
            if ($imposable <= $plancher) {
                break;
            }
            $tranche = min($imposable, $plafond ?? $imposable) - $plancher;
            $impot = $impot->plus(BigDecimal::of($tranche)->multipliedBy($taux)->dividedBy(100, 5));
            $plancher = $plafond ?? $imposable;
        }

        return $impot->toScale(0, RoundingMode::HalfUp)->toInt();
    }
}
