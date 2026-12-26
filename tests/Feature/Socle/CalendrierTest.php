<?php

namespace Tests\Feature\Socle;

use App\Domaine\CahierTextes\Services\CahierTextes;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\EmploisDuTemps\Modeles\Creneau;
use App\Domaine\EmploisDuTemps\Services\EmploisDuTemps;
use App\Domaine\Enseignants\Services\HeuresEnseignants;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\JourCalendrier;
use App\Domaine\Socle\Services\Calendrier;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\VieScolaire\Modeles\Absence;
use App\Domaine\VieScolaire\Modeles\Appel;
use App\Domaine\VieScolaire\Services\AssiduiteJour;
use App\Livewire\Socle\Calendrier as EcranCalendrier;
use App\Livewire\VieScolaire\FaireAppel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * SOC-15, RG-SOC-07, CA-SOC-07 (v1.1) : congés et jours fériés de l'année. Emploi du temps de
 * septembre 2026 : Mme Kouassi a maths (07:30) et espagnol (09:20) en 6e 1 le lundi ; M. Bamba,
 * maths en 6e 2 le mardi à 07:30. Lundi 28 septembre : lendemain du Maouloud (exemple).
 */
class CalendrierTest extends EvaluationsTestCase
{
    private Calendrier $calendrier;

    private User $directeur;

    protected function setUp(): void
    {
        parent::setUp();
        $emplois = app(EmploisDuTemps::class);
        $emplois->creneauxHabituels($this->entite->id, $this->censeur);
        $creneaux = Creneau::query()->orderBy('heure_debut')->get();
        $emploi = $emplois->creer(['libelle' => 'Emploi du temps 2026-2027', 'valide_du' => '2026-09-07'], $this->entite->id, $this->censeur);
        foreach ([[$this->sixieme1->id, $this->maths->id, 1, 0], [$this->sixieme1->id, $this->espagnol->id, 1, 2], [$this->sixieme2->id, $this->maths->id, 2, 0]] as [$classe, $matiere, $jour, $creneau]) {
            $emplois->placer($emploi, ['classe_id' => $classe, 'matiere_id' => $matiere, 'jour' => $jour, 'creneau_id' => $creneaux[$creneau]->id], $this->censeur);
        }
        $emplois->publier($emploi, $this->censeur);
        $this->directeur = $this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $this->calendrier = app(Calendrier::class);
    }

    private function ferie(string $date, string $libelle = 'Lendemain du Maouloud', ?User $auteur = null): JourCalendrier
    {
        return $this->calendrier->declarer($this->annee, $this->entite->id, $auteur ?? $this->censeur, JourCalendrier::FERIE, $libelle, CarbonImmutable::parse($date), null, true);
    }

    /** @return list<string> */
    private function nonFaits(string $date): array
    {
        return app(AssiduiteJour::class)->vue($this->annee, CarbonImmutable::parse($date), $this->entite->id)['non_faits'];
    }

    public function test_ca_soc_07_un_ferie_declare_la_veille_au_soir_retire_les_seances_des_appels_non_faits(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-09-27 20:30'));
        $this->ferie('2026-09-28');

        $this->travelTo(CarbonImmutable::parse('2026-09-28 10:00'));
        $this->assertSame([], $this->nonFaits('2026-09-28'));
        // Témoin : le mardi, sans appel, les classes sont signalées.
        $this->travelTo(CarbonImmutable::parse('2026-09-29 10:00'));
        $this->assertContains('6e 1 · matin', $this->nonFaits('2026-09-29'));
    }

