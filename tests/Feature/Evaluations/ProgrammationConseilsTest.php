<?php

namespace Tests\Feature\Evaluations;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Evaluations\Enums\QualiteMembre;
use App\Domaine\Evaluations\Enums\StatutConseil;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Modeles\MembreConseil;
use App\Domaine\Evaluations\Services\ProgrammationConseils;
use App\Domaine\Evaluations\Services\Verrouillages;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Pedagogie\Services\Classes;
use App\Domaine\Pedagogie\Services\Personnels;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Periode;
use App\Livewire\Evaluations\Conseils;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

/**
 * Conseil de classe, étape CC-1 : programmation, composition (à partir du personnel, des élèves et
 * des responsables existants), convocation, préparation, statuts et droits.
 */
class ProgrammationConseilsTest extends EvaluationsTestCase
{
    private ProgrammationConseils $service;

    private Periode $trimestre;

    private User $directeur;

    private Personnel $proviseur;

    private Personnel $secretaireSeance;

    private Personnel $educateur;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(ProgrammationConseils::class);
        $this->trimestre = Periode::query()->where('annee_scolaire_id', $this->annee->id)->orderBy('ordre')->firstOrFail();
        $personnels = app(Personnels::class);
        $base = ['sexe' => 'M', 'statut_contrat' => 'permanent'];
        $this->proviseur = $personnels->creer(['nom' => 'Yao', 'prenoms' => 'Konan', 'telephone' => '0102030401', 'fonction' => 'direction'] + $base, []);
        $this->secretaireSeance = $personnels->creer(['nom' => 'Diallo', 'prenoms' => 'Fanta', 'telephone' => '0102030402', 'fonction' => 'administratif', 'sexe' => 'F'] + $base, []);
        $this->educateur = $personnels->creer(['nom' => 'Ouattara', 'prenoms' => 'Issa', 'telephone' => '0102030403', 'fonction' => 'educateur'] + $base, []);
        $this->sixieme1->forceFill(['professeur_principal_id' => $this->kouassi->id, 'educateur_id' => $this->educateur->id])->save();
        $this->directeur = $this->creerUtilisateur($this->entite, 'directeur', ['personnel_id' => $this->proviseur->id, 'doit_changer_mdp' => false]);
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

    private function programmer(string $date = '2026-12-10', ?User $auteur = null): ConseilClasse
    {
        return $this->service->programmer($this->trimestre, $this->sixieme1, ['date' => $date, 'heure' => '15h00', 'lieu' => 'Salle des professeurs'], $auteur ?? $this->censeur)['conseil'];
    }

    /** @return list<string> */
    private function qualites(ConseilClasse $conseil): array
    {
        return MembreConseil::query()->where('conseil_classe_id', $conseil->id)->get()
            ->map(fn (MembreConseil $m) => $m->qualite->value.':'.($m->personnel_id ?? $m->inscription_id ?? $m->tuteur_id))->sort()->values()->all();
    }

    public function test_programmation_et_composition_habituelle(): void
    {
        $conseil = $this->programmer();
        $this->assertSame([StatutConseil::Brouillon, '2026-12-10 15:00', 'Salle des professeurs'], [$conseil->statut, $conseil->date_prevue->format('Y-m-d H:i'), $conseil->lieu]);
        $this->assertStringContainsString('Examen des résultats', (string) $conseil->ordre_du_jour);
        // Un brouillon ne verrouille pas la période : les notes se saisissent toujours.
        $this->assertFalse(app(Verrouillages::class)->estVerrouillee($this->trimestre, $this->sixieme1));

        $this->assertSame(3, $this->service->composerParDefaut($conseil, $this->censeur));
        $this->assertSame([
            'educateur:'.$this->educateur->id, 'president:'.$this->proviseur->id, 'professeur_principal:'.$this->kouassi->id,
        ], $this->qualites($conseil));
        $this->assertNotNull(MembreConseil::query()->where('qualite', QualiteMembre::ProfesseurPrincipal)->value('matiere_id'));
        $this->assertSame(0, $this->service->composerParDefaut($conseil, $this->censeur), 'Pas de doublon.');

        $this->refus(fn () => $this->programmer('2026-08-01'), 'après le début de la période');
        $this->refus(fn () => $this->programmer(auteur: $this->professeur), 'Votre rôle');
        $this->refus(fn () => $this->service->ajouterMembre($conseil, ['qualite' => 'president', 'personnel_id' => $this->proviseur->id], $this->censeur), 'déjà son président');
        $this->refus(fn () => $this->service->ajouterMembre($conseil, ['qualite' => 'secretaire', 'personnel_id' => 999999], $this->censeur), 'personnel de l’établissement');
        $this->refus(fn () => $this->service->ajouterMembre($conseil, ['qualite' => 'delegue_eleve', 'inscription_id' => 999999], $this->censeur), 'élève de la 6e 1');
    }

