<?php

namespace Tests\Feature\Portail;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Connexion;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Evaluations\Services\Evaluations;
use App\Domaine\Evaluations\Services\Notes;
use App\Domaine\Portail\Services\AccesEleves;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Livewire\Eleves\FicheEleve;
use App\Livewire\Inscriptions\Import;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * L7-c (v1.1) : portail élève (POR-02). L'élève se connecte avec son matricule et le code remis
 * sur la liste de sa classe (décision du client du 04/12/2026). Depuis la refonte UX (proposé / à valider),
 * il voit les mêmes informations que ses parents, jamais la santé (RG-POR-02), sans les démarches.
 */
class PortailEleveTest extends EvaluationsTestCase
{
    /** @return list<array{eleve: Eleve, code: string}> */
    private function ouvrirClasse(): array
    {
        $codes = app(AccesEleves::class)->ouvrirClasse($this->sixieme1, $this->secretaire)['codes'];
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);

        return $codes;
    }

    private function compte(int $eleveId): User
    {
        return User::query()->where('eleve_id', $eleveId)->firstOrFail();
    }

    public function test_por_02_l_eleve_se_connecte_avec_son_matricule_et_ne_voit_que_sa_scolarite(): void
    {
        $this->eleves[0]->eleve->update(['sante' => 'Asthme sévère']);
        $evaluation = $this->evaluation();
        app(Notes::class)->saisir($evaluation, $this->eleves[0], '14', $this->professeur);
        app(Notes::class)->saisir($evaluation, $this->eleves[1], '7', $this->professeur);
        app(Evaluations::class)->terminer($evaluation, $this->professeur);

        $codes = $this->ouvrirClasse();
        $this->assertCount(3, $codes);
        $marc = collect($codes)->first(fn (array $l) => $l['eleve']->id === $this->eleves[0]->eleve_id);
        $connexion = app(Connexion::class);
        $this->assertTrue($connexion->tenter(mb_strtolower($marc['eleve']->matricule), $marc['code'], null, null)['reussie'], 'Connexion par le matricule.');
        $this->assertTrue(Auth::user()->doit_changer_mdp, 'Le code provisoire est à changer à la première connexion.');
        Auth::logout();

        $compte = $this->compte($this->eleves[0]->eleve_id);
        $this->assertTrue($compte->estEleveSeulement());
        $compte->forceFill(['doit_changer_mdp' => false])->save();
        $this->connecter($compte, $this->entite);

        $this->get(route('accueil'))->assertRedirect(route('portail'));
        // Refonte UX (proposé / à valider) : même tableau de bord et mêmes informations que ses parents.
        $this->get(route('portail'))->assertOk()->assertSee('Votre scolarité');
        $this->get(route('portail.enfant', $this->eleves[0]->eleve_id))->assertOk()
            ->assertSee('Notes')->assertSee('14')->assertSee('Bulletins')->assertSee('Vie scolaire')
            ->assertDontSee('Tous mes enfants')->assertDontSee('Asthme')->assertSee('Portail élève');
        $this->get(route('portail.enfant', $this->eleves[1]->eleve_id))->assertNotFound();
        $this->get(route('eleves'))->assertForbidden();
    }

    public function test_por_02_codes_par_classe_nouveau_code_et_fermeture(): void
    {
        $codes = $this->ouvrirClasse();
        $acces = app(AccesEleves::class);
        $this->assertSame(['codes' => [], 'deja' => 3], $acces->ouvrirClasse($this->sixieme1, $this->secretaire), 'Les comptes ouverts ne reçoivent pas de nouveau code.');

        $eleve = $codes[0]['eleve'];
        $nouveau = $acces->nouveauCode($eleve, $this->secretaire);
        $connexion = app(Connexion::class);
        $this->assertFalse($connexion->tenter($eleve->matricule, $codes[0]['code'], null, null)['reussie'], 'L’ancien code ne fonctionne plus.');
        $this->assertTrue($connexion->tenter($eleve->matricule, $nouveau, null, null)['reussie']);
        Auth::logout();

        $acces->fermer($eleve, $this->secretaire);
        $this->assertFalse($this->compte($eleve->id)->actif);
        $resultat = $connexion->tenter($eleve->matricule, $nouveau, null, null);
        $this->assertFalse($resultat['reussie']);
        $this->assertStringContainsString('désactivé', $resultat['message']);

        // L'enseignant n'ouvre pas le portail.
        $this->expectException(RegleMetierException::class);
        $acces->ouvrirClasse($this->sixieme2, $this->professeur);
    }

    public function test_por_02_les_coupons_de_la_classe_puis_le_portail_de_l_eleve_sur_sa_fiche(): void
    {
        $this->connecter($this->secretaire, $this->entite);
        $eleve = $this->eleves[0]->eleve;

        // Les coupons de la classe : écran d'import (25/12/2026, plus de page « Comptes du portail »).
        Livewire::test(Import::class)
            ->call('ouvrirPortailClasse', $this->sixieme1->id)
            ->assertFileDownloaded('codes-portail-6e-1.pdf');
        $this->assertSame(3, User::query()->whereNotNull('eleve_id')->where('actif', true)->count());

        // Sur la fiche de l'élève : nouveau code, fermeture, réouverture.
        $fiche = Livewire::test(FicheEleve::class, ['eleve' => $eleve->id])->set('section', 'responsables')
            ->assertSee('Portail de l’élève')->assertSee('Code remis, jamais connecté')
            ->call('nouveauCodeEleve')
            ->assertSee('son code provisoire')->assertSee('matricule '.$eleve->matricule);
        $compte = User::query()->where('eleve_id', $eleve->id)->sole();
        $this->assertTrue(Hash::check($fiche->get('codePortail')['code'], $compte->password));

        $compte->forceFill(['password' => 'MonSecret2027', 'doit_changer_mdp' => false])->save();
        $fiche->call('oublierCodePortail')->call('fermerPortailEleve')
            ->assertDispatched('notifier', message: 'Portail fermé pour '.$eleve->prenoms.' : son compte est gardé et pourra être rouvert.')
            ->assertSee('Fermé');
        $this->assertFalse($compte->fresh()->actif);
        $fiche->call('ouvrirPortailEleve')
            ->assertDispatched('notifier', message: 'Portail rouvert : '.$eleve->prenoms.' se connecte avec le mot de passe qu’il a choisi.')
            ->assertSet('codePortail', null);
        $this->assertTrue($compte->fresh()->actif);
        $this->assertTrue(Hash::check('MonSecret2027', $compte->fresh()->password));

        // Sans le droit d'ouvrir le portail : le bloc n'apparaît pas.
        $this->connecter($this->professeur, $this->entite);
        $this->get(route('eleves.fiche', ['eleve' => $eleve->id, 'section' => 'responsables']))->assertDontSee('Portail de l’élève');
    }
}
