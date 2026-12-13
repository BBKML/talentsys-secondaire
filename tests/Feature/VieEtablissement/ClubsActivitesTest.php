<?php

namespace Tests\Feature\VieEtablissement;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Finances\Enums\EtatObligation;
use App\Domaine\Finances\Modeles\TypeFrais;
use App\Domaine\Finances\Services\Tarifs;
use App\Domaine\Pedagogie\Services\Personnels;
use App\Domaine\Portail\Services\AccesPortail;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\Modules;
use App\Domaine\VieEtablissement\Modeles\Activite;
use App\Domaine\VieEtablissement\Modeles\Club;
use App\Domaine\VieEtablissement\Modeles\ParticipantActivite;
use App\Domaine\VieEtablissement\Services\ClubsEtActivites;
use App\Livewire\Eleves\FicheEleve;
use App\Livewire\VieEtablissement\Clubs as EcranClubs;
use App\Livewire\VieEtablissement\FicheActivite;
use App\Livewire\VieEtablissement\FicheClub;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use ReflectionMethod;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Eleves\ElevesTestCase;

/**
 * ETB-03 (clubs) et ETB-04 (activités), v1.1 L8. Cotisation et frais : types de frais « Activités »
 * de la grille (cotisation théâtre 5 000 F, sortie 3 000 F). RG-ETB-04 : un élève ne part en sortie
 * que si l'autorisation de son responsable est enregistrée.
 */
class ClubsActivitesTest extends ElevesTestCase
{
    private User $surveillant;

    private User $directeur;

    private User $encadreur;

    private Inscription $awa;

    private Inscription $paul;

    private TypeFrais $cotisation;

