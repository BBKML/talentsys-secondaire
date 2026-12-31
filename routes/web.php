<?php

use App\Domaine\Comptes\Services\Connexion as ServiceConnexion;
use App\Http\Controllers\BibliothequeController;
use App\Http\Controllers\BoursesController;
use App\Http\Controllers\BulletinsController;
use App\Http\Controllers\CahierTextesController;
use App\Http\Controllers\ChoisirEntiteController;
use App\Http\Controllers\CogesController;
use App\Http\Controllers\DeconnexionController;
use App\Http\Controllers\DisciplineController;
use App\Http\Controllers\DocumentEleveController;
use App\Http\Controllers\DonneesPersonnellesController;
use App\Http\Controllers\ElearningController;
use App\Http\Controllers\ElevesController;
use App\Http\Controllers\EmploiDuTempsController;
use App\Http\Controllers\FichierAnnonceController;
use App\Http\Controllers\ForumController;
use App\Http\Controllers\GroupeController;
use App\Http\Controllers\GuideController;
use App\Http\Controllers\HeuresEnseignantsController;
use App\Http\Controllers\ImageEntiteController;
use App\Http\Controllers\ImageSignatureController;
use App\Http\Controllers\InscriptionsController;
use App\Http\Controllers\ListeClasseController;
use App\Http\Controllers\LogoController;
use App\Http\Controllers\ModeleImportController;
use App\Http\Controllers\MotParentController;
use App\Http\Controllers\PaieController;
use App\Http\Controllers\ParentsController;
use App\Http\Controllers\PersonnelController;
use App\Http\Controllers\PhotoAccueilController;
use App\Http\Controllers\PhotoEleveController;
use App\Http\Controllers\PieceDepenseController;
use App\Http\Controllers\PieceDossierController;
use App\Http\Controllers\PiecePersonnelController;
use App\Http\Controllers\PortailBibliothequeController;
use App\Http\Controllers\PortailController;
use App\Http\Controllers\PortailDocumentsController;
use App\Http\Controllers\PortailElearningController;
use App\Http\Controllers\PortailForumController;
use App\Http\Controllers\PortailJeuxController;
use App\Http\Controllers\PortailProfilController;
use App\Http\Controllers\ProfilController;
use App\Http\Controllers\RapportClotureController;
use App\Http\Controllers\RapportFinancierController;
use App\Http\Controllers\RecuEncaissementController;
use App\Http\Controllers\ReleveCompteController;
use App\Http\Controllers\ReleveNotesController;
use App\Http\Controllers\ResultatsController;
use App\Http\Controllers\ReunionsController;
use App\Http\Controllers\SalleReunionController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\SuiviPaiementsController;
use App\Http\Controllers\VerificationBulletinController;
use App\Http\Controllers\VerificationDocumentController;
use App\Http\Controllers\VerificationRecuController;
use App\Http\Controllers\VieScolaireController;
use App\Livewire\Accueil;
use App\Livewire\Aide;
use App\Livewire\Audit\Journal;
use App\Livewire\Bibliotheque\Bibliotheque;
use App\Livewire\Bibliotheque\Lecture;
use App\Livewire\CahierTextes\MonCahier;
use App\Livewire\CahierTextes\Suivi as SuiviCahiersTextes;
use App\Livewire\Classes\Affectations;
use App\Livewire\Classes\ListeClasses;
use App\Livewire\Classes\ListePersonnel;
use App\Livewire\Classes\Programme;
use App\Livewire\Classes\RolesDeClasse;
use App\Livewire\Communication\Annonces as AnnoncesFamilles;
use App\Livewire\Communication\Courriers as CourriersFamilles;
use App\Livewire\Communication\LectureAnnonces;
use App\Livewire\Comptes\Activation;
use App\Livewire\Comptes\ChangerMotDePasse;
use App\Livewire\Comptes\Connexion;
use App\Livewire\Comptes\DeuxFacteurs;
use App\Livewire\Comptes\Profil;
use App\Livewire\Documents\RegistreDocuments;
use App\Livewire\Elearning\CoursEtExercices;
use App\Livewire\Elearning\EditeurExercice;
use App\Livewire\Elearning\LectureCours;
use App\Livewire\Eleves\Bourses;
use App\Livewire\Eleves\BoursesEtablissement;
use App\Livewire\Eleves\FicheEleve;
use App\Livewire\Eleves\ListeEleves;
use App\Livewire\Eleves\ListeParents;
use App\Livewire\EmploisDuTemps\Grille as GrilleEmploisDuTemps;
use App\Livewire\Enseignants\Heures as HeuresEnseignants;
use App\Livewire\Evaluations\AppreciationsMatiere;
use App\Livewire\Evaluations\ConseilDeClasse;
use App\Livewire\Evaluations\Conseils;
use App\Livewire\Evaluations\ConsultationNotes;
use App\Livewire\Evaluations\Examens;
use App\Livewire\Evaluations\MaClasse;
use App\Livewire\Evaluations\MesConseils;
use App\Livewire\Evaluations\MesNotes;
use App\Livewire\Evaluations\PreparationConseil;
use App\Livewire\Evaluations\ResultatsOfficiels;
use App\Livewire\Evaluations\SaisieNotes;
use App\Livewire\Evaluations\SeanceConseil;
use App\Livewire\Evaluations\SuiviNotes;
use App\Livewire\Examens\Candidats as CandidatsExamens;
use App\Livewire\Finances\Caisse;
use App\Livewire\Finances\Depenses;
use App\Livewire\Finances\EcartsGrille;
use App\Livewire\Finances\GrillesTarifaires;
use App\Livewire\Finances\PaiementsEleves;
use App\Livewire\Finances\PlansPaiement;
use App\Livewire\Finances\Rapports;
use App\Livewire\Finances\Recettes;
use App\Livewire\Finances\TypesEtModes;
use App\Livewire\Finances\Validations;
use App\Livewire\Forum\Forum;
use App\Livewire\Gestion\FicheInventaire;
use App\Livewire\Gestion\PersonnelPaie;
use App\Livewire\Gestion\Prets;
use App\Livewire\Gestion\Stock;
use App\Livewire\Groupe\Campus;
use App\Livewire\Groupe\ChoixEtablissement;
use App\Livewire\Groupe\TableauDeBord;
use App\Livewire\Inscriptions\Import;
use App\Livewire\Inscriptions\ListeInscriptions;
use App\Livewire\Inscriptions\ListePreinscriptions;
use App\Livewire\Inscriptions\NouvelleInscription;
use App\Livewire\Inscriptions\PreinscriptionEnLigne;
use App\Livewire\Inscriptions\Reinscriptions;
use App\Livewire\Parametres\Annees;
use App\Livewire\Parametres\Apparence as ParametresApparence;
use App\Livewire\Parametres\Cloture;
use App\Livewire\Parametres\Communication;
use App\Livewire\Parametres\DoubleAuthentification as PolitiqueDoubleAuthentification;
use App\Livewire\Parametres\Elearning as ParametresElearning;
use App\Livewire\Parametres\EnteteDocuments as ParametresEntete;
use App\Livewire\Parametres\Etablissement;
use App\Livewire\Parametres\Evaluations as ParametresEvaluations;
use App\Livewire\Parametres\Finances as ParametresFinances;
use App\Livewire\Parametres\Forum as ParametresForum;
use App\Livewire\Parametres\Jeux as ParametresJeux;
use App\Livewire\Parametres\Matieres;
use App\Livewire\Parametres\Modules as ParametresModules;
use App\Livewire\Parametres\NiveauxSeries;
use App\Livewire\Parametres\PiecesDossier;
use App\Livewire\Parametres\Salles;
use App\Livewire\Parametres\Signatures as ParametresSignatures;
use App\Livewire\Parametres\VieScolaire as ParametresVieScolaire;
use App\Livewire\Rapports\Ministere as RapportsMinistere;
use App\Livewire\Socle\Calendrier as CalendrierAnnee;
use App\Livewire\Utilisateurs\DroitsRoleLivre;
use App\Livewire\Utilisateurs\EditionRole;
use App\Livewire\Utilisateurs\Invitations as UtilisateursInvitations;
use App\Livewire\Utilisateurs\ListeUtilisateurs;
use App\Livewire\Utilisateurs\Roles;
use App\Livewire\VieEtablissement\Clubs;
use App\Livewire\VieEtablissement\Coges;
use App\Livewire\VieEtablissement\FicheActivite;
use App\Livewire\VieEtablissement\FicheClub;
use App\Livewire\VieEtablissement\FicheReunion;
use App\Livewire\VieEtablissement\MesReunions;
use App\Livewire\VieEtablissement\Reunions;
use App\Livewire\VieScolaire\CarnetCorrespondance;
use App\Livewire\VieScolaire\Discipline;
use App\Livewire\VieScolaire\FaireAppel;
use App\Livewire\VieScolaire\Infirmerie as EcranInfirmerie;
use App\Livewire\VieScolaire\VueDuJour;
use Illuminate\Support\Facades\Route;

