<?php

namespace Tests\Feature\Socle;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\TypeDocument;
use App\Domaine\Eleves\Services\DocumentsEleves;
use App\Domaine\Evaluations\Jobs\GenererBulletins;
use App\Domaine\Evaluations\Modeles\Bulletin;
use App\Domaine\Evaluations\Services\Bulletins;
use App\Domaine\Evaluations\Services\ConseilsClasse;
use App\Domaine\Evaluations\Services\Notes;
use App\Domaine\Gestion\Services\Contrats;
use App\Domaine\Socle\Enums\DocumentSigne;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Modeles\Periode;
use App\Domaine\Socle\Modeles\Signature;
use App\Domaine\Socle\Modeles\SignatureDocument;
use App\Domaine\Socle\Services\Signatures;
use App\Livewire\Parametres\Signatures as EcranSignatures;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * Signatures des documents (demande du responsable du 17/12/2026, sur le modèle de Paramétrage ›
 * Signatures électroniques de TalentSys Supérieur) : signataires du campus, qui signe quoi, et
 * impression sur les documents que l'établissement signe.
 */
class SignaturesTest extends EvaluationsTestCase
{
    private User $administrateur;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stockageIsole();
        $this->administrateur = $this->creerUtilisateur($this->entite, 'administrateur', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
    }

