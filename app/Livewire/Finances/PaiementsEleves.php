<?php

namespace App\Livewire\Finances;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Communication\Services\Messagerie;
use App\Domaine\Communication\Services\ModelesMessages;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Finances\Modeles\Relance;
use App\Domaine\Finances\Modeles\TypeFrais;
use App\Domaine\Finances\Services\Impayes as ServiceImpayes;
use App\Domaine\Finances\Services\SuiviPaiements;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Livewire\Concerns\ChoisitUneAnnee;
use App\Livewire\Concerns\EnvoieParWhatsApp;
use App\Livewire\Concerns\Pagine;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Paiements des élèves (31/12/2026) : une seule page à la place d'Échéanciers, Impayés et Arriérés. Où en
 * est chaque élève, qui est en retard et à relancer, qui doit encore de l'argent des années passées.
 *
 * @phpstan-import-type FiltresEcheanciers from SuiviPaiements
 * @phpstan-import-type FiltresArrieres from SuiviPaiements
 */
#[Title('Paiements des élèves')]
class PaiementsEleves extends Component
{
    use ChoisitUneAnnee;
    use EnvoieParWhatsApp;
    use Pagine;

    public const VUES = ['en_retard' => 'En retard', 'tous' => 'Tous', 'a_jour' => 'À jour', 'solde' => 'Tout payé', 'dettes' => 'Dettes d’années passées'];

    /** Élèves affichés par page : 700 lignes d'un coup ralentissaient la page. */
    private const PAR_PAGE = 50;

    #[Url(except: 'en_retard')]
    public string $vue = 'en_retard';

    #[Url(as: 'q', except: '')]
    public string $recherche = '';

    #[Url(except: null)]
    public ?int $niveau = null;

    #[Url(except: null)]
    public ?int $classe = null;

    #[Url(except: null)]
    public ?int $frais = null;

    #[Url(except: '')]
    public string $inscrit = '';

    /** Depuis quand l'élève est en retard. */
    #[Url(except: '')]
    public string $retard = '';

    #[Url(except: '')]
    public string $du = '';

    #[Url(except: '')]
    public string $au = '';

    /** Dettes : année d'où elles viennent, déjà payé en partie ou non, ancienneté. */
    #[Url(except: null)]
    public ?int $origine = null;

    #[Url(except: '')]
    public string $paiement = '';

    #[Url(except: '')]
    public string $anciennete = '';

    /** Inscription dont les tranches sont affichées. */
    #[Locked]
    public ?int $ouverte = null;

    /** @var list<int|string> */
    public array $inscriptionsSelectionnees = [];

    /** @var array<int, array{destinataire: string, nom: string, montant: int, date_limite: string, message: string}> */
    #[Locked]
    public array $previsualisation = [];

    /**
     * P-CPT-4, D21 : élèves cochés dont la famille n'a pas d'adresse e-mail, relancés par lettre.
     *
     * @var array<int, string> inscription => nom de l'élève
     */
    #[Locked]
    public array $sansAdresse = [];

    public function mount(): void
    {
        $this->authorize('impayes.voir');
    }

    public function updated(string $propriete): void
    {
        if (str_starts_with($propriete, 'inscriptionsSelectionnees')) {
            return;
        }
        // Une classe d'un autre niveau, ou d'une autre année, viderait la liste sans explication.
        if (in_array($propriete, ['niveau', 'anneeId'], true)) {
            $this->classe = null;
        }
        $this->ouverte = null;
        $this->resetPage();
    }

    public function choisirVue(string $vue): void
    {
        $this->vue = isset(self::VUES[$vue]) ? $vue : 'en_retard';
        $this->inscriptionsSelectionnees = [];
        $this->ouverte = null;
        $this->resetErrorBag();
        $this->resetPage();
    }

    public function basculer(int $inscriptionId): void
    {
        $this->ouverte = $this->ouverte === $inscriptionId ? null : $inscriptionId;
    }

    public function effacerFiltres(): void
    {
        $this->reset('recherche', 'niveau', 'classe', 'frais', 'inscrit', 'retard', 'du', 'au', 'origine', 'paiement', 'anciennete', 'ouverte');
        $this->resetPage();
    }

