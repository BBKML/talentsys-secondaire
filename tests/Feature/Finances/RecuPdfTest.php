<?php

namespace Tests\Feature\Finances;

use App\Domaine\Finances\Modeles\Encaissement;
use App\Domaine\Finances\Services\RecusPdf;
use App\Livewire\Finances\Caisse;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Eleves\ElevesTestCase;

/** S3-11 : le reçu PDF (pièce jointe de l'e-mail) tient sur une seule page A5, code QR compris. */
class RecuPdfTest extends ElevesTestCase
{
    public function test_le_recu_pdf_tient_sur_une_page_a5(): void
    {
        $this->stockageIsole();
        $inscription = $this->inscrire(['identite' => ['nom' => 'Kouassi-N’Guessan', 'prenoms' => 'Aya Marie-Christelle']]);
        $caissier = $this->creerUtilisateur($this->entite, 'caissier', ['doit_changer_mdp' => false]);
        $this->connecter($caissier, $this->entite);
        Livewire::test(Caisse::class)->set('fondInitial', '0')->call('ouvrirCaisse')
            ->call('selectionner', $inscription->id)->set('montant', '125000')->set('payePar', 'KOUASSI Jean')->call('encaisser')->assertHasNoErrors();

        $pdf = (string) Storage::disk('local')->get(app(RecusPdf::class)->generer(Encaissement::query()->sole())['chemin']);

        $this->assertSame(1, preg_match_all('/\/Type\s*\/Page(?![a-z])/', $pdf), 'Reçu sur une seule page A5.');
    }
}
