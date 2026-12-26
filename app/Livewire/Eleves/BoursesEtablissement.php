<?php

namespace App\Livewire\Eleves;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\BourseEtablissement;
use App\Domaine\Eleves\Services\Bourses;
use App\Domaine\Finances\Enums\ModeRemise;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Bourses que l'établissement accorde (demande du 25/12/2026) : la direction crée « Bourse sociale »
 * à 25 000 F, « Réduction fratrie » à 10 % de la scolarité… ; elles s'attribuent ensuite aux élèves
 * dans l'onglet « Boursiers ». Une bourse qu'on n'accorde plus se désactive.
 */
#[Title('Bourses de l’établissement')]
class BoursesEtablissement extends Component
{
    public bool $panneau = false;

    #[Locked]
    public ?int $editeId = null;

    /** @var array<string, mixed> */
    public array $champs = [];

    public function mount(): void
    {
        $this->authorize('bourses.voir');
    }

    public function editer(?int $id = null): void
    {
        $this->authorize('bourses.parametrer');
        $this->resetErrorBag();
        $bourse = $id ? BourseEtablissement::query()->findOrFail($id) : null;
        $this->editeId = $bourse?->id;
        $this->champs = [
            'libelle' => $bourse->libelle ?? '',
            'mode' => $bourse?->mode->value ?? ModeRemise::Montant->value,
            'montant' => $bourse?->montant === null ? '' : number_format($bourse->montant, 0, ',', ' '),
            'pourcentage' => $bourse?->pourcentage === null ? '' : rtrim(rtrim(str_replace('.', ',', (string) $bourse->pourcentage), '0'), ','),
            'actif' => $bourse->actif ?? true,
        ];
        $this->panneau = true;
    }

    public function enregistrer(Bourses $bourses): void
    {
        $this->authorize('bourses.parametrer');

        try {
            $bourse = $bourses->enregistrerBourseEtablissement(
                $this->editeId ? BourseEtablissement::query()->findOrFail($this->editeId) : null,
                $this->champs,
                $this->utilisateur(),
            );
        } catch (RegleMetierException $erreur) {
            $this->addError('champs', $erreur->getMessage());

            return;
        }

        $this->dispatch('notifier', message: $this->editeId
            ? "Bourse « {$bourse->libelle} » enregistrée. Celles déjà attribuées gardent leur montant."
            : "Bourse « {$bourse->libelle} » créée : attribuez-la aux élèves dans l’onglet « Boursiers ».");
        $this->fermerPanneau();
    }

    public function fermerPanneau(): void
    {
        $this->panneau = false;
        $this->editeId = null;
    }

    private function utilisateur(): User
    {
        $utilisateur = Auth::user();
        abort_unless($utilisateur instanceof User, 403);

        return $utilisateur;
    }

    public function render()
    {
        $annee = AnneeScolaire::active();
        $enVigueur = fn ($q) => $q->whereNull('annulee_le')->where('annee_scolaire_id', $annee->id ?? 0);

        return view('livewire.eleves.bourses-etablissement', [
            'annee' => $annee,
            'catalogue' => BourseEtablissement::query()
                ->withCount(['bourses as eleves' => $enVigueur])
                ->withSum(['bourses as accorde' => $enVigueur], 'montant')
                ->orderByDesc('actif')->orderBy('libelle')->get(),
        ]);
    }
}
