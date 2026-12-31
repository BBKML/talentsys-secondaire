<?php

namespace Tests\Feature\Gestion;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\EmploisDuTemps\Modeles\Creneau;
use App\Domaine\EmploisDuTemps\Services\EmploisDuTemps;
use App\Domaine\Enseignants\Services\HeuresEnseignants;
use App\Domaine\Gestion\Modeles\BulletinPaie;
use App\Domaine\Gestion\Modeles\Contrat;
use App\Domaine\Gestion\Modeles\Grade;
use App\Domaine\Gestion\Services\Contrats;
use App\Domaine\Gestion\Services\Grades;
use App\Domaine\Gestion\Services\Paie;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Services\Affectations;
use App\Domaine\Pedagogie\Services\Programmes;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Livewire\Classes\ListePersonnel;
use App\Livewire\Gestion\PersonnelPaie;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * Grades du personnel et taux horaire du lycée (demande du 30/12/2026, écoles privées) : le grade propose
 * les montants du contrat, un nouveau tarif ne s'applique qu'aux personnes choisies, les heures du lycée se
 * paient à leur taux. M. Bamba a maths en 6e 2 (07:30) et en 2nde (créneau suivant) le mardi, 55 minutes.
 */
class GradesTest extends EvaluationsTestCase
{
    private User $comptable;

    private User $directeur;

    private Classe $seconde;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stockageIsole();
        $this->seconde = $this->sixieme2->replicate();
        $niveau = Niveau::query()->where('code', '2nde')->firstOrFail();
        $serie = $niveau->series()->firstOrFail();
        $this->seconde->forceFill(['nom' => '2nde Z', 'niveau_id' => $niveau->id, 'serie_id' => $serie->id])->save();
        app(Programmes::class)->definirCoefficient($this->annee, $this->maths, $niveau, $serie, '4');
        app(Affectations::class)->affecter($this->seconde, $this->maths, $this->bamba);
        $this->comptable = $this->creerUtilisateur($this->entite, 'comptable', ['doit_changer_mdp' => false]);
        $this->directeur = $this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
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

    /** @param  array<string, string>  $valeurs */
    private function grade(array $valeurs = []): Grade
    {
        return app(Grades::class)->enregistrer(null, $valeurs + ['libelle' => 'Professeur certifié', 'salaire_base' => '250 000', 'taux_horaire' => '3000', 'taux_horaire_lycee' => '4000'], $this->comptable);
    }

