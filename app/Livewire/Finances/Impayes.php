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
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Livewire\Concerns\EnvoieParWhatsApp;
use App\Livewire\Concerns\Pagine;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Impayés')]
class Impayes extends Component
{
    use EnvoieParWhatsApp;
    use Pagine;

    /** Élèves affichés par page : 700 lignes d'un coup ralentissaient la page. */
    private const PAR_PAGE = 50;

    public string $classeId = '';

    public string $anciennete = 'toutes';

    /** Un type de frais, ou tous (demande du responsable, 17/12/2026). */
    public string $typeFraisId = '';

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

    public function updatedClasseId(): void
    {
        $this->resetPage();
    }

    public function updatedTypeFraisId(): void
    {
        $this->resetPage();
    }

    public function updatedAnciennete(): void
    {
        $this->resetPage();
        if (! \in_array($this->anciennete, ['toutes', '0-30', '31-60', 'plus-60'], true)) {
            $this->anciennete = 'toutes';
            $this->addError('anciennete', 'Choisissez une ancienneté proposée dans la liste.');

            return;
        }

        $this->resetErrorBag('anciennete');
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

    public function render(ServiceImpayes $impayes)
    {
        $annee = AnneeScolaire::active();

        $types = TypeFrais::query()->actifs()->get();
        $frais = $this->typeFraisId !== '' ? $types->firstWhere('id', (int) $this->typeFraisId) : null;
        $toutes = $impayes->liste($this->classeId !== '' ? (int) $this->classeId : null, $this->anciennete, $frais?->id);
        $page = min($this->getPage(), max(1, (int) ceil($toutes->count() / self::PAR_PAGE)));

        return view('livewire.finances.impayes', [
            'lignes' => new LengthAwarePaginator($toutes->forPage($page, self::PAR_PAGE)->values(), $toutes->count(), self::PAR_PAGE, $page),
            'totalEchu' => $toutes->sum('total'),
            'types' => $types,
            'fraisChoisi' => $frais,
            'classes' => $annee === null ? collect() : Classe::query()
                ->where('annee_scolaire_id', $annee->id)->orderBy('nom')->get(),
            'relances' => Relance::query()->with(['inscription.eleve', 'auteur', 'messageSortant'])
                ->orderByDesc('cree_le')->limit(20)->get(),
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
