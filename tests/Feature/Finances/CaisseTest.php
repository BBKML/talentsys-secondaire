<?php

namespace Tests\Feature\Finances;

use App\Domaine\Finances\Modeles\Encaissement;
use App\Domaine\Finances\Services\SessionsCaisse;
use App\Domaine\Socle\Support\Montant;
use App\Livewire\Finances\Caisse;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\Feature\Eleves\ElevesTestCase;

class CaisseTest extends ElevesTestCase
{
    public function test_le_caissier_encaisse_depuis_la_recherche_et_imprime_un_recu_verifiable(): void
    {
        $inscription = $this->inscrire();
        $caissier = $this->creerUtilisateur($this->entite, 'caissier', ['doit_changer_mdp' => false]);
        $this->connecter($caissier, $this->entite);

        Livewire::test(Caisse::class)
            ->set('fondInitial', '0')
            ->call('ouvrirCaisse')
            ->assertHasNoErrors()
            ->set('recherche', 'Kouassi')
            ->assertSee('KOUASSI Aya')->assertSee('Doit '.Montant::formater(175000))
            ->call('selectionner', $inscription->id)
            ->set('montant', '10000')->assertSee('Après ce paiement, il restera '.Montant::formater(165000))
            ->call('encaisser')
            ->assertHasNoErrors()
            ->assertSee('Encaissement enregistré')
            ->assertSee('R-2026-000001');

        $recu = Encaissement::query()->sole();
        // FIN-07 : la première impression est l'original ; toute réimpression, même par la même adresse, est un duplicata.
        $this->get(route('encaissements.recu', $recu->id))
            ->assertOk()->assertSee('R-2026-000001')->assertDontSee('DUPLICATA')
            // Largeur de l'écran sur téléphone, format A5 à l'impression (D-34).
            ->assertSee('@media screen and (max-width: 600px)', false)->assertSee('size: A5 portrait', false);
        $this->assertNotNull($recu->refresh()->premiere_impression_le);
        $this->get(route('encaissements.recu', $recu->id))->assertOk()->assertSee('DUPLICATA');
        $this->get(route('encaissements.recu', ['encaissement' => $recu->id, 'duplicata' => 0]))->assertOk()->assertSee('DUPLICATA');

        $verification = URL::temporarySignedRoute(
            'encaissements.verification',
            now()->addMinutes(10),
            ['encaissement' => $recu->id],
        );
        $this->get($verification)->assertOk()->assertSee('Reçu valide')->assertSee('R-2026-000001');
        $this->get(route('encaissements.verification', $recu->id))->assertForbidden();

        $this->connecter($this->secretaire, $this->entite);
        $this->get(route('caisse'))->assertForbidden();
        $this->get(route('encaissements.recu', $recu->id))->assertForbidden();
    }

    public function test_le_caissier_peut_cloturer_sa_session_depuis_lecran(): void
    {
        $caissier = $this->creerUtilisateur($this->entite, 'caissier', ['doit_changer_mdp' => false]);
        $this->connecter($caissier, $this->entite);

        Livewire::test(Caisse::class)
            ->set('fondInitial', '25000')
            ->call('ouvrirCaisse')
            ->assertHasNoErrors()
            ->call('ouvrirCloture')
            ->set('especesComptees', '25000')
            ->call('cloturer')
            ->assertHasNoErrors()
            ->assertDispatched('notifier');

        $this->assertNull(app(SessionsCaisse::class)->ouvertePour($caissier));
    }

    /** Lot 3 du design : caisse fermée, l'écran ne propose qu'une étape, l'ouvrir. */
    public function test_caisse_fermee_une_seule_etape(): void
    {
        $this->connecter($this->creerUtilisateur($this->entite, 'caissier', ['doit_changer_mdp' => false]), $this->entite);

        Livewire::test(Caisse::class)
            ->assertSee('Ouvrir votre caisse')
            ->assertDontSee('Qui vient payer')->assertDontSee('Reçu aujourd’hui')->assertDontSee('Derniers reçus')
            ->set('fondInitial', '0')->call('ouvrirCaisse')->assertHasNoErrors()
            ->assertDontSee('Ouvrir votre caisse')
            ->assertSee('Qui vient payer')->assertSee('Reçu aujourd’hui')->assertSee('Derniers reçus');
    }
}
