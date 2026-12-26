<?php

namespace Tests\Feature\Eleves;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Communication\Services\MessagesFamilles;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Profils;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Eleves\Modeles\Tuteur;
use App\Domaine\Eleves\Services\Reinscriptions;
use App\Domaine\Eleves\Services\Responsables;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Services\Classes;
use App\Domaine\Portail\Services\AccesPortail;
use App\Domaine\Portail\Services\Portail;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\Parametres;
use App\Domaine\VieScolaire\Services\Appels;
use App\Domaine\VieScolaire\Services\NotificationsAbsences;
use App\Livewire\Accueil;
use App\Livewire\Eleves\FicheEleve;
use App\Livewire\Inscriptions\FermeturePortail;
use App\Livewire\Inscriptions\NouvelleInscription;
use App\Livewire\Inscriptions\Reinscriptions as EcranReinscriptions;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

/**
 * S2-11 (Sprint 2.1) : le contact et le compte sont séparés. Deux parents peuvent avoir le même
 * numéro ; le compte du portail de ce numéro voit les enfants de toutes les fiches qui le portent.
 */
class NumeroPartageTest extends ElevesTestCase
{
    private const NUMERO = '07 07 12 34 56';

    private function aya(): Inscription
    {
        return $this->inscrire();
    }

    /** Second enfant, rattaché à « KOUASSI Ama », autre parent avec le même numéro. */
    private function marc(string $choix = Responsables::AUTRE_PARENT): Inscription
    {
        return $this->inscrire([
            'identite' => ['nom' => 'Kouassi', 'prenoms' => 'Marc', 'sexe' => 'M', 'date_naissance' => '2013-03-03'],
            'responsables' => [['telephone' => self::NUMERO, 'nom' => 'Kouassi', 'prenoms' => 'Ama', 'lien' => 'mere', 'choix_numero' => $choix]],
        ], $this->sixieme2);
    }

    /** @return list<array<string, mixed>> lignes du journal pour cette action, données décodées */
    private function journal(string $action): array
    {
        return DB::table('journal_audit')->where('action', $action)->orderBy('id')->get()
            ->map(fn ($l) => ['sujet_type' => $l->sujet_type, 'sujet_id' => (int) $l->sujet_id, 'donnees' => json_decode((string) $l->apres, true)])->all();
    }

    private function ouvrirPortail(Inscription $inscription): User
    {
        $responsabilite = Responsabilite::query()->where('eleve_id', $inscription->eleve_id)->firstOrFail();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $compte = app(AccesPortail::class)->ouvrir($responsabilite, $this->secretaire)['compte'];
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);

