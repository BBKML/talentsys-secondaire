<?php

namespace App\Livewire\VieEtablissement;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\VieEtablissement\Modeles\ParticipantReunion;
use App\Domaine\VieEtablissement\Modeles\Reunion;
use App\Domaine\VieEtablissement\Services\Reunions;
use App\Domaine\VieEtablissement\Services\ReunionsEnLigne;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Une réunion (ETB-02) : convocation, salle en ligne, présences, procès-verbal et ses versions (RG-ETB-03). */
#[Title('Réunion')]
class FicheReunion extends Component
{
    #[Locked]
    public int $reunionId;

    /** @var array<int, bool> */
    public array $presences = [];

    public string $pv = '';

    public string $invite = '';

    /** annulation | correction */
    public ?string $panneau = null;

    public string $motif = '';

    public function mount(int $reunion): void
    {
        $this->authorize('reunions.voir');
        $modele = Reunion::query()->findOrFail($reunion);
        $this->reunionId = $modele->id;
        $this->pv = (string) $modele->pv_contenu;
        $this->chargerPresences();
    }

    public function convoquer(Reunions $reunions): void
    {
        $this->authorize('reunions.gerer');
        try {
            $bilan = $reunions->convoquer($this->reunion(), $this->utilisateur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->chargerPresences();
        $message = "Convocations : {$bilan['emails']} e-mail(s)";
        $message .= $bilan['notifies'] > 0 ? ", {$bilan['notifies']} notification(s)" : '';
        $message .= $bilan['papier'] > 0 ? ", {$bilan['papier']} sur papier (voir la liste)." : '.';
        $this->dispatch('notifier', message: $message);
    }

    public function enregistrerPresences(Reunions $reunions): void
    {
        $this->authorize('reunions.gerer');
        $this->executer(fn () => $reunions->noterPresences($this->reunion(), $this->presences, $this->utilisateur()), 'Présences enregistrées.');
    }

    public function ajouterPresent(Reunions $reunions): void
    {
        $this->authorize('reunions.gerer');
        $this->executer(function () use ($reunions) {
            $reunions->ajouterPresent($this->reunion(), $this->invite, $this->utilisateur());
            $this->invite = '';
            $this->chargerPresences();
        }, 'Personne présente ajoutée.');
    }

    public function enregistrerPv(Reunions $reunions): void
    {
        $this->authorize('reunions.gerer');
        $this->executer(fn () => $reunions->redigerPv($this->reunion(), $this->pv, $this->utilisateur()), 'Procès-verbal enregistré. Le directeur peut le valider.');
    }

    public function validerPv(Reunions $reunions): void
    {
        $this->authorize('reunions.valider');
        $this->executer(fn () => $reunions->validerPv($this->reunion(), $this->utilisateur()), 'Procès-verbal validé : il est figé.');
    }

    public function ouvrir(string $panneau): void
    {
        $this->authorize('reunions.gerer');
        $this->panneau = in_array($panneau, ['annulation', 'correction'], true) ? $panneau : null;
        $this->motif = '';
        $this->resetErrorBag();
    }

    public function confirmerPanneau(Reunions $reunions): void
    {
        $this->authorize('reunions.gerer');
        $reunion = $this->reunion();
        try {
            if ($this->panneau === 'annulation') {
                $reunions->annuler($reunion, $this->motif, $this->utilisateur());
            } else {
                $reunions->corrigerPv($reunion, $this->motif, $this->utilisateur());
            }
        } catch (RegleMetierException $erreur) {
            $this->addError('panneau', $erreur->getMessage());

            return;
        }
        $message = $this->panneau === 'annulation' ? 'Réunion annulée.' : 'Nouvelle version du procès-verbal ouverte : la version validée reste consultable.';
        $this->panneau = null;
        $this->dispatch('notifier', message: $message);
    }

    public function fermerPanneau(): void
    {
        $this->panneau = null;
    }

    public function render(Reunions $reunions, ReunionsEnLigne $enLigne)
    {
        $reunion = $this->reunion();
        $participants = ParticipantReunion::query()->with('message')->where('reunion_id', $reunion->id)->orderBy('nom')->get();
        // Un participant entré dans la salle en ligne depuis l'ouverture de la page : sa présence
        // (cochée à la connexion) rejoint le formulaire, pour ne pas être décochée à l'enregistrement.
        foreach ($participants as $participant) {
            $this->presences[$participant->id] ??= (bool) $participant->present;
        }

        return view('livewire.vie-etablissement.fiche-reunion', [
            'reunion' => $reunion,
            'participants' => $participants,
            'papier' => $participants->filter(fn (ParticipantReunion $p) => $p->surPapier())->values(),
            'versions' => $reunions->versionsValidees($reunion),
            'passee' => $reunion->debut_le->isPast(),
            // Réunion en ligne (17/12/2026) : état de la salle ; l'organisateur la rejoint d'ici.
            'salle' => $reunion->en_ligne ? [
                'etat' => $enLigne->etat($reunion),
                'creneau' => $enLigne->creneau($reunion),
                'peutEntrer' => $enLigne->concerne($reunion, $this->utilisateur()),
            ] : null,
        ])->title($reunion->titre);
    }

    private function chargerPresences(): void
    {
        $this->presences = ParticipantReunion::query()->where('reunion_id', $this->reunionId)->pluck('present', 'id')->map(fn ($p) => (bool) $p)->all();
    }

    private function executer(callable $action, string $message): void
    {
        try {
            $action();
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: $message);
    }

    private function reunion(): Reunion
    {
        return Reunion::query()->findOrFail($this->reunionId);
    }

    private function utilisateur(): User
    {
        $utilisateur = Auth::user();
        abort_unless($utilisateur instanceof User, 403);

        return $utilisateur;
    }
}
