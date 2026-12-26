<?php

namespace Tests\Feature\Securite;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\DemandeDocument;
use App\Domaine\Eleves\Modeles\DocumentDelivre;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Eleves\Services\DemandesDocuments;
use App\Domaine\Eleves\Services\Inscriptions;
use App\Domaine\Forum\Modeles\GroupeForum;
use App\Domaine\Forum\Modeles\MessageForum;
use App\Domaine\Forum\Services\GroupesForum;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Pedagogie\Services\Classes;
use App\Domaine\Pedagogie\Services\Personnels;
use App\Domaine\Portail\Services\AccesPortail;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Modules;
use App\Domaine\Socle\Services\Parametres;
use App\Livewire\Classes\ListePersonnel;
use Illuminate\Testing\TestResponse;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleRequests\HandleRequests;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Eleves\ElevesTestCase;

/**
 * Audit de sécurité (13/12/2026), lot A : requêtes /livewire/update forgées, comme un utilisateur
 * connecté qui modifierait ce que son navigateur envoie. Deux campus : la secrétaire du Collège Les
 * Flamboyants (campus A) ne doit jamais rien changer à un élève, un parent ou un agent du campus B.
 */
class FalsificationLivewireTest extends ElevesTestCase
{
    private Entite $campusB;

    private User $secretaireB;

    private Inscription $eleveA;

    private Inscription $eleveB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->eleveA = $this->inscrire();

