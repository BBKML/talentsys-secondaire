<?php

namespace Tests\Feature\Evaluations;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Evaluations\Modeles\Bulletin;
use App\Domaine\Evaluations\Services\ConseilsClasse;
use App\Domaine\Evaluations\Services\DispensesMatiere;
use App\Domaine\Evaluations\Services\Notes;
use App\Domaine\Evaluations\Services\Resultats;
use App\Domaine\Socle\Modeles\Periode;
use App\Domaine\Socle\Services\Parametres;
use Spatie\Permission\PermissionRegistrar;

/**
 * S2-12 : rang par matière sur le bulletin. Réglage désactivé par défaut (docs/validation-censeur.md
 * absent, à valider) ; même règle que le rang général : ex-aequo, calcul sur la valeur imprimée ;
 * un élève dispensé ou sans moyenne dans la matière n'a pas de rang.
 */
class RangMatiereTest extends EvaluationsTestCase
{
    private User $super;

    private Periode $trimestre;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stockageIsole();
        $this->super = $this->creerUtilisateur($this->entite, 'super_administrateur', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $this->trimestre = Periode::query()->where('annee_scolaire_id', $this->annee->id)->orderBy('ordre')->firstOrFail();
    }

    /** Mathématiques : 12, 12, 10 (Adou, Brou, Coulibaly). */
    private function notes(): void
    {
        $maths = $this->evaluation();
        foreach (['12', '12', '10'] as $i => $note) {
            app(Notes::class)->saisir($maths, $this->eleves[$i], $note, $this->professeur);
        }
    }

    /** @return array<int, array<string, mixed>> rang par élève et par matière */
    private function rangs(): array
    {
        $rangs = [];
        foreach (app(Resultats::class)->classe($this->sixieme1, $this->trimestre)['eleves'] as $ligne) {
            $rangs[$ligne['inscription']->id] = array_map(fn (array $m) => $m['rang'], $ligne['matieres']);
        }

        return $rangs;
    }

    public function test_rang_par_matiere_avec_ex_aequo(): void
    {
        $this->notes();
        $rangs = $this->rangs();

        $this->assertSame(['1er ex', '1er ex', '3e'], array_map(fn ($e) => $rangs[$e->id][$this->maths->id], $this->eleves));
    }

    public function test_eleve_dispense_sans_rang_et_les_autres_reclasses(): void
    {
        $this->notes();
        app(DispensesMatiere::class)->accorder($this->eleves[0], $this->maths, null, 'certificat_medical', null, null, $this->super);
        $rangs = $this->rangs();

        $this->assertArrayNotHasKey($this->maths->id, $rangs[$this->eleves[0]->id], 'Dispensé : aucune moyenne ni rang dans la matière.');
        $this->assertSame('1er', $rangs[$this->eleves[1]->id][$this->maths->id]);
        $this->assertSame('2e', $rangs[$this->eleves[2]->id][$this->maths->id]);
    }

    public function test_reglage_desactive_par_defaut_masque_la_colonne(): void
    {
        $this->assertFalse((bool) app(Parametres::class)->valeur('bulletins.rang_matiere', $this->entite->id), 'Désactivé par défaut (à valider).');

        $this->notes();
        $this->assertSame([false], $this->colonneRangDesBulletins());

        // Activé : la colonne apparaît sur les bulletins générés ensuite.
        app(Parametres::class)->definir('bulletins.rang_matiere', true, $this->entite->id);
        $this->assertTrue((bool) app(Parametres::class)->valeur('bulletins.rang_matiere', $this->entite->id));
    }

    /** @return list<bool> */
    private function colonneRangDesBulletins(): array
    {
        $this->noterEspagnolCommeLesMaths();
        $this->connecter($this->censeur, $this->entite);
        $conseil = app(ConseilsClasse::class)->ouvrir($this->trimestre, $this->sixieme1);
        foreach ($this->eleves as $eleve) {
            app(ConseilsClasse::class)->enregistrer($conseil, $eleve, 'note_conduite', '15', $this->censeur);
        }
        app(ConseilsClasse::class)->valider($conseil, $this->censeur);

        return Bulletin::query()->get()->map(fn (Bulletin $b) => (bool) $b->donnees['contenu']['colonnes']['rang'])->unique()->values()->all();
    }
}
