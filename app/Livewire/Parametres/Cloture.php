<?php

namespace App\Livewire\Parametres;

use App\Domaine\Socle\Enums\EtatAnnee;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\ClotureAnnee;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Clôture de l'année (SOC-16, P-ADM-2) : contrôles de tous les établissements (RG-SOC-06),
 * aperçu des chiffres de chacun, puis clôture avec un motif facultatif. Les rapports produits
 * restent téléchargeables ici, version par version.
 */
#[Title('Clôture de l’année')]
class Cloture extends Component
{
    public AnneeScolaire $annee;

    public string $motif = '';

    public function mount(AnneeScolaire $annee): void
    {
        $this->authorize('annees.cloturer');
        $this->annee = $annee;
    }

    public function cloturer(ClotureAnnee $cloture): void
    {
        $this->authorize('annees.cloturer');
        $this->validate(['motif' => ['nullable', 'string', 'max:500']]);

        try {
            $rapports = $cloture->cloturer($this->annee, Auth::user(), $this->motif);
        } catch (RegleMetierException $erreur) {
            $this->addError('cloture', $erreur->getMessage());

            return;
        }

        $this->annee->refresh();
        $this->motif = '';
        $this->dispatch('notifier', message: 'Année '.$this->annee->libelle.' clôturée : '.count($rapports).' rapport(s) de fin d’année produit(s).');
    }

    public function render(ClotureAnnee $cloture, EntiteCourante $entiteCourante)
    {
        $active = $this->annee->etat === EtatAnnee::Active;
        $controles = $active ? collect($cloture->controles($this->annee)) : collect();
        $entites = $entiteCourante->sansCloisonnement(fn () => Entite::query()->actives()->orderBy('id')->get());

        return view('livewire.parametres.cloture', [
            'active' => $active,
            'controles' => $controles,
            'bloquants' => $controles->where('niveau', ClotureAnnee::BLOQUANT)->count(),
            'apercus' => $active ? $entites->mapWithKeys(fn (Entite $e) => [$e->nom => $cloture->donnees($this->annee, $e->id)])->all() : [],
            'rapports' => $cloture->rapports($this->annee),
        ]);
    }
}
