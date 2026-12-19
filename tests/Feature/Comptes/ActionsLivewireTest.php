<?php

namespace Tests\Feature\Comptes;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\DoubleAuthentification;
use App\Domaine\Eleves\Modeles\PieceFournie;
use App\Domaine\Eleves\Modeles\PieceRequise;
use App\Domaine\Eleves\Services\Inscriptions;
use App\Domaine\EmploisDuTemps\Modeles\Creneau;
use App\Domaine\Evaluations\Services\ConseilsClasse;
use App\Domaine\Finances\Modeles\SessionCaisse;
use App\Domaine\Forum\Modeles\GroupeForum;
use App\Domaine\Forum\Modeles\MessageForum;
use App\Domaine\Forum\Services\CharteForum;
use App\Domaine\Forum\Services\GroupesForum;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Programme;
use App\Domaine\Pedagogie\Services\Classes;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Modeles\Periode;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Modules;
use App\Domaine\Socle\Services\Parametres;
use Illuminate\Testing\TestResponse;
use Livewire\Mechanisms\HandleRequests\HandleRequests;
use Spatie\Permission\PermissionRegistrar;
use Tests\FeatureTestCase;

/**
 * Actions Livewire par la vraie route /livewire/update, comme dans le navigateur :
 * l'établissement actif et les droits doivent y être rétablis à chaque requête.
 * (Livewire::test ne rejoue pas les middlewares de la page : d'où ces tests.)
 */
class ActionsLivewireTest extends FeatureTestCase
{
    /** Affiche la page, puis appelle une méthode du composant comme le ferait le navigateur. */
    private function action(User $utilisateur, Entite $entite, string $url, string $composant, string $methode, array $parametres = [], array $updates = []): TestResponse
    {
        $this->actingAs($utilisateur)->withSession(['entite_id' => $entite->id]);
        $page = $this->get($url)->assertOk();

        $snapshot = collect()
            ->concat(preg_match_all('/wire:snapshot="([^"]+)"/', $page->getContent(), $trouves) ? $trouves[1] : [])
            ->map(fn (string $brut) => html_entity_decode($brut, ENT_QUOTES))
            ->first(fn (string $json) => (json_decode($json, true)['memo']['name'] ?? null) === $composant);
        $this->assertNotNull($snapshot, "Composant $composant introuvable sur $url.");

        // Nouvelle requête, comme sur un vrai serveur : rien n'est gardé en mémoire de la précédente.
        $this->app->forgetScopedInstances();
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        $this->actingAs(User::query()->findOrFail($utilisateur->id));

        return $this->withHeader('X-Livewire', 'true')->postJson(app(HandleRequests::class)->getUpdateUri(), [
            'components' => [[
                'snapshot' => $snapshot,
                'updates' => $updates,
                'calls' => [['path' => '', 'method' => $methode, 'params' => $parametres]],
            ]],
        ]);
    }

    public function test_l_administrateur_agit_sur_un_ecran_protege(): void
    {
        $entite = $this->creerEntite();
        $this->creerAnnee();
        $admin = $this->creerUtilisateur($entite, 'administrateur');

        $reponse = $this->action($admin, $entite, route('classes'), 'classes.liste-classes', 'ouvrirCreation');

        $reponse->assertOk();
        $this->assertStringContainsString('Créer la classe', (string) $reponse->json('components.0.effects.html'));
    }

    /** La requête d'une action n'a pas la route de la page : l'onglet ouvert doit rester marqué. */
    public function test_l_onglet_ouvert_reste_marque_apres_une_action(): void
    {
        $entite = $this->creerEntite();
        $this->creerAnnee();
        $admin = $this->creerUtilisateur($entite, 'administrateur');

        $reponse = $this->action($admin, $entite, route('parametres.vie-scolaire'), 'parametres.vie-scolaire', 'enregistrer')->assertOk();

        preg_match_all('/<a href="([^"]+)"[^>]*aria-current="page"/', (string) $reponse->json('components.0.effects.html'), $marques);
        $this->assertSame([route('parametres.vie-scolaire')], $marques[1]);
    }

