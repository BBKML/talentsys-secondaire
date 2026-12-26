<?php

namespace App\Livewire\Socle;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\JourCalendrier;
use App\Domaine\Socle\Services\Calendrier as ServiceCalendrier;
use App\Domaine\Socle\Services\EntiteCourante;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Calendrier de l'année (SOC-15) : congés de l'arrêté ministériel, jours fériés fixes préchargés
 * et fêtes religieuses déclarées dès que leur date est annoncée (CA-SOC-07). Tenu par le
 * directeur et le censeur ; le secrétariat et l'administrateur le consultent.
 */
#[Title('Calendrier')]
class Calendrier extends Component
{
    /** null, « declarer » ou « retirer » */
    public ?string $panneau = null;

    /** @var array<string, mixed> Saisie du panneau : type, libelle, date_debut, date_fin, mobile. */
    public array $jour = ['type' => JourCalendrier::FERIE, 'libelle' => '', 'date_debut' => '', 'date_fin' => '', 'mobile' => true];

    #[Locked]
    public ?int $aRetirer = null;

    public string $motif = '';

    public function mount(ServiceCalendrier $calendrier): void
    {
        $this->authorize('calendrier.voir');
        $annee = AnneeScolaire::active();
        if ($annee !== null && $this->auteur()->can('calendrier.gerer')) {
            $calendrier->prechargerFeriesFixes($annee, $this->auteur());
        }
    }

    public function ouvrir(string $type = JourCalendrier::FERIE): void
    {
        $this->authorize('calendrier.gerer');
        $this->resetErrorBag();
        $demain = CarbonImmutable::tomorrow()->toDateString();
        $this->jour = ['type' => $type === JourCalendrier::CONGE ? JourCalendrier::CONGE : JourCalendrier::FERIE, 'libelle' => '',
            'date_debut' => $demain, 'date_fin' => $demain, 'mobile' => $type !== JourCalendrier::CONGE];
        $this->panneau = 'declarer';
    }

    public function declarer(ServiceCalendrier $calendrier, EntiteCourante $entite): void
    {
        $this->authorize('calendrier.gerer');
        $this->resetErrorBag();
        $annee = AnneeScolaire::active();
        $debut = $this->date($this->jour['date_debut'] ?? '');
        if ($annee === null || $debut === null) {
            $this->addError('jour', $annee === null ? 'Aucune année active.' : 'Indiquez la date.');

            return;
        }
        try {
            $ligne = $calendrier->declarer($annee, $entite->pourSaisie(), $this->auteur(), (string) $this->jour['type'], (string) $this->jour['libelle'],
                $debut, $this->date($this->jour['date_fin'] ?? ''), (bool) ($this->jour['mobile'] ?? false));
        } catch (RegleMetierException $erreur) {
            $this->addError('jour', $erreur->getMessage());

            return;
        }
        $this->panneau = null;
        $quand = $ligne->date_fin->gt($ligne->date_debut) ? 'ces jours-là' : 'ce jour-là';
        $this->dispatch('notifier', message: "« {$ligne->libelle} » est déclaré : aucun appel ni cours n’est attendu $quand.");
    }

    public function demanderRetrait(int $id): void
    {
        $this->authorize('calendrier.gerer');
        $this->resetErrorBag();
        $this->aRetirer = JourCalendrier::query()->findOrFail($id)->id;
        $this->motif = '';
        $this->panneau = 'retirer';
    }

    public function retirer(ServiceCalendrier $calendrier): void
    {
        $this->authorize('calendrier.gerer');
        $this->resetErrorBag();
        try {
            $calendrier->retirer(JourCalendrier::query()->findOrFail($this->aRetirer), $this->auteur(), $this->motif);
        } catch (RegleMetierException $erreur) {
            $this->addError('motif', $erreur->getMessage());

            return;
        }
        $this->panneau = null;
        $this->aRetirer = null;
        $this->dispatch('notifier', message: 'Ligne retirée du calendrier : ces jours redeviennent des jours de classe.');
    }

    public function fermerPanneau(): void
    {
        $this->panneau = null;
        $this->aRetirer = null;
    }

    private function date(string $valeur): ?CarbonImmutable
    {
        return $valeur !== '' ? (CarbonImmutable::createFromFormat('!Y-m-d', $valeur) ?: null) : null;
    }

    private function auteur(): User
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }

        return $utilisateur;
    }

    public function render(ServiceCalendrier $calendrier, EntiteCourante $entite)
    {
        $annee = AnneeScolaire::active();

        return view('livewire.socle.calendrier', [
            'annee' => $annee,
            'lignes' => $annee ? $calendrier->lignes($annee, $entite->principale() ?? 0) : collect(),
            'peutGerer' => $this->auteur()->can('calendrier.gerer') && $annee !== null && ! $annee->estCloturee(),
            'ligneARetirer' => $this->aRetirer ? JourCalendrier::query()->find($this->aRetirer) : null,
        ]);
    }
}
