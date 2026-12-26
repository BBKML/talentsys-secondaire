<?php

namespace Tests\Feature\Elearning;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Elearning\Modeles\Correction;
use App\Domaine\Elearning\Modeles\Critere;
use App\Domaine\Elearning\Modeles\Exercice;
use App\Domaine\Elearning\Modeles\Question;
use App\Domaine\Elearning\Modeles\Tentative;
use App\Domaine\Elearning\Services\AidesALaCorrection;
use App\Domaine\Elearning\Services\ExercicesEnLigne;
use App\Domaine\Elearning\Support\AideCorrection;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Portail\Services\AccesPortail;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\Modules;
use App\Domaine\Socle\Services\Parametres;
use App\Livewire\Elearning\EditeurExercice;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * Lot 3 de la présentation du 23/12/2026, sans intelligence artificielle : aides à la correction des
 * rédactions. Grille de correction (critères cochés, la somme fait les points), mots repérés surlignés,
 * commentaires en un clic, correction question par question, copies presque identiques signalées.
 * Kouassi enseigne les maths en 6e 1 (Adou, Brou, Coulibaly).
 */
class AidesCorrectionTest extends EvaluationsTestCase
{
    private const GRILLE = [
        ['libelle' => 'Les cultures d’exportation', 'points' => '2', 'mots' => 'cacao, café,  Cacao ,, coton'],
        ['libelle' => 'Un exemple chiffré', 'points' => '1', 'mots' => 'premier producteur, tonnes'],
        ['libelle' => 'Expression', 'points' => '1', 'mots' => ''],
    ];

    private const COPIE = 'La Côte d’Ivoire est le premier producteur mondial de cacao et cette culture fait vivre des millions de paysans dans les régions forestières du sud et de l’ouest du pays.';

    private ExercicesEnLigne $exercices;

    protected function setUp(): void
    {
        parent::setUp();
        app(Parametres::class)->definir(Modules::ACTIVES, ['elearning'], $this->entite->id);
        app(Modules::class)->oublier();
        $this->exercices = app(ExercicesEnLigne::class);
    }

    /** @return array<string, mixed> */
    private function donnees(?array $grille = null): array
    {
        return [
            'groupe' => $this->maths->id.'-'.$this->sixieme1->niveau_id, 'classes' => [$this->sixieme1->id], 'titre' => 'L’économie ivoirienne', 'essais' => '1',
            'questions' => [['type' => 'redaction', 'points' => '5', 'enonce' => 'Pourquoi l’agriculture compte-t-elle dans l’économie ivoirienne ?', 'criteres' => $grille ?? self::GRILLE]],
        ];
    }

    /** Une rédaction notée avec la grille, en ligne pour la 6e 1. */
    private function redaction(?array $grille = null): Exercice
    {
        $exercice = $this->exercices->enregistrer(null, $this->donnees($grille), $this->professeur);
        $this->exercices->publier($exercice, $this->professeur);

        return $exercice->fresh();
    }

    private function refuse(callable $action, string $extrait): void
    {
        try {
            $action();
            $this->fail("Refus attendu : « $extrait ».");
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString($extrait, $erreur->getMessage());
        }
    }

    private function parent(Inscription $inscription): User
    {
        $responsabilite = Responsabilite::query()->where('eleve_id', $inscription->eleve_id)->firstOrFail();
        $compte = app(AccesPortail::class)->ouvrir($responsabilite, $this->secretaire)['compte'];
        $compte->forceFill(['doit_changer_mdp' => false])->save();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);

