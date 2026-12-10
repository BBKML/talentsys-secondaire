<?php

namespace Tests\Feature\Captures;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\TypeDocument;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Services\AnnuaireEleves;
use App\Domaine\Eleves\Services\DocumentsEleves;
use App\Domaine\Eleves\Services\ListesClasse;
use App\Domaine\Finances\Modeles\Encaissement;
use App\Domaine\Finances\Services\Impayes;
use App\Domaine\Finances\Services\RecusPdf;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Demonstration\JeuDemonstration;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EnteteDocuments;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use Spatie\Permission\PermissionRegistrar;
use Tests\FeatureTestCase;

/**
 * S3-11 : exemples de PDF produits à partir du jeu de démonstration, sur la base de test (dans la
 * transaction du test, rien n'est conservé en base). Hors suite normale : lancer à part avec
 * `php artisan test --group captures`. Les fichiers vont dans docs/captures/pdf/ (non versionné).
 */
#[Group('captures')]
class ExemplesPdfTest extends FeatureTestCase
{
    public function test_exemples_de_pdf_depuis_la_demonstration(): void
    {
        $this->stockageIsole();
        app(JeuDemonstration::class)->generer(40, fn () => null);

        $college = Entite::query()->where('code', 'DEMO-C')->sole();
        $comptable = $this->compteDe($college, 'comptable');
        $secretaire = $this->compteDe($college, 'secretaire');
        $dossier = base_path('docs/captures/pdf');
        File::ensureDirectoryExists($dossier);
        $ecrits = [];

        $this->connecter($secretaire, $college);
        $annee = AnneeScolaire::active();
        $classe = Classe::query()->where('annee_scolaire_id', $annee->id)->orderBy('nom')->firstOrFail();
        $inscription = Inscription::query()->actives()->where('classe_id', $classe->id)->firstOrFail();

        $ecrits['01-bulletin-essai.pdf'] = app(EnteteDocuments::class)->bulletinEssai($college);
        $ecrits['02-liste-alphabetique.pdf'] = app(ListesClasse::class)->pdf($classe, 'alphabetique');
        $ecrits['03-liste-appel.pdf'] = app(ListesClasse::class)->pdf($classe, 'appel');
        $ecrits['04-liste-des-eleves.pdf'] = app(AnnuaireEleves::class)->pdf($annee, ['classe' => $classe->id]);
        $document = app(DocumentsEleves::class)->delivrer($inscription, TypeDocument::CertificatScolarite, $secretaire);
        $ecrits['05-certificat-scolarite.pdf'] = app(DocumentsEleves::class)->contenu($document);
        $ecrits['06-fiche-inscription.pdf'] = app(DocumentsEleves::class)->contenu(app(DocumentsEleves::class)->delivrer($inscription, TypeDocument::FicheInscription, $secretaire));

        $this->connecter($comptable, $college);
        $encaissement = Encaissement::query()->where('entite_id', $college->id)->orderByDesc('id')->firstOrFail();
        $ecrits['07-recu-de-paiement.pdf'] = (string) Storage::disk('local')->get(app(RecusPdf::class)->generer($encaissement)['chemin']);
        $impayes = Inscription::query()->actives()->where('annee_scolaire_id', $annee->id)->limit(2)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $ecrits['08-lettres-de-relance.pdf'] = app(Impayes::class)->lettres($impayes, $comptable, app(EntiteCourante::class));

        foreach ($ecrits as $nom => $contenu) {
            $this->assertStringStartsWith('%PDF', $contenu, $nom);
            File::put($dossier.'/'.$nom, $contenu);
        }
    }

    private function compteDe(Entite $entite, string $role): User
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId($entite->id);

        return User::query()->get()->first(fn (User $u) => $u->hasRole($role)) ?? $this->fail("Compte $role introuvable");
    }
}