/*
| Chaque écran vérifie la permission de sa route (middleware « can ») ; les
| actions sensibles la revérifient dans le composant. La cohérence entre ces
| clés et config/talensys/permissions.php est testée (RegistrePermissionsTest).
*/

// Vérification publique d'un document par son QR (ELV-11) : sans connexion, débit limité.
Route::get('/verification/{jeton}', VerificationDocumentController::class)->name('verification')
    ->where('jeton', '[A-Za-z0-9]{32}')->middleware('throttle:30,1');
Route::get('/verification/recu/{encaissement}', VerificationRecuController::class)->name('encaissements.verification')
    ->whereNumber('encaissement')->middleware(['signed', 'throttle:30,1']);
Route::get('/verification/bulletin/{jeton}', VerificationBulletinController::class)->name('bulletins.verification')
    ->where('jeton', '[A-Za-z0-9]{32}')->middleware('throttle:30,1');

// Lien d'activation envoyé par e-mail (POR-03) : sans connexion, débit limité.
Route::livewire('/activation/{jeton}', Activation::class)->name('activation')
    ->where('jeton', '[A-Za-z0-9]{48}')->middleware('throttle:30,1');

// Préinscription en ligne (30/12/2026) : sans connexion, 404 si aucun établissement ne l'a activée, débit limité.
Route::livewire('/preinscription', PreinscriptionEnLigne::class)->name('preinscription')->middleware('throttle:30,1');

// Phase 2, module 6 : logo du campus (siège public, sinon réservé aux comptes du campus).
Route::get('/logo/{entite}', LogoController::class)->name('apparence.logo')->whereNumber('entite')->middleware('throttle:120,1');
Route::get('/logo/{entite}/icone', [LogoController::class, 'icone'])->name('apparence.icone')->whereNumber('entite')->middleware('throttle:120,1');

// Photo de fond de la page d'accueil publique (déposée par l'établissement).
Route::get('/accueil/photo', PhotoAccueilController::class)->name('accueil.photo')->middleware('throttle:120,1');

Route::middleware('guest')->group(function () {
    // La page d'accueil publique s'affiche sur « / » tant qu'on n'est pas connecté (bootstrap/app.php).
    Route::livewire('/connexion', Connexion::class)->name('connexion');
    // Une adresse par accès de la page d'accueil (décision du client du 09/12/2026) : /administration, /enseignant, /eleve, /parent.
    Route::livewire('/{espace}', Connexion::class)->whereIn('espace', array_keys(ServiceConnexion::ESPACES))->name('connexion.espace');
    // « Mot de passe oublié » par e-mail retiré le 17/12/2026 (demande du responsable, sécurité) :
    // l'administration de l'établissement remet un mot de passe temporaire (Comptes::reinitialiserMotDePasse).
});