    public function test_rg_soc_07_un_ferie_declare_apres_coup_conserve_l_appel_valide_et_ne_cree_aucune_absence(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-09-28 10:00'));
        $appel = Appel::query()->create(['entite_id' => $this->entite->id, 'classe_id' => $this->sixieme1->id, 'date_appel' => '2026-09-28', 'demi_journee' => 'matin',
            'heure_debut' => '07:30:00', 'creneau' => '07:30', 'minutes' => 55, 'matiere_id' => $this->maths->id, 'personnel_id' => $this->kouassi->id,
            'fait_par' => $this->professeur->id, 'valide_le' => '2026-09-28 07:40:00']);
        $absences = Absence::query()->count();
        $this->assertNotSame([], $this->nonFaits('2026-09-28'));

        $this->ferie('2026-09-28', 'Tabaski');

        $this->assertSame([], $this->nonFaits('2026-09-28'));
        $this->assertNotNull($appel->fresh()?->valide_le);
        $this->assertSame($absences, Absence::query()->count());
    }

    public function test_soc_15_un_conge_sur_plusieurs_jours_ne_compte_ni_heures_ni_cahier_de_textes(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-31 18:00'));
        $heures = app(HeuresEnseignants::class);
        $cahier = app(CahierTextes::class);
        // Semaine du 19 octobre : lundi (2 séances) et mardi (1 séance) attendus.
        $this->assertCount(3, $heures->seances($this->entite->id, CarbonImmutable::parse('2026-10-19'), CarbonImmutable::parse('2026-10-25')));
        $this->assertCount(3, $cahier->seancesSansCahier($this->entite->id, CarbonImmutable::parse('2026-10-19'), CarbonImmutable::parse('2026-10-25')));

        $conge = $this->calendrier->declarer($this->annee, $this->entite->id, $this->directeur, JourCalendrier::CONGE, 'Congés de la Toussaint',
            CarbonImmutable::parse('2026-10-19'), CarbonImmutable::parse('2026-10-30'));

        $this->assertSame(12, $conge->nombreDeJours());
        $this->assertSame([], app(HeuresEnseignants::class)->seances($this->entite->id, CarbonImmutable::parse('2026-10-19'), CarbonImmutable::parse('2026-10-30')));
        $this->assertSame([], app(CahierTextes::class)->seancesSansCahier($this->entite->id, CarbonImmutable::parse('2026-10-19'), CarbonImmutable::parse('2026-10-30')));
        $this->assertFalse(app(Calendrier::class)->estTravaille($this->entite->id, CarbonImmutable::parse('2026-10-26')));
        $this->assertTrue(app(Calendrier::class)->estTravaille($this->entite->id, CarbonImmutable::parse('2026-11-02')));
    }

    public function test_soc_15_les_feries_fixes_de_l_annee_sont_precharges_une_seule_fois_pour_tout_le_groupe(): void
    {
        $this->connecter($this->censeur, $this->entite);
        Livewire::test(EcranCalendrier::class)->assertOk()->assertSee('Toussaint')->assertSee('Journée nationale de la paix')->assertDontSee('Fête nationale');
        Livewire::test(EcranCalendrier::class);

        // Année du 7 septembre 2026 au 16 juillet 2027 : 1er et 15 novembre, 25 décembre, 1er janvier, 1er mai.
        $feries = JourCalendrier::query()->whereNull('entite_id')->orderBy('date_debut')->get();
        $this->assertSame(['2026-11-01', '2026-11-15', '2026-12-25', '2027-01-01', '2027-05-01'], $feries->map(fn (JourCalendrier $j) => $j->date_debut->toDateString())->all());
        $this->assertFalse($this->calendrier->estTravaille($this->entite->id, CarbonImmutable::parse('2027-01-01')));
    }