    public function test_seule_la_direction_preside_et_les_membres_viennent_des_donnees_existantes(): void
    {
        $conseil = $this->programmer();
        $this->refus(fn () => $this->service->ajouterMembre($conseil, ['qualite' => 'president', 'personnel_id' => $this->educateur->id], $this->censeur), 'chef d’établissement ou son adjoint');

        $this->service->ajouterMembre($conseil, ['qualite' => 'secretaire', 'personnel_id' => $this->secretaireSeance->id], $this->secretaire);
        $this->service->ajouterMembre($conseil, ['qualite' => 'enseignant', 'personnel_id' => $this->kouassi->id, 'matiere_id' => $this->espagnol->id], $this->censeur);
        $this->service->ajouterMembre($conseil, ['qualite' => 'delegue_eleve', 'inscription_id' => $this->eleves[0]->id], $this->censeur);
        $tuteur = $this->eleves[1]->eleve->responsabilites()->firstOrFail()->tuteur_id;
        $this->service->ajouterMembre($conseil, ['qualite' => 'representant_parents', 'tuteur_id' => $tuteur], $this->censeur);
        $this->refus(fn () => $this->service->ajouterMembre($conseil, ['qualite' => 'enseignant', 'personnel_id' => $this->kouassi->id, 'matiere_id' => $this->espagnol->id], $this->censeur), 'figure déjà');

        $libelles = MembreConseil::query()->with(['personnel', 'inscription.eleve', 'tuteur', 'matiere'])->where('conseil_classe_id', $conseil->id)->get()
            ->map(fn (MembreConseil $m) => $m->libelleQualite().' — '.$m->nom())->sort()->values()->all();
        $this->assertContains('Délégué de la classe — ADOU Marc', $libelles);
        $this->assertContains('Professeur d’espagnol — KOUASSI Awa', $libelles);
        $this->assertContains('Secrétaire de séance — DIALLO Fanta', $libelles);
        // Aucun compte créé pour représenter les participants.
        $this->assertSame(0, User::query()->whereNotNull('tuteur_id')->count());

        $membre = MembreConseil::query()->where('qualite', QualiteMembre::DelegueEleve)->sole();
        $this->service->retirerMembre($membre, $this->censeur);
        $this->assertNull($membre->fresh());
    }

    public function test_convocation_preparation_et_notifications(): void
    {
        $conseil = $this->programmer();
        $this->service->composerParDefaut($conseil, $this->censeur);
        $this->refus(fn () => $this->service->lancerPreparation($conseil, $this->censeur), 'Convoquez d’abord');
        $this->service->ajouterMembre($conseil, ['qualite' => 'secretaire', 'personnel_id' => $this->secretaireSeance->id], $this->censeur);

        // Le chef d'établissement et la professeure principale ont un compte : ils sont prévenus.
        $this->assertSame(['membres' => 4, 'notifies' => 2], $this->service->convoquer($conseil->fresh(), $this->censeur));
        $conseil->refresh();
        $this->assertSame(StatutConseil::Programme, $conseil->statut);
        $this->assertSame(0, MembreConseil::query()->where('conseil_classe_id', $conseil->id)->whereNull('convoque_le')->count());
        $notification = $this->professeur->notifications()->sole();
        $this->assertSame('Convocation au conseil de classe', $notification->data['titre']);
        $this->assertStringContainsString('6e 1', $notification->data['texte']);
        $this->assertStringContainsString('15h00', $notification->data['texte']);

        // Un membre ajouté après la convocation est convoqué aussitôt.
        $nouveau = $this->service->ajouterMembre($conseil, ['qualite' => 'enseignant', 'personnel_id' => $this->bamba->id, 'matiere_id' => $this->maths->id], $this->censeur);
        $this->assertNotNull($nouveau->convoque_le);
        $this->assertSame(1, $this->professeur2->notifications()->count());

        // Changer la date demande une nouvelle convocation.
        $this->assertTrue($this->service->programmer($this->trimestre, $this->sixieme1, ['date' => '2026-12-11', 'heure' => '15:00', 'lieu' => 'Salle des professeurs'], $this->censeur)['reconvoquer']);

        $this->assertSame(2, $this->service->lancerPreparation($conseil->fresh(), $this->censeur));
        $this->assertSame(StatutConseil::Preparation, $conseil->fresh()->statut);
        $this->assertSame(1, $this->professeur->notifications()->where('data->titre', 'Préparation du conseil de classe')->count());

        $this->travelTo(CarbonImmutable::parse('2026-12-12 09:00'));
        $this->refus(fn () => $this->service->convoquer($conseil->fresh(), $this->censeur), 'date du conseil est passée');
    }

