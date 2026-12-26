<?php

namespace Tests\Feature\Socle;

use App\Domaine\Socle\Support\LibellesJournal;
use App\Livewire\Audit\Journal;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\FeatureTestCase;

/** Défaut D-41 : le journal d'audit montrait des noms techniques (« forum_groupe », « module_active »). */
class LibellesJournalTest extends FeatureTestCase
{
    public function test_chaque_objet_du_journal_a_un_nom_courant(): void
    {
        $this->assertSame([], array_values(array_diff([...array_keys(Relation::morphMap()), 'export'], array_keys(LibellesJournal::OBJETS))),
            'Objet sans nom courant : ajoutez-le à LibellesJournal::OBJETS.');
        $this->assertSame([], array_values(array_diff(array_keys(LibellesJournal::OBJETS), [...array_keys(Relation::morphMap()), 'export'])),
            'Nom courant d’un objet qui n’existe plus.');
    }

    public function test_chaque_action_ecrite_par_un_service_a_un_nom_courant(): void
    {
        $code = collect(File::allFiles(app_path()))->map(fn ($fichier) => $fichier->getContents())->implode("\n");
        // Action donnée en toutes lettres, ou choisie entre deux (« $actif ? 'a' : 'b' »).
        preg_match_all("/->noter\([^,;]+,\s*(?:\\$[^?;,]+\?\s*)?'([a-z0-9_]+)'(?:\s*:\s*'([a-z0-9_]+)')?/", $code, $trouves);
        $actions = array_values(array_unique(array_filter([...$trouves[1], ...$trouves[2]])));

        $this->assertGreaterThan(70, count($actions));
        $this->assertContains('module_desactive', $actions);
        $this->assertSame([], array_values(array_diff($actions, array_keys(LibellesJournal::ACTIONS))),
            'Action sans nom courant : ajoutez-la à LibellesJournal::ACTIONS.');
        foreach (array_keys(LibellesJournal::ACTIONS) as $action) {
            $this->assertStringContainsString("'$action'", $code, "L'action « $action » n'est plus écrite nulle part.");
        }
    }

    public function test_une_cle_inconnue_reste_lisible(): void
    {
        $this->assertSame('Transfert dossier', LibellesJournal::action('transfert_dossier'));
        $this->assertSame('Carte scolaire', LibellesJournal::objet('carte_scolaire'));
    }

    public function test_l_ecran_montre_les_noms_courants_et_filtre_par_objet(): void
    {
        $entite = $this->creerEntite();
        $this->connecter($this->creerUtilisateur($entite, 'administrateur', ['doit_changer_mdp' => false]), $entite);
        foreach ([['forum_groupe', 'sourdine_levee'], ['entite', 'module_active']] as [$objet, $action]) {
            DB::table('journal_audit')->insert(['sujet_type' => $objet, 'sujet_id' => 6, 'action' => $action, 'entite_id' => $entite->id, 'cree_le' => now()]);
        }

        Livewire::test(Journal::class)
            ->assertSee('Groupe du forum')->assertSee('Lecture seule levée')->assertSee('Module activé')
            ->assertDontSee('forum_groupe n°')->assertDontSee('module_active')
            ->set('objet', 'forum_groupe')
            ->assertSee('Lecture seule levée')->assertDontSee('Module activé');
    }
}
