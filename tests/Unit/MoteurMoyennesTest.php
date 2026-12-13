<?php

namespace Tests\Unit;

use App\Domaine\Evaluations\Calcul\MoteurMoyennes;
use App\Domaine\Evaluations\Enums\EtatNote;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/** §6 : moyenne d'une matière, arrondi imprimé, rang et statistiques (EVA-07, CA-EVA-04). */
class MoteurMoyennesTest extends TestCase
{
    private const POIDS = ['IE' => '1', 'DS' => '2', 'COMP' => '2'];

    /** @return array{etat: EtatNote, valeur: ?string, bareme: string, type: string, poids: string, coefficient: string} */
    private function note(string $type, ?string $valeur, string $bareme = '20', EtatNote $etat = EtatNote::Notee, string $coefficient = '1'): array
    {
        return ['etat' => $valeur === null && $etat === EtatNote::Notee ? EtatNote::Absent : $etat, 'valeur' => $valeur, 'bareme' => $bareme, 'type' => $type, 'poids' => self::POIDS[$type], 'coefficient' => $coefficient];
    }

    /** @return list<array{etat: EtatNote, valeur: ?string, bareme: string, type: string, poids: string, coefficient: string}> */
    private function trimestre(): array
    {
        // Interrogations 12 et 16, devoir 9, composition 30 sur 40 (15 sur 20).
        return [$this->note('IE', '12'), $this->note('IE', '16'), $this->note('DS', '9'), $this->note('COMP', '30', '40')];
    }

    public function test_methode_par_type_proposee_par_defaut(): void
    {
        $moteur = new MoteurMoyennes;
        // (14 × 1 + 9 × 2 + 15 × 2) / (1 + 2 + 2) = 62 / 5
        $this->assertSame('12.40', $moteur->arrondir($moteur->moyenneMatiere($this->trimestre())));
    }

    public function test_methode_directe(): void
    {
        $moteur = new MoteurMoyennes(MoteurMoyennes::DIRECTE);
        // (12 + 16 + 9 × 2 + 15 × 2) / (1 + 1 + 2 + 2) = 76 / 6 = 12,666…, arrondi par défaut.
        $this->assertSame('12.66', $moteur->arrondir($moteur->moyenneMatiere($this->trimestre())));
    }

    public function test_note_ramenee_sur_20_et_coefficient_propre(): void
    {
        $moteur = new MoteurMoyennes;
        $this->assertSame('14.00', $moteur->arrondir($moteur->moyenneMatiere([$this->note('IE', '7', '10')])));
        // Dans un type, une évaluation de coefficient 2 compte double : (10 + 16 × 2) / 3.
        $this->assertSame('14.00', $moteur->arrondir($moteur->moyenneMatiere([$this->note('IE', '10'), $this->note('IE', '16', coefficient: '2')])));
    }

    public function test_absences_dispenses_et_matiere_non_notee(): void
    {
        $notes = [$this->note('IE', null), $this->note('IE', '16')];
        $zero = new MoteurMoyennes;
        $exclue = new MoteurMoyennes(absenceCompteZero: false);
        $this->assertSame('8.00', $zero->arrondir($zero->moyenneMatiere($notes)), 'Absent non justifié : compte 0 par défaut.');
        $this->assertSame('16.00', $exclue->arrondir($exclue->moyenneMatiere($notes)), 'Ou exclu, selon le paramètre.');

        $justifie = [$this->note('IE', null, etat: EtatNote::AbsentJustifie), $this->note('DS', null, etat: EtatNote::Dispense), $this->note('IE', '11')];
        $this->assertSame('11.00', $zero->arrondir($zero->moyenneMatiere($justifie)), 'Absent justifié et dispensé : exclus.');

        $this->assertNull($zero->moyenneMatiere([]), 'Aucune note : « NC ».');
        $this->assertNull($zero->moyenneMatiere([$this->note('DS', null, etat: EtatNote::Dispense)]), 'Dispensé toute la période : « NC ».');
    }

