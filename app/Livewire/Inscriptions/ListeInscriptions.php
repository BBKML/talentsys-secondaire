<?php

namespace App\Livewire\Inscriptions;

use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Services\Inscriptions;
use App\Domaine\Eleves\Services\RechercheEleves;
use App\Domaine\Finances\Services\ComptesEleves;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Livewire\Concerns\ChoisitUneAnnee;
use App\Livewire\Concerns\Pagine;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Inscriptions de l'année (secrétariat) : suivi, dossiers incomplets, accès à l'inscription.
 * Une inscription est confirmée quand le frais d'inscription est payé (décision du 25/12/2026).
 */
#[Title('Inscriptions')]
class ListeInscriptions extends Component
{
    use ChoisitUneAnnee;
    use Pagine;

    #[Url(as: 'q', except: '')]
    public string $recherche = '';

    #[Url(except: null)]
    public ?int $classe = null;

    #[Url(except: false)]
    public bool $incomplets = false;

    #[Url(except: false)]
    public bool $nonConfirmees = false;

    public function updated(string $propriete): void
    {
        if (in_array($propriete, ['recherche', 'classe', 'incomplets', 'nonConfirmees', 'anneeId'], true)) {
            $this->resetPage();
        }
    }

    public function render(RechercheEleves $recherche, ComptesEleves $comptes)
    {
        $annee = $this->annee();
        $base = Inscription::query()->where('annee_scolaire_id', $annee->id ?? 0);

        $inscriptions = (clone $base)
            ->with(['eleve', 'classe'])
            ->when($this->classe, fn ($q) => $q->where('classe_id', $this->classe))
            ->when($this->incomplets, fn ($q) => $q->where('dossier_complet', false))
            ->when($this->nonConfirmees, fn ($q) => $q->nonConfirmees())
            ->when(trim($this->recherche) !== '', fn ($q) => $q->whereHas('eleve', fn ($e) => $recherche->filtrer($e, $this->recherche)))
            ->orderByDesc('id')
            ->paginate(50);

        return view('livewire.inscriptions.liste', [
            'annee' => $annee,
            'annees' => $this->anneesProposees(),
            'inscriptions' => $inscriptions,
            'manquantes' => app(Inscriptions::class)->piecesManquantes($inscriptions->items()),
            'fraisInscription' => $comptes->restesFraisInscription(array_map(fn (Inscription $i) => $i->id, $inscriptions->items())),
            'classes' => Classe::query()->where('annee_scolaire_id', $annee->id ?? 0)->orderBy('nom')->get(['id', 'nom']),
            'compteurs' => [
                'inscrits' => (clone $base)->actives()->count(),
                'nouveaux' => (clone $base)->actives()->where('type', '!=', 'reinscription')->count(),
                'incomplets' => (clone $base)->actives()->where('dossier_complet', false)->count(),
                'nonConfirmees' => (clone $base)->actives()->nonConfirmees()->count(),
            ],
        ]);
    }
}
