<?php

namespace App\Http\Controllers;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Elearning\Services\CoursEnLigne;
use App\Domaine\Elearning\Services\ExercicesEnLigne;
use App\Domaine\Elearning\Services\MatieresEnLigne;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Tuteur;
use App\Domaine\Eleves\Services\DemandesDocuments;
use App\Domaine\Eleves\Services\PiecesEnLigne;
use App\Domaine\Evaluations\Services\Bulletins;
use App\Domaine\Finances\Enums\StatutEncaissement;
use App\Domaine\Finances\Modeles\Encaissement;
use App\Domaine\Finances\Services\ComptesEleves;
use App\Domaine\Finances\Services\MontantEnLettres;
use App\Domaine\Pedagogie\Support\VignetteLecon;
use App\Domaine\Portail\Services\Annonces;
use App\Domaine\Portail\Services\Portail;
use App\Domaine\Portail\Support\MenuPortail;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\VieEtablissement\Modeles\DemandeClub;
use App\Domaine\VieEtablissement\Modeles\Reunion;
use App\Domaine\VieEtablissement\Services\AdhesionsClub;
use App\Domaine\VieEtablissement\Services\ClubsEtActivites;
use App\Domaine\VieEtablissement\Services\ReunionsEnLigne;
use App\Domaine\VieScolaire\Services\JustificationsEnLigne;
use App\Domaine\VieScolaire\Services\MotsParents;
use App\Http\Controllers\Concerns\SertUnFichierPrive;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Portail des parents (POR-01, P-PAR-1) et des élèves (POR-02) : pages légères, sans JavaScript, pensées pour
 * un smartphone en 3G (CA-POR-02). Le parent et l'élève y voient les mêmes informations (refonte UX,
 * validée le 06/12/2026). Seules démarches possibles, réservées aux responsables : accuser lecture d'un mot,
 * autoriser une sortie, déposer une justification d'absence (que la vie scolaire accepte ou refuse).
 * Demande du client du 07/12/2026 : le parent ou l'élève envoie une pièce du dossier (le secrétariat
 * la vérifie) ; l'élève demande à rejoindre un club (son encadreur répond) ; les pièces jointes des
 * annonces s'ouvrent depuis le portail.
 */
class PortailController extends Controller
{
    use SertUnFichierPrive;

    public function accueil(Request $requete, Portail $portail, Annonces $annonces, ReunionsEnLigne $enLigne): View|RedirectResponse
    {
        $parent = $this->parent($requete);
        $enfants = $portail->enfants($parent);

        // Même tableau de bord pour le parent et pour l'élève (refonte UX).
        return view('portail.accueil', [
            'parent' => $parent,
            'menuPortail' => MenuPortail::pour($enfants, null, null),
            'pourEleve' => $portail->estEleve($parent),
            'enfants' => array_map(fn (array $enfant) => $enfant + ['carte' => $portail->carte($enfant)], $enfants),
            'annonces' => $annonces->pour(collect($enfants)->pluck('inscription'), 5),
            // Réunions des classes de ses enfants (17/12/2026), à rejoindre d'ici quand elles sont en ligne ;
            // ni pour l'élève, ni dans l'aperçu du super administrateur (pas de salle).
            'reunions' => $portail->estEleve($parent) ? collect() : $enLigne->pourLeCompte($parent)->map(fn (Reunion $reunion) => [
                'reunion' => $reunion,
                'etat' => $enLigne->etat($reunion),
                'creneau' => $enLigne->creneau($reunion),
                'peutEntrer' => $parent->exists,
            ]),
        ]);
    }

