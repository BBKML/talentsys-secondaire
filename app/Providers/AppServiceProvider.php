<?php

namespace App\Providers;

use App\Domaine\Bibliotheque\Modeles\Emprunt;
use App\Domaine\Bibliotheque\Modeles\Exemplaire;
use App\Domaine\Bibliotheque\Modeles\Ressource;
use App\Domaine\CahierTextes\Modeles\Chapitre;
use App\Domaine\CahierTextes\Modeles\ObservationCahier;
use App\Domaine\CahierTextes\Modeles\PageCahier;
use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Communication\Modeles\ModeleMessage;
use App\Domaine\Communication\Services\EnvoiAutomatique;
use App\Domaine\Communication\Services\Messagerie;
use App\Domaine\Communication\Sms\PasserelleSms;
use App\Domaine\Communication\Sms\PiloteHttp;
use App\Domaine\Communication\Sms\PiloteJournal;
use App\Domaine\Comptes\Modeles\AjustementRole;
use App\Domaine\Comptes\Modeles\JetonActivation;
use App\Domaine\Comptes\Modeles\RolePersonnalise;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\RolesEtPermissions;
use App\Domaine\Elearning\Modeles\Cours;
use App\Domaine\Elearning\Modeles\Exercice;
use App\Domaine\Eleves\Modeles\Bourse;
use App\Domaine\Eleves\Modeles\BourseEtablissement;
use App\Domaine\Eleves\Modeles\DemandeDocument;
use App\Domaine\Eleves\Modeles\DepotPiece;
use App\Domaine\Eleves\Modeles\DocumentDelivre;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\MouvementClasse;
use App\Domaine\Eleves\Modeles\ParcoursAnterieur;
use App\Domaine\Eleves\Modeles\PieceFournie;
use App\Domaine\Eleves\Modeles\PieceRequise;
use App\Domaine\Eleves\Modeles\Preinscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Eleves\Modeles\RoleClasse;
use App\Domaine\Eleves\Modeles\RoleEleve;
use App\Domaine\Eleves\Modeles\Tuteur;
use App\Domaine\EmploisDuTemps\Modeles\CoursPlanifie;
use App\Domaine\EmploisDuTemps\Modeles\Creneau;
use App\Domaine\EmploisDuTemps\Modeles\EmploiDuTemps;
use App\Domaine\EmploisDuTemps\Modeles\Generation;
use App\Domaine\EmploisDuTemps\Modeles\IndisponibilitePersonnel;
use App\Domaine\EmploisDuTemps\Modeles\TrajetCampus;
use App\Domaine\Enseignants\Modeles\AbsencePersonnel;
use App\Domaine\Enseignants\Modeles\Rattrapage;
use App\Domaine\Enseignants\Modeles\SeanceConfirmee;
use App\Domaine\Evaluations\Modeles\Appreciation;
use App\Domaine\Evaluations\Modeles\BanqueAppreciation;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Modeles\ContributionConseil;
use App\Domaine\Evaluations\Modeles\DecisionConseil;
use App\Domaine\Evaluations\Modeles\DispenseMatiere;
use App\Domaine\Evaluations\Modeles\Evaluation;
use App\Domaine\Evaluations\Modeles\HoraireConseil;
use App\Domaine\Evaluations\Modeles\MembreConseil;
use App\Domaine\Evaluations\Modeles\MesureConseil;
use App\Domaine\Evaluations\Modeles\MesureEleveConseil;
use App\Domaine\Evaluations\Modeles\MoyenneReportee;
use App\Domaine\Evaluations\Modeles\Note;
use App\Domaine\Evaluations\Modeles\ResultatExamen;
use App\Domaine\Evaluations\Modeles\TypeEvaluation;
use App\Domaine\Finances\Modeles\Depense;
use App\Domaine\Finances\Modeles\Echeance;
use App\Domaine\Finances\Modeles\Echeancier;
use App\Domaine\Finances\Modeles\Encaissement;
use App\Domaine\Finances\Modeles\GrilleTarifaire;
use App\Domaine\Finances\Modeles\ModePaiement;
use App\Domaine\Finances\Modeles\Obligation;
use App\Domaine\Finances\Modeles\PlanPaiement;
use App\Domaine\Finances\Modeles\Recette;
use App\Domaine\Finances\Modeles\Relance;
use App\Domaine\Finances\Modeles\Remise;
use App\Domaine\Finances\Modeles\SessionCaisse;
use App\Domaine\Finances\Modeles\TarifEtat;
use App\Domaine\Finances\Modeles\TypeFrais;
use App\Domaine\Forum\Modeles\GroupeForum;
use App\Domaine\Forum\Modeles\MessageForum;
use App\Domaine\Gestion\Modeles\Article;
use App\Domaine\Gestion\Modeles\BulletinPaie;
use App\Domaine\Gestion\Modeles\CongePersonnel;
use App\Domaine\Gestion\Modeles\Contrat;
use App\Domaine\Gestion\Modeles\Grade;
use App\Domaine\Gestion\Modeles\Inventaire;
use App\Domaine\Gestion\Modeles\Magasin;
use App\Domaine\Gestion\Modeles\MouvementStock;
use App\Domaine\Gestion\Modeles\Pret;
use App\Domaine\Pedagogie\Modeles\Affectation;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Option;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Pedagogie\Modeles\PiecePersonnel;
use App\Domaine\Pedagogie\Modeles\Programme;
use App\Domaine\Pedagogie\Modeles\Salle;
use App\Domaine\Pedagogie\Modeles\Serie;
use App\Domaine\Portail\Modeles\Annonce;
use App\Domaine\Portail\Modeles\FichierAnnonce;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\DemandeValidation;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Modeles\JourCalendrier;
use App\Domaine\Socle\Modeles\Periode;
use App\Domaine\Socle\Modeles\RapportCloture;
use App\Domaine\Socle\Modeles\Sauvegarde;
use App\Domaine\Socle\Modeles\Signature;
use App\Domaine\Socle\Modeles\SignatureDocument;
use App\Domaine\Socle\Services\Apparence;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Modules;
use App\Domaine\Socle\Support\CellulesSansFormule;
use App\Domaine\Socle\Support\GardeBase;
use App\Domaine\VieEtablissement\Modeles\Activite;
use App\Domaine\VieEtablissement\Modeles\BudgetCoges;
use App\Domaine\VieEtablissement\Modeles\Club;
use App\Domaine\VieEtablissement\Modeles\DemandeClub;
use App\Domaine\VieEtablissement\Modeles\LigneBudgetCoges;
use App\Domaine\VieEtablissement\Modeles\MembreCoges;
use App\Domaine\VieEtablissement\Modeles\OperationCoges;
use App\Domaine\VieEtablissement\Modeles\Reunion;
use App\Domaine\VieScolaire\Modeles\Absence;
use App\Domaine\VieScolaire\Modeles\Appel;
use App\Domaine\VieScolaire\Modeles\ConseilDiscipline;
use App\Domaine\VieScolaire\Modeles\DemandeJustification;
use App\Domaine\VieScolaire\Modeles\MembreConseilDiscipline;
use App\Domaine\VieScolaire\Modeles\MotifAbsence;
use App\Domaine\VieScolaire\Modeles\MotifDisciplinaire;
use App\Domaine\VieScolaire\Modeles\MotParent;
use App\Domaine\VieScolaire\Modeles\PassageInfirmerie;
use App\Domaine\VieScolaire\Modeles\Sanction;
use App\Domaine\VieScolaire\Modeles\TypeSanction;
use App\Domaine\VieScolaire\Modeles\VisiteMedicale;
use App\Http\Middleware\DefinirEntiteCourante;
use App\Http\Middleware\ExigerCompteValide;
use App\Http\Middleware\ExigerDeuxFacteurs;
use App\Http\Middleware\ExpirerInactivite;
use App\View\Composers\ApparenceComposer;
use App\View\Composers\Coquille;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Events\MigrationsStarted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Une instance par requête (ou par tâche) : jamais partagée entre deux utilisateurs.
        $this->app->scoped(EntiteCourante::class);
        $this->app->scoped(Apparence::class);
        // Catalogue des rôles (livrés et personnalisés), lu une fois par requête.
        $this->app->scoped(RolesEtPermissions::class);
        $this->app->scoped(Modules::class);
        // Compte les e-mails envoyés directement pendant une action (au-delà : après la page)…
        $this->app->scoped(Messagerie::class);
        // … et garde ceux qui partiront après la page.
        $this->app->scoped(EnvoiAutomatique::class);

        // Fournisseur de SMS choisi dans le .env (D12) ; « journal » pour les essais.
        $this->app->bind(PasserelleSms::class, fn () => match (config('talensys.general.sms.pilote')) {
            'http' => new PiloteHttp(config('talensys.general.sms.http'), (string) config('talensys.general.sms.expediteur')),
            default => new PiloteJournal,
        });
    }

    public function boot(): void
    {
        // Les actions Livewire passent par /livewire/update, qui ne rejoue que les
        // middlewares « persistants » de la page. Sans eux, l'établissement actif
        // n'est pas défini : droits par établissement vides (403) et données
        // cloisonnées invisibles. Ils sont rejoués dans l'ordre de la route ; la double
        // authentification l'est aussi, sinon une action contournerait le second facteur.
        Livewire::addPersistentMiddleware([ExigerCompteValide::class, ExigerDeuxFacteurs::class, DefinirEntiteCourante::class, ExpirerInactivite::class]);

        // Sprint 2.1 : aucune migration, aucun seeder ni effacement sur une base qui n'est pas *_test,
        // sauf par talensys:installer, talensys:mettre-a-jour ou talensys:demo.
        Event::listen(CommandStarting::class, [GardeBase::class, 'surCommande']);
        Event::listen(MigrationsStarted::class, [GardeBase::class, 'surMigrations']);
        GardeBase::interdireCommandesDestructrices();

        // S-06 : dans un export Excel, un texte saisi qui commence par « = » reste du texte,
        // jamais une formule exécutée à l'ouverture du fichier.
        Cell::setValueBinder(new CellulesSansFormule);

        // Garde-fou repris du Supérieur : jamais de pile d'erreurs exposée en production.
        if ($this->app->environment('production') && config('app.debug')) {
            throw new RuntimeException('Configuration dangereuse : APP_DEBUG=true avec APP_ENV=production. Corrigez le fichier .env.');
        }

        // Noms courts et stables dans le journal d'audit et les tables de rôles.
        Relation::enforceMorphMap([
            'utilisateur' => User::class,
            'jeton_activation' => JetonActivation::class,
            'role_personnalise' => RolePersonnalise::class,
            'ajustement_role' => AjustementRole::class,
            'entite' => Entite::class,
            'signature' => Signature::class,
            'signature_document' => SignatureDocument::class,
            'annee_scolaire' => AnneeScolaire::class,
            'jour_calendrier' => JourCalendrier::class,
            'rapport_cloture' => RapportCloture::class,
            'periode' => Periode::class,
            // Historique du journal d'audit (plus de sauvegarde depuis le 17/12/2026).
            'sauvegarde' => Sauvegarde::class,
            'message_sortant' => MessageSortant::class,
            'modele_message' => ModeleMessage::class,
            'niveau' => Niveau::class,
            'serie' => Serie::class,
            'option' => Option::class,
            'matiere' => Matiere::class,
            'salle' => Salle::class,
            'classe' => Classe::class,
            'programme' => Programme::class,
            'personnel' => Personnel::class,
            'affectation' => Affectation::class,
            'eleve' => Eleve::class,
            'tuteur' => Tuteur::class,
            'responsabilite' => Responsabilite::class,
            'inscription' => Inscription::class,
            'piece_requise' => PieceRequise::class,
            'piece_fournie' => PieceFournie::class,
            'depot_piece' => DepotPiece::class,
            'demande_document' => DemandeDocument::class,
            'role_classe' => RoleClasse::class,
            'role_eleve' => RoleEleve::class,
            'membre_coges' => MembreCoges::class,
            'budget_coges' => BudgetCoges::class,
            'ligne_budget_coges' => LigneBudgetCoges::class,
            'operation_coges' => OperationCoges::class,
            'reunion' => Reunion::class,
            'club' => Club::class,
            'demande_club' => DemandeClub::class,
            'activite' => Activite::class,
            'magasin' => Magasin::class,
            'article' => Article::class,
            'mouvement_stock' => MouvementStock::class,
            'inventaire' => Inventaire::class,
            'pret' => Pret::class,
            'ressource_bibliotheque' => Ressource::class,
            'exemplaire_bibliotheque' => Exemplaire::class,
            'emprunt_bibliotheque' => Emprunt::class,
            'elearning_cours' => Cours::class,
            'elearning_exercice' => Exercice::class,
            'forum_groupe' => GroupeForum::class,
            'forum_message' => MessageForum::class,
            'contrat' => Contrat::class,
            'grade' => Grade::class,
            'conge_personnel' => CongePersonnel::class,
            'piece_personnel' => PiecePersonnel::class,
            'preinscription' => Preinscription::class,
            'bulletin_paie' => BulletinPaie::class,
            'bourse' => Bourse::class,
            'bourse_etablissement' => BourseEtablissement::class,
            'parcours_anterieur' => ParcoursAnterieur::class,
            'mouvement_classe' => MouvementClasse::class,
            'document_delivre' => DocumentDelivre::class,
            'demande_validation' => DemandeValidation::class,
            'type_frais' => TypeFrais::class,
            'mode_paiement' => ModePaiement::class,
            'grille_tarifaire' => GrilleTarifaire::class,
            'plan_paiement' => PlanPaiement::class,
            'obligation' => Obligation::class,
            'echeance' => Echeance::class,
            'remise' => Remise::class,
            'echeancier' => Echeancier::class,
            'type_evaluation' => TypeEvaluation::class,
            'evaluation' => Evaluation::class,
            'note' => Note::class,
            'dispense_matiere' => DispenseMatiere::class,
            'conseil_classe' => ConseilClasse::class,
            'appreciation' => Appreciation::class,
            'banque_appreciation' => BanqueAppreciation::class,
            'decision_conseil' => DecisionConseil::class,
            'resultat_examen' => ResultatExamen::class,
            'moyenne_reportee' => MoyenneReportee::class,
            'motif_absence' => MotifAbsence::class,
            'type_sanction' => TypeSanction::class,
            'motif_disciplinaire' => MotifDisciplinaire::class,
            'sanction' => Sanction::class,
            'conseil_discipline' => ConseilDiscipline::class,
            'membre_conseil_discipline' => MembreConseilDiscipline::class,
            'appel' => Appel::class,
            'absence' => Absence::class,
            'demande_justification' => DemandeJustification::class,
            'session_caisse' => SessionCaisse::class,
            'encaissement' => Encaissement::class,
            'depense' => Depense::class,
            'recette' => Recette::class,
            'tarif_etat' => TarifEtat::class,
            'relance' => Relance::class,
            'annonce' => Annonce::class,
            'fichier_annonce' => FichierAnnonce::class,
            'creneau' => Creneau::class,
            'emploi_du_temps' => EmploiDuTemps::class,
            'cours_planifie' => CoursPlanifie::class,
            'indisponibilite_personnel' => IndisponibilitePersonnel::class,
            'trajet_campus' => TrajetCampus::class,
            'generation_edt' => Generation::class,
            'chapitre' => Chapitre::class,
            'page_cahier' => PageCahier::class,
            'observation_cahier' => ObservationCahier::class,
            'seance_confirmee' => SeanceConfirmee::class,
            'absence_personnel' => AbsencePersonnel::class,
            'rattrapage' => Rattrapage::class,
            'membre_conseil' => MembreConseil::class,
            'horaire_conseil' => HoraireConseil::class,
            'contribution_conseil' => ContributionConseil::class,
            'mesure_conseil' => MesureConseil::class,
            'mesure_eleve_conseil' => MesureEleveConseil::class,
            'passage_infirmerie' => PassageInfirmerie::class,
            'visite_medicale' => VisiteMedicale::class,
            'mot_parent' => MotParent::class,
        ]);

        // Hors production : chargement paresseux et attributs inconnus interdits.
        Model::shouldBeStrict(! $this->app->environment('production'));

        // Dates en français partout (« lundi 30 novembre 2026 »).
        Carbon::setLocale(config('app.locale'));
        CarbonImmutable::setLocale(config('app.locale'));

        Password::defaults(fn () => Password::min((int) config('talensys.general.connexion.longueur_min_mot_de_passe'))->letters()->numbers());

        View::composer(['layouts.app', 'layouts::app'], Coquille::class);
        // Phase 2, module 6 : couleur et logo du campus sur toutes les pages.
        View::composer(['layouts.app', 'layouts::app', 'layouts.invite', 'layouts::invite', 'layouts.portail', 'layouts.vitrine', 'layouts::vitrine', 'vitrine.bienvenue', 'layouts.choix', 'layouts::choix'], ApparenceComposer::class);

        // Complète le verrouillage du compte : limite par identifiant et par adresse IP.
        RateLimiter::for('connexion', fn (Request $requete) => Limit::perMinute(10)
            ->by(mb_strtolower((string) $requete->input('identifiant')).'|'.$requete->ip()));
    }
}
