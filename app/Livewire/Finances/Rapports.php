<?php

namespace App\Livewire\Finances;

use App\Domaine\Finances\Modeles\TypeFrais;
use App\Domaine\Finances\Services\RapportsFinanciers;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Rapports financiers (FIN-13) : à l'écran, imprimables, exportables en Excel (FIN-14). */
#[Title('Rapports financiers')]
class Rapports extends Component
{
    #[Url(except: 'encaissements')]
    public string $rapport = 'encaissements';

    #[Url(except: '')]
    public string $du = '';

    #[Url(except: '')]
    public string $au = '';

    #[Url(except: null)]
    public ?int $session = null;

    #[Url(except: 30)]
    public int $jours = 30;

    /** Élèves qui doivent : une classe, ou toutes. */
    #[Url(except: null)]
    public ?int $classe = null;

    /** Élèves qui doivent : « echu » (en retard à ce jour) ou « reste » (tout le reste de l'année). */
    #[Url(except: 'echu')]
    public string $dette = 'echu';

    /** Élèves qui doivent : un type de frais, ou tous. */
    #[Url(except: null)]
    public ?int $frais = null;

    public function mount(): void
    {
        $this->authorize('rapports.finances');
        if (! array_key_exists($this->rapport, RapportsFinanciers::RAPPORTS)) {
            $this->rapport = 'encaissements';
        }
        $this->du = $this->du ?: now()->startOfMonth()->toDateString();
        $this->au = $this->au ?: now()->toDateString();
    }

    /** @return array<string, int|string|null> */
    private function parametres(): array
    {
        return array_filter([
            'rapport' => $this->rapport, 'du' => $this->du, 'au' => $this->au,
            'session' => $this->rapport === 'journal' ? $this->session : null,
            'jours' => $this->rapport === 'echeances' ? $this->jours : null,
            'classe' => $this->rapport === 'debiteurs' ? $this->classe : null,
            'dette' => $this->rapport === 'debiteurs' && $this->dette === 'reste' ? 'reste' : null,
            'frais' => $this->rapport === 'debiteurs' ? $this->frais : null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    public function render(RapportsFinanciers $rapports)
    {
        if (! array_key_exists($this->rapport, RapportsFinanciers::RAPPORTS)) {
            $this->rapport = 'encaissements';
        }
        $sessions = $this->rapport === 'journal' ? $rapports->sessionsRecentes() : collect();
        if ($this->rapport === 'journal' && $this->session === null) {
            $this->session = $sessions->first()?->id;
        }

        return view('livewire.finances.rapports', [
            'rapports' => RapportsFinanciers::RAPPORTS,
            'resultat' => $rapports->rapport($this->rapport, ['du' => $this->du, 'au' => $this->au, 'session' => $this->session, 'jours' => $this->jours,
                'classe' => $this->classe, 'dette' => $this->dette, 'frais' => $this->frais], AnneeScolaire::active()),
            'types' => $this->rapport === 'debiteurs' ? TypeFrais::query()->actifs()->get() : collect(),
            'classes' => $this->rapport === 'debiteurs' && ($annee = AnneeScolaire::active())
                ? Classe::query()->where('annee_scolaire_id', $annee->id)->where('archivee', false)->get()->sortBy('nom', SORT_NATURAL)->values() : collect(),
            'sessions' => $sessions,
            'parametres' => $this->parametres(),
        ]);
    }
}
