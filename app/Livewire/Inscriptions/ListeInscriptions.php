<?php

namespace App\Livewire\Inscriptions;

use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Services\Inscriptions;
use App\Domaine\Eleves\Services\RegistreInscriptions;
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

    public function render(RegistreInscriptions $registre, ComptesEleves $comptes)
    {
        $annee = $this->annee();
        $base = Inscription::query()->where('annee_scolaire_id', $annee->id ?? 0);

        $inscriptions = $registre->requete($annee, ['recherche' => $this->recherche, 'classe' => $this->classe,
            'incomplets' => $this->incomplets, 'nonConfirmees' => $this->nonConfirmees])->orderByDesc('id')->paginate(50);

        return view('livewire.inscriptions.liste', [
            'annee' => $annee,
            'annees' => $this->anneesProposees(),
            'inscriptions' => $inscriptions,
            // Les fichiers reprennent l'année et les filtres de l'écran.
            'exportParametres' => array_filter(['annee' => $annee?->id, 'q' => trim($this->recherche), 'classe' => $this->classe,
                'incomplets' => (int) $this->incomplets, 'nonConfirmees' => (int) $this->nonConfirmees]),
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