        $this->campusB = $this->creerEntite(['nom' => 'Lycée du campus B']);
        $this->secretaireB = $this->creerUtilisateur($this->campusB, 'secretaire');
        $this->dansLeCampusB(function () {
            $classeB = app(Classes::class)->creerGroupe($this->annee, Niveau::query()->where('code', '6e')->firstOrFail(), null, 1, 60)->first();
            $this->tarifsDeBase($this->annee, $this->campusB);
            $this->eleveB = app(Inscriptions::class)->inscrire([
                'classe_id' => $classeB->id, 'type' => 'nouvelle', 'statut_affectation' => 'non_affecte', 'regime' => 'externe',
                'identite' => ['nom' => 'Traore', 'prenoms' => 'Fanta', 'sexe' => 'F', 'date_naissance' => '2014-06-01'],
                'responsables' => [['telephone' => '05 05 05 05 05', 'nom' => 'Traore', 'prenoms' => 'Paul', 'lien' => 'pere']],
            ], $this->secretaireB)['inscription'];
        });
        // Frais d'inscription payés : inscriptions confirmées, leurs documents se demandent (25/12/2026).
        $this->payerFraisInscription($this->eleveA);
        $this->payerFraisInscription($this->eleveB);
    }

    private function dansLeCampusB(callable $action): mixed
    {
        app(EntiteCourante::class)->definir([$this->campusB->id]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->campusB->id);
        try {
            return $action();
        } finally {
            app(EntiteCourante::class)->definir([$this->entite->id]);
            app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        }
    }

    /** La page est affichée, puis le navigateur envoie des mises à jour et des appels choisis par l'attaquant. */
    private function forger(User $utilisateur, string $url, string $composant, array $updates, array $calls): TestResponse
    {
        $this->connecter($utilisateur, $this->entite);
        $page = $this->get($url)->assertOk();
        $snapshot = collect(preg_match_all('/wire:snapshot="([^"]+)"/', $page->getContent(), $trouves) ? $trouves[1] : [])
            ->map(fn (string $brut) => html_entity_decode($brut, ENT_QUOTES))
            ->first(fn (string $json) => (json_decode($json, true)['memo']['name'] ?? null) === $composant);
        $this->assertNotNull($snapshot, "Composant $composant introuvable sur $url.");

        $this->app->forgetScopedInstances();
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        $this->actingAs(User::query()->findOrFail($utilisateur->id));

        return $this->withHeader('X-Livewire', 'true')->postJson(app(HandleRequests::class)->getUpdateUri(), [
            'components' => [['snapshot' => $snapshot, 'updates' => $updates, 'calls' => $calls]],
        ]);
    }

    /**
     * Refus du verrou (#[Locked]) : 403 pour l'action $set ; pour une mise à jour directe, 419 sans détail
     * (APP_DEBUG=false, comme en production : phpunit.xml) ou 500 avec le mode débogage.
     */
    private function refuseParLeVerrou(TestResponse $reponse): void
    {
        $this->assertContains($reponse->status(), [403, 419, 500]);
        $this->assertInstanceOf(CannotUpdateLockedPropertyException::class, $reponse->exception);
    }

    private function responsabiliteB(): Responsabilite
    {
        return Responsabilite::query()->with('tuteur')->where('eleve_id', $this->eleveB->eleve_id)->firstOrFail();
    }

    public function test_s01_la_fiche_eleve_ne_modifie_pas_le_parent_d_un_eleve_d_un_autre_campus(): void
    {
        $lien = $this->responsabiliteB();
        $tuteur = $lien->tuteur;

        // Mises à jour forgées : l'identifiant de l'élève affiché est verrouillé.
        $this->refuseParLeVerrou($this->forger($this->secretaire, route('eleves.fiche', $this->eleveA->eleve_id), 'eleves.fiche-eleve', [
            'eleveId' => $this->eleveB->eleve_id, 'responsabiliteId' => $lien->id,
            'tuteur.civilite' => '', 'tuteur.nom' => $tuteur->nom, 'tuteur.prenoms' => $tuteur->prenoms, 'tuteur.telephone' => '05 05 05 05 05',
            'tuteur.telephone_2' => '', 'tuteur.email' => 'pirate@exemple.test', 'tuteur.profession' => '', 'tuteur.adresse' => '',
            'lien.lien' => 'pere', 'lien.contact_prioritaire' => true, 'lien.responsable_financier' => true, 'lien.recoit_emails' => true,
        ], [['path' => '', 'method' => 'enregistrerResponsable', 'params' => []]]));

        $this->assertNull($tuteur->fresh()->email);
    }

    /** Le lien d'un autre élève, passé en paramètre d'une action, est introuvable depuis cette fiche. */
    public function test_s01_le_lien_d_un_autre_eleve_est_introuvable_depuis_la_fiche(): void
    {
        $this->dansLeCampusB(fn () => app(AccesPortail::class)->ouvrir($this->responsabiliteB(), $this->secretaireB));
        $lien = $this->responsabiliteB();
        $this->assertTrue((bool) $lien->acces_portail);

        $this->forger($this->secretaire, route('eleves.fiche', $this->eleveA->eleve_id), 'eleves.fiche-eleve', [], [
            ['path' => '', 'method' => 'fermerPortail', 'params' => [$lien->id]],
        ])->assertNotFound();
        $this->assertTrue((bool) $lien->fresh()->acces_portail);
    }

    public function test_s01_le_nom_du_compte_d_une_famille_d_un_autre_campus_ne_change_pas(): void
    {
        $compteB = $this->dansLeCampusB(fn () => app(AccesPortail::class)->ouvrir($this->responsabiliteB(), $this->secretaireB)['compte']);
        $nom = $compteB->fresh()->nom_famille;

        $this->refuseParLeVerrou($this->forger($this->secretaire, route('eleves.fiche', $this->eleveA->eleve_id), 'eleves.fiche-eleve', ['compteRenomme' => $compteB->id, 'nomCompte' => 'Famille Pirate'], [
            ['path' => '', 'method' => 'renommerCompte', 'params' => []],
        ]));

        $this->assertSame($nom, $compteB->fresh()->nom_famille);
    }

    public function test_s02_un_agent_d_un_autre_campus_ne_se_rattache_pas_par_son_identifiant(): void
    {
        $agentB = $this->dansLeCampusB(fn () => app(Personnels::class)->creer(['nom' => 'Yao', 'prenoms' => 'Kevin', 'telephone' => '0102030405', 'sexe' => 'M',
            'fonction' => 'enseignant', 'statut_contrat' => 'permanent', 'charge_statutaire' => '18'], []));
        $censeur = $this->creerUtilisateur($this->entite, 'censeur', ['doit_changer_mdp' => false]);

        $this->refuseParLeVerrou($this->forger($censeur, route('classes.personnel'), 'classes.liste-personnel', ['doublonId' => $agentB->id], [
            ['path' => '', 'method' => 'rattacher', 'params' => []],
        ]));

        $this->assertSame([$this->campusB->id], $agentB->entites()->pluck('entites.id')->all());
    }

    public function test_s02_le_rattachement_reste_possible_pour_le_numero_saisi(): void
    {
        $agentB = $this->dansLeCampusB(fn () => app(Personnels::class)->creer(['nom' => 'Yao', 'prenoms' => 'Kevin', 'telephone' => '0102030405', 'sexe' => 'M',
            'fonction' => 'enseignant', 'statut_contrat' => 'permanent', 'charge_statutaire' => '18'], []));
        $censeur = $this->creerUtilisateur($this->entite, 'censeur', ['doit_changer_mdp' => false]);
        $this->connecter($censeur, $this->entite);

        // La création trouve la fiche du groupe ; changer ensuite le numéro ne rattache pas une autre personne.
        $ecran = Livewire::test(ListePersonnel::class)->call('creer')
            ->set('nom', 'Yao')->set('prenoms', 'Kevin')->set('sexe', 'M')->set('telephone', '01 02 03 04 05')->set('chargeStatutaire', '18')
            ->call('enregistrer')->assertHasErrors('personnel')->assertSet('doublonId', $agentB->id);
        $ecran->set('telephone', '0102030499')->call('rattacher')->assertHasErrors('personnel');
        $this->assertFalse(Personnel::query()->deLEntiteCourante()->whereKey($agentB->id)->exists());

        $ecran->set('telephone', '01 02 03 04 05')->call('rattacher')->assertHasNoErrors();
        $this->assertTrue(Personnel::query()->deLEntiteCourante()->whereKey($agentB->id)->exists());
    }

    /**
     * Forum (18/12/2026) : le groupe ouvert est dans l'adresse (#[Url]), donc modifiable par le navigateur.
     * Remplacé par le groupe « Tout le personnel » du campus B, l'envoi est introuvable : chaque action
     * revérifie que le compte lit le groupe.
     */
    public function test_forum_un_message_ne_part_pas_dans_le_groupe_d_un_autre_campus(): void
    {
        foreach ([$this->entite->id, $this->campusB->id] as $entiteId) {
            app(Parametres::class)->definir(Modules::ACTIVES, ['forum'], $entiteId);
        }
        app(Modules::class)->oublier();
        app(GroupesForum::class)->synchroniser($this->entite->id);
        $groupeA = GroupeForum::query()->where('entite_id', $this->entite->id)->where('cle', GroupeForum::PERSONNEL)->firstOrFail();
        $groupeB = $this->dansLeCampusB(function () {
            app(GroupesForum::class)->synchroniser($this->campusB->id);

            return GroupeForum::query()->where('entite_id', $this->campusB->id)->where('cle', GroupeForum::PERSONNEL)->firstOrFail();
        });

        $this->forger($this->secretaire, route('forum', ['groupe' => $groupeA->id]), 'forum.forum', ['groupe' => $groupeB->id, 'texte' => 'Bonjour le campus B'], [
            ['path' => '', 'method' => 'envoyer', 'params' => []],
        ])->assertNotFound();
        $this->assertSame(0, MessageForum::query()->where('groupe_id', $groupeB->id)->count());
    }

    /**
     * Forum, lot 5 du 24/12/2026 : l'administration du campus A ne change pas qui écrit dans un groupe du
     * campus B en remplaçant le groupe de l'adresse.
     */
    public function test_forum_l_ecriture_d_un_groupe_d_un_autre_campus_ne_se_change_pas(): void
    {
        foreach ([$this->entite->id, $this->campusB->id] as $entiteId) {
            app(Parametres::class)->definir(Modules::ACTIVES, ['forum'], $entiteId);
        }
        app(Modules::class)->oublier();
        $directeur = $this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]);
        app(GroupesForum::class)->synchroniser($this->entite->id);
        $groupeA = GroupeForum::query()->where('entite_id', $this->entite->id)->where('cle', GroupeForum::PERSONNEL)->firstOrFail();
        $groupeB = $this->dansLeCampusB(function () {
            app(GroupesForum::class)->synchroniser($this->campusB->id);

            return GroupeForum::query()->where('entite_id', $this->campusB->id)->where('cle', GroupeForum::PERSONNEL)->firstOrFail();
        });

        $this->forger($directeur, route('forum', ['groupe' => $groupeA->id]), 'forum.forum', ['groupe' => $groupeB->id], [
            ['path' => '', 'method' => 'changerEcriture', 'params' => [true]],
        ])->assertNotFound();
        $this->assertFalse($this->dansLeCampusB(fn () => (bool) $groupeB->fresh()->ecriture_moderateurs));
    }

    /** Lot 4 du 24/12/2026 : la demande de document d'un autre campus ne se délivre ni ne se refuse d'ici. */
    public function test_documents_une_demande_d_un_autre_campus_ne_se_traite_pas(): void
    {
        $demandeB = $this->dansLeCampusB(fn () => app(DemandesDocuments::class)->demander($this->secretaireB, $this->eleveB, 'certificat_scolarite', null, null));

        $this->forger($this->secretaire, route('documents', ['onglet' => 'demandes']), 'documents.registre-documents', [], [
            ['path' => '', 'method' => 'delivrerDemande', 'params' => [$demandeB->id]],
        ])->assertNotFound();

        $this->assertSame(DemandeDocument::RECUE, $this->dansLeCampusB(fn () => $demandeB->fresh()->statut));
        $this->assertSame(0, DocumentDelivre::query()->withoutGlobalScopes()->count());
    }

    /** La demande à refuser est verrouillée : on ne la remplace pas par celle d'un autre campus. */
    public function test_documents_la_demande_a_refuser_ne_se_remplace_pas(): void
    {
        $demandeB = $this->dansLeCampusB(fn () => app(DemandesDocuments::class)->demander($this->secretaireB, $this->eleveB, 'certificat_scolarite', null, null));

        $this->refuseParLeVerrou($this->forger($this->secretaire, route('documents', ['onglet' => 'demandes']), 'documents.registre-documents',
            ['aRefuser' => $demandeB->id, 'motifRefus' => 'Refus pirate'], [['path' => '', 'method' => 'refuser', 'params' => []]]));

        $this->assertSame(DemandeDocument::RECUE, $this->dansLeCampusB(fn () => $demandeB->fresh()->statut));
    }
}
