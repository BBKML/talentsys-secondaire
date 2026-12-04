<?php

namespace Tests\Feature\Socle;

use App\Domaine\Socle\Enums\EtatAnnee;
use App\Domaine\Socle\Enums\TypePeriode;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Periode;
use App\Domaine\Socle\Services\AnneesScolaires;
use App\Domaine\Socle\Services\EntiteCourante;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\FeatureTestCase;

class AnneesScolairesTest extends FeatureTestCase
{
    private AnneesScolaires $annees;

    protected function setUp(): void
    {
        parent::setUp();
        $this->annees = app(AnneesScolaires::class);
    }

    private function creer(string $libelle = '2026-2027', TypePeriode $type = TypePeriode::Trimestre): AnneeScolaire
    {
        [$debut] = explode('-', $libelle);

        return $this->annees->creer($libelle, CarbonImmutable::create((int) $debut, 9, 1), CarbonImmutable::create((int) $debut + 1, 7, 31), $type);
    }

    public function test_trois_trimestres_contigus_proposes(): void
    {
        $entite = $this->creerEntite();
        $annee = $this->creer();
        app(EntiteCourante::class)->definir([$entite->id]);

        $periodes = Periode::query()->where('annee_scolaire_id', $annee->id)->orderBy('ordre')->get();

        $this->assertSame(['1er trimestre', '2e trimestre', '3e trimestre'], $periodes->pluck('libelle')->all());
        $this->assertTrue($periodes[0]->date_debut->equalTo($annee->date_debut));
        $this->assertTrue($periodes[2]->date_fin->equalTo($annee->date_fin));
        $this->assertTrue($periodes[1]->date_debut->equalTo($periodes[0]->date_fin->addDay()), 'pas de trou entre deux trimestres');
        $this->assertSame(EtatAnnee::Preparation, $annee->etat);
    }

    public function test_libelle_mal_forme_refuse(): void
    {
        $this->expectException(RegleMetierException::class);
        $this->expectExceptionMessage('2026-2027');

        $this->annees->creer('2026-2028', CarbonImmutable::create(2026, 9, 1), CarbonImmutable::create(2027, 7, 31), TypePeriode::Trimestre);
    }

    public function test_une_seule_annee_active_garantie_par_le_service_et_la_base(): void
    {
        $this->creerEntite();
        $premiere = $this->creer('2026-2027');
        $seconde = $this->creer('2027-2028');
        $this->annees->activer($premiere);

        try {
            $this->annees->activer($seconde);
            $this->fail('La seconde activation aurait dû être refusée.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('2026-2027 est encore active', $erreur->getMessage());
        }

        $this->expectException(QueryException::class);
        DB::table('annees_scolaires')->where('id', $seconde->id)->update(['active_unique' => 1]);
    }

    public function test_annee_cloturee_en_lecture_seule_puis_rouverte_avec_motif(): void
    {
        $entite = $this->creerEntite();
        $admin = $this->creerUtilisateur($entite, 'administrateur');
        $annee = $this->creer();
        $this->annees->activer($annee);
        $this->annees->cloturer($annee->refresh(), $admin);
        app(EntiteCourante::class)->definir([$entite->id]);

        $periode = Periode::query()->where('annee_scolaire_id', $annee->id)->first();
        try {
            $periode->update(['poids' => 2]);
            $this->fail('Une période d’une année clôturée ne doit pas être modifiable.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('clôturée', $erreur->getMessage());
        }

        try {
            $this->annees->rouvrir($annee->refresh(), 'Erreur');
            $this->fail('Un motif trop court doit être refusé.');
        } catch (RegleMetierException) {
        }

        $this->actingAs($admin);
        $this->annees->rouvrir($annee->refresh(), 'Correction des moyennes du 3e trimestre demandée par le censeur');

        $this->assertSame(EtatAnnee::Active, $annee->refresh()->etat);
        $this->assertDatabaseHas('journal_audit', [
            'sujet_type' => 'annee_scolaire', 'sujet_id' => $annee->id, 'action' => 'reouverture', 'user_id' => $admin->id,
            'motif' => 'Correction des moyennes du 3e trimestre demandée par le censeur',
        ]);
    }

    public function test_modification_groupee_des_periodes(): void
    {
        $entite = $this->creerEntite();
        $annee = $this->creer();
        app(EntiteCourante::class)->definir([$entite->id]);
        $periodes = Periode::query()->where('annee_scolaire_id', $annee->id)->orderBy('ordre')->get();

        $valeurs = [
            $periodes[0]->id => ['debut' => '2026-09-01', 'fin' => '2026-12-18', 'poids' => '1'],
            $periodes[1]->id => ['debut' => '2027-01-04', 'fin' => '2027-03-26', 'poids' => '1'],
            $periodes[2]->id => ['debut' => '2027-04-06', 'fin' => '2027-07-31', 'poids' => '2'],
        ];
        $this->annees->modifierPeriodes($annee, $valeurs);
        $this->assertSame('2026-12-18', $periodes[0]->refresh()->date_fin->format('Y-m-d'));
        $this->assertSame('2.00', (string) $periodes[2]->refresh()->poids);

        // Chevauchement : le 2e trimestre commence avant la fin du 1er.
        $valeurs[$periodes[1]->id]['debut'] = '2026-12-10';
        $this->expectException(RegleMetierException::class);
        $this->expectExceptionMessage('après la fin de la période précédente');
        $this->annees->modifierPeriodes($annee, $valeurs);
    }
}
