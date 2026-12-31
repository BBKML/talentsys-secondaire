<?php

namespace Tests\Feature\Socle;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Support\Menu;
use App\Domaine\Gestion\Services\Paie;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\Entites;
use App\Domaine\Socle\Services\Modules;
use App\Domaine\Socle\Services\Parametres;
use App\Domaine\VieScolaire\Modeles\Absence;
use App\Domaine\VieScolaire\Modeles\PassageInfirmerie;
use App\Domaine\VieScolaire\Services\Appels;
use App\Domaine\VieScolaire\Services\Infirmerie;
use App\Livewire\Parametres\Modules as EcranModules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Eleves\ElevesTestCase;

/**
 * S2-10 : modules activables par établissement. Menu filtré, adresse refusée avec une page
 * simple, dépendance bloquante, données conservées puis retrouvées à la réactivation,
 * tâche planifiée ignorée, préréglage « Démarrage pilote » à la création seulement.
 */
class ModulesTest extends ElevesTestCase
{
    private User $super;

    private Modules $modules;

    protected function setUp(): void
    {
        parent::setUp();
        $this->super = $this->creerUtilisateur($this->entite, 'super_administrateur', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $this->modules = app(Modules::class);
    }

    /** @return list<string> */
    private function menu(): array
    {
        return array_column(Menu::pour($this->super->fresh()), 'cle');
    }

    /**
     * Demandes du 18/12/2026 : l'E-learning et le forum sont « sur demande », désactivés tant qu'on ne les
     * a pas activés ; de même les jeux éducatifs (demande du 25/12/2026).
     */
    public function test_tout_est_actif_par_defaut_sauf_l_elearning_et_le_forum(): void
    {
        $this->assertSame(['elearning', 'forum', 'preinscription', 'jeux'], $this->modules->desactives($this->entite->id), 'Établissements existants : rien ne change, l’E-learning, le forum et les jeux attendent le choix du super administrateur.');
        $this->assertTrue($this->super->can('infirmerie.voir'));
        $this->assertFalse($this->super->can('elearning.suivre'));
        $this->assertFalse($this->super->can('forum.moderer'));
        $this->assertTrue($this->super->can('elearning.activer'), 'Le droit de l’activer reste hors du module.');
        $this->assertTrue($this->super->can('forum.activer'), 'Le droit de l’activer reste hors du module.');
    }

    public function test_menu_filtre_et_route_refusee(): void
    {
        $this->connecter($this->super, $this->entite);
        $this->assertContains('infirmerie', $this->menu());
        $this->assertContains('bibliotheque', $this->menu());

        $this->modules->basculer('infirmerie', false, $this->super, $this->entite->id);
        $this->modules->basculer('bibliotheque', false, $this->super, $this->entite->id);

        $this->assertNotContains('infirmerie', $this->menu());
        $this->assertNotContains('bibliotheque', $this->menu(), 'Entrée sans droit propre : masquée par sa route.');
        $this->assertFalse($this->super->can('infirmerie.voir'), 'Même le super administrateur perd les droits du module.');
        $this->assertTrue($this->super->can('eleves.voir'));

        $this->get(route('infirmerie'))->assertForbidden()->assertSee('Ce module n’est pas activé pour votre établissement')->assertSee('Infirmerie');
        $this->get(route('bibliotheque'))->assertForbidden()->assertSee('Bibliothèque');
        $this->get(route('eleves'))->assertOk();
    }

    public function test_dependances_bloquantes(): void
    {
        $refus = function (callable $action, string $attendu): void {
            try {
                $action();
                $this->fail('Refus attendu : '.$attendu);
            } catch (RegleMetierException $erreur) {
                $this->assertStringContainsString($attendu, $erreur->getMessage());
            }
        };
        $refus(fn () => $this->modules->basculer('frais', false, $this->super, $this->entite->id), '« Caisse, impayés et dépenses »');
        $refus(fn () => $this->modules->basculer('eleves', false, $this->super, $this->entite->id), 'ne se désactive pas');

        // Dans l'ordre : paie, puis caisse, puis frais.
        foreach (['paie', 'caisse', 'clubs', 'stock', 'frais'] as $module) {
            $this->modules->basculer($module, false, $this->super, $this->entite->id);
        }
        $refus(fn () => $this->modules->basculer('caisse', true, $this->super, $this->entite->id), 'Activez d’abord');

        $secretaire = $this->secretaire;
        $refus(fn () => $this->modules->basculer('frais', true, $secretaire, $this->entite->id), 'directeur');
    }

    /**
     * Sprint 2.1 : dépendances retirées faute de code qui les impose (clubs et stock → frais,
     * cahier de textes → emplois du temps, paie → heures des enseignants). Restent : caisse → frais,
     * paie → caisse, heures des enseignants → emplois du temps. Depuis le 17/12/2026 : e-learning → portail
     * (les élèves suivent les cours et font les exercices sur le portail) ; depuis le 25/12/2026 : jeux → portail.
     */
    public function test_seules_restent_les_dependances_imposees_par_le_code(): void
    {
        $this->assertSame(
            ['caisse' => ['frais'], 'enseignants' => ['emplois-du-temps'], 'paie' => ['caisse'], 'elearning' => ['portail'], 'jeux' => ['portail']],
            array_filter(array_map(fn (array $d) => $d['dependances'], $this->modules->definitions())),
        );

        // Frais désactivé dès que la paie et la caisse le sont : clubs et stock restent actifs.
        foreach (['paie', 'caisse', 'frais'] as $module) {
            $this->modules->basculer($module, false, $this->super, $this->entite->id);
        }
        $this->assertTrue($this->modules->actif('clubs', $this->entite->id));
        $this->assertTrue($this->modules->actif('stock', $this->entite->id));

        // Emplois du temps désactivé après les heures des enseignants : le cahier de textes reste actif.
        $this->modules->basculer('enseignants', false, $this->super, $this->entite->id);
        $this->modules->basculer('emplois-du-temps', false, $this->super, $this->entite->id);
        $this->assertTrue($this->modules->actif('cahier-textes', $this->entite->id));
        $this->assertFalse($this->modules->permissionBloquee('cahier-textes.remplir', $this->entite->id));
    }

    /** Sprint 2.1 : l'appel par demi-journée n'a pas besoin de l'emploi du temps. */
    public function test_absences_sans_emploi_du_temps_avec_l_appel_par_demi_journee(): void
    {
        $this->modules->basculer('enseignants', false, $this->super, $this->entite->id);
        $this->modules->basculer('emplois-du-temps', false, $this->super, $this->entite->id);
        $this->assertSame('demi_journee', app(Appels::class)->mode($this->entite->id));
        // Un samedi ou un dimanche, l'appel du vendredi précédent ne listerait pas une élève inscrite
        // le jour même : on se place un jour de classe.
        if (CarbonImmutable::today()->isWeekend()) {
            $this->travelTo(CarbonImmutable::today()->previous(CarbonImmutable::FRIDAY)->setTime(9, 0));
        }

        $aya = $this->inscrire();
        $surveillant = $this->creerUtilisateur($this->entite, 'surveillant', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $jour = CarbonImmutable::today()->isWeekend() ? CarbonImmutable::today()->previous(CarbonImmutable::FRIDAY) : CarbonImmutable::today();
        $appels = app(Appels::class);
        $appel = $appels->ouvrir($aya->classe, $jour, 'matin', $surveillant);
        $appels->valider($appel, [$aya->id => ['statut' => 'absent']], $surveillant);

        $this->assertSame(1, Absence::query()->where('inscription_id', $aya->id)->count());
    }

    /** Sprint 2.1 : sans emploi du temps, la paie des vacataires le dit au lieu de préparer des fiches vides. */
    public function test_vacations_refusees_sans_emploi_du_temps(): void
    {
        $this->modules->basculer('enseignants', false, $this->super, $this->entite->id);
        $this->modules->basculer('emplois-du-temps', false, $this->super, $this->entite->id);
        $this->connecter($this->super, $this->entite);

        try {
            app(Paie::class)->preparerVacations(CarbonImmutable::today()->format('Y-m'), $this->super);
            $this->fail('Refus attendu.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('« Emplois du temps »', $erreur->getMessage());
        }
    }

    public function test_donnees_conservees_puis_retrouvees(): void
    {
        $aya = $this->inscrire();
        $infirmier = $this->creerUtilisateur($this->entite, 'infirmier', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        app(Infirmerie::class)->enregistrerPassage($aya, 'Maux de tête', 'Repos', 'retour_classe', $infirmier);

        $this->modules->basculer('infirmerie', false, $this->super, $this->entite->id);
        $this->assertSame(1, PassageInfirmerie::query()->count(), 'Aucune donnée supprimée.');
        try {
            app(Infirmerie::class)->enregistrerPassage($aya, 'Fièvre', null, 'retour_classe', $infirmier->fresh());
            $this->fail('Module désactivé : plus de nouveau passage.');
        } catch (RegleMetierException) {
        }

        $this->modules->basculer('infirmerie', true, $this->super, $this->entite->id);
        $this->connecter($this->super, $this->entite);
        $this->get(route('infirmerie'))->assertOk();
        $this->assertSame(1, PassageInfirmerie::query()->count());
    }

    public function test_tache_planifiee_ignoree(): void
    {
        app(Parametres::class)->definir('vie_scolaire.avis_absence', 'recapitulatif', $this->entite->id);
        app(Parametres::class)->definir('vie_scolaire.heure_recapitulatif', '00:00', $this->entite->id);

        $absencesLues = function (): bool {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->artisan('talensys:absences-recapitulatif')->assertSuccessful();
            $lues = collect(DB::getQueryLog())->contains(fn (array $q) => str_contains($q['query'], 'from `absences`'));
            DB::disableQueryLog();

            return $lues;
        };

        $this->modules->basculer('absences', false, $this->super, $this->entite->id);
        $this->assertFalse($absencesLues(), 'Module désactivé : le récapitulatif ne tourne pas pour cet établissement.');

        $this->modules->basculer('absences', true, $this->super, $this->entite->id);
        $this->assertTrue($absencesLues(), 'Module actif : le récapitulatif reprend.');
    }

    public function test_ecran_modules_et_demarrage_pilote(): void
    {
        $this->connecter($this->super, $this->entite);
        Livewire::test(EcranModules::class)
            ->assertSee('Clubs et activités')
            ->assertSee('A besoin de : Frais scolaires')
            ->call('basculer', 'frais', false)
            ->assertDispatched('notifier', ton: 'erreur')
            ->call('basculer', 'coges', false)
            ->assertDispatched('notifier');
        $this->assertFalse($this->modules->actif('coges', $this->entite->id));

        // Préréglage à la création seulement.
        $pilote = app(Entites::class)->creer(['code' => 'PIL', 'nom' => 'Collège pilote', 'type' => 'college'], demarragePilote: true);
        $this->assertEqualsCanonicalizing(
            ['discipline', 'infirmerie', 'emplois-du-temps', 'cahier-textes', 'enseignants', 'portail', 'coges', 'reunions', 'clubs', 'stock', 'paie', 'bibliotheque', 'elearning', 'forum', 'preinscription', 'jeux'],
            $this->modules->desactives($pilote->id),
        );
        foreach (['eleves', 'frais', 'caisse', 'notes', 'absences'] as $module) {
            $this->assertTrue($this->modules->actif($module, $pilote->id));
        }
        // Sprint 2.1 : sans emploi du temps, l'appel se fait par demi-journée.
        $this->assertSame('demi_journee', app(Parametres::class)->valeur('vie_scolaire.mode_appel', $pilote->id));
        $this->assertEqualsCanonicalizing(['coges', 'elearning', 'forum', 'jeux', 'preinscription'], $this->modules->desactives($this->entite->id), 'L’établissement existant ne change pas.');
    }
}
