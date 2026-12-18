<?php

namespace App\Livewire\Eleves;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Finances\Enums\EtatObligation;
use App\Domaine\Finances\Enums\ModeRemise;
use App\Domaine\Finances\Enums\StatutEcheancier;
use App\Domaine\Finances\Enums\StatutRemise;
use App\Domaine\Finances\Enums\TypeRemise;
use App\Domaine\Finances\Modeles\Echeancier;
use App\Domaine\Finances\Modeles\Encaissement;
use App\Domaine\Finances\Modeles\Obligation;
use App\Domaine\Finances\Modeles\Relance;
use App\Domaine\Finances\Modeles\TypeFrais;
use App\Domaine\Finances\Services\ComptesEleves;
use App\Domaine\Finances\Services\Echeanciers;
use App\Domaine\Finances\Services\Encaissements;
use App\Domaine\Finances\Services\Obligations;
use App\Domaine\Finances\Services\Remises;
use App\Domaine\Finances\Services\Tarifs;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Section Finances de la fiche élève (FIN-04, FIN-05, FIN-13) : relevé de
 * compte, frais et échéances, remises ; ajout et annulation d'un frais.
 */
class FinancesEleve extends Component
{
    #[Locked]
    public int $inscriptionId;

    /** null, remise, ajout ou annulation */
    public ?string $panneau = null;

    #[Locked]
    public ?int $obligationId = null;

    /** @var array{type?: string, mode?: string, valeur?: string, motif?: string} */
    public array $remise = [];

    public ?int $typeAjoute = null;

    public string $motif = '';

    /** @var list<array{date_limite: string, montant: string}> */
    public array $echeancier = [];

    #[Locked]
    public ?int $paiementId = null;

    public function mount(int $inscriptionId): void
    {
        $this->authorize('finances.voir');
        $this->inscriptionId = $inscriptionId;
    }

    public function ouvrirRemise(int $obligationId): void
    {
        $this->authorize('remises.demander');
        $this->ouvrir('remise', $obligationId);
        $this->remise = ['type' => TypeRemise::Bourse->value, 'mode' => ModeRemise::Pourcentage->value, 'valeur' => '', 'motif' => ''];
    }

    public function demanderRemise(Remises $remises): void
    {
        $this->authorize('remises.demander');
        $this->executer(function () use ($remises) {
            $remise = $remises->demander(
                $this->obligation(),
                TypeRemise::tryFrom((string) ($this->remise['type'] ?? '')) ?? throw new RegleMetierException('Choisissez le type de remise.'),
                ModeRemise::tryFrom((string) ($this->remise['mode'] ?? '')) ?? throw new RegleMetierException('Choisissez pourcentage ou montant.'),
                (string) ($this->remise['valeur'] ?? ''),
                (string) ($this->remise['motif'] ?? ''),
                $this->auteur(),
            );

            return $remise->statut === StatutRemise::Validee
                ? 'Remise appliquée : elle est répartie sur les échéances restantes.'
                : 'Remise demandée : elle s’appliquera après validation par la direction.';
        });
    }

    public function ouvrirAjout(): void
    {
        $this->authorize('obligations.modifier');
        $this->ouvrir('ajout');
        $this->typeAjoute = null;
    }

    public function ajouterFrais(Obligations $obligations): void
    {
        $this->authorize('obligations.modifier');
        $this->executer(function () use ($obligations) {
            $type = TypeFrais::query()->find($this->typeAjoute) ?? throw new RegleMetierException('Choisissez le frais à ajouter.');
            $obligations->ajouterFrais($this->inscription(), $type, $this->auteur());

            return "Frais « {$type->libelle} » ajouté : ses échéances commencent aujourd’hui.";
        });
    }

    public function ouvrirAnnulation(int $obligationId): void
    {
        $this->authorize('obligations.modifier');
        $this->ouvrir('annulation', $obligationId);
        $this->motif = '';
    }

    public function annulerFrais(Obligations $obligations): void
    {
        $this->authorize('obligations.modifier');
        $this->executer(function () use ($obligations) {
            $obligations->annuler($this->obligation(), $this->motif);

            return 'Frais annulé.';
        });
    }

    /** FIN-10 : nouvelles dates pour le reste à payer d'un frais, validées par la direction. */
    public function ouvrirEcheancier(int $obligationId, Echeanciers $echeanciers): void
    {
        $this->authorize('obligations.modifier');
        $this->ouvrir('echeancier', $obligationId);
        $this->motif = '';
        $reste = $echeanciers->resteAPayer($this->obligation()->load('echeances'));
        $part = intdiv($reste, 3);
        $this->echeancier = [];
        foreach ([1, 2, 3] as $mois) {
            $this->echeancier[] = [
                'date_limite' => now()->addMonths($mois)->startOfMonth()->addDays(9)->toDateString(),
                'montant' => (string) ($mois === 3 ? $reste - 2 * $part : $part),
            ];
        }
    }

