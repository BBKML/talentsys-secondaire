<?php

namespace Tests\Feature\Eleves;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\TypeDocument;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Eleves\Services\DocumentsEleves;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Services\Classes;
use App\Domaine\Portail\Services\AccesEleves;
use App\Domaine\Portail\Services\AccesInscription;
use App\Domaine\Portail\Services\AccesPortail;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Livewire\Eleves\FicheEleve;
use App\Livewire\Inscriptions\Reinscriptions as EcranReinscriptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

/**
 * Demande du responsable du 25/12/2026 : le portail s'ouvre de lui-même (inscription, réinscription,
 * responsable ajouté) ; le code se crée une seule fois, un mot de passe déjà choisi est gardé ; les
 * parents reçoivent leur accès par e-mail.
 */
class PortailOuvertTest extends ElevesTestCase
{
    public function test_un_eleve_qui_a_choisi_son_mot_de_passe_le_garde_a_la_reouverture(): void
    {
        $inscription = $this->inscrire();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $acces = app(AccesInscription::class);
        $eleves = app(AccesEleves::class);

        $this->assertArrayHasKey('eleve', $acces->ouvrir($inscription, $this->secretaire)['codes']);
        $compte = User::query()->where('eleve_id', $inscription->eleve_id)->sole();
        $compte->forceFill(['password' => 'MonSecret2027', 'doit_changer_mdp' => false])->save();

        // Fermé puis rouvert (inscription, réinscription, codes de la classe) : aucun nouveau code.
        $eleves->fermer($inscription->eleve, $this->secretaire);
        $this->assertArrayNotHasKey('eleve', $acces->ouvrir($inscription, $this->secretaire)['codes']);
        $this->assertTrue($compte->fresh()->actif);
        $eleves->fermer($inscription->eleve, $this->secretaire);
        $this->assertSame(['codes' => [], 'deja' => 1], $eleves->ouvrirClasse($this->sixieme1, $this->secretaire));
        $this->assertTrue($compte->fresh()->actif);
        $this->assertTrue(Hash::check('MonSecret2027', $compte->fresh()->password), 'Le mot de passe choisi par l’élève reste le même.');

        // Code jamais servi puis compte fermé : un nouveau code, l'ancien coupon n'étant plus lisible nulle part.
        $compte->forceFill(['doit_changer_mdp' => true])->save();
        $eleves->fermer($inscription->eleve, $this->secretaire);
        $this->assertArrayHasKey('eleve', $acces->ouvrir($inscription, $this->secretaire)['codes']);
    }