    public function enfant(Request $requete, int $eleve, Portail $portail, Annonces $annonces): View
    {
        $parent = $this->parent($requete);
        $enfant = $portail->enfant($parent, $eleve);

        $pourEleve = $portail->estEleve($parent);
        // Refonte UX : une rubrique par page, comme les écrans des autres espaces.
        // Sprint 2.1 : une rubrique d'un module désactivé dans son établissement n'est pas proposée.
        $rubrique = MenuPortail::rubrique($requete->query('rubrique'), $enfant['financier'], $portail->modules($enfant['inscription']));

        return view('portail.enfant', $enfant + $portail->detail($enfant) + [
            'parent' => $parent,
            'rubrique' => $rubrique,
            'menuPortail' => MenuPortail::pour($portail->enfants($parent), $enfant['eleve']->id, $rubrique),
            'pourEleve' => $pourEleve,
            // Démarches réservées à un vrai compte de responsable (ni l'élève, ni l'aperçu).
            'peutAgir' => ! $pourEleve && $parent->exists,
            'annonces' => $annonces->pour(collect([$enfant['inscription']]), 20),
            // E-learning : lu seulement pour sa rubrique ; cartes des matières, puis une matière (?matiere=…).
            'enLigne' => $rubrique === 'en-ligne' ? $this->enLigne($enfant['inscription'], $requete->integer('matiere')) : null,
            // « Demander un document » (lot 4 du 24/12/2026) : ce que ce compte peut demander, et ses demandes.
            'documentsEnLigne' => $rubrique === 'documents' ? [
                'proposes' => app(DemandesDocuments::class)->proposes($enfant['inscription'], $parent),
                'demandes' => app(DemandesDocuments::class)->deLInscription($enfant['inscription']),
            ] : null,
        ]);
    }

    /**
     * Rubrique « Cours en ligne » : les cartes des matières et ce qui est à faire ; avec une matière
     * choisie (parmi celles de sa classe), ses cours et ses exercices.
     *
     * @return array<string, mixed> matieres (cartes), matiere (choisie ou null), cours, vignettes (par cours), exercices, a_faire,
     *                              par_cours (exercices d'un cours : total et à faire), par_lecon (ceux de toute une leçon)
     */
    private function enLigne(Inscription $inscription, int $matiereId): array
    {
        $matieres = app(MatieresEnLigne::class)->pourEleve($inscription);
        $matiere = collect($matieres)->firstWhere('id', $matiereId);
        $exercices = collect(app(ExercicesEnLigne::class)->pourEleve($inscription));
        $aFaire = fn (array $e) => ($e['ouvert'] || ! $e['commence']) && $e['essais_faits'] === 0;
        $cours = $matiere !== null ? app(CoursEnLigne::class)->deLaMatiere($inscription, $matiere['id']) : collect();

        return [
            'matieres' => $matieres,
            'matiere' => $matiere,
            'cours' => $cours,
            // Le dessin se choisit sur le titre de la leçon et du cours : « Cours 2 » seul ne dit rien.
            'vignettes' => $matiere !== null ? VignetteLecon::pour($matiere['libelle'], $cours->mapWithKeys(fn ($c) => [$c->id => trim(($c->chapitre->titre ?? '').' '.$c->titre)])->all()) : [],
            // Sous chaque cours, ses exercices et les devoirs qui portent sur lui ; sous la leçon, ceux qui valent pour
            // toute la leçon (23/12/2026).
            'par_cours' => $exercices->flatMap(fn (array $e) => array_map(fn (int $id) => ['cours' => $id, 'ligne' => $e],
                array_unique(array_filter([$e['exercice']->cours_id, ...$e['exercice']->coursCouverts->modelKeys()]))))
                ->groupBy('cours')->map(fn ($lies) => ['total' => $lies->count(), 'a_faire' => $lies->filter(fn (array $l) => $aFaire($l['ligne']))->count()]),
            'par_lecon' => $exercices->whereNotNull('exercice.chapitre_id')->whereNull('exercice.cours_id')->groupBy('exercice.chapitre_id')
                ->map(fn ($lies) => ['total' => $lies->count(), 'a_faire' => $lies->filter($aFaire)->count()]),
            'exercices' => $matiere !== null ? $exercices->filter(fn (array $e) => $e['exercice']->matiere_id === $matiere['id'])->values() : collect(),
            // À faire, toutes matières : épreuves ouvertes jamais faites et interrogations à venir, la plus
            // pressée d'abord (heure de début d'une interrogation à venir, sinon date limite).
            'a_faire' => $exercices->filter($aFaire)
                ->sortBy(fn (array $e) => ! $e['commence'] && $e['exercice']->ouvre_le !== null ? $e['exercice']->ouvre_le->timestamp
                    : ($e['exercice']->date_limite !== null ? $e['exercice']->date_limite->timestamp : PHP_INT_MAX))->values(),
        ];
    }