    /** « Relancer les N familles en retard » : toutes celles de la liste, aperçu avant l'envoi. */
    public function relancerTous(SuiviPaiements $suivi, ServiceImpayes $impayes, ModelesMessages $modeles, EntiteCourante $entite): void
    {
        $this->authorize('impayes.relancer');
        $this->inscriptionsSelectionnees = $this->relancables($suivi);
        if ($this->inscriptionsSelectionnees === []) {
            $this->addError('selection', 'Aucune famille à relancer dans cette liste.');

            return;
        }
        $this->previsualiser($impayes, $modeles, $entite);
    }

    public function previsualiser(
        ServiceImpayes $impayes,
        ModelesMessages $modeles,
        EntiteCourante $entite,
    ): void {
        $this->authorize('impayes.relancer');
        if ($this->inscriptionsSelectionnees === []) {
            $this->addError('selection', 'Cochez au moins un élève à relancer.');

            return;
        }
        $annee = AnneeScolaire::active();
        if ($annee === null) {
            $this->addError('selection', 'Aucune année scolaire active. Activez une année dans Paramètres avant de préparer une relance.');

            return;
        }

        $previews = [];
        $sansAdresse = [];
        try {
            foreach (array_unique($this->inscriptionsSelectionnees) as $id) {
                $inscription = Inscription::query()
                    ->actives()
                    ->where('annee_scolaire_id', $annee->id)
                    ->with('eleve')
                    ->findOrFail((int) $id);
                try {
                    $message = $impayes->preparerEmail($inscription, $this->auteur(), $modeles, $entite);
                } catch (RegleMetierException $erreur) {
                    if ($erreur->getMessage() !== ServiceImpayes::SANS_ADRESSE) {
                        throw $erreur;
                    }
                    $sansAdresse[(int) $id] = $inscription->eleve->nomComplet();

                    continue;
                }
                $previews[(int) $id] = [
                    'destinataire' => $message['adresse'],
                    'nom' => $inscription->eleve->nomComplet(),
                    'montant' => $message['montant'],
                    'date_limite' => $message['date_limite']->format('d/m/Y'),
                    'message' => $message['message'],
                ];
            }
        } catch (RegleMetierException $erreur) {
            $this->addError('selection', $erreur->getMessage());

            return;
        }

        $this->previsualisation = $previews;
        $this->sansAdresse = $sansAdresse;
        $this->resetErrorBag('selection');
    }

    public function envoyer(
        ServiceImpayes $impayes,
        ModelesMessages $modeles,
        Messagerie $messagerie,
        EntiteCourante $entite,
    ): void {
        $this->authorize('impayes.relancer');
        if ($this->previsualisation === []) {
            $this->addError('envoi', 'Aucun e-mail à envoyer : préparez un aperçu, ou imprimez les lettres.');

            return;
        }

        $erreurs = [];
        $apercusRestants = [];
        $messages = [];
        $annee = AnneeScolaire::active();
        if ($annee === null) {
            $this->addError('envoi', 'Aucune année scolaire active. Activez une année dans Paramètres avant d’envoyer une relance.');

            return;
        }
        foreach ($this->previsualisation as $id => $apercu) {
            $inscription = Inscription::query()
                ->actives()
                ->where('annee_scolaire_id', $annee->id)
                ->find((int) $id);
            if ($inscription === null) {
                $erreurs[] = $apercu['nom'].': l’inscription n’est plus active.';
                $apercusRestants[$id] = $apercu;

                continue;
            }

            try {
                $relance = $impayes->envoyerEmail($inscription, $this->auteur(), $apercu['message'], $modeles, $messagerie, $entite);
                $messages[] = $relance->message_sortant_id;
            } catch (RegleMetierException $erreur) {
                $erreurs[] = $apercu['nom'].': '.$erreur->getMessage();
                $apercusRestants[$id] = $apercu;
            }
        }

        if ($messages !== []) {
            // Les premières partent pendant l'action, les autres juste après la page : on annonce ce qui est vraiment parti.
            $parties = MessageSortant::query()->whereKey($messages)->where('statut', MessageSortant::ENVOYE)->count();
            $attente = count($messages) - $parties;
            $this->dispatch('notifier', message: $attente === 0
                ? "$parties relance(s) envoyée(s)."
                : "$parties relance(s) envoyée(s), $attente en cours d’envoi.");
        }
        if ($erreurs !== []) {
            $this->addError('envoi', implode(' ', $erreurs));
            $this->previsualisation = $apercusRestants;
        } else {
            $this->previsualisation = [];
            // Les familles sans adresse restent cochées : leurs lettres s'impriment ensuite.
            $this->inscriptionsSelectionnees = array_keys($this->sansAdresse);
            $this->resetErrorBag('envoi');
        }
    }

