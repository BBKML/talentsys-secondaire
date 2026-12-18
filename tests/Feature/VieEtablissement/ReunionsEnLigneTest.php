<?php

namespace Tests\Feature\VieEtablissement;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Pedagogie\Services\Personnels;
use App\Domaine\Portail\Services\AccesPortail;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\Modules;
use App\Domaine\VieEtablissement\Modeles\ParticipantReunion;
use App\Domaine\VieEtablissement\Modeles\Reunion;
use App\Domaine\VieEtablissement\Services\Reunions;
use App\Livewire\VieEtablissement\FicheReunion;
use App\Livewire\VieEtablissement\Reunions as EcranReunions;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Eleves\ElevesTestCase;

/**
 * Réunions en ligne (demande du responsable du 17/12/2026, sur le modèle de TalentSys Supérieur) :
 * chacun rejoint la réunion depuis son espace (fiche de la réunion, « Mes réunions », accueil du
 * portail) ; la salle ouvre 30 minutes avant et ferme 30 minutes après la fin prévue ; seuls les
 * convoqués et les organisateurs y entrent ; la connexion coche la présence.
 */
class ReunionsEnLigneTest extends ElevesTestCase
{
    private User $surveillant;

    private User $directeur;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-10-15 09:00'));
        $this->stockageIsole();
        config(['talensys.general.visio' => ['domaine' => 'meet.jit.si', 'jaas_app_id' => null, 'jaas_cle_id' => null, 'jaas_cle_privee' => null]]);
        $this->surveillant = $this->creerUtilisateur($this->entite, 'surveillant', ['doit_changer_mdp' => false]);
        $this->directeur = $this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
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

    /** @param  array<string, mixed>  $valeurs */
    private function programmer(array $valeurs = []): Reunion
    {
        return app(Reunions::class)->programmer($valeurs + [
            'type' => 'parents', 'titre' => 'Rencontre parents-professeurs', 'debut_le' => '2026-10-22T15:00', 'duree_minutes' => '60',
            'en_ligne' => true, 'lieu' => '', 'classes' => [$this->sixieme1->id],
        ], $this->surveillant);
    }

    private function compteParent(Inscription $inscription, string $prenoms): User
    {
        $responsabilite = Responsabilite::query()->where('eleve_id', $inscription->eleve_id)
            ->whereHas('tuteur', fn ($q) => $q->where('prenoms', $prenoms))->firstOrFail();
        $compte = app(AccesPortail::class)->ouvrir($responsabilite, $this->secretaire)['compte'];
        $compte->forceFill(['doit_changer_mdp' => false])->save();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);

