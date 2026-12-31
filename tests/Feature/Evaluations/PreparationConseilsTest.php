<?php

namespace Tests\Feature\Evaluations;

use App\Domaine\Comptes\Support\Menu;
use App\Domaine\Evaluations\Enums\QualiteMembre;
use App\Domaine\Evaluations\Enums\StatutConseil;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Modeles\ContributionConseil;
use App\Domaine\Evaluations\Modeles\DecisionConseil;
use App\Domaine\Evaluations\Modeles\MembreConseil;
use App\Domaine\Evaluations\Modeles\TypeEvaluation;
use App\Domaine\Evaluations\Services\ConseilsClasse;
use App\Domaine\Evaluations\Services\Notes;
use App\Domaine\Evaluations\Services\PreparationConseils;
use App\Domaine\Evaluations\Services\ProgrammationConseils;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Pedagogie\Services\Personnels;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Periode;
use App\Livewire\Evaluations\MesConseils;
use App\Livewire\Evaluations\PreparationConseil;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

/**
 * Conseil de classe, étape CC-2 : statistiques de préparation (issues du moteur de résultats,
 * sans autre formule), contributions des professeurs et de l'éducateur, fiche d'examen.
 */
class PreparationConseilsTest extends EvaluationsTestCase
{
    private PreparationConseils $preparation;

    private ProgrammationConseils $programmation;

    private Periode $trimestre;

    private Personnel $educateur;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparation = app(PreparationConseils::class);
        $this->programmation = app(ProgrammationConseils::class);
        $this->trimestre = Periode::query()->where('annee_scolaire_id', $this->annee->id)->orderBy('ordre')->firstOrFail();

        $type = fn (string $code) => TypeEvaluation::query()->where('code', $code)->value('id');
        $ie = $this->evaluation(['type_evaluation_id' => $type('IE'), 'date_evaluation' => '2026-10-05']);
        $ds = $this->evaluation(['type_evaluation_id' => $type('DS'), 'date_evaluation' => '2026-10-12']);
        $esp = $this->evaluation(['matiere_id' => $this->espagnol->id, 'type_evaluation_id' => $type('IE'), 'date_evaluation' => '2026-10-06']);
        [$adou, $brou, $coulibaly] = $this->eleves;
        $notes = app(Notes::class);
        // Mathématiques (coef. 4) : Adou 13,33 ; Brou 12 ; Coulibaly 6,67. Espagnol (coef. 2) : Brou 15.
        // Moyennes générales : Adou 13,33 ; Brou 13,00 ; Coulibaly 6,67.
        foreach ([[$adou, '12', '14'], [$brou, '16', '10'], [$coulibaly, '8', '6']] as [$eleve, $interro, $devoir]) {
            $notes->saisir($ie, $eleve, $interro, $this->professeur);
            $notes->saisir($ds, $eleve, $devoir, $this->professeur);
        }
        $notes->saisir($esp, $brou, '15', $this->professeur);

