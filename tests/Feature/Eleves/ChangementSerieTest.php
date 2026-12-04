<?php

namespace Tests\Feature\Eleves;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\MouvementClasse;
use App\Domaine\Eleves\Services\Mouvements;
use App\Domaine\Evaluations\Modeles\TypeEvaluation;
use App\Domaine\Evaluations\Services\Evaluations;
use App\Domaine\Evaluations\Services\Notes;
use App\Domaine\Evaluations\Services\Resultats;
use App\Domaine\Finances\Enums\EtatObligation;
use App\Domaine\Finances\Modeles\TypeFrais;
use App\Domaine\Finances\Services\Tarifs;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Serie;
use App\Domaine\Pedagogie\Services\Affectations;
use App\Domaine\Pedagogie\Services\Classes;
use App\Domaine\Pedagogie\Services\Programmes;
use App\Domaine\Socle\Enums\StatutDemande;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\DemandeValidation;
use App\Domaine\Socle\Modeles\Periode;
use App\Domaine\Socle\Services\DemandesValidation;
use App\Livewire\Eleves\FicheEleve;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * ELV-13 (v1.1) : changement de série demandé par le secrétariat, validé par le directeur
 * (« À valider »). CA-ELV-06 : un élève qui passe de 1ère A2 à 1ère D le 10 janvier garde ses
 * notes du 1er trimestre ; son bulletin du 2e trimestre suit le programme de 1ère D (RG-ELV-09).
 * Scolarité : 150 000 F en 1ère A2, 180 000 F en 1ère D (RG-ELV-06).
 */
class ChangementSerieTest extends EvaluationsTestCase
{
    private Classe $premiereA2;

    private Classe $premiereD;

    private User $directeur;

    private Inscription $awa;

    protected function setUp(): void
    {
        parent::setUp();
        $premiere = Niveau::query()->where('code', '1ère')->firstOrFail();
        $a2 = Serie::query()->where('code', 'A2')->firstOrFail();
        $d = Serie::query()->where('code', 'D')->firstOrFail();
        $classes = app(Classes::class);
        $this->premiereA2 = $classes->creerGroupe($this->annee, $premiere, $a2, 1, 50)->first();
        $this->premiereD = $classes->creerGroupe($this->annee, $premiere, $d, 1, 50)->first();

        // 1ère A2 : maths (coef. 2) et espagnol (coef. 3) ; 1ère D : maths (coef. 4), sans espagnol.
        $programmes = app(Programmes::class);
        $programmes->definirCoefficient($this->annee, $this->maths, $premiere, $a2, '2');
        $programmes->definirCoefficient($this->annee, $this->espagnol, $premiere, $a2, '3');
        $programmes->definirCoefficient($this->annee, $this->maths, $premiere, $d, '4');
        $affectations = app(Affectations::class);
        $affectations->affecter($this->premiereA2, $this->maths, $this->kouassi);
        $affectations->affecter($this->premiereA2, $this->espagnol, $this->kouassi);
        $affectations->affecter($this->premiereD, $this->maths, $this->kouassi);

        app(Tarifs::class)->enregistrer($this->annee, TypeFrais::query()->where('code', 'SCO')->firstOrFail(), [
            ['montant' => 150000],
            ['niveau_id' => $premiere->id, 'serie_id' => $d->id, 'montant' => 180000],
        ]);

        $this->awa = $this->inscrire(['identite' => ['nom' => 'Koné', 'prenoms' => 'Awa', 'sexe' => 'F', 'date_naissance' => '2010-06-06'], 'responsables' => [['telephone' => '0708080808']], 'options' => [$this->lv2Espagnol->id]], $this->premiereA2);
        $this->directeur = $this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
    }

    private function noter(Classe $classe, string $date, string $matiere, string $note): void
    {
        $evaluations = app(Evaluations::class);
        $evaluation = $evaluations->creer([
            'classe_id' => $classe->id, 'matiere_id' => $matiere === 'ESP' ? $this->espagnol->id : $this->maths->id,
            'type_evaluation_id' => TypeEvaluation::query()->where('code', 'IE')->value('id'),
            'date_evaluation' => $date, 'bareme' => '20',
        ], $this->professeur);
        app(Notes::class)->saisir($evaluation, $this->awa->fresh(), $note, $this->professeur);
        $evaluations->terminer($evaluation, $this->professeur);
    }

    private function scolarite(): int
    {
        return (int) $this->awa->fresh()->obligations()->where('etat', EtatObligation::Active)
            ->whereHas('typeFrais', fn ($q) => $q->where('code', 'SCO'))->sum('montant_brut');
    }

    private function demander(string $date = '2027-01-10', string $motif = 'Réorientation conseillée par le conseil'): MouvementClasse
    {
        return app(Mouvements::class)->demanderChangementSerie($this->awa->fresh(), $this->premiereD, CarbonImmutable::parse($date), $motif, $this->secretaire);
    }

    private function demande(MouvementClasse $mouvement): DemandeValidation
    {
        return DemandeValidation::query()->findOrFail($mouvement->demande_validation_id);
    }

