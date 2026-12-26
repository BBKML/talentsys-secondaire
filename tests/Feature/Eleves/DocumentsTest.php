<?php

namespace Tests\Feature\Eleves;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Eleves\Enums\TypeDepart;
use App\Domaine\Eleves\Enums\TypeDocument;
use App\Domaine\Eleves\Modeles\DocumentDelivre;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Services\DocumentsEleves;
use App\Domaine\Eleves\Services\Eleves;
use App\Domaine\Eleves\Services\Mouvements;
use App\Domaine\EmploisDuTemps\Modeles\Creneau;
use App\Domaine\EmploisDuTemps\Services\EmploisDuTemps;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Services\Affectations;
use App\Domaine\Pedagogie\Services\Personnels;
use App\Domaine\Pedagogie\Services\Programmes;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Support\Montant;
use App\Livewire\Documents\RegistreDocuments;
use App\Livewire\Eleves\FicheEleve;
use App\Livewire\Inscriptions\NouvelleInscription;
use App\Livewire\Parametres\Etablissement;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

/** ELV-10, ELV-11, RG-ELV-08, CA-ELV-05 : documents délivrés, registre, vérification par QR. */
class DocumentsTest extends ElevesTestCase
{
    private string $stockage;

    protected function setUp(): void
    {
        parent::setUp();

        // Stockage propre à chaque test : rien n'est écrit dans celui de l'application.
        $this->stockage = storage_path('framework/testing/documents-'.Str::lower(Str::random(10)));
        Storage::set('local', Storage::build(['driver' => 'local', 'root' => $this->stockage, 'throw' => true]));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->stockage);
        parent::tearDown();
    }

    /** Frais d'inscription payé : l'inscription est confirmée, ses documents se délivrent (25/12/2026). */
    protected function inscrire(array $valeurs = [], ?Classe $classe = null): Inscription
    {
        $inscription = parent::inscrire($valeurs, $classe);
        $this->payerFraisInscription($inscription);

        return $inscription;
    }

    private function delivrer(TypeDocument $type, $inscription = null): DocumentDelivre
    {
        return app(DocumentsEleves::class)->delivrer($inscription ?? $this->inscrire(), $type, $this->secretaire);
    }

    /** Décision du 25/12/2026 : l'élève est en classe, mais certificat et carte attendent le frais d'inscription. */
    public function test_inscription_non_confirmee_ni_certificat_ni_carte(): void
    {
        $inscription = parent::inscrire();
        $message = 'L’inscription de Aya n’est pas encore confirmée : il reste '.Montant::formater(25000).' de frais d’inscription à payer à la caisse.';
        foreach ([[TypeDocument::CertificatScolarite, 'Le certificat de scolarité'], [TypeDocument::CarteScolaire, 'La carte scolaire']] as [$type, $document]) {
            try {
                $this->delivrer($type, $inscription);
                $this->fail("Refus attendu : {$type->value}.");
            } catch (RegleMetierException $erreur) {
                $this->assertSame("$message $document se délivre après ce paiement.", $erreur->getMessage());
            }
        }
        $this->assertSame(0, DocumentDelivre::query()->count());
        // Les autres documents restent possibles, et l'élève est bien dans sa classe.
        $this->delivrer(TypeDocument::AttestationFrequentation, $inscription);
        $this->assertTrue(Inscription::query()->actives()->nonConfirmees()->whereKey($inscription->id)->exists());

        // Frais payé : confirmée, le certificat se délivre.
        $this->payerFraisInscription($inscription);
        $this->assertFalse(Inscription::query()->nonConfirmees()->whereKey($inscription->id)->exists());
        $this->assertSame('CS-2026-00001', $this->delivrer(TypeDocument::CertificatScolarite, $inscription)->numero);
    }

    public function test_un_certificat_est_numerote_conserve_et_inscrit_au_registre(): void
    {
        $inscription = $this->inscrire();
        $premier = $this->delivrer(TypeDocument::CertificatScolarite, $inscription);
        $second = $this->delivrer(TypeDocument::CertificatScolarite, $inscription);
        $attestation = $this->delivrer(TypeDocument::AttestationFrequentation, $inscription);

        $this->assertSame(['CS-2026-00001', 'CS-2026-00002', 'AF-2026-00001'], [$premier->numero, $second->numero, $attestation->numero]);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{32}$/', $premier->jeton_verification);
        $this->assertNotSame($premier->jeton_verification, $second->jeton_verification);

        $pdf = app(DocumentsEleves::class)->contenu($premier);
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertSame($premier->empreinte_sha256, hash('sha256', $pdf));
        $this->assertSame($this->entite->id, $premier->entite_id);
    }

    public function test_un_fichier_altere_est_refuse(): void
    {
        $document = $this->delivrer(TypeDocument::CertificatScolarite);
        Storage::disk('local')->put($document->fichier_chemin, '%PDF falsifié');

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionMessage('a été altéré');
        app(DocumentsEleves::class)->contenu($document);
    }

    public function test_les_documents_suivent_l_etat_de_l_inscription(): void
    {
        $inscription = $this->inscrire();
        $service = app(DocumentsEleves::class);

        try {
            $service->delivrer($inscription, TypeDocument::CertificatSortie, $this->secretaire);
            $this->fail('Pas de certificat de sortie sans départ.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString("après l'enregistrement du départ", $erreur->getMessage());
        }

        app(Mouvements::class)->enregistrerDepart($inscription, TypeDepart::Transfert, CarbonImmutable::today(), 'Mutation', 'Lycée de Bouaké');
        $exeat = $service->delivrer($inscription->refresh(), TypeDocument::CertificatSortie, $this->secretaire);
        $this->assertSame('CE-2026-00001', $exeat->numero);

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionMessage("a quitté l'établissement");
        $service->delivrer($inscription, TypeDocument::CertificatScolarite, $this->secretaire);
    }

    public function test_carte_scolaire_avec_photo_et_fiche_d_inscription(): void
    {
        $inscription = $this->inscrire();
        $image = imagecreatetruecolor(400, 500);
        ob_start();
        imagejpeg($image);
        app(Eleves::class)->enregistrerPhoto($inscription->eleve, (string) ob_get_clean());

        $carte = $this->delivrer(TypeDocument::CarteScolaire, $inscription->refresh());
        $fiche = $this->delivrer(TypeDocument::FicheInscription, $inscription);

        foreach ([$carte, $fiche] as $document) {
            $this->assertStringStartsWith('%PDF', app(DocumentsEleves::class)->contenu($document));
        }
        $this->assertSame(['CA-2026-00001', 'FI-2026-00001'], [$carte->numero, $fiche->numero]);
    }

    public function test_carnet_de_correspondance_exige_un_reglement_interieur(): void
    {
        $inscription = $this->inscrire();

        try {
            $this->delivrer(TypeDocument::CarnetCorrespondance, $inscription);
            $this->fail('Le carnet ne peut pas être délivré sans règlement intérieur.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('Renseignez le règlement intérieur', $erreur->getMessage());
        }

        $this->assertDatabaseMissing('documents_delivres', ['type' => TypeDocument::CarnetCorrespondance->value]);
    }

    public function test_carnet_imprime_photo_classe_emploi_du_temps_et_reglement(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-09-07 08:00'));
        $inscription = $this->inscrire();
        $image = imagecreatetruecolor(400, 500);
        ob_start();
        imagejpeg($image);
        app(Eleves::class)->enregistrerPhoto($inscription->eleve, (string) ob_get_clean());
        imagedestroy($image);
        $this->entite->update(['reglement_interieur' => 'Respecter les horaires de l’établissement.']);

        $censeur = $this->creerUtilisateur($this->entite, 'censeur', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $matieres = Matiere::query()->where('code', 'MATH')->firstOrFail();
        $niveau = Niveau::query()->where('code', '6e')->firstOrFail();
        app(Programmes::class)->definirCoefficient($this->annee, $matieres, $niveau, null, '3');
        $personnel = app(Personnels::class)->creer([
            'nom' => 'Kouassi', 'prenoms' => 'Awa', 'sexe' => 'F', 'fonction' => 'enseignant',
            'statut_contrat' => 'permanent', 'charge_statutaire' => '18',
        ], [$matieres->id]);
        app(Affectations::class)->affecter($this->sixieme1, $matieres, $personnel);

        $emplois = app(EmploisDuTemps::class);
        $emplois->creneauxHabituels($this->entite->id, $censeur);
        $emploi = $emplois->creer(['libelle' => 'Emploi 2026-2027', 'valide_du' => '2026-09-07'], $this->entite->id, $censeur);
        $creneau = Creneau::query()->where('heure_debut', '07:30:00')->firstOrFail();
        $emplois->placer($emploi, [
            'classe_id' => $this->sixieme1->id,
            'matiere_id' => $matieres->id,
            'jour' => 1,
            'creneau_id' => $creneau->id,
        ], $censeur);
        $emplois->publier($emploi, $censeur);

        $carnet = $this->delivrer(TypeDocument::CarnetCorrespondance, $inscription->refresh());
        $this->assertSame('CC-2026-00001', $carnet->numero);
        $this->assertStringStartsWith('%PDF', app(DocumentsEleves::class)->contenu($carnet));
    }

    /** CA-ELV-05, RG-ELV-08 : la page publique confirme l'authenticité, sans rien révéler d'autre. */
    public function test_verification_publique_par_le_qr(): void
    {
        $inscription = $this->inscrire(['identite' => ['matricule_national' => 'CI-778899']]);
        // Matricule distinctif : le numéro du document (CS-2026-00001) contient « 26-00001 ».
        app(Eleves::class)->corrigerMatricule($inscription->eleve, 'MAT-4455', 'Matricule de démonstration du test');
        $document = $this->delivrer(TypeDocument::CertificatScolarite, $inscription->refresh());
        auth()->logout();

        $page = $this->get(route('verification', $document->jeton_verification));
        $page->assertOk()
            ->assertSee('Document authentique')->assertSee('Collège Les Flamboyants')
            ->assertSee('Certificat de scolarité')->assertSee('KOUASSI Aya')->assertSee('6e 1')->assertSee('2026-2027')
            ->assertSee('CS-2026-00001');
        // Ni matricule, ni date de naissance, ni contact du responsable.
        foreach (['MAT-4455', 'CI-778899', '12/05/2014', '07 07 12 34 56', 'Jean'] as $donnee) {
            $page->assertDontSee($donnee);
        }

        app(DocumentsEleves::class)->annuler($document, 'Erreur sur la classe');
        $this->get(route('verification', $document->jeton_verification))->assertOk()->assertSee('Document annulé')->assertDontSee('Document authentique');

        $this->get(route('verification', str_repeat('x', 32)))->assertNotFound()->assertSee('Document introuvable');
        $this->get('/verification/court')->assertNotFound();
    }

    public function test_telechargement_cloisonne(): void
    {
        $document = $this->delivrer(TypeDocument::CertificatScolarite);

        $this->connecter($this->creerUtilisateur($this->entite, 'directeur'), $this->entite);
        $this->get(route('documents.pdf', $document->id))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $lycee = $this->creerEntite();
        $this->connecter($this->creerUtilisateur($lycee, 'secretaire'), $lycee);
        $this->get(route('documents.pdf', $document->id))->assertNotFound();
    }

    public function test_delivrer_et_annuler_depuis_la_fiche_et_le_registre(): void
    {
        Mail::fake();
        $inscription = $this->inscrire();
        $inscription->eleve->tuteurs()->firstOrFail()->update(['email' => 'kouassi.jean@exemple.ci']);
        $this->connecter($this->secretaire, $this->entite);

        Livewire::test(FicheEleve::class, ['eleve' => $inscription->eleve_id])
            ->set('section', 'documents')
            ->assertSee('Délivrer un document')->assertDontSee('Certificat de sortie (exeat)')
            ->call('delivrerDocument', 'certificat_scolarite')
            ->assertHasNoErrors()
            ->assertSee('prêt à imprimer')->assertSee('CS-2026-00001');

        $document = DocumentDelivre::query()->sole();
        $this->get(route('documents'))->assertOk()->assertSee('CS-2026-00001')->assertSee('Valable');

        Livewire::test(RegistreDocuments::class)
            ->call('demanderAnnulation', $document->id)->set('motif', 'non')->call('annuler')->assertHasErrors('motif')
            ->set('motif', 'Erreur sur le lieu de naissance')->call('annuler')->assertHasNoErrors()->assertSee('Annulé');
        $this->assertTrue($document->refresh()->estAnnule());
        // La famille est prévenue, sans le motif interne.
        $message = MessageSortant::query()->sole();
        $this->assertSame('kouassi.jean@exemple.ci', $message->destinataire);
        $this->assertSame('Document annulé : Certificat de scolarité — KOUASSI Aya', $message->sujet);
        $this->assertStringContainsString('délivré le '.$document->delivre_le->format('d/m/Y').' pour KOUASSI Aya a été annulé', $message->contenu);
        $this->assertStringNotContainsString('lieu de naissance', $message->contenu);

        // Le directeur consulte la fiche, sans registre ni délivrance.
        $this->connecter($this->creerUtilisateur($this->entite, 'directeur'), $this->entite);
        $this->get(route('documents'))->assertForbidden();
        Livewire::test(FicheEleve::class, ['eleve' => $inscription->eleve_id])->call('delivrerDocument', 'certificat_scolarite')->assertForbidden();
    }

    public function test_le_registre_n_ouvre_pas_tout_seul_le_panneau_d_annulation(): void
    {
        // Défaut D-28 : la boucle du tableau laissait sa variable remplie et le panneau « Annuler le
        // document » s'ouvrait à l'arrivée, sur le dernier document de la liste.
        $document = $this->delivrer(TypeDocument::CertificatScolarite);
        $this->connecter($this->secretaire, $this->entite);

        $this->get(route('documents'))->assertOk()->assertSee($document->numero)->assertDontSee('Annuler le document');

        Livewire::test(RegistreDocuments::class)
            ->assertDontSee('Annuler le document')
            ->call('demanderAnnulation', $document->id)
            ->assertSee('Annuler le document '.$document->numero)
            ->call('fermerPanneau')
            ->assertDontSee('Annuler le document');
        $this->assertFalse($document->refresh()->estAnnule());
    }

    public function test_imprimer_la_fiche_d_inscription_apres_l_inscription(): void
    {
        $this->connecter($this->secretaire, $this->entite);

        Livewire::test(NouvelleInscription::class)
            ->set('nom', 'Kouassi')->set('prenoms', 'Aya')->set('sexe', 'F')->set('dateNaissance', '2014-05-12')
            ->set('responsables.0.telephone', '0707123456')->set('responsables.0.nom', 'Kouassi')->set('responsables.0.prenoms', 'Jean')->set('responsables.0.lien', 'pere')
            ->set('niveauId', $this->sixieme1->niveau_id)
            ->call('inscrire')
            ->call('imprimerFiche')
            ->assertHasNoErrors()
            ->assertFileDownloaded()
            ->assertSee('Télécharger de nouveau la fiche d’inscription');

        $this->assertSame('fiche_inscription', DocumentDelivre::query()->sole()->type->value);
    }

    /** SOC-03 : logo et cachet des documents, déposés dans Paramètres. */
    public function test_logo_et_cachet_de_l_etablissement(): void
    {
        $this->connecter($this->creerUtilisateur($this->entite, 'administrateur'), $this->entite);

        Livewire::test(Etablissement::class)
            ->call('editer', $this->entite->id)
            ->set('logo', UploadedFile::fake()->image('logo.png', 1200, 600))
            ->assertHasNoErrors()
            ->set('cachet', UploadedFile::fake()->create('cachet.pdf', 10, 'application/pdf'))
            ->assertHasErrors('cachet');

        $this->entite->refresh();
        $this->assertNotNull($this->entite->logo_chemin);
        [$largeur] = getimagesizefromstring(Storage::disk('local')->get($this->entite->logo_chemin));
        $this->assertSame(600, $largeur);
        $this->get(route('entites.image', ['entite' => $this->entite->id, 'quoi' => 'logo']))->assertOk();

        // Le certificat embarque le logo.
        $document = $this->delivrer(TypeDocument::CertificatScolarite);
        $this->assertGreaterThan(0, substr_count(app(DocumentsEleves::class)->contenu($document), '/Subtype /Image'));
    }
}
