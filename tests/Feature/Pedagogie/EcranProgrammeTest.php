<?php

namespace Tests\Feature\Pedagogie;

use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Cycle;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Option;
use App\Domaine\Pedagogie\Modeles\Programme as LigneProgramme;
use App\Domaine\Pedagogie\Modeles\Serie;
use App\Domaine\Pedagogie\Services\Classes;
use App\Domaine\Pedagogie\Services\Programmes;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Livewire\Classes\ListeClasses;
use App\Livewire\Classes\Programme;
use Livewire\Livewire;
use Tests\FeatureTestCase;

/** Écran Programme (STR-05) et reprise depuis l'écran Classes (CA-STR-04). */
class EcranProgrammeTest extends FeatureTestCase
{
    private Entite $entite;

    protected function setUp(): void
    {
        parent::setUp();
        $this->chargerReferentiels();
        $this->entite = $this->creerEntite();
    }

    private function colonne(string $niveau, ?string $serie = null): string
    {
        return Niveau::query()->where('code', $niveau)->value('id').'-'.($serie ? Serie::query()->where('code', $serie)->value('id') : 0);
    }

    private function matiere(string $code): int
    {
        return (int) Matiere::query()->where('code', $code)->value('id');
    }

    public function test_saisir_le_programme_dans_la_grille(): void
    {
        $annee = $this->creerAnnee();
        $this->connecter($this->creerUtilisateur($this->entite, 'censeur'), $this->entite);

        $this->get(route('classes.programme'))->assertOk()->assertSee('Premier cycle')->assertSee('Total des coefficients');

        $ecran = Livewire::test(Programme::class)
            ->call('enregistrerCellule', $this->matiere('FR'), $this->colonne('6e'), '4')
            ->call('enregistrerCellule', $this->matiere('MATH'), $this->colonne('6e'), '3,5')
            ->assertSet('erreurs', [])
            ->assertSeeHtml('value="3,5"');

        $this->assertSame(['4.00', '3.50'], LigneProgramme::query()->orderBy('matiere_id')->pluck('coefficient')->sort()->values()->reverse()->values()->all());

        // Saisie invalide : refus signalé dans la cellule, rien n'est enregistré.
        $ecran->call('enregistrerCellule', $this->matiere('SVT'), $this->colonne('6e'), '25')
            ->assertSet('erreurs', fn ($erreurs) => isset($erreurs[$this->matiere('SVT').':'.$this->colonne('6e')]))
            ->assertSee('au plus égal à 20');
        $this->assertSame(2, LigneProgramme::query()->count());

        // Heures : seulement pour une matière suivie.
        $ecran->set('mode', 'heures')
            ->call('enregistrerCellule', $this->matiere('FR'), $this->colonne('6e'), '5')
            ->call('enregistrerCellule', $this->matiere('PC'), $this->colonne('6e'), '2')
            ->assertSee("Indiquez d'abord le coefficient");
        $this->assertSame('5.0', LigneProgramme::query()->where('matiere_id', $this->matiere('FR'))->value('volume_horaire'));

        // Second cycle : une colonne par série.
        $ecran->set('mode', 'coefficients')->set('cycle', Cycle::query()->where('code', 'C2')->value('id'))
            ->assertSee('Tle D')->assertSee('2nde C')->assertDontSee('Premier cycle des');
        $this->assertSame($annee->id, LigneProgramme::query()->value('annee_scolaire_id'));
    }

    public function test_rattacher_une_option_et_copier_une_colonne(): void
    {
        $this->creerAnnee();
        $this->connecter($this->creerUtilisateur($this->entite, 'administrateur'), $this->entite);
        $lv2 = Option::query()->where('code', 'LV2-ALL')->firstOrFail();

        $ecran = Livewire::test(Programme::class)
            ->call('enregistrerCellule', $this->matiere('ALL'), $this->colonne('4e'), '2')
            ->call('enregistrerCellule', $this->matiere('FR'), $this->colonne('4e'), '4')
            ->set('mode', 'options')
            ->call('choisirOption', $this->matiere('ALL'), (string) $lv2->id)
            ->assertSee('Élèves concernés');
        $this->assertSame($lv2->id, LigneProgramme::query()->where('matiere_id', $this->matiere('ALL'))->value('option_id'));

        $ecran->call('ouvrirCopie')->set('source', $this->colonne('4e'))->set('cible', $this->colonne('3e'))
            ->call('copier')->assertHasNoErrors()->assertDispatched('notifier')->assertSet('panneauCopie', false);
        $this->assertSame(2, LigneProgramme::query()->where('niveau_id', Niveau::query()->where('code', '3e')->value('id'))->count());

        $ecran->call('ouvrirCopie')->call('copier')->assertHasErrors('copie');
    }

    public function test_consultation_seule_pour_la_secretaire_et_le_directeur(): void
    {
        $this->creerAnnee();

        foreach (['secretaire', 'directeur'] as $role) {
            $this->connecter($this->creerUtilisateur($this->entite, $role), $this->entite);
            $this->get(route('classes.programme'))->assertOk()->assertSeeHtml('disabled')->assertDontSee('Copier une colonne');
            Livewire::test(Programme::class)->call('enregistrerCellule', $this->matiere('FR'), $this->colonne('6e'), '4')->assertForbidden();
        }

        $this->assertSame(0, LigneProgramme::query()->count());
    }

    /** CA-STR-04 depuis l'écran : une année vide propose la reprise de la précédente. */
    public function test_reprendre_la_structure_depuis_l_ecran_classes(): void
    {
        $precedente = $this->creerAnnee('2026-2027');
        app(EntiteCourante::class)->pour($this->entite->id, function () use ($precedente) {
            $sixieme = Niveau::query()->where('code', '6e')->firstOrFail();
            app(Classes::class)->creerGroupe($precedente, $sixieme, null, 3, 50);
            app(Programmes::class)->definirCoefficient($precedente, Matiere::query()->where('code', 'FR')->firstOrFail(), $sixieme, null, '4');
        });
        $rentree = $this->creerAnnee('2027-2028', activer: false);
        $this->connecter($this->creerUtilisateur($this->entite, 'administrateur'), $this->entite);

        Livewire::withQueryParams(['annee' => $rentree->id])->test(ListeClasses::class)
            ->assertSee('Reprendre la structure de 2026-2027')
            ->call('reprendre')
            ->assertDispatched('notifier')
            ->assertSee('6e 3');

        $this->assertSame(3, Classe::query()->where('annee_scolaire_id', $rentree->id)->count());
        $this->assertSame(1, LigneProgramme::query()->where('annee_scolaire_id', $rentree->id)->count());
    }
}
