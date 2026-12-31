<?php

namespace App\Livewire;

use App\Domaine\Bibliotheque\Modeles\Emprunt;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Comptes\Support\Taches;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Eleves\Enums\StatutPreinscription;
use App\Domaine\Eleves\Modeles\DepotPiece;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Preinscription;
use App\Domaine\Eleves\Modeles\Tuteur;
use App\Domaine\Eleves\Services\DemandesDocuments;
use App\Domaine\Eleves\Services\PiecesEnLigne;
use App\Domaine\Eleves\Services\Responsables;
use App\Domaine\EmploisDuTemps\Modeles\CoursPlanifie;
use App\Domaine\EmploisDuTemps\Services\EmploisDuTemps;
use App\Domaine\Evaluations\Enums\EtatEvaluation;
use App\Domaine\Evaluations\Modeles\Evaluation;
use App\Domaine\Finances\Services\RapportsFinanciers;
use App\Domaine\Gestion\Modeles\BulletinPaie;
use App\Domaine\Gestion\Services\Contrats;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Portail\Services\AccesPortail;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Periode;
use App\Domaine\Socle\Services\DemandesValidation;
use App\Domaine\Socle\Services\DemarrageServeur;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\EtatSysteme;
use App\Domaine\Socle\Services\Modules;
use App\Domaine\VieEtablissement\Enums\StatutReunion;
use App\Domaine\VieEtablissement\Modeles\Club;
use App\Domaine\VieEtablissement\Modeles\Reunion;
use App\Domaine\VieEtablissement\Services\AdhesionsClub;
use App\Domaine\VieEtablissement\Services\ReunionsEnLigne;
use App\Domaine\VieScolaire\Modeles\Appel;
use App\Domaine\VieScolaire\Modeles\DemandeJustification;
use App\Domaine\VieScolaire\Services\AssiduiteJour;
use App\View\Composers\Coquille;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Accueil')]
class Accueil extends Component
{
    public function mount(): void
    {
        // Un parent n'a pas d'écran de travail : il va directement au portail (POR-01).
        $utilisateur = Auth::user();
        if ($utilisateur instanceof User && ($utilisateur->estParentSeulement() || $utilisateur->estEleveSeulement())) {
            $this->redirectRoute('portail');
        }
    }