    /** Demande du 29/12/2026 : date, début et fin suffisent ; tout le monde est attendu et prévenu d'office. */
    public function test_planifier_ne_demande_que_la_date_le_debut_et_la_fin(): void
    {
        $lignes = fn (string $debut, string $fin) => [$this->sixieme1->id => ['debut' => $debut, 'fin' => $fin]];
        $this->refus(fn () => $this->service->planifier($this->trimestre, '2026-12-10', [], $this->censeur), 'heure de début et l’heure de fin');
        $this->refus(fn () => $this->service->planifier($this->trimestre, '2026-12-10', $lignes('15:00', ''), $this->censeur), 'heure de fin');
        $this->refus(fn () => $this->service->planifier($this->trimestre, '2026-12-10', $lignes('15:00', '15:00'), $this->censeur), 'après l’heure de début');
        $this->refus(fn () => $this->service->planifier($this->trimestre, '2026-12-10', $lignes('15:00', '16:00'), $this->professeur), 'Votre rôle');
        $this->assertSame(0, ConseilClasse::query()->count());

        $resultat = $this->service->planifier($this->trimestre, '2026-12-10', $lignes('15:00', '16:30'), $this->censeur);
        $this->assertSame(['conseils' => 1, 'prevenus' => 2, 'chevauchements' => []], $resultat);
        $conseil = ConseilClasse::query()->sole();
        $this->assertSame([StatutConseil::Programme, 'de 15h00 à 16h30'], [$conseil->statut, $conseil->creneau()]);
        $this->assertCount(3, $this->qualites($conseil));
        $this->assertStringContainsString('de 15h00 à 16h30', $this->professeur->notifications()->sole()->data['texte']);

        // Même horaire : personne n'est prévenu deux fois. Nouvel horaire : tout le monde l'est.
        $this->assertSame(0, $this->service->planifier($this->trimestre, '2026-12-10', $lignes('15:00', '16:30'), $this->censeur)['prevenus']);
        $this->assertSame(2, $this->service->planifier($this->trimestre, '2026-12-10', $lignes('15:00', '17:00'), $this->censeur)['prevenus']);
        $conseil->update(['statut' => StatutConseil::EnCours]);
        $this->refus(fn () => $this->service->planifier($this->trimestre, '2026-12-10', $lignes('08:00', '09:00'), $this->censeur), 'séance est ouverte');
    }