    /** Photo officielle d'un de ses enfants (ou la sienne, pour l'élève) ; 404 pour tout autre élève. */
    public function photo(Request $requete, int $eleve, Portail $portail): BinaryFileResponse
    {
        $fiche = $portail->enfant($this->parent($requete), $eleve)['eleve'];
        abort_if($fiche->photo_chemin === null || ! Storage::disk('local')->exists($fiche->photo_chemin), 404);

        return response()->file(Storage::disk('local')->path($fiche->photo_chemin), [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Justification d'absence en ligne : déposée par le responsable, traitée par la vie scolaire. */
    public function justifierAbsence(Request $requete, int $eleve, Portail $portail, JustificationsEnLigne $justifications): RedirectResponse
    {
        $parent = $this->parent($requete);
        $enfant = $portail->enfant($parent, $eleve);
        $portail->exigerModule($enfant['inscription'], 'absences');
        $requete->validate(
            ['justificatif' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120']],
            ['justificatif.mimes' => 'Joignez une photo JPG ou PNG, ou un PDF.', 'justificatif.max' => 'Le justificatif ne doit pas dépasser 5 Mo.'],
        );
        try {
            $justifications->deposer($parent, $enfant['inscription'], (string) $requete->input('date'), (int) $requete->input('motif'),
                $requete->input('commentaire'), $requete->file('justificatif'));
        } catch (RegleMetierException $erreur) {
            return redirect()->route('portail.enfant', ['eleve' => $eleve, 'rubrique' => 'vie-scolaire'])->with('erreur', $erreur->getMessage())->withInput();
        }

        return redirect()->route('portail.enfant', ['eleve' => $eleve, 'rubrique' => 'vie-scolaire'])->with('succes', 'Votre justification est envoyée. La vie scolaire la vérifie et vous verrez sa réponse ici.');
    }

    /** Pièce du dossier envoyée par le parent ou par l'élève ; rien ne change avant la vérification du secrétariat. */
    public function deposerPiece(Request $requete, int $eleve, Portail $portail, PiecesEnLigne $pieces): RedirectResponse
    {
        $utilisateur = $this->parent($requete);
        $enfant = $portail->enfant($utilisateur, $eleve);
        $retour = redirect()->route('portail.enfant', ['eleve' => $eleve, 'rubrique' => 'dossier']);
        $fichier = $requete->file('fichier');
        if (! $fichier instanceof UploadedFile || ! $fichier->isValid()) {
            return $retour->with('erreur', 'Choisissez la photo ou le PDF de la pièce. '.PiecesEnLigne::MESSAGE_FORMAT);
        }
        try {
            $pieces->deposer($utilisateur, $enfant['inscription'], (int) $requete->input('piece'), $fichier);
        } catch (RegleMetierException $erreur) {
            return $retour->with('erreur', $erreur->getMessage());
        }

        return $retour->with('succes', 'Pièce envoyée. Le secrétariat la vérifie ; vous verrez sa réponse ici.');
    }

    /** L'élève demande à rejoindre un club ; l'encadreur du club répond. */
    public function demanderClub(Request $requete, int $eleve, int $club, Portail $portail, AdhesionsClub $adhesions): RedirectResponse
    {
        $utilisateur = $this->parent($requete);
        $enfant = $portail->enfant($utilisateur, $eleve);
        $portail->exigerModule($enfant['inscription'], 'clubs');
        $retour = redirect()->route('portail.enfant', ['eleve' => $eleve, 'rubrique' => 'clubs']);
        try {
            $demande = $adhesions->demander($utilisateur, $enfant['inscription'], $club, $requete->input('message'));
        } catch (RegleMetierException $erreur) {
            return $retour->with('erreur', $erreur->getMessage());
        }

        return $retour->with('succes', 'Demande envoyée à l’encadreur du club '.$demande->club->nom.'. Vous verrez sa réponse ici.');
    }

    public function retirerDemandeClub(Request $requete, int $demande, Portail $portail, AdhesionsClub $adhesions): RedirectResponse
    {
        $utilisateur = $this->parent($requete);
        $ligne = DemandeClub::query()->with('inscription')->find($demande) ?? abort(404);
        // Seulement une demande de l'un de ses enfants (404 sinon).
        $portail->enfant($utilisateur, $ligne->inscription->eleve_id);
        $portail->exigerModule($ligne->inscription, 'clubs');
        $retour = redirect()->route('portail.enfant', ['eleve' => $ligne->inscription->eleve_id, 'rubrique' => 'clubs']);
        try {
            $adhesions->retirer($utilisateur, $ligne);
        } catch (RegleMetierException $erreur) {
            return $retour->with('erreur', $erreur->getMessage());
        }

        return $retour->with('succes', 'Demande retirée.');
    }

    /** Pièce jointe d'une annonce que cette famille voit sur son portail (404 sinon). */
    public function fichierAnnonce(Request $requete, int $fichier, Portail $portail, Annonces $annonces): BinaryFileResponse
    {
        $enfants = $portail->enfants($this->parent($requete));
        $piece = $annonces->fichierPour($fichier, collect($enfants)->pluck('inscription')) ?? abort(404);
        [$type, $enLigne] = Annonces::service($piece);

        return $this->servirFichierPrive($piece->chemin, $piece->nom, $type, $enLigne);
    }

    /** Reçu de paiement d'un de ses enfants (copie consultable, marquée « duplicata »). */
    public function recu(Request $requete, int $encaissement, Portail $portail, MontantEnLettres $montants, ComptesEleves $comptes): View
    {
        $parent = $this->parent($requete);
        $recu = Encaissement::query()->with(['inscription.eleve', 'inscription.classe', 'inscription.anneeScolaire', 'allocations.echeance.obligation.typeFrais', 'modePaiement', 'caissier'])
            ->where('statut', StatutEncaissement::Valide)->find($encaissement);
        abort_if($recu === null, 404);
        $enfant = $portail->enfant($parent, $recu->inscription->eleve_id);
        abort_unless($enfant['financier'], 404);
        $portail->exigerModule($recu->inscription, 'caisse');
        $situation = $comptes->situation($recu->inscription);

        return view('finances.recu', [
            'recu' => $recu,
            'entite' => Entite::query()->findOrFail($recu->entite_id),
            // Copie remise en ligne : jamais comptée comme première impression du reçu.
            'duplicata' => true,
            'format' => 'a5',
            'montantEnLettres' => $montants->formater($recu->montant),
            'soldeRestant' => $situation['reste'] + $situation['arrieres'],
            'qrSvg' => QrCode::format('svg')->size(110)->generate(URL::temporarySignedRoute('encaissements.verification', now()->addYears(5), ['encaissement' => $recu->id])),
        ]);
    }

    public function accuserLecture(Request $requete, int $mot, MotsParents $mots): RedirectResponse
    {
        $message = $mots->accuserLecture($mot, $this->parent($requete));

        return redirect()->route('portail.enfant', ['eleve' => $message->inscription->eleve_id, 'rubrique' => 'vie-scolaire']);
    }

    /** RG-ETB-04 : le responsable autorise la sortie de son enfant. */
    public function autoriserActivite(Request $requete, int $participant, ClubsEtActivites $activites): RedirectResponse
    {
        try {
            $ligne = $activites->autoriserDepuisPortail($participant, $this->parent($requete));
        } catch (RegleMetierException $erreur) {
            return back()->with('erreur', $erreur->getMessage());
        }

        return redirect()->route('portail.enfant', ['eleve' => $ligne->inscription->eleve_id, 'rubrique' => 'vie-scolaire']);
    }

    public function bulletin(Request $requete, int $bulletin, Portail $portail, Bulletins $bulletins): Response
    {
        $fiche = $portail->bulletin($this->parent($requete), $bulletin);

        return response($bulletins->pdf($fiche), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="bulletin-'.$fiche->id.'.pdf"',
        ]);
    }

    /** Aperçu du super administrateur : le portail tel que ce responsable le voit. */
    public function apercu(Request $requete, int $tuteur, Comptes $comptes): RedirectResponse
    {
        $utilisateur = $requete->user();
        abort_unless($utilisateur instanceof User && $comptes->estSuperAdministrateur($utilisateur), 403);
        abort_unless(Tuteur::query()->whereKey($tuteur)->exists(), 404);
        $requete->session()->put(Portail::APERCU, $tuteur);

        return redirect()->route('portail');
    }

    public function quitterApercu(Request $requete): RedirectResponse
    {
        $requete->session()->forget(Portail::APERCU);

        return redirect()->route('accueil');
    }

    private function parent(Request $requete): User
    {
        $parent = $requete->attributes->get('parent_portail');
        abort_unless($parent instanceof User, 403);

        return $parent;
    }
}