        $personnels = app(Personnels::class);
        $base = ['sexe' => 'M', 'statut_contrat' => 'permanent'];
        $proviseur = $personnels->creer(['nom' => 'Yao', 'prenoms' => 'Konan', 'telephone' => '0102030401', 'fonction' => 'direction'] + $base, []);
        $this->educateur = $personnels->creer(['nom' => 'Ouattara', 'prenoms' => 'Issa', 'telephone' => '0102030403', 'fonction' => 'educateur'] + $base, []);
        $secretaire = $personnels->creer(['nom' => 'Diallo', 'prenoms' => 'Fanta', 'telephone' => '0102030402', 'fonction' => 'administratif', 'sexe' => 'F'] + $base, []);
        $this->sixieme1->forceFill(['professeur_principal_id' => $this->kouassi->id, 'educateur_id' => $this->educateur->id])->save();
        $this->creerUtilisateur($this->entite, 'directeur', ['personnel_id' => $proviseur->id, 'doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);

        $this->travelTo(CarbonImmutable::parse('2026-11-20 08:00'));
        $this->programmation->programmer($this->trimestre, $this->sixieme1, ['date' => '2026-12-10', 'heure' => '15:00', 'lieu' => 'Salle des professeurs'], $this->censeur);
        $this->programmation->composerParDefaut($this->conseil(), $this->censeur);
        $this->programmation->ajouterMembre($this->conseil(), ['qualite' => 'secretaire', 'personnel_id' => $secretaire->id], $this->censeur);
        // Mme Kouassi est professeure principale (mathématiques) et professeure d'espagnol de la classe.
        $this->programmation->ajouterMembre($this->conseil(), ['qualite' => 'enseignant', 'personnel_id' => $this->kouassi->id, 'matiere_id' => $this->espagnol->id], $this->censeur);
    }

    private function conseil(): ConseilClasse
    {
        return ConseilClasse::query()->where('periode_id', $this->trimestre->id)->where('classe_id', $this->sixieme1->id)->firstOrFail();
    }

    private function membre(QualiteMembre $qualite): MembreConseil
    {
        return MembreConseil::query()->where('conseil_classe_id', $this->conseil()->id)->where('qualite', $qualite)->firstOrFail();
    }

    private function refus(callable $action, string $message): void
    {
        try {
            $action();
            $this->fail("Refus attendu : $message");
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString($message, $erreur->getMessage());
        }
    }

    public function test_statistiques_de_preparation_issues_du_moteur(): void
    {
        $s = $this->preparation->synthese($this->conseil());

        $this->assertSame([3, 3], [$s['effectif'], $s['classes']]);
        // Moyenne de la classe sur les moyennes imprimées (13,33 + 13,00 + 6,66) / 3 = 10,996…, arrondi par défaut (D14).
        $this->assertSame(['10.99', '13.33', '6.66', 2, '66.6'], [$s['general']['moyenne'], $s['general']['plus_forte'], $s['general']['plus_faible'], $s['general']['au_moins_10'], $s['general']['taux']]);
        $this->assertSame([1, 0, 0, 2, 0, 0], array_column($s['tranches'], 'nombre'));
        $this->assertSame([1, 2], [$s['par_sexe']['M']['effectif'], $s['par_sexe']['F']['effectif']]);
        $this->assertSame(1, $s['par_sexe']['F']['au_moins_10']);

        $maths = collect($s['matieres'])->firstWhere('matiere', $this->maths->libelle);
        $this->assertSame(['66.6', false], [$maths['taux'], $maths['faible']]);
        $this->assertSame('100.0', collect($s['matieres'])->firstWhere('matiere', $this->espagnol->libelle)['taux']);

        $this->assertSame([$this->eleves[2]->id], array_map(fn ($r) => $r['ligne']['inscription']->id, $s['suivi']['difficulte']));
        $this->assertSame([], $s['suivi']['progres'], 'Pas de période précédente : pas d’évolution.');
        $this->assertNull($s['moyenne_precedente']);
        // Le moteur propose ; rien n'est retenu ici.
        $this->assertSame(0, DecisionConseil::query()->count());
    }

    public function test_evolution_par_rapport_a_la_periode_precedente(): void
    {
        $t1 = $this->conseil();
        $t1->update(['statut' => StatutConseil::Preparation]);
        app(ConseilsClasse::class)->valider($t1, $this->censeur);

        $t2 = Periode::query()->where('annee_scolaire_id', $this->annee->id)->where('ordre', 2)->firstOrFail();
        $this->travelTo($t2->date_debut->addDays(10)->setTime(8, 0));
        $ie = $this->evaluation(['date_evaluation' => $t2->date_debut->addDays(3)->toDateString()]);
        $notes = app(Notes::class);
        foreach ([[$this->eleves[0], '10'], [$this->eleves[1], '16'], [$this->eleves[2], '7']] as [$eleve, $note]) {
            $notes->saisir($ie, $eleve, $note, $this->professeur);
        }
        $conseil = app(ConseilsClasse::class)->ouvrir($t2, $this->sixieme1);

        $s = $this->preparation->synthese($conseil);
        $this->assertSame('10.99', $s['moyenne_precedente']);
        $this->assertSame([$this->eleves[1]->id], array_map(fn ($r) => $r['ligne']['inscription']->id, $s['suivi']['progres']));
        $this->assertSame('3.00', $s['suivi']['progres'][0]['ecart']);
        $this->assertSame([$this->eleves[0]->id], array_map(fn ($r) => $r['ligne']['inscription']->id, $s['suivi']['baisse']));
        $this->assertSame('-3.33', $this->preparation->fiche($conseil, $this->eleves[0]->id, $s)['ecart']);

        // D-30 : l'écran écrit les moyennes et les écarts avec la virgule, comme les bulletins.
        $this->connecter($this->censeur, $this->entite);
        Livewire::test(PreparationConseil::class, ['conseil' => $conseil->id])
            ->assertSee('10,99')->assertSee('(+3,00)')->assertDontSee('10.99')
            ->set('onglet', 'eleves')->assertSee('+3,00')->assertSee('-3,33')->assertDontSee('-3.33')
            ->call('ouvrirFiche', $this->eleves[0]->id)->assertSee('(-3,33)');
    }

    public function test_contributions_des_membres(): void
    {
        $pp = $this->membre(QualiteMembre::ProfesseurPrincipal);
        $educateur = $this->membre(QualiteMembre::Educateur);
        $this->refus(fn () => $this->preparation->contribuer($pp, null, null, 'Classe sérieuse.', $this->professeur), 'pas encore convoqué');

        $this->programmation->convoquer($this->conseil(), $this->censeur);
        $this->assertSame(2, $this->preparation->membresPour($this->conseil(), $this->professeur)->count(), 'PP et professeure d’espagnol.');
        $this->assertCount(0, $this->preparation->membresPour($this->conseil(), $this->professeur2));

        $this->preparation->contribuer($pp, null, null, 'Classe sérieuse, mais trois élèves décrochent en géométrie.', $this->professeur);
        $this->preparation->contribuer($pp, null, null, 'Classe sérieuse ; deux élèves décrochent.', $this->professeur);
        $this->assertSame('Classe sérieuse ; deux élèves décrochent.', ContributionConseil::query()->whereNull('inscription_id')->sole()->texte);

        $this->preparation->contribuer($pp, $this->eleves[2]->id, 'difficulte', 'Ne rend pas ses devoirs depuis octobre.', $this->professeur);
        $this->refus(fn () => $this->preparation->contribuer($pp, $this->eleves[1]->id, '', 'Texte', $this->professeur), 'objet du signalement');
        $this->refus(fn () => $this->preparation->contribuer($pp, 999999, 'travail', 'Texte', $this->professeur), 'pas dans la 6e 1');
        $this->refus(fn () => $this->preparation->contribuer($pp, null, null, 'Texte', $this->professeur2), 'qu’en votre nom');
        $this->refus(fn () => $this->preparation->contribuer($this->membre(QualiteMembre::Secretaire), null, null, 'Texte', $this->censeur), 'Seuls les professeurs');

        // Suivi et relance : l'éducateur (sans compte) et la professeure d'espagnol n'ont rien donné.
        $suivi = collect($this->preparation->suiviContributions($this->conseil()));
        $this->assertSame([true, false, false], $suivi->map(fn ($s) => $s['observation'] !== null)->all());
        $this->assertSame(1, $suivi->first()['signalements']);
        // La relance s'ouvre dès la convocation : plus besoin de « lancer la préparation ».
        $this->assertSame(1, $this->preparation->relancer($this->conseil(), $this->censeur), 'Seule Mme Kouassi a un compte.');
        $this->assertSame('mes-conseils', $this->professeur->notifications()->where('data->titre', 'Rappel : conseil de classe')->sole()->data['route']);
        $this->refus(fn () => $this->preparation->relancer($this->conseil(), $this->professeur), 'Votre rôle');

        // Fiche d'examen : le signalement y figure.
        $fiche = $this->preparation->fiche($this->conseil(), $this->eleves[2]->id, $this->preparation->synthese($this->conseil()));
        $this->assertSame(['Ne rend pas ses devoirs depuis octobre.'], $fiche['signalements']->pluck('texte')->all());
        $this->assertSame('6.66', $fiche['ligne']['moyenne']);

        // Un texte vide retire ; la séance commencée ferme les contributions écrites.
        $this->preparation->contribuer($pp, $this->eleves[2]->id, 'difficulte', '', $this->professeur);
        $this->assertSame(0, ContributionConseil::query()->whereNotNull('inscription_id')->count());
        $this->conseil()->update(['statut' => StatutConseil::EnCours]);
        $this->refus(fn () => $this->preparation->relancer($this->conseil(), $this->censeur), 'l’ouverture de la séance');
        $this->refus(fn () => $this->preparation->contribuer($educateur, null, null, 'Texte', $this->professeur), 'qu’en votre nom');
        $this->refus(fn () => $this->preparation->contribuer($pp, null, null, 'Texte', $this->professeur), 'de vive voix');
    }

    public function test_ecrans_et_droits(): void
    {
        $this->programmation->convoquer($this->conseil(), $this->censeur);
        $pp = $this->membre(QualiteMembre::ProfesseurPrincipal);

        // La professeure contribue depuis « Mes conseils ».
        $this->connecter($this->professeur, $this->entite);
        $this->get(route('mes-conseils'))->assertOk()->assertSee('6e 1')->assertSee('Professeur principal');
        $this->assertContains('mes-conseils', array_column(Menu::secondaires($this->professeur), 'cle'), 'Dans « Aussi » : trois conseils par an.');
        Livewire::test(MesConseils::class)
            ->set('observations.'.$pp->id, 'Bonne dynamique de groupe.')->call('enregistrerObservation', $pp->id)->assertHasNoErrors()
            ->call('ouvrirSignalement', $pp->id, $this->eleves[2]->id)->assertSee('Signaler · COULIBALY Sali')
            ->set('signalement.rubrique', 'difficulte')->set('signalement.texte', 'Absente aux deux derniers devoirs.')
            ->call('enregistrerSignalement')->assertHasNoErrors()->assertSee('Absente aux deux derniers devoirs.');
        $this->get(route('conseils.preparation', $this->conseil()->id))->assertForbidden();

        // Le censeur prépare la séance.
        $this->connecter($this->censeur, $this->entite);
        $this->get(route('conseils.preparation', $this->conseil()->id))->assertOk()
            ->assertSee('Moins de 8,5')->assertSee('Élèves en difficulté (moins de 10) · 1')->assertSee('COULIBALY Sali');
        Livewire::test(PreparationConseil::class, ['conseil' => $this->conseil()->id])
            ->set('onglet', 'contributions')->assertSee('Bonne dynamique de groupe.')->assertSee('En attente')
            ->set('onglet', 'eleves')->call('ouvrirFiche', $this->eleves[2]->id)->assertSee('Absente aux deux derniers devoirs.')
            ->assertSee('Le conseil décide en séance.');
        $this->get(route('conseils.seance', $this->conseil()->id))->assertSee(route('conseils.preparation', $this->conseil()->id), false);

        // Secrétariat et surveillance générale consultent ; un compte sans rôle de conseil, non.
        foreach (['secretaire', 'surveillant'] as $role) {
            $this->connecter($this->creerUtilisateur($this->entite, $role, ['doit_changer_mdp' => false]), $this->entite);
            $this->get(route('conseils.preparation', $this->conseil()->id))->assertOk();
        }
        $this->connecter($this->creerUtilisateur($this->entite, 'comptable', ['doit_changer_mdp' => false]), $this->entite);
        $this->get(route('mes-conseils'))->assertForbidden();
        $this->get(route('conseils.preparation', $this->conseil()->id))->assertForbidden();
    }
}
