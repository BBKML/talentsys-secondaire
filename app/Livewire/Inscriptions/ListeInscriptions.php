<?php

namespace App\Livewire\Inscriptions;

use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Services\Inscriptions;
use App\Domaine\Eleves\Services\RechercheEleves;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Livewire\Concerns\ChoisitUneAnnee;
use App\Livewire\Concerns\Pagine;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Inscriptions de l'année (secrétariat) : suivi, dossiers incomplets, accès à l'inscription. */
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

    public function updated(string $propriete): void
    {
        if (in_array($propriete, ['recherche', 'classe', 'incomplets', 'anneeId'], true)) {
            $this->resetPage();
        }
    }

    public function render(RechercheEleves $recherche)
    {
        $annee = $this->annee();
        $base = Inscription::query()->where('annee_scolaire_id', $annee->id ?? 0);

        $inscriptions = (clone $base)
            ->with(['eleve', 'classe'])
            ->when($this->classe, fn ($q) => $q->where('classe_id', $this->classe))
            ->when($this->incomplets, fn ($q) => $q->where('dossier_complet', false))
            ->when(trim($this->recherche) !== '', fn ($q) => $q->whereHas('eleve', fn ($e) => $recherche->filtrer($e, $this->recherche)))
            ->orderByDesc('id')
            ->paginate(50);

        return view('livewire.inscriptions.liste', [
            'annee' => $annee,
            'annees' => $this->anneesProposees(),
            'inscriptions' => $inscriptions,
            'manquantes' => app(Inscriptions::class)->piecesManquantes($inscriptions->items()),
            'classes' => Classe::query()->where('annee_scolaire_id', $annee->id ?? 0)->orderBy('nom')->get(['id', 'nom']),
            'compteurs' => [
                'inscrits' => (clone $base)->actives()->count(),
                'nouveaux' => (clone $base)->actives()->where('type', '!=', 'reinscription')->count(),
                'incomplets' => (clone $base)->actives()->where('dossier_complet', false)->count(),
            ],
        ]);
    }
}