    public function test_plusieurs_classes_le_meme_jour_et_conseils_en_meme_temps(): void
    {
        $autre = app(Classes::class)->creerGroupe($this->annee, $this->sixieme1->niveau, null, 1, 60)->first();
        // Une ligne refusée : aucune classe n'est programmée.
        $this->refus(fn () => $this->service->planifier($this->trimestre, '2026-12-10', [
            $this->sixieme1->id => ['debut' => '15:00', 'fin' => '16:00'], $autre->id => ['debut' => '17:00', 'fin' => '16:00'],
        ], $this->censeur), $autre->nom);
        $this->assertSame(0, ConseilClasse::query()->count());

        $this->connecter($this->censeur, $this->entite);
        $ecran = Livewire::test(Conseils::class)->assertSee('Programmer plusieurs classes')->call('ouvrirProgrammationGroupee')
            ->set('programme.date', '2026-12-10')->set("programme.lignes.{$this->sixieme1->id}", ['debut' => '15:00', 'fin' => '16:00'])
            ->set("programme.lignes.{$autre->id}", ['debut' => '16:00', 'fin' => '17:00'])
            ->call('programmer')->assertHasNoErrors()->assertSee('de 16h00 à 17h00');
        $this->assertSame(2, ConseilClasse::query()->where('statut', StatutConseil::Programme)->count());
        $ecran->assertViewHas('compteurs', fn (array $c) => $c['programme'] === 2 && $c['a_programmer'] === 2)->set('statut', 'a_programmer')->assertDontSee('de 15h00 à 16h00');

        $resultat = $this->service->planifier($this->trimestre, '2026-12-10', [$autre->id => ['debut' => '15:30', 'fin' => '16:30']], $this->censeur);
        $this->assertCount(1, $resultat['chevauchements']);
        $this->assertStringContainsString($autre->nom, $resultat['chevauchements'][0]);
    }

    public function test_un_conseil_termine_est_fige_et_verrouille_la_periode(): void
    {
        $conseil = $this->programmer();
        foreach ([StatutConseil::Programme, StatutConseil::Preparation, StatutConseil::EnCours] as $statut) {
            $conseil->update(['statut' => $statut]);
            $this->assertFalse(app(Verrouillages::class)->estVerrouillee($this->trimestre, $this->sixieme1), $statut->value);
        }
        $conseil->update(['statut' => StatutConseil::Termine]);
        $this->assertTrue(app(Verrouillages::class)->estVerrouillee($this->trimestre, $this->sixieme1));
        $this->refus(fn () => $this->programmer(), 'terminé');
        $this->refus(fn () => $this->service->composerParDefaut($conseil->fresh(), $this->censeur), 'terminé');
    }

    public function test_ecrans_et_droits(): void
    {
        // Le secrétariat programme : la composition habituelle est proposée d'office.
        $this->connecter($this->secretaire, $this->entite);
        $this->get(route('conseils'))->assertOk()->assertSee('6e 1')->assertSee('À programmer');
        Livewire::test(Conseils::class)
            ->call('ouvrirProgrammation', $this->sixieme1->id)->assertSet('panneau', 'programmation')
            ->set('programme.date', '2026-12-10')->set("programme.lignes.{$this->sixieme1->id}", ['debut' => '16:00', 'fin' => '15:00'])
            ->call('programmer')->assertHasErrors('programme')->assertSee('vient après l’heure de début')
            ->set("programme.lignes.{$this->sixieme1->id}", ['debut' => '15:00', 'fin' => '16:30'])
            ->call('programmer')->assertHasNoErrors()->assertSet('panneau', null)->assertSee('de 15h00 à 16h30')
            // Ajuster les membres reste possible, sans être demandé.
            ->call('ouvrirComposition', $this->sixieme1->id)->assertSee('YAO Konan')->assertSee('Président (chef d’établissement)')
            ->set('membre.qualite', 'secretaire')->set('membre.personne', (string) $this->secretaireSeance->id)
            ->call('ajouterMembre')->assertHasNoErrors()->assertSee('DIALLO Fanta');
        $this->assertSame(StatutConseil::Programme, ConseilClasse::query()->sole()->statut);
        $this->get(route('conseils'))->assertOk()->assertSee('Programmé')->assertSee('Tenir la séance');

        // Le chef d'établissement voit et programme ; le surveillant général consulte seulement.
        $this->connecter($this->directeur, $this->entite);
        $this->get(route('conseils'))->assertOk()->assertSee('Modifier');
        $surveillant = $this->creerUtilisateur($this->entite, 'surveillant', ['doit_changer_mdp' => false]);
        $this->connecter($surveillant, $this->entite);
        $this->get(route('conseils'))->assertOk()->assertSee('Consulter')->assertDontSee('Tenir la séance')->assertDontSee('Modifier');
        Livewire::test(Conseils::class)->call('ouvrirProgrammation', $this->sixieme1->id)->assertForbidden();

        // Un enseignant n'accède pas au tableau des conseils de toutes les classes.
        $this->connecter($this->professeur, $this->entite);
        $this->get(route('conseils'))->assertForbidden();
    }
}
