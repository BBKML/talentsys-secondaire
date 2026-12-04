<?php

namespace Tests\Feature\Socle;

use App\Domaine\Socle\Enums\TypePeriode;
use App\Domaine\Socle\Modeles\Periode;
use App\Domaine\Socle\Services\AnneesScolaires;
use App\Domaine\Socle\Services\EntiteCourante;
use Carbon\CarbonImmutable;
use LogicException;
use Tests\FeatureTestCase;

/** CA-SOC-04 : un compte ne voit jamais les données d'une entité qui ne lui est pas rattachée. */
class CloisonnementTest extends FeatureTestCase
{
    public function test_chaque_entite_ne_voit_que_ses_periodes(): void
    {
        $college = $this->creerEntite(['nom' => 'Collège']);
        $lycee = $this->creerEntite(['nom' => 'Lycée']);
        app(AnneesScolaires::class)->creer('2026-2027', CarbonImmutable::create(2026, 9, 1), CarbonImmutable::create(2027, 7, 31), TypePeriode::Trimestre);

        $courante = app(EntiteCourante::class);

        $courante->definir([$college->id]);
        $this->assertSame([$college->id], Periode::query()->pluck('entite_id')->unique()->values()->all());
        $this->assertCount(3, Periode::query()->get());

        $courante->definir([$lycee->id]);
        $this->assertSame([$lycee->id], Periode::query()->pluck('entite_id')->unique()->values()->all());

        $periodeDuCollege = Periode::query()->withoutGlobalScopes()->where('entite_id', $college->id)->first();
        $this->assertNull(Periode::query()->find($periodeDuCollege->id), 'une période du collège est introuvable depuis le lycée');
    }

    public function test_entite_non_definie_aucune_donnee_visible(): void
    {
        $entite = $this->creerEntite();
        app(AnneesScolaires::class)->creer('2026-2027', CarbonImmutable::create(2026, 9, 1), CarbonImmutable::create(2027, 7, 31), TypePeriode::Trimestre);

        $this->assertSame(0, Periode::query()->count(), 'sans entité active, rien ne remonte');
        $this->assertSame(3, app(EntiteCourante::class)->sansCloisonnement(fn () => Periode::query()->count()));
        $this->assertSame(3, Periode::query()->withoutGlobalScopes()->where('entite_id', $entite->id)->count());
    }

    public function test_ecriture_refusee_dans_une_entite_non_active(): void
    {
        $college = $this->creerEntite();
        $lycee = $this->creerEntite();
        $annee = app(AnneesScolaires::class)->creer('2026-2027', CarbonImmutable::create(2026, 9, 1), CarbonImmutable::create(2027, 7, 31), TypePeriode::Semestre);
        app(EntiteCourante::class)->definir([$college->id]);

        $this->expectException(LogicException::class);

        Periode::query()->create([
            'entite_id' => $lycee->id, 'annee_scolaire_id' => $annee->id, 'type' => TypePeriode::Trimestre,
            'ordre' => 9, 'libelle' => 'Intrusion', 'date_debut' => '2026-09-01', 'date_fin' => '2026-09-30',
        ]);
    }

    public function test_page_des_periodes_n_affiche_que_l_entite_active(): void
    {
        $college = $this->creerEntite(['nom' => 'Collège Moderne']);
        $lycee = $this->creerEntite(['nom' => 'Lycée Classique']);
        $annee = app(AnneesScolaires::class)->creer('2026-2027', CarbonImmutable::create(2026, 9, 1), CarbonImmutable::create(2027, 7, 31), TypePeriode::Trimestre);
        $admin = $this->creerUtilisateur($college, 'administrateur');

        $idsLycee = Periode::query()->withoutGlobalScopes()->where('entite_id', $lycee->id)->pluck('id')->all();

        $reponse = $this->connecter($admin, $college)->get(route('parametres.annees'))->assertOk();

        foreach ($idsLycee as $id) {
            $reponse->assertDontSee('id="debut-'.$id.'"', false);
        }
        $this->assertSame(2026, $annee->date_debut->year);
    }
}
