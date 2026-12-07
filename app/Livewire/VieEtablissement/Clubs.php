<?php

namespace App\Livewire\VieEtablissement;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\VieEtablissement\Enums\TypeActivite;
use App\Domaine\VieEtablissement\Modeles\Activite;
use App\Domaine\VieEtablissement\Modeles\Club;
use App\Domaine\VieEtablissement\Services\AdhesionsClub;
use App\Domaine\VieEtablissement\Services\ClubsEtActivites;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Clubs (ETB-03) et activités scolaires (ETB-04) de l'établissement. */
#[Title('Clubs et activités')]
class Clubs extends Component
{
    #[Url]
    public string $onglet = 'clubs';

    /** club | activite */
    public ?string $panneau = null;

    /** @var array<string, mixed> */
    public array $saisie = [];

    public function mount(): void
    {
        $this->authorize('clubs.voir');
        if (! in_array($this->onglet, ['clubs', 'activites'], true)) {
            $this->onglet = 'clubs';
        }
    }

    public function ouvrirClub(): void
    {
        $this->authorize('clubs.gerer');
        $this->saisie = ['nom' => '', 'description' => '', 'encadreur_id' => '', 'type_frais_id' => ''];
        $this->ouvrir('club');
    }

    public function ouvrirActivite(): void
    {
        abort_unless($this->utilisateur()->can('clubs.gerer') || $this->utilisateur()->can('clubs.encadrer'), 403);
        $this->saisie = ['titre' => '', 'type' => TypeActivite::Sortie->value, 'date_debut' => now()->addWeeks(2)->setTime(8, 0)->format('Y-m-d\TH:i'), 'date_fin' => '',
            'lieu' => '', 'club_id' => '', 'classes' => [], 'autorisation_requise' => true, 'type_frais_id' => '', 'budget' => ''];
        $this->ouvrir('activite');
    }

    public function enregistrer(ClubsEtActivites $service): void
    {
        try {
            if ($this->panneau === 'club') {
                $this->authorize('clubs.gerer');
                $club = $service->enregistrerClub(null, $this->saisie, $this->utilisateur());
                $this->redirectRoute('clubs.fiche', $club->id, navigate: true);
            } else {
                $activite = $service->enregistrerActivite(null, $this->saisie, $this->utilisateur());
                $this->redirectRoute('activites.fiche', $activite->id, navigate: true);
            }
        } catch (RegleMetierException $erreur) {
            $this->addError('saisie', $erreur->getMessage());
        }
    }

    public function fermerPanneau(): void
    {
        $this->panneau = null;
    }

    public function render(ClubsEtActivites $service)
    {
        $utilisateur = $this->utilisateur();
        $annee = AnneeScolaire::active();
        $clubs = $service->clubs(true);

        return view('livewire.vie-etablissement.clubs', [
            'clubs' => $clubs,
            'activites' => $this->onglet === 'activites' ? Activite::query()->with('club')->withCount('participants')->orderByDesc('date_debut')->limit(200)->get() : collect(),
            'peutCreerActivite' => $utilisateur->can('clubs.gerer') || $clubs->contains(fn (Club $c) => $service->peutGererClub($utilisateur, $c)),
            // Demandes d'entrée envoyées depuis le portail, pour les clubs que ce compte gère.
            'demandes' => app(AdhesionsClub::class)->aTraiterPour($utilisateur),
            'mesClubs' => $clubs->filter(fn (Club $c) => $c->actif && $service->peutGererClub($utilisateur, $c))->values(),
            'types' => TypeActivite::cases(),
            'typesFrais' => $this->panneau ? $service->typesFraisActivites() : collect(),
            'personnels' => $this->panneau === 'club' ? Personnel::query()->deLEntiteCourante()->where('actif', true)->orderBy('nom')->orderBy('prenoms')->get() : collect(),
            'classes' => $this->panneau === 'activite' && $annee ? Classe::query()->with('niveau')->where('annee_scolaire_id', $annee->id)->where('archivee', false)->get()
                ->sortBy(fn (Classe $c) => [$c->niveau->ordre, $c->nom])->values() : collect(),
        ]);
    }

    private function ouvrir(string $panneau): void
    {
        $this->resetErrorBag();
        $this->panneau = $panneau;
    }

    private function utilisateur(): User
    {
        $utilisateur = Auth::user();
        abort_unless($utilisateur instanceof User, 403);

        return $utilisateur;
    }
}
