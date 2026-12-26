<?php

namespace Tests\Feature\Portail;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Portail\Modeles\Annonce;
use App\Domaine\Portail\Services\AccesPortail;
use App\Domaine\Portail\Services\Annonces;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Parametres;
use App\Domaine\VieScolaire\Services\MotsParents;
use App\Livewire\Communication\Annonces as EcranAnnonces;
use App\Livewire\Eleves\FicheEleve;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * L7 : portail des parents (POR-01, CA-POR-01, RG-POR-01, RG-POR-02), ouverture des accès
 * par e-mail (D18), annonces aux familles (POR-04) et, passerelle SMS réactivée, plafond mensuel (POR-05).
 * Les trois familles de la 6e 1 ont une adresse e-mail.
 */
class PortailTest extends EvaluationsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach ($this->eleves as $i => $inscription) {
            $this->responsabilite($inscription)->tuteur->update(['email' => 'parent'.$i.'@exemple.ci']);
        }
    }

    private function responsabilite(Inscription $inscription, ?string $telephone = null): Responsabilite
    {
        return Responsabilite::query()->with('tuteur')->where('eleve_id', $inscription->eleve_id)
            ->when($telephone, fn ($q) => $q->whereHas('tuteur', fn ($t) => $t->where('telephone', Telephone::normaliser($telephone))))
            ->firstOrFail();
    }

    /** Ouvre l'accès et rend le compte du parent, prêt à se connecter. */
    private function ouvrir(Responsabilite $responsabilite): User
    {
        $compte = app(AccesPortail::class)->ouvrir($responsabilite, $this->secretaire)['compte'];
        $compte->forceFill(['doit_changer_mdp' => false])->save();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);

        return $compte->fresh();
    }

    /** @return Collection<int, MessageSortant> */
    private function messages(): Collection
    {
        return app(EntiteCourante::class)->sansCloisonnement(fn () => MessageSortant::query()->orderBy('id')->get()->toBase());
    }

    public function test_por_03_l_ouverture_cree_le_compte_et_envoie_un_lien_d_activation(): void
    {
        $responsabilite = $this->responsabilite($this->eleves[0]);
        $resultat = app(AccesPortail::class)->ouvrir($responsabilite, $this->secretaire);

        $compte = $resultat['compte']->fresh();
        $this->assertSame($responsabilite->tuteur_id, $compte->tuteur_id);
        $this->assertSame('parent0@exemple.ci', $compte->email, 'Identifiant : l’adresse e-mail ou le numéro.');
        $this->assertTrue($resultat['nouveau']);
        $this->assertTrue($resultat['lien']);
        $this->assertNull($resultat['code']);
        $this->assertTrue($compte->estParentSeulement());
        $this->assertTrue($responsabilite->fresh()->acces_portail);
        $message = $this->messages()->sole();
        $this->assertSame('Activez votre accès au portail des parents', $message->sujet);
        $this->assertStringContainsString('/activation/', $message->contenu);

        // Renvoyer : un nouveau lien remplace l'ancien.
        $this->assertSame(['lien' => true, 'code' => null], app(AccesPortail::class)->renvoyerCode($responsabilite->fresh(), $this->secretaire));
        $this->assertCount(2, $this->messages());

        // L'enseignant n'ouvre pas d'accès.
        $this->expectException(RegleMetierException::class);
        app(AccesPortail::class)->ouvrir($this->responsabilite($this->eleves[1]), $this->professeur);
    }

    public function test_ca_por_01_le_parent_voit_ses_deux_enfants_et_aucun_autre(): void
    {
        // Un frère de Marc ADOU en 6e 2, même père (même téléphone).
        $frere = $this->inscrire(['identite' => ['nom' => 'Adou', 'prenoms' => 'Paul', 'sexe' => 'M', 'date_naissance' => '2013-06-06'], 'responsables' => [['telephone' => '0701010101']]], $this->sixieme2);
        $this->assertSame($this->responsabilite($this->eleves[0])->tuteur_id, $this->responsabilite($frere)->tuteur_id);

        $parent = $this->ouvrir($this->responsabilite($this->eleves[0]));
        // Second enfant : le compte existe, aucun nouveau code ; le parent est prévenu par e-mail (25/12/2026).
        $second = app(AccesPortail::class)->ouvrir($this->responsabilite($frere), $this->secretaire);
        $this->assertNull($second['code']);
        $this->assertFalse($second['lien']);
        $this->assertTrue($second['prevenu']);
        $this->assertSame($parent->id, $second['compte']->id);
        $this->assertCount(2, $this->messages());
        $this->assertSame('Paul ADOU apparaît dans votre espace parent', $this->messages()->last()->sujet);

        $this->connecter($parent, $this->entite);
        $this->get(route('accueil'))->assertRedirect(route('portail'));
        $this->get(route('portail'))->assertOk()->assertSee('Marc')->assertSee('Paul')->assertDontSee('Ines');
        $this->get(route('portail.enfant', $frere->eleve_id))->assertOk()->assertSee('6e 2');
        $this->get(route('portail.enfant', $this->eleves[1]->eleve_id))->assertNotFound();
        $this->get(route('portail.bulletin', 999999))->assertNotFound();

        // Les écrans du personnel lui restent fermés.
        $this->get(route('eleves'))->assertForbidden();
        $this->get(route('annonces'))->assertForbidden();
    }

    public function test_rg_por_01_et_02_paiements_au_seul_responsable_financier_et_jamais_la_sante(): void
    {
        $inscription = $this->inscrire([
            'identite' => ['nom' => 'Diallo', 'prenoms' => 'Fanta', 'date_naissance' => '2014-04-04', 'sante' => 'Asthme sévère'],
            'responsables' => [['telephone' => '0701010104'], ['telephone' => '0705050505', 'nom' => 'Diallo', 'prenoms' => 'Rose', 'lien' => 'mere']],
        ]);
        $pere = $this->ouvrir($this->responsabilite($inscription, '0701010104'));
        $mere = $this->ouvrir($this->responsabilite($inscription, '0705050505'));
        $this->assertTrue($this->responsabilite($inscription, '0701010104')->responsable_financier);
        $this->assertFalse($this->responsabilite($inscription, '0705050505')->responsable_financier);

        $this->connecter($pere, $this->entite);
        $this->get(route('portail.enfant', ['eleve' => $inscription->eleve_id, 'rubrique' => 'paiements']))->assertOk()->assertSee('Reste à payer')->assertDontSee('Asthme');
        Auth::logout();

        $this->connecter($mere, $this->entite);
        $this->get(route('portail.enfant', ['eleve' => $inscription->eleve_id, 'rubrique' => 'paiements']))->assertOk()->assertSee('Fanta')->assertDontSee('Reste à payer')->assertDontSee('Asthme');
        $this->get(route('portail'))->assertOk()->assertDontSee('Reste à payer');
    }

    public function test_mot_aux_parents_envoye_publie_et_acquitte_sur_le_portail(): void
    {
        $inscription = $this->eleves[0];
        $mot = app(MotsParents::class)->ecrire($inscription, 'Réunion', 'Rendez-vous samedi à 9 h.', $this->secretaire);

        $this->assertSame($inscription->id, $mot->inscription_id);
        $this->assertSame('Réunion', $mot->objet);
        $message = $this->messages()->sole();
        $this->assertSame('email', $message->canal);
        $this->assertStringContainsString('Rendez-vous samedi', $message->contenu);

        $parent = $this->ouvrir($this->responsabilite($inscription));
        $this->connecter($parent, $this->entite);
        $this->get(route('portail.enfant', ['eleve' => $inscription->eleve_id, 'rubrique' => 'vie-scolaire']))
            ->assertOk()->assertSee('Carnet de correspondance')->assertSee('Rendez-vous samedi')
            ->assertSee('J’ai lu ce mot');
        $this->post(route('portail.mots.lu', $mot->id))
            ->assertRedirect(route('portail.enfant', ['eleve' => $inscription->eleve_id, 'rubrique' => 'vie-scolaire']));
        $this->assertNotNull($mot->fresh()->lu_le);
    }

    public function test_d21_un_mot_a_une_famille_sans_adresse_est_publie_sur_le_portail_seulement(): void
    {
        $inscription = $this->eleves[1];
        $this->responsabilite($inscription)->tuteur->update(['email' => null]);

        $mot = app(MotsParents::class)->ecrire($inscription, 'Tenue', 'Merci de vérifier la tenue réglementaire.', $this->secretaire);

        $this->assertNull($mot->message_sortant_id);
        $this->assertCount(0, $this->messages());
        $parent = $this->ouvrir($this->responsabilite($inscription));
        $this->connecter($parent, $this->entite);
        $this->get(route('portail.enfant', ['eleve' => $inscription->eleve_id, 'rubrique' => 'vie-scolaire']))->assertOk()->assertSee('Merci de vérifier la tenue réglementaire.');
    }

    public function test_mot_non_lu_signale_a_son_auteur_apres_trois_jours(): void
    {
        $mot = app(MotsParents::class)->ecrire($this->eleves[0], 'Information', 'Message à lire.', $this->secretaire);
        $this->travelTo(CarbonImmutable::parse('2026-09-10 08:01'));

        $this->assertSame(1, app(MotsParents::class)->signalerNonLus());
        $this->assertNotNull($mot->fresh()->signale_non_lu_le);
        $this->assertSame(1, $this->secretaire->notifications()->count());
        $this->assertSame(0, app(MotsParents::class)->signalerNonLus());
    }

    public function test_un_enseignant_ne_peut_ouvrir_que_le_carnet_de_sa_classe_affectee(): void
    {
        $autreClasse = $this->inscrire([
            'identite' => ['nom' => 'Traoré', 'prenoms' => 'Aminata', 'sexe' => 'F', 'date_naissance' => '2014-08-08'],
            'responsables' => [['telephone' => '0701010108']],
        ], $this->sixieme2);

        $this->connecter($this->professeur, $this->entite);
        $this->get(route('eleves.carnet', $this->eleves[0]->eleve_id))->assertOk();
        $this->get(route('eleves.carnet', $autreClasse->eleve_id))->assertForbidden();
    }

    public function test_fermer_le_dernier_acces_desactive_le_compte(): void
    {
        $responsabilite = $this->responsabilite($this->eleves[0]);
        $parent = $this->ouvrir($responsabilite);

        app(AccesPortail::class)->fermer($responsabilite->fresh(), $this->secretaire);

        $this->assertFalse($responsabilite->fresh()->acces_portail);
        $this->assertFalse($parent->fresh()->actif);

        // Rouvert : le compte revit. Le parent avait choisi son mot de passe : il le garde, aucun
        // nouveau lien ne part (décision du 25/12/2026 : le code se donne une fois ; un oubli se
        // règle par « Renvoyer le lien » ou « Nouveau code » sur la fiche de l’élève).
        $resultat = app(AccesPortail::class)->ouvrir($responsabilite->fresh(), $this->secretaire);
        $this->assertTrue($resultat['compte']->fresh()->actif);
        $this->assertSame([false, false, null], [$resultat['nouveau'], $resultat['lien'], $resultat['code']]);
    }

    public function test_un_compte_du_personnel_n_entre_pas_au_portail(): void
    {
        $this->connecter($this->secretaire, $this->entite);
        $this->get(route('portail'))->assertForbidden();
        $this->get(route('accueil'))->assertOk();
    }

    public function test_les_annonces_ciblent_et_un_email_par_adresse(): void
    {
        // Frère de Marc en 6e 1 : même responsable, un seul e-mail.
        $this->inscrire(['identite' => ['nom' => 'Adou', 'prenoms' => 'Paul', 'sexe' => 'M', 'date_naissance' => '2013-06-06'], 'responsables' => [['telephone' => '0701010101']]]);
        $eleve6e2 = $this->inscrire(['identite' => ['nom' => 'Ehui', 'prenoms' => 'Luc', 'sexe' => 'M', 'date_naissance' => '2014-07-07'], 'responsables' => [['telephone' => '0701010109', 'email' => 'parent.ehui@exemple.ci']]], $this->sixieme2);
        $annonces = app(Annonces::class);

        $donnees = ['titre' => 'Réunion des parents', 'contenu' => 'Réunion samedi à 9 h en salle polyvalente.', 'cible' => Annonce::CLASSE, 'classe_id' => $this->sixieme1->id, 'par_email' => true];
        $this->assertCount(3, $annonces->destinataires($donnees, $this->entite->id));
        $classe = $annonces->publier($donnees, $this->entite->id, $this->secretaire);
        $this->assertSame(3, $classe->emails_envoyes);
        $this->assertCount(3, $this->messages());
        $this->assertStringContainsString('Réunion samedi', $this->messages()->first()->contenu);

        $tous = $annonces->publier(['titre' => 'Fermeture', 'contenu' => 'L’établissement est fermé lundi.', 'cible' => Annonce::NIVEAU, 'niveau_id' => $this->sixieme1->niveau_id], $this->entite->id, $this->secretaire);
        $this->assertSame(0, $tous->emails_envoyes);
        $this->assertCount(3, $this->messages());

        $this->assertSame(['Fermeture', 'Réunion des parents'], $annonces->pour(collect([$this->eleves[0]->fresh()]))->pluck('titre')->all());
        $this->assertSame(['Fermeture'], $annonces->pour(collect([$eleve6e2->fresh()]))->pluck('titre')->all());

        $annonces->retirer($classe, $this->secretaire);
        $this->assertSame(['Fermeture'], $annonces->pour(collect([$this->eleves[0]->fresh()]))->pluck('titre')->all());

        // Sur le portail du parent.
        $parent = $this->ouvrir($this->responsabilite($eleve6e2));
        $this->connecter($parent, $this->entite);
        $this->get(route('portail'))->assertSee('Fermeture')->assertDontSee('Réunion des parents');

        // Une classe est obligatoire ; l'enseignant ne publie pas.
        try {
            $annonces->publier(['cible' => Annonce::CLASSE] + $donnees, $this->entite->id, $this->professeur);
            $this->fail('Refus attendu');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('Votre rôle', $erreur->getMessage());
        }
    }

    public function test_por_05_passerelle_sms_reactivee_le_plafond_mensuel_retient_les_sms(): void
    {
        // D18 : la passerelle reste dans le code pour un client qui la demande.
        config(['talensys.general.sms.actif' => true]);
        $this->canalFamilles('sms');
        app(Parametres::class)->definir('communication.plafond_sms_mensuel', 2, $this->entite->id);

        $annonce = app(Annonces::class)->publier(['titre' => 'Rappel', 'contenu' => 'Les cours reprennent lundi.', 'cible' => Annonce::ETABLISSEMENT, 'par_email' => true], $this->entite->id, $this->secretaire);

        $this->assertSame(2, $annonce->emails_envoyes);
        $sms = $this->messages();
        $this->assertCount(3, $sms);
        $this->assertSame(MessageSortant::PLAFOND, $sms->last()->statut);
        $this->assertStringContainsString('Plafond', (string) $sms->last()->derniere_erreur);

        // Le code du portail est retenu aussi : il s'affiche pour être remis en main propre.
        $resultat = app(AccesPortail::class)->ouvrir($this->responsabilite($this->eleves[0]), $this->secretaire);
        $this->assertNotNull($resultat['code']);
        $this->assertFalse($resultat['lien']);
    }

    public function test_les_ecrans_annonces_et_fiche_eleve(): void
    {
        $this->connecter($this->secretaire, $this->entite);
        $this->get(route('annonces'))->assertOk()->assertSee('Publier une annonce');

        Livewire::test(EcranAnnonces::class)
            ->call('ouvrir')
            ->set('annonce.titre', 'Sortie')
            ->set('annonce.contenu', 'Sortie au musée vendredi.')
            ->set('annonce.cible', Annonce::CLASSE)
            ->call('publier')->assertHasErrors('annonce')
            ->set('annonce.classe_id', $this->sixieme1->id)
            ->set('annonce.par_email', true)
            ->assertSee('3 famille(s) recevront l’annonce par e-mail')
            ->assertSee('Aperçu de l’e-mail')
            ->call('publier')->assertHasNoErrors()->assertSet('panneau', null)
            ->assertSee('Sortie');

        $responsabilite = $this->responsabilite($this->eleves[1]);
        Livewire::test(FicheEleve::class, ['eleve' => $this->eleves[1]->eleve_id])
            ->set('section', 'responsables')
            ->assertSee('Ouvrir le portail')
            ->call('ouvrirPortail', $responsabilite->id)
            ->assertSee('Fermer le portail')
            ->assertSet('codePortail', null);
        $this->assertTrue($responsabilite->fresh()->acces_portail);

        // Parent sans adresse e-mail : remettre le code en main propre est normal, l'écran ne parle pas de panne (D-19).
        $sansAdresse = $this->responsabilite($this->eleves[2]);
        $sansAdresse->tuteur->update(['email' => null]);
        Livewire::test(FicheEleve::class, ['eleve' => $this->eleves[2]->eleve_id])
            ->set('section', 'responsables')
            ->call('ouvrirPortail', $sansAdresse->id)
            ->assertDispatched('notifier', message: 'Accès ouvert : remettez au parent le code affiché.')
            ->assertSee('Remettez à '.$sansAdresse->tuteur->nomComplet())->assertDontSee('Aucun message n’a pu partir')
            ->call('renvoyerCodePortail', $sansAdresse->id)
            ->assertDispatched('notifier', message: 'Nouveau code : remettez-le au parent. L’ancien ne fonctionne plus.');

        // Sans la permission : refusé.
        $this->connecter($this->professeur, $this->entite);
        $this->get(route('annonces'))->assertForbidden();
        $this->connecter($this->censeur, $this->entite);
        Livewire::test(FicheEleve::class, ['eleve' => $this->eleves[1]->eleve_id])->call('fermerPortail', $responsabilite->id)->assertForbidden();
        $this->assertTrue($responsabilite->fresh()->acces_portail);
    }

    public function test_le_super_administrateur_voit_le_portail_d_un_parent_en_apercu(): void
    {
        $responsabilite = $this->responsabilite($this->eleves[0]);
        $this->ouvrir($responsabilite);
        $superAdministrateur = $this->creerUtilisateur($this->entite, 'super_administrateur', ['doit_changer_mdp' => false]);

        $this->connecter($this->secretaire, $this->entite);
        $this->get(route('portail.apercu', $responsabilite->tuteur_id))->assertForbidden();

        $this->connecter($superAdministrateur, $this->entite);
        Livewire::test(FicheEleve::class, ['eleve' => $this->eleves[0]->eleve_id])->set('section', 'responsables')->assertSee('Voir son portail');
        $this->get(route('portail'))->assertForbidden();
        $this->get(route('portail.apercu', $responsabilite->tuteur_id))->assertRedirect(route('portail'));
        $this->get(route('portail'))->assertOk()->assertSee('Aperçu du super administrateur')->assertSee('Marc')->assertDontSee('Ines');
        $this->get(route('portail.enfant', ['eleve' => $this->eleves[0]->eleve_id, 'rubrique' => 'paiements']))->assertOk()->assertSee('Reste à payer');
        $this->get(route('portail.enfant', $this->eleves[1]->eleve_id))->assertNotFound();

        $this->post(route('portail.quitter-apercu'))->assertRedirect(route('accueil'));
        $this->get(route('portail'))->assertForbidden();
    }

    public function test_le_super_administrateur_ouvre_ma_classe_pour_toute_classe(): void
    {
        $superAdministrateur = $this->creerUtilisateur($this->entite, 'super_administrateur', ['doit_changer_mdp' => false]);
        $this->connecter($superAdministrateur, $this->entite);

        $this->get(route('ma-classe'))->assertOk()->assertSee('6e 1')->assertSee('6e 2');
    }
}