    public function render(EtatSysteme $etatSysteme, DemandesValidation $demandes)
    {
        $utilisateur = Auth::user();
        $superAdministrateur = app(Comptes::class)->estSuperAdministrateur($utilisateur);
        // Le bloc « État du système » est retiré de l'accueil (demande du client) ; restent les
        // bandeaux d'alerte du super administrateur, calculés avant que le redémarrage soit « vu ».
        $bandeaux = $superAdministrateur ? $etatSysteme->alertes() : [];
        if ($superAdministrateur) {
            // S2-02 : le redémarrage est signalé une fois, puis devient « vu ».
            app(DemarrageServeur::class)->marquerVu();
        }

        return view('livewire.accueil', [
            'utilisateur' => $utilisateur,
            'superAdministrateur' => $superAdministrateur,
            // Décor du bandeau (25/12/2026) : tableau noir pour l'enseignant, bureau pour l'administration.
            'espace' => Coquille::espace($utilisateur->attributions()->get(app(EntiteCourante::class)->principale(), [])),
            // S3-05 : « Que voulez-vous faire ? », les tâches fréquentes du rôle.
            'taches' => Taches::pour($utilisateur),
            // S1-03 à S1-05 : alertes d'exploitation en bandeau, pour le super administrateur.
            'bandeaux' => $bandeaux,
            // Direction : demandes des autres comptes à valider (remises…).
            'aValider' => $utilisateur->can('validations.voir') ? $demandes->enAttentePour($utilisateur)->where('demandee_par', '!=', $utilisateur->id)->count() : 0,
            // Direction (FIN-13), comptabilité et caisse (rapports financiers) : situation financière du jour.
            'finances' => ($utilisateur->can('validations.voir') && $utilisateur->can('finances.voir')) || $utilisateur->can('rapports.finances')
                ? app(RapportsFinanciers::class)->tableauDirection(AnneeScolaire::active()) : null,
            // Refonte UX, accueils par rôle : chaque bloc suit la permission de l'écran qu'il résume.
            'effectif' => $utilisateur->can('eleves.voir') ? $this->effectif() : null,
            'assiduite' => $utilisateur->can('absences.voir') ? $this->assiduite() : null,
            'saisie' => $utilisateur->can('notes.suivre') ? $this->saisie() : null,
            'inscriptions' => $utilisateur->can('inscriptions.creer') ? $this->inscriptions() : null,
            // Demandes de préinscription envoyées par les familles, pas encore traitées (module ouvert).
            'preinscriptions' => $utilisateur->can('preinscriptions.voir') && app(Modules::class)->actif('preinscription')
                ? Preinscription::query()->where('statut', StatutPreinscription::EnAttente)->count() : 0,
            // GES-06, GES-07 : contrats qui finissent dans 30 jours, fiches de paie à valider.
            'paie' => $utilisateur->can('contrats.voir') ? [
                'echeances' => app(Contrats::class)->aEcheance($utilisateur)->count(),
                'aValider' => $utilisateur->can('paie.valider') ? BulletinPaie::query()->where('statut', BulletinPaie::BROUILLON)->count() : 0,
            ] : null,
            // Bibliothèque : prêts en cours et en retard (bibliothécaire).
            'bibliotheque' => $utilisateur->can('bibliotheque.gerer') ? [
                'enCours' => Emprunt::query()->nonRendus()->count(),
                'enRetard' => Emprunt::query()->nonRendus()->where('retour_prevu_le', '<', CarbonImmutable::today()->toDateString())->count(),
            ] : null,
            // Pièces du dossier envoyées depuis le portail, à vérifier (demande du client du 07/12/2026).
            'piecesEnLigne' => $utilisateur->can('inscriptions.modifier') && $utilisateur->can('eleves.voir') ? $this->piecesEnLigne() : [],
            // Documents demandés depuis le portail (lot 4 du 24/12/2026), à préparer par le secrétariat.
            'demandesDocuments' => $utilisateur->can('documents.delivrer') ? app(DemandesDocuments::class)->compteurs() : null,
            // S2-11 : numéros des responsables « à vérifier » (réinscription), pour le secrétariat.
            'numerosAVerifier' => $utilisateur->can('eleves.modifier') ? $this->numerosAVerifier() : [],
            // S2-11 : fermeture des accès des familles non réinscrites (7 jours avant, puis résumé).
            'alerteFermeture' => $utilisateur->can('portail.ouvrir') && ($entite = app(EntiteCourante::class)->principale()) ? app(AccesPortail::class)->alerteFermeture($entite) : null,
            'resumeFermeture' => $utilisateur->can('portail.ouvrir') && ($entite = app(EntiteCourante::class)->principale()) ? app(AccesPortail::class)->resumeFermeture($entite) : null,
            // Demandes d'entrée dans un club, pour son encadreur et la vie scolaire.
            'demandesClub' => $utilisateur->can('clubs.voir') && ($utilisateur->can('clubs.gerer') || $utilisateur->can('clubs.encadrer')) ? $this->demandesClub($utilisateur) : [],
            // Espace Enseignant : la journée (séances, appels faits) et les évaluations encore en saisie.
            'journee' => $this->journee($utilisateur),
            // Réunions en ligne (17/12/2026) des prochaines 24 heures, où l'on est convoqué ou qu'on organise.
            'reunionsEnLigne' => $this->reunionsEnLigne($utilisateur),
        ]);
    }

    /** @return Collection<int, array{reunion: Reunion, etat: string, creneau: array{ouvre_le: CarbonImmutable, ferme_le: CarbonImmutable}}> */
    private function reunionsEnLigne(User $utilisateur): Collection
    {
        $enLigne = app(ReunionsEnLigne::class);
        $limite = CarbonImmutable::now()->addDay();

        return $enLigne->pourLeCompte($utilisateur, avecOrganisation: true, enLigneSeulement: true)
            ->filter(fn (Reunion $reunion) => $reunion->statut !== StatutReunion::Annulee && $reunion->debut_le->lte($limite))
            ->take(3)
            ->map(fn (Reunion $reunion) => ['reunion' => $reunion, 'etat' => $enLigne->etat($reunion), 'creneau' => $enLigne->creneau($reunion)])
            ->values();
    }

    /**
     * Élèves dont la famille a envoyé des pièces, les plus anciens envois d'abord.
     *
     * @return list<array{eleve: int, nom: string, classe: string, pieces: list<string>}>
     */
    private function piecesEnLigne(): array
    {
        return app(PiecesEnLigne::class)->enAttente()->groupBy('inscription_id')
            ->map(fn (Collection $depots) => [
                'eleve' => $depots->first()->inscription->eleve_id,
                'nom' => $depots->first()->inscription->eleve->nomComplet(),
                'classe' => $depots->first()->inscription->classe->nom,
                'pieces' => $depots->map(fn (DepotPiece $d) => $d->pieceRequise->libelle)->values()->all(),
            ])->values()->all();
    }

