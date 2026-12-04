<?php

namespace App\Livewire\Sauvegardes;

use App\Domaine\Socle\Modeles\Sauvegarde;
use App\Domaine\Socle\Sauvegardes\LancerSauvegarde;
use App\Domaine\Socle\Sauvegardes\OutilsMysql;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Sauvegardes')]
class ListeSauvegardes extends Component
{
    /** Une demande vient d'être faite : la page se met à jour toute seule. */
    public bool $demandee = false;

    public function lancer(): void
    {
        $this->authorize('sauvegardes.lancer');

        if (Sauvegarde::query()->where('statut', Sauvegarde::EN_COURS)->exists()) {
            $this->dispatch('notifier', ton: 'erreur', message: 'Une sauvegarde est déjà en cours.');

            return;
        }

        LancerSauvegarde::dispatch(Auth::id());
        $this->demandee = true;
        $this->dispatch('notifier', message: 'Sauvegarde demandée : elle démarre dans moins d’une minute.');
    }

    public function render(OutilsMysql $outils)
    {
        $sauvegardes = Sauvegarde::query()->with('auteur')->latest('demarree_le')->limit(40)->get();
        $enCours = $sauvegardes->contains('statut', Sauvegarde::EN_COURS);

        if ($this->demandee && ! $enCours && $sauvegardes->first()?->demarree_le?->greaterThan(now()->subMinutes(2))) {
            $this->demandee = false;
        }

        return view('livewire.sauvegardes.liste', [
            'sauvegardes' => $sauvegardes,
            'actualiser' => $enCours || $this->demandee,
            'mysqldumpTrouve' => $outils->chemin('mysqldump') !== null,
            'dossier' => config('talensys.general.sauvegarde.dossier'),
            'copieExterne' => config('talensys.general.sauvegarde.copie_externe'),
            'chiffrement' => (bool) config('talensys.general.sauvegarde.mot_de_passe'),
            'retention' => config('talensys.general.sauvegarde.retention'),
        ]);
    }
}
