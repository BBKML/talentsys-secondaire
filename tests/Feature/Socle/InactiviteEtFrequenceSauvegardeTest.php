<?php

namespace Tests\Feature\Socle;

use App\Domaine\Socle\Sauvegardes\FrequenceSauvegarde;
use App\Domaine\Socle\Services\Parametres;
use App\Livewire\Sauvegardes\ListeSauvegardes;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Livewire\Livewire;
use Tests\FeatureTestCase;

/**
 * Cahier des charges §8 : session de caisse fermée après 30 minutes sans activité (2 h pour les
 * autres comptes) ; sauvegarde quotidienne, ou toutes les 6 heures en option.
 */
class InactiviteEtFrequenceSauvegardeTest extends FeatureTestCase
{
    public function test_un_compte_de_caisse_est_deconnecte_apres_30_minutes_sans_activite(): void
    {
        $entite = $this->creerEntite();
        $caissier = $this->creerUtilisateur($entite, 'caissier', ['doit_changer_mdp' => false]);
        $this->travelTo(now()->setTime(9, 0));

        $this->connecter($caissier, $entite)->get(route('accueil'))->assertOk();
        $this->travel(29)->minutes();
        $this->get(route('accueil'))->assertOk();

        $this->travel(31)->minutes();
        $this->get(route('accueil'))->assertRedirect(route('connexion'))
            ->assertSessionHas('message_connexion', fn (string $m) => str_contains($m, '30 minutes sans activité'));
        $this->assertGuest();
    }

    public function test_les_autres_comptes_gardent_la_duree_generale(): void
    {
        $entite = $this->creerEntite();
        $secretaire = $this->creerUtilisateur($entite, 'secretaire', ['doit_changer_mdp' => false]);
        $this->travelTo(now()->setTime(9, 0));

        $this->connecter($secretaire, $entite)->get(route('accueil'))->assertOk();
        $this->travel(45)->minutes();
        $this->get(route('accueil'))->assertOk();
        $this->assertAuthenticatedAs($secretaire);
    }

    public function test_la_duree_de_caisse_est_un_parametre_et_zero_la_desactive(): void
    {
        $entite = $this->creerEntite();
        $caissier = $this->creerUtilisateur($entite, 'caissier', ['doit_changer_mdp' => false]);
        app(Parametres::class)->definir('securite.inactivite_caisse_minutes', 0);
        $this->travelTo(now()->setTime(9, 0));

        $this->connecter($caissier, $entite)->get(route('accueil'))->assertOk();
        $this->travel(50)->minutes();
        $this->get(route('accueil'))->assertOk();
    }

    public function test_l_administrateur_choisit_une_sauvegarde_toutes_les_6_heures(): void
    {
        $entite = $this->creerEntite();
        $admin = $this->creerUtilisateur($entite, 'administrateur', ['doit_changer_mdp' => false]);
        $directeur = $this->creerUtilisateur($entite, 'directeur', ['doit_changer_mdp' => false]);
        $this->assertSame([], $this->sauvegardesSupplementairesActives(), 'Par défaut : chaque soir à 22 h seulement.');

        $this->connecter($directeur, $entite);
        Livewire::test(ListeSauvegardes::class)->set('frequence', '6h')->assertForbidden();
        $this->assertSame(FrequenceSauvegarde::QUOTIDIENNE, app(FrequenceSauvegarde::class)->valeur());

        $this->connecter($admin, $entite);
        Livewire::test(ListeSauvegardes::class)->assertSee('Chaque soir à 22 h')
            ->set('frequence', '6h')->assertDispatched('notifier')->assertSee('toutes les 6 heures (4 h, 10 h, 16 h et 22 h)');

        $this->assertSame(FrequenceSauvegarde::SIX_HEURES, app(FrequenceSauvegarde::class)->valeur());
        $this->assertSame(['0 4,10,16 * * *'], $this->sauvegardesSupplementairesActives());
    }

    /** @return list<string> expressions cron des sauvegardes de 4 h, 10 h et 16 h dont la condition est remplie */
    private function sauvegardesSupplementairesActives(): array
    {
        return collect(app(Schedule::class)->events())
            ->filter(fn (Event $e) => str_contains((string) $e->command, 'talensys:sauvegarder') && $e->expression !== '0 22 * * *')
            ->filter(fn (Event $e) => $e->filtersPass($this->app))
            ->map(fn (Event $e) => $e->expression)->values()->all();
    }
}