    /** @return list<array{nom: string, eleve: int, enfants: string}> */
    private function numerosAVerifier(): array
    {
        return app(Responsables::class)->numerosAVerifier()
            ->map(fn (Tuteur $tuteur) => [
                'nom' => $tuteur->nomComplet().' ('.Telephone::formater($tuteur->telephone).')',
                'eleve' => $tuteur->eleves->first()->id,
                'enfants' => $tuteur->eleves->map->nomComplet()->implode(', '),
            ])->values()->all();
    }

    /** @return list<array{club: Club, nombre: int}> */
    private function demandesClub(User $utilisateur): array
    {
        $parClub = app(AdhesionsClub::class)->aTraiterPour($utilisateur);
        if ($parClub === []) {
            return [];
        }

        return Club::query()->whereKey(array_keys($parClub))->orderBy('nom')->get()
            ->map(fn (Club $club) => ['club' => $club, 'nombre' => $parClub[$club->id]])->values()->all();
    }

    /** Élèves inscrits (inscriptions actives) dans l'année active. */
    private function effectif(): ?int
    {
        $annee = AnneeScolaire::active();

        return $annee ? Inscription::query()->actives()->where('annee_scolaire_id', $annee->id)->count() : null;
    }

    /**
     * Vie scolaire du jour (résumé de l'écran « Vie scolaire », CA-VIE-04) : élèves absents ou en retard,
     * appels non faits, absences non justifiées des 30 derniers jours.
     *
     * @return array{absents: int, non_faits: list<string>, en_attente: int, appels_valides: int, en_ligne: int}|null
     */
    private function assiduite(): ?array
    {
        $annee = AnneeScolaire::active();
        $entite = app(EntiteCourante::class)->principale();
        if ($annee === null || $entite === null) {
            return null;
        }
        $vue = app(AssiduiteJour::class)->vue($annee, CarbonImmutable::today(), $entite);

        return [
            'absents' => collect($vue['absents'])->sum(fn (array $groupe) => count($groupe['eleves'])),
            'non_faits' => $vue['non_faits'],
            'en_attente' => count($vue['en_attente']),
            'appels_valides' => $vue['appels_valides'],
            // Justifications envoyées depuis le portail, à vérifier.
            'en_ligne' => DemandeJustification::query()->where('statut', DemandeJustification::EN_ATTENTE)->count(),
        ];
    }

    /**
     * Saisie des notes de la période en cours (résumé du « Suivi des notes ») : part des notes saisies
     * par classe, en une lecture groupée (le tableau complet du suivi reste dans son écran).
     *
     * @return array{periode: Periode, taux: ?int, classes: Collection<int, array{classe: Classe, taux: int}>}|null
     */
    private function saisie(): ?array
    {
        $annee = AnneeScolaire::active();
        $aujourdhui = CarbonImmutable::today();
        $periodes = $annee ? Periode::query()->where('annee_scolaire_id', $annee->id)->orderBy('ordre')->get() : collect();
        $periode = $periodes->first(fn (Periode $p) => $p->date_debut->lte($aujourdhui) && $p->date_fin->gte($aujourdhui)) ?? $periodes->first();
        if ($periode === null) {
            return null;
        }
        $effectifs = Inscription::query()->actives()->where('annee_scolaire_id', $annee->id)
            ->selectRaw('classe_id, COUNT(*) AS n')->groupBy('classe_id')->pluck('n', 'classe_id');
        $parClasse = Evaluation::query()->withCount('notes')->where('periode_id', $periode->id)->get()->groupBy('classe_id');
        $classes = Classe::query()->with('niveau')->where('annee_scolaire_id', $annee->id)->where('archivee', false)->get()
            ->map(function (Classe $classe) use ($parClasse, $effectifs) {
                $liste = $parClasse->get($classe->id, collect());
                $attendues = $liste->count() * (int) $effectifs->get($classe->id, 0);

                return ['classe' => $classe, 'attendues' => $attendues, 'saisies' => (int) $liste->sum('notes_count')];
            });
        $attendues = $classes->sum('attendues');

        return [
            'periode' => $periode,
            'taux' => $attendues > 0 ? (int) min(100, round($classes->sum('saisies') * 100 / $attendues)) : null,
            'classes' => $classes->filter(fn (array $c) => $c['attendues'] > 0)
                ->map(fn (array $c) => ['classe' => $c['classe'], 'taux' => (int) min(100, round($c['saisies'] * 100 / $c['attendues']))])
                ->sortBy('taux')->take(5)->values(),
        ];
    }