    public function test_ca_elv_06_l_eleve_garde_ses_notes_du_1er_trimestre_et_suit_le_programme_de_1ere_d_ensuite(): void
    {
        $this->noter($this->premiereA2, '2026-10-05', 'MATH', '12');
        $this->noter($this->premiereA2, '2026-10-06', 'ESP', '15');
        $this->assertSame(150000, $this->scolarite());

        $this->travelTo(CarbonImmutable::parse('2027-01-12 09:00'));
        $mouvement = $this->demander();
        $this->assertSame($this->premiereA2->id, $this->awa->fresh()->classe_id, 'Rien ne change avant la décision du directeur.');

        app(DemandesValidation::class)->decider($this->demande($mouvement), $this->directeur, true);

        $this->assertSame(MouvementClasse::EFFECTUE, $mouvement->fresh()->statut);
        $this->assertSame($this->premiereD->id, $this->awa->fresh()->classe_id);
        $this->assertSame(180000, $this->scolarite(), 'Frais recalculés sur la grille de la 1ère D.');

        $this->noter($this->premiereD, '2027-01-20', 'MATH', '14');
        $resultats = app(Resultats::class);
        [$t1, $t2] = Periode::query()->where('annee_scolaire_id', $this->annee->id)->orderBy('ordre')->take(2)->get()->all();

        $premier = collect($resultats->classe($this->premiereA2, $t1)['eleves'])->firstWhere('inscription.id', $this->awa->id);
        $this->assertNotNull($premier, 'Au 1er trimestre, Awa reste en 1ère A2.');
        $this->assertSame('12.00', $premier['matieres'][$this->maths->id]['moyenne']);
        $this->assertSame('15.00', $premier['matieres'][$this->espagnol->id]['moyenne']);

        $second = collect($resultats->classe($this->premiereD, $t2)['eleves'])->firstWhere('inscription.id', $this->awa->id);
        $this->assertNotNull($second, 'Au 2e trimestre, Awa est en 1ère D.');
        $this->assertSame([$this->maths->id], array_keys($second['matieres']), 'L’espagnol n’est pas au programme de 1ère D.');
        $this->assertSame('14.00', $second['matieres'][$this->maths->id]['moyenne']);
        $this->assertNull(collect($resultats->classe($this->premiereA2, $t2)['eleves'])->firstWhere('inscription.id', $this->awa->id));
    }

    public function test_elv_13_refus_motif_et_controles(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-12 09:00'));
        $mouvements = app(Mouvements::class);
        foreach ([
            'motif' => fn () => $this->demander(motif: ''),
            'même série' => fn () => $mouvements->demanderChangementSerie($this->eleves[0], $this->sixieme2, CarbonImmutable::parse('2027-01-10'), 'Motif', $this->secretaire),
            'autre niveau' => fn () => $mouvements->demanderChangementSerie($this->eleves[0], $this->premiereD, CarbonImmutable::parse('2027-01-10'), 'Motif', $this->secretaire),
            'enseignant' => fn () => $mouvements->demanderChangementSerie($this->awa, $this->premiereD, CarbonImmutable::parse('2027-01-10'), 'Motif', $this->professeur),
        ] as $cas => $action) {
            try {
                $action();
                $this->fail("Refus attendu : $cas.");
            } catch (RegleMetierException) {
            }
        }

        $mouvement = $this->demander();
        try {
            $this->demander();
            $this->fail('Une seule demande en attente par élève.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('attend déjà', $erreur->getMessage());
        }
        try {
            app(DemandesValidation::class)->decider($this->demande($mouvement), $this->secretaire, true);
            $this->fail('La secrétaire ne valide pas sa propre demande.');
        } catch (RegleMetierException) {
        }

        app(DemandesValidation::class)->decider($this->demande($mouvement), $this->directeur, false, 'Avis défavorable du conseil');
        $this->assertSame(MouvementClasse::REFUSE, $mouvement->fresh()->statut);
        $this->assertSame(StatutDemande::Refusee, $this->demande($mouvement)->statut);
        $this->assertSame($this->premiereA2->id, $this->awa->fresh()->classe_id);
        $this->assertSame(150000, $this->scolarite());
        $this->assertSame(0, $this->awa->fresh()->mouvements()->count(), 'Une demande refusée ne compte pas comme changement de classe.');
    }

    public function test_elv_13_demande_depuis_la_fiche_puis_historique(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-12 09:00'));
        $this->connecter($this->secretaire, $this->entite);

        Livewire::test(FicheEleve::class, ['eleve' => $this->awa->eleve_id])
            ->call('ouvrirChangementSerie')
            ->assertSee($this->premiereD->nom)
            ->set('mouvement.classe', $this->premiereD->id)->set('mouvement.date', '2027-01-10')->set('mouvement.motif', 'Réorientation')
            ->call('demanderChangementSerie')->assertHasNoErrors()
            ->assertSee('Changement de série demandé');

        $mouvement = MouvementClasse::query()->where('inscription_id', $this->awa->id)->firstOrFail();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        app(DemandesValidation::class)->decider($this->demande($mouvement), $this->directeur, true);

        $this->connecter($this->secretaire, $this->entite);
        Livewire::test(FicheEleve::class, ['eleve' => $this->awa->eleve_id])
            ->assertDontSee('Changement de série demandé')
            ->set('section', 'historique')
            ->assertSee($this->premiereA2->nom.' → '.$this->premiereD->nom.' le 10/01/2027')->assertSee('(changement de série)');
    }
}
