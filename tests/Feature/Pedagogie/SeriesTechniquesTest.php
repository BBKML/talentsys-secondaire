<?php

namespace Tests\Feature\Pedagogie;

use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Programme;
use App\Domaine\Pedagogie\Modeles\Serie;
use App\Domaine\Pedagogie\Services\ChargeurReferentiels;
use App\Domaine\Pedagogie\Services\Programmes;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Livewire\Classes\Programme as EcranProgramme;
use App\Livewire\Parametres\NiveauxSeries;
use Livewire\Livewire;
use Tests\FeatureTestCase;

/**
 * S3-04 : séries techniques F1 à F4, G1, G2 et série B livrées dans le référentiel, désactivées,
 * sans aucun coefficient (à fournir par l'établissement). Un écran les active ; le censeur
 * saisit lui-même les coefficients. Le chargement reste idempotent.
 */
class SeriesTechniquesTest extends FeatureTestCase
{
    private const NOUVELLES = ['B', 'F1', 'F2', 'F3', 'F4', 'G1', 'G2'];

    private Entite $entite;

    private AnneeScolaire $annee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->chargerReferentiels();
        $this->entite = $this->creerEntite();
        $this->annee = $this->creerAnnee();
    }

    public function test_series_livrees_desactivees_et_sans_coefficient(): void
    {
        $series = Serie::query()->whereIn('code', self::NOUVELLES)->with('niveaux')->orderBy('code')->get()->keyBy('code');
        $this->assertSame(self::NOUVELLES, $series->keys()->all());
        $this->assertTrue($series->every(fn (Serie $s) => ! $s->actif), 'Désactivées par défaut.');
        $this->assertSame('Construction mécanique', $series['F1']->libelle);
        $this->assertSame('technique', $series['G2']->type->value);
        $this->assertSame('generale', $series['B']->type->value);
        $this->assertSame(['2nde', '1ère', 'Tle'], $series['F3']->niveaux->sortBy('ordre')->pluck('code')->values()->all());
        $this->assertSame(0, Programme::query()->whereIn('serie_id', $series->pluck('id'))->count(), 'Aucun coefficient inventé.');
        $this->assertFalse(app(Programmes::class)->colonnes($this->annee)->contains(fn (array $c) => $c['serie']?->code === 'F1'), 'Pas de colonne tant que la série n’est pas proposée.');
    }

    public function test_le_chargement_reste_idempotent_et_garde_le_choix_de_l_etablissement(): void
    {
        Serie::query()->where('code', 'F1')->update(['actif' => true]);
        $ajouts = app(ChargeurReferentiels::class)->charger();

        $this->assertSame(0, $ajouts['series']);
        $this->assertSame(1, Serie::query()->where('code', 'F1')->count());
        $this->assertTrue((bool) Serie::query()->where('code', 'F1')->value('actif'), 'Un nouveau chargement ne désactive pas une série proposée.');
        $this->assertFalse((bool) Serie::query()->where('code', 'F2')->value('actif'));
    }

    public function test_l_ecran_active_la_serie_puis_le_censeur_saisit_les_coefficients(): void
    {
        $administrateur = $this->creerUtilisateur($this->entite, 'administrateur', ['doit_changer_mdp' => false]);
        $censeur = $this->creerUtilisateur($this->entite, 'censeur', ['doit_changer_mdp' => false]);
        $f1 = Serie::query()->where('code', 'F1')->firstOrFail();

        $this->connecter($administrateur, $this->entite);
        Livewire::test(NiveauxSeries::class)
            ->assertSee('F1')->assertSee('Construction mécanique')
            ->call('basculerSerie', $f1->id)
            ->assertHasNoErrors();
        $this->assertTrue($f1->refresh()->actif);

        $seconde = Niveau::query()->where('code', '2nde')->firstOrFail();
        $this->assertTrue(app(Programmes::class)->colonnes($this->annee)->contains(fn (array $c) => $c['serie']?->id === $f1->id && $c['niveau']->id === $seconde->id));

        $this->connecter($censeur, $this->entite);
        $maths = Matiere::query()->where('code', 'MATH')->firstOrFail();
        Livewire::test(EcranProgramme::class)
            ->call('enregistrerCellule', $maths->id, $seconde->id.'-'.$f1->id, '4')
            ->assertSet('erreurs', []);
        $this->assertSame('4.00', (string) Programme::query()->where('serie_id', $f1->id)->where('niveau_id', $seconde->id)->where('matiere_id', $maths->id)->value('coefficient'));

        // Retirée de nouveau : elle redevient archivée.
        $this->connecter($administrateur, $this->entite);
        Livewire::test(NiveauxSeries::class)->call('basculerSerie', $f1->id);
        $this->assertFalse($f1->refresh()->actif);
    }
}
