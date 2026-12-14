<?php

namespace App\Livewire\VieScolaire;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\VieScolaire\Modeles\MotParent;
use App\Domaine\VieScolaire\Services\MotsParents;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Carnet de correspondance')]
class CarnetCorrespondance extends Component
{
    #[Locked]
    public int $eleveId;

    public string $objet = '';

    public string $contenu = '';

    #[Locked]
    public ?int $motAImprimer = null;

    public function mount(int $eleve): void
    {
        $this->authorize('mots-parents.creer');
        $this->eleveId = Eleve::query()->visibles()->findOrFail($eleve)->id;
    }

    public function ecrire(MotsParents $mots): void
    {
        $this->authorize('mots-parents.creer');
        $this->validate([
            'objet' => ['required', 'string', 'max:150'],
            'contenu' => ['required', 'string', 'max:5000'],
        ], [
            'objet.required' => 'Indiquez un objet.',
            'contenu.required' => 'Saisissez le message.',
        ]);

        $inscription = Inscription::query()->actives()->where('eleve_id', $this->eleveId)->latest('annee_scolaire_id')->firstOrFail();
        try {
            $mot = $mots->ecrire($inscription, $this->objet, $this->contenu, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('carnet', $erreur->getMessage());

            return;
        }

        $this->objet = '';
        $this->contenu = '';
        $this->dispatch('notifier', message: $mot->message_sortant_id !== null
            ? 'Mot publié sur le portail et mis en envoi par e-mail.'
            : 'Mot publié sur le portail. La famille n’a pas d’adresse e-mail : imprimez-le pour le carnet.');
        $this->dispatch('mot-enregistre', id: $mot->id);
    }

    public function fermerPanneau(): void
    {
        $this->motAImprimer = null;
    }

    private function auteur(): User
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }

        return $utilisateur;
    }

    public function render(MotsParents $mots)
    {
        $inscription = Inscription::query()->actives()->with(['eleve', 'classe', 'anneeScolaire'])
            ->where('eleve_id', $this->eleveId)->latest('annee_scolaire_id')->firstOrFail();
        abort_unless($mots->peutAcceder($inscription, $this->auteur()), 403);

        return view('livewire.vie-scolaire.carnet-correspondance', [
            'inscription' => $inscription,
            'mots' => MotParent::query()->where('inscription_id', $inscription->id)->with('auteur')
                ->orderByDesc('cree_le')->limit(100)->get(),
            'motImprime' => $this->motAImprimer === null ? null : MotParent::query()
                ->where('inscription_id', $inscription->id)->find($this->motAImprimer),
        ]);
    }
}
