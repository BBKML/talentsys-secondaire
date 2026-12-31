<?php

namespace App\Livewire\Evaluations;

use App\Domaine\Evaluations\Services\PvNotes;
use App\Domaine\Evaluations\Services\StatistiquesResultats;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Periode;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * « Résultats » (EVA-13, EVA-14) : statistiques par classe, matière et enseignant,
 * tableau d'honneur, palmarès par niveau, sur les bulletins validés ; PV de notes de chaque classe.
 */
#[Title('Résultats')]
class ResultatsOfficiels extends Component
{
    /** Identifiant de période, ou « annee » pour les résultats annuels. */
    #[Url(except: '')]
    public string $periode = '';

    #[Url(except: null)]
    public ?int $niveau = null;

    public function mount(): void
    {
        $this->authorize('resultats.voir');
    }

    public function render(StatistiquesResultats $statistiques, PvNotes $pv)
    {
        $annee = AnneeScolaire::active();
        $periodes = $annee ? Periode::query()->where('annee_scolaire_id', $annee->id)->orderBy('ordre')->get() : collect();
        if ($periodes->isNotEmpty() && $this->periode !== 'annee' && ! $periodes->contains('id', (int) $this->periode)) {
            $this->periode = (string) $periodes->first()->id;
        }
        $annuel = $this->periode === 'annee';
        $periode = $annuel ? null : $periodes->firstWhere('id', (int) $this->periode);
        $bulletins = $annee && ($annuel || $periode) ? $statistiques->bulletins($annee, $periode, $this->niveau) : collect();
        $entiteId = (int) ($bulletins->first()->entite_id ?? 0);

        return view('livewire.evaluations.resultats', [
            'annee' => $annee,
            'periodes' => $periodes,
            'annuel' => $annuel,
            'niveaux' => Niveau::query()->orderBy('ordre')->get(),
            'classes' => $bulletins->isEmpty() ? [] : $statistiques->parClasse($bulletins, $entiteId),
            'matieres' => $bulletins->isEmpty() || $annuel ? [] : $statistiques->parMatiere($bulletins, $entiteId),
            'enseignants' => $bulletins->isEmpty() || $annuel ? [] : $statistiques->parEnseignant($bulletins, $entiteId),
            // PV de notes : toutes les classes, y compris celles dont le conseil n'est pas tenu (provisoire).
            'pvNotes' => $annee && ($annuel || $periode) && Gate::allows('resultats.exporter') ? $pv->classes($annee->id, $periode, $this->niveau) : [],
            'parametresPdf' => ['periode' => $this->periode, 'niveau' => $this->niveau],
        ]);
    }
}