    public function test_une_action_ecrit_dans_l_etablissement_actif(): void
    {
        $this->chargerReferentiels();
        $entite = $this->creerEntite();
        $annee = $this->creerAnnee();
        $censeur = $this->creerUtilisateur($entite, 'censeur');
        $colonne = Niveau::query()->where('code', '6e')->value('id').'-0';

        $this->action($censeur, $entite, route('classes.programme'), 'classes.programme', 'enregistrerCellule', [Matiere::query()->where('code', 'FR')->value('id'), $colonne, '4'])
            ->assertOk();

        $ligne = app(EntiteCourante::class)->sansCloisonnement(fn () => Programme::query()->sole());
        $this->assertSame([$entite->id, $annee->id, '4.00'], [$ligne->entite_id, $ligne->annee_scolaire_id, $ligne->coefficient]);
    }

    public function test_l_emploi_du_temps_ecrit_dans_l_etablissement_actif(): void
    {
        $entite = $this->creerEntite();
        $this->creerAnnee();
        $censeur = $this->creerUtilisateur($entite, 'censeur');

        $this->action($censeur, $entite, route('emplois-du-temps'), 'emplois-du-temps.grille', 'creneauxHabituels')->assertOk();

        $this->assertSame([$entite->id], app(EntiteCourante::class)->sansCloisonnement(fn () => Creneau::query()->distinct()->pluck('entite_id')->all()));
        $enseignant = $this->creerUtilisateur($entite, 'enseignant');
        $this->action($enseignant, $entite, route('emplois-du-temps'), 'emplois-du-temps.grille', 'creneauxHabituels')->assertForbidden();
    }

    public function test_le_cahier_de_textes_par_la_vraie_requete(): void
    {
        $entite = $this->creerEntite();
        $this->creerAnnee();
        $enseignant = $this->creerUtilisateur($entite, 'enseignant');
        $censeur = $this->creerUtilisateur($entite, 'censeur');

        $this->action($enseignant, $entite, route('cahier-textes'), 'cahier-textes.mon-cahier', 'ouvrirPage')->assertOk();
        $this->action($censeur, $entite, route('cahiers-textes'), 'cahier-textes.suivi', 'viserTout')->assertOk();
        $this->actingAs($enseignant)->withSession(['entite_id' => $entite->id])->get(route('cahiers-textes'))->assertForbidden();
    }

    public function test_une_action_reste_interdite_sans_la_permission(): void
    {
        $entite = $this->creerEntite();
        $this->creerAnnee();
        $secretaire = $this->creerUtilisateur($entite, 'secretaire');

        $this->action($secretaire, $entite, route('classes'), 'classes.liste-classes', 'ouvrirCreation')->assertForbidden();
    }

    public function test_les_droits_suivent_l_etablissement_choisi(): void
    {
        $college = $this->creerEntite();
        $lycee = $this->creerEntite();
        $this->creerAnnee();
        // Censeur au collège, secrétaire au lycée.
        $compte = $this->creerUtilisateur($college, 'censeur');
        $compte->entites()->attach($lycee->id);
        app(PermissionRegistrar::class)->setPermissionsTeamId($lycee->id);
        $compte->assignRole('secretaire');
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);

