<?php

namespace App\Livewire\Evaluations;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Enums\IssueExamen;
use App\Domaine\Evaluations\Modeles\ResultatExamen;
use App\Domaine\Evaluations\Services\Evaluations;
use App\Domaine\Evaluations\Services\Examens as ServiceExamens;
use App\Domaine\Evaluations\Services\ResultatsAnnuels;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Résultats du BEPC et du BAC (EVA-12) : saisis classe par classe, au clavier. */
#[Title('Résultats d’examen')]
class Examens extends Component
{
    #[Url(except: null)]
    public ?int $classe = null;

    public function mount(): void
    {
        $this->authorize('conseils.gerer');
    }

    public function enregistrer(int $inscriptionId, string $champ, string $valeur, ServiceExamens $examens): void
    {
        $this->authorize('conseils.gerer');
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }
        $inscription = Inscription::query()->where('classe_id', $this->classe)->findOrFail($inscriptionId);
        $actuel = ResultatExamen::query()->where('inscription_id', $inscription->id)->first();
        try {
            $champ === 'mention'
                ? $examens->saisir($inscription, $actuel?->resultat->value ?? '', $valeur, $utilisateur)
                : $examens->saisir($inscription, $valeur, $actuel?->mention, $utilisateur);
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());
        }
    }

    public function render(ServiceExamens $examens, Evaluations $evaluations, ResultatsAnnuels $annuels)
    {
        $annee = AnneeScolaire::active();
        $classes = $annee ? $examens->classes($annee) : collect();
        if ($classes->isNotEmpty() && ! $classes->contains('id', $this->classe)) {
            $this->classe = $classes->first()->id;
        }
        $choisie = $classes->firstWhere('id', $this->classe);
        $eleves = $choisie ? $evaluations->elevesDeLaClasse($choisie, CarbonImmutable::today()->max($annee->date_debut)->min($annee->date_fin)) : collect();

        return view('livewire.evaluations.examens', [
            'classes' => $classes,
            'choisie' => $choisie,
            'examen' => $choisie ? $annuels->examen($choisie) : null,
            'eleves' => $eleves,
            'resultats' => ResultatExamen::query()->whereIn('inscription_id', $eleves->pluck('id'))->get()->keyBy('inscription_id'),
            'issues' => IssueExamen::cases(),
        ]);
    }
}
