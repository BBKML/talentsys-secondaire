<?php

namespace App\Livewire\Concerns;

use App\Domaine\Socle\Enums\EtatAnnee;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Url;

/**
 * Année de travail d'un écran : l'année active par défaut, ou celle choisie
 * (une année en préparation pour la rentrée, une année clôturée en consultation).
 */
trait ChoisitUneAnnee
{
    #[Url(as: 'annee', except: null)]
    public ?int $anneeId = null;

    private ?AnneeScolaire $anneeChoisie = null;

    /** Le sélecteur affiche l'année réellement utilisée, même sans choix explicite. */
    public function mountChoisitUneAnnee(): void
    {
        $this->anneeId = $this->annee()?->id;
    }

    public function annee(): ?AnneeScolaire
    {
        if ($this->anneeChoisie !== null && $this->anneeChoisie->id === $this->anneeId) {
            return $this->anneeChoisie;
        }

        $annee = $this->anneeId ? AnneeScolaire::query()->find($this->anneeId) : null;
        $annee ??= AnneeScolaire::active()
            ?? AnneeScolaire::query()->where('etat', EtatAnnee::Preparation)->orderByDesc('libelle')->first();

        $this->anneeChoisie = $annee;

        return $annee;
    }

    /** @return Collection<int, AnneeScolaire> */
    public function anneesProposees(): Collection
    {
        return AnneeScolaire::query()->orderByDesc('libelle')->get();
    }

    public function updatedAnneeId(): void
    {
        $this->anneeChoisie = null;
    }
}
