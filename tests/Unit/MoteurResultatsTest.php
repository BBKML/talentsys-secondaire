<?php

namespace Tests\Unit;

use App\Domaine\Evaluations\Calcul\MoteurMoyennes;
use App\Domaine\Evaluations\Calcul\MoteurResultats;
use App\Domaine\Evaluations\Enums\Distinction;
use App\Domaine\Evaluations\Enums\Sanction;
use PHPUnit\Framework\TestCase;

/** §6.3 et paramètres du §6 : moyenne générale, classement, distinctions, sanctions, tranches. */
class MoteurResultatsTest extends TestCase
{
    /** @return array{moyenne: ?string, coefficient: string, facultative: bool} */
    private function matiere(?string $moyenne, string $coefficient, bool $facultative = false): array
    {
        return ['moyenne' => $moyenne, 'coefficient' => $coefficient, 'facultative' => $facultative];
    }

    public function test_moyenne_generale_sur_les_matieres_notees(): void
    {
        $moteur = new MoteurResultats;
        // (12 × 4 + 15 × 2 + 9 × 3) / 9 = 105 / 9 = 11,666…, arrondi par défaut.
        $resultat = $moteur->moyenneGenerale([$this->matiere('12', '4'), $this->matiere('15', '2'), $this->matiere('9', '3')]);
        $this->assertSame('11.66', $moteur->moyennes()->arrondir($resultat['exacte']));
        $this->assertTrue($resultat['classe']);

        // Matière « NC » : exclue avec son coefficient (§6, matière sans aucune note).
        $avecNc = $moteur->moyenneGenerale([$this->matiere('12', '4'), $this->matiere(null, '2'), $this->matiere('9', '3')]);
        $this->assertSame('10.71', $moteur->moyennes()->arrondir($avecNc['exacte']), '(48 + 27) / 7');
    }

    /** D14 (bulletin ivoirien réel) : moyenne générale et points calculés sur les moyennes de matière imprimées. */
    public function test_moyenne_generale_sur_les_moyennes_imprimees(): void
    {
        $matieres = [$this->matiere('7.669', '1'), $this->matiere('12.428', '2'), $this->matiere('10.005', '3')];

        $imprimees = new MoteurResultats;
        // 7,66 × 1 + 12,42 × 2 + 10,00 × 3 = 62,50 ; 62,50 / 6 = 10,416… imprimé 10,41.
        $resultat = $imprimees->moyenneGenerale($matieres);
        $this->assertSame('62.50', $imprimees->moyennes()->arrondir($resultat['points']));
        $this->assertSame('10.41', $imprimees->moyennes()->arrondir($resultat['exacte']));
        $this->assertSame('24.84', $imprimees->points('12.428', '2'));
        // Moyenne annuelle sur les moyennes générales imprimées : (10,41 + 11,00) / 2.
        $this->assertSame('10.70', $imprimees->moyennes()->arrondir($imprimees->moyenneAnnuelle([['moyenne' => $resultat['exacte'], 'poids' => '1'], ['moyenne' => '11', 'poids' => '1']])));

        $exactes = new MoteurResultats(new MoteurMoyennes(surImprimees: false));
        // 7,669 + 24,856 + 30,015 = 62,54 ; 62,54 / 6 = 10,423… imprimé 10,42.
        $this->assertSame('10.42', $exactes->moyennes()->arrondir($exactes->moyenneGenerale($matieres)['exacte']));
        $this->assertSame('24.85', $exactes->points('12.428', '2'));
    }

    public function test_seuil_de_classement(): void
    {
        $moteur = new MoteurResultats;
        // 4 coefficients notés sur 10 : moins de 50 %, non classé.
        $this->assertFalse($moteur->moyenneGenerale([$this->matiere('14', '4'), $this->matiere(null, '6')])['classe']);
        // 5 sur 10 : classé.
        $this->assertTrue($moteur->moyenneGenerale([$this->matiere('14', '5'), $this->matiere(null, '5')])['classe']);
        $this->assertFalse((new MoteurResultats(seuilClassement: '60'))->moyenneGenerale([$this->matiere('14', '5'), $this->matiere(null, '5')])['classe']);
        $this->assertNull($moteur->moyenneGenerale([$this->matiere(null, '4')])['exacte']);
    }

    public function test_matiere_facultative(): void
    {
        $bonus = new MoteurResultats;
        // Seuls les points au-dessus de 10 s'ajoutent : (12 × 4 + (16 − 10) × 2) / 4 = 15.
        $this->assertSame('15.00', $bonus->moyennes()->arrondir($bonus->moyenneGenerale([$this->matiere('12', '4'), $this->matiere('16', '2', true)])['exacte']));
        $this->assertSame('12.00', $bonus->moyennes()->arrondir($bonus->moyenneGenerale([$this->matiere('12', '4'), $this->matiere('8', '2', true)])['exacte']), 'Sous 10 : sans effet.');

        $normale = new MoteurResultats(facultativeEnBonus: false);
        $this->assertSame('13.33', $normale->moyennes()->arrondir($normale->moyenneGenerale([$this->matiere('12', '4'), $this->matiere('16', '2', true)])['exacte']));
    }

    public function test_distinctions_et_sanctions_proposees(): void
    {
        $moteur = new MoteurResultats;
        $this->assertSame(Distinction::Aucune, $moteur->distinction('11.99'));
        $this->assertSame(Distinction::TableauHonneur, $moteur->distinction('12.00'));
        $this->assertSame(Distinction::Encouragements, $moteur->distinction('14.50'));
        $this->assertSame(Distinction::Felicitations, $moteur->distinction('16.00'));
        $this->assertSame(Distinction::Aucune, $moteur->distinction('17.00', Sanction::Blame), 'Aucune distinction en cas de blâme de conduite.');
        $this->assertSame(Distinction::Felicitations, $moteur->distinction('17.00', Sanction::Avertissement));

        $this->assertSame(Sanction::Aucune, $moteur->sanctionTravail('8.50'));
        $this->assertSame(Sanction::Avertissement, $moteur->sanctionTravail('8.49'));
        $this->assertSame(Sanction::Avertissement, $moteur->sanctionTravail('7.00'));
        $this->assertSame(Sanction::Blame, $moteur->sanctionTravail('6.99'));
        $this->assertSame(Sanction::Aucune, $moteur->sanctionTravail(null));

        $exigeant = new MoteurResultats(new MoteurMoyennes, '50', true, ['tableau_honneur' => '13', 'encouragements' => '15', 'felicitations' => '17'], ['avertissement' => '9', 'blame' => '8']);
        $this->assertSame(Distinction::Aucune, $exigeant->distinction('12.50'));
        $this->assertSame(Sanction::Blame, $exigeant->sanctionTravail('7.99'));
    }

    public function test_tranches_de_moyennes(): void
    {
        $this->assertSame(
            ['Moins de 8,5' => 1, 'De 8,5 à 10' => 1, 'De 10 à 12' => 2, 'De 12 à 14' => 0, 'De 14 à 16' => 1, '16 et plus' => 1],
            (new MoteurResultats)->tranches(['7.00', '8.50', '10.00', '11.99', '15.00', '16.00']),
        );
    }
}
