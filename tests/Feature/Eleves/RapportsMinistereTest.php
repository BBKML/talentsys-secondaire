<?php

namespace Tests\Feature\Eleves;

use App\Domaine\Eleves\Enums\TypeDepart;
use App\Domaine\Eleves\Ministere\ExporteurGenerique;
use App\Domaine\Eleves\Ministere\RapportsMinistere;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Services\Mouvements;
use App\Domaine\VieScolaire\Modeles\Absence;
use App\Livewire\Rapports\Ministere;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * S2-07 : rapports au ministère. État mensuel des élèves affectés et statistiques d'effectifs,
 * par un exporteur générique derrière une interface commune.
 */
class RapportsMinistereTest extends ElevesTestCase
{
    private RapportsMinistere $rapports;

    private int $numero = 10;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stockageIsole();
        $this->travelTo(CarbonImmutable::parse('2026-09-07 08:00'));
        $this->rapports = app(RapportsMinistere::class);
    }

    /** @param  array<string, mixed>  $identite */
    private function eleve(array $identite, string $statut = 'affecte', array $autres = []): Inscription
    {
        $this->numero++;

        return $this->inscrire(['statut_affectation' => $statut, 'ref_decision_affectation' => $statut === 'affecte' ? 'DA-'.$this->numero : null,
            'identite' => $identite + ['sexe' => 'M', 'date_naissance' => '2014-05-12'],
            'responsables' => [['telephone' => '07 07 '.$this->numero.' 34 56', 'nom' => 'Parent', 'prenoms' => 'X', 'lien' => 'pere']]] + $autres);
    }

    public function test_age_au_premier_janvier_de_l_annee_scolaire(): void
    {
        $this->assertSame('01/01/2027', $this->rapports->dateReferenceAge($this->annee)->format('d/m/Y'));
        $this->assertSame(13, $this->rapports->age(CarbonImmutable::parse('2014-01-01'), $this->annee), 'Né un 1er janvier : 13 ans ce jour-là.');
        $this->assertSame(12, $this->rapports->age(CarbonImmutable::parse('2014-01-02'), $this->annee), 'Né le lendemain : encore 12 ans.');
    }

    public function test_comptages_par_statut_et_par_sexe(): void
    {
        $this->eleve(['nom' => 'Adou', 'prenoms' => 'Marc', 'sexe' => 'M', 'date_naissance' => '2014-03-01']);
        $this->eleve(['nom' => 'Brou', 'prenoms' => 'Ines', 'sexe' => 'F', 'date_naissance' => '2014-12-31'], 'non_affecte');
        $this->eleve(['nom' => 'Cisse', 'prenoms' => 'Awa', 'sexe' => 'F', 'date_naissance' => '2013-06-15'], 'affecte', ['redoublant' => true]);

        [$effectifs, $ages] = $this->rapports->statistiques($this->annee);
        $total = $effectifs->lignes[array_key_last($effectifs->lignes)];
        // Niveau, série, effectif, garçons, filles, affectés, non affectés, nouveaux, redoublants, départs.
        $this->assertSame(['Total', '', 3, 1, 2, 2, 1, 3, 1, 0], $total);
        $this->assertSame([['12 ans', 1, 1, 2], ['13 ans', 0, 1, 1]], $ages->lignes);
        $this->assertSame('Âge au 01/01/2027', $ages->sousTitre);
    }

    public function test_absences_du_mois_et_eleve_transfere_en_cours_de_mois(): void
    {
        $adou = $this->eleve(['nom' => 'Adou', 'prenoms' => 'Marc']);
        $brou = $this->eleve(['nom' => 'Brou', 'prenoms' => 'Ines']);
        $this->eleve(['nom' => 'Cisse', 'prenoms' => 'Awa'], 'non_affecte');

        // Absences : 2 h le 05/11 (non justifiée) et 1 h 30 le 06/11 (justifiée) ; le 03/10 ne compte pas.
        foreach ([['2026-11-05', 120, 'non_justifiee'], ['2026-11-06', 90, 'justifiee'], ['2026-10-03', 60, 'non_justifiee']] as [$jour, $minutes, $statut]) {
            Absence::query()->create(['entite_id' => $this->entite->id, 'inscription_id' => $adou->id, 'date_absence' => $jour, 'demi_journee' => 'matin', 'type' => 'absence', 'statut' => $statut, 'minutes' => $minutes, 'saisie_par' => $this->secretaire->id]);
        }
        $this->travelTo(CarbonImmutable::parse('2026-11-16 10:00'));
        app(Mouvements::class)->enregistrerDepart($brou, TypeDepart::Transfert, CarbonImmutable::parse('2026-11-15'), 'Mutation du père', 'Lycée de Bouaké');

        $novembre = $this->rapports->etatAffectes($this->annee, '2026-11');
        $this->assertSame(['Matricule national', 'Nom et prénoms', 'Classe', 'Décision d’affectation', 'Absences du mois', 'Statut'], $novembre->colonnes);
        $this->assertSame(['ADOU Marc', '6e 1', '3 h 30', 'Présent'], [$novembre->lignes[0][1], $novembre->lignes[0][2], $novembre->lignes[0][4], $novembre->lignes[0][5]]);
        $this->assertSame(['BROU Ines', 'Transféré le 15/11/2026'], [$novembre->lignes[1][1], $novembre->lignes[1][5]]);
        $this->assertCount(2, $novembre->lignes, 'Les non affectés n’y figurent pas.');

        $this->assertCount(1, $this->rapports->etatAffectes($this->annee, '2026-12')->lignes, 'Parti en novembre : absent de l’état de décembre.');
        $this->assertSame('1 h', $this->rapports->etatAffectes($this->annee, '2026-10')->lignes[0][4]);
    }

    public function test_exporteur_generique_et_ecran(): void
    {
        $this->eleve(['nom' => 'Adou', 'prenoms' => 'Marc']);
        $export = app(ExporteurGenerique::class)->exporter([$this->rapports->etatAffectes($this->annee, '2026-11')], 'excel', $this->entite);
        $fichier = tempnam(sys_get_temp_dir(), 'min').'.xlsx';
        file_put_contents($fichier, $export['contenu']);
        $feuille = IOFactory::load($fichier)->getActiveSheet()->toArray();
        @unlink($fichier);
        $this->assertSame('Matricule national', $feuille[0][0]);
        $this->assertSame('ADOU Marc', $feuille[1][1]);
        $this->assertStringStartsWith('%PDF', app(ExporteurGenerique::class)->exporter($this->rapports->statistiques($this->annee), 'pdf', $this->entite)['contenu']);

        $enseignant = $this->creerUtilisateur($this->entite, 'enseignant', ['doit_changer_mdp' => false]);
        $this->connecter($enseignant, $this->entite);
        $this->get(route('rapports.ministere'))->assertForbidden();
        foreach (['directeur', 'censeur', 'administrateur'] as $role) {
            $compte = $this->creerUtilisateur($this->entite, $role, ['doit_changer_mdp' => false]);
            $this->connecter($compte, $this->entite);
            $this->get(route('rapports.ministere'))->assertOk()->assertSee('Rapports au ministère');
        }
        Livewire::test(Ministere::class)
            ->set('rapport', 'affectes')->set('mois', '2026-11')
            ->assertSee('ADOU Marc')
            ->assertSee('ÉcoleMédia', false)
            ->call('exporter', 'excel')->assertFileDownloaded();
        $this->assertSame('Rapport au ministère', json_decode((string) DB::table('journal_audit')->where('action', 'export')->value('apres'), true)['libelle'] ?? null);
    }
}
