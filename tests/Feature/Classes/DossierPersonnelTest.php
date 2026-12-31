<?php

namespace Tests\Feature\Classes;

use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Pedagogie\Modeles\PiecePersonnel;
use App\Domaine\Pedagogie\Services\AnnuairePersonnel;
use App\Domaine\Pedagogie\Services\DossiersPersonnel;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Livewire\Classes\DossierPersonnel;
use App\Livewire\Classes\ListePersonnel;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/** Dossier du personnel (30/12/2026, écoles privées) : diplôme, autorisation d'enseigner, pièces manquantes. */
class DossierPersonnelTest extends EvaluationsTestCase
{
    /** @return list<int> */
    private function sans(string $dossier): array
    {
        return app(AnnuairePersonnel::class)->requete(['dossier' => $dossier])->pluck('id')->all();
    }

    public function test_ajouter_consulter_et_retirer_une_piece(): void
    {
        $this->stockageIsole();
        $this->connecter($this->censeur, $this->entite);
        Livewire::test(ListePersonnel::class)->call('consulter', $this->kouassi->id)->assertSee('Aucune autorisation d’enseigner');
        $this->assertContains($this->kouassi->id, $this->sans('autorisation_enseigner'));

        $ecran = Livewire::test(DossierPersonnel::class, ['personnelId' => $this->kouassi->id])->call('ouvrirAjout')
            ->call('ajouter')->assertHasErrors('dossier')
            ->set('piece.type', 'autorisation_enseigner')->set('piece.reference', 'AE-2025-114')->set('piece.expire_le', now()->addYear()->toDateString())
            ->set('fichier', UploadedFile::fake()->create('autorisation.pdf', 20, 'application/pdf'))
            ->call('ajouter')->assertHasNoErrors()->assertSee('AE-2025-114')->assertDontSee('Aucune autorisation d’enseigner');
        $piece = PiecePersonnel::query()->sole();
        $this->assertNotContains($this->kouassi->id, $this->sans('autorisation_enseigner'));
        $this->assertContains($this->kouassi->id, $this->sans('diplome'));
        $this->get(route('personnel.piece', $piece->id))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        // Expirée : la personne revient dans la liste des autorisations manquantes.
        $piece->update(['expire_le' => now()->subDay()->toDateString()]);
        $this->assertContains($this->kouassi->id, $this->sans('autorisation_enseigner'));
        $ecran->call('$refresh')->assertSee('Expirée');

        $ecran->call('retirer', $piece->id)->assertDontSee('AE-2025-114');
        $this->get(route('personnel.piece', $piece->id))->assertNotFound();
    }

    public function test_reserve_aux_droits_et_au_personnel_de_l_etablissement(): void
    {
        $ailleurs = Personnel::query()->create(['matricule' => 'P99999', 'nom' => 'Yao', 'prenoms' => 'Luc', 'sexe' => 'M', 'fonction' => 'enseignant', 'statut_contrat' => 'permanent', 'actif' => true]);
        $piece = PiecePersonnel::query()->create(['personnel_id' => $ailleurs->id, 'type' => 'diplome', 'intitule' => 'Licence', 'chemin' => 'personnel/x.pdf', 'ajoutee_par' => $this->censeur->id]);
        $this->connecter($this->censeur, $this->entite);
        $this->get(route('personnel.piece', $piece->id))->assertNotFound();
        try {
            app(DossiersPersonnel::class)->pieces($ailleurs, $this->censeur);
            $this->fail('Personnel d’un autre établissement.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('ne permet pas', $erreur->getMessage());
        }

        $this->connecter($this->professeur, $this->entite);
        $this->get(route('personnel.piece', $piece->id))->assertForbidden();
        Livewire::test(DossierPersonnel::class, ['personnelId' => $this->kouassi->id])->assertForbidden();
    }
}
