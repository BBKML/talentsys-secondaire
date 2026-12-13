<?php

namespace App\Livewire\VieEtablissement;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\VieEtablissement\Modeles\Activite;
use App\Domaine\VieEtablissement\Modeles\ParticipantActivite;
use App\Domaine\VieEtablissement\Services\ClubsEtActivites;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Une activité scolaire (ETB-04) : validation du directeur, participants, autorisations des parents,
 * départ et présences (RG-ETB-04), budget et bilan.
 */
#[Title('Activité')]
class FicheActivite extends Component
{
    #[Locked]
    public int $activiteId;

    /** participants | annulation */
    public ?string $panneau = null;

    /** @var list<string> */
    public array $choisis = [];

    /** @var array<int, bool> */
    public array $presences = [];

    public string $bilan = '';

    public string $motif = '';

    public function mount(int $activite): void
    {
        $this->authorize('clubs.voir');
        $modele = Activite::query()->findOrFail($activite);
        $this->activiteId = $modele->id;
        $this->bilan = (string) $modele->bilan;
        $this->chargerPresences();
    }

    public function valider(ClubsEtActivites $service): void
    {
        $this->authorize('activites.valider');
        $this->executer(fn () => $service->valider($this->activite(), $this->utilisateur()), 'Activité validée : les autorisations des parents peuvent être recueillies.');
    }

    public function ouvrirParticipants(): void
    {
        $this->exigerGestion();
        $this->choisis = [];
        $this->resetErrorBag();
        $this->panneau = 'participants';
    }

    public function ajouterParticipants(ClubsEtActivites $service): void
    {
        $this->exigerGestion();
        try {
            $nombre = $service->ajouterParticipants($this->activite(), array_map('intval', $this->choisis), $this->utilisateur());
        } catch (RegleMetierException $erreur) {
            $this->addError('panneau', $erreur->getMessage());

            return;
        }
        $this->panneau = null;
        $this->chargerPresences();
        $this->dispatch('notifier', message: "$nombre élève(s) inscrit(s) à l’activité.");
    }

    public function autoriser(int $participant, ClubsEtActivites $service): void
    {
        $this->exigerGestion();
        $this->executer(fn () => $service->enregistrerAutorisation(ParticipantActivite::query()->where('activite_id', $this->activiteId)->findOrFail($participant), $this->utilisateur()), 'Autorisation du responsable enregistrée.');
    }

    public function enregistrerPresences(ClubsEtActivites $service): void
    {
        $this->exigerGestion();
        $this->executer(fn () => $service->noterPresences($this->activite(), $this->presences, $this->utilisateur()), 'Départs enregistrés.');
    }

    public function enregistrerBilan(ClubsEtActivites $service): void
    {
        $this->exigerGestion();
        $this->executer(fn () => $service->enregistrerBilan($this->activite(), $this->bilan, $this->utilisateur()), 'Bilan enregistré.');
    }

    public function ouvrirAnnulation(): void
    {
        $this->exigerGestion();
        $this->motif = '';
        $this->resetErrorBag();
        $this->panneau = 'annulation';
    }

    public function annuler(ClubsEtActivites $service): void
    {
        $this->exigerGestion();
        try {
            $service->annuler($this->activite(), $this->motif, $this->utilisateur());
        } catch (RegleMetierException $erreur) {
            $this->addError('panneau', $erreur->getMessage());

            return;
        }
        $this->panneau = null;
        $this->dispatch('notifier', message: 'Activité annulée ; les frais non payés sont annulés.');
    }

    public function fermerPanneau(): void
    {
        $this->panneau = null;
    }

    public function render(ClubsEtActivites $service)
    {
        $activite = $this->activite()->load(['club', 'typeFrais', 'valideur']);
        $participants = ParticipantActivite::query()->with(['inscription.eleve', 'inscription.classe', 'tuteur', 'saisiePar'])->where('activite_id', $activite->id)->get()
            ->sortBy(fn (ParticipantActivite $p) => [$p->inscription->classe->nom, mb_strtoupper($p->inscription->eleve->nom.' '.$p->inscription->eleve->prenoms)])->values();

        return view('livewire.vie-etablissement.fiche-activite', [
            'activite' => $activite,
            'participants' => $participants,
            'gerer' => $service->peutGererActivite($this->utilisateur(), $activite),
            'proposes' => $this->panneau === 'participants'
                ? $service->elevesProposes($activite)->reject(fn ($i) => $participants->contains('inscription_id', $i->id))->values()
                : collect(),
            'attendues' => $participants->filter(fn (ParticipantActivite $p) => $p->autorisee_le === null)->count(),
        ])->title($activite->titre);
    }

    private function chargerPresences(): void
    {
        $this->presences = ParticipantActivite::query()->where('activite_id', $this->activiteId)->pluck('present', 'id')->map(fn ($p) => (bool) $p)->all();
    }

    private function executer(callable $action, string $message): void
    {
        try {
            $action();
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());
            $this->addError('action', $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: $message);
    }

    private function exigerGestion(): void
    {
        abort_unless(app(ClubsEtActivites::class)->peutGererActivite($this->utilisateur(), $this->activite()), 403);
    }

    private function activite(): Activite
    {
        return Activite::query()->findOrFail($this->activiteId);
    }

    private function utilisateur(): User
    {
        $utilisateur = Auth::user();
        abort_unless($utilisateur instanceof User, 403);

        return $utilisateur;
    }
}