        return $compte->fresh();
    }

    private function cleJaas(): string
    {
        $config = storage_path('app/openssl-test.cnf');
        file_put_contents($config, "[req]\ndistinguished_name = req_dn\n[req_dn]\n");
        $cle = openssl_pkey_new(['config' => $config, 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->assertNotFalse($cle);
        openssl_pkey_export($cle, $pem, null, ['config' => $config]);
        $chemin = storage_path('app/jaas-test.pem');
        file_put_contents($chemin, $pem);
        config(['talensys.general.visio.jaas_app_id' => 'vpaas-magic-cookie-essai', 'talensys.general.visio.jaas_cle_id' => 'cle-1', 'talensys.general.visio.jaas_cle_privee' => $chemin]);

        return (string) openssl_pkey_get_details($cle)['key'];
    }

    public function test_programmation_en_ligne_et_convocation_qui_dit_comment_rejoindre(): void
    {
        $this->inscrire(['responsables' => [['telephone' => '0707123456', 'nom' => 'Kouassi', 'prenoms' => 'Jean', 'lien' => 'pere', 'email' => 'jean.kouassi@exemple.ci']]]);
        $reunion = $this->programmer(['duree_minutes' => '90']);

        $this->assertTrue($reunion->en_ligne);
        $this->assertSame(90, $reunion->duree_minutes);
        $this->assertMatchesRegularExpression('/^talensys-[0-9a-f]{32}$/', (string) $reunion->salle);
        $this->assertNull($reunion->lien_externe);
        $this->assertNotSame($reunion->salle, $this->programmer()->salle, 'Chaque réunion a sa salle.');
        $this->assertNull($this->programmer(['en_ligne' => false, 'lien_externe' => 'https://meet.google.com/abc'])->salle, 'Sur place : ni salle ni lien.');
        $this->refus(fn () => $this->programmer(['duree_minutes' => '5']), 'durée de 15 à 480 minutes');
        $this->refus(fn () => $this->programmer(['lien_externe' => 'http://meet.google.com/abc']), 'https://');
        $this->refus(fn () => $this->programmer(['lien_externe' => 'réunion zoom']), 'https://');

        // La salle garde son nom quand la réunion change : les convocations parties restent justes.
        $salle = $reunion->salle;
        app(Reunions::class)->modifier($reunion, ['type' => 'parents', 'titre' => $reunion->titre, 'debut_le' => '2026-10-22T16:00', 'duree_minutes' => '60', 'en_ligne' => true, 'classes' => [$this->sixieme1->id]], $this->surveillant);
        $this->assertSame($salle, $reunion->fresh()->salle);

        app(Reunions::class)->convoquer($reunion->fresh(), $this->surveillant);
        $email = MessageSortant::query()->where('origine_type', 'reunion')->where('canal', 'email')->sole();
        $this->assertStringContainsString('à distance, en ligne : connectez-vous à votre espace TalentSys et cliquez sur « Rejoindre la réunion »', $email->contenu);

        // Le personnel convoqué est renvoyé vers « Mes réunions » (il n'a pas toujours l'écran des réunions).
        $yao = app(Personnels::class)->creer(['nom' => 'Yao', 'prenoms' => 'Ama', 'telephone' => '0102020205', 'sexe' => 'F', 'fonction' => 'enseignant', 'statut_contrat' => 'permanent', 'charge_statutaire' => '18'], []);
        $compteYao = $this->creerUtilisateur($this->entite, 'enseignant', ['doit_changer_mdp' => false, 'personnel_id' => $yao->id]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        app(Reunions::class)->convoquer($this->programmer(['type' => 'personnel', 'classes' => []]), $this->surveillant);
        $this->assertSame('mes-reunions', $compteYao->notifications()->sole()->data['route']);
        $this->assertStringContainsString('en ligne', $compteYao->notifications()->sole()->data['texte']);

        // L'écran de programmation : case « Réunion en ligne », durée, lien facultatif.
        $this->connecter($this->surveillant, $this->entite);
        Livewire::test(EcranReunions::class)->call('ouvrirProgrammation')
            ->set('saisie.titre', 'Conseil des maîtres')->set('saisie.type', 'personnel')->set('saisie.en_ligne', true)
            ->assertSee('Lien d’une autre plateforme')
            ->set('saisie.duree_minutes', '120')->set('saisie.lien_externe', 'https://meet.google.com/abc-defg-hij')
            ->call('programmer')->assertHasNoErrors();
        $conseil = Reunion::query()->where('titre', 'Conseil des maîtres')->sole();
        $this->assertSame([true, 120, 'https://meet.google.com/abc-defg-hij'], [$conseil->en_ligne, $conseil->duree_minutes, $conseil->lien_externe]);
        $this->get(route('reunions'))->assertOk()->assertSee('En ligne');
    }

    public function test_les_parents_des_classes_convoquees_rejoignent_depuis_le_portail_pendant_le_creneau(): void
    {
        $awa = $this->inscrire(['responsables' => [['telephone' => '0707123456', 'nom' => 'Kouassi', 'prenoms' => 'Jean', 'lien' => 'pere', 'email' => 'jean.kouassi@exemple.ci'], ['telephone' => '0505123456', 'nom' => 'Kouassi', 'prenoms' => 'Marie', 'lien' => 'mere']]]);
        $bamba = $this->inscrire(['identite' => ['nom' => 'Bamba', 'prenoms' => 'Ali', 'sexe' => 'M', 'date_naissance' => '2014-03-03'], 'responsables' => [['telephone' => '0708080802', 'nom' => 'Bamba', 'prenoms' => 'Issa', 'lien' => 'pere']]], $this->sixieme2);
        $jean = $this->compteParent($awa, 'Jean');
        $marie = $this->compteParent($awa, 'Marie');
        $issa = $this->compteParent($bamba, 'Issa');
        $reunion = $this->programmer();
        $salle = route('portail.reunions.salle', $reunion->id);
        $connexion = route('portail.reunions.salle.connexion', $reunion->id);

        // Avant le créneau : la réunion est sur l'accueil du portail, la salle dit quand elle ouvre.
        $this->connecter($jean, $this->entite);
        $this->get(route('portail'))->assertOk()->assertSee('Rencontre parents-professeurs')->assertSee('Salle ouverte le 22/10 à 14h30')->assertDontSee($salle);
        $this->get($salle)->assertOk()->assertSee('La salle ouvre le jeudi 22 octobre à 14h30');
        $this->post($connexion)->assertStatus(422);
        Auth::logout();

        // Un parent d'une autre classe : ni sur l'accueil, ni dans la salle.
        $this->connecter($issa, $this->entite);
        $this->get(route('portail'))->assertOk()->assertDontSee('Rencontre parents-professeurs');
        $this->get($salle)->assertNotFound();
        $this->post($connexion)->assertNotFound();
        Auth::logout();

        // Pendant le créneau : le bouton « Rejoindre la réunion », la salle meet.jit.si dans un nouvel onglet.
        $this->travelTo(CarbonImmutable::parse('2026-10-22 14:40'));
        $this->connecter($jean, $this->entite);
        $this->get(route('portail'))->assertOk()->assertSee('Rejoindre la réunion')->assertSee($salle);
        $page = $this->get($salle)->assertOk()->assertSee('Ouvrir la réunion')->assertSee('https://meet.jit.si/'.$reunion->salle, false);
        $this->assertStringNotContainsString('meet.jit.si', (string) $page->headers->get('Content-Security-Policy'), 'Salle hors de la page : la politique ne change pas.');
        $this->post($connexion)->assertOk();
        $this->post($connexion)->assertOk();
        $participant = ParticipantReunion::query()->where('reunion_id', $reunion->id)->sole();
        $this->assertSame([$jean->tuteur_id, true, '2026-10-22 14:40'], [$participant->tuteur_id, $participant->present, $participant->connecte_le?->format('Y-m-d H:i')]);
        $this->assertStringContainsString('parent de', $participant->nom);
        Auth::logout();

        // Le second parent aussi, pas seulement le contact prioritaire.
        $this->travelTo(CarbonImmutable::parse('2026-10-22 15:05'));
        $this->connecter($marie, $this->entite);
        $this->post($connexion)->assertOk();
        $this->assertSame(2, ParticipantReunion::query()->where('reunion_id', $reunion->id)->where('present', true)->count());
        Auth::logout();

        // L'organisateur voit qui s'est connecté, présence cochée.
        $this->connecter($this->surveillant, $this->entite);
        Livewire::test(FicheReunion::class, ['reunion' => $reunion->id])->assertSee('Salle ouverte')->assertSee('En ligne à 14h40')->assertSee('Rejoindre la réunion')
            ->assertSet('presences.'.$participant->id, true);
        Auth::logout();

        // 30 minutes après la fin prévue (16 h), la salle ferme.
        $this->travelTo(CarbonImmutable::parse('2026-10-22 16:31'));
        $this->connecter($jean, $this->entite);
        $this->get($salle)->assertOk()->assertSee('La réunion est terminée')->assertDontSee('Ouvrir la réunion');
        $this->post($connexion)->assertStatus(422);
    }

    public function test_le_personnel_rejoint_depuis_mes_reunions_la_salle_integree_jaas(): void
    {
        $publique = $this->cleJaas();
        $personnels = app(Personnels::class);
        $kone = $personnels->creer(['nom' => 'Koné', 'prenoms' => 'Ali', 'telephone' => '0102020204', 'sexe' => 'M', 'fonction' => 'enseignant', 'statut_contrat' => 'permanent', 'charge_statutaire' => '18'], []);
        $yao = $personnels->creer(['nom' => 'Yao', 'prenoms' => 'Ama', 'telephone' => '0102020205', 'sexe' => 'F', 'fonction' => 'enseignant', 'statut_contrat' => 'permanent', 'charge_statutaire' => '18'], []);
        $compteKone = $this->creerUtilisateur($this->entite, 'enseignant', ['doit_changer_mdp' => false, 'personnel_id' => $kone->id]);
        $compteYao = $this->creerUtilisateur($this->entite, 'enseignant', ['doit_changer_mdp' => false, 'personnel_id' => $yao->id, 'prenoms' => 'Ama', 'nom' => 'YAO']);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        // Réunion du personnel sans choix : tout le personnel actif ; « Autre » : les personnes choisies seulement.
        $reunion = $this->programmer(['type' => 'personnel', 'titre' => 'Conseil pédagogique', 'classes' => []]);
        $autre = $this->programmer(['type' => 'autre', 'titre' => 'Projet d’établissement', 'classes' => [], 'personnels' => [$kone->id]]);

        $this->connecter($compteYao, $this->entite);
        $this->get(route('mes-reunions'))->assertOk()->assertSee('Conseil pédagogique')->assertSee('Salle ouverte le 22/10 à 14h30')->assertDontSee('Projet d’établissement');
        $this->get(route('reunions.salle', $autre->id))->assertNotFound();

        $this->travelTo(CarbonImmutable::parse('2026-10-22 14:45'));
        $this->get(route('accueil'))->assertOk()->assertSee('Réunions en ligne')->assertSee('Conseil pédagogique')->assertSee(route('reunions.salle', $reunion->id));
        $this->get(route('mes-reunions'))->assertOk()->assertSee('Rejoindre la réunion');
        $page = $this->get(route('reunions.salle', $reunion->id))->assertOk()
            ->assertSee('data-domaine="8x8.vc"', false)->assertSee('data-salle="vpaas-magic-cookie-essai/'.$reunion->salle.'"', false);
        // La page de la salle seule admet le serveur JaaS, micro et caméra compris.
        $this->assertStringContainsString('https://8x8.vc', (string) $page->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('microphone=(self "https://8x8.vc")', (string) $page->headers->get('Permissions-Policy'));
        $this->assertStringNotContainsString('8x8.vc', (string) $this->get(route('mes-reunions'))->headers->get('Content-Security-Policy'));

        // Le jeton : signé avec la clé JaaS, lié à cette salle, valable jusqu'à sa fermeture (16 h 30), sans modération.
        preg_match('/data-jeton="([^"]+)"/', (string) $page->getContent(), $trouve);
        [$entete, $charge, $signature] = explode('.', $trouve[1]);
        $decoder = fn (string $partie) => (string) base64_decode(strtr($partie, '-_', '+/'));
        $this->assertSame(1, openssl_verify("$entete.$charge", $decoder($signature), $publique, OPENSSL_ALGO_SHA256));
        $this->assertSame('vpaas-magic-cookie-essai/cle-1', json_decode($decoder($entete), true)['kid']);
        $contenu = json_decode($decoder($charge), true);
        $this->assertSame([$reunion->salle, 'vpaas-magic-cookie-essai', CarbonImmutable::parse('2026-10-22 16:30')->getTimestamp(), false, 'Ama YAO'],
            [$contenu['room'], $contenu['sub'], $contenu['exp'], $contenu['context']['user']['moderator'], $contenu['context']['user']['name']]);
        $this->post(route('reunions.salle.connexion', $reunion->id))->assertOk();
        $this->assertNotNull(ParticipantReunion::query()->where('reunion_id', $reunion->id)->where('personnel_id', $yao->id)->value('connecte_le'));
        Auth::logout();

        // L'organisateur entre dans toute salle de son campus, en modérateur ; un compte sans rapport, non.
        $this->connecter($this->surveillant, $this->entite);
        preg_match('/data-jeton="([^"]+)"/', (string) $this->get(route('reunions.salle', $autre->id))->assertOk()->getContent(), $trouve);
        $this->assertTrue(json_decode($decoder(explode('.', $trouve[1])[1]), true)['context']['user']['moderator']);
        Auth::logout();
        $this->connecter($this->secretaire, $this->entite);
        $this->get(route('reunions.salle', $reunion->id))->assertNotFound();
        Auth::logout();

        // Module « Réunions » désactivé : plus d'écran ni de salle.
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        app(Modules::class)->basculer('reunions', false, $this->directeur, $this->entite->id);
        $this->connecter($compteKone, $this->entite);
        $this->get(route('mes-reunions'))->assertForbidden();
        $this->get(route('reunions.salle', $autre->id))->assertForbidden();
    }

    public function test_une_reunion_sur_une_autre_plateforme_s_ouvre_par_son_lien(): void
    {
        $this->inscrire(['responsables' => [['telephone' => '0707123456', 'nom' => 'Kouassi', 'prenoms' => 'Jean', 'lien' => 'pere']]]);
        $reunion = $this->programmer(['lien_externe' => 'https://meet.google.com/abc-defg-hij', 'lieu' => 'Salle polyvalente']);
        $this->travelTo(CarbonImmutable::parse('2026-10-22 15:10'));

        $this->connecter($this->surveillant, $this->entite);
        $this->get(route('reunions.salle', $reunion->id))->assertOk()->assertSee('meet.google.com')->assertSee('https://meet.google.com/abc-defg-hij', false);
        Livewire::test(FicheReunion::class, ['reunion' => $reunion->id])->assertSee('Sur meet.google.com');

        // Annulée : la salle ne s'ouvre plus.
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        app(Reunions::class)->annuler($reunion, 'Grève des transports', $this->surveillant);
        $this->get(route('reunions.salle', $reunion->id))->assertOk()->assertSee('Cette réunion est annulée')->assertDontSee('Ouvrir la réunion');
    }
}