        return $compte->fresh();
    }

    private function critere(int $id, string $mots): Critere
    {
        $critere = new Critere(['libelle' => 'Critère '.$id, 'points' => '1', 'mots' => $mots]);
        $critere->id = $id;

        return $critere;
    }

    public function test_les_mots_reperes_et_les_copies_semblables(): void
    {
        $texte = 'Le CACAO et les cacaos <b>bruts</b> : la colonisation a laissé des matières premières et un portrait du port. '
            .'Indépendance en 1960 à Yamousoukro, pas en 19601 ; la cacaoyère.';
        $reperage = AideCorrection::reperer($texte, [
            $this->critere(1, 'cacao, colonis, matières premières, l’indépendance, port'),
            $this->critere(2, 'Yamoussoukro, 1960, matières'),
        ]);
        $marque = fn (string $mot) => '<mark class="rounded-sm bg-attention-fond px-0.5 text-texte">'.$mot.'</mark>';
        $html = (string) AideCorrection::enHtml($reperage['segments']);
        foreach (['CACAO', 'cacaos', 'colonisation', 'matières premières', 'port', 'Indépendance', '1960', 'Yamousoukro', 'cacaoyère'] as $mot) {
            $this->assertStringContainsString($marque($mot), $html, "« $mot » est repéré.");
        }
        $this->assertStringContainsString('&lt;b&gt;bruts&lt;/b&gt;', $html, 'Le texte de l’élève est échappé.');
        $this->assertStringNotContainsString($marque('portrait'), $html, 'Un mot court ne trouve pas un autre mot qui commence pareil.');
        $this->assertStringNotContainsString($marque('19601'), $html, 'Un nombre est exact.');
        $this->assertSame([1 => ['cacao', 'colonis', 'matières premières', 'port', 'l’indépendance'], 2 => ['1960', 'Yamoussoukro']], $reperage['reperes']);
        $this->assertSame($texte, implode('', array_column($reperage['segments'], 'texte')), 'Rien du texte ne se perd.');
        $this->assertSame([], AideCorrection::reperer('Sans grille.', [])['reperes']);

        // Copies presque identiques : un mot changé reste très proche ; une autre rédaction, non.
        $recopiee = str_replace('paysans', 'planteurs', self::COPIE);
        $autre = 'L’agriculture emploie une grande partie de la population active ; le cacao, le café et l’anacarde rapportent des devises à l’État qui finance ses routes.';
        $this->assertGreaterThanOrEqual(AideCorrection::SEUIL, AideCorrection::ressemblance(self::COPIE, $recopiee));
        $this->assertLessThan(20, AideCorrection::ressemblance(self::COPIE, $autre));
        $this->assertSame(0, AideCorrection::ressemblance('Le cacao.', 'Le cacao.'), 'Deux réponses brèves ne sont pas comparées.');
    }

    public function test_la_grille_fait_le_bareme_et_reste_modifiable(): void
    {
        $exercice = $this->redaction();
        $question = $exercice->questions()->with('criteres')->sole();
        $this->assertSame('4.00', $question->points, 'Le barème est la somme de la grille.');
        $this->assertSame([['Les cultures d’exportation', '2.00', 'cacao, café, coton'], ['Un exemple chiffré', '1.00', 'premier producteur, tonnes'], ['Expression', '1.00', null]],
            $question->criteres->map(fn (Critere $c) => [$c->libelle, $c->points, $c->mots])->all());

        $this->refuse(fn () => $this->exercices->enregistrer(null, $this->donnees([['libelle' => '', 'points' => '2', 'mots' => 'cacao']]), $this->professeur), 'nommez chaque critère');
        $this->refuse(fn () => $this->exercices->enregistrer(null, $this->donnees([['libelle' => 'Idée', 'points' => '']]), $this->professeur), 'donnez les points du critère « Idée »');
        $sansGrille = $this->exercices->enregistrer(null, $this->donnees([['libelle' => '', 'points' => '', 'mots' => '']]), $this->professeur);
        $this->assertSame('5.00', $sansGrille->questions()->sole()->points, 'Une ligne laissée vide ne compte pas.');

        // Après une copie, la grille change encore (même total) ; un critère gardé garde son identifiant.
        $this->exercices->repondre($exercice, $this->eleves[0], [$question->id => self::COPIE], $this->professeur);
        [$cultures, $exemple, $expression] = $question->criteres->all();
        $grille = [['id' => $expression->id, 'libelle' => 'Expression écrite', 'points' => '1', 'mots' => ''],
            ['id' => $cultures->id, 'libelle' => 'Les cultures', 'points' => '2,5', 'mots' => 'cacao'], ['id' => null, 'libelle' => 'Conclusion', 'points' => '0,5', 'mots' => '']];
        $this->exercices->enregistrer($exercice, $this->donnees($grille), $this->professeur);
        $this->assertSame([[$expression->id, 'Expression écrite'], [$cultures->id, 'Les cultures']], $question->criteres()->get()->take(2)->map(fn (Critere $c) => [$c->id, $c->libelle])->all());
        $this->assertSame(3, $question->criteres()->count());
        $this->assertFalse(Critere::query()->whereKey($exemple->id)->exists());
        $this->refuse(fn () => $this->exercices->enregistrer($exercice, $this->donnees([['libelle' => 'Tout', 'points' => '5']]), $this->professeur),
            'la grille fait 5 points, le barème de la question 4');

        // À l'écran : la grille de la question, le barème qui suit la grille.
        $this->connecter($this->professeur, $this->entite);
        Livewire::test(EditeurExercice::class, ['exercice' => $exercice->id])
            ->assertSet('questions.0.criteres.1.id', $cultures->id)->assertSee('Changer la grille ne change pas les points déjà donnés.')
            ->set('questions.0.criteres.2.points', '1')->assertSee('La grille fait 4,5 points, la question 4')
            ->call('enregistrer')->assertHasErrors('exercice');
        Livewire::test(EditeurExercice::class)->call('ajouterQuestion', 'redaction')->assertSee('Ajouter une grille de correction')
            ->call('ajouterCritere', 0)->assertSet('questions.0.criteres', [])
            ->call('ajouterCritere', 1)->call('ajouterCritere', 1)->assertSet('questions.1.criteres.0.points', '1')
            ->set('questions.1.criteres.1.points', '2,5')->assertSee('somme de la grille')->assertSee('barème 4,5 points')
            ->call('retirerCritere', 1, 0)->assertSet('questions.1.criteres.0.points', '2,5');
    }

    public function test_la_grille_cochee_fait_les_points_et_l_eleve_la_voit(): void
    {
        $exercice = $this->redaction();
        $question = $exercice->questions()->with('criteres')->sole();
        [$cultures, $exemple, $expression] = $question->criteres->all();
        $etrangere = $this->redaction()->questions()->with('criteres')->sole()->criteres->first();
        $copie = $this->exercices->repondre($exercice, $this->eleves[0], [$question->id => self::COPIE], $this->professeur);
        $this->assertNull($copie->note);

        // Sans points écrits : la somme des critères cochés (un critère d'une autre question ne compte pas).
        $corrigee = $this->exercices->corriger($copie, [$question->id => ''], [], $this->professeur,
            [$question->id => [(string) $cultures->id, (string) $expression->id, (string) $etrangere->id]]);
        $this->assertSame('15.00', $corrigee->note);
        $atteints = fn () => Correction::query()->where('tentative_id', $copie->id)->sole()->criteresAtteints()->orderBy('elearning_criteres.id')->pluck('elearning_criteres.id')->all();
        $this->assertSame([$cultures->id, $expression->id], $atteints());

        // Des points écrits l'emportent ; les cases cochées suivent.
        $corrigee = $this->exercices->corriger($copie, [$question->id => '2,5'], [], $this->professeur, [$question->id => [(string) $cultures->id]]);
        $this->assertSame('12.50', $corrigee->note);
        $this->assertSame([$cultures->id], $atteints());
        $this->assertSame([true, false, false], array_column($this->exercices->correction($exercice->fresh(), $copie->fresh())[0]['criteres'], 'atteint'));

        // L'élève voit la grille avec sa correction.
        $this->connecter($this->parent($this->eleves[0]), $this->entite);
        $this->get(route('portail.elearning.exercice', ['eleve' => $this->eleves[0]->eleve_id, 'exercice' => $exercice->id]))->assertOk()
            ->assertSeeInOrder(['Grille de correction', 'Les cultures d’exportation · 2 pts', ': atteint', 'Un exemple chiffré · 1 pt', ': non atteint']);
    }

    public function test_corriger_question_par_question(): void
    {
        $exercice = $this->redaction();
        $question = $exercice->questions()->with('criteres')->sole();
        [$adou, $brou, $coulibaly] = $this->eleves;
        $copies = collect([$coulibaly, $adou, $brou])->map(fn (Inscription $i) => $this->exercices->repondre($exercice, $i, [$question->id => self::COPIE.' '.$i->eleve->prenoms], $this->professeur))
            ->keyBy(fn (Tentative $t) => $t->eleve_id);

        $this->connecter($this->professeur, $this->entite);
        $editeur = Livewire::test(EditeurExercice::class, ['exercice' => $exercice->id])->call('changerOnglet', 'resultats')
            ->assertSee('Corriger question par question')->assertSee('3 à corriger')->assertSee('grille de 3 critères')
            ->call('corrigerQuestion', $question->id)
            ->assertSet('questionSuivie', $question->id)->assertSet('copieOuverte', $copies[$adou->eleve_id]->id)
            ->assertSee('Question 1 · copie 1 sur 3')->assertSee('3 copies attendent encore vos points pour cette question.')
            // Les mots de la grille surlignés, les critères où ils sont repérés, les commentaires en un clic.
            ->assertSee('<mark class="rounded-sm bg-attention-fond px-0.5 text-texte">premier producteur</mark>', false)
            ->assertSee('Repéré : cacao')->assertSee('mots repérés pour 2 critères sur 2')
            ->assertSee('Bonne idée, développez.')->assertSee('Enregistrer et suivante')
            ->set('atteints.'.$question->id, [(string) $question->criteres[0]->id])->set('pointsDonnes.'.$question->id, '2')
            ->set('commentaires.'.$question->id, 'Citez une région.')
            ->call('enregistrerCorrection')->assertHasNoErrors()
            ->assertSet('copieOuverte', $copies[$brou->eleve_id]->id)->assertSee('Question 1 · copie 2 sur 3')->assertSee('BROU Ines')
            // Le commentaire écrit à la copie d'avant est proposé en un clic.
            ->assertSee('Citez une région.')
            ->call('copieVoisine', -1)->assertSet('copieOuverte', $copies[$adou->eleve_id]->id)->assertSet('pointsDonnes.'.$question->id, '2')
            ->assertSet('atteints.'.$question->id, [(string) $question->criteres[0]->id])
            ->call('copieVoisine', 1)->set('pointsDonnes.'.$question->id, '3')->call('enregistrerCorrection')
            ->assertSet('copieOuverte', $copies[$coulibaly->eleve_id]->id)->assertSee('Enregistrer')->assertDontSee('Enregistrer et suivante')
            // Points en trop : la copie reste ouverte avec l'erreur.
            ->set('pointsDonnes.'.$question->id, '9')->call('enregistrerCorrection')->assertHasErrors('correction')
            ->set('pointsDonnes.'.$question->id, '4')->call('enregistrerCorrection')
            ->assertSet('copieOuverte', null)->assertSet('questionSuivie', null)
            ->assertDispatched('notifier', message: 'Question 1 corrigée sur toutes les copies.')
            ->assertDontSee('3 à corriger')->assertSee('Revoir');
        $this->assertSame(['10.00', '15.00', '20.00'], [$copies[$adou->eleve_id]->fresh()->note, $copies[$brou->eleve_id]->fresh()->note, $copies[$coulibaly->eleve_id]->fresh()->note]);
        $this->assertSame('Citez une région.', Correction::query()->where('tentative_id', $copies[$adou->eleve_id]->id)->value('commentaire'));
        $this->assertContains('Citez une région.', app(AidesALaCorrection::class)->commentairesProposes($this->professeur));

        // Qui suit l'e-learning revoit les copies, sans rien enregistrer.
        $this->connecter($this->censeur, $this->entite);
        Livewire::test(EditeurExercice::class, ['exercice' => $exercice->id])->call('changerOnglet', 'resultats')
            ->call('corrigerQuestion', $question->id)->assertSee('Question 1 · copie 1 sur 3')->assertDontSee('Bonne idée, développez.')
            ->call('copieVoisine', 1)->assertSet('copieOuverte', $copies[$brou->eleve_id]->id)->assertHasNoErrors();
    }

    public function test_les_copies_presque_identiques_sont_signalees(): void
    {
        $exercice = $this->redaction();
        $question = $exercice->questions()->sole();
        [$adou, $brou, $coulibaly] = $this->eleves;
        $copieAdou = $this->exercices->repondre($exercice, $adou, [$question->id => self::COPIE], $this->professeur);
        $copieBrou = $this->exercices->repondre($exercice, $brou, [$question->id => str_replace('paysans', 'planteurs', self::COPIE)], $this->professeur);
        $this->exercices->repondre($exercice, $coulibaly, [$question->id => 'L’agriculture emploie la moitié de la population active et rapporte des devises à l’État ivoirien, qui finance ainsi ses routes, ses écoles et ses hôpitaux.'], $this->professeur);

        $ressemblances = app(AidesALaCorrection::class)->ressemblances($exercice);
        $this->assertSame([$copieAdou->id, $copieBrou->id], array_keys($ressemblances));
        $this->assertSame($copieBrou->id, $ressemblances[$copieAdou->id][$question->id]['tentative']);
        $this->assertSame('BROU Ines', $ressemblances[$copieAdou->id][$question->id]['nom']);

        $this->connecter($this->professeur, $this->entite);
        $editeur = Livewire::test(EditeurExercice::class, ['exercice' => $exercice->id])->call('changerOnglet', 'resultats');
        $this->assertSame(2, substr_count($editeur->html(), 'À vérifier : presque identique'));
        $editeur->call('ouvrirCopie', $copieAdou->id)->assertSee('réponse presque identique à celle de BROU Ines (6e 1)')
            ->call('ouvrirCopie', $copieBrou->id)->assertSee('réponse presque identique à celle de ADOU Marc (6e 1)');
        $this->assertSame([], app(AidesALaCorrection::class)->ressemblances($this->redaction()), 'Sans copie, rien à comparer.');
    }

    public function test_une_question_corrigee_par_la_plateforme_ne_se_suit_pas(): void
    {
        $exercice = $this->exercices->enregistrer(null, [
            'groupe' => $this->maths->id.'-'.$this->sixieme1->niveau_id, 'classes' => [$this->sixieme1->id], 'titre' => 'Calcul', 'essais' => '1',
            'questions' => [['type' => 'nombre', 'points' => '1', 'enonce' => 'Combien font 2 + 2 ?', 'valeur' => '4']],
        ], $this->professeur);
        $this->assertSame([], app(AidesALaCorrection::class)->parQuestion($exercice));
        $this->refuse(fn () => app(AidesALaCorrection::class)->question($exercice, $exercice->questions()->sole()->id), 'seules les rédactions et les copies à rendre');
        $this->assertSame(Question::NOMBRE, $exercice->questions()->sole()->type);
    }
}