        return $compte->fresh();
    }

    public function test_meme_personne_par_defaut_si_le_nom_est_proche(): void
    {
        $this->aya();
        // Même numéro, même nom (accent et majuscules près) : la même fiche, sans question.
        $this->inscrire(['identite' => ['prenoms' => 'Ali', 'date_naissance' => '2012-01-01'], 'responsables' => [['nom' => 'KOUASSI', 'prenoms' => 'Jéan']]]);

        $this->assertSame(1, Tuteur::query()->count());
        $this->assertSame(2, Tuteur::query()->sole()->eleves()->count());
    }

    public function test_nom_nettement_different_sans_choix_est_refuse(): void
    {
        $this->aya();
        try {
            $this->marc('');
            $this->fail('Le choix est obligatoire quand le nom diffère nettement.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('même personne ou d’un autre parent', $erreur->getMessage());
            $this->assertStringContainsString('KOUASSI Jean', $erreur->getMessage());
        }
        $this->assertSame(1, Tuteur::query()->count());
    }

    public function test_autre_parent_avec_le_meme_numero_journalise(): void
    {
        $aya = $this->aya();
        $marc = $this->marc();

        $fiches = Tuteur::query()->orderBy('id')->get();
        $this->assertCount(2, $fiches);
        $this->assertSame([$fiches[0]->telephone], array_values(array_unique($fiches->pluck('telephone')->all())));
        $this->assertNotSame($aya->eleve->tuteurs()->value('tuteurs.id'), $marc->eleve->tuteurs()->value('tuteurs.id'));
        $lignes = $this->journal('numero_partage');
        $this->assertCount(1, $lignes);
        $this->assertSame(['tuteur', $fiches[1]->id, 'autre_parent'], [$lignes[0]['sujet_type'], $lignes[0]['sujet_id'], $lignes[0]['donnees']['origine']]);
    }

    public function test_un_compte_par_numero_qui_voit_les_enfants_des_deux_fiches(): void
    {
        $aya = $this->aya();
        $marc = $this->marc();

        $compte = $this->ouvrirPortail($aya);
        $memeCompte = $this->ouvrirPortail($marc);

        $this->assertSame($compte->id, $memeCompte->id, 'Un seul compte de connexion par numéro.');
        $this->assertSame(1, User::query()->whereNotNull('tuteur_id')->count());
        $prenoms = array_map(fn (array $e) => $e['eleve']->prenoms, app(Portail::class)->enfants($memeCompte));
        $this->assertSame(['Aya', 'Marc'], $prenoms);
        $this->assertSame('KOUASSI Jean et KOUASSI Ama', $memeCompte->nomAffiche());

        // Le secrétariat renomme le compte : le nom choisi n'est plus remplacé.
        app(AccesPortail::class)->renommer($memeCompte, 'Famille KOUASSI', $this->secretaire);
        $this->assertSame('Famille KOUASSI', $memeCompte->fresh()->nomAffiche());
        $this->assertCount(1, $this->journal('compte_renomme'));
        app(AccesPortail::class)->actualiserNomFamille($memeCompte->fresh());
        $this->assertSame('Famille KOUASSI', $memeCompte->fresh()->nomAffiche());

        // Fermer l'accès d'une fiche : le compte reste actif tant que l'autre garde le sien.
        $acces = app(AccesPortail::class);
        $acces->fermer(Responsabilite::query()->where('eleve_id', $aya->eleve_id)->sole(), $this->secretaire);
        $this->assertTrue($compte->fresh()->actif);
        $acces->fermer(Responsabilite::query()->where('eleve_id', $marc->eleve_id)->sole(), $this->secretaire);
        $this->assertFalse($compte->fresh()->actif);
    }

    public function test_correction_d_une_fiche_vers_un_numero_deja_utilise(): void
    {
        $this->aya();
        $paul = $this->inscrire([
            'identite' => ['nom' => 'Yao', 'prenoms' => 'Paul', 'sexe' => 'M', 'date_naissance' => '2014-02-02'],
            'responsables' => [['telephone' => '07 08 08 08 01', 'nom' => 'Yao', 'prenoms' => 'Koffi', 'lien' => 'pere']],
        ]);
        $koffi = $paul->eleve->tuteurs()->firstOrFail();

        // L'écran prévient avant l'enregistrement.
        $this->connecter($this->secretaire, $this->entite);
        $responsabilite = Responsabilite::query()->where('tuteur_id', $koffi->id)->sole();
        Livewire::test(FicheEleve::class, ['eleve' => $paul->eleve_id])
            ->call('editerResponsable', $responsabilite->id)
            ->set('tuteur.telephone', self::NUMERO)
            ->assertSee('Ce numéro est déjà celui de :')->assertSee('Le compte du portail lié à ce numéro verra');

        app(Responsables::class)->modifierTuteur($koffi, ['nom' => 'Yao', 'prenoms' => 'Koffi', 'telephone' => self::NUMERO]);
        $this->assertSame('+2250707123456', $koffi->fresh()->telephone);
        $lignes = $this->journal('numero_partage');
        $this->assertCount(1, $lignes);
        $this->assertSame('modification', $lignes[0]['donnees']['origine']);
    }

    public function test_le_parent_ne_prend_pas_le_numero_d_un_autre_depuis_son_profil(): void
    {
        $this->aya();
        $paul = $this->inscrire([
            'identite' => ['nom' => 'Yao', 'prenoms' => 'Paul', 'sexe' => 'M', 'date_naissance' => '2014-02-02'],
            'responsables' => [['telephone' => '07 08 08 08 01', 'nom' => 'Yao', 'prenoms' => 'Koffi', 'lien' => 'pere']],
        ]);
        $compte = $this->ouvrirPortail($paul);
        $compte->forceFill(['password' => 'MotDePasse-2026'])->save();

        try {
            app(Profils::class)->modifierCoordonnees($compte->fresh(), self::NUMERO, null, 'MotDePasse-2026');
            $this->fail('Refus attendu.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('autre responsable', $erreur->getMessage());
        }
    }

    public function test_un_seul_avis_d_absence_par_numero_qui_cite_les_deux_enfants(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-14 10:00'));
        $aya = $this->aya();
        $marc = $this->marc();
        Tuteur::query()->update(['email' => 'famille.kouassi@exemple.ci']);
        $this->canalFamilles('email');
        $surveillant = $this->creerUtilisateur($this->entite, 'surveillant', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $jour = CarbonImmutable::parse('2026-10-14');
        $appels = app(Appels::class);
        foreach ([$aya, $marc] as $inscription) {
            $appel = $appels->ouvrir($inscription->classe, $jour, 'matin', $surveillant);
            $appels->valider($appel, [$inscription->id => ['statut' => 'absent']], $surveillant);
        }
        MessageSortant::query()->delete();

        $bilan = app(NotificationsAbsences::class)->notifier($this->entite->id, $jour);

        $this->assertSame(2, $bilan['envoyes']);
        $message = MessageSortant::query()->sole();
        $this->assertStringContainsString('Aya KOUASSI et Marc KOUASSI', $message->contenu);
    }

    /** @return array{0: Inscription, 1: Inscription, 2: Classe} Aya, Paul (autre famille) et une 5e de l'année suivante */
    private function deuxFamillesEtRentree(): array
    {
        $aya = $this->aya();
        $paul = $this->inscrire([
            'identite' => ['nom' => 'Yao', 'prenoms' => 'Paul', 'sexe' => 'M', 'date_naissance' => '2014-02-02'],
            'responsables' => [['telephone' => '07 08 08 08 01', 'nom' => 'Yao', 'prenoms' => 'Koffi', 'lien' => 'pere']],
        ]);
        $rentree = $this->creerAnnee('2027-2028', false);
        $this->tarifsDeBase($rentree, $this->entite);
        $cinquieme = app(Classes::class)->creerGroupe($rentree, Niveau::query()->where('code', '5e')->firstOrFail(), null, 1, 60)->first();

        return [$aya, $paul, $cinquieme];
    }

    public function test_le_nom_proche_ignore_ordre_prenom_en_plus_apostrophes_accents_et_majuscules(): void
    {
        $responsables = app(Responsables::class);
        $fiche = new Tuteur(['nom' => "N'GUESSAN", 'prenoms' => 'Jean Éric']);

        $this->assertTrue($responsables->estProche($fiche, "N'GUESSAN", 'Jean Éric'), 'identique');
        $this->assertTrue($responsables->estProche($fiche, 'Jean Éric', "N'Guessan"), 'ordre inversé');
        $this->assertTrue($responsables->estProche($fiche, 'NGUESSAN', 'Jean'), 'prénom en moins, apostrophe absente');
        $this->assertTrue($responsables->estProche($fiche, 'n’guessan', 'jean eric marie'), 'prénom en plus, apostrophe typographique, minuscules');
        $this->assertTrue($responsables->estProche($fiche, 'NGUESSAN', 'JEAN ERIC'), 'accents et majuscules');
        $this->assertFalse($responsables->estProche($fiche, "N'GUESSAN", 'Ama'), 'prénom différent, même nom de famille');
        $this->assertFalse($responsables->estProche(new Tuteur(['nom' => 'KOUASSI', 'prenoms' => 'Jean']), 'KOUASSI', 'Ama'));

        // Un seul nom proche : « même personne » proposé ; aucun nom proche : rien n'est présélectionné.
        $connus = (new Tuteur)->newCollection([$fiche]);
        $this->assertSame('meme', $responsables->choixParDefaut($connus, 'Jean Eric', 'NGuessan')['choix']);
        $this->assertNull($responsables->choixParDefaut($connus, 'NGUESSAN', 'Ama')['choix']);
    }

    public function test_reinscription_ne_bloque_pas_et_note_l_etat_de_chaque_numero(): void
    {
        [$aya, $paul, $cinquieme] = $this->deuxFamillesEtRentree();
        $jean = $aya->eleve->tuteurs()->firstOrFail();
        $koffi = $paul->eleve->tuteurs()->firstOrFail();
        $service = app(Reinscriptions::class);

        // Aucune réponse : la réinscription passe, le numéro est « à vérifier ».
        $service->reinscrire($aya, $cinquieme, false, $this->secretaire);
        $this->assertSame(Responsables::NUMERO_A_VERIFIER, $jean->fresh()->telephone_etat);
        $this->assertSame([$jean->id], app(Responsables::class)->numerosAVerifier()->pluck('id')->all());

        // « Modifié » : nouveau numéro enregistré et confirmé.
        $service->reinscrire($paul, $cinquieme, false, $this->secretaire, [$koffi->id => ['etat' => 'modifie', 'telephone' => '07 09 09 09 02']]);
        $koffi->refresh();
        $this->assertSame('+2250709090902', $koffi->telephone);
        $this->assertSame(Responsables::NUMERO_CONFIRME, $koffi->telephone_etat);
        $this->assertSame($this->secretaire->id, $koffi->telephone_confirme_par);

        // Confirmé plus tard depuis la fiche : il quitte la liste de l'accueil.
        $this->connecter($this->secretaire, $this->entite);
        Livewire::test(Accueil::class)->assertSee('Numéro à vérifier : KOUASSI Jean');
        Livewire::test(FicheEleve::class, ['eleve' => $aya->eleve_id])->set('section', 'responsables')->assertSee('Numéro à vérifier')
            ->call('confirmerNumero', Responsabilite::query()->where('tuteur_id', $jean->id)->sole()->id);
        $this->assertSame(Responsables::NUMERO_CONFIRME, $jean->fresh()->telephone_etat);
        $this->assertNotNull($jean->fresh()->telephone_confirme_le);
        $this->assertCount(0, app(Responsables::class)->numerosAVerifier());
        $this->assertCount(2, $this->journal('numero_confirme'), 'Koffi (modifié) puis Jean (confirmé sur la fiche).');
    }

    /** Correction S2.1 : rien n'est présélectionné, la secrétaire choisit ; bouton « famille confirmée » ; nombre sur l'accueil. */
    public function test_ecran_de_reinscription_sans_choix_preselectionne_et_famille_confirmee(): void
    {
        [$aya, $paul, $cinquieme] = $this->deuxFamillesEtRentree();
        $jean = $aya->eleve->tuteurs()->firstOrFail();
        $koffi = $paul->eleve->tuteurs()->firstOrFail();
        $this->connecter($this->secretaire, $this->entite);
        Livewire::test(Accueil::class)->assertDontSee('Numéros à vérifier');

        $ecran = Livewire::test(EcranReinscriptions::class)
            ->assertSet("numeros.{$aya->id}.{$jean->id}.etat", null)
            ->assertSet("numeros.{$paul->id}.{$koffi->id}.etat", null)
            ->assertSee('Tous les numéros de cette famille sont confirmés')
            // Sans choix, aucun élève n'est réinscrit et le message dit quoi faire.
            ->call('reinscrire')
            ->assertSet('erreurs', [
                'KOUASSI Aya : indiquez pour le numéro de KOUASSI Jean : « Confirmé », « Modifié » ou « À vérifier plus tard ».',
                'YAO Paul : indiquez pour le numéro de YAO Koffi : « Confirmé », « Modifié » ou « À vérifier plus tard ».',
            ]);
        $this->assertSame(0, Inscription::query()->where('annee_scolaire_id', $cinquieme->annee_scolaire_id)->count());

        // Parent présent : un clic confirme tous les numéros de sa famille, et seulement ceux-là.
        $ecran->call('confirmerFamille', $aya->id)
            ->assertSet("numeros.{$aya->id}.{$jean->id}.etat", 'confirme')
            ->assertSet("numeros.{$paul->id}.{$koffi->id}.etat", null)
            ->set("numeros.{$paul->id}.{$koffi->id}.etat", 'a_verifier')
            ->call('reinscrire')
            ->assertSet('erreurs', []);

        $this->assertSame(2, Inscription::query()->where('annee_scolaire_id', $cinquieme->annee_scolaire_id)->count());
        $this->assertSame(Responsables::NUMERO_CONFIRME, $jean->fresh()->telephone_etat);
        $this->assertSame(Responsables::NUMERO_A_VERIFIER, $koffi->fresh()->telephone_etat);

        // L'accueil affiche le nombre de numéros à vérifier.
        Livewire::test(Accueil::class)
            ->assertSeeInOrder(['Numéros à vérifier', '1', 'pas de SMS automatique avant confirmation'])
            ->assertSee('Numéro à vérifier : YAO Koffi');
    }

    public function test_aucun_sms_automatique_vers_un_numero_a_verifier(): void
    {
        $aya = $this->aya();
        $jean = $aya->eleve->tuteurs()->firstOrFail();
        $familles = app(MessagesFamilles::class);
        $this->assertSame('+2250707123456', $familles->adresse($jean, MessagesFamilles::SMS));

        app(Responsables::class)->marquerNumero($jean, Responsables::NUMERO_A_VERIFIER, $this->secretaire);

        $this->assertNull($familles->adresse($jean->fresh(), MessagesFamilles::SMS));
    }

    public function test_la_cloture_ne_ferme_rien_la_date_limite_et_l_action_manuelle_ferment(): void
    {
        [$aya, $paul, $cinquieme] = $this->deuxFamillesEtRentree();
        $compteKouassi = $this->ouvrirPortail($aya);
        $compteYao = $this->ouvrirPortail($paul);
        $acces = app(AccesPortail::class);
        $rentree = $cinquieme->anneeScolaire;
        // Aya est réinscrite ; Paul quitte l'établissement.
        app(Reinscriptions::class)->reinscrire($aya, $cinquieme, false, $this->secretaire);

        // Année en cours toujours active : personne n'est « non réinscrit ».
        $this->assertSame([], $acces->comptesNonReinscrits());

        // Nouvelle année active : Paul n'y est pas inscrit, son responsable est listé.
        $this->assertSame('31/10/2027', $acces->dateLimite($rentree, $this->entite->id)->format('d/m/Y'));
        $lignes = $acces->comptesNonReinscrits($rentree);
        $this->assertCount(1, $lignes);
        $this->assertSame(['Koffi YAO', '07 08 08 08 01', 'YAO Paul'], [$lignes[0]['nom'], $lignes[0]['identifiant'], $lignes[0]['enfants']]);

        // Avant la date limite, la tâche quotidienne ne ferme rien.
        DB::table('annees_scolaires')->update(['active_unique' => null]);
        $rentree->forceFill(['active_unique' => 1])->save();
        $this->travelTo(CarbonImmutable::parse('2027-10-31 12:00'));
        $this->assertSame(0, $acces->fermerApresDateLimite());
        $this->assertTrue($compteYao->fresh()->actif);

        // Le lendemain de la date limite : fermé et journalisé.
        $this->travelTo(CarbonImmutable::parse('2027-11-01 06:00'));
        $this->assertSame(1, $acces->fermerApresDateLimite());
        $this->assertTrue(Responsabilite::query()->where('eleve_id', $aya->eleve_id)->sole()->acces_portail);
        $this->assertFalse(Responsabilite::query()->where('eleve_id', $paul->eleve_id)->sole()->acces_portail);
        $this->assertTrue($compteKouassi->fresh()->actif);
        $this->assertFalse($compteYao->fresh()->actif, 'Numéro peut-être recyclé : plus d’accès sans enfant inscrit.');
        $this->assertCount(1, $this->journal('fermeture_familles'));
        $this->assertSame(0, $acces->fermerApresDateLimite(), 'Rien à refermer.');
    }

    public function test_l_accueil_previent_7_jours_avant_puis_resume_la_fermeture(): void
    {
        [, $paul, $cinquieme] = $this->deuxFamillesEtRentree();
        $this->ouvrirPortail($paul);
        DB::table('annees_scolaires')->update(['active_unique' => null]);
        $cinquieme->anneeScolaire->forceFill(['active_unique' => 1])->save();
        $this->connecter($this->secretaire, $this->entite);
        $acces = app(AccesPortail::class);

        // 8 jours avant la date limite : rien encore.
        $this->travelTo(CarbonImmutable::parse('2027-10-23 09:00'));
        $this->assertNull($acces->alerteFermeture($this->entite->id));
        Livewire::test(Accueil::class)->assertDontSee('perdra l’accès au portail');

        // 7 jours avant, et jusqu'au jour de la date limite : l'alerte, avec la liste.
        foreach (['2027-10-24 09:00', '2027-10-31 18:00'] as $jour) {
            $this->travelTo(CarbonImmutable::parse($jour));
            Livewire::test(Accueil::class)
                ->assertSee('1 famille non réinscrite perdra l’accès au portail le 01/11/2027')
                ->assertSee('Pour garder l’accès, réinscrivez l’élève avant le 31/10/2027.')->assertSee('Koffi YAO — YAO Paul');
        }

        // La fermeture automatique passe : l'alerte laisse place au résumé, pendant 7 jours.
        $this->travelTo(CarbonImmutable::parse('2027-11-01 06:00'));
        $this->assertSame(1, $acces->fermerApresDateLimite());
        $this->travelTo(CarbonImmutable::parse('2027-11-01 09:00'));
        Livewire::test(Accueil::class)
            ->assertDontSee('perdra l’accès')
            ->assertSee('Accès au portail fermé le 01/11/2027 pour 1 famille non réinscrite (date limite de réinscription)')
            ->assertSee('Koffi YAO — YAO Paul');
        Livewire::test(FermeturePortail::class)->assertSee('Accès fermés le 01/11/2027');
        $this->travelTo(CarbonImmutable::parse('2027-11-09 09:00'));
        $this->assertNull($acces->resumeFermeture($this->entite->id));
        Livewire::test(Accueil::class)->assertDontSee('Accès au portail fermé');
    }

    public function test_alerte_et_resume_au_pluriel_pour_plusieurs_familles(): void
    {
        [$aya, $paul, $cinquieme] = $this->deuxFamillesEtRentree();
        $this->ouvrirPortail($aya);
        $this->ouvrirPortail($paul);
        DB::table('annees_scolaires')->update(['active_unique' => null]);
        $cinquieme->anneeScolaire->forceFill(['active_unique' => 1])->save();
        $this->connecter($this->secretaire, $this->entite);

        $this->travelTo(CarbonImmutable::parse('2027-10-28 09:00'));
        Livewire::test(Accueil::class)
            ->assertSee('2 familles non réinscrites perdront l’accès au portail le 01/11/2027')
            ->assertSee('Pour garder l’accès, réinscrivez l’élève avant le 31/10/2027.')
            ->assertSee('Jean KOUASSI — KOUASSI Aya')->assertSee('Koffi YAO — YAO Paul');

        $this->travelTo(CarbonImmutable::parse('2027-11-01 06:00'));
        $this->assertSame(2, app(AccesPortail::class)->fermerApresDateLimite());
        Livewire::test(Accueil::class)
            ->assertSee('Accès au portail fermé le 01/11/2027 pour 2 familles non réinscrites (date limite de réinscription)');
    }

    public function test_fermeture_manuelle_depuis_l_ecran_avec_la_liste_et_la_date_reglable(): void
    {
        [$aya, $paul, $cinquieme] = $this->deuxFamillesEtRentree();
        $this->ouvrirPortail($paul);
        DB::table('annees_scolaires')->update(['active_unique' => null]);
        $cinquieme->anneeScolaire->forceFill(['active_unique' => 1])->save();
        $this->connecter($this->secretaire, $this->entite);

        // Depuis le 25/12/2026 : en bas de l'écran Réinscriptions.
        $this->get(route('inscriptions.reinscriptions'))->assertOk()->assertSee('Portail des familles non réinscrites');
        Livewire::test(FermeturePortail::class)
            ->assertSet('dateLimite', '31/10')
            ->assertSee('Fermer leurs accès dès maintenant (1)')->assertSee('Koffi YAO')
            ->set('dateLimite', '31/02')->call('reglerDateLimite')
            ->set('dateLimite', '15/11')->call('reglerDateLimite')
            ->call('fermerNonReinscrits')
            ->assertSee('Aucune famille concernée pour l’instant.');

        $this->assertSame('15/11', app(Parametres::class)->valeur('portail.date_fermeture_non_reinscrits', $this->entite->id));
        $this->assertFalse(Responsabilite::query()->where('eleve_id', $paul->eleve_id)->sole()->acces_portail);
        $this->assertSame('action manuelle', DB::table('journal_audit')->where('action', 'fermeture_familles')->value('motif'));
    }

    public function test_ecran_d_inscription_propose_le_choix_et_les_enfants_connus(): void
    {
        $this->aya();
        $this->connecter($this->secretaire, $this->entite);

        $ecran = Livewire::test(NouvelleInscription::class)
            ->set('responsables.0.telephone', self::NUMERO)
            ->assertSee('Ce numéro est déjà celui de :')->assertSee('Aya KOUASSI')
            ->assertSet('responsables.0.choix_numero', 'meme');

        // Nom nettement différent : plus de choix présélectionné.
        $ecran->set('responsables.0.nom', 'Kouassi')->set('responsables.0.prenoms', 'Ama')
            ->assertSet('responsables.0.choix_numero', '')
            ->assertSee('Le nom saisi diffère de celui déjà connu');
        // Choix de la secrétaire : il n'est plus recalculé.
        $ecran->set('responsables.0.choix_numero', 'autre')->set('responsables.0.prenoms', 'Jean')
            ->assertSet('responsables.0.choix_numero', 'autre');
    }
}
