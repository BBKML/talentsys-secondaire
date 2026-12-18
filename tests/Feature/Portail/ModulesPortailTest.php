<?php

namespace Tests\Feature\Portail;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Portail\Services\AccesPortail;
use App\Domaine\Portail\Services\Portail;
use App\Domaine\Portail\Support\MenuPortail;
use App\Domaine\Socle\Services\Modules;
use App\Domaine\VieScolaire\Modeles\MotifAbsence;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * Sprint 2.1 : le portail des familles masque chaque rubrique dont le module est désactivé dans
 * l'établissement de l'enfant, et ses adresses deviennent introuvables. Rien n'est supprimé.
 */
class ModulesPortailTest extends EvaluationsTestCase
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

    private function parent(Inscription $inscription): User
    {
        $responsabilite = Responsabilite::query()->where('eleve_id', $inscription->eleve_id)->firstOrFail();
        $responsabilite->update(['responsable_financier' => true]);
        $compte = app(AccesPortail::class)->ouvrir($responsabilite, $this->secretaire)['compte'];
        $compte->forceFill(['doit_changer_mdp' => false])->save();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);

        return $compte->fresh();
    }

    /** @param  list<string>  $modules  dans un ordre qui respecte les dépendances */
    private function basculer(array $modules, bool $actif): void
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        foreach ($modules as $module) {
            $this->modules->basculer($module, $actif, $this->super, $this->entite->id);
        }
        $this->modules->oublier();
    }

    /** @return list<string> */
    private function rubriques(User $parent): array
    {
        $enfants = app(Portail::class)->enfants($parent);

        return array_column(MenuPortail::pour($enfants, $enfants[0]['eleve']->id, 'dossier')['entrees'], 'cle');
    }

    private const A_DESACTIVER = ['paie', 'caisse', 'clubs', 'stock', 'frais', 'notes', 'absences', 'discipline', 'cahier-textes', 'enseignants', 'emplois-du-temps', 'reunions', 'bibliotheque'];

    public function test_le_portail_ouvre_le_guide_des_familles_en_pdf(): void
    {
        $parent = $this->parent($this->eleves[0]);
        $this->connecter($parent, $this->entite);
        $this->get(route('portail'))->assertOk()->assertSee(route('portail.guide'), false);
        $reponse = $this->get(route('portail.guide'))->assertOk();
        $this->assertSame('application/pdf', $reponse->headers->get('Content-Type'));
        $this->assertStringContainsString('Guide-Parent.pdf', (string) $reponse->headers->get('Content-Disposition'));
    }

    public function test_rubriques_masquees_puis_rendues_a_la_reactivation(): void
    {
        $inscription = $this->eleves[0];
        $parent = $this->parent($inscription);
        $eleve = $inscription->eleve_id;

        // Tout est actif : toutes les rubriques, la bibliothèque et les cases de l'accueil.
        $this->assertSame(['tableau', 'notes', 'cours', 'vie-scolaire', 'paiements', 'clubs', 'dossier', 'calendrier', 'contacts', 'bibliotheque'], $this->rubriques($parent));
        $this->connecter($parent, $this->entite);
        $this->get(route('portail'))->assertOk()
            ->assertSee('Dernières notes')->assertSee('Absences (30 derniers jours)')->assertSee('Bulletins disponibles')
            ->assertSee('Reste à payer')->assertSee('Ce jour')->assertSee('Devoirs pour');
        $this->get(route('portail.enfant', ['eleve' => $eleve, 'rubrique' => 'vie-scolaire']))->assertOk()->assertSee('Assiduité');
        $this->get(route('portail.bibliotheque'))->assertOk();
        Auth::logout();

        $this->basculer(self::A_DESACTIVER, false);

        // Seules restent les rubriques sans module (vie scolaire pour le carnet, dossier, calendrier, contacts).
        $this->assertSame(['tableau', 'vie-scolaire', 'dossier', 'calendrier', 'contacts'], $this->rubriques($parent));

        $this->connecter($parent, $this->entite);
        $this->get(route('portail'))->assertOk()
            ->assertDontSee('Dernières notes')->assertDontSee('Absences (30 derniers jours)')->assertDontSee('Bulletins disponibles')
            ->assertDontSee('Reste à payer')->assertDontSee('Ce jour')->assertDontSee('Devoirs pour');
        // Une rubrique masquée demandée par son adresse : la première rubrique visible s'affiche.
        $this->get(route('portail.enfant', ['eleve' => $eleve, 'rubrique' => 'notes']))->assertOk()
            ->assertSee('Vie scolaire')->assertDontSee('Assiduité')->assertDontSee('Moyennes');
        $this->get(route('portail.enfant', ['eleve' => $eleve, 'rubrique' => 'paiements']))->assertOk()->assertDontSee('Total dû');
        // Les adresses des modules désactivés sont introuvables.
        $motif = MotifAbsence::query()->where('libelle', 'Maladie')->firstOrFail();
        $this->post(route('portail.justifier', $eleve), ['date' => now()->toDateString(), 'motif' => $motif->id])->assertNotFound();
        $this->post(route('portail.clubs.demander', ['eleve' => $eleve, 'club' => 1]))->assertNotFound();
        $this->get(route('portail.bibliotheque'))->assertNotFound();
        Auth::logout();

        // Réactivation : tout revient, rien n'a été supprimé.
        $this->basculer(array_reverse(self::A_DESACTIVER), true);
        $this->assertSame(['tableau', 'notes', 'cours', 'vie-scolaire', 'paiements', 'clubs', 'dossier', 'calendrier', 'contacts', 'bibliotheque'], $this->rubriques($parent));
        $this->connecter($parent, $this->entite);
        $this->get(route('portail'))->assertOk()->assertSee('Dernières notes')->assertSee('Reste à payer');
    }

    public function test_frais_actifs_sans_caisse_le_solde_reste_sans_recus(): void
    {
        $parent = $this->parent($this->eleves[0]);
        $this->basculer(['paie', 'caisse'], false);

        $this->assertContains('paiements', $this->rubriques($parent));
        $detail = app(Portail::class)->detail(app(Portail::class)->enfants($parent)[0]);
        $this->assertNotNull($detail['finances'], 'Le solde dépend des frais.');
        $this->assertTrue($detail['recus']->isEmpty(), 'Les reçus dépendent de la caisse.');
    }

    public function test_portail_desactive_n_affiche_aucun_enfant(): void
    {
        $inscription = $this->eleves[0];
        $parent = $this->parent($inscription);
        $this->basculer(['portail'], false); // l'E-learning, qui en dépend, est désactivé par défaut

        $this->assertSame([], app(Portail::class)->enfants($parent));
        $this->connecter($parent, $this->entite);
        $this->get(route('portail'))->assertOk()->assertSee('n’a pas ouvert le portail', false);
        $this->get(route('portail.enfant', ['eleve' => $inscription->eleve_id]))->assertNotFound();
    }
}