    /** D14 (bulletin ivoirien réel) : moyenne imprimée arrondie par défaut, réglage proposé par défaut. */
    public function test_arrondi_par_defaut_comme_le_bulletin_officiel(): void
    {
        $moteur = new MoteurMoyennes;
        $this->assertTrue($moteur->arrondiParDefaut());
        $this->assertSame('10.93', $moteur->arrondir('10.938'));
        $this->assertSame('12.45', $moteur->arrondir('12.456'));
        $this->assertSame('8.29', $moteur->arrondir('8.2955'));
        $this->assertSame('12.4', (new MoteurMoyennes(decimales: 1))->arrondir('12.45'));
        $this->assertSame('12.50', $moteur->arrondir('12.5'), 'Une valeur déjà imprimée ne bouge pas.');

        // 31/3 et 35/3 de même poids font 11 ; à 24 décimales le calcul rend 10,999…9, qui ne doit pas s'imprimer 10,99.
        $onze = [$this->note('DS', '10'), $this->note('DS', '10'), $this->note('DS', '11'), $this->note('COMP', '11'), $this->note('COMP', '12'), $this->note('COMP', '12')];
        $this->assertSame('11.00', $moteur->arrondir($moteur->moyenneMatiere($onze)));
    }

    /** CA-EVA-04, réglage « au plus proche » : 12,456 et 12,454 affichées 12,46 et 12,45, rangs distincts ; égalité : « ex » et rang suivant sauté. */
    public function test_arrondi_au_plus_proche_et_rangs(): void
    {
        $moteur = new MoteurMoyennes(arrondi: MoteurMoyennes::PLUS_PROCHE);
        $this->assertSame('12.46', $moteur->arrondir('12.456'));
        $this->assertSame('12.45', $moteur->arrondir('12.454'));
        $this->assertSame('12.46', $moteur->arrondir('12.455'), 'Au demi supérieur.');
        $this->assertSame('12.5', (new MoteurMoyennes(decimales: 1, arrondi: MoteurMoyennes::PLUS_PROCHE))->arrondir('12.45'));

        $this->assertSame(['a' => '1er', 'b' => '2e'], $moteur->rangs(['a' => '12.46', 'b' => '12.45']));
        $this->assertSame(
            ['a' => '1er', 'b' => '2e ex', 'c' => '2e ex', 'd' => '4e', 'e' => null],
            $moteur->rangs(['a' => '15.00', 'b' => '12.45', 'c' => '12.45', 'd' => '10.00', 'e' => null]),
        );
        $this->assertSame(['a' => '1er ex', 'b' => '1er ex', 'c' => '1er ex', 'd' => '4e'], $moteur->rangs(['a' => '14.00', 'b' => '14.00', 'c' => '14.00', 'd' => '9.00']));
        $this->assertSame(['seul' => '1er'], $moteur->rangs(['seul' => '8.00']), 'Classe d’un seul élève.');
    }

    public function test_statistiques_de_la_classe(): void
    {
        $moteur = new MoteurMoyennes;
        // Sur les moyennes imprimées 12,40, 8,00 et 15,55 : 35,95 / 3 = 11,983…
        $this->assertSame(
            ['moyenne' => '11.98', 'plus_forte' => '15.55', 'plus_faible' => '8.00', 'classes' => 3, 'au_moins_10' => 2],
            $moteur->statistiques(['12.4', '8', '15.555']),
        );
        $this->assertSame(0, $moteur->statistiques(['9.996'])['au_moins_10'], 'Imprimée 9,99 : pas comptée au moins 10, comme sur le relevé.');
        $this->assertSame(0, $moteur->statistiques([])['classes']);

        $exactes = new MoteurMoyennes(arrondi: MoteurMoyennes::PLUS_PROCHE, surImprimees: false);
        $this->assertSame(
            ['moyenne' => '11.99', 'plus_forte' => '15.56', 'plus_faible' => '8.00', 'classes' => 3, 'au_moins_10' => 2],
            $exactes->statistiques(['12.4', '8', '15.555']),
        );
        $this->assertSame(1, $exactes->statistiques(['9.996'])['au_moins_10'], 'Imprimée 10,00 au plus proche : comptée au moins 10.');
    }

    public function test_un_reglage_inconnu_est_refuse(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new MoteurMoyennes('mediane');
    }

    public function test_un_arrondi_inconnu_est_refuse(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new MoteurMoyennes(arrondi: 'superieur');
    }
}