    /** D21 : lettres PDF pour les familles sans adresse e-mail repérées dans l'aperçu. */
    public function lettresSansAdresse(ServiceImpayes $impayes, EntiteCourante $entite)
    {
        $this->inscriptionsSelectionnees = array_keys($this->sansAdresse);
        $reponse = $this->telechargerLettres($impayes, $entite);
        if ($reponse !== null) {
            $this->sansAdresse = [];
        }

        return $reponse;
    }

    /** FIN-10 : lettres de relance en PDF, une par élève coché, inscrites dans l'historique. */
    public function telechargerLettres(ServiceImpayes $impayes, EntiteCourante $entite)
    {
        $this->authorize('impayes.relancer');
        if ($this->inscriptionsSelectionnees === []) {
            $this->addError('selection', 'Cochez au moins un élève à relancer.');

            return null;
        }

        try {
            $pdf = $impayes->lettres(array_map('intval', $this->inscriptionsSelectionnees), $this->auteur(), $entite);
        } catch (RegleMetierException $erreur) {
            $this->addError('selection', $erreur->getMessage());

            return null;
        }

        $this->inscriptionsSelectionnees = [];
        $this->dispatch('notifier', message: 'Lettres prêtes à imprimer ; les relances sont inscrites dans l’historique.');

        return response()->streamDownload(fn () => print ($pdf), 'relances-'.now()->format('Ymd-His').'.pdf', ['Content-Type' => 'application/pdf']);
    }

    public function annulerApercu(): void
    {
        $this->previsualisation = [];
        $this->sansAdresse = [];
        $this->resetErrorBag('envoi');
        $this->resetErrorBag('selection');
    }

    /**
     * Inscriptions de l'année en cours à relancer dans la liste affichée ; un élève parti ne se relance pas.
     *
     * @return list<int>
     */
    private function relancables(SuiviPaiements $suivi): array
    {
        if ($this->vue !== 'dettes') {
            return in_array($this->vue, ['en_retard', 'tous'], true) ? $suivi->aRelancer($this->annee(), $this->filtres()) : [];
        }

        return array_values($this->inscriptionsActuelles($suivi->arrieres($this->filtresDettes())->where('inscrit', true)->pluck('eleve_id')->all()));
    }

