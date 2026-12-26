<?php

namespace Tests\Feature\Portail;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\TypeDepart;
use App\Domaine\Eleves\Modeles\DemandeDocument;
use App\Domaine\Eleves\Modeles\DocumentDelivre;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Eleves\Services\DemandesDocuments;
use App\Domaine\Eleves\Services\Mouvements;
use App\Domaine\Finances\Services\ComptesEleves;
use App\Domaine\Portail\Services\AccesEleves;
use App\Domaine\Portail\Services\AccesPortail;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Support\Montant;
use App\Livewire\Accueil;
use App\Livewire\Documents\RegistreDocuments;
use App\Livewire\Notifications\Cloche;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Eleves\ElevesTestCase;

/**
 * « Demander un document » au portail (lot 4 du 24/12/2026) : le parent, ou l'élève pour les documents
 * simples, demande ; le secrétariat le reçoit dans « À traiter », le prépare, le délivre (document du
 * registre) ou le refuse avec un motif ; la famille suit Reçue → En préparation → Prête → Remise, puis
 * télécharge le PDF ou vient le retirer selon le choix de l'établissement. Une demande en cours par document.
 */
class DemandesDocumentsTest extends ElevesTestCase
{
    private Inscription $aya;

    private Inscription $paul;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-10-15 09:00'));
        $this->stockageIsole();
        $this->aya = $this->inscrire();
        $this->paul = $this->inscrire(['identite' => ['nom' => 'Yao', 'prenoms' => 'Paul', 'sexe' => 'M', 'date_naissance' => '2014-02-02'], 'responsables' => [['telephone' => '0708080801', 'nom' => 'Yao', 'prenoms' => 'Koffi', 'lien' => 'pere']]]);
        // Frais d'inscription payés : inscriptions confirmées (25/12/2026).
        $this->payerFraisInscription($this->aya);
        $this->payerFraisInscription($this->paul);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
    }

    private function compteParent(Inscription $inscription): User
    {
        $responsabilite = Responsabilite::query()->where('eleve_id', $inscription->eleve_id)->firstOrFail();
        $compte = app(AccesPortail::class)->ouvrir($responsabilite, $this->secretaire)['compte'];
        $compte->forceFill(['doit_changer_mdp' => false])->save();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);

        return $compte->fresh();
    }

    private function compteEleve(Inscription $inscription): User
    {
        app(AccesEleves::class)->ouvrirClasse($this->sixieme1, $this->secretaire);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $eleve = User::query()->where('eleve_id', $inscription->eleve_id)->firstOrFail();
        $eleve->forceFill(['doit_changer_mdp' => false])->save();

        return $eleve->fresh();
    }

    private function page(Inscription $inscription): string
    {
        return route('portail.enfant', ['eleve' => $inscription->eleve_id, 'rubrique' => 'documents']);
    }

    /** @param  array<string, string>  $champs */
    private function demander(Inscription $inscription, string $type, array $champs = []): TestResponse
    {
        return $this->post(route('portail.documents.demander', $inscription->eleve_id), ['type' => $type] + $champs);
    }

    /** @param  array<string, array<string, mixed>>  $changements  par document */
    private function regler(array $changements): void
    {
        $test = Livewire::withQueryParams(['onglet' => 'demandes'])->test(RegistreDocuments::class)->call('ouvrirReglages');
        foreach ($changements as $type => $valeurs) {
            foreach ($valeurs as $champ => $valeur) {
                $test->set("reglages.$type.$champ", $valeur);
            }
        }
        $test->call('enregistrerReglages')->assertHasNoErrors();
    }

    /** Décision du 25/12/2026 : sans frais d'inscription payé, le certificat se refuse dès la demande. */
    public function test_inscription_non_confirmee_le_certificat_se_refuse_a_la_demande(): void
    {
        $nouvelle = $this->inscrire(['identite' => ['nom' => 'Bamba', 'prenoms' => 'Ines', 'sexe' => 'F', 'date_naissance' => '2014-03-03'], 'responsables' => [['telephone' => '0708080802', 'nom' => 'Bamba', 'prenoms' => 'Ali', 'lien' => 'pere']]]);
        $this->connecter($this->compteParent($nouvelle), $this->entite);

        $this->demander($nouvelle, 'certificat_scolarite')->assertSessionHas('erreur',
            'L’inscription de Ines n’est pas encore confirmée : il reste '.Montant::formater(25000).' de frais d’inscription à payer à la caisse. Le certificat de scolarité se délivre après ce paiement.');
        $this->assertSame(0, DemandeDocument::query()->count());
        $this->demander($nouvelle, 'attestation_frequentation')->assertSessionHas('succes');
    }

    public function test_le_parent_demande_un_certificat_le_secretariat_le_delivre_la_famille_le_telecharge(): void
    {
        $parent = $this->compteParent($this->aya);
        $this->connecter($parent, $this->entite);
        $this->get(route('portail.enfant', ['eleve' => $this->aya->eleve_id]))->assertOk()->assertSee($this->page($this->aya), false);
        $this->get($this->page($this->aya))->assertOk()
            ->assertSee('Demander un document')->assertSee('Certificat de scolarité')->assertSee('Sous 48 heures · à télécharger ici · gratuit')
            ->assertSee('Certificat de sortie (exeat)')->assertSee('Autre document (précisez)')->assertSee('Aucune demande pour l’instant.')
            // Non proposés par défaut : le parcours scolaire et la carte.
            ->assertDontSee('Parcours scolaire')->assertDontSee('Carte scolaire');

        $this->demander($this->aya, 'certificat_scolarite', ['usage' => 'Allocations familiales (CNPS)'])
            ->assertRedirect($this->page($this->aya))->assertSessionHas('succes');
        // Un seul en cours par document ; jamais pour l'enfant d'un autre.
        $this->demander($this->aya, 'certificat_scolarite')->assertSessionHas('erreur', 'Une demande de ce document est déjà en cours : vous la suivez ci-dessous.');
        $this->demander($this->paul, 'certificat_scolarite')->assertNotFound();
        $this->get($this->page($this->aya))->assertSee('Demande en cours')->assertSee('Reçue')
            ->assertSee('Pour : Allocations familiales (CNPS)')->assertSee('prête au plus tard le 17/10/2026')->assertSee('Retirer la demande');

        $demande = DemandeDocument::query()->sole();
        $this->assertSame([DemandeDocument::RECUE, DemandeDocument::TELECHARGEMENT, 0, $parent->id], [$demande->statut, $demande->mode, $demande->montant, $demande->demandee_par]);
        $this->assertSame('2026-10-17 09:00', $demande->prevue_le->format('Y-m-d H:i'));
        Auth::logout();

        // Le secrétariat est prévenu (cloche, « À traiter ») ; la notification ouvre les demandes.
        $notification = $this->secretaire->notifications()->sole();
        $this->assertSame('Document demandé en ligne', $notification->data['titre']);
        $this->assertSame($parent->nomComplet().' demande « Certificat de scolarité » pour '.$this->aya->eleve->nomComplet().' ('.$this->aya->classe->nom.').', $notification->data['texte']);
        $this->connecter($this->secretaire, $this->entite);
        Livewire::test(Cloche::class)->call('ouvrir', $notification->id)->assertRedirect(route('documents', ['onglet' => 'demandes']));
        Livewire::test(Accueil::class)->assertSee('1 document demandé par les familles')->assertSee('Ouvrir les demandes');
        $this->get(route('documents', ['onglet' => 'demandes']))->assertOk()->assertSee('Demandes des familles')
            ->assertSee('Certificat de scolarité')->assertSee('Pour : Allocations familiales (CNPS)')->assertSee('annoncée pour le 17/10/2026');

        Mail::fake();
        $this->aya->eleve->tuteurs()->firstOrFail()->update(['email' => 'kouassi.jean@exemple.ci']);
        $test = Livewire::withQueryParams(['onglet' => 'demandes'])->test(RegistreDocuments::class)->call('preparer', $demande->id);
        $this->assertSame(DemandeDocument::EN_PREPARATION, $demande->fresh()->statut);
        $test->call('delivrerDemande', $demande->id)->assertDispatched('notifier', message: 'Document délivré : la famille le télécharge sur son portail.');
        $demande->refresh();
        $this->assertSame(DemandeDocument::PRETE, $demande->statut);
        $document = DocumentDelivre::query()->sole();
        $this->assertSame([$document->id, 'CS-2026-00001'], [$demande->document_delivre_id, $document->numero]);
        // Le document entre au registre, comme au guichet.
        $test->call('changerOnglet', 'registre')->assertSee('CS-2026-00001')->assertSee('Valable');
        $test->set('filtre', 'pretes')->call('changerOnglet', 'demandes')->assertSee('Ouvrir CS-2026-00001');
        $message = MessageSortant::query()->sole();
        $this->assertSame(['email', 'kouassi.jean@exemple.ci'], [$message->canal, $message->destinataire]);
        $this->assertSame('Certificat de scolarité prêt pour '.$this->aya->eleve->nomComplet(), $message->sujet);
        $this->assertStringContainsString('Il se télécharge sur le portail des familles, rubrique « Documents ».', $message->contenu);
        Auth::logout();

        // La famille télécharge le PDF : la demande est remise ; un autre parent ne le voit pas.
        $this->connecter($parent, $this->entite);
        $this->get($this->page($this->aya))->assertSee('Prête depuis le 15/10/2026 : à télécharger ici.')->assertSee('Télécharger (PDF)')->assertDontSee('Retirer la demande');
        $reponse = $this->get(route('portail.documents.telecharger', $demande->id))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $reponse->getContent());
        $this->assertSame(DemandeDocument::REMISE, $demande->fresh()->statut);
        $this->get($this->page($this->aya))->assertSee('Remise le 15/10/2026.')->assertSee('Télécharger (PDF)');
        // Remise : le document se demande de nouveau.
        $this->demander($this->aya, 'certificat_scolarite')->assertSessionHas('succes');
        Auth::logout();
        $this->connecter($this->compteParent($this->paul), $this->entite);
        $this->get(route('portail.documents.telecharger', $demande->id))->assertNotFound();
    }

    public function test_l_eleve_ne_demande_que_les_documents_simples(): void
    {
        $eleve = $this->compteEleve($this->paul);
        $this->connecter($eleve, $this->entite);
        $this->get($this->page($this->paul))->assertOk()->assertSee('Attestation de fréquentation')
            ->assertDontSee('Certificat de sortie (exeat)')->assertDontSee('Autre document (précisez)')
            ->assertSee('Le certificat de sortie et les autres documents se demandent depuis le portail d’un parent.');
        $this->demander($this->paul, 'certificat_sortie')->assertSessionHas('erreur', 'Le certificat de sortie se demande par un parent, depuis son propre portail.');
        $this->demander($this->paul, 'autre', ['precision' => 'Relevé de notes'])->assertSessionHas('erreur', 'Ce document se demande par un parent, depuis son propre portail.');
        $this->demander($this->paul, 'attestation_frequentation', ['usage' => 'Inscription au concours'])->assertSessionHas('succes');
        $demande = DemandeDocument::query()->sole();
        $this->assertSame($eleve->id, $demande->demandee_par);

        // L'élève retire sa demande tant qu'elle n'est pas commencée.
        $this->post(route('portail.documents.retirer', $demande->id))->assertRedirect($this->page($this->paul))->assertSessionHas('succes', 'Demande retirée.');
        $this->assertSame(DemandeDocument::RETIREE, $demande->fresh()->statut);
        $this->get($this->page($this->paul))->assertSee('Retirée le 15/10/2026.');
        Auth::logout();

        // Celle d'un parent, il ne la retire pas ; un parent, si.
        $parent = $this->compteParent($this->paul);
        $this->connecter($parent, $this->entite);
        $this->demander($this->paul, 'certificat_scolarite')->assertSessionHas('succes');
        $duParent = DemandeDocument::query()->where('type', 'certificat_scolarite')->sole();
        Auth::logout();
        $this->connecter($eleve, $this->entite);
        $this->get($this->page($this->paul))->assertSee('Certificat de scolarité')->assertDontSee('Retirer la demande');
        $this->post(route('portail.documents.retirer', $duParent->id))->assertSessionHas('erreur', 'Seul le parent qui l’a faite peut retirer cette demande.');
        Auth::logout();

        // Commencée par le secrétariat, elle ne se retire plus.
        $this->connecter($this->secretaire, $this->entite);
        Livewire::withQueryParams(['onglet' => 'demandes'])->test(RegistreDocuments::class)->call('preparer', $duParent->id);
        Auth::logout();
        $this->connecter($parent, $this->entite);
        $this->post(route('portail.documents.retirer', $duParent->id))->assertSessionHas('erreur', 'Le secrétariat a déjà commencé cette demande : adressez-vous à lui.');
        $this->get($this->page($this->paul))->assertSee('En préparation')->assertSee('Le secrétariat la prépare depuis le 15/10/2026');
    }

    public function test_autre_document_a_retirer_avec_frais_et_impayes_signales(): void
    {
        $this->connecter($this->secretaire, $this->entite);
        Livewire::withQueryParams(['onglet' => 'demandes'])->test(RegistreDocuments::class)->call('ouvrirReglages')
            ->assertSee('Documents proposés aux familles')->assertSee('Tout cocher')->assertSee('Demandé par un parent seulement')
            ->set('reglages.autre.montant', 'mille')->call('enregistrerReglages')
            ->assertHasErrors('reglages')->assertSee('Les frais de « Autre document » s’écrivent en chiffres');
        $this->regler(['autre' => ['montant' => '1 000', 'delai' => '168']]);
        $this->assertSame(1000, app(DemandesDocuments::class)->reglages($this->entite->id)['autre']['montant']);
        Auth::logout();

        $parent = $this->compteParent($this->aya);
        $this->connecter($parent, $this->entite);
        $this->get($this->page($this->aya))->assertSee('Sous une semaine · à retirer au secrétariat · '.Montant::formater(1000).' à régler à la caisse');
        $this->demander($this->aya, 'autre', ['precision' => ' '])->assertSessionHas('erreur', 'Dites quel document vous voulez, par exemple « relevé de notes du 1er trimestre » (160 caractères au plus).');
        $this->demander($this->aya, 'autre', ['precision' => 'Relevé de notes du 1er trimestre', 'usage' => 'Bourse'])->assertSessionHas('succes');
        // Plusieurs « autre » à la fois, trois au plus.
        $this->demander($this->aya, 'autre', ['precision' => 'Certificat de travail du père'])->assertSessionHas('succes');
        $this->demander($this->aya, 'autre', ['precision' => 'Duplicata du bulletin'])->assertSessionHas('succes');
        $this->demander($this->aya, 'autre', ['precision' => 'Encore un'])->assertSessionHas('erreur', '3 demandes d’autres documents sont déjà en cours : attendez la réponse du secrétariat.');
        $demande = DemandeDocument::query()->where('precision', 'Relevé de notes du 1er trimestre')->sole();
        $this->assertSame([1000, DemandeDocument::RETRAIT], [$demande->montant, $demande->mode]);
        Auth::logout();

        // Le secrétariat voit les frais du document et les frais scolaires échus, sans être bloqué.
        $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00'));
        $situation = app(ComptesEleves::class)->situation($this->aya);
        $echu = $situation['echu'] + $situation['arrieres'];
        $this->assertGreaterThan(0, $echu, 'Les frais de base sont échus au 1er décembre.');
        Mail::fake();
        $this->aya->eleve->tuteurs()->firstOrFail()->update(['email' => 'kouassi.jean@exemple.ci']);
        $this->connecter($this->secretaire, $this->entite);
        Livewire::withQueryParams(['onglet' => 'demandes'])->test(RegistreDocuments::class)
            ->assertSee('Relevé de notes du 1er trimestre')->assertSee('En retard')
            ->assertSee('Frais du document : '.Montant::formater(1000))->assertSee('Frais scolaires échus impayés : '.Montant::formater($echu))
            ->assertSee('Prêt à retirer')
            ->call('delivrerDemande', $demande->id)->assertDispatched('notifier', message: 'Document prêt : la famille est prévenue qu’elle le retire ici, avec le reçu de caisse des frais.');
        $demande->refresh();
        $this->assertSame([DemandeDocument::PRETE, null], [$demande->statut, $demande->document_delivre_id]);
        $this->assertStringContainsString('Il est à retirer au secrétariat. Frais : '.Montant::formater(1000).', à régler d’abord à la caisse ; présentez le reçu au secrétariat.', MessageSortant::query()->sole()->contenu);
        Auth::logout();

        $this->connecter($parent, $this->entite);
        $this->get($this->page($this->aya))->assertSee('Prête depuis le 01/12/2026 : à retirer au secrétariat.')->assertDontSee('Télécharger (PDF)');
        $this->get(route('portail.documents.telecharger', $demande->id))->assertSessionHas('erreur', 'Ce document est payant : réglez les frais à la caisse, puis retirez-le au secrétariat avec le reçu.');
        Auth::logout();

        $this->connecter($this->secretaire, $this->entite);
        Livewire::withQueryParams(['onglet' => 'demandes', 'filtre' => 'pretes'])->test(RegistreDocuments::class)
            ->call('remettre', $demande->id)->assertDispatched('notifier', message: 'Document remis à la famille.');
        $this->assertSame(DemandeDocument::REMISE, $demande->fresh()->statut);
    }

    /**
     * Audit A-04 du 26/12/2026 : un document payant ne se télécharge jamais (les frais se règlent à la
     * caisse, aucun frais n'entre au compte de l'élève) ; il se retire au secrétariat avec le reçu, même
     * réglé « Sur le portail », et même pour une demande faite avant ce changement.
     */
    public function test_un_document_payant_se_retire_au_secretariat_jamais_en_telechargement(): void
    {
        $this->connecter($this->secretaire, $this->entite);
        $this->regler(['certificat_scolarite' => ['mode' => DemandeDocument::TELECHARGEMENT, 'montant' => '500']]);
        $reglage = app(DemandesDocuments::class)->reglages($this->entite->id)['certificat_scolarite'];
        $this->assertSame([DemandeDocument::RETRAIT, 500], [$reglage['mode'], $reglage['montant']]);
        // Redevenu gratuit, il se télécharge de nouveau.
        $this->regler(['certificat_scolarite' => ['mode' => DemandeDocument::TELECHARGEMENT, 'montant' => '0']]);
        $this->assertSame(DemandeDocument::TELECHARGEMENT, app(DemandesDocuments::class)->reglages($this->entite->id)['certificat_scolarite']['mode']);
        Auth::logout();

        // Demande d'avant le changement : téléchargement et frais. Délivrée, elle reste à retirer.
        $parent = $this->compteParent($this->aya);
        $this->connecter($parent, $this->entite);
        $this->demander($this->aya, 'certificat_scolarite')->assertSessionHas('succes');
        $demande = DemandeDocument::query()->sole();
        $demande->forceFill(['montant' => 500])->save();
        $this->assertSame(DemandeDocument::TELECHARGEMENT, $demande->mode);
        Auth::logout();

        Mail::fake();
        $this->aya->eleve->tuteurs()->firstOrFail()->update(['email' => 'kouassi.jean@exemple.ci']);
        $this->connecter($this->secretaire, $this->entite);
        Livewire::withQueryParams(['onglet' => 'demandes'])->test(RegistreDocuments::class)
            ->call('delivrerDemande', $demande->id)
            ->assertDispatched('notifier', message: 'Document prêt : la famille est prévenue qu’elle le retire ici, avec le reçu de caisse des frais.');
        $this->assertStringContainsString('Il est à retirer au secrétariat. Frais : '.Montant::formater(500), MessageSortant::query()->sole()->contenu);
        Auth::logout();

        $this->connecter($parent, $this->entite);
        $this->get($this->page($this->aya))->assertSee('à retirer au secrétariat.')->assertDontSee('Télécharger (PDF)');
        $this->get(route('portail.documents.telecharger', $demande->id))
            ->assertSessionHas('erreur', 'Ce document est payant : réglez les frais à la caisse, puis retirez-le au secrétariat avec le reçu.');
        $this->assertSame(DemandeDocument::PRETE, $demande->fresh()->statut, 'Rien n’est marqué remis.');
    }

    public function test_refus_avec_motif_puis_exeat_apres_le_depart(): void
    {
        $parent = $this->compteParent($this->aya);
        $this->connecter($parent, $this->entite);
        $this->demander($this->aya, 'certificat_sortie', ['usage' => 'Inscription à Bouaké'])->assertSessionHas('succes');
        $demande = DemandeDocument::query()->sole();
        Auth::logout();

        Mail::fake();
        $this->aya->eleve->tuteurs()->firstOrFail()->update(['email' => 'kouassi.jean@exemple.ci']);
        $this->connecter($this->secretaire, $this->entite);
        // Pas d'exeat avant le départ : le secrétariat le lit, la demande reste à traiter.
        Livewire::withQueryParams(['onglet' => 'demandes'])->test(RegistreDocuments::class)
            ->call('delivrerDemande', $demande->id)->assertDispatched('notifier', message: "Le certificat de sortie se délivre après l'enregistrement du départ.", ton: 'erreur')
            ->call('demanderRefus', $demande->id)->assertSee('Refuser la demande : Certificat de sortie (exeat)')
            ->call('refuser')->assertHasErrors('motifRefus')
            ->set('motifRefus', 'Le départ n’est pas encore enregistré : passez au secrétariat')->call('refuser')->assertHasNoErrors()
            ->assertSet('aRefuser', null);
        $this->assertSame(DemandeDocument::REFUSEE, $demande->fresh()->statut);
        $message = MessageSortant::query()->sole();
        $this->assertSame('Demande de document pour '.$this->aya->eleve->nomComplet(), $message->sujet);
        $this->assertStringContainsString('n’a pas été acceptée par le secrétariat : Le départ n’est pas encore enregistré : passez au secrétariat.', $message->contenu);
        Auth::logout();

        // La famille lit le motif et redemande ; le départ enregistré, l'exeat se délivre, à retirer.
        $this->connecter($parent, $this->entite);
        $this->get($this->page($this->aya))->assertSee('Refusée le 15/10/2026 : Le départ n’est pas encore enregistré : passez au secrétariat');
        $this->demander($this->aya, 'certificat_sortie')->assertSessionHas('succes');
        $nouvelle = DemandeDocument::query()->where('statut', DemandeDocument::RECUE)->sole();
        Auth::logout();

        app(Mouvements::class)->enregistrerDepart($this->aya, TypeDepart::Transfert, CarbonImmutable::today(), 'Mutation', 'Lycée de Bouaké');
        $this->connecter($this->secretaire, $this->entite);
        Livewire::withQueryParams(['onglet' => 'demandes'])->test(RegistreDocuments::class)->call('delivrerDemande', $nouvelle->id);
        $nouvelle->refresh();
        $this->assertSame(DemandeDocument::PRETE, $nouvelle->statut);
        $this->assertStringStartsWith('CE-2026-', $nouvelle->document->numero);
        Auth::logout();

        // Après le départ : plus de certificat de scolarité, mais une attestation de fréquentation.
        $this->connecter($parent, $this->entite);
        $this->get($this->page($this->aya))->assertSee('Prête depuis le 15/10/2026 : à retirer au secrétariat.')->assertDontSee('Télécharger (PDF)')
            ->assertSee('Attestation de fréquentation');
        $this->demander($this->aya, 'certificat_scolarite')->assertSessionHas('erreur', 'Aya a quitté l’établissement : demandez plutôt une attestation de fréquentation ou un certificat de sortie.');
    }

    public function test_documents_non_proposes_droits_et_apercu(): void
    {
        // Rien de proposé et aucune demande : la rubrique disparaît du menu du portail.
        $this->connecter($this->secretaire, $this->entite);
        $this->regler(array_fill_keys(array_keys(DemandesDocuments::DOCUMENTS), ['propose' => false]));
        Auth::logout();
        $parent = $this->compteParent($this->aya);
        $this->connecter($parent, $this->entite);
        $this->get(route('portail.enfant', ['eleve' => $this->aya->eleve_id]))->assertOk()->assertDontSee($this->page($this->aya), false);
        $this->get($this->page($this->aya))->assertOk()->assertSee('Aucun document ne se demande en ligne pour l’instant : adressez-vous au secrétariat.');
        $this->demander($this->aya, 'certificat_scolarite')->assertSessionHas('erreur', 'Ce document ne se demande pas en ligne dans cet établissement : adressez-vous au secrétariat.');
        Auth::logout();

        // Un enseignant ne traite pas les demandes, ni ne règle les documents.
        $this->connecter($this->secretaire, $this->entite);
        $this->regler(['certificat_scolarite' => ['propose' => true]]);
        Auth::logout();
        $this->connecter($parent, $this->entite);
        $this->demander($this->aya, 'certificat_scolarite')->assertSessionHas('succes');
        $demande = DemandeDocument::query()->sole();
        Auth::logout();
        $professeur = $this->creerUtilisateur($this->entite, 'enseignant', ['doit_changer_mdp' => false]);
        $this->connecter($professeur, $this->entite);
        $this->get(route('documents', ['onglet' => 'demandes']))->assertForbidden();
        Livewire::test(RegistreDocuments::class)->call('delivrerDemande', $demande->id)->assertForbidden();
        Livewire::test(RegistreDocuments::class)->call('ouvrirReglages')->assertForbidden();
        $this->assertSame(DemandeDocument::RECUE, $demande->fresh()->statut);
        try {
            app(DemandesDocuments::class)->preparer($demande, $professeur);
            $this->fail('Le service refuse aussi.');
        } catch (RegleMetierException $erreur) {
            $this->assertSame('Seul le secrétariat traite les documents demandés par les familles.', $erreur->getMessage());
        }

        // L'aperçu du portail (super administrateur) ne demande rien.
        $apercu = (new User)->forceFill(['tuteur_id' => $parent->tuteur_id]);
        $this->expectExceptionMessage('L’aperçu du portail ne permet pas de demander un document.');
        app(DemandesDocuments::class)->demander($apercu, $this->aya, 'attestation_frequentation', null, null);
    }
}
