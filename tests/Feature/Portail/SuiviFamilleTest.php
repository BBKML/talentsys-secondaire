<?php

namespace Tests\Feature\Portail;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Evaluations\Services\Evaluations;
use App\Domaine\Evaluations\Services\Notes;
use App\Domaine\Finances\Modeles\Encaissement;
use App\Domaine\Finances\Modeles\ModePaiement;
use App\Domaine\Finances\Modeles\TypeFrais;
use App\Domaine\Finances\Services\Encaissements;
use App\Domaine\Finances\Services\SessionsCaisse;
use App\Domaine\Finances\Services\Tarifs;
use App\Domaine\Portail\Services\AccesEleves;
use App\Domaine\Portail\Services\AccesPortail;
use App\Domaine\Portail\Services\SuiviFamille;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\VieScolaire\Enums\StatutAbsence;
use App\Domaine\VieScolaire\Modeles\Absence;
use App\Domaine\VieScolaire\Modeles\DemandeJustification;
use App\Domaine\VieScolaire\Modeles\MotifAbsence;
use App\Domaine\VieScolaire\Services\Appels;
use App\Domaine\VieScolaire\Services\JustificationsEnLigne;
use App\Livewire\VieScolaire\VueDuJour;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * Refonte UX, portail des familles (proposé / à valider) : « Aujourd'hui », moyennes provisoires par
 * matière, justification d'absence en ligne validée par la vie scolaire, reçus de paiement, et
 * même tableau de bord pour l'élève que pour ses parents (sans les démarches).
 */
class SuiviFamilleTest extends EvaluationsTestCase
{
    private User $surveillant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->surveillant = $this->creerUtilisateur($this->entite, 'surveillant', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
    }

    private function parent(Inscription $inscription): User
    {
        $responsabilite = Responsabilite::query()->where('eleve_id', $inscription->eleve_id)->firstOrFail();
        $compte = app(AccesPortail::class)->ouvrir($responsabilite, $this->secretaire)['compte'];
        $compte->forceFill(['doit_changer_mdp' => false])->save();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);

