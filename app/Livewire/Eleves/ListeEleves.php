<?php

namespace App\Livewire\Eleves;

use App\Domaine\Eleves\Services\AnnuaireEleves;
use App\Domaine\Eleves\Services\Inscriptions;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Livewire\Concerns\ChoisitUneAnnee;
use App\Livewire\Concerns\Pagine;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Élèves de l'année : l'annuaire consulté par tous les rôles. Recherche, filtres (niveau, classe,
 * sexe, situation : inscrits, partis par motif, anciens élèves), exports Excel et PDF.
 */
#[Title('Élèves')]
class ListeEleves extends Component
{
    use ChoisitUneAnnee;
    use Pagine;

    #[Url(as: 'q', except: '')]
    public string $recherche = '';

    #[Url(except: null)]
    public ?int $classe = null;

    #[Url(except: null)]
    public ?int $niveau = null;

    #[Url(except: '')]
    public string $sexe = '';

    #[Url(except: 'inscrits')]
    public string $statut = 'inscrits';

    public function updated(string $propriete): void
    {
        if (in_array($propriete, ['recherche', 'classe', 'niveau', 'sexe', 'statut', 'anneeId'], true)) {
            $this->resetPage();
        }
        // Un niveau choisi écarte une classe d'un autre niveau.
        if ($propriete === 'niveau' && $this->classe !== null && $this->niveau !== null
            && ! Classe::query()->whereKey($this->classe)->where('niveau_id', $this->niveau)->exists()) {
            $this->classe = null;
        }
    }

    public function render(AnnuaireEleves $annuaire)
    {
        $annee = $this->annee();
        $filtres = ['recherche' => $this->recherche, 'niveau' => $this->niveau, 'classe' => $this->classe, 'sexe' => $this->sexe, 'statut' => $this->statut];
        $classes = Classe::query()->where('annee_scolaire_id', $annee->id ?? 0)->orderBy('nom')->get(['id', 'nom', 'niveau_id']);

        $inscriptions = $annuaire->requete($annee, $filtres)->with('eleve.compte')->paginate(50);

        return view('livewire.eleves.liste', [
            'annee' => $annee,
            'annees' => $this->anneesProposees(),
            'inscriptions' => $inscriptions,
            'manquantes' => app(Inscriptions::class)->piecesManquantes($inscriptions->items()),
            'suggestions' => $annee === null ? collect() : $annuaire->suggestions($annee, $filtres, $inscriptions->total()),
            'classes' => $this->niveau ? $classes->where('niveau_id', $this->niveau)->values() : $classes,
            'niveaux' => Niveau::query()->whereIn('id', $classes->pluck('niveau_id')->unique())->orderBy('ordre')->get(['id', 'libelle']),
            'exportParametres' => array_filter([
                'annee' => $annee?->id, 'q' => $this->recherche, 'niveau' => $this->niveau, 'classe' => $this->classe,
                'sexe' => $this->sexe, 'statut' => $this->statut === 'inscrits' ? null : $this->statut,
            ]),
        ]);
    }
}
