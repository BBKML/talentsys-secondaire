<?php

namespace Tests\Feature\Evaluations;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Modeles\Bulletin;
use App\Domaine\Evaluations\Modeles\DispenseMatiere;
use App\Domaine\Evaluations\Modeles\Evaluation;
use App\Domaine\Evaluations\Modeles\MoyenneBulletin;
use App\Domaine\Evaluations\Services\ConseilsClasse;
use App\Domaine\Evaluations\Services\DispensesMatiere;
use App\Domaine\Evaluations\Services\Notes;
use App\Domaine\Evaluations\Services\Resultats;
use App\Domaine\Evaluations\Services\StatistiquesResultats;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Services\Programmes;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Periode;
use App\Domaine\Socle\Services\Parametres;
use App\Livewire\Eleves\DispensesEleve;
use App\Livewire\Evaluations\SaisieNotes;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use ReflectionMethod;
use Spatie\Permission\PermissionRegistrar;

/**
 * S2-05 : dispense d'une matière à l'année ou sur une période. L'élève apparaît « Dispensé »,
 * l'enseignant ne peut pas le noter, la matière sort du calcul (ni note ni coefficient, sans
 * effet sur le seuil « non classé »), le bulletin affiche « Dispensé » ; une dispense se lève.
 *
 * Brou (hispaniste) : Mathématiques 12 (coef. 4), Espagnol 15 (coef. 2).
 */
class DispensesMatiereTest extends EvaluationsTestCase
{
    private User $super;

    private DispensesMatiere $dispenses;

    /** @var Collection<int, Periode> */
    private Collection $trimestres;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stockageIsole();
        $this->super = $this->creerUtilisateur($this->entite, 'super_administrateur', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $this->dispenses = app(DispensesMatiere::class);
        $this->trimestres = Periode::query()->where('annee_scolaire_id', $this->annee->id)->orderBy('ordre')->get();
    }

    private function brou(): Inscription
    {
        return $this->eleves[1];
    }

    private function notesDuPremierTrimestre(bool $espagnol = true): void
    {
        $maths = $this->evaluation();
        app(Notes::class)->saisir($maths, $this->brou(), '12', $this->professeur);
        if ($espagnol) {
            $esp = $this->evaluation(['matiere_id' => $this->espagnol->id, 'date_evaluation' => '2026-10-06']);
            app(Notes::class)->saisir($esp, $this->brou(), '15', $this->professeur);
        }
    }

    /** @return array<string, mixed> */
    private function ligneDeBrou(Periode $periode): array
    {
        return collect(app(Resultats::class)->classe($this->sixieme1, $periode)['eleves'])->first(fn (array $l) => $l['inscription']->id === $this->brou()->id);
    }

    public function test_moyenne_generale_avec_la_matiere_dispensee_a_l_annee(): void
    {
        $this->notesDuPremierTrimestre();
        $this->assertSame('13.00', $this->ligneDeBrou($this->trimestres[0])['moyenne'], 'Sans dispense : (12 × 4 + 15 × 2) / 6 = 13.');

        $this->dispenses->accorder($this->brou(), $this->espagnol, null, 'certificat_medical', 'Certificat du Dr Koné', null, $this->super);

        $ligne = $this->ligneDeBrou($this->trimestres[0]);
        $this->assertSame('12.00', $ligne['moyenne'], 'Avec dispense : 12 × 4 / 4 = 12, l’espagnol sort du calcul.');
        $this->assertSame('4', rtrim(rtrim($ligne['coefficients'], '0'), '.'), 'Le coefficient de l’espagnol ne compte plus.');
        $this->assertArrayNotHasKey($this->espagnol->id, $ligne['matieres']);
        $this->assertSame([$this->espagnol->id], $ligne['dispenses']);
        $this->assertTrue($ligne['classe']);
    }

    public function test_dispense_sans_note_ne_rend_pas_non_classe(): void
    {
        $this->notesDuPremierTrimestre(espagnol: false);
        // Seuil de classement à 100 % des coefficients : sans note d'espagnol, Brou n'est pas classé…
        app(Parametres::class)->definir('evaluations.classement.seuil', '100', $this->entite->id);
        $this->assertFalse($this->ligneDeBrou($this->trimestres[0])['classe']);

        // … dispensé, il l'est : la matière retirée ne pèse plus sur le seuil.
        $this->dispenses->accorder($this->brou(), $this->espagnol, null, 'autre', 'Inscrit tardivement à l’option', null, $this->super);
        $this->assertTrue($this->ligneDeBrou($this->trimestres[0])['classe']);
    }