    public function ajouterVersement(): void
    {
        $this->echeancier[] = ['date_limite' => '', 'montant' => ''];
    }

    public function retirerVersement(int $index): void
    {
        unset($this->echeancier[$index]);
        $this->echeancier = array_values($this->echeancier);
    }

    public function proposerEcheancier(Echeanciers $echeanciers): void
    {
        $this->authorize('obligations.modifier');
        $this->executer(function () use ($echeanciers) {
            $echeanciers->proposer($this->obligation(), $this->echeancier, $this->motif, $this->auteur());

            return 'Échéancier envoyé à la direction : il s’appliquera après sa validation.';
        });
    }

    /** P-CPT-3 depuis la fiche : même règle qu'à la caisse (D6). */
    public function ouvrirAnnulationPaiement(int $encaissementId): void
    {
        $this->authorize('encaissements.annuler');
        $this->ouvrir('annulation_paiement');
        $this->paiementId = $encaissementId;
        $this->motif = '';
    }

    public function annulerPaiement(Encaissements $encaissements): void
    {
        $this->authorize('encaissements.annuler');
        $this->executer(function () use ($encaissements) {
            $paiement = Encaissement::query()->where('inscription_id', $this->inscriptionId)->findOrFail($this->paiementId);
            $demande = $encaissements->annuler($paiement, $this->motif, $this->auteur());

            return $demande === null ? 'Reçu annulé.' : 'Demande d’annulation envoyée à la direction.';
        });
    }

    public function fermerPanneau(): void
    {
        $this->panneau = null;
    }

    private function ouvrir(string $panneau, ?int $obligationId = null): void
    {
        $this->resetErrorBag();
        $this->panneau = $panneau;
        $this->obligationId = $obligationId;
    }

    /** @param  callable(): string  $action */
    private function executer(callable $action): void
    {
        try {
            $message = $action();
        } catch (RegleMetierException $erreur) {
            $this->addError('finances', $erreur->getMessage());

            return;
        }

        $this->panneau = null;
        $this->dispatch('notifier', message: $message);
    }

    private function inscription(): Inscription
    {
        return Inscription::query()->with(['classe', 'anneeScolaire', 'eleve'])->findOrFail($this->inscriptionId);
    }

    private function obligation(): Obligation
    {
        return Obligation::query()->where('inscription_id', $this->inscriptionId)->findOrFail($this->obligationId);
    }

    private function auteur(): User
    {
        $auteur = Auth::user();
        if (! $auteur instanceof User) {
            abort(403);
        }

        return $auteur;
    }

    public function render(ComptesEleves $comptes, Tarifs $tarifs)
    {
        $inscription = $this->inscription();
        $situation = $comptes->situation($inscription);
        $dus = $situation['obligations']->where('etat', EtatObligation::Active)->pluck('type_frais_id');
        $lignes = $tarifs->lignes($inscription->anneeScolaire)->groupBy('type_frais_id');

        return view('livewire.eleves.finances', [
            'inscription' => $inscription,
            'situation' => $situation,
            'modifiable' => ! $inscription->anneeScolaire->estCloturee(),
            'obligationEditee' => $this->obligationId ? $situation['obligations']->firstWhere('id', $this->obligationId) : null,
            'relances' => Relance::query()->with(['auteur', 'messageSortant'])
                ->where('inscription_id', $inscription->id)->orderByDesc('cree_le')->get(),
            // Frais facultatifs tarifés pour cet élève et pas encore dus.
            'ajoutables' => $this->panneau === 'ajout'
                ? TypeFrais::query()->actifs()->where('obligatoire', false)->whereNotIn('id', $dus)->get()
                    ->filter(fn (TypeFrais $t) => $tarifs->ligneApplicable($lignes->get($t->id, []), $inscription->classe->niveau_id, $inscription->classe->serie_id, $inscription->statut_affectation, $inscription->regime) !== null)
                    ->values()
                : collect(),
            'typesRemise' => TypeRemise::cases(),
            // Ce que chaque paiement a réglé (frais et échéance), lu par le paiement de l'élève.
            'paiements' => Encaissement::query()->with(['modePaiement', 'caissier', 'allocations.echeance.obligation'])->where('inscription_id', $inscription->id)
                ->orderByDesc('encaisse_le')->get(),
            'echeanciersEnAttente' => Echeancier::query()->whereIn('obligation_id', $situation['obligations']->pluck('id'))
                ->where('statut', StatutEcheancier::Demande)->pluck('obligation_id'),
            'paiementEdite' => $this->paiementId ? Encaissement::query()->find($this->paiementId) : null,
            'resteObligation' => $this->panneau === 'echeancier' && $this->obligationId
                ? app(Echeanciers::class)->resteAPayer($this->obligation()->load('echeances')) : 0,
        ]);
    }
}
