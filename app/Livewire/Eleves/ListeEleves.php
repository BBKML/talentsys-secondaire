<?php

namespace App\Livewire\Eleves;

use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Services\RechercheEleves;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Livewire\Concerns\ChoisitUneAnnee;
use App\Livewire\Concerns\Pagine;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Élèves de l'année, par classe : l'annuaire consulté par tous les rôles. */
#[Title('Élèves')]
class ListeEleves extends Component
{
    use ChoisitUneAnnee;
    use Pagine;

    #[Url(as: 'q', except: '')]
    public string $recherche = '';

    #[Url(except: null)]
    public ?int $classe = null;

    #[Url(except: false)]
    public bool $partis = false;

    public function updated(string $propriete): void
    {
        if (in_array($propriete, ['recherche', 'classe', 'partis', 'anneeId'], true)) {
            $this->resetPage();
        }
    }

    public function render(RechercheEleves $recherche)
    {
        $annee = $this->annee();

        $inscriptions = Inscription::query()
            ->with(['eleve', 'classe'])
            ->where('annee_scolaire_id', $annee->id ?? 0)
            ->when(! $this->partis, fn ($q) => $q->where('etat', EtatInscription::Active))
            ->when($this->classe, fn ($q) => $q->where('classe_id', $this->classe))
            ->when(trim($this->recherche) !== '', fn ($q) => $q->whereHas('eleve', fn ($e) => $recherche->filtrer($e, $this->recherche)))
            ->join('eleves', 'eleves.id', '=', 'inscriptions.eleve_id')
            ->orderBy('eleves.nom')->orderBy('eleves.prenoms')
            ->select('inscriptions.*')
            ->paginate(50);

        return view('livewire.eleves.liste', [
            'annee' => $annee,
            'annees' => $this->anneesProposees(),
            'inscriptions' => $inscriptions,
            'classes' => Classe::query()->where('annee_scolaire_id', $annee->id ?? 0)->orderBy('nom')->get(['id', 'nom']),
        ]);
    }
}
