<?php

namespace App\Livewire\Evaluations;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Services\Appreciations;
use App\Domaine\Evaluations\Services\Resultats;
use App\Domaine\Evaluations\Services\Verrouillages;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Periode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * « Ma classe » du professeur principal (§3) : les résultats provisoires de sa classe
 * et l'appréciation générale de chaque élève, préparée pour le conseil.
 */
#[Title('Ma classe')]
class MaClasse extends Component
{
    #[Url(except: null)]
    public ?int $classe = null;

    #[Url(except: null)]
    public ?int $periode = null;

    public function mount(): void
    {
        $this->authorize('conseils.apprecier');
    }

    public function enregistrer(int $inscriptionId, string $texte, Appreciations $appreciations): void
    {
        $this->authorize('conseils.apprecier');
        try {
            $classe = $this->mesClasses()->firstWhere('id', $this->classe) ?? throw new RegleMetierException('Choisissez votre classe.');
            $appreciations->saisir(Periode::query()->findOrFail($this->periode), $classe, Inscription::query()->findOrFail($inscriptionId), null, $texte, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());
        }
    }

    /** @return Collection<int, Classe> */
    private function mesClasses()
    {
        $annee = AnneeScolaire::active();
        $personnel = $this->auteur()->personnel_id;

        // Le super administrateur agit comme le professeur principal de toute classe (décision du client).
        $toutes = app(Comptes::class)->estSuperAdministrateur($this->auteur());

        return Classe::query()->where('annee_scolaire_id', $annee?->id)
            ->when(! $toutes, fn ($q) => $q->where('professeur_principal_id', $personnel ?? 0))
            ->where('archivee', false)->orderBy('nom')->get();
    }

    private function auteur(): User
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }

        return $utilisateur;
    }

    public function render(Resultats $resultats, Appreciations $appreciations, Verrouillages $verrouillages)
    {
        $classes = $this->mesClasses();
        if ($classes->isNotEmpty() && ! $classes->contains('id', $this->classe)) {
            $this->classe = $classes->first()->id;
        }
        $classe = $classes->firstWhere('id', $this->classe);
        $periodes = $classe ? Periode::query()->where('annee_scolaire_id', $classe->annee_scolaire_id)->orderBy('ordre')->get() : collect();
        if ($periodes->isNotEmpty() && ! $periodes->contains('id', $this->periode)) {
            $aujourdhui = CarbonImmutable::today();
            $this->periode = ($periodes->first(fn (Periode $p) => $p->date_debut->lte($aujourdhui) && $p->date_fin->gte($aujourdhui)) ?? $periodes->first())->id;
        }
        $periode = $periodes->firstWhere('id', $this->periode);

        return view('livewire.evaluations.ma-classe', [
            'classes' => $classes,
            'choisie' => $classe,
            'periodes' => $periodes,
            'resultats' => $classe && $periode ? $resultats->classe($classe, $periode) : null,
            'verrouillee' => $classe && $periode && $verrouillages->estVerrouillee($periode, $classe),
            'phrases' => $appreciations->banque('conseil'),
            'appreciations' => $appreciations,
        ]);
    }
}
