<?php

namespace App\Livewire\VieEtablissement;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\VieEtablissement\Enums\TypeReunion;
use App\Domaine\VieEtablissement\Modeles\Reunion;
use App\Domaine\VieEtablissement\Services\Reunions as Organisation;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Réunions de l'établissement (ETB-02) : à venir et passées ; programmation d'une réunion, sur place ou en ligne. */
#[Title('Réunions')]
class Reunions extends Component
{
    #[Url]
    public string $type = '';

    public bool $panneau = false;

    /** @var array<string, mixed> */
    public array $saisie = [];

    public function mount(): void
    {
        $this->authorize('reunions.voir');
    }

    public function ouvrirProgrammation(): void
    {
        $this->authorize('reunions.gerer');
        $this->resetErrorBag();
        $this->saisie = ['type' => TypeReunion::Parents->value, 'titre' => '', 'debut_le' => now()->addWeek()->setTime(15, 0)->format('Y-m-d\TH:i'), 'lieu' => '', 'duree_minutes' => '60', 'en_ligne' => false, 'lien_externe' => '', 'ordre_du_jour' => '', 'classes' => [], 'personnels' => []];
        $this->panneau = true;
    }

    public function programmer(Organisation $reunions): void
    {
        $this->authorize('reunions.gerer');
        $utilisateur = Auth::user();
        abort_unless($utilisateur instanceof User, 403);
        try {
            $reunion = $reunions->programmer($this->saisie, $utilisateur);
        } catch (RegleMetierException $erreur) {
            $this->addError('saisie', $erreur->getMessage());

            return;
        }
        $this->redirectRoute('reunions.fiche', $reunion->id, navigate: true);
    }

    public function fermerPanneau(): void
    {
        $this->panneau = false;
    }

    public function render()
    {
        $annee = AnneeScolaire::active();
        $reunions = Reunion::query()->withCount('participants')
            ->when(TypeReunion::tryFrom($this->type), fn ($q, $type) => $q->where('type', $type))
            ->orderByDesc('debut_le')->limit(200)->get();
        $maintenant = now();

        return view('livewire.vie-etablissement.reunions', [
            'aVenir' => $reunions->filter(fn (Reunion $r) => $r->debut_le->gte($maintenant))->sortBy('debut_le')->values(),
            'passees' => $reunions->filter(fn (Reunion $r) => $r->debut_le->lt($maintenant))->values(),
            'types' => TypeReunion::cases(),
            'typeSaisi' => TypeReunion::tryFrom((string) ($this->saisie['type'] ?? '')),
            'classes' => $this->panneau && $annee ? Classe::query()->with('niveau')->where('annee_scolaire_id', $annee->id)->where('archivee', false)->get()
                ->sortBy(fn (Classe $c) => [$c->niveau->ordre, $c->nom])->values() : collect(),
            'personnels' => $this->panneau ? Personnel::query()->deLEntiteCourante()->where('actif', true)->orderBy('nom')->orderBy('prenoms')->get() : collect(),
        ]);
    }
}