    private TypeFrais $fraisSortie;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-10-15 09:00'));
        $this->awa = $this->inscrire(['responsables' => [['telephone' => '0707123456', 'nom' => 'Kouassi', 'prenoms' => 'Jean', 'lien' => 'pere', 'email' => 'jean.kouassi@exemple.ci']]]);
        $this->paul = $this->inscrire(['identite' => ['nom' => 'Yao', 'prenoms' => 'Paul', 'sexe' => 'M', 'date_naissance' => '2014-02-02'], 'responsables' => [['telephone' => '0708080801', 'nom' => 'Yao', 'prenoms' => 'Koffi', 'lien' => 'pere']]]);
        $this->surveillant = $this->creerUtilisateur($this->entite, 'surveillant', ['doit_changer_mdp' => false]);
        $this->directeur = $this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]);
        $kone = app(Personnels::class)->creer(['nom' => 'Koné', 'prenoms' => 'Ali', 'telephone' => '0102020204', 'sexe' => 'M', 'fonction' => 'enseignant', 'statut_contrat' => 'permanent', 'charge_statutaire' => '18'], []);
        $this->encadreur = $this->creerUtilisateur($this->entite, 'enseignant', ['doit_changer_mdp' => false, 'personnel_id' => $kone->id]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);

        $this->cotisation = TypeFrais::query()->where('code', 'ACT')->firstOrFail();
        $this->fraisSortie = TypeFrais::query()->create(['code' => 'SGB', 'libelle' => 'Sortie à Grand-Bassam', 'nature' => 'activite', 'obligatoire' => false, 'periodicite' => 'unique', 'ordre_imputation' => 9, 'actif' => true]);
        app(Tarifs::class)->enregistrer($this->annee, $this->cotisation, [['montant' => 5000]]);
        app(Tarifs::class)->enregistrer($this->annee, $this->fraisSortie, [['montant' => 3000]]);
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

    private function club(): Club
    {
        return app(ClubsEtActivites::class)->enregistrerClub(null, ['nom' => 'Club théâtre', 'encadreur_id' => $this->encadreur->personnel_id, 'type_frais_id' => $this->cotisation->id], $this->surveillant);
    }

    public function test_etb_03_club_encadreur_membres_cotisation_et_fiche_de_l_eleve(): void
    {
        $service = app(ClubsEtActivites::class);
        $this->refus(fn () => $service->enregistrerClub(null, ['nom' => 'Club journal'], $this->encadreur), 'vie scolaire');
        $club = $this->club();
        $this->refus(fn () => $service->enregistrerClub(null, ['nom' => 'Club théâtre'], $this->surveillant), 'existe déjà');
        $this->refus(fn () => $service->enregistrerClub(null, ['nom' => 'Club sciences', 'type_frais_id' => TypeFrais::query()->where('code', 'SCO')->value('id')], $this->surveillant), 'Activités');

        // L'encadreur gère son club ; un autre enseignant non.
        $membre = $service->ajouterMembre($club, $this->awa, $this->encadreur);
        $this->assertSame(5000, $membre->obligation->montant_brut, 'La cotisation devient un frais dû.');
        $service->ajouterMembre($club, $this->paul, $this->encadreur, false);
        $this->refus(fn () => $service->ajouterMembre($club, $this->paul, $this->encadreur), 'déjà membre');
        $autre = $this->creerUtilisateur($this->entite, 'enseignant', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $this->refus(fn () => $service->ajouterMembre($club, $this->awa, $autre), 'que vous encadrez');

        $this->assertSame(['Club théâtre'], $service->clubsDe($this->awa)->pluck('nom')->all());
        $this->connecter($this->secretaire, $this->entite);
        Livewire::test(FicheEleve::class, ['eleve' => $this->awa->eleve_id])->assertSee('Clubs')->assertSee('Club théâtre');

        // Départ du club : la cotisation non payée est annulée.
        $service->retirerMembre($membre, $this->encadreur);
        $this->assertSame(EtatObligation::Annulee, $membre->obligation->fresh()->etat);
        $this->assertCount(0, $service->clubsDe($this->awa));
        $this->assertCount(1, $service->membres($club));
    }

    /** Sprint 2.1 : « Clubs » ne dépend plus de « Frais scolaires » ; sans lui, aucune cotisation n'est demandée. */
    public function test_sans_frais_scolaires_les_clubs_marchent_sans_cotisation(): void
    {
        $super = $this->creerUtilisateur($this->entite, 'super_administrateur', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $club = $this->club();
        $modules = app(Modules::class);
        foreach (['paie', 'caisse', 'frais'] as $module) {
            $modules->basculer($module, false, $super, $this->entite->id);
        }
        $this->assertTrue($modules->actif('clubs', $this->entite->id), 'Les clubs restent actifs.');

        $service = app(ClubsEtActivites::class);
        $membre = $service->ajouterMembre($club, $this->awa, $this->encadreur);
        $this->assertNull($membre->obligation_id, 'Aucune cotisation sans le module « Frais scolaires ».');

        $activite = $service->enregistrerActivite(null, ['titre' => 'Fête de fin de trimestre', 'type' => 'fete', 'date_debut' => '2026-12-18T14:00', 'classes' => [$this->sixieme1->id], 'type_frais_id' => $this->fraisSortie->id], $this->surveillant);
        $service->ajouterParticipants($activite, [$this->awa->id], $this->surveillant);
        $this->assertNull(ParticipantActivite::query()->where('activite_id', $activite->id)->sole()->obligation_id);
    }

    public function test_rg_etb_04_un_eleve_ne_part_qu_avec_l_autorisation_de_son_responsable(): void
    {
        $service = app(ClubsEtActivites::class);
        $club = $this->club();
        $this->refus(fn () => $service->enregistrerActivite(null, ['titre' => 'Sortie', 'type' => 'sortie', 'date_debut' => '2026-10-24T08:00'], $this->encadreur), 'votre club');
        $activite = $service->enregistrerActivite(null, [
            'titre' => 'Sortie à Grand-Bassam', 'type' => 'sortie', 'date_debut' => '2026-10-24T08:00', 'date_fin' => '2026-10-24T17:00',
            'lieu' => 'Musée du costume', 'club_id' => $club->id, 'classes' => [$this->sixieme1->id], 'autorisation_requise' => true,
            'type_frais_id' => $this->fraisSortie->id, 'budget' => '150 000',
        ], $this->encadreur);
        $this->assertSame(150000, $activite->budget);
        $this->assertSame([$this->sixieme1->id], $activite->classes()->allRelatedIds()->map(fn ($id) => (int) $id)->all(), 'Audit B-07 : les classes visées sont dans activite_classe.');
        $this->assertSame([$this->awa->id, $this->paul->id], $service->elevesProposes($activite)->pluck('id')->sort()->values()->all());
        $this->refus(fn () => $service->enregistrerActivite($activite, ['titre' => 'Sortie', 'type' => 'sortie', 'date_debut' => '2026-10-24T08:00', 'club_id' => $club->id, 'classes' => [999999]], $this->encadreur),
            'n’existe pas dans cet établissement');

        $this->assertSame(2, $service->ajouterParticipants($activite, [$this->awa->id, $this->paul->id], $this->encadreur));
        $this->assertSame(3000, ParticipantActivite::query()->where('inscription_id', $this->awa->id)->sole()->obligation->montant_brut);
        $participants = ParticipantActivite::query()->where('activite_id', $activite->id)->get()->keyBy('inscription_id');

        // Avant la validation du directeur, ni autorisation ni départ.
        $this->refus(fn () => $service->enregistrerAutorisation($participants[$this->paul->id], $this->encadreur), 'pas encore validée');
        $this->refus(fn () => $service->valider($activite, $this->encadreur), 'directeur');
        $service->valider($activite, $this->directeur);
        $activite->refresh();

        // Le parent d'Awa autorise sur le portail.
        $responsabilite = Responsabilite::query()->where('eleve_id', $this->awa->eleve_id)->firstOrFail();
        $parent = app(AccesPortail::class)->ouvrir($responsabilite, $this->secretaire)['compte'];
        $parent->forceFill(['doit_changer_mdp' => false])->save();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $this->connecter($parent->fresh(), $this->entite);
        $this->get(route('portail.enfant', ['eleve' => $this->awa->eleve_id, 'rubrique' => 'vie-scolaire']))->assertOk()->assertSee('Sortie à Grand-Bassam')->assertSee('J’autorise Aya à participer');
        $this->post(route('portail.activites.autoriser', $participants[$this->awa->id]->id))->assertRedirect(route('portail.enfant', ['eleve' => $this->awa->eleve_id, 'rubrique' => 'vie-scolaire']));
        $this->assertSame($responsabilite->tuteur_id, $participants[$this->awa->id]->fresh()->autorisee_par);
        // Un parent ne peut pas autoriser pour l'enfant d'un autre.
        $this->post(route('portail.activites.autoriser', $participants[$this->paul->id]->id))->assertNotFound();

        // RG-ETB-04 : Paul n'a pas d'autorisation, il ne part pas.
        $presences = [$participants[$this->awa->id]->id => true, $participants[$this->paul->id]->id => true];
        $this->refus(fn () => $service->noterPresences($activite, $presences, $this->encadreur), 'YAO Paul');
        $service->noterPresences($activite, [$participants[$this->awa->id]->id => true], $this->encadreur);
        $this->assertTrue($participants[$this->awa->id]->fresh()->present);

        // Coupon papier signé : saisi par l'encadreur.
        $service->enregistrerAutorisation($participants[$this->paul->id], $this->encadreur);
        $this->assertSame($this->encadreur->id, $participants[$this->paul->id]->fresh()->autorisation_saisie_par);
        $service->noterPresences($activite, $presences, $this->encadreur);

        $this->refus(fn () => $service->enregistrerBilan($activite, 'Bonne sortie', $this->encadreur), 'après');
        $this->travelTo(CarbonImmutable::parse('2026-10-25 10:00'));
        $service->enregistrerBilan($activite, 'Visite réussie ; 145 000 F dépensés.', $this->encadreur);
        $this->assertSame('tenue', $activite->fresh()->statut->value);
    }

    public function test_etb_04_annulation_d_une_activite_annule_les_frais_non_payes(): void
    {
        $service = app(ClubsEtActivites::class);
        $activite = $service->enregistrerActivite(null, ['titre' => 'Fête de fin de trimestre', 'type' => 'fete', 'date_debut' => '2026-12-18T14:00', 'classes' => [$this->sixieme1->id], 'type_frais_id' => $this->fraisSortie->id], $this->surveillant);
        $service->ajouterParticipants($activite, [$this->awa->id], $this->surveillant);
        $this->refus(fn () => $service->annuler($activite, '', $this->surveillant), 'motif');
        $service->annuler($activite, 'Calendrier modifié', $this->surveillant);
        $this->assertSame(EtatObligation::Annulee, ParticipantActivite::query()->sole()->obligation->etat);
        $this->refus(fn () => $service->ajouterParticipants($activite->fresh(), [$this->paul->id], $this->surveillant), 'annulée');
    }

    /** Audit B-07 : la mise à jour reprend les classes écrites en JSON ; une classe disparue est écartée. */
    public function test_reprise_des_classes_ecrites_en_json(): void
    {
        $activite = app(ClubsEtActivites::class)->enregistrerActivite(null, ['titre' => 'Fête de fin de trimestre', 'type' => 'fete', 'date_debut' => '2026-12-18T14:00'], $this->surveillant);
        DB::table('activites')->where('id', $activite->id)->update(['cible' => json_encode(['classes' => [$this->sixieme1->id, 999999]])]);

        $migration = require database_path('migrations/2027_01_12_000070_normalisation_json.php');
        (new ReflectionMethod($migration, 'reprendreCibles'))->invoke($migration);

        $this->assertSame([$this->sixieme1->id], $activite->classes()->allRelatedIds()->map(fn ($id) => (int) $id)->all());
        $this->assertNull(DB::table('activites')->where('id', $activite->id)->value('cible'));
    }

    public function test_etb_03_04_ecrans_et_droits(): void
    {
        $this->connecter($this->surveillant, $this->entite);
        $this->get(route('clubs'))->assertOk()->assertSee('Créer un club');
        Livewire::test(EcranClubs::class)->call('ouvrirClub')
            ->set('saisie.nom', 'Club journal')->set('saisie.encadreur_id', (string) $this->encadreur->personnel_id)
            ->call('enregistrer')->assertHasNoErrors()->assertRedirect();
        $club = Club::query()->sole();
        Livewire::test(FicheClub::class, ['club' => $club->id])->call('ouvrirMembre')->set('classe', $this->sixieme1->id)
            ->assertSee($this->awa->eleve->nomComplet())->set('eleve', $this->awa->id)->call('ajouterMembre')->assertHasNoErrors()
            ->assertSee('Membres (1)');

        // L'encadreur organise une activité de son club ; le directeur la valide depuis sa fiche.
        $this->connecter($this->encadreur, $this->entite);
        $this->get(route('clubs.fiche', $club->id))->assertOk()->assertSee('Ajouter un membre')->assertDontSee('Archiver');
        Livewire::test(EcranClubs::class)->set('onglet', 'activites')->call('ouvrirActivite')
            ->set('saisie.titre', 'Atelier d’écriture')->set('saisie.type', 'journee_culturelle')->set('saisie.club_id', (string) $club->id)
            ->call('enregistrer')->assertHasNoErrors()->assertRedirect();
        $activite = Activite::query()->sole();
        Livewire::test(FicheActivite::class, ['activite' => $activite->id])->assertSee('En attente de la validation du directeur')
            ->call('ouvrirParticipants')->assertSee($this->awa->eleve->nomComplet())->set('choisis', [(string) $this->awa->id])->call('ajouterParticipants')
            ->assertSee('Participants (1)');
        $this->connecter($this->directeur, $this->entite);
        Livewire::test(FicheActivite::class, ['activite' => $activite->id])->call('valider')->assertSee('Validée le');
        // Audit B-10 : l'identifiant de la fiche ne se change pas depuis le navigateur.
        try {
            Livewire::test(FicheActivite::class, ['activite' => $activite->id])->set('activiteId', $activite->id + 1);
            $this->fail('L’identifiant de l’activité doit être verrouillé.');
        } catch (CannotUpdateLockedPropertyException) {
            $this->addToAssertionCount(1);
        }

        // Secrétaire en lecture ; comptable sans accès.
        $this->connecter($this->secretaire, $this->entite);
        $this->get(route('clubs'))->assertOk()->assertDontSee('Créer un club');
        $this->get(route('activites.fiche', $activite->id))->assertOk()->assertDontSee('Inscrire des élèves');
        $this->connecter($this->creerUtilisateur($this->entite, 'comptable', ['doit_changer_mdp' => false]), $this->entite);
        $this->get(route('clubs'))->assertForbidden();
    }
}
