<?php

namespace Tests\Feature\Eleves;

use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Socle\Support\Montant;
use App\Livewire\Accueil;
use App\Livewire\Inscriptions\NouvelleInscription;
use Livewire\Livewire;

/** S3-07 : sur téléphone, la nouvelle inscription se remplit en 4 étapes repliables. */
class InscriptionEnEtapesTest extends ElevesTestCase
{
    public function test_les_quatre_etapes_et_leur_etat(): void
    {
        $this->connecter($this->secretaire, $this->entite);

        $ecran = Livewire::test(NouvelleInscription::class)
            ->assertSee(['1. Élève', '2. Parents', '3. Classe et frais', '4. Vérifier et inscrire'])
            ->assertSee('Étape suivante : 2. Parents')
            ->assertViewHas('etapes', [1 => false, 2 => false, 3 => false, 4 => false]);

        $ecran->set('nom', 'Kouassi')->set('prenoms', 'Aya')->set('sexe', 'F')->set('dateNaissance', '2014-05-12')
            ->assertViewHas('etapes', [1 => true, 2 => false, 3 => false, 4 => false])
            ->set('responsables.0.telephone', '07 07 12 34 56')->set('responsables.0.nom', 'Kouassi')->set('responsables.0.prenoms', 'Jean')->set('responsables.0.lien', 'pere')
            ->assertViewHas('etapes', [1 => true, 2 => true, 3 => false, 4 => false])
            ->set('niveauId', Niveau::query()->where('code', '6e')->value('id'))
            ->assertViewHas('etapes', [1 => true, 2 => true, 3 => true, 4 => true])
            ->assertSee('complète');
    }

    /** Le récapitulatif final reprend tout ; rien n'est perdu : les étapes ne font que masquer. */
    public function test_le_recapitulatif_reprend_tout_avant_l_inscription(): void
    {
        $this->connecter($this->secretaire, $this->entite);

        Livewire::test(NouvelleInscription::class)
            ->set('nom', 'Kouassi')->set('prenoms', 'Aya')->set('sexe', 'F')->set('dateNaissance', '2014-05-12')
            ->set('responsables.0.telephone', '07 07 12 34 56')->set('responsables.0.nom', 'Kouassi')->set('responsables.0.prenoms', 'Jean')->set('responsables.0.lien', 'pere')
            ->set('niveauId', Niveau::query()->where('code', '6e')->value('id'))
            ->assertSee('Fille, née le 12/05/2014')
            ->assertSee('KOUASSI Jean')
            ->assertSee('07 07 12 34 56')
            ->assertSee('Non affecté · Externe')
            ->assertSee('6e 1')
            ->call('inscrire')
            ->assertHasNoErrors()
            ->assertSee('Aya KOUASSI est inscrite en 6e 1')
            // Décision du 25/12/2026 : confirmée au paiement du frais d'inscription.
            ->assertSee('Inscription à confirmer : le frais d’inscription ('.Montant::formater(25000).') se paie à la caisse.');
    }

    /** Inscription non confirmée : signalée sur la fiche et dans « À traiter », jusqu'au paiement. */
    public function test_l_inscription_non_confirmee_est_signalee_jusqu_au_paiement(): void
    {
        $inscription = $this->inscrire();
        $this->connecter($this->secretaire, $this->entite);

        $this->get(route('eleves.fiche', $inscription->eleve_id))->assertOk()->assertSee('Inscription non confirmée · reste '.Montant::formater(25000));
        Livewire::test(Accueil::class)->assertSee('1 inscription non confirmée : frais d’inscription à payer');

        $this->payerFraisInscription($inscription);
        $this->get(route('eleves.fiche', $inscription->eleve_id))->assertOk()->assertDontSee('Inscription non confirmée');
        Livewire::test(Accueil::class)->assertDontSee('inscription non confirmée');
    }

    /** Sur ordinateur, les panneaux gardent leurs titres habituels. */
    public function test_les_titres_d_ordinateur_restent(): void
    {
        $this->connecter($this->secretaire, $this->entite);

        $this->get(route('inscriptions.nouvelle'))->assertOk()
            ->assertSee('Récapitulatif')->assertSee('Scolarité')->assertSee('Responsable')
            ->assertSee('x-data="{ etape: 1 }"', false);
    }
}
