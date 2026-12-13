<?php

namespace App\Domaine\Evaluations\Calcul;

use App\Domaine\Evaluations\Enums\EtatNote;
use InvalidArgumentException;

/**
 * Moteur de calcul des moyennes (cahier des charges §6), sans accès à la base :
 * il reçoit des notes et des réglages et rend un résultat. Les calculs
 * intermédiaires gardent 24 décimales ; seule la valeur affichée est arrondie.
 * Les réglages marqués ⚠ au §6 sont des paramètres de l'établissement. Réglages
 * par défaut relevés sur un bulletin ivoirien réel (D14, 13/12/2026) : moyennes
 * imprimées arrondies par défaut (tronquées), et moyenne générale, points et
 * statistiques calculés à partir des moyennes de matière imprimées.
 *
 * Une note à calculer : array{etat: EtatNote, valeur: ?string, bareme: string,
 * type: int|string, poids: string, coefficient: string}.
 */
final class MoteurMoyennes
{
    /** Méthode A : chaque note compte selon le poids de son type × son coefficient. */
    public const DIRECTE = 'directe';

    /** Méthode B (proposée par défaut) : moyenne de chaque type, puis moyenne pondérée des types présents. */
    public const PAR_TYPE = 'par_type';

    /** Arrondi par défaut (proposé par défaut, comme le bulletin officiel) : 10,938 s'imprime 10,93. */
    public const PAR_DEFAUT = 'defaut';

    /** Arrondi au plus proche, le demi vers le haut : 10,935 s'imprime 10,94. */
    public const PLUS_PROCHE = 'plus_proche';

    private const ECHELLE = 24;

    /**
     * Décimales gardées avant d'arrondir : une division à 24 décimales rend 10,999…9
     * pour 11 ; sans ce palier, l'arrondi par défaut imprimerait 10,99.
     */
    private const PALIER = 12;

    /**
     * @param  bool  $surImprimees  moyenne générale, points et statistiques calculés à partir des moyennes imprimées
     */
    public function __construct(
        private readonly string $methode = self::PAR_TYPE,
        private readonly bool $absenceCompteZero = true,
        private readonly int $decimales = 2,
        private readonly string $arrondi = self::PAR_DEFAUT,
        private readonly bool $surImprimees = true,
    ) {
        if (! in_array($methode, [self::DIRECTE, self::PAR_TYPE], true)) {
            throw new InvalidArgumentException("Méthode de calcul inconnue : $methode");
        }
        if (! in_array($arrondi, [self::PAR_DEFAUT, self::PLUS_PROCHE], true)) {
            throw new InvalidArgumentException("Arrondi inconnu : $arrondi");
        }
        if ($decimales < 0 || $decimales > 4) {
            throw new InvalidArgumentException('Nombre de décimales hors limites.');
        }
    }

    public function methode(): string
    {
        return $this->methode;
    }

    public function absenceCompteZero(): bool
    {
        return $this->absenceCompteZero;
    }

    public function arrondiParDefaut(): bool
    {
        return $this->arrondi === self::PAR_DEFAUT;
    }

    public function surImprimees(): bool
    {
        return $this->surImprimees;
    }

    public function decimales(): int
    {
        return $this->decimales;
    }

    /**
     * Moyenne d'une matière sur la période (§6.2), exacte ; null = « NC » (aucune note comptée).
     *
     * @param  list<array{etat: EtatNote, valeur: ?string, bareme: string, type: int|string, poids: string, coefficient: string}>  $notes
     */
    public function moyenneMatiere(array $notes): ?string
    {
        $comptees = [];
        foreach ($notes as $note) {
            $sur20 = match ($note['etat']) {
                // §6.1 : note ramenée sur 20.
                EtatNote::Notee => bcdiv(bcmul((string) $note['valeur'], '20', self::ECHELLE), $note['bareme'], self::ECHELLE),
                EtatNote::Absent => $this->absenceCompteZero ? '0' : null,
                EtatNote::AbsentJustifie, EtatNote::Dispense => null,
            };
            if ($sur20 !== null) {
                $comptees[] = ['sur20' => $sur20] + $note;
            }
        }
        if ($comptees === []) {
            return null;
        }

        if ($this->methode === self::DIRECTE) {
            return $this->ponderee(array_map(
                fn (array $n) => [$n['sur20'], bcmul($n['poids'], $n['coefficient'], self::ECHELLE)],
                $comptees,
            ));
        }

        $parType = [];
        foreach ($comptees as $note) {
            $parType[(string) $note['type']][] = $note;
        }
        $moyennesDesTypes = [];
        foreach ($parType as $liste) {
            // Dans un type, une évaluation compte selon son coefficient propre (1 par défaut).
            $moyenne = $this->ponderee(array_map(fn (array $n) => [$n['sur20'], $n['coefficient']], $liste));
            if ($moyenne !== null) {
                $moyennesDesTypes[] = [$moyenne, $liste[0]['poids']];
            }
        }

        return $this->ponderee($moyennesDesTypes);
    }

