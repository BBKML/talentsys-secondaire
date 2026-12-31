<?php

namespace App\Livewire\Inscriptions;

use App\Domaine\Eleves\Enums\LienParente;
use App\Domaine\Eleves\Services\Preinscriptions;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Page publique de préinscription (30/12/2026) : la famille remplit, le secrétariat vérifie et inscrit.
 * Aucun compte, aucun fichier ; nombre d'envois limité par adresse, champ piège contre les robots.
 */
#[Layout('layouts::invite')]
#[Title('Préinscription')]
class PreinscriptionEnLigne extends Component
{
    private const ENVOIS_PAR_HEURE = 10;

    public ?int $entiteId = null;

    /** @var array<string, string> */
    public array $demande = [];

    /** Champ caché : une personne ne le voit pas, un robot le remplit. */
    public string $site = '';

    public bool $envoyee = false;

    public function mount(Preinscriptions $preinscriptions): void
    {
        $etablissements = $preinscriptions->etablissements();
        abort_if($etablissements->isEmpty(), 404);
        $this->entiteId = $etablissements->count() === 1 ? $etablissements->first()->id : null;
        $this->vider();
    }

    public function updatedEntiteId(): void
    {
        $this->demande['niveau_id'] = '';
    }

    public function envoyer(Preinscriptions $preinscriptions): void
    {
        $this->resetErrorBag();
        $cle = 'preinscription:'.request()->ip();
        if (RateLimiter::tooManyAttempts($cle, self::ENVOIS_PAR_HEURE)) {
            $this->addError('demande', 'Trop de demandes envoyées depuis cette connexion. Réessayez dans une heure, ou passez à l’école.');

            return;
        }
        if ($this->site === '') {
            try {
                $preinscriptions->deposer((int) $this->entiteId, $this->demande);
            } catch (RegleMetierException $erreur) {
                $this->addError('demande', $erreur->getMessage());

                return;
            }
        }
        RateLimiter::hit($cle, 3600);
        $this->vider();
        $this->envoyee = true;
    }

    public function autreEnfant(): void
    {
        $this->envoyee = false;
    }

    private function vider(): void
    {
        $this->demande = array_fill_keys(['nom', 'prenoms', 'sexe', 'date_naissance', 'lieu_naissance', 'niveau_id', 'matricule_national', 'etablissement_origine',
            'responsable_nom', 'responsable_prenoms', 'responsable_telephone', 'responsable_email', 'responsable_lien', 'message'], '');
    }

    public function render(Preinscriptions $preinscriptions, EntiteCourante $entite)
    {
        $etablissements = $preinscriptions->etablissements();
        abort_if($etablissements->isEmpty(), 404);
        $choisi = $etablissements->firstWhere('id', $this->entiteId);

        return view('livewire.inscriptions.preinscription-en-ligne', [
            'etablissements' => $etablissements,
            'niveaux' => $choisi ? $entite->pour($choisi->id, fn () => Niveau::query()->orderBy('ordre')->get()) : collect(),
            'liens' => LienParente::cases(),
        ]);
    }
}