    /**
     * Secrétariat : inscriptions de la semaine, dossiers incomplets, dernières inscriptions.
     *
     * @return array{semaine: int, incomplets: int, nonConfirmees: int, recentes: Collection<int, Inscription>}|null
     */
    private function inscriptions(): ?array
    {
        $annee = AnneeScolaire::active();
        if ($annee === null) {
            return null;
        }
        $requete = fn () => Inscription::query()->actives()->where('annee_scolaire_id', $annee->id);

        return [
            'semaine' => $requete()->where('date_inscription', '>=', CarbonImmutable::today()->startOfWeek()->toDateString())->count(),
            'incomplets' => $requete()->where('dossier_complet', false)->count(),
            // Frais d'inscription à payer : inscription non confirmée (décision du 25/12/2026).
            'nonConfirmees' => $requete()->nonConfirmees()->count(),
            'recentes' => $requete()->with(['eleve.compte', 'classe'])->orderByDesc('date_inscription')->orderByDesc('id')->limit(5)->get()->toBase(),
        ];
    }

    /**
     * « Aujourd'hui » de l'enseignant : lecture seule, d'après l'emploi du temps publié et ses évaluations.
     *
     * @return array{seances: Collection<int, array{cours: CoursPlanifie, appelFait: bool, enCours: bool, passee: bool}>, jour: CarbonImmutable, evaluations: Collection<int, Evaluation>}|null
     */
    private function journee(User $utilisateur): ?array
    {
        $personnel = $utilisateur->personnel_id;
        if ($personnel === null || ! ($utilisateur->can('appels.faire') || $utilisateur->can('notes.saisir'))) {
            return null;
        }
        $aujourdhui = CarbonImmutable::today();
        $maintenant = now()->format('H:i:s');
        $seances = collect();
        $jour = $aujourdhui;
        if ($utilisateur->can('appels.faire')) {
            $emplois = app(EmploisDuTemps::class);
            $cours = $emplois->seancesDuJour($personnel, $aujourdhui);
            // Pas de cours aujourd'hui (week-end, jour libre) : les cours du prochain jour de classe, dans la semaine.
            for ($decalage = 1; $cours->isEmpty() && $decalage <= 7; $decalage++) {
                $jour = $aujourdhui->addDays($decalage);
                $cours = $emplois->seancesDuJour($personnel, $jour);
            }
            if ($cours->isEmpty()) {
                $jour = $aujourdhui;
            }
            $avenir = ! $jour->isSameDay($aujourdhui);
            $faits = $cours->isEmpty() ? [] : Appel::query()->where('date_appel', $aujourdhui->toDateString())->whereIn('classe_id', $cours->pluck('classe_id')->unique())
                ->whereNotNull('heure_debut')->get(['classe_id', 'heure_debut', 'matiere_id'])
                ->map(fn (Appel $a) => $a->classe_id.'|'.substr((string) $a->heure_debut, 0, 5).'|'.($a->matiere_id ?? '*'))->all();
            $seances = $cours->map(fn (CoursPlanifie $c) => [
                'cours' => $c,
                'appelFait' => ! $avenir && (in_array($c->classe_id.'|'.$c->creneau->debut().'|'.$c->matiere_id, $faits, true) || in_array($c->classe_id.'|'.$c->creneau->debut().'|*', $faits, true)),
                'enCours' => ! $avenir && $c->creneau->heure_debut <= $maintenant && $c->creneau->heure_fin > $maintenant,
                'passee' => ! $avenir && $c->creneau->heure_fin <= $maintenant,
            ]);
        }
        $evaluations = $utilisateur->can('notes.saisir')
            ? Evaluation::query()->with(['classe', 'matiere', 'type'])->withCount('notes')
                ->where('personnel_id', $personnel)->where('etat', EtatEvaluation::EnSaisie)
                ->orderByDesc('date_evaluation')->orderByDesc('id')->limit(6)->get()
            : collect();

        return ['seances' => $seances, 'jour' => $jour, 'evaluations' => $evaluations];
    }
}