    /** Valeur imprimée (§6, « 2 décimales » par défaut) : arrondie par défaut ou au plus proche, selon le réglage. */
    public function arrondir(string $valeur): string
    {
        // bcadd tronque à l'échelle demandée : ajouter le demi puis tronquer arrondit au demi supérieur.
        $stable = bcadd($valeur, '0.'.str_repeat('0', self::PALIER).'5', self::PALIER);

        return $this->arrondiParDefaut()
            ? bcadd($stable, '0', $this->decimales)
            : bcadd($stable, '0.'.str_repeat('0', $this->decimales).'5', $this->decimales);
    }

    /**
     * Moyenne de matière qui entre dans la moyenne générale, les points et les
     * statistiques : la valeur imprimée, ou la valeur exacte, selon le réglage.
     */
    public function retenue(string $exacte): string
    {
        return $this->surImprimees ? $this->arrondir($exacte) : $exacte;
    }

    /**
     * Rang (§6.5) calculé sur la valeur imprimée : 1 + nombre de valeurs strictement
     * supérieures. Des valeurs égales portent « ex » et le rang suivant est sauté
     * (1er, 2e ex, 2e ex, 4e). Une valeur nulle (« NC ») n'est pas classée.
     *
     * @template TCle of array-key
     *
     * @param  array<TCle, ?string>  $affichees
     * @return array<TCle, ?string>
     */
    public function rangs(array $affichees): array
    {
        $classees = array_values(array_filter($affichees, fn (?string $v) => $v !== null));
        $rangs = [];
        foreach ($affichees as $cle => $valeur) {
            if ($valeur === null) {
                $rangs[$cle] = null;

                continue;
            }
            $devant = 0;
            $egales = 0;
            foreach ($classees as $autre) {
                $comparaison = bccomp($autre, $valeur, self::ECHELLE);
                $devant += $comparaison > 0 ? 1 : 0;
                $egales += $comparaison === 0 ? 1 : 0;
            }
            $rang = $devant + 1;
            $rangs[$cle] = ($rang === 1 ? '1er' : $rang.'e').($egales > 1 ? ' ex' : '');
        }

        return $rangs;
    }

    /**
     * Statistiques (§6.6) sur les moyennes retenues des élèves classés (imprimées ou
     * exactes, selon le réglage) ; valeurs rendues arrondies.
     *
     * @param  list<string>  $moyennes
     * @return array{moyenne: ?string, plus_forte: ?string, plus_faible: ?string, classes: int, au_moins_10: int}
     */
    public function statistiques(array $moyennes): array
    {
        if ($moyennes === []) {
            return ['moyenne' => null, 'plus_forte' => null, 'plus_faible' => null, 'classes' => 0, 'au_moins_10' => 0];
        }
        $moyennes = array_map(fn (string $m) => $this->retenue($m), $moyennes);
        $somme = '0';
        $plusForte = $plusFaible = $moyennes[0];
        $auMoins10 = 0;
        foreach ($moyennes as $moyenne) {
            $somme = bcadd($somme, $moyenne, self::ECHELLE);
            $plusForte = bccomp($moyenne, $plusForte, self::ECHELLE) > 0 ? $moyenne : $plusForte;
            $plusFaible = bccomp($moyenne, $plusFaible, self::ECHELLE) < 0 ? $moyenne : $plusFaible;
            // Comme le rang : sur la valeur imprimée, pour que le relevé et le décompte ne divergent pas.
            $auMoins10 += bccomp($this->arrondir($moyenne), '10', $this->decimales) >= 0 ? 1 : 0;
        }

        return [
            'moyenne' => $this->arrondir(bcdiv($somme, (string) count($moyennes), self::ECHELLE)),
            'plus_forte' => $this->arrondir($plusForte),
            'plus_faible' => $this->arrondir($plusFaible),
            'classes' => count($moyennes),
            'au_moins_10' => $auMoins10,
        ];
    }

    /** @param  list<array{0: string, 1: string}>  $valeurs  [valeur, poids] ; null si la somme des poids est nulle */
    private function ponderee(array $valeurs): ?string
    {
        $somme = '0';
        $poids = '0';
        foreach ($valeurs as [$valeur, $poidsValeur]) {
            $somme = bcadd($somme, bcmul($valeur, $poidsValeur, self::ECHELLE), self::ECHELLE);
            $poids = bcadd($poids, $poidsValeur, self::ECHELLE);
        }

        return bccomp($poids, '0', self::ECHELLE) > 0 ? bcdiv($somme, $poids, self::ECHELLE) : null;
    }
}
