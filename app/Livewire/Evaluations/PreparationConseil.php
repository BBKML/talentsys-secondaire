<?php

namespace App\Livewire\Evaluations;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Services\PreparationConseils;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Préparation d'un conseil de classe (CC-2) : statistiques de la classe, suivi des
 * contributions des professeurs et de l'éducateur, fiche d'examen de chaque élève.
 * Lecture seule : rien n'est décidé ici, le conseil décide en séance.
 */
class PreparationConseil extends Component
{
    #[Locked]
    public int $conseilId;

    /** statistiques | contributions | eleves */
    #[Url(except: 'statistiques')]
    public string $onglet = 'statistiques';

    #[Locked]
    public ?int $ficheId = null;

    /** Identifiant et non modèle lié : la liaison de route passerait avant le cloisonnement par entité. */
    public function mount(int $conseil): void
    {
        $this->exigerLecture();
        $this->conseilId = ConseilClasse::query()->findOrFail($conseil)->id;
    }

    public function ouvrirFiche(int $inscriptionId): void
    {
        $this->exigerLecture();
        $this->ficheId = $inscriptionId;
    }

    public function relancer(PreparationConseils $preparation): void
    {
        $this->exigerLecture();
        try {
            $envoyes = $preparation->relancer($this->conseil(), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: $envoyes > 0 ? "$envoyes rappel(s) envoyé(s)." : 'Aucun rappel envoyé : les retardataires n’ont pas de compte TalentSys, prévenez-les de vive voix.');
    }

    public function fermerPanneau(): void
    {
        $this->ficheId = null;
    }

    private function conseil(): ConseilClasse
    {
        return ConseilClasse::query()->with(['classe.niveau', 'periode'])->findOrFail($this->conseilId);
    }

    private function exigerLecture(): void
    {
        $utilisateur = $this->auteur();
        abort_unless($utilisateur->can('conseils.gerer') || $utilisateur->can('conseils.voir') || $utilisateur->can('conseils.programmer'), 403);
    }

    private function auteur(): User
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }

        return $utilisateur;
    }

    public function render(PreparationConseils $preparation)
    {
        $conseil = $this->conseil();
        $synthese = $preparation->synthese($conseil);
        $utilisateur = $this->auteur();

        return view('livewire.evaluations.preparation-conseil', [
            'conseil' => $conseil,
            'synthese' => $synthese,
            'suivi' => $preparation->suiviContributions($conseil),
            'signalements' => $preparation->signalementsParEleve($conseil),
            'fiche' => $this->ficheId !== null ? $preparation->fiche($conseil, $this->ficheId, $synthese) : null,
            'peutRelancer' => $utilisateur->can('conseils.programmer') || $utilisateur->can('conseils.gerer'),
            'peutTenir' => $utilisateur->can('conseils.gerer'),
        ])->title('Préparation · '.$conseil->classe->nom.' · '.$conseil->periode->libelle);
    }
}
