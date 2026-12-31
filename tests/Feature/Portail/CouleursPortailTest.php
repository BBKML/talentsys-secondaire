<?php

namespace Tests\Feature\Portail;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Portail\Services\AccesEleves;
use App\Domaine\Portail\Services\AccesPortail;
use App\Domaine\Socle\Services\Apparence;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Eleves\ElevesTestCase;

/** Demande du client du 11/12/2026 : le portail des élèves et celui des parents ont chacun leur couleur. */
class CouleursPortailTest extends ElevesTestCase
{
    public function test_parents_et_eleves_ont_chacun_leur_couleur(): void
    {
        $inscription = $this->inscrire();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $parent = $this->compteParent($inscription);
        app(AccesEleves::class)->ouvrirClasse($this->sixieme1, $this->secretaire);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $eleve = User::query()->where('eleve_id', $inscription->eleve_id)->firstOrFail();
        $eleve->forceFill(['doit_changer_mdp' => false])->save();

        $apparence = app(Apparence::class);
        $apparence->definirCouleur($this->entite, '#0f6e5c', $this->secretaire, 'portail');
        // Sans couleur propre, le portail des élèves garde la sienne (nouveau design du 28/12/2026).
        $this->connecter($eleve, $this->entite);
        $this->get(route('portail'))->assertOk()->assertDontSee('--color-encre-600:#0f6e5c;', false)->assertSee('--color-encre-600:#0b7c86;', false)->assertSee('menu-colore', false);

        $apparence->definirCouleur($this->entite, '#8a1c4a', $this->secretaire, 'eleve');
        $this->get(route('portail'))->assertOk()->assertSee('--color-encre-600:#8a1c4a;', false)->assertSee('menu-colore', false);

        $this->connecter($parent, $this->entite);
        $this->get(route('portail'))->assertOk()->assertSee('--color-encre-600:#0f6e5c;', false)->assertDontSee('#8a1c4a', false);
    }

    private function compteParent(Inscription $inscription): User
    {
        $responsabilite = Responsabilite::query()->where('eleve_id', $inscription->eleve_id)->firstOrFail();
        $compte = app(AccesPortail::class)->ouvrir($responsabilite, $this->secretaire)['compte'];
        $compte->forceFill(['doit_changer_mdp' => false])->save();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);

        return $compte->fresh();
    }
}
