<?php

namespace Tests\Feature\Eleves;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\TypeDocument;
use App\Domaine\Eleves\Modeles\DocumentDelivre;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Tuteur;
use App\Domaine\Portail\Services\AccesInscription;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Support\Montant;
use App\Livewire\Inscriptions\NouvelleInscription;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

/**
 * Demande du responsable du 25/12/2026 : la fiche d'inscription porte les frais de l'année et les
 * accès au portail, ouverts dès l'inscription (code de l'élève sur la fiche, lien par e-mail aux parents).
 */
class FicheInscriptionTest extends ElevesTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->stockageIsole();
    }

    public function test_l_inscription_ouvre_le_portail_et_la_fiche_porte_les_frais_et_les_codes(): void
    {
        $this->connecter($this->secretaire, $this->entite);
        /** @var list<array<string, mixed>> $rendus données passées à la fiche, dans l'ordre des rendus */
        $rendus = [];
        View::composer('pdf.documents.fiche-inscription', function ($vue) use (&$rendus) {
            $rendus[] = $vue->getData();
        });

        $ecran = Livewire::test(NouvelleInscription::class)
            ->set('nom', 'Kouassi')->set('prenoms', 'Aya')->set('sexe', 'F')->set('dateNaissance', '2014-05-12')
            ->set('responsables.0.telephone', '0707123456')->set('responsables.0.nom', 'Kouassi')->set('responsables.0.prenoms', 'Jean')
            ->set('responsables.0.lien', 'pere')->set('responsables.0.email', 'jean.kouassi@exemple.ci')
            ->call('ajouterResponsable')
            ->set('responsables.1.telephone', '0505050505')->set('responsables.1.nom', 'Kouassi')->set('responsables.1.prenoms', 'Ama')->set('responsables.1.lien', 'mere')
            ->set('niveauId', $this->sixieme1->niveau_id)
            ->call('inscrire')
            ->assertHasNoErrors();

        $inscription = Inscription::query()->with('eleve')->sole();
        $eleve = User::query()->where('eleve_id', $inscription->eleve_id)->sole();
        $this->assertTrue($eleve->actif && $eleve->doit_changer_mdp, 'Compte de l’élève ouvert, code à changer à la première connexion.');

        // Le père reçoit son lien d'activation par e-mail ; la mère, sans adresse, un code provisoire.
        $message = app(EntiteCourante::class)->sansCloisonnement(fn () => MessageSortant::query()->where('destinataire', 'jean.kouassi@exemple.ci')->sole());
        $this->assertMatchesRegularExpression('#/activation/[A-Za-z0-9]{48}#', $message->contenu);
        $ama = Tuteur::query()->where('prenoms', 'Ama')->sole();
        $codes = $ecran->get('codesPortail');
        $this->assertSame(['eleve', 'tuteur:'.$ama->id], array_keys($codes));
        $ecran->assertSee('Accès au portail')->assertSee($codes['eleve'])->assertSee($codes['tuteur:'.$ama->id])
            ->assertSee('Lien d’activation envoyé par e-mail')->assertSee('jean.kouassi@exemple.ci')
            // Les codes ne sont que sur la fiche : l'imprimer est l'action principale, partir sans elle se confirme.
            ->assertSee('imprimez-la avant de quitter cet écran')->assertSee('Quitter sans imprimer la fiche ?');

        // La fiche : conservée au registre sans les codes, téléchargée avec.
        $ecran->call('imprimerFiche')->assertHasNoErrors()->assertFileDownloaded()
            ->assertSee('Télécharger de nouveau la fiche d’inscription')->assertDontSee('Quitter sans imprimer la fiche ?');
        $this->assertCount(2, $rendus);
        $conservee = view('pdf.documents.fiche-inscription', $rendus[0])->render();
        $remise = view('pdf.documents.fiche-inscription', $rendus[1])->render();
        foreach ($codes as $code) {
            $this->assertStringNotContainsString($code, $conservee);
            $this->assertStringContainsString($code, $remise);
        }
        // Format du coupon validé par le responsable : élève (matricule), mère sans e-mail (téléphone) ;
        // jamais de coupon pour le père, qui reçoit son accès par e-mail.
        $this->assertStringContainsString('Identifiant (matricule) : <strong>'.$inscription->eleve->matricule.'</strong>', $remise);
        $this->assertStringContainsString('Identifiant (téléphone) : <strong>05 05 05 05 05</strong>', $remise);
        $this->assertStringNotContainsString('Identifiant (e-mail)', $remise);
        $this->assertStringNotContainsString('Identifiant (matricule)', $conservee);
        foreach ([$conservee, $remise] as $html) {
            $this->assertStringContainsString('Frais de l\'année 2026-2027', $html);
            $this->assertStringContainsString(e(Montant::formater(175000)), $html);
            $this->assertStringContainsString('Inscription à confirmer', $html);
            $this->assertStringContainsString($inscription->eleve->matricule, $html);
            $this->assertStringContainsString('jean.kouassi@exemple.ci', $html);
        }
        $this->assertStringContainsString('Code provisoire remis à l’élève', $conservee);

        // Un nouveau clic retélécharge la même fiche : pas de nouveau numéro au registre.
        $ecran->call('imprimerFiche')->assertFileDownloaded();
        $this->assertSame(1, DocumentDelivre::query()->where('type', TypeDocument::FicheInscription)->count());

        $ecran->call('voirFiche')->assertRedirect(route('eleves.fiche', $inscription->eleve_id));

        // L'inscription suivante oublie les codes.
        $ecran->call('inscrireUnAutre')->assertSet('codesPortail', []);
    }

    public function test_un_compte_deja_ouvert_garde_son_mot_de_passe(): void
    {
        $inscription = $this->inscrire();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $acces = app(AccesInscription::class);

        $premier = $acces->ouvrir($inscription, $this->secretaire);
        $this->assertArrayHasKey('eleve', $premier['codes']);
        // Rouvert (réinscription, nouvelle fiche) : aucun code ne remplace les mots de passe.
        $this->assertSame(['codes' => [], 'notes' => [], 'liens' => 0, 'sans_adresse' => []], $acces->ouvrir($inscription, $this->secretaire));
    }

    public function test_sans_le_droit_d_ouvrir_le_portail_rien_ne_s_ouvre(): void
    {
        $inscription = $this->inscrire();
        $comptable = $this->creerUtilisateur($this->entite, 'comptable');
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);

        $resultat = app(AccesInscription::class)->ouvrir($inscription, $comptable);
        $this->assertSame([], $resultat['codes']);
        $this->assertSame(['Votre rôle ne permet pas d’ouvrir le portail : le secrétariat l’ouvre depuis la fiche de l’élève.'], $resultat['notes']);
        $this->assertFalse(User::query()->where('eleve_id', $inscription->eleve_id)->exists());
    }
}