        return $compte->fresh();
    }

    private function absentCeMatin(Inscription $inscription): Absence
    {
        $appels = app(Appels::class);
        $appel = $appels->ouvrir($this->sixieme1, CarbonImmutable::today(), 'matin', $this->surveillant);
        $appels->valider($appel, [$inscription->id => ['statut' => 'absent']], $this->surveillant);

        return Absence::query()->where('inscription_id', $inscription->id)->firstOrFail();
    }

    public function test_moyennes_provisoires_par_matiere_avec_tendance_et_moyenne_de_classe(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-12 10:00'));
        $notes = app(Notes::class);
        $premiere = $this->evaluation(['date_evaluation' => '2026-10-05']);
        foreach ([[0, '10'], [1, '14'], [2, '12']] as [$i, $note]) {
            $notes->saisir($premiere, $this->eleves[$i], $note, $this->professeur);
        }
        $seconde = $this->evaluation(['date_evaluation' => '2026-10-08', 'bareme' => '10']);
        foreach ([[0, '8'], [1, '5'], [2, '6']] as [$i, $note]) {
            $notes->saisir($seconde, $this->eleves[$i], $note, $this->professeur);
        }
        // Une évaluation encore en saisie ne compte pas.
        $enCours = $this->evaluation(['date_evaluation' => '2026-10-09']);
        $notes->saisir($enCours, $this->eleves[0], '0', $this->professeur);
        app(Evaluations::class)->terminer($premiere, $this->professeur);
        app(Evaluations::class)->terminer($seconde, $this->professeur);

        $moyennes = app(SuiviFamille::class)->moyennes($this->eleves[0]);

        $this->assertCount(1, $moyennes['matieres']);
        $maths = $moyennes['matieres'][0];
        $this->assertSame('13.00', $maths['moyenne'], '(10 + 8/10 ramené sur 20) / 2');
        $this->assertSame('12.33', $maths['classe'], 'Moyenne des moyennes : 13, 12 et 12.');
        $this->assertSame('hausse', $maths['tendance'], 'De 10 à 13.');
        $this->assertSame(2, $maths['notes']);
    }

    public function test_aujourdhui_presence_a_l_appel(): void
    {
        $suivi = app(SuiviFamille::class);
        $this->assertSame('attente', $suivi->aujourdhui($this->eleves[0], collect(), null)['presence']['etat']);

        $this->absentCeMatin($this->eleves[0]);

        $this->assertSame('absent', $suivi->aujourdhui($this->eleves[0], collect(), null)['presence']['etat']);
        $this->assertSame('present', $suivi->aujourdhui($this->eleves[1], collect(), null)['presence']['etat']);
    }

    public function test_justification_en_ligne_acceptee_par_la_vie_scolaire(): void
    {
        $this->stockageIsole();
        $absence = $this->absentCeMatin($this->eleves[0]);
        $parent = $this->parent($this->eleves[0]);
        $motif = MotifAbsence::query()->where('libelle', 'Maladie')->firstOrFail();

        $this->connecter($parent, $this->entite);
        $this->get(route('portail.enfant', ['eleve' => $this->eleves[0]->eleve_id, 'rubrique' => 'vie-scolaire']))->assertOk()->assertSee('Justifier une absence');
        $this->post(route('portail.justifier', $this->eleves[0]->eleve_id), [
            'date' => '2026-09-07', 'motif' => $motif->id, 'commentaire' => 'Fièvre la nuit',
            'justificatif' => UploadedFile::fake()->image('certificat.jpg'),
        ])->assertRedirect()->assertSessionHas('succes');
        // Pas pour l'enfant d'un autre.
        $this->post(route('portail.justifier', $this->eleves[1]->eleve_id), ['date' => '2026-09-07', 'motif' => $motif->id])->assertNotFound();

        $demande = DemandeJustification::query()->sole();
        $this->assertSame(DemandeJustification::EN_ATTENTE, $demande->statut);
        $this->assertNotNull($demande->justificatif_chemin);
        // La vie scolaire est prévenue dans la cloche ; l'enseignant, non.
        $notification = $this->surveillant->notifications()->sole();
        $this->assertSame('Justification d’absence envoyée en ligne', $notification->data['titre']);
        $this->assertSame($parent->nomComplet().' justifie l’absence de '.$this->eleves[0]->eleve->nomComplet().' ('.$this->eleves[0]->classe->nom.') du 07/09/2026 : Maladie. À vérifier dans « Vie scolaire ».', $notification->data['texte']);
        $this->assertSame('vie-scolaire', $notification->data['route']);
        $this->assertSame(0, $this->professeur->notifications()->count());
        $this->assertSame(StatutAbsence::NonJustifiee, $absence->fresh()->statut, 'Rien ne change avant la vie scolaire.');
        $this->get(route('portail.enfant', ['eleve' => $this->eleves[0]->eleve_id, 'rubrique' => 'vie-scolaire']))->assertSee('En attente de la vie scolaire')->assertDontSee('Envoyer la justification');
        Auth::logout();

        // L'enseignant ne traite pas les demandes.
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        try {
            app(JustificationsEnLigne::class)->accepter($demande, $this->professeur);
            $this->fail('Refus attendu.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('Seule la vie scolaire', $erreur->getMessage());
        }

        $this->connecter($this->surveillant, $this->entite);
        $this->get(route('vie-scolaire.demande-justificatif', $demande->id))->assertOk();
        Livewire::test(VueDuJour::class)->assertSee('Justifications envoyées par les familles')->call('accepterDemande', $demande->id);

        $absence->refresh();
        $this->assertSame(StatutAbsence::Justifiee, $absence->statut);
        $this->assertSame($motif->id, $absence->motif_absence_id);
        $this->assertSame($demande->justificatif_chemin, $absence->justificatif_chemin);
        $this->assertSame(DemandeJustification::ACCEPTEE, $demande->fresh()->statut);
        Auth::logout();

        $this->connecter($parent, $this->entite);
        $this->get(route('portail.enfant', ['eleve' => $this->eleves[0]->eleve_id, 'rubrique' => 'vie-scolaire']))->assertSee('Acceptée');
    }

    public function test_une_seule_demande_en_attente_par_journee_meme_en_cas_de_double_envoi(): void
    {
        $this->absentCeMatin($this->eleves[0]);
        $parent = $this->parent($this->eleves[0]);
        $motif = (int) MotifAbsence::query()->where('libelle', 'Maladie')->value('id');
        $service = app(JustificationsEnLigne::class);
        $premiere = $service->deposer($parent, $this->eleves[0], '2026-09-07', $motif, null, null);

        // Formulaire renvoyé : la journée n'est plus proposée.
        try {
            $service->deposer($parent, $this->eleves[0], '2026-09-07', $motif, null, null);
            $this->fail('Refus attendu.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('Choisissez une journée', $erreur->getMessage());
        }

        // Deux envois simultanés passent le contrôle ensemble : l'index unique refuse la seconde ligne.
        try {
            DemandeJustification::query()->create($premiere->only(['entite_id', 'inscription_id', 'date_absence', 'motif_absence_id', 'statut', 'tuteur_id', 'deposee_par']) + ['deposee_le' => now()]);
            $this->fail('Doublon attendu.');
        } catch (UniqueConstraintViolationException) {
            $this->assertSame(1, DemandeJustification::query()->count());
        }

        // Après un refus, la famille peut renvoyer une justification pour la même journée.
        $service->refuser($premiere, 'Certificat illisible.', $this->surveillant);
        $service->deposer($parent, $this->eleves[0], '2026-09-07', $motif, 'Nouveau certificat', null);
        $this->assertSame(1, DemandeJustification::query()->where('statut', DemandeJustification::EN_ATTENTE)->count());
        $this->assertSame(2, DemandeJustification::query()->count());
    }

    public function test_justification_refusee_avec_une_reponse_a_la_famille(): void
    {
        $absence = $this->absentCeMatin($this->eleves[0]);
        $parent = $this->parent($this->eleves[0]);
        $demande = app(JustificationsEnLigne::class)->deposer($parent, $this->eleves[0], '2026-09-07',
            MotifAbsence::query()->where('libelle', 'Maladie')->value('id'), null, null);

        Mail::fake();
        $this->eleves[0]->eleve->tuteurs()->firstOrFail()->update(['email' => 'famille@exemple.ci']);
        $this->connecter($this->surveillant, $this->entite);
        Livewire::test(VueDuJour::class)->call('ouvrirRefus', $demande->id)->set('motifRefus', '')->call('refuserDemande')->assertHasErrors('motifRefus')
            ->set('motifRefus', 'Merci d’apporter le certificat original.')->call('refuserDemande')->assertHasNoErrors();

        $this->assertSame(DemandeJustification::REFUSEE, $demande->fresh()->statut);
        $this->assertSame(StatutAbsence::NonJustifiee, $absence->fresh()->statut);
        // L'absence du matin a déjà pu prévenir la famille : on lit l'avis du refus.
        $message = MessageSortant::query()->where('sujet', 'Justification d’absence non acceptée pour '.$this->eleves[0]->eleve->nomComplet())->sole();
        $this->assertSame('famille@exemple.ci', $message->destinataire);
        $this->assertStringContainsString('du 07/09/2026 n’a pas été acceptée par la vie scolaire : Merci d’apporter le certificat original.', $message->contenu);
        Auth::logout();

        $this->connecter($parent, $this->entite);
        $this->get(route('portail.enfant', ['eleve' => $this->eleves[0]->eleve_id, 'rubrique' => 'vie-scolaire']))->assertSee('Merci d’apporter le certificat original.')
            ->assertSee('Envoyer la justification', false);
    }

    public function test_l_eleve_voit_les_memes_informations_sans_les_demarches(): void
    {
        $this->eleves[0]->eleve->update(['sante' => 'Asthme sévère']);
        $this->absentCeMatin($this->eleves[0]);
        app(AccesEleves::class)->ouvrirClasse($this->sixieme1, $this->secretaire);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $compte = User::query()->where('eleve_id', $this->eleves[0]->eleve_id)->firstOrFail();
        $compte->forceFill(['doit_changer_mdp' => false])->save();

        $this->connecter($compte, $this->entite);
        $this->get(route('portail'))->assertOk()->assertSee('Votre scolarité')->assertSee('Absent(e) aujourd’hui', false);
        $this->get(route('portail.enfant', ['eleve' => $this->eleves[0]->eleve_id, 'rubrique' => 'vie-scolaire']))->assertOk()
            ->assertSee('Assiduité')->assertSee('Paiements')->assertSee('Calendrier')->assertSee('Contacts')
            ->assertDontSee('Envoyer la justification')->assertDontSee('Asthme');
        $this->get(route('portail.enfant', ['eleve' => $this->eleves[0]->eleve_id, 'rubrique' => 'calendrier']))->assertOk()->assertSee('Calendrier de l’établissement', false);
        $this->get(route('portail.enfant', ['eleve' => $this->eleves[0]->eleve_id, 'rubrique' => 'contacts']))->assertOk()->assertSee('Contacts utiles');
        $this->get(route('portail.enfant', ['eleve' => $this->eleves[0]->eleve_id, 'rubrique' => 'paiements']))->assertOk()->assertSee('Reste à payer');
        $this->post(route('portail.justifier', $this->eleves[0]->eleve_id), ['date' => '2026-09-07', 'motif' => MotifAbsence::query()->value('id')])
            ->assertSessionHas('erreur');
        $this->assertSame(0, DemandeJustification::query()->count());
    }

    public function test_meme_coquille_que_les_autres_espaces_une_rubrique_par_page(): void
    {
        $frere = $this->inscrire(['identite' => ['nom' => 'Adou', 'prenoms' => 'Paul', 'sexe' => 'M', 'date_naissance' => '2013-06-06'], 'responsables' => [['telephone' => '0701010101']]], $this->sixieme2);
        $parent = $this->parent($this->eleves[0]);
        app(AccesPortail::class)->ouvrir(Responsabilite::query()->where('eleve_id', $frere->eleve_id)->firstOrFail(), $this->secretaire);

        $this->connecter($parent, $this->entite);
        $this->get(route('portail'))->assertOk()
            ->assertSee('Espace parents')->assertSee('Tableau de bord')->assertSee('Mes enfants')->assertSee('Paul')
            ->assertSee('id="panneau-plus"', false)->assertSee('Se déconnecter');
        // Rubrique inconnue : la première (notes).
        $this->get(route('portail.enfant', ['eleve' => $frere->eleve_id, 'rubrique' => 'inconnue']))->assertOk()
            ->assertSee('Notes et bulletins')->assertSee('6e 2')->assertSee('aria-current="page"', false);
        // Demande du 26/12/2026 : la rubrique « Cours et devoirs » s'appelle « Emploi du temps » (même adresse).
        $page = $this->get(route('portail.enfant', ['eleve' => $frere->eleve_id, 'rubrique' => 'cours']))->assertOk()->assertDontSee('Cours et devoirs');
        $this->assertMatchesRegularExpression('/<h1[^>]*>Emploi du temps<\/h1>/', $page->getContent());
    }

    public function test_recu_de_paiement_telechargeable_par_le_responsable_financier(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-15 09:00'));
        $tarifs = app(Tarifs::class);
        $tarifs->enregistrer($this->annee, TypeFrais::query()->where('code', 'INS')->firstOrFail(), [['montant' => 0]]);
        $tarifs->enregistrer($this->annee, TypeFrais::query()->where('code', 'SCO')->firstOrFail(), [['montant' => 50000]]);
        $inscription = $this->inscrire(['identite' => ['nom' => 'Yao', 'prenoms' => 'Koffi', 'date_naissance' => '2014-07-07'], 'responsables' => [['telephone' => '0709090909']]]);
        $caissier = $this->creerUtilisateur($this->entite, 'caissier', ['doit_changer_mdp' => false]);
        $this->connecter($caissier, $this->entite);
        app(SessionsCaisse::class)->ouvrir($caissier, 0);
        $recu = app(Encaissements::class)->encaisser($inscription, ModePaiement::query()->where('code', 'ESP')->firstOrFail(), 20000, (string) Str::uuid(), $caissier);
        Auth::logout();

        $parent = $this->parent($inscription);
        $this->connecter($parent, $this->entite);
        $this->get(route('portail.enfant', ['eleve' => $inscription->eleve_id, 'rubrique' => 'paiements']))->assertOk()->assertSee('Reçus de paiement')->assertSee($recu->numero_recu);
        $this->get(route('portail.recu', $recu->id))->assertOk()->assertSee('DUPLICATA')->assertSee($recu->numero_recu);
        $this->assertNull(Encaissement::query()->find($recu->id)->premiere_impression_le, 'La copie en ligne ne compte pas comme impression du reçu.');
        Auth::logout();

        // Le reçu d'un autre élève est introuvable.
        $this->connecter($this->parent($this->eleves[0]), $this->entite);
        $this->get(route('portail.recu', $recu->id))->assertNotFound();
    }
}