    /**
     * @param  array<int, int>  $eleveIds
     * @return array<int, int> élève => son inscription de l'année en cours
     */
    private function inscriptionsActuelles(array $eleveIds): array
    {
        return Inscription::query()->actives()->where('annee_scolaire_id', AnneeScolaire::active()->id ?? 0)
            ->whereIn('eleve_id', $eleveIds)->pluck('id', 'eleve_id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return array<string, mixed> */
    private function choixPaiements(): array
    {
        return ['q' => $this->recherche, 'niveau' => $this->niveau, 'classe' => $this->classe, 'frais' => $this->frais, 'inscrit' => $this->inscrit,
            'situation' => in_array($this->vue, ['tous', 'dettes'], true) ? '' : $this->vue, 'retard' => $this->retard, 'du' => $this->du, 'au' => $this->au];
    }

    /** @return array<string, mixed> */
    private function choixDettes(): array
    {
        return ['q' => $this->recherche, 'origine' => $this->origine, 'inscrit' => $this->inscrit, 'paiement' => $this->paiement, 'anciennete' => $this->anciennete];
    }

    /** @return FiltresEcheanciers */
    private function filtres(): array
    {
        return SuiviPaiements::filtresEcheanciers($this->choixPaiements());
    }

    /** @return FiltresArrieres */
    private function filtresDettes(): array
    {
        return SuiviPaiements::filtresArrieres($this->choixDettes());
    }

    public function render(SuiviPaiements $suivi)
    {
        $annee = $this->annee();
        $active = AnneeScolaire::active();
        $enDettes = $this->vue === 'dettes';
        $filtres = $this->filtres();
        $dettes = $suivi->arrieres($enDettes ? $this->filtresDettes() : SuiviPaiements::filtresArrieres(['q' => $this->recherche]));
        $classes = Classe::query()->where('annee_scolaire_id', $annee->id ?? 0)->get();
        $relancables = Auth::user()?->can('impayes.relancer') ? $this->relancables($suivi) : [];
        $choix = $enDettes ? $this->choixDettes() : ['annee' => $annee?->id] + $this->choixPaiements();

        if ($enDettes) {
            $page = min($this->getPage(), max(1, (int) ceil($dettes->count() / self::PAR_PAGE)));
            $pagination = new LengthAwarePaginator($suivi->completer($dettes->forPage($page, self::PAR_PAGE)->values()), $dettes->count(), self::PAR_PAGE, $page);
            $lignes = $pagination->items();
        } else {
            $pagination = $suivi->echeanciers($annee, $filtres)->paginate(self::PAR_PAGE);
            $lignes = array_map($suivi->ligne(...), $pagination->items());
        }

        return view('livewire.finances.paiements-eleves', [
            'annee' => $annee,
            'annees' => $this->anneesProposees(),
            'active' => $active,
            'enDettes' => $enDettes,
            'pagination' => $pagination,
            'lignes' => $lignes,
            // Les grands chiffres ne changent pas quand on passe de « En retard » à « Tous ».
            'totaux' => $suivi->totaux($annee, ['situation' => '', 'retard' => ''] + $filtres),
            'compteurs' => $suivi->compteurs($annee, $filtres) + ['dettes' => $dettes->count()],
            'totalDettes' => ['reste' => (int) $dettes->sum('reste'), 'inscrits' => (int) $dettes->where('inscrit', true)->sum('reste'), 'partis' => (int) $dettes->where('inscrit', false)->sum('reste')],
            // Dette d'années passées d'un élève de la liste : dite sur sa ligne, comptée à part.
            'anciennes' => $enDettes || $annee?->id !== $active?->id ? collect() : $dettes->where('inscrit', true)->pluck('reste', 'eleve_id'),
            'actuelles' => $enDettes ? $this->inscriptionsActuelles(array_column($lignes, 'eleve_id')) : [],
            'tranches' => ! $enDettes && $this->ouverte && collect($pagination->items())->contains('id', $this->ouverte) ? $suivi->tranches([$this->ouverte], $filtres) : collect(),
            'niveaux' => Niveau::query()->whereKey($classes->pluck('niveau_id')->unique()->all())->orderBy('ordre')->get(),
            'classes' => $classes->when($this->niveau, fn ($c) => $c->where('niveau_id', $this->niveau))->sortBy('nom', SORT_NATURAL)->values(),
            'types' => TypeFrais::query()->actifs()->get(),
            'nombreARelancer' => count($relancables),
            'relancables' => array_flip($relancables),
            'peutEncaisser' => Auth::user()?->can('caisse.gerer') && Auth::user()->can('encaissements.creer'),
            'filtre' => array_filter(['situation' => ''] + ($enDettes ? $this->filtresDettes() : $filtres)) !== [],
            // Filtres repliés sous « Plus de filtres » : combien sont en service.
            'filtresCaches' => count(array_filter($enDettes ? [$this->origine, $this->inscrit, $this->paiement, $this->anciennete]
                : [$this->niveau, $this->frais, $this->inscrit, $this->retard, $this->du, $this->au])),
            'exportParametres' => array_filter($choix),
            'relances' => Relance::query()->with(['inscription.eleve', 'auteur', 'messageSortant'])->orderByDesc('cree_le')->limit(20)->get(),
        ]);
    }

    private function auteur(): User
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }

        return $utilisateur;
    }
}