    public function test_dispense_partielle_sur_un_trimestre(): void
    {
        $this->notesDuPremierTrimestre();
        $this->dispenses->accorder($this->brou(), $this->espagnol, $this->trimestres[0], 'certificat_medical', null, null, $this->super);

        $this->assertSame('12.00', $this->ligneDeBrou($this->trimestres[0])['moyenne']);

        // Au deuxième trimestre, Brou suit de nouveau l'espagnol et se note.
        $this->travelTo($this->trimestres[1]->date_debut->addDays(10)->setTime(8, 0));
        $esp = $this->evaluation(['matiere_id' => $this->espagnol->id, 'date_evaluation' => $this->trimestres[1]->date_debut->addDays(10)->toDateString()]);
        $this->assertNotNull(app(Notes::class)->saisir($esp, $this->brou(), '14', $this->professeur));
        $this->assertArrayHasKey($this->espagnol->id, $this->ligneDeBrou($this->trimestres[1])['matieres']);
    }

    public function test_l_enseignant_ne_peut_pas_noter_un_eleve_dispense(): void
    {
        $this->dispenses->accorder($this->brou(), $this->espagnol, null, 'certificat_medical', null, null, $this->super);
        $esp = $this->evaluation(['matiere_id' => $this->espagnol->id, 'date_evaluation' => '2026-10-06']);

        try {
            app(Notes::class)->saisir($esp, $this->brou(), '15', $this->professeur);
            $this->fail('Note refusée pour un élève dispensé.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('dispensé d’Espagnol', $erreur->getMessage());
        }

        $this->connecter($this->professeur, $this->entite);
        Livewire::test(SaisieNotes::class, ['evaluation' => $esp->id])
            ->assertSee('Dispensé de la matière')
            ->assertSee('1 note saisie sur 1 · 0 absent · 1 dispensé', false)
            ->call('enregistrerNote', $this->brou()->id, '15', 'ecran')
            ->assertReturned(fn ($r) => $r['ok'] === false && str_contains($r['message'], 'dispensé'));
    }

    public function test_bulletin_affiche_dispense_sans_note_ni_rang(): void
    {
        $conduite = Matiere::query()->where('code', 'COND')->firstOrFail();
        app(Programmes::class)->definirCoefficient($this->annee, $conduite, Niveau::query()->where('code', '6e')->firstOrFail(), null, '1');
        $this->notesDuPremierTrimestre();
        foreach ([$this->eleves[0], $this->eleves[2]] as $eleve) {
            app(Notes::class)->saisir(Evaluation::query()->where('matiere_id', $this->maths->id)->firstOrFail(), $eleve, '10', $this->professeur);
        }
        $this->dispenses->accorder($this->brou(), $this->espagnol, null, 'certificat_medical', null, null, $this->super);

        $this->connecter($this->censeur, $this->entite);
        $conseil = app(ConseilsClasse::class)->ouvrir($this->trimestres[0], $this->sixieme1);
        foreach ($this->eleves as $eleve) {
            app(ConseilsClasse::class)->enregistrer($conseil, $eleve, 'note_conduite', '15', $this->censeur);
        }
        app(ConseilsClasse::class)->valider($conseil, $this->censeur);

        $lignes = collect(Bulletin::query()->where('inscription_id', $this->brou()->id)->sole()->donnees['contenu']['groupes'])->flatMap(fn (array $g) => $g['lignes']);
        $espagnol = $lignes->firstWhere('matiere', 'Espagnol');
        $this->assertNotNull($espagnol);
        $this->assertSame(['Dispensé', '—', null, null], [$espagnol['moyenne'], $espagnol['coefficient'], $espagnol['points'], $espagnol['rang']]);

        // Audit B-02 : les mêmes moyennes en nombres, « Dispensé » en état.
        $deBrou = fn () => MoyenneBulletin::query()->whereHas('bulletin', fn ($q) => $q->where('inscription_id', $this->brou()->id))->get()->keyBy('matiere_id');
        $sienne = $deBrou();
        $this->assertSame([MoyenneBulletin::DISPENSE, null, null], [$sienne[$this->espagnol->id]->etat, $sienne[$this->espagnol->id]->moyenne, $sienne[$this->espagnol->id]->coefficient]);
        $this->assertSame([MoyenneBulletin::NOTEE, '12.00', '4.00', 1], [$sienne[$this->maths->id]->etat, $sienne[$this->maths->id]->moyenne, $sienne[$this->maths->id]->coefficient, $sienne[$this->maths->id]->rang]);

        // Les statistiques par matière ne butent plus sur « Dispensé » (elles relisaient le texte imprimé).
        $statistiques = app(StatistiquesResultats::class);
        $parMatiere = collect($statistiques->parMatiere($statistiques->bulletins($this->annee, $this->trimestres[0]), $this->entite->id))->keyBy('matiere');
        $this->assertSame(3, $parMatiere[$this->maths->libelle]['effectif']);
        $this->get(route('resultats', ['periode' => $this->trimestres[0]->id]))->assertOk()->assertSee($this->maths->libelle);

        // La reprise des bulletins déjà générés (migration 000069) relit le JSON et retrouve les mêmes lignes.
        $colonnes = ['entite_id', 'bulletin_id', 'matiere_id', 'facultative', 'etat', 'coefficient', 'moyenne', 'rang', 'ex_aequo', 'enseignant', 'personnel_id'];
        $generees = DB::table('moyennes_bulletin')->orderBy('bulletin_id')->orderBy('matiere_id')->get($colonnes)->map(fn ($l) => (array) $l)->all();
        $this->assertNotEmpty($generees);
        DB::table('moyennes_bulletin')->delete();
        $migration = require database_path('migrations/2027_01_11_000069_moyennes_bulletin.php');
        (new ReflectionMethod($migration, 'reprendre'))->invoke($migration);
        $this->assertEquals($generees, DB::table('moyennes_bulletin')->orderBy('bulletin_id')->orderBy('matiere_id')->get($colonnes)->map(fn ($l) => (array) $l)->all());
    }

    public function test_lever_une_dispense_garde_l_historique_et_droits(): void
    {
        $dispense = $this->dispenses->accorder($this->brou(), $this->espagnol, null, 'certificat_medical', null, null, $this->super);
        try {
            $this->dispenses->accorder($this->brou(), $this->espagnol, $this->trimestres[0], 'autre', null, null, $this->super);
            $this->fail('Deux dispenses de la même matière en même temps : refusé.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('déjà dispensé', $erreur->getMessage());
        }

        $this->travelTo(CarbonImmutable::parse('2026-11-20 09:00'));
        $this->dispenses->lever($dispense, CarbonImmutable::parse('2026-11-20'), 'Certificat expiré', $this->super);
        $dispense->refresh();
        $this->assertSame(['2026-11-20', $this->super->id, 'Certificat expiré'], [$dispense->fin?->toDateString(), $dispense->levee_par, $dispense->motif_levee]);
        $this->assertSame(1, DispenseMatiere::query()->count(), 'La dispense levée reste dans l’historique.');
        $this->assertFalse($this->dispenses->estDispense($this->brou()->id, $this->espagnol->id, CarbonImmutable::parse('2026-12-01')));
        $this->assertTrue($this->dispenses->estDispense($this->brou()->id, $this->espagnol->id, CarbonImmutable::parse('2026-10-01')));

        try {
            $dispense->delete();
            $this->fail('Une dispense ne se supprime pas.');
        } catch (RegleMetierException) {
        }

        $secretaire = $this->creerUtilisateur($this->entite, 'secretaire', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        try {
            $this->dispenses->accorder($this->eleves[0], $this->maths, null, 'autre', null, null, $secretaire);
            $this->fail('Sans le droit « eleves.dispenser » : refusé.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('droit', $erreur->getMessage());
        }

        // Sprint 2.1 : le censeur et le directeur ont le droit (décision du client).
        foreach (['censeur', 'directeur'] as $role) {
            $compte = $this->creerUtilisateur($this->entite, $role, ['doit_changer_mdp' => false]);
            app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
            $this->assertTrue($compte->can('eleves.dispenser'), "Le rôle $role peut dispenser.");
        }

        // Écran : depuis la fiche de l'élève.
        $this->connecter($this->super, $this->entite);
        Livewire::test(DispensesEleve::class, ['inscription' => $this->eleves[0]->id])
            ->call('ouvrir')
            ->set('form.matiere_id', (string) $this->maths->id)
            ->set('form.periode_id', (string) $this->trimestres[0]->id)
            ->set('form.motif', 'certificat_medical')
            ->call('accorder')
            ->assertHasNoErrors()
            ->assertSee('Mathématiques');
        $this->assertTrue($this->dispenses->estDispense($this->eleves[0]->id, $this->maths->id, $this->trimestres[0]->date_fin));
    }
}