        $this->action($compte, $college, route('classes'), 'classes.liste-classes', 'ouvrirCreation')->assertOk();
        $this->action($compte, $lycee, route('classes'), 'classes.liste-classes', 'ouvrirCreation')->assertForbidden();
    }

    public function test_le_changement_de_mot_de_passe_reste_possible(): void
    {
        $entite = $this->creerEntite();
        $nouveau = $this->creerUtilisateur($entite, 'enseignant', ['doit_changer_mdp' => true]);

        // Le contrôle du compte est rejoué sans bloquer l'écran de changement de mot de passe.
        $this->action($nouveau, $entite, route('mot-de-passe'), 'comptes.changer-mot-de-passe', 'enregistrer')->assertOk();
    }

    /** Fiche élève et inscription (L2) : écriture dans l'établissement actif, refus selon le rôle. */
    /** Le second facteur s'applique aussi aux actions Livewire : sans code vérifié, rien n'est fait. */
    public function test_une_action_exige_le_second_facteur(): void
    {
        app(DoubleAuthentification::class)->definirRolesObligatoires(['comptable']);
        $entite = $this->creerEntite();
        $comptable = $this->creerUtilisateur($entite, 'comptable', ['doit_changer_mdp' => false]);
        // connecter() active la double authentification (imposée ici au comptable) et marque la session vérifiée.
        $this->connecter($comptable, $entite);
        $page = $this->get(route('caisse'))->assertOk();
        $snapshot = collect(preg_match_all('/wire:snapshot="([^"]+)"/', $page->getContent(), $trouves) ? $trouves[1] : [])
            ->map(fn (string $brut) => html_entity_decode($brut, ENT_QUOTES))
            ->first(fn (string $json) => (json_decode($json, true)['memo']['name'] ?? null) === 'finances.caisse');
        $this->assertNotNull($snapshot);
        $ouvrir = fn () => $this->withHeader('X-Livewire', 'true')->postJson(app(HandleRequests::class)->getUpdateUri(), [
            'components' => [['snapshot' => $snapshot, 'updates' => ['fondInitial' => '0'], 'calls' => [['path' => '', 'method' => 'ouvrirCaisse', 'params' => []]]]],
        ]);
        $sessions = fn () => app(EntiteCourante::class)->sansCloisonnement(fn () => SessionCaisse::query()->count());

        // Nouvelle connexion par mot de passe, code à six chiffres pas encore saisi.
        $this->app->forgetScopedInstances();
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        $this->flushSession();
        $this->actingAs(User::query()->findOrFail($comptable->id))->withSession(['entite_id' => $entite->id]);
        $ouvrir();
        $this->assertSame(0, $sessions(), 'Action exécutée sans le second facteur.');

        // Code vérifié : la même action passe.
        $this->app->forgetScopedInstances();
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        $this->withSession(['entite_id' => $entite->id, DoubleAuthentification::CLE_SESSION => $comptable->id]);
        $ouvrir()->assertOk();
        $this->assertSame(1, $sessions());
    }

    public function test_les_ecrans_eleves_par_la_vraie_requete(): void
    {
        $this->chargerReferentiels();
        $entite = $this->creerEntite();
        $annee = $this->creerAnnee();
        $secretaire = $this->creerUtilisateur($entite, 'secretaire');
        $this->tarifsDeBase($annee, $entite);
        $inscription = app(EntiteCourante::class)->pour($entite->id, function () use ($annee, $secretaire) {
            $classe = app(Classes::class)->creerGroupe($annee, Niveau::query()->where('code', '6e')->firstOrFail(), null, 1, 60)->first();

            return app(Inscriptions::class)->inscrire([
                'classe_id' => $classe->id, 'type' => 'nouvelle', 'statut_affectation' => 'non_affecte', 'regime' => 'externe',
                'identite' => ['nom' => 'Kouassi', 'prenoms' => 'Aya', 'sexe' => 'F', 'date_naissance' => '2014-05-12'],
                'responsables' => [['telephone' => '0707123456', 'nom' => 'Kouassi', 'prenoms' => 'Jean', 'lien' => 'pere']],
            ], $secretaire)['inscription'];
        });
        $piece = PieceRequise::query()->where('libelle', "Extrait d'acte de naissance")->firstOrFail();
        $fiche = route('eleves.fiche', $inscription->eleve_id);

        $this->action($secretaire, $entite, route('inscriptions.nouvelle'), 'inscriptions.nouvelle-inscription', 'ajouterResponsable')->assertOk();
        $this->action($secretaire, $entite, route('inscriptions.import'), 'inscriptions.import', 'annulerAnalyse')->assertOk();
        $this->action($secretaire, $entite, $fiche, 'eleves.fiche-eleve', 'marquerPiece', [$piece->id, true])->assertOk();
        $this->assertTrue(app(EntiteCourante::class)->sansCloisonnement(fn () => PieceFournie::query()->where('inscription_id', $inscription->id)->exists()));

        // L'administrateur consulte la fiche sans pouvoir la modifier.
        $this->action($this->creerUtilisateur($entite, 'administrateur'), $entite, $fiche, 'eleves.fiche-eleve', 'editerIdentite')->assertForbidden();
    }

    public function test_la_programmation_des_conseils_par_la_vraie_requete(): void
    {
        $this->chargerReferentiels();
        $entite = $this->creerEntite();
        $annee = $this->creerAnnee();
        $classe = app(EntiteCourante::class)->pour($entite->id, fn () => app(Classes::class)->creerGroupe($annee, Niveau::query()->where('code', '6e')->firstOrFail(), null, 1, 60)->first());
        $secretaire = $this->creerUtilisateur($entite, 'secretaire');

        $reponse = $this->action($secretaire, $entite, route('conseils'), 'evaluations.conseils', 'ouvrirProgrammation', [$classe->id])->assertOk();
        $this->assertStringContainsString('Programmer le conseil', (string) $reponse->json('components.0.effects.html'));
        $this->action($this->creerUtilisateur($entite, 'surveillant'), $entite, route('conseils'), 'evaluations.conseils', 'ouvrirProgrammation', [$classe->id])->assertForbidden();

        // CC-2 : un enseignant prépare ses conseils depuis « Mes conseils ».
        $this->action($this->creerUtilisateur($entite, 'enseignant'), $entite, route('mes-conseils'), 'evaluations.mes-conseils', 'fermerPanneau')->assertOk();

        // CC-3 : le président ouvre la séance par la vraie requête (refus métier attendu : personne n'est pointé).
        $conseil = app(EntiteCourante::class)->pour($entite->id, fn () => app(ConseilsClasse::class)->ouvrir(Periode::query()->where('annee_scolaire_id', $annee->id)->orderBy('ordre')->firstOrFail(), $classe));
        $reponse = $this->action($this->creerUtilisateur($entite, 'directeur'), $entite, route('conseils.seance', $conseil->id), 'evaluations.seance-conseil', 'aller', [2])->assertOk();
        $this->assertStringContainsString('Analyse des résultats', (string) $reponse->json('components.0.effects.html'));
        $this->actingAs($this->creerUtilisateur($entite, 'enseignant'))->withSession(['entite_id' => $entite->id])->get(route('conseils.seance', $conseil->id))->assertForbidden();
        // Pages à identifiant (pas de liaison de modèle avant le cloisonnement) : la préparation s'ouvre.
        $this->action($this->creerUtilisateur($entite, 'censeur'), $entite, route('conseils.preparation', $conseil->id), 'evaluations.preparation-conseil', 'fermerPanneau')->assertOk();

        // CC-4 : le président agit sur le procès-verbal par la vraie requête (refus métier : séance non close).
        $reponse = $this->action($this->creerUtilisateur($entite, 'directeur'), $entite, route('conseils.seance', $conseil->id), 'evaluations.seance-conseil', 'validerPv')->assertOk();
        $this->assertStringContainsString('après la clôture de la séance', (string) $reponse->json('components.0.effects.html'));
        // Le procès-verbal (route à identifiant) se télécharge par le secrétariat : refus métier tant que la séance n'est pas close.
        $this->actingAs($this->creerUtilisateur($entite, 'secretaire'))->withSession(['entite_id' => $entite->id])->get(route('conseils.pv', $conseil->id))->assertStatus(409);
    }

    /** Bibliothèque (décision du 06/12/2026) : les droits du bibliothécaire sont rétablis à chaque action. */
    public function test_la_bibliotheque_par_la_vraie_requete(): void
    {
        $entite = $this->creerEntite();
        $this->creerAnnee();
        $bibliothecaire = $this->creerUtilisateur($entite, 'bibliothecaire');

        $reponse = $this->action($bibliothecaire, $entite, route('bibliotheque', ['onglet' => 'prets']), 'bibliotheque.bibliotheque', 'ouvrirRegles')->assertOk();
        $this->assertStringContainsString('Durée d’un prêt', (string) $reponse->json('components.0.effects.html'));
        $this->action($this->creerUtilisateur($entite, 'secretaire'), $entite, route('bibliotheque'), 'bibliotheque.bibliotheque', 'ouvrirRegles')->assertForbidden();
    }

    public function test_les_cours_en_ligne_par_la_vraie_requete(): void
    {
        $entite = $this->creerEntite();
        $this->creerAnnee();
        $censeur = $this->creerUtilisateur($entite, 'censeur');
        app(Parametres::class)->definir(Modules::ACTIVES, ['elearning'], $entite->id); // module « sur demande »

        // Le suivi (droit « elearning.suivre », rétabli à chaque requête) voit les cartes des matières, sans rien créer.
        $html = (string) $this->action($censeur, $entite, route('elearning'), 'elearning.cours-et-exercices', 'toutesLesMatieres')->assertOk()->json('components.0.effects.html');
        $this->assertStringContainsString('Les matières apparaîtront ici dès que les enseignants', $html);
        $this->assertStringNotContainsString('Nouveau cours', $html);
    }

    /**
     * Paramètres › E-learning (18/12/2026) : seul le super administrateur l'active, à chaque requête.
     * Une requête /livewire/update par test : la seconde ne rejouerait pas les middlewares.
     */
    public function test_l_onglet_elearning_par_la_vraie_requete(): void
    {
        $entite = $this->creerEntite();
        $this->creerAnnee();

        $this->action($this->creerUtilisateur($entite, 'super_administrateur'), $entite, route('parametres.elearning'), 'parametres.elearning', 'basculer', [true])->assertOk();
        $this->app->forgetScopedInstances();
        $this->assertTrue(app(Modules::class)->actif('elearning', $entite->id));
    }

    /** Forum (18/12/2026) : un message part dans le groupe ouvert, l'établissement actif rétabli. */
    public function test_le_forum_par_la_vraie_requete(): void
    {
        $entite = $this->creerEntite();
        $this->creerAnnee();
        app(Parametres::class)->definir(Modules::ACTIVES, ['forum'], $entite->id); // module « sur demande »
        $secretaire = $this->creerUtilisateur($entite, 'secretaire');
        $groupe = app(EntiteCourante::class)->pour($entite->id, function () use ($entite) {
            app(GroupesForum::class)->synchroniser($entite->id);

            return GroupeForum::query()->where('entite_id', $entite->id)->where('cle', GroupeForum::PERSONNEL)->firstOrFail();
        });

        $this->action($secretaire, $entite, route('forum', ['groupe' => $groupe->id]), 'forum.forum', 'envoyer', [], ['texte' => 'Réunion du personnel vendredi à 15 h.'])->assertOk();
        $this->assertSame('Réunion du personnel vendredi à 15 h.', MessageForum::query()->where('groupe_id', $groupe->id)->value('texte'));
    }

    /** Paramètres › Forum : seul le super administrateur l'ouvre (forum.activer, clé réservée). */
    public function test_l_onglet_forum_par_la_vraie_requete(): void
    {
        $entite = $this->creerEntite();
        $this->creerAnnee();

        $this->action($this->creerUtilisateur($entite, 'super_administrateur'), $entite, route('parametres.forum'), 'parametres.forum', 'basculer', [true])->assertOk();
        $this->app->forgetScopedInstances();
        $this->assertTrue(app(Modules::class)->actif('forum', $entite->id));
    }

    /** Paramètres › Forum, lot 3 : le directeur (modules.gerer) ouvre les groupes des parents. */
    public function test_les_groupes_de_parents_par_la_vraie_requete(): void
    {
        $entite = $this->creerEntite();
        $this->creerAnnee();

        $this->action($this->creerUtilisateur($entite, 'directeur'), $entite, route('parametres.forum'), 'parametres.forum', 'enregistrerGroupes', [], ['groupesParents' => true])->assertOk();
        $this->assertSame(['parents' => true, 'clubs' => true], app(CharteForum::class)->groupes($entite->id));
    }

    public function test_le_directeur_n_ouvre_pas_le_forum_par_la_vraie_requete(): void
    {
        $entite = $this->creerEntite();
        $this->creerAnnee();

        $this->action($this->creerUtilisateur($entite, 'directeur'), $entite, route('parametres.forum'), 'parametres.forum', 'basculer', [true])->assertForbidden();
        $this->app->forgetScopedInstances();
        $this->assertFalse(app(Modules::class)->actif('forum', $entite->id));
    }

    public function test_le_directeur_n_active_pas_l_elearning_par_la_vraie_requete(): void
    {
        $entite = $this->creerEntite();
        $this->creerAnnee();

        $this->action($this->creerUtilisateur($entite, 'directeur'), $entite, route('parametres.elearning'), 'parametres.elearning', 'basculer', [true])->assertForbidden();
        $this->app->forgetScopedInstances();
        $this->assertFalse(app(Modules::class)->actif('elearning', $entite->id));
    }

    public function test_la_cloche_fonctionne_sur_toutes_les_pages(): void
    {
        $entite = $this->creerEntite();
        $admin = $this->creerUtilisateur($entite, 'administrateur');

        $this->action($admin, $entite, route('accueil'), 'notifications.cloche', 'basculer')->assertOk();
    }
}