    public function test_le_grade_remplit_le_contrat_et_reste_modifiable_pour_une_personne(): void
    {
        $this->refus(fn () => app(Grades::class)->enregistrer(null, ['libelle' => 'A', 'salaire_base' => '1'], $this->directeur), 'Seul le comptable');
        $this->refus(fn () => $this->grade(['salaire_base' => '', 'taux_horaire' => '', 'taux_horaire_lycee' => '']), 'salaire de base du grade');
        $this->refus(fn () => $this->grade(['taux_horaire' => '']), 'd’abord le taux horaire');
        $grade = $this->grade();
        $this->refus(fn () => $this->grade(), 'existe déjà');

        // À l'écran : le grade remplit le salaire ; le comptable peut le changer.
        $this->connecter($this->comptable, $this->entite);
        Livewire::test(PersonnelPaie::class)->call('nouveauContrat')
            ->set('contrat.personnel_id', (string) $this->kouassi->id)->set('contrat.grade_id', (string) $grade->id)
            ->assertSet('contrat.salaire_base', '250000')
            ->set('contrat.type', 'vacation')->assertSet('contrat.taux_horaire', '3000')->assertSet('contrat.taux_horaire_lycee', '4000')
            ->set('contrat.type', 'permanent')->set('contrat.salaire_base', '275000')
            ->call('enregistrerContrat')->assertHasNoErrors()->assertSee('Professeur certifié');
        $contrat = Contrat::query()->where('personnel_id', $this->kouassi->id)->sole();
        $this->assertSame([275000, null, $grade->id], [$contrat->salaire_base, $contrat->taux_horaire_lycee, $contrat->grade_id]);

        // Montant laissé vide : celui du grade. Un grade retiré ne se choisit plus, mais reste à qui l'a déjà.
        $vacation = app(Contrats::class)->enregistrer($this->bamba, null, ['type' => 'vacation', 'date_debut' => '2026-09-01', 'grade_id' => $grade->id], $this->comptable);
        $this->assertSame([3000, 4000], [$vacation->taux_horaire, $vacation->taux_horaire_lycee]);
        $texte = view('pdf.gestion.contrat', ['contrat' => $vacation->load(['personnel', 'grade']), 'entite' => $this->entite, 'signature' => null, 'cachet' => null,
            'police' => fn (string $fichier) => resource_path('fonts/'.$fichier)])->render();
        $this->assertStringContainsString('par heure au collège et de', $texte);
        $this->assertStringContainsString('au grade de « Professeur certifié »', $texte);
        $this->assertStringNotContainsString('@if', $texte);
        app(Grades::class)->basculer($grade, $this->comptable);
        app(Contrats::class)->enregistrer($this->bamba, $vacation, ['type' => 'vacation', 'date_debut' => '2026-09-01', 'grade_id' => $grade->id, 'taux_horaire' => '3500'], $this->comptable);
        $this->assertSame([3500, null, $grade->id], [$vacation->fresh()->taux_horaire, $vacation->fresh()->taux_horaire_lycee, $vacation->fresh()->grade_id]);
        app(Contrats::class)->cloturer($vacation->fresh(), Contrat::TERMINE, '2026-09-30', null, $this->comptable);
        $this->refus(fn () => app(Contrats::class)->enregistrer($this->bamba, null, ['type' => 'vacation', 'date_debut' => '2026-10-01', 'grade_id' => $grade->id], $this->comptable), 'grade de la liste');

        $this->assertStringStartsWith('%PDF', app(Contrats::class)->pdfContrat($contrat, $this->directeur));
    }

    public function test_un_nouveau_tarif_ne_s_applique_qu_aux_personnes_choisies(): void
    {
        $grades = app(Grades::class);
        $grade = $this->grade();
        $donnees = ['type' => 'permanent', 'date_debut' => '2026-09-01', 'grade_id' => $grade->id];
        $kouassi = app(Contrats::class)->enregistrer($this->kouassi, null, $donnees, $this->comptable);
        $bamba = app(Contrats::class)->enregistrer($this->bamba, null, $donnees, $this->comptable);
        $this->assertCount(0, $grades->ecarts($grade, $this->comptable));

        $this->connecter($this->comptable, $this->entite);
        $ecran = Livewire::test(PersonnelPaie::class, ['onglet' => 'grades'])->call('modifierGrade', $grade->id)
            ->set('grade.salaire_base', '260000')->call('enregistrerGrade')->assertSet('panneau', 'ecarts')
            ->assertSee($this->kouassi->nomComplet())->assertSee($this->bamba->nomComplet());
        $this->assertSame([250000, 250000], [$kouassi->fresh()->salaire_base, $bamba->fresh()->salaire_base], 'Rien ne change sans confirmation.');
        $ecran->call('appliquerGrade')->assertHasErrors('panneau')
            ->set('aAligner', [(string) $kouassi->id])->call('appliquerGrade')->assertHasNoErrors()->assertSet('panneau', null);
        $this->assertSame([260000, 250000], [$kouassi->fresh()->salaire_base, $bamba->fresh()->salaire_base]);

        // Un contrat sans ce grade ne se modifie pas par ce chemin, même demandé.
        $autre = $this->grade(['libelle' => 'Professeur licencié', 'salaire_base' => '200000']);
        $this->assertSame(0, $grades->appliquer($autre, [$bamba->id], $this->comptable));
        $this->refus(fn () => $grades->appliquer($grade->fresh(), [$bamba->id], $this->directeur), 'Seul le comptable');
        // RG-GES-06 : les montants n'entrent pas dans le journal d'audit.
        $this->assertDatabaseMissing('journal_audit', ['sujet_type' => 'grade', 'apres->salaire_base' => 260000]);
    }