Route::middleware('auth')->group(function () {
    Route::post('/deconnexion', DeconnexionController::class)->name('deconnexion');

    Route::middleware('compte')->group(function () {
        // Portail des parents (L7) : pages légères, hors du menu du personnel.
        Route::middleware('portail')->group(function () {
            Route::get('/portail', [PortailController::class, 'accueil'])->name('portail');
            Route::get('/portail/enfants/{eleve}', [PortailController::class, 'enfant'])->name('portail.enfant')->whereNumber('eleve');
            Route::get('/portail/enfants/{eleve}/photo', [PortailController::class, 'photo'])->name('portail.enfant.photo')->whereNumber('eleve');
            Route::get('/portail/bulletins/{bulletin}', [PortailController::class, 'bulletin'])->name('portail.bulletin')->whereNumber('bulletin');
            Route::get('/portail/recus/{encaissement}', [PortailController::class, 'recu'])->name('portail.recu')->whereNumber('encaissement');
            Route::post('/portail/enfants/{eleve}/justifications', [PortailController::class, 'justifierAbsence'])->name('portail.justifier')->whereNumber('eleve');
            // Demande du client du 07/12/2026 : pièces du dossier, clubs, pièces jointes des annonces.
            Route::post('/portail/enfants/{eleve}/pieces', [PortailController::class, 'deposerPiece'])->name('portail.pieces.deposer')->whereNumber('eleve')->middleware('throttle:20,1');
            Route::post('/portail/enfants/{eleve}/clubs/{club}', [PortailController::class, 'demanderClub'])->name('portail.clubs.demander')->whereNumber(['eleve', 'club'])->middleware('throttle:20,1');
            Route::post('/portail/clubs/demandes/{demande}/retirer', [PortailController::class, 'retirerDemandeClub'])->name('portail.clubs.retirer')->whereNumber('demande');
            // « Demander un document » (lot 4 du 24/12/2026) : le parent, ou l'élève, demande ; le secrétariat prépare.
            Route::post('/portail/enfants/{eleve}/documents', [PortailDocumentsController::class, 'demander'])->name('portail.documents.demander')->whereNumber('eleve')->middleware('throttle:20,1');
            Route::post('/portail/documents/{demande}/retirer', [PortailDocumentsController::class, 'retirer'])->name('portail.documents.retirer')->whereNumber('demande');
            Route::get('/portail/documents/{demande}/pdf', [PortailDocumentsController::class, 'telecharger'])->name('portail.documents.telecharger')->whereNumber('demande');
            Route::get('/portail/annonces/fichiers/{fichier}', [PortailController::class, 'fichierAnnonce'])->name('portail.annonces.fichier')->whereNumber('fichier');
            Route::post('/portail/apercu/quitter', [PortailController::class, 'quitterApercu'])->name('portail.quitter-apercu');
            Route::post('/portail/mots/{mot}/lu', [PortailController::class, 'accuserLecture'])->name('portail.mots.lu')->whereNumber('mot');
            Route::post('/portail/activites/{participant}/autoriser', [PortailController::class, 'autoriserActivite'])->name('portail.activites.autoriser')->whereNumber('participant');
            // Réunions en ligne (17/12/2026) : les parents convoqués rejoignent la salle depuis le portail.
            Route::get('/portail/reunions/{reunion}/salle', [SalleReunionController::class, 'salleFamille'])->whereNumber('reunion')->name('portail.reunions.salle');
            Route::post('/portail/reunions/{reunion}/salle/connexion', [SalleReunionController::class, 'connexionFamille'])->whereNumber('reunion')->name('portail.reunions.salle.connexion')->middleware('throttle:30,1');
            // « Mon profil » des familles (décision du 06/12/2026) : formulaires sans JavaScript.
            Route::get('/portail/guide', [GuideController::class, 'portail'])->name('portail.guide');
            Route::get('/portail/profil', [PortailProfilController::class, 'afficher'])->name('portail.profil');
            Route::post('/portail/profil/photo', [PortailProfilController::class, 'changerPhoto'])->name('portail.profil.photo')->middleware('throttle:20,1');
            Route::post('/portail/profil/photo/retirer', [PortailProfilController::class, 'retirerPhoto'])->name('portail.profil.photo.retirer');
            Route::post('/portail/profil/coordonnees', [PortailProfilController::class, 'changerCoordonnees'])->name('portail.profil.coordonnees')->middleware('throttle:10,1');
            // Bibliothèque (décision du 06/12/2026) : ce qui est publié pour tous et pour la classe des enfants.
            Route::get('/portail/bibliotheque', [PortailBibliothequeController::class, 'index'])->name('portail.bibliotheque');
            Route::get('/portail/bibliotheque/{ressource}/lire', [PortailBibliothequeController::class, 'lire'])->name('portail.bibliotheque.lire')->whereNumber('ressource');
            Route::get('/portail/bibliotheque/{ressource}/fichier', [PortailBibliothequeController::class, 'fichier'])->name('portail.bibliotheque.fichier')->whereNumber('ressource');
            // E-learning (demande du 17/12/2026) : cours en ligne et exercices de la classe de l'enfant.
            Route::get('/portail/enfants/{eleve}/cours-en-ligne/{cours}', [PortailElearningController::class, 'cours'])->name('portail.elearning.cours')->whereNumber(['eleve', 'cours']);
            Route::get('/portail/enfants/{eleve}/cours-en-ligne/{cours}/fichiers/{support}', [PortailElearningController::class, 'fichier'])->name('portail.elearning.fichier')->whereNumber(['eleve', 'cours', 'support']);
            Route::get('/portail/enfants/{eleve}/exercices/{exercice}/images/{question}', [PortailElearningController::class, 'image'])->name('portail.elearning.image')->whereNumber(['eleve', 'exercice', 'question']);
            Route::get('/portail/enfants/{eleve}/exercices/{exercice}/copie/{fichier}', [PortailElearningController::class, 'rendu'])->name('portail.elearning.rendu')->whereNumber(['eleve', 'exercice', 'fichier']);
            Route::get('/portail/enfants/{eleve}/exercices/{exercice}', [PortailElearningController::class, 'exercice'])->name('portail.elearning.exercice')->whereNumber(['eleve', 'exercice']);
            Route::post('/portail/enfants/{eleve}/exercices/{exercice}', [PortailElearningController::class, 'repondre'])->name('portail.elearning.repondre')->whereNumber(['eleve', 'exercice'])->middleware('throttle:20,1');
            // Forum (demande du 18/12/2026) : les groupes de l'élève, depuis son propre compte (jamais les parents).
            Route::get('/portail/forum', [PortailForumController::class, 'index'])->name('portail.forum');
            Route::post('/portail/forum/charte', [PortailForumController::class, 'accepterCharte'])->name('portail.forum.charte')->middleware('throttle:20,1');
            Route::get('/portail/forum/pieces/{piece}', [PortailForumController::class, 'piece'])->name('portail.forum.piece')->whereNumber('piece');
            Route::get('/portail/forum/{groupe}', [PortailForumController::class, 'groupe'])->name('portail.forum.groupe')->whereNumber('groupe');
            Route::get('/portail/forum/{groupe}/fil', [PortailForumController::class, 'fil'])->name('portail.forum.fil')->whereNumber('groupe');
            Route::get('/portail/forum/{groupe}/questions', [PortailForumController::class, 'questions'])->name('portail.forum.questions')->whereNumber('groupe');
            Route::get('/portail/forum/{groupe}/questions/{question}', [PortailForumController::class, 'question'])->name('portail.forum.question')->whereNumber(['groupe', 'question']);
            Route::post('/portail/forum/{groupe}/questions/{question}/resolue', [PortailForumController::class, 'resoudre'])->name('portail.forum.resoudre')->whereNumber(['groupe', 'question'])->middleware('throttle:20,1');
            Route::get('/portail/forum/{groupe}/recherche', [PortailForumController::class, 'recherche'])->name('portail.forum.recherche')->whereNumber('groupe')->middleware('throttle:30,1');
            Route::get('/portail/forum/{groupe}/membres', [PortailForumController::class, 'membres'])->name('portail.forum.membres')->whereNumber('groupe')->middleware('throttle:30,1');
            Route::post('/portail/forum/{groupe}/messages', [PortailForumController::class, 'envoyer'])->name('portail.forum.envoyer')->whereNumber('groupe')->middleware('throttle:30,1');
            Route::post('/portail/forum/messages/{message}/signaler', [PortailForumController::class, 'signaler'])->name('portail.forum.signaler')->whereNumber('message')->middleware('throttle:20,1');
            // Jeux éducatifs (demande du 25/12/2026) : l'élève, depuis son propre compte, joue et garde ses records.
            Route::get('/portail/jeux', [PortailJeuxController::class, 'index'])->name('portail.jeux');
            Route::get('/portail/jeux/{jeu}', [PortailJeuxController::class, 'jouer'])->name('portail.jeux.jouer')->where('jeu', '[a-z-]+');
            Route::post('/portail/jeux/{jeu}/parties', [PortailJeuxController::class, 'enregistrer'])->name('portail.jeux.partie')->where('jeu', '[a-z-]+')->middleware('throttle:30,1');
            // Lot 2 : parties entre camarades de classe (awalé, dames, échecs). La page du défi demande les
            // coups de l'adversaire toutes les 4 secondes (etat).
            Route::post('/portail/jeux/defis', [PortailJeuxController::class, 'proposerDefi'])->name('portail.jeux.defis.proposer')->middleware('throttle:20,1');
            Route::get('/portail/jeux/defis/{defi}', [PortailJeuxController::class, 'defi'])->name('portail.jeux.defi')->whereNumber('defi');
            Route::get('/portail/jeux/defis/{defi}/etat', [PortailJeuxController::class, 'etatDefi'])->name('portail.jeux.defi.etat')->whereNumber('defi')->middleware('throttle:120,1');
            Route::post('/portail/jeux/defis/{defi}/coups', [PortailJeuxController::class, 'jouerDefi'])->name('portail.jeux.defi.coups')->whereNumber('defi')->middleware('throttle:60,1');
            Route::post('/portail/jeux/defis/{defi}/accepter', [PortailJeuxController::class, 'accepterDefi'])->name('portail.jeux.defi.accepter')->whereNumber('defi');
            Route::post('/portail/jeux/defis/{defi}/refuser', [PortailJeuxController::class, 'refuserDefi'])->name('portail.jeux.defi.refuser')->whereNumber('defi');
            Route::post('/portail/jeux/defis/{defi}/annuler', [PortailJeuxController::class, 'annulerDefi'])->name('portail.jeux.defi.annuler')->whereNumber('defi');
            Route::post('/portail/jeux/defis/{defi}/abandonner', [PortailJeuxController::class, 'abandonnerDefi'])->name('portail.jeux.defi.abandonner')->whereNumber('defi');
        });

        Route::livewire('/mot-de-passe', ChangerMotDePasse::class)->name('mot-de-passe');
        Route::livewire('/securite/deux-facteurs', DeuxFacteurs::class)->name('securite.deux-facteurs');
        // Photo de profil : servie à son seul titulaire (et au super administrateur), dans tous les espaces.
        // Audit de sécurité S-08 : pas avant la double authentification (les familles, sans elle, passent).
        Route::get('/profil/photo/{utilisateur}', [ProfilController::class, 'photo'])->name('profil.photo')->whereNumber('utilisateur')->middleware('deuxfacteurs');

        Route::middleware(['deuxfacteurs', 'entite', 'inactivite', 'module'])->group(function () {
            Route::post('/entite', ChoisirEntiteController::class)->name('entite.choisir');

            Route::livewire('/', Accueil::class)->name('accueil');
            // §8 : aide dans l'application, guide court du rôle (tout compte connecté).
            Route::livewire('/aide', Aide::class)->name('aide');
            // Guide d'utilisation illustré (PDF), ouvert depuis l'aide.
            Route::get('/aide/guide/{guide}', [GuideController::class, 'personnel'])->name('aide.guide')->whereIn('guide', array_keys(GuideController::FICHIERS));
            // « Mon profil » du personnel (décision du 06/12/2026) : photo et coordonnées, sur soi seulement.
            Route::livewire('/profil', Profil::class)->name('profil');
            // Bibliothèque (décision du 06/12/2026) : ouverte à tout le personnel ; gestion et publication selon les droits.
            Route::livewire('/bibliotheque', Bibliotheque::class)->name('bibliotheque');
            Route::livewire('/bibliotheque/{ressource}/lire', Lecture::class)->name('bibliotheque.lire')->whereNumber('ressource');
            Route::get('/bibliotheque/{ressource}/fichier', [BibliothequeController::class, 'fichier'])->name('bibliotheque.fichier')->whereNumber('ressource');
            // E-learning (demande du 17/12/2026) : l'enseignant publie (elearning.publier), le censeur et le directeur
            // suivent (elearning.suivre) ; chaque écran vérifie l'un ou l'autre droit.
            Route::livewire('/cours-en-ligne', CoursEtExercices::class)->name('elearning');
            Route::livewire('/cours-en-ligne/exercices/nouveau', EditeurExercice::class)->name('elearning.exercice.nouveau');
            Route::livewire('/cours-en-ligne/exercices/{exercice}', EditeurExercice::class)->name('elearning.exercice')->whereNumber('exercice');
            Route::livewire('/cours-en-ligne/cours/{cours}', LectureCours::class)->name('elearning.cours')->whereNumber('cours');
            Route::get('/cours-en-ligne/cours/{cours}/fichiers/{support}', [ElearningController::class, 'fichier'])->name('elearning.cours.fichier')->whereNumber(['cours', 'support']);
            Route::get('/cours-en-ligne/exercices/{exercice}/images/{question}', [ElearningController::class, 'image'])->name('elearning.question.image')->whereNumber(['exercice', 'question']);
            Route::get('/cours-en-ligne/exercices/{exercice}/copies/{fichier}', [ElearningController::class, 'copie'])->name('elearning.copie.fichier')->whereNumber(['exercice', 'fichier']);
            // Forum (demande du 18/12/2026) : groupes du personnel ; l'écran vérifie que le compte en fait partie.
            Route::livewire('/forum', Forum::class)->name('forum');
            Route::get('/forum/pieces/{piece}', [ForumController::class, 'piece'])->name('forum.piece')->whereNumber('piece');

            Route::livewire('/parametres', Etablissement::class)->name('parametres')->middleware('can:parametres.voir');
            Route::livewire('/parametres/securite', PolitiqueDoubleAuthentification::class)->name('parametres.securite')->middleware('can:securite.parametrer');
            Route::get('/parametres/entites/{entite}/{quoi}', ImageEntiteController::class)->name('entites.image')->whereNumber('entite')->middleware('can:parametres.voir');
            Route::livewire('/parametres/annees', Annees::class)->name('parametres.annees')->middleware('can:parametres.voir');
            Route::livewire('/parametres/annees/{annee}/cloture', Cloture::class)->name('parametres.cloture')->whereNumber('annee')->middleware('can:annees.cloturer');
            Route::get('/parametres/rapports-cloture/{rapport}', [RapportClotureController::class, 'telecharger'])->name('parametres.rapport-cloture')->whereNumber('rapport')->middleware('can:parametres.voir');
            Route::livewire('/parametres/niveaux', NiveauxSeries::class)->name('parametres.niveaux')->middleware('can:parametres.voir');
            Route::livewire('/parametres/matieres', Matieres::class)->name('parametres.matieres')->middleware('can:parametres.voir');
            Route::livewire('/parametres/salles', Salles::class)->name('parametres.salles')->middleware('can:parametres.voir');
            Route::livewire('/parametres/pieces', PiecesDossier::class)->name('parametres.pieces')->middleware('can:parametres.voir');
            Route::livewire('/parametres/communication', Communication::class)->name('parametres.communication')->middleware('can:communication.voir');
            Route::livewire('/parametres/apparence', ParametresApparence::class)->name('parametres.apparence')->middleware('can:apparence.modifier');
            Route::livewire('/parametres/entete', ParametresEntete::class)->name('parametres.entete')->middleware('can:etablissement.entete');
            Route::livewire('/parametres/signatures', ParametresSignatures::class)->name('parametres.signatures')->middleware('can:signatures.voir');
            Route::get('/parametres/signatures/{signature}/image', ImageSignatureController::class)->name('parametres.signatures.image')->whereNumber('signature')->middleware('can:signatures.voir');
            Route::livewire('/parametres/modules', ParametresModules::class)->name('parametres.modules')->middleware('can:modules.gerer');
            Route::livewire('/parametres/elearning', ParametresElearning::class)->name('parametres.elearning')->middleware('can:modules.gerer');
            Route::livewire('/parametres/forum', ParametresForum::class)->name('parametres.forum')->middleware('can:modules.gerer');
            Route::livewire('/parametres/jeux', ParametresJeux::class)->name('parametres.jeux')->middleware('can:jeux.suivre');
            Route::livewire('/parametres/finances', ParametresFinances::class)->name('parametres.finances')->middleware('can:finances.parametrer');
            Route::livewire('/parametres/evaluations', ParametresEvaluations::class)->name('parametres.evaluations')->middleware('can:evaluations.parametrer');
            Route::livewire('/parametres/vie-scolaire', ParametresVieScolaire::class)->name('parametres.vie-scolaire')->middleware('can:vie-scolaire.parametrer');

            Route::livewire('/eleves', ListeEleves::class)->name('eleves')->middleware('can:eleves.voir');
            Route::get('/eleves/excel', [ElevesController::class, 'excel'])->name('eleves.excel')->middleware(['can:eleves.exporter', 'journal-export']);
            Route::get('/eleves/pdf', [ElevesController::class, 'pdf'])->name('eleves.pdf')->middleware(['can:eleves.exporter', 'journal-export']);
            // Phase 2, module 5 : tableau de bord consolidé du groupe.
            Route::livewire('/groupe', TableauDeBord::class)->name('groupe')->middleware('can:groupe.voir');
            // Choix du campus du super administrateur (décision du client du 09/12/2026).
            // Réservée au super administrateur (contrôle dans l'écran : aucun rôle métier ne l'ouvre).
            Route::livewire('/campus', Campus::class)->name('campus');
            // Choix de l'établissement des autres comptes à plusieurs établissements (demande du 17/12/2026) :
            // ouvert à tout compte connecté, il ne montre que les établissements du compte.
            Route::livewire('/choisir-etablissement', ChoixEtablissement::class)->name('etablissement.choix');
            Route::get('/groupe/excel', [GroupeController::class, 'excel'])->name('groupe.excel')->middleware(['can:groupe.exporter', 'journal-export']);
            Route::livewire('/parents', ListeParents::class)->name('parents')->middleware('can:parents.voir');
            Route::get('/parents/excel', [ParentsController::class, 'excel'])->name('parents.excel')->middleware(['can:parents.exporter', 'journal-export']);
            Route::get('/parents/pdf', [ParentsController::class, 'pdf'])->name('parents.pdf')->middleware(['can:parents.exporter', 'journal-export']);
            Route::livewire('/bourses', Bourses::class)->name('bourses')->middleware('can:bourses.voir');
            // Bourses que l'établissement accorde (demande du 25/12/2026) : la direction les crée, les autres les consultent.
            Route::livewire('/bourses/etablissement', BoursesEtablissement::class)->name('bourses.etablissement')->middleware('can:bourses.voir');
            Route::get('/bourses/export', [BoursesController::class, 'exporter'])->name('bourses.export')->middleware(['can:bourses.exporter', 'journal-export']);
            Route::livewire('/coges', Coges::class)->name('coges')->middleware('can:coges.voir');
            Route::livewire('/stock', Stock::class)->name('stock')->middleware('can:stock.voir');
            Route::livewire('/stock/inventaires/{inventaire}', FicheInventaire::class)->whereNumber('inventaire')->name('stock.inventaire')->middleware('can:stock.voir');
            // GES-04 : prêts (magasinier : tous ; enseignant : les siens, droits vérifiés à l'écran).
            Route::livewire('/prets', Prets::class)->name('prets');
            Route::get('/stock/export', [StockController::class, 'export'])->name('stock.export')->middleware(['can:stock.exporter', 'journal-export']);
            Route::get('/stock/mouvements/{mouvement}/piece', [StockController::class, 'piece'])->whereNumber('mouvement')->name('stock.piece')->middleware('can:stock.voir');
            // GES-06, GES-07 : contrats et paie (RG-GES-06 : comptable et directeur).
            Route::get('/personnel/pieces/{piece}', PiecePersonnelController::class)->whereNumber('piece')->name('personnel.piece')->middleware('can:personnel.dossier');
            Route::livewire('/personnel-paie', PersonnelPaie::class)->name('personnel-paie')->middleware('can:contrats.voir');
            // 30/12/2026 : une page par sujet, le même écran n'y montre que ses onglets (PersonnelPaie::PAGES).
            Route::livewire('/personnel-paie/grades', PersonnelPaie::class)->name('personnel-paie.grades')->middleware('can:contrats.voir');
            Route::livewire('/personnel-paie/conges', PersonnelPaie::class)->name('personnel-paie.conges')->middleware('can:contrats.voir');
            Route::livewire('/personnel-paie/salaires', PersonnelPaie::class)->name('personnel-paie.salaires')->middleware('can:contrats.voir');
            Route::get('/personnel-paie/cnps.xlsx', [PaieController::class, 'cnpsExcel'])->name('personnel-paie.cnps.excel')->middleware(['can:contrats.exporter', 'journal-export']);
            Route::get('/personnel-paie/cnps.pdf', [PaieController::class, 'cnpsPdf'])->name('personnel-paie.cnps.pdf')->middleware(['can:contrats.exporter', 'journal-export']);
            Route::get('/personnel-paie/contrats/{contrat}/piece', [PaieController::class, 'piece'])->whereNumber('contrat')->name('personnel-paie.piece')->middleware('can:contrats.voir');
            Route::get('/personnel-paie/contrats/{contrat}/contrat.pdf', [PaieController::class, 'contrat'])->whereNumber('contrat')->name('personnel-paie.contrat')->middleware('can:contrats.voir');
            Route::get('/personnel-paie/livre/{mois}.xlsx', [PaieController::class, 'livreExcel'])->where('mois', '\d{4}-\d{2}')->name('personnel-paie.livre.excel')->middleware(['can:paie.exporter', 'journal-export']);
            Route::get('/personnel-paie/livre/{mois}/{etat}.pdf', [PaieController::class, 'livrePdf'])->where(['mois' => '\d{4}-\d{2}', 'etat' => 'livre|cnps|impot'])->name('personnel-paie.livre.pdf')->middleware(['can:paie.exporter', 'journal-export']);
            Route::get('/personnel-paie/fiches/{fiche}/pdf', [PaieController::class, 'fiche'])->whereNumber('fiche')->name('personnel-paie.fiche')->middleware('can:paie.voir');
            Route::livewire('/reunions', Reunions::class)->name('reunions')->middleware('can:reunions.voir');
            Route::livewire('/clubs', Clubs::class)->name('clubs')->middleware('can:clubs.voir');
            Route::livewire('/clubs/{club}', FicheClub::class)->whereNumber('club')->name('clubs.fiche')->middleware('can:clubs.voir');
            Route::livewire('/activites/{activite}', FicheActivite::class)->whereNumber('activite')->name('activites.fiche')->middleware('can:clubs.voir');
            Route::livewire('/reunions/{reunion}', FicheReunion::class)->whereNumber('reunion')->name('reunions.fiche')->middleware('can:reunions.voir');
            Route::get('/reunions/{reunion}/proces-verbal', [ReunionsController::class, 'procesVerbal'])->whereNumber('reunion')->name('reunions.pv')->middleware('can:reunions.voir');
            // Réunions en ligne (17/12/2026) : chacun rejoint depuis son espace ; qui entre, et quand :
            // ReunionsEnLigne (organisateurs, personnel convoqué). Module « Réunions » (modules.php, routes).
            Route::livewire('/mes-reunions', MesReunions::class)->name('mes-reunions');
            Route::get('/reunions/{reunion}/salle', [SalleReunionController::class, 'salle'])->whereNumber('reunion')->name('reunions.salle');
            Route::post('/reunions/{reunion}/salle/connexion', [SalleReunionController::class, 'connexion'])->whereNumber('reunion')->name('reunions.salle.connexion')->middleware('throttle:30,1');
            Route::get('/coges/rapport/{annee}', [CogesController::class, 'rapport'])->whereNumber('annee')->name('coges.rapport')->middleware('can:coges.voir');
            Route::get('/coges/operations/{operation}/recu', [CogesController::class, 'recu'])->whereNumber('operation')->name('coges.recu')->middleware('can:coges.voir');
            Route::get('/coges/operations/{operation}/piece', [CogesController::class, 'piece'])->whereNumber('operation')->name('coges.piece')->middleware('can:coges.voir');
            Route::livewire('/emplois-du-temps', GrilleEmploisDuTemps::class)->name('emplois-du-temps');
            Route::get('/emplois-du-temps/{emploi}/{vue}/{id}', [EmploiDuTempsController::class, 'pdf'])->name('emplois-du-temps.pdf')
                ->whereNumber(['emploi', 'id'])->whereIn('vue', ['classe', 'enseignant', 'salle']);
            Route::livewire('/cahier-textes', MonCahier::class)->name('cahier-textes')->middleware('can:cahier-textes.remplir');
            Route::livewire('/cahiers-textes', SuiviCahiersTextes::class)->name('cahiers-textes')->middleware('can:cahier-textes.voir');
            // Cahier imprimé au modèle papier : l'enseignant le sien, le censeur et la direction celui de tout enseignant.
            Route::get('/cahier-textes/imprimer/{matiere}/{periode}', [CahierTextesController::class, 'mien'])->name('cahier-textes.pdf')
                ->whereNumber('matiere')->where('periode', '[0-9]+|annee')->middleware('can:cahier-textes.remplir');
            Route::get('/cahiers-textes/imprimer/{personnel}/{matiere}/{periode}', [CahierTextesController::class, 'enseignant'])->name('cahiers-textes.pdf')
                ->whereNumber(['personnel', 'matiere'])->where('periode', '[0-9]+|annee')->middleware('can:cahier-textes.voir');
            Route::livewire('/heures-enseignants', HeuresEnseignants::class)->name('heures-enseignants');
            Route::get('/heures-enseignants/export', [HeuresEnseignantsController::class, 'exporter'])->name('heures-enseignants.export')->middleware(['can:heures.exporter', 'journal-export']);
            Route::get('/portail/apercu/{tuteur}', [PortailController::class, 'apercu'])->name('portail.apercu')->whereNumber('tuteur');
            Route::livewire('/eleves/{eleve}', FicheEleve::class)->name('eleves.fiche')->whereNumber('eleve')->middleware('can:eleves.voir');
            Route::get('/eleves/{eleve}/donnees-personnelles', DonneesPersonnellesController::class)->name('eleves.donnees-personnelles')->whereNumber('eleve')->middleware('can:eleves.donnees_personnelles');
            // Photo officielle : eleves.voir, ou enseignant de la classe (appel) : contrôlé par PhotosEleves.
            Route::get('/eleves/{eleve}/photo', PhotoEleveController::class)->name('eleves.photo')->whereNumber('eleve');
            // Pièces du dossier : envoyée depuis le portail (avant vérification), ou scan d'une pièce reçue.
            Route::get('/eleves/pieces-envoyees/{depot}', [PieceDossierController::class, 'envoyee'])->name('eleves.piece-envoyee')->whereNumber('depot')->middleware('can:inscriptions.modifier');
            Route::get('/eleves/pieces/{piece}', [PieceDossierController::class, 'recue'])->name('eleves.piece-recue')->whereNumber('piece')->middleware('can:inscriptions.modifier');
            Route::get('/classes/{classe}/liste/{modele}', [ListeClasseController::class, 'pdf'])->name('classes.liste')->whereNumber('classe')->middleware('can:eleves.voir');
            Route::get('/classes/{classe}/export', [ListeClasseController::class, 'excel'])->name('classes.export')->whereNumber('classe')->middleware(['can:eleves.exporter', 'journal-export']);

            Route::livewire('/inscriptions', ListeInscriptions::class)->name('inscriptions')->middleware('can:inscriptions.creer');
            Route::get('/inscriptions/excel', [InscriptionsController::class, 'excel'])->name('inscriptions.excel')->middleware(['can:inscriptions.creer', 'can:eleves.exporter', 'journal-export']);
            Route::get('/inscriptions/pdf', [InscriptionsController::class, 'pdf'])->name('inscriptions.pdf')->middleware(['can:inscriptions.creer', 'can:eleves.exporter', 'journal-export']);
            Route::livewire('/inscriptions/nouvelle', NouvelleInscription::class)->name('inscriptions.nouvelle')->middleware('can:inscriptions.creer');
            Route::livewire('/inscriptions/preinscriptions', ListePreinscriptions::class)->name('inscriptions.preinscriptions')->middleware('can:preinscriptions.voir');
            Route::livewire('/inscriptions/reinscriptions', Reinscriptions::class)->name('inscriptions.reinscriptions')->middleware('can:inscriptions.creer');
            Route::livewire('/inscriptions/import', Import::class)->name('inscriptions.import')->middleware('can:inscriptions.creer');
            Route::get('/inscriptions/import/modele', ModeleImportController::class)->name('inscriptions.import.modele')->middleware('can:inscriptions.creer');

            Route::livewire('/documents', RegistreDocuments::class)->name('documents')->middleware('can:documents.delivrer');

            Route::livewire('/frais', GrillesTarifaires::class)->name('frais')->middleware('can:tarifs.modifier');
            Route::livewire('/frais/plans', PlansPaiement::class)->name('frais.plans')->middleware('can:tarifs.modifier');
            Route::livewire('/frais/ecarts', EcartsGrille::class)->name('frais.ecarts')->middleware('can:obligations.modifier');
            Route::livewire('/frais/types', TypesEtModes::class)->name('frais.types')->middleware('can:tarifs.modifier');
            Route::livewire('/validations', Validations::class)->name('validations')->middleware('can:validations.voir');

            Route::livewire('/notes', MesNotes::class)->name('notes')->middleware('can:notes.saisir');
            Route::livewire('/notes/evaluations/{evaluation}', SaisieNotes::class)->name('notes.saisie')->whereNumber('evaluation')->middleware('can:notes.saisir');
            Route::livewire('/suivi-notes', SuiviNotes::class)->name('suivi-notes')->middleware('can:notes.suivre');
            // S2-01 : consultation en lecture seule (direction, censeur), pour trancher les litiges.
            Route::livewire('/consulter-notes', ConsultationNotes::class)->name('notes.consulter')->middleware('can:notes.consulter');
            // Liste des notes d'une matière pour la classe affichée : droit à part (notes.exporter), inscrit au journal.
            Route::get('/consulter-notes/{classe}/{matiere}/{periode}/pdf', [ReleveNotesController::class, 'exporterPdf'])->name('notes.export.pdf')
                ->whereNumber(['classe', 'matiere', 'periode'])->middleware(['can:notes.consulter', 'can:notes.exporter', 'journal-export']);
            Route::get('/consulter-notes/{classe}/{matiere}/{periode}/excel', [ReleveNotesController::class, 'exporterExcel'])->name('notes.export.excel')
                ->whereNumber(['classe', 'matiere', 'periode'])->middleware(['can:notes.consulter', 'can:notes.exporter', 'journal-export']);
            Route::livewire('/suivi-notes/evaluations/{evaluation}', SaisieNotes::class)->name('suivi-notes.correction')->whereNumber('evaluation')->middleware('can:notes.corriger');
            // Listes de la classe (alphabétique, appel, notes vierge) : l'enseignant affecté, depuis « Notes ».
            Route::get('/notes/listes/{classe}/{modele}', [ListeClasseController::class, 'pdf'])->name('notes.liste')
                ->whereNumber('classe')->middleware('can:notes.saisir');
            // Relevé de notes d'une matière (PDF) : par l'enseignant de la matière, ou depuis le suivi du censeur.
            Route::get('/notes/releve/{classe}/{matiere}/{periode}', ReleveNotesController::class)->name('notes.releve')
                ->whereNumber(['classe', 'matiere', 'periode'])->middleware('can:notes.saisir');
            Route::get('/suivi-notes/releve/{classe}/{matiere}/{periode}', ReleveNotesController::class)->name('suivi-notes.releve')
                ->whereNumber(['classe', 'matiere', 'periode'])->middleware('can:notes.suivre');
            Route::livewire('/notes/appreciations/{classe}/{matiere}/{periode}', AppreciationsMatiere::class)->name('notes.appreciations')
                ->whereNumber(['classe', 'matiere', 'periode'])->middleware('can:notes.saisir');
            // Conseil de classe et bulletins (L4-b).
            Route::livewire('/conseils', Conseils::class)->name('conseils');
            Route::livewire('/conseils/{periode}/{classe}', ConseilDeClasse::class)->name('conseils.classe')
                ->whereNumber(['periode', 'classe'])->middleware('can:conseils.gerer');
            Route::livewire('/conseils/{conseil}/preparation', PreparationConseil::class)->name('conseils.preparation')->whereNumber('conseil');
            Route::livewire('/conseils/{conseil}/seance', SeanceConseil::class)->name('conseils.seance')->whereNumber('conseil');
            Route::livewire('/mes-conseils', MesConseils::class)->name('mes-conseils')->middleware('can:conseils.contribuer');
            // Droits vérifiés par le contrôleur : direction, secrétariat, secrétaire de séance.
            Route::get('/conseils/{conseil}/proces-verbal', [BulletinsController::class, 'procesVerbal'])->name('conseils.pv')->whereNumber('conseil');
            Route::get('/conseils/{conseil}/proces-verbal/excel', [BulletinsController::class, 'procesVerbalExcel'])->name('conseils.pv.excel')
                ->whereNumber('conseil')->middleware(['can:conseils.exporter', 'journal-export']);
            Route::get('/conseils/proces-verbaux/{periode}', [BulletinsController::class, 'procesVerbauxPeriode'])->name('conseils.pv.periode')->whereNumber('periode');
            Route::get('/conseils/{conseil}/fiches/{inscription?}', [BulletinsController::class, 'fichesDecision'])->name('conseils.fiches')
                ->whereNumber(['conseil', 'inscription']);
            Route::get('/bulletins/conseils/{conseil}', [BulletinsController::class, 'classe'])->name('bulletins.classe')
                ->whereNumber('conseil')->middleware('can:bulletins.imprimer');
            Route::get('/bulletins/{bulletin}', [BulletinsController::class, 'eleve'])->name('bulletins.pdf')
                ->whereNumber('bulletin')->middleware('can:bulletins.imprimer');
            // Vie scolaire (L5).
            Route::livewire('/appel', FaireAppel::class)->name('appel')->middleware('can:appels.faire');
            Route::livewire('/appel/rattrapage', FaireAppel::class)->name('appel.rattrapage')->middleware('can:appels.rattraper');
            Route::livewire('/vie-scolaire', VueDuJour::class)->name('vie-scolaire')->middleware('can:absences.voir');
            Route::livewire('/infirmerie', EcranInfirmerie::class)->name('infirmerie')->middleware('can:infirmerie.voir');
            Route::livewire('/eleves/{eleve}/carnet', CarnetCorrespondance::class)->name('eleves.carnet')->whereNumber('eleve')->middleware('can:mots-parents.creer');
            Route::get('/eleves/{eleve}/carnet/{mot}/imprimer', [MotParentController::class, 'imprimer'])
                ->name('eleves.carnet.imprimer')->whereNumber(['eleve', 'mot'])->middleware('can:mots-parents.creer');
            Route::get('/vie-scolaire/billets/{absence}', [VieScolaireController::class, 'billet'])->name('vie-scolaire.billet')
                ->whereNumber('absence')->middleware('can:absences.gerer');
            Route::get('/vie-scolaire/justificatifs/{absence}', [VieScolaireController::class, 'justificatif'])->name('vie-scolaire.justificatif')
                ->whereNumber('absence')->middleware('can:absences.voir');
            Route::get('/vie-scolaire/demandes-justification/{demande}/piece', [VieScolaireController::class, 'pieceDemande'])->name('vie-scolaire.demande-justificatif')
                ->whereNumber('demande')->middleware('can:absences.voir');
            // Discipline (L5-b) : la vie scolaire y consulte, l'enseignant y propose (droits vérifiés à l'écran).
            Route::livewire('/discipline', Discipline::class)->name('discipline');
            // Annonces aux familles (L7, POR-04).
            Route::livewire('/annonces', AnnoncesFamilles::class)->name('annonces')->middleware('can:annonces.publier');
            Route::get('/annonces/fichiers/{fichier}', FichierAnnonceController::class)->name('annonces.fichier')->whereNumber('fichier')->middleware('can:annonces.publier');
            // Annonces lues par les enseignants, depuis leur menu (demande du client du 14/12/2026).
            Route::livewire('/annonces/lecture', LectureAnnonces::class)->name('annonces.lecture')->middleware('can:annonces.voir');
            Route::get('/annonces/lecture/fichiers/{fichier}', [FichierAnnonceController::class, 'lire'])->name('annonces.lecture.fichier')->whereNumber('fichier')->middleware('can:annonces.voir');
            // Calendrier de l'année (SOC-15).
            Route::livewire('/calendrier', CalendrierAnnee::class)->name('calendrier')->middleware('can:calendrier.voir');
            // SOC-07, POR-02 : comptes du portail (parents en masse, élèves par classe).
            Route::livewire('/courriers', CourriersFamilles::class)->name('courriers')->middleware('can:courriers.imprimer');
            Route::get('/discipline/sanctions/{sanction}/courrier', [DisciplineController::class, 'courrier'])->name('discipline.courrier')
                ->whereNumber('sanction')->middleware('can:sanctions.voir');
            Route::get('/discipline/conseils/{conseil}/convocation', [DisciplineController::class, 'convocation'])->name('discipline.convocation')
                ->whereNumber('conseil')->middleware('can:sanctions.voir');
            Route::get('/discipline/conseils/{conseil}/proces-verbal', [DisciplineController::class, 'procesVerbal'])->name('discipline.proces-verbal')
                ->whereNumber('conseil')->middleware('can:sanctions.voir');
            // Fin d'année et résultats officiels (L4-c).
            Route::livewire('/conseils/examens', Examens::class)->name('conseils.examens')->middleware('can:conseils.gerer');
            Route::livewire('/examens/candidats', CandidatsExamens::class)->name('examens.candidats')->middleware('can:eleves.exporter');
            Route::livewire('/ma-classe', MaClasse::class)->name('ma-classe')->middleware('can:conseils.apprecier');
            Route::livewire('/resultats', ResultatsOfficiels::class)->name('resultats')->middleware('can:resultats.voir');
            // {periode} : identifiant de la période, ou « annee » pour les résultats annuels ; niveau en paramètre facultatif.
            Route::get('/resultats/tableau-honneur/{periode}', [ResultatsController::class, 'tableauHonneur'])->name('resultats.tableau-honneur')
                ->where('periode', '[0-9]+|annee')->middleware('can:resultats.voir');
            Route::get('/resultats/palmares/{periode}', [ResultatsController::class, 'palmares'])->name('resultats.palmares')
                ->where('periode', '[0-9]+|annee')->middleware('can:resultats.voir');
            // PV de notes d'une classe (28/12/2026) : droit à part (resultats.exporter), inscrit au journal.
            foreach (['pdf', 'excel'] as $format) {
                Route::get('/resultats/pv-notes/{classe}/{periode}/'.$format, [ResultatsController::class, 'pvNotes'])->name('resultats.pv.'.$format)
                    ->whereNumber('classe')->where('periode', '[0-9]+|annee')->defaults('format', $format)->middleware(['can:resultats.exporter', 'journal-export']);
            }
            Route::livewire('/caisse', Caisse::class)->name('caisse')->middleware('can:caisse.gerer');
            // Paiements des élèves (31/12/2026) : échéanciers, retards à relancer et dettes des années passées sur une page.
            Route::livewire('/impayes', PaiementsEleves::class)->name('impayes')->middleware('can:impayes.voir');
            foreach (['excel', 'pdf'] as $format) {
                Route::get('/echeanciers/'.$format, [SuiviPaiementsController::class, 'echeanciers'])->name('echeanciers.'.$format)
                    ->defaults('format', $format)->middleware(['can:impayes.voir', 'can:exports.finances', 'journal-export']);
                Route::get('/arrieres/'.$format, [SuiviPaiementsController::class, 'arrieres'])->name('arrieres.'.$format)
                    ->defaults('format', $format)->middleware(['can:impayes.voir', 'can:exports.finances', 'journal-export']);
            }
            Route::livewire('/depenses', Depenses::class)->name('depenses')->middleware('can:depenses.voir');
            Route::livewire('/recettes', Recettes::class)->name('recettes')->middleware('can:recettes.voir');
            Route::livewire('/rapports', Rapports::class)->name('rapports')->middleware('can:rapports.finances');
            Route::livewire('/rapports/ministere', RapportsMinistere::class)->name('rapports.ministere')->middleware('can:rapports.ministere');
            Route::get('/rapports/imprimer', [RapportFinancierController::class, 'imprimer'])->name('rapports.imprimer')->middleware('can:rapports.finances');
            Route::get('/rapports/export', [RapportFinancierController::class, 'exporter'])->name('rapports.export')->middleware(['can:exports.finances', 'journal-export']);
            Route::get('/inscriptions/{inscription}/releve', ReleveCompteController::class)->name('finances.releve')->whereNumber('inscription')->middleware('can:finances.voir');
            Route::get('/depenses/{depense}/piece', PieceDepenseController::class)->name('depenses.piece')
                ->whereNumber('depense')->middleware('can:depenses.voir');
            Route::get('/encaissements/{encaissement}/recu', RecuEncaissementController::class)->name('encaissements.recu')
                ->whereNumber('encaissement')->middleware('can:finances.voir');
            Route::get('/documents/{document}', DocumentEleveController::class)->name('documents.pdf')->whereNumber('document')->middleware('can:eleves.voir');

            Route::livewire('/classes', ListeClasses::class)->name('classes')->middleware('can:classes.voir');
            Route::livewire('/responsables-de-classe', RolesDeClasse::class)->name('roles-classe')->middleware('can:roles-classe.gerer');
            Route::livewire('/classes/programme', Programme::class)->name('classes.programme')->middleware('can:classes.voir');
            Route::livewire('/classes/affectations', Affectations::class)->name('classes.affectations')->middleware('can:classes.voir');
            Route::livewire('/classes/personnel', ListePersonnel::class)->name('classes.personnel')->middleware('can:personnel.voir');
            Route::get('/classes/personnel/excel', [PersonnelController::class, 'excel'])->name('personnel.excel')->middleware(['can:personnel.exporter', 'journal-export']);
            Route::get('/classes/personnel/pdf', [PersonnelController::class, 'pdf'])->name('personnel.pdf')->middleware(['can:personnel.exporter', 'journal-export']);

            Route::livewire('/utilisateurs', ListeUtilisateurs::class)->name('utilisateurs')->middleware('can:utilisateurs.voir');
            Route::livewire('/utilisateurs/invitations', UtilisateursInvitations::class)->name('utilisateurs.invitations')->middleware('can:utilisateurs.creer');
            Route::livewire('/utilisateurs/roles', Roles::class)->name('utilisateurs.roles')->middleware('can:roles.gerer');
            Route::livewire('/utilisateurs/roles/nouveau', EditionRole::class)->name('utilisateurs.roles.nouveau')->middleware('can:roles.gerer');
            Route::livewire('/utilisateurs/roles/{role}', EditionRole::class)->name('utilisateurs.roles.modifier')->whereNumber('role')->middleware('can:roles.gerer');
            // Droits d'un rôle livré, adaptés à l'établissement (décision du client du 06/12/2026).
            Route::livewire('/utilisateurs/roles/livres/{nom}', DroitsRoleLivre::class)->name('utilisateurs.roles.livre')->where('nom', '[a-z_]+')->middleware('can:roles.gerer');
            Route::livewire('/journal', Journal::class)->name('audit')->middleware('can:audit.voir');
        });
    });
});
