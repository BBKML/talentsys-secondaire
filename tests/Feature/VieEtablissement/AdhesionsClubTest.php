<?php

namespace Tests\Feature\VieEtablissement;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Finances\Modeles\TypeFrais;
use App\Domaine\Finances\Services\Tarifs;
use App\Domaine\Pedagogie\Services\Personnels;
use App\Domaine\Portail\Services\AccesEleves;
use App\Domaine\Portail\Services\AccesPortail;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Support\Montant;
use App\Domaine\VieEtablissement\Modeles\Club;
use App\Domaine\VieEtablissement\Modeles\DemandeClub;
use App\Domaine\VieEtablissement\Modeles\MembreClub;
use App\Domaine\VieEtablissement\Services\AdhesionsClub;
use App\Domaine\VieEtablissement\Services\ClubsEtActivites;
use App\Livewire\Accueil;
use App\Livewire\VieEtablissement\Clubs as EcranClubs;
use App\Livewire\VieEtablissement\FicheClub;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Eleves\ElevesTestCase;

/**
 * Entrer dans un club depuis le portail (décision du client du 07/12/2026) : l'élève demande,
 * l'encadreur ou la vie scolaire accepte ou refuse ; la cotisation n'est due qu'à l'acceptation ;
 * les parents voient la demande et sa réponse ; le membre voit les activités à venir de son club.
 */
class AdhesionsClubTest extends ElevesTestCase
{
    private User $surveillant;

    private User $directeur;

    private User $encadreur;

    private Inscription $awa;

    private Inscription $paul;

    private Club $club;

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