    public function test_les_heures_du_lycee_se_paient_a_leur_taux(): void
    {
        $emplois = app(EmploisDuTemps::class);
        $emplois->creneauxHabituels($this->entite->id, $this->censeur);
        $creneaux = Creneau::query()->orderBy('heure_debut')->limit(2)->get();
        $emploi = $emplois->creer(['libelle' => 'Emploi du temps', 'valide_du' => '2026-09-07'], $this->entite->id, $this->censeur);
        foreach ([$this->sixieme2, $this->seconde] as $rang => $classe) {
            $emplois->placer($emploi, ['classe_id' => $classe->id, 'matiere_id' => $this->maths->id, 'jour' => 2, 'creneau_id' => $creneaux[$rang]->id], $this->censeur);
        }
        $emplois->publier($emploi, $this->censeur);
        $contrat = app(Contrats::class)->enregistrer($this->bamba, null, ['type' => 'vacation', 'date_debut' => '2026-09-01', 'taux_horaire' => '3000'], $this->comptable);
        $this->travelTo(CarbonImmutable::parse('2026-10-02 10:00'));
        foreach (['08', '15'] as $jour) {
            app(HeuresEnseignants::class)->confirmer($this->entite->id, $this->bamba->id, $this->sixieme2->id, $this->maths->id, '2026-09-'.$jour, $creneaux[0]->debut(), $this->censeur);
        }
        app(HeuresEnseignants::class)->confirmer($this->entite->id, $this->bamba->id, $this->seconde->id, $this->maths->id, '2026-09-08', $creneaux[1]->debut(), $this->censeur);
        $minutes = $creneaux->map(fn (Creneau $c) => $c->minutes());
        $this->assertSame([55, 55], $minutes->all());

        // Un seul taux : 165 min × 3 000 F / 60 = 8 250 F.
        $paie = app(Paie::class);
        $paie->preparerVacations('2026-09', $this->comptable);
        $fiche = BulletinPaie::query()->sole();
        $this->assertSame(8250, $fiche->brut);
        $this->assertCount(1, $fiche->lignesHeures());

        // Taux du lycée ajouté ensuite : 110 min × 3 000 / 60 = 5 500 ; 55 min × 4 000 / 60 = 3 667 F.
        // Une retenue ajoutée avant de préparer de nouveau recompte déjà les heures du lycée.
        app(Contrats::class)->enregistrer($this->bamba, $contrat, ['type' => 'vacation', 'date_debut' => '2026-09-01', 'taux_horaire' => '3000', 'taux_horaire_lycee' => '4000'], $this->comptable);
        $fiche = $paie->ajouterRetenue($fiche->fresh(), 'Avance', '167', $this->comptable);
        $this->assertSame([9167, 9000], [$fiche->brut, $fiche->net]);
        $paie->preparerVacations('2026-09', $this->comptable);
        $fiche = $fiche->fresh();
        $this->assertSame([9167, 9000], [$fiche->brut, $fiche->net]);
        $this->assertSame([5500, 3667], array_column($fiche->lignesHeures(), 'montant'));

        $this->connecter($this->comptable, $this->entite);
        Livewire::test(PersonnelPaie::class, ['onglet' => 'vacations'])->set('mois', '2026-09')->call('ouvrirFiche', $fiche->id)
            ->assertSee('Heures au collège')->assertSee('Heures au lycée');
        $fiche = $paie->valider($fiche, $this->directeur);
        $this->assertStringStartsWith('%PDF', $paie->contenu($fiche, $this->directeur));
        $this->assertSame(9167, $paie->rectifier($fiche, 'Contrôle des heures', $this->comptable)->brut);
    }

    public function test_le_grade_sur_la_fiche_du_personnel_seulement_pour_qui_voit_les_contrats(): void
    {
        $grade = $this->grade();
        app(Contrats::class)->enregistrer($this->kouassi, null, ['type' => 'permanent', 'date_debut' => '2026-09-01', 'grade_id' => $grade->id], $this->comptable);
        $this->connecter($this->directeur, $this->entite);
        Livewire::test(ListePersonnel::class)->call('consulter', $this->kouassi->id)->assertSee('Professeur certifié');
        $this->connecter($this->censeur, $this->entite);
        Livewire::test(ListePersonnel::class)->call('consulter', $this->kouassi->id)->assertDontSee('Professeur certifié');
    }
}
