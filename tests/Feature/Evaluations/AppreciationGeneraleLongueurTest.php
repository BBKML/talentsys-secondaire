<?php

namespace Tests\Feature\Evaluations;

use App\Domaine\Evaluations\Modeles\Appreciation;
use App\Domaine\Evaluations\Services\Appreciations;
use App\Domaine\Evaluations\Services\ConseilsClasse;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Periode;
use App\Livewire\Evaluations\ConseilDeClasse;
use Livewire\Livewire;

/**
 * Appréciation générale du conseil : 300 caractères au plus, avec un compteur pendant la saisie.
 * L'appréciation par matière reste à 255 caractères.
 */
class AppreciationGeneraleLongueurTest extends EvaluationsTestCase
{
    private Periode $trimestre;

    protected function setUp(): void
    {
        parent::setUp();
        $this->trimestre = Periode::query()->where('annee_scolaire_id', $this->annee->id)->orderBy('ordre')->firstOrFail();
        $this->connecter($this->censeur, $this->entite);
    }

    public static function texte(int $longueur): string
    {
        $phrase = 'Bon trimestre dans l’ensemble ; poursuivre les efforts en mathématiques et en physique-chimie, rester attentif en classe. ';

        return mb_substr(str_repeat($phrase, 4), 0, $longueur - 1).'.';
    }

    public function test_300_caracteres_acceptes_301_refuses(): void
    {
        $conseil = app(ConseilsClasse::class)->ouvrir($this->trimestre, $this->sixieme1);
        $texte = self::texte(300);
        $this->assertSame(300, mb_strlen($texte));

        app(ConseilsClasse::class)->enregistrer($conseil, $this->eleves[0], 'appreciation', $texte, $this->censeur);
        $this->assertSame($texte, Appreciation::query()->whereNull('matiere_id')->where('inscription_id', $this->eleves[0]->id)->value('texte'));

        try {
            app(ConseilsClasse::class)->enregistrer($conseil, $this->eleves[1], 'appreciation', $texte.'x', $this->censeur);
            $this->fail('301 caractères : refusé.');
        } catch (RegleMetierException $erreur) {
            $this->assertSame('L’appréciation générale dépasse 300 caractères : raccourcissez-la.', $erreur->getMessage());
        }
    }

    public function test_l_appreciation_par_matiere_reste_a_255_caracteres(): void
    {
        $this->expectExceptionMessage('L’appréciation dépasse 255 caractères : raccourcissez-la.');
        app(Appreciations::class)->saisir($this->trimestre, $this->sixieme1, $this->eleves[0], $this->maths, self::texte(256), $this->professeur);
    }

    public function test_la_grille_du_conseil_affiche_un_compteur(): void
    {
        $conseil = app(ConseilsClasse::class)->ouvrir($this->trimestre, $this->sixieme1);
        app(ConseilsClasse::class)->enregistrer($conseil, $this->eleves[0], 'appreciation', 'Très bon trimestre.', $this->censeur);

        Livewire::test(ConseilDeClasse::class, ['periode' => $this->trimestre->id, 'classe' => $this->sixieme1->id])
            ->assertSeeHtml('maxlength="300"')
            ->assertSeeHtml('data-compteur-max="300"')
            ->assertSeeHtml('19</span> / 300');
    }
}