        $cotisation = TypeFrais::query()->where('code', 'ACT')->firstOrFail();
        app(Tarifs::class)->enregistrer($this->annee, $cotisation, [['montant' => 5000]]);
        $this->club = app(ClubsEtActivites::class)->enregistrerClub(null, ['nom' => 'Club théâtre', 'encadreur_id' => $kone->id, 'type_frais_id' => $cotisation->id], $this->surveillant);
        app(AccesEleves::class)->ouvrirClasse($this->sixieme1, $this->secretaire);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
    }

    private function compteEleve(Inscription $inscription): User
    {
        $compte = User::query()->where('eleve_id', $inscription->eleve_id)->firstOrFail();
        $compte->forceFill(['doit_changer_mdp' => false])->save();

        return $compte->fresh();
    }

    private function compteParent(Inscription $inscription): User
    {
        $responsabilite = Responsabilite::query()->where('eleve_id', $inscription->eleve_id)->firstOrFail();
        $compte = app(AccesPortail::class)->ouvrir($responsabilite, $this->secretaire)['compte'];
        $compte->forceFill(['doit_changer_mdp' => false])->save();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);

        return $compte->fresh();
    }

    private function page(Inscription $inscription): string
    {
        return route('portail.enfant', ['eleve' => $inscription->eleve_id, 'rubrique' => 'clubs']);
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

    public function test_l_eleve_demande_l_encadreur_accepte_et_la_cotisation_devient_due(): void
    {
        $eleve = $this->compteEleve($this->awa);
        $this->connecter($eleve, $this->entite);
        $this->get($this->page($this->awa))->assertOk()
            ->assertSee('Club théâtre')->assertSee('Demander à rejoindre')->assertSee('la cotisation de '.Montant::formater(5000));

        $this->post(route('portail.clubs.demander', ['eleve' => $this->awa->eleve_id, 'club' => $this->club->id]), ['message' => 'J’aime jouer la comédie.'])
            ->assertRedirect($this->page($this->awa))->assertSessionHas('succes');
        $this->post(route('portail.clubs.demander', ['eleve' => $this->awa->eleve_id, 'club' => $this->club->id]))->assertSessionHas('erreur');
        // Pas pour un autre élève.
        $this->post(route('portail.clubs.demander', ['eleve' => $this->paul->eleve_id, 'club' => $this->club->id]))->assertNotFound();
        $this->get($this->page($this->awa))->assertSee('Demande envoyée')->assertSee('Retirer ma demande')->assertDontSee('Demander à rejoindre');

        $demande = DemandeClub::query()->sole();
        $this->assertSame(DemandeClub::EN_ATTENTE, $demande->statut);
        $this->assertSame('J’aime jouer la comédie.', $demande->message);
        $this->assertSame(0, MembreClub::query()->count(), 'Rien ne change avant la réponse : pas de cotisation.');
        Auth::logout();

        // Le parent voit la demande, mais c'est l'élève qui demande.
        $parent = $this->compteParent($this->awa);
        $this->connecter($parent, $this->entite);
        $this->get($this->page($this->awa))->assertOk()->assertSee('Demande envoyée')->assertDontSee('Retirer ma demande')->assertDontSee('Demander à rejoindre');
        $this->refus(fn () => app(AdhesionsClub::class)->demander($parent, $this->awa, $this->club->id, null), 'Seul l’élève');
        Auth::logout();

        // Un autre enseignant ne répond pas ; l'encadreur, si.
        $autre = $this->creerUtilisateur($this->entite, 'enseignant', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $this->refus(fn () => app(AdhesionsClub::class)->accepter($demande, $autre), 'Seuls l’encadreur');
        $this->assertSame([$this->club->id => 1], app(AdhesionsClub::class)->aTraiterPour($this->encadreur));
        $this->assertSame([], app(AdhesionsClub::class)->aTraiterPour($autre));

        $this->connecter($this->encadreur, $this->entite);
        Livewire::test(Accueil::class)->assertSee('1 demande pour entrer au club Club théâtre');
        Livewire::test(EcranClubs::class)->assertSee('1 demande');
        Livewire::test(FicheClub::class, ['club' => $this->club->id])
            ->assertSee('Demandes envoyées depuis le portail (1)')->assertSee('J’aime jouer la comédie.')
            ->call('accepterDemande', $demande->id)
            ->assertDontSee('Demandes envoyées depuis le portail');

        $this->assertSame(DemandeClub::ACCEPTEE, $demande->fresh()->statut);
        $this->assertSame($this->encadreur->id, $demande->fresh()->traitee_par);
        $membre = MembreClub::query()->sole();
        $this->assertSame($this->awa->id, $membre->inscription_id);
        $this->assertSame(5000, $membre->obligation->montant_brut, 'Acceptée, la cotisation devient due.');
        $this->refus(fn () => app(AdhesionsClub::class)->accepter($demande->fresh(), $this->encadreur), 'déjà reçu sa réponse');

        // Membre : les activités validées à venir de son club.
        $service = app(ClubsEtActivites::class);
        $sortie = $service->enregistrerActivite(null, ['titre' => 'Répétition générale', 'type' => 'autre', 'date_debut' => '2026-10-24T15:00', 'lieu' => 'Salle polyvalente', 'club_id' => $this->club->id], $this->encadreur);
        $this->assertCount(0, app(AdhesionsClub::class)->pourEleve($this->awa)[0]['activites'], 'Pas avant la validation du directeur.');
        $service->valider($sortie, $this->directeur);
        Auth::logout();

        $this->connecter($eleve, $this->entite);
        $this->get($this->page($this->awa))->assertSee('Membre')->assertSee('Activités à venir')->assertSee('Répétition générale')->assertSee('Salle polyvalente');
    }

    public function test_refus_avec_motif_nouvelle_demande_et_retrait(): void
    {
        $paul = $this->compteEleve($this->paul);
        $this->connecter($paul, $this->entite);
        $this->post(route('portail.clubs.demander', ['eleve' => $this->paul->eleve_id, 'club' => $this->club->id]))->assertSessionHas('succes');
        $demande = DemandeClub::query()->sole();
        Auth::logout();

        // La vie scolaire refuse, avec un motif obligatoire.
        Mail::fake();
        $this->paul->eleve->tuteurs()->firstOrFail()->update(['email' => 'koffi.yao@exemple.ci']);
        $this->connecter($this->surveillant, $this->entite);
        Livewire::test(FicheClub::class, ['club' => $this->club->id])
            ->call('ouvrirRefus', $demande->id)->assertSee('Refuser la demande de')
            ->set('motifRefus', '  ')->call('refuserDemande')->assertHasErrors('motifRefus')
            ->set('motifRefus', 'Le club est complet cette année.')->call('refuserDemande')->assertHasNoErrors()->assertSet('panneau', null);
        $this->assertSame(DemandeClub::REFUSEE, $demande->fresh()->statut);
        $this->assertSame(0, MembreClub::query()->count());
        $message = MessageSortant::query()->sole();
        $this->assertSame('koffi.yao@exemple.ci', $message->destinataire);
        $this->assertSame('Demande d’inscription au club '.$this->club->nom, $message->sujet);
        $this->assertStringContainsString('n’a pas été acceptée : Le club est complet cette année.', $message->contenu);
        Auth::logout();

        // L'élève lit la réponse et peut redemander, puis retirer sa demande.
        $this->connecter($paul, $this->entite);
        $this->get($this->page($this->paul))->assertSee('Demande refusée')->assertSee('Le club est complet cette année.')->assertSee('Demander à rejoindre');
        $this->post(route('portail.clubs.demander', ['eleve' => $this->paul->eleve_id, 'club' => $this->club->id]))->assertSessionHas('succes');
        $nouvelle = DemandeClub::query()->where('statut', DemandeClub::EN_ATTENTE)->sole();
        Auth::logout();

        // Une autre élève ne retire pas la demande de Paul.
        $this->connecter($this->compteEleve($this->awa), $this->entite);
        $this->post(route('portail.clubs.retirer', $nouvelle->id))->assertNotFound();
        Auth::logout();

        $this->connecter($paul, $this->entite);
        $this->post(route('portail.clubs.retirer', $nouvelle->id))->assertSessionHas('succes');
        $this->assertSame(DemandeClub::RETIREE, $nouvelle->fresh()->statut);
        $this->post(route('portail.clubs.retirer', $nouvelle->id))->assertSessionHas('erreur');
    }

    public function test_ajouter_a_la_main_repond_a_la_demande_en_attente(): void
    {
        $demande = app(AdhesionsClub::class)->demander($this->compteEleve($this->awa), $this->awa, $this->club->id, null);

        app(ClubsEtActivites::class)->ajouterMembre($this->club, $this->awa, $this->surveillant, false);

        $this->assertSame(DemandeClub::ACCEPTEE, $demande->fresh()->statut);
        $this->assertSame([], app(AdhesionsClub::class)->aTraiterPour($this->surveillant));
        $this->refus(fn () => app(AdhesionsClub::class)->demander($this->compteEleve($this->awa), $this->awa, $this->club->id, null), 'déjà membre');
        // Un club archivé ne reçoit plus de demande.
        app(ClubsEtActivites::class)->archiverClub($this->club, false, $this->surveillant);
        $this->refus(fn () => app(AdhesionsClub::class)->demander($this->compteEleve($this->paul), $this->paul, $this->club->id, null), 'n’accueille plus');
    }
}