    public function test_un_parent_qui_a_active_son_compte_le_garde_a_la_reouverture(): void
    {
        $inscription = $this->inscrire(['responsables' => [['email' => 'jean.kouassi@exemple.ci']]]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $this->assertSame(1, app(AccesInscription::class)->ouvrir($inscription, $this->secretaire)['liens']);

        $responsabilite = Responsabilite::query()->where('eleve_id', $inscription->eleve_id)->sole();
        $portail = app(AccesPortail::class);
        $parent = $portail->compte($responsabilite->tuteur);
        $parent->forceFill(['password' => 'SecretDeJean27', 'doit_changer_mdp' => false])->save();
        $portail->fermer($responsabilite->fresh(), $this->secretaire);
        $this->assertFalse($parent->fresh()->actif);

        $resultat = $portail->ouvrir($responsabilite->fresh(), $this->secretaire);
        $this->assertSame([false, false, null], [$resultat['nouveau'], $resultat['lien'], $resultat['code']]);
        $this->assertTrue($parent->fresh()->actif);
        $this->assertTrue(Hash::check('SecretDeJean27', $parent->fresh()->password));
        $this->assertSame(1, $this->messagesA('jean.kouassi@exemple.ci'), 'Aucun nouveau lien : le parent garde son mot de passe.');
    }

    public function test_la_reinscription_ouvre_le_portail_et_telecharge_les_coupons(): void
    {
        $rentree = $this->creerAnnee('2027-2028', activer: false);
        $this->tarifsDeBase($rentree, $this->entite);
        app(Classes::class)->creerGroupe($rentree, Niveau::query()->where('code', '5e')->firstOrFail(), null, 1, 60);
        $aya = $this->inscrire(['responsables' => [['email' => 'jean.kouassi@exemple.ci']]]);
        $marc = $this->inscrire(['identite' => ['nom' => 'Yao', 'prenoms' => 'Marc', 'sexe' => 'M'],
            'responsables' => [['telephone' => '01 02 03 04 05', 'nom' => 'Yao', 'prenoms' => 'Paul']]]);
        // Marc a déjà son compte et son mot de passe : il le garde.
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        app(AccesEleves::class)->ouvrirALInscription($marc, $this->secretaire);
        $compteMarc = User::query()->where('eleve_id', $marc->eleve_id)->sole();
        $compteMarc->forceFill(['password' => 'MarcSecret27', 'doit_changer_mdp' => false])->save();

        $coupons = [];
        View::composer('pdf.portail.codes-eleves', function ($vue) use (&$coupons) {
            $coupons = $vue->getData()['coupons'];
        });
        $this->connecter($this->secretaire, $this->entite);
        Livewire::test(EcranReinscriptions::class)
            ->assertSet('anneeId', $rentree->id)
            ->call('confirmerFamille', $aya->id)
            ->call('confirmerFamille', $marc->id)
            ->call('reinscrire')
            ->assertSet('erreurs', [])
            ->assertSet('notesPortail', [])
            ->assertFileDownloaded('codes-portail-6e-1.pdf')
            ->assertDispatched('notifier', fn (string $evenement, array $parametres) => str_contains($parametres['message'], '2 élèves réinscrits.')
                && str_contains($parametres['message'], 'Portail : 1 nouveau code, sur la feuille de coupons téléchargée. 1 parent reçoit son accès par e-mail. 1 parent sans adresse e-mail : ouvrez son accès depuis la fiche de l’élève quand il passe.'));

        $this->assertSame(2, Inscription::query()->where('annee_scolaire_id', $rentree->id)->count());
        $this->assertCount(1, $coupons, 'Un seul coupon : Aya ; Marc garde son mot de passe, Paul n’a pas d’adresse e-mail.');
        $this->assertSame(['KOUASSI Aya', 'matricule', $aya->eleve->matricule], [$coupons[0]['nom'], $coupons[0]['type'], $coupons[0]['identifiant']]);
        $this->assertSame(1, $this->messagesA('jean.kouassi@exemple.ci'));
        $this->assertTrue(Hash::check('MarcSecret27', $compteMarc->fresh()->password));
    }

    public function test_ajouter_un_responsable_lui_ouvre_le_portail(): void
    {
        $eleve = $this->inscrire()->eleve;
        $this->connecter($this->secretaire, $this->entite);

        Livewire::test(FicheEleve::class, ['eleve' => $eleve->id])
            ->set('section', 'responsables')
            ->call('ajouterResponsable')->set('tuteur.telephone', '0505050505')->set('tuteur.nom', 'Yao')->set('tuteur.prenoms', 'Akissi')
            ->set('tuteur.email', 'akissi.yao@exemple.ci')->set('lien.lien', 'mere')
            ->call('enregistrerNouveauResponsable')->assertHasNoErrors()
            ->assertDispatched('notifier', message: 'Responsable ajouté. Accès ouvert : un lien d’activation part par e-mail à akissi.yao@exemple.ci ; il est valable 72 heures.')
            // Sans adresse e-mail : le code s'affiche, à remettre en main propre.
            ->call('ajouterResponsable')->set('tuteur.telephone', '0102030405')->set('tuteur.nom', 'Kone')->set('tuteur.prenoms', 'Issa')->set('lien.lien', 'tuteur')
            ->call('enregistrerNouveauResponsable')->assertHasNoErrors()
            ->assertDispatched('notifier', message: 'Responsable ajouté. Accès ouvert : remettez au parent le code affiché.')
            ->assertSee('Remettez à KONE Issa son identifiant');

        $this->assertSame(1, $this->messagesA('akissi.yao@exemple.ci'));
    }

    /**
     * Cas vu chez le client le 25/12/2026 : l'adresse donnée pour le parent était celle d'un compte
     * administrateur ; l'ouverture automatique s'y rattachait sans rien envoyer.
     */
    public function test_l_adresse_d_un_compte_du_personnel_n_ouvre_rien_de_lui_meme(): void
    {
        $directeur = $this->creerUtilisateur($this->entite, 'administrateur', ['email' => 'bayo.bocum@exemple.ci']);
        $inscription = $this->inscrire(['responsables' => [['email' => 'bayo.bocum@exemple.ci']]]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);

        $resultat = app(AccesInscription::class)->ouvrir($inscription, $this->secretaire);

        $this->assertSame(0, $resultat['liens']);
        $this->assertCount(1, $resultat['notes']);
        $this->assertStringContainsString('KOUASSI Jean : son adresse e-mail (bayo.bocum@exemple.ci) est celle du compte de', $resultat['notes'][0]);
        $this->assertStringContainsString('du personnel de l’établissement. Rien n’a été ouvert', $resultat['notes'][0]);
        $this->assertNull($directeur->fresh()->tuteur_id, 'Le compte du personnel n’est pas devenu celui du parent.');
        $this->assertFalse((bool) Responsabilite::query()->where('eleve_id', $inscription->eleve_id)->sole()->acces_portail);
        $this->assertSame(0, $this->messagesA('bayo.bocum@exemple.ci'));
        $this->assertTrue(User::query()->where('eleve_id', $inscription->eleve_id)->sole()->actif, 'L’élève a quand même son accès.');
    }

    public function test_un_parent_qui_se_sert_du_portail_est_prevenu_du_nouvel_enfant(): void
    {
        $aya = $this->inscrire(['responsables' => [['email' => 'jean.kouassi@exemple.ci']]]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $acces = app(AccesInscription::class);
        $acces->ouvrir($aya, $this->secretaire);
        $responsabilite = Responsabilite::query()->where('eleve_id', $aya->eleve_id)->sole();
        $parent = app(AccesPortail::class)->compte($responsabilite->tuteur);
        $parent->forceFill(['password' => 'SecretDeJean27', 'doit_changer_mdp' => false])->save();

        // Son frère, même père : inscrit à son tour.
        $marc = $this->inscrire(['identite' => ['prenoms' => 'Marc', 'sexe' => 'M', 'date_naissance' => '2013-02-03'],
            'responsables' => [['email' => 'jean.kouassi@exemple.ci']]]);
        $this->assertSame($responsabilite->tuteur_id, Responsabilite::query()->where('eleve_id', $marc->eleve_id)->sole()->tuteur_id);
        $resultat = $acces->ouvrir($marc, $this->secretaire);

        $this->assertSame(1, $resultat['liens']);
        $this->assertSame(2, $this->messagesA('jean.kouassi@exemple.ci'));
        $dernier = app(EntiteCourante::class)->sansCloisonnement(fn () => MessageSortant::query()->where('destinataire', 'jean.kouassi@exemple.ci')->latest('id')->first());
        $this->assertSame('Marc KOUASSI apparaît dans votre espace parent', $dernier->sujet);
        $this->assertStringNotContainsString('/activation/', $dernier->contenu);
        $this->assertTrue(Hash::check('SecretDeJean27', $parent->fresh()->password));
        $lignes = collect($acces->lignes($marc))->keyBy('cle');
        $this->assertSame('Compte déjà utilisé : il se connecte avec son mot de passe habituel', $lignes['tuteur:'.$responsabilite->tuteur_id]['etat']);
    }

    public function test_la_fiche_se_reimprime_avec_un_nouveau_code_tant_que_l_eleve_ne_s_est_pas_connecte(): void
    {
        $this->stockageIsole();
        $inscription = $this->inscrire();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $ancien = app(AccesInscription::class)->ouvrir($inscription, $this->secretaire)['codes']['eleve'];
        $fiche = app(DocumentsEleves::class)->delivrer($inscription, TypeDocument::FicheInscription, $this->secretaire);
        $coupons = [];
        View::composer('pdf.documents.fiche-inscription', function ($vue) use (&$coupons) {
            $coupons = $vue->getData()['coupons'];
        });
        $this->connecter($this->secretaire, $this->entite);

        $ecran = Livewire::test(FicheEleve::class, ['eleve' => $inscription->eleve_id])
            ->set('section', 'documents')
            ->assertSee('Avec un nouveau code')
            ->call('ficheAvecNouveauCode', $fiche->id)
            ->assertFileDownloaded('fiche-inscription-'.str($fiche->numero)->slug().'.pdf')
            ->assertDispatched('notifier', message: 'Nouveau code de Aya : il est sur le coupon de la fiche téléchargée. L’ancien code ne fonctionne plus.');

        $compte = User::query()->where('eleve_id', $inscription->eleve_id)->sole();
        $this->assertCount(1, $coupons);
        $this->assertTrue(Hash::check($coupons[0]['code'], $compte->password), 'Le coupon porte le nouveau code.');
        $this->assertFalse(Hash::check($ancien, $compte->password), 'L’ancien code ne fonctionne plus.');

        // Une fois son mot de passe choisi, plus de nouveau code sur la fiche.
        $compte->forceFill(['doit_changer_mdp' => false])->save();
        $ecran->call('$refresh')->assertDontSee('Avec un nouveau code')
            ->call('ficheAvecNouveauCode', $fiche->id)
            ->assertDispatched('notifier', fn (string $evenement, array $parametres) => ($parametres['ton'] ?? null) === 'erreur'
                && str_contains($parametres['message'], 'Aya a déjà choisi son mot de passe'));
    }

    private function messagesA(string $adresse): int
    {
        return app(EntiteCourante::class)->sansCloisonnement(fn () => MessageSortant::query()->where('destinataire', $adresse)->count());
    }
}
