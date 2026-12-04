<?php

namespace App\Livewire\CahierTextes;

use App\Domaine\CahierTextes\Modeles\PageCahier;
use App\Domaine\CahierTextes\Services\CahierTextes;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\EntiteCourante;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Suivi des cahiers de textes par le censeur (ENS-02, ENS-03) : les pages d'une classe à viser,
 * les séances passées sans cahier, l'avancement des progressions.
 */
#[Title('Cahiers de textes')]
class Suivi extends Component
{
    /** cahiers | manquants | avancement */
    #[Url(except: 'cahiers')]
    public string $onglet = 'cahiers';

    #[Url(except: null)]
    public ?int $classe = null;

    public function mount(): void
    {
        $this->authorize('cahier-textes.voir');
    }

    public function viser(int $pageId, CahierTextes $cahier): void
    {
        $this->authorize('cahier-textes.viser');
        try {
            $cahier->viser(PageCahier::query()->findOrFail($pageId), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());
        }
    }

    public function viserTout(CahierTextes $cahier): void
    {
        $this->authorize('cahier-textes.viser');
        try {
            $nombre = $cahier->viserTout($this->pages()->pluck('id')->map(fn ($id) => (int) $id)->values()->all(), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: $nombre === 0 ? 'Tout était déjà visé.' : $nombre.' page(s) visée(s).');
    }

    /** Les pages des quatre dernières semaines de la classe choisie. */
    private function pages()
    {
        return PageCahier::query()->with(['matiere', 'personnel', 'chapitre'])->where('classe_id', $this->classe ?? 0)
            ->where('date_seance', '>=', CarbonImmutable::today()->subWeeks(4)->toDateString())
            ->orderByDesc('date_seance')->orderByDesc('heure_debut')->get();
    }

    private function auteur(): User
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }

        return $utilisateur;
    }

    public function render(CahierTextes $cahier, EntiteCourante $entite)
    {
        $annee = AnneeScolaire::active();
        $classes = Classe::query()->with('niveau')->where('annee_scolaire_id', $annee->id ?? 0)->where('archivee', false)->get()
            ->sortBy(fn (Classe $c) => [$c->niveau->ordre, $c->nom])->values();
        if ($this->classe !== null && ! $classes->contains('id', $this->classe)) {
            $this->classe = null;
        }
        if ($this->classe === null && $this->onglet !== 'manquants') {
            $this->classe = $classes->first()?->id;
        }
        $classeChoisie = $classes->firstWhere('id', $this->classe);
        $aujourdhui = CarbonImmutable::today();

        return view('livewire.cahier-textes.suivi', [
            'classes' => $classes,
            'pages' => $this->onglet === 'cahiers' ? $this->pages() : collect(),
            'manquants' => $this->onglet === 'manquants'
                ? $cahier->seancesSansCahier($entite->principale(), $aujourdhui->subDays(14), $aujourdhui, $this->classe)
                : [],
            'avancement' => $this->onglet === 'avancement' && $classeChoisie ? $cahier->avancement($classeChoisie) : [],
        ]);
    }
}