    private function png(int $largeur = 1600, int $hauteur = 400): string
    {
        $image = imagecreatetruecolor($largeur, $hauteur);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    /** @param  list<DocumentSigne>  $documents */
    private function signature(string $nom, array $documents, bool $delegation = false, ?Signature $existante = null): array
    {
        return app(Signatures::class)->enregistrer($existante, [
            'nom' => $nom, 'fonction' => 'Le Censeur', 'par_delegation' => $delegation,
            'documents' => array_map(fn (DocumentSigne $d) => $d->value, $documents),
        ], $existante ? null : $this->png(), $this->administrateur);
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

    public function test_l_ecran_ajoute_une_signature_et_dit_qui_signe_quoi(): void
    {
        $this->connecter($this->administrateur, $this->entite);
        $this->get(route('parametres.signatures'))->assertOk()
            ->assertSee('Signatures des documents')->assertSee('Aucune signature déposée')
            ->assertSee('Qui signe quoi')->assertSee('Certificat de scolarité')->assertSee('À la main');

        Livewire::test(EcranSignatures::class)
            ->call('creer')->assertSet('panneau', true)
            ->set('nom', 'KONÉ Ibrahim')->set('fonction', 'Le Proviseur')
            ->set('documents', ['certificat_scolarite', 'bulletin'])
            ->call('enregistrer')->assertSee('Déposez l’image de la signature')
            ->set('image', UploadedFile::fake()->create('signature.pdf', 10, 'application/pdf'))
            ->call('enregistrer')->assertHasErrors('image')
            ->set('image', UploadedFile::fake()->image('signature.png', 1600, 400))
            ->call('enregistrer')->assertHasNoErrors()->assertSet('panneau', false);

        $signature = Signature::query()->firstOrFail();
        $this->assertSame(['KONÉ Ibrahim', 'Le Proviseur', true], [$signature->nom, $signature->fonction, $signature->actif]);
        [$largeur] = getimagesizefromstring((string) Storage::disk('local')->get($signature->image_chemin));
        $this->assertSame(800, $largeur, 'Image ramenée à 800 px au plus.');
        $this->assertEqualsCanonicalizing(['certificat_scolarite', 'bulletin'], SignatureDocument::query()->pluck('document')->map->value->all());

        $this->get(route('parametres.signatures'))->assertOk()
            ->assertSee('KONÉ Ibrahim')->assertDontSee('Désactivée')->assertSee('Certificat de scolarité · Bulletin de notes (chef d’établissement)', false);
        $this->get(route('parametres.signatures.image', $signature->id))->assertOk()->assertHeader('Content-Type', 'image/png');

        // Ni le secrétariat, ni un autre campus.
        $this->connecter($this->secretaire, $this->entite);
        $this->get(route('parametres.signatures'))->assertForbidden();
        $this->get(route('parametres.signatures.image', $signature->id))->assertForbidden();
        $this->refus(fn () => app(Signatures::class)->enregistrer($signature, ['nom' => 'X', 'fonction' => 'Y', 'documents' => ['bulletin']], null, $this->secretaire), 'réservée');
        $lycee = $this->creerEntite(['nom' => 'Lycée voisin']);
        $this->connecter($this->creerUtilisateur($lycee, 'administrateur'), $lycee);
        $this->get(route('parametres.signatures.image', $signature->id))->assertNotFound();
    }

    public function test_un_document_n_a_qu_un_signataire_et_une_signature_desactivee_ne_s_imprime_plus(): void
    {
        $signatures = app(Signatures::class);
        $this->refus(fn () => $this->signature('Sans document', []), 'au moins un document');
        $this->refus(fn () => $signatures->enregistrer(null, ['nom' => 'A', 'fonction' => 'B', 'documents' => ['bulletin']], null, $this->administrateur), 'image');
        $this->refus(fn () => $signatures->enregistrer(null, ['nom' => 'A', 'fonction' => 'B', 'documents' => ['bulletin']], 'pas une image', $this->administrateur), 'PNG ou JPEG');
        $this->refus(fn () => $signatures->enregistrer(null, ['nom' => '', 'fonction' => 'B', 'documents' => ['bulletin']], $this->png(), $this->administrateur), 'nom du signataire');

        $proviseur = $this->signature('KONÉ Ibrahim', [DocumentSigne::CertificatScolarite, DocumentSigne::Bulletin])['signature'];
        $resultat = $this->signature('YAO Marie', [DocumentSigne::CertificatScolarite], true);
        $censeur = $resultat['signature'];
        $this->assertSame(['Certificat de scolarité (KONÉ Ibrahim)'], $resultat['deplaces'], 'Le certificat passe au censeur.');
        $this->assertSame('YAO Marie', $signatures->pour(DocumentSigne::CertificatScolarite, $this->entite->id)['nom'] ?? null);
        $this->assertTrue($signatures->pour(DocumentSigne::CertificatScolarite, $this->entite->id)['delegation'] ?? false);
        $this->assertStringStartsWith('data:image/png;base64,', (string) ($signatures->pour(DocumentSigne::Bulletin, $this->entite->id)['image'] ?? ''));

        // Décocher un document le rend à la main.
        $this->signature('KONÉ Ibrahim', [DocumentSigne::ListeCandidats], false, $proviseur->refresh());
        $this->assertNull($signatures->pour(DocumentSigne::Bulletin, $this->entite->id));
        $this->assertSame('KONÉ Ibrahim', $signatures->pour(DocumentSigne::ListeCandidats, $this->entite->id)['nom'] ?? null);

        $signatures->changerEtat($censeur, false, $this->administrateur);
        $this->assertNull($signatures->pour(DocumentSigne::CertificatScolarite, $this->entite->id), 'Désactivée : plus imprimée.');
        $signatures->changerEtat($censeur, true, $this->administrateur);
        $this->assertSame('YAO Marie', $signatures->pour(DocumentSigne::CertificatScolarite, $this->entite->id)['nom'] ?? null);
    }

    public function test_certificat_et_contrat_impriment_la_signature(): void
    {
        $images = fn (string $pdf) => substr_count($pdf, '/Subtype /Image');
        $documents = app(DocumentsEleves::class);
        $this->payerFraisInscription($this->eleves[0]);
        $avant = $images($documents->contenu($documents->delivrer($this->eleves[0], TypeDocument::CertificatScolarite, $this->secretaire)));
        $contrats = app(Contrats::class);
        $comptable = $this->creerUtilisateur($this->entite, 'comptable', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $contrat = $contrats->enregistrer($this->kouassi, null, ['type' => 'permanent', 'date_debut' => '2025-09-01', 'salaire_base' => '250000'], $comptable);
        $contratAvant = $images($contrats->pdfContrat($contrat, $comptable));

        $this->signature('YAO Marie', [DocumentSigne::CertificatScolarite, DocumentSigne::Contrat], true);

        $this->assertGreaterThan($avant, $images($documents->contenu($documents->delivrer($this->eleves[0], TypeDocument::CertificatScolarite, $this->secretaire))));
        $this->assertGreaterThan($contratAvant, $images($contrats->pdfContrat($contrat, $comptable)));

        // « Je soussigné » reprend le signataire et sa délégation.
        $html = view('pdf.documents.partiels.soussigne', [
            'entite' => Entite::query()->findOrFail($this->entite->id), 'verbe' => 'certifie',
            'signature' => app(Signatures::class)->pour(DocumentSigne::CertificatScolarite, $this->entite->id),
        ])->render();
        $this->assertStringContainsString('Je soussigné, YAO Marie, censeur du '.$this->entite->nom.', agissant par délégation du chef d’établissement, certifie', html_entity_decode($html));
    }

    public function test_le_bulletin_fige_son_signataire_et_imprime_sa_signature(): void
    {
        Queue::fake();
        $signature = $this->signature('KONÉ Ibrahim', [DocumentSigne::Bulletin])['signature'];
        $trimestre = Periode::query()->where('annee_scolaire_id', $this->annee->id)->orderBy('ordre')->firstOrFail();
        $maths = $this->evaluation();
        foreach (['12', '14', '9'] as $i => $note) {
            app(Notes::class)->saisir($maths, $this->eleves[$i], $note, $this->professeur);
        }
        $this->noterEspagnolCommeLesMaths();
        $this->connecter($this->censeur, $this->entite);
        $conseil = app(ConseilsClasse::class)->ouvrir($trimestre, $this->sixieme1);
        foreach ($this->eleves as $eleve) {
            app(ConseilsClasse::class)->enregistrer($conseil, $eleve, 'note_conduite', '15', $this->censeur);
        }
        app(ConseilsClasse::class)->valider($conseil, $this->censeur);
        app()->call([new GenererBulletins($conseil->id), 'handle']);

        $etablissement = Bulletin::query()->firstOrFail()->donnees['contenu']['etablissement'];
        $this->assertSame(['Le Censeur', 'KONÉ Ibrahim', $signature->id], [$etablissement['signataire_titre'], $etablissement['signataire_nom'], $etablissement['signature_id']]);
        $images = fn (string $pdf) => substr_count($pdf, '/Subtype /Image');
        $classe = app(Bulletins::class)->pdfClasse($conseil->refresh());
        $seul = app(Bulletins::class)->pdf(Bulletin::query()->firstOrFail());
        $sansSignature = app(Bulletins::class)->pdf(tap(Bulletin::query()->firstOrFail(), function (Bulletin $b) {
            $donnees = $b->donnees;
            $donnees['contenu']['etablissement']['signature_id'] = null;
            $b->donnees = $donnees;
        }));
        $this->assertGreaterThan($images($sansSignature), $images($seul), 'L’image de la signature est imprimée.');

        // Désactivée ensuite, elle reste sur les bulletins déjà générés : le bulletin seul reste identique au PDF de la classe.
        app(Signatures::class)->changerEtat($signature, false, $this->administrateur);
        $this->assertSame($images($seul), $images(app(Bulletins::class)->pdf(Bulletin::query()->firstOrFail())));
        $this->assertSame($images($classe), $images(app(Bulletins::class)->pdfClasse($conseil->refresh())));
        $this->assertNull(app(Signatures::class)->signataire(DocumentSigne::Bulletin, $this->entite->id), 'Les prochains bulletins se signeront à la main.');
    }
}
