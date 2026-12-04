<?php

namespace Tests\Feature\Comptes;

use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Livewire\Comptes\ChangerMotDePasse;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\FeatureTestCase;

class ComptesTest extends FeatureTestCase
{
    public function test_creation_avec_roles_par_entite_et_mot_de_passe_temporaire(): void
    {
        $college = $this->creerEntite();
        $lycee = $this->creerEntite();

        [$compte, $motDePasse] = app(Comptes::class)->creer(
            ['nom' => 'koné', 'prenoms' => 'Ibrahim', 'telephone' => '07 08 45 21 90'],
            [$college->id => ['enseignant'], $lycee->id => ['enseignant', 'professeur_principal']],
        );

        $this->assertSame('KONÉ', $compte->nom);
        $this->assertSame('+2250708452190', $compte->telephone);
        $this->assertTrue($compte->doit_changer_mdp);
        $this->assertTrue(Hash::check($motDePasse, $compte->password));
        $this->assertSame(10, strlen($motDePasse));
        $this->assertEqualsCanonicalizing([$college->id, $lycee->id], $compte->entites()->pluck('entites.id')->all());
        $this->assertSame(['enseignant'], $compte->attributions()->get($college->id));
        $this->assertSame(['enseignant', 'professeur_principal'], $compte->attributions()->get($lycee->id));
    }

    public function test_identifiant_obligatoire_et_unique(): void
    {
        $entite = $this->creerEntite();
        $this->creerUtilisateur($entite, 'secretaire', ['telephone' => '+2250707123456']);
        $comptes = app(Comptes::class);

        $this->assertRefus(fn () => $comptes->creer(['nom' => 'A', 'prenoms' => 'B'], [$entite->id => ['secretaire']]), 'Indiquez un téléphone');
        $this->assertRefus(fn () => $comptes->creer(['nom' => 'A', 'prenoms' => 'B', 'telephone' => '07 07 12 34 56'], [$entite->id => ['secretaire']]), 'déjà utilisé');
        $this->assertRefus(fn () => $comptes->creer(['nom' => 'A', 'prenoms' => 'B', 'telephone' => '07 07 12'], [$entite->id => ['secretaire']]), '10 chiffres');
        $this->assertRefus(fn () => $comptes->creer(['nom' => 'A', 'prenoms' => 'B', 'telephone' => '0101010101'], []), 'au moins un rôle');
    }

    public function test_on_ne_se_retire_pas_son_propre_role_d_administrateur_ni_son_compte(): void
    {
        $entite = $this->creerEntite();
        $admin = $this->creerUtilisateur($entite, 'administrateur');
        $comptes = app(Comptes::class);

        $this->assertRefus(fn () => $comptes->modifier($admin, ['nom' => $admin->nom, 'prenoms' => $admin->prenoms, 'telephone' => $admin->telephone], [$entite->id => ['directeur']], $admin), 'propre rôle d\'administrateur');
        $this->assertRefus(fn () => $comptes->changerActivation($admin, false, $admin), 'votre propre compte');
    }

    public function test_il_reste_toujours_un_administrateur_actif(): void
    {
        $entite = $this->creerEntite();
        $admin = $this->creerUtilisateur($entite, 'administrateur');
        $directeur = $this->creerUtilisateur($entite, ['directeur', 'administrateur']);
        $comptes = app(Comptes::class);

        $comptes->changerActivation($admin, false, $directeur);
        $this->assertRefus(fn () => $comptes->modifier($directeur, ['nom' => $directeur->nom, 'prenoms' => $directeur->prenoms, 'telephone' => $directeur->telephone], [$entite->id => ['directeur']], $admin), 'au moins un administrateur actif');
        $this->assertTrue($comptes->estAdministrateur($directeur->refresh()), 'la modification refusée a été annulée');
    }

    public function test_reinitialisation_deverrouille_et_impose_un_nouveau_mot_de_passe(): void
    {
        $entite = $this->creerEntite();
        $utilisateur = $this->creerUtilisateur($entite, 'secretaire');
        $utilisateur->forceFill(['verrouille_jusqu_au' => now()->addMinutes(10), 'echecs_connexion' => 3])->save();

        $motDePasse = app(Comptes::class)->reinitialiserMotDePasse($utilisateur);

        $utilisateur->refresh();
        $this->assertFalse($utilisateur->estVerrouille());
        $this->assertTrue($utilisateur->doit_changer_mdp);
        $this->assertTrue(Hash::check($motDePasse, $utilisateur->password));
        $this->assertDatabaseHas('journal_audit', ['sujet_type' => 'utilisateur', 'sujet_id' => $utilisateur->id, 'action' => 'reinitialisation_mdp']);
    }

    public function test_mot_de_passe_temporaire_a_changer_avant_toute_autre_page(): void
    {
        $entite = $this->creerEntite();
        $utilisateur = $this->creerUtilisateur($entite, 'administrateur', ['doit_changer_mdp' => true]);

        $this->connecter($utilisateur, $entite)->get(route('parametres'))->assertRedirect(route('mot-de-passe'));

        Livewire::actingAs($utilisateur)->test(ChangerMotDePasse::class)
            ->set('actuel', 'MotDePasse-Test-1')
            ->set('nouveau', 'court')
            ->set('nouveau_confirmation', 'court')
            ->call('enregistrer')
            ->assertHasErrors(['nouveau']);

        Livewire::actingAs($utilisateur)->test(ChangerMotDePasse::class)
            ->set('actuel', 'MotDePasse-Test-1')
            ->set('nouveau', 'Flamboyants2027')
            ->set('nouveau_confirmation', 'Flamboyants2027')
            ->call('enregistrer')
            ->assertHasNoErrors()
            ->assertRedirect(route('accueil'));

        $this->assertFalse($utilisateur->refresh()->doit_changer_mdp);
        $this->get(route('parametres'))->assertOk();
    }

    private function assertRefus(callable $action, string $extrait): void
    {
        try {
            $action();
            $this->fail("Refus attendu : « $extrait ».");
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString($extrait, $erreur->getMessage());
        }
    }
}