    public function test_soc_15_le_retrait_garde_la_ligne_avec_son_motif_et_rend_le_jour_travaille(): void
    {
        $ferie = $this->ferie('2026-09-28');
        try {
            $this->calendrier->retirer($ferie, $this->censeur, '');
            $this->fail('Le motif est obligatoire.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('motif', $erreur->getMessage());
        }

        $this->calendrier->retirer($ferie, $this->censeur, 'Date annoncée par erreur');

        $this->assertNotNull($ferie->fresh()?->retire_le);
        $this->assertTrue(app(Calendrier::class)->estTravaille($this->entite->id, CarbonImmutable::parse('2026-09-28')));
        $this->assertTrue(DB::table('journal_audit')->where('action', 'retrait')->where('motif', 'Date annoncée par erreur')->exists());

        // Un férié du groupe ne se retire que par le super administrateur.
        $this->calendrier->prechargerFeriesFixes($this->annee, $this->censeur);
        $this->expectException(RegleMetierException::class);
        $this->calendrier->retirer(JourCalendrier::query()->whereNull('entite_id')->firstOrFail(), $this->censeur, 'Essai');
    }

    public function test_soc_15_les_dates_hors_de_l_annee_et_les_doublons_sont_refuses(): void
    {
        $this->ferie('2026-09-28');
        foreach ([[fn () => $this->ferie('2026-09-28', 'Doublon'), 'déjà déclarées'], [fn () => $this->ferie('2027-08-02'), 'sortent de l\'année']] as [$action, $message]) {
            try {
                $action();
                $this->fail("Refus attendu : $message");
            } catch (RegleMetierException $erreur) {
                $this->assertStringContainsString($message, $erreur->getMessage());
            }
        }
    }

    public function test_soc_15_un_conge_d_un_etablissement_ne_ferme_pas_les_autres(): void
    {
        $autre = $this->creerEntite(['nom' => 'Lycée Les Cocotiers']);
        $this->ferie('2026-09-28');

        $this->assertFalse($this->calendrier->estTravaille($this->entite->id, CarbonImmutable::parse('2026-09-28')));
        $this->assertTrue($this->calendrier->estTravaille($autre->id, CarbonImmutable::parse('2026-09-28')));
        app(EntiteCourante::class)->pour($autre->id, fn () => $this->assertSame(0, JourCalendrier::query()->count()));
    }

    public function test_soc_15_droits_le_secretariat_consulte_le_directeur_et_le_censeur_declarent(): void
    {
        $this->connecter($this->secretaire, $this->entite);
        $this->get(route('calendrier'))->assertOk();
        Livewire::test(EcranCalendrier::class)->assertDontSee('Déclarer un jour férié')->call('ouvrir')->assertForbidden();
        try {
            $this->ferie('2026-09-28', auteur: $this->secretaire);
            $this->fail('La secrétaire ne déclare pas de jour férié.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('directeur ou au censeur', $erreur->getMessage());
        }

        $this->connecter($this->professeur, $this->entite);
        $this->get(route('calendrier'))->assertForbidden();

        $this->connecter($this->directeur, $this->entite);
        Livewire::test(EcranCalendrier::class)
            ->call('ouvrir', 'ferie')
            ->set('jour.libelle', 'Lendemain de la Nuit du destin')
            ->set('jour.date_debut', '2027-03-15')
            ->call('declarer')
            ->assertHasNoErrors()
            ->assertSet('panneau', null)
            ->assertDispatched('notifier', message: '« Lendemain de la Nuit du destin » est déclaré : aucun appel ni cours n’est attendu ce jour-là.')
            ->assertSee('Lendemain de la Nuit du destin')
            // Un congé de plusieurs jours parle de « ces jours-là » (D-20).
            ->call('ouvrir', 'conge')->assertSee('Pendant le congé, les séances')
            ->set('jour.libelle', 'Congés de Noël')->set('jour.date_debut', '2026-12-21')->set('jour.date_fin', '2027-01-03')
            ->call('declarer')->assertHasNoErrors()
            ->assertDispatched('notifier', message: '« Congés de Noël » est déclaré : aucun appel ni cours n’est attendu ces jours-là.');
        $this->assertTrue(JourCalendrier::query()->where('libelle', 'Lendemain de la Nuit du destin')->where('entite_id', $this->entite->id)->exists());
    }

    public function test_soc_15_l_appel_un_jour_ferie_affiche_un_avertissement_sans_bloquer(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-09-28 08:00'));
        $this->ferie('2026-09-28', 'Tabaski');
        $this->connecter($this->professeur, $this->entite);

        Livewire::test(FaireAppel::class)->assertSee('Tabaski : aucun appel n’est attendu ce jour.');
    }
}
