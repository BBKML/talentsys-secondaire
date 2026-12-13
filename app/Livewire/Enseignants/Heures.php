<?php

namespace App\Livewire\Enseignants;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Enseignants\Modeles\AbsencePersonnel;
use App\Domaine\Enseignants\Modeles\Rattrapage;
use App\Domaine\Enseignants\Services\AbsencesEnseignants;
use App\Domaine\Enseignants\Services\HeuresEnseignants;
use App\Domaine\Pedagogie\Modeles\Affectation;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\EntiteCourante;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Heures des enseignants (ENS-04) : séances prévues et effectuées du mois, confirmation des
 * séances par le censeur (RG-ENS-01), export de paie ; absences et retards avec leurs
 * rattrapages (ENS-05).
 */
#[Title('Heures des enseignants')]
class Heures extends Component
{
    /** heures | absences */
    #[Url(except: '')]
    public string $onglet = '';

    #[Url(except: '')]
    public string $mois = '';

    public bool $vacataires = false;

    /** null | detail | absence | rattrapage */
    public ?string $panneau = null;

    #[Locked]
    public ?int $personnelId = null;

    /** @var array<string, mixed> */
    public array $absence = [];

    #[Locked]
    public ?int $absenceId = null;

    /** @var array<string, mixed> */
    public array $rattrapage = [];

    public function mount(): void
    {
        $utilisateur = $this->auteur();
        abort_unless($utilisateur->can('heures.voir') || $utilisateur->can('absences-personnel.gerer'), 403);
        if (! in_array($this->onglet, ['heures', 'absences'], true) || ($this->onglet === 'heures' && ! $utilisateur->can('heures.voir'))) {
            $this->onglet = $utilisateur->can('heures.voir') ? 'heures' : 'absences';
        }
        if (preg_match('/^\d{4}-\d{2}$/', $this->mois) !== 1) {
            $this->mois = CarbonImmutable::today()->format('Y-m');
        }
    }

    public function changerMois(int $sens): void
    {
        $this->mois = CarbonImmutable::createFromFormat('!Y-m', $this->mois)->addMonths($sens)->format('Y-m');
        $this->panneau = null;
    }

    public function ouvrirDetail(int $personnelId): void
    {
        $this->authorize('heures.voir');
        $this->personnelId = $personnelId;
        $this->panneau = 'detail';
    }

    public function confirmer(int $classeId, int $matiereId, string $date, string $heure, HeuresEnseignants $heures, EntiteCourante $entite): void
    {
        $this->authorize('heures.confirmer');
        try {
            $heures->confirmer($entite->principale(), (int) $this->personnelId, $classeId, $matiereId, $date, $heure, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: 'Séance confirmée : elle compte dans les heures.');
    }

    // ── Absences ──────────────────────────────────────────────

    public function editerAbsence(?int $id = null): void
    {
        $this->authorize('absences-personnel.gerer');
        $this->resetErrorBag();
        $existante = $id ? AbsencePersonnel::query()->findOrFail($id) : null;
        $this->absenceId = $existante?->id;
        $this->absence = [
            'personnel_id' => $existante?->personnel_id, 'nature' => $existante->nature ?? AbsencePersonnel::ABSENCE,
            'date_absence' => $existante?->date_absence->toDateString() ?? CarbonImmutable::today()->toDateString(),
            'heure_debut' => $existante?->heure_debut ? substr($existante->heure_debut, 0, 5) : '',
            'heure_fin' => $existante?->heure_fin ? substr($existante->heure_fin, 0, 5) : '',
            'minutes_retard' => (string) ($existante->minutes_retard ?? ''), 'motif' => $existante->motif ?? '', 'justifiee' => $existante->justifiee ?? false,
        ];
        $this->panneau = 'absence';
    }

    public function enregistrerAbsence(AbsencesEnseignants $service, EntiteCourante $entite): void
    {
        $this->authorize('absences-personnel.gerer');
        $this->resetErrorBag();
        try {
            $absence = $service->enregistrer($this->absence, $entite->pourSaisie(), $this->auteur(), $this->absenceId ? AbsencePersonnel::query()->findOrFail($this->absenceId) : null);
        } catch (RegleMetierException $erreur) {
            $this->addError('absence', $erreur->getMessage());

            return;
        }
        $nouvelle = $this->absenceId === null;
        $this->absenceId = $absence->id;
        $this->dispatch('notifier', message: $absence->estRetard() ? 'Retard enregistré.' : 'Absence enregistrée.');
        // Une nouvelle absence reste ouverte : ses séances manquées s'affichent, à rattraper.
        if (! $nouvelle || $service->seancesManquees($absence) === []) {
            $this->panneau = null;
        }
    }

    public function annulerAbsence(AbsencesEnseignants $service): void
    {
        $this->authorize('absences-personnel.gerer');
        try {
            $service->annuler(AbsencePersonnel::query()->findOrFail($this->absenceId), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->panneau = null;
        $this->dispatch('notifier', message: 'Saisie annulée.');
    }

    public function ouvrirRattrapage(?int $classeId = null, ?int $matiereId = null, ?int $minutes = null): void
    {
        $this->authorize('absences-personnel.gerer');
        $this->resetErrorBag();
        $this->rattrapage = [
            'affectation' => $classeId && $matiereId ? $classeId.'-'.$matiereId : '',
            'date_seance' => CarbonImmutable::today()->toDateString(), 'heure_debut' => '', 'minutes' => (string) ($minutes ?? ''),
        ];
        $this->panneau = 'rattrapage';
    }

    public function planifierRattrapage(AbsencesEnseignants $service, EntiteCourante $entite): void
    {
        $this->authorize('absences-personnel.gerer');
        $this->resetErrorBag();
        [$classeId, $matiereId] = array_map('intval', explode('-', ((string) ($this->rattrapage['affectation'] ?? '')).'-0'));
        try {
            $service->planifierRattrapage(['classe_id' => $classeId, 'matiere_id' => $matiereId] + $this->rattrapage, $entite->pourSaisie(), $this->auteur(),
                $this->absenceId ? AbsencePersonnel::query()->findOrFail($this->absenceId) : null);
        } catch (RegleMetierException $erreur) {
            $this->addError('rattrapage', $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: 'Rattrapage planifié.');
        $this->panneau = $this->absenceId ? 'absence' : null;
    }

    public function annulerRattrapage(int $id, AbsencesEnseignants $service): void
    {
        $this->authorize('absences-personnel.gerer');
        try {
            $service->annulerRattrapage(Rattrapage::query()->findOrFail($id), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: 'Rattrapage annulé.');
    }

    public function fermerPanneau(): void
    {
        $this->panneau = $this->panneau === 'rattrapage' && $this->absenceId ? 'absence' : null;
    }

    private function auteur(): User
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }

        return $utilisateur;
    }

    public function render(HeuresEnseignants $heures, AbsencesEnseignants $absences, EntiteCourante $entite)
    {
        $entiteId = $entite->principale();
        [$debut, $fin] = $heures->bornes($this->mois);
        $utilisateur = $this->auteur();
        $absenceOuverte = in_array($this->panneau, ['absence', 'rattrapage'], true) && $this->absenceId ? AbsencePersonnel::query()->with(['personnel', 'rattrapages.classe', 'rattrapages.matiere'])->find($this->absenceId) : null;
        $personnelAbsence = $absenceOuverte->personnel_id ?? (int) ($this->absence['personnel_id'] ?? 0);

        return view('livewire.enseignants.heures', [
            'libelleMois' => ucfirst($debut->translatedFormat('F Y')),
            'peutHeures' => $utilisateur->can('heures.voir'),
            'peutAbsences' => $utilisateur->can('absences-personnel.gerer'),
            'etat' => $this->onglet === 'heures' ? $heures->etatMensuel($entiteId, $this->mois, $this->vacataires) : [],
            'detail' => $this->panneau === 'detail' && $this->personnelId
                ? array_values(array_filter($heures->seances($entiteId, $debut, $fin, $this->personnelId), fn (array $s) => $s['statut'] !== HeuresEnseignants::A_VENIR))
                : [],
            'personnelDetail' => $this->panneau === 'detail' ? Personnel::query()->find($this->personnelId) : null,
            'absences' => $this->onglet === 'absences'
                ? AbsencePersonnel::query()->with(['personnel', 'rattrapages'])->whereBetween('date_absence', [$debut->toDateString(), $fin->toDateString()])
                    ->orderByDesc('date_absence')->orderBy('heure_debut')->get()
                : collect(),
            'enseignants' => $this->panneau === 'absence' ? Personnel::query()->deLEntiteCourante()->where('actif', true)->orderBy('nom')->orderBy('prenoms')->get() : collect(),
            'absenceOuverte' => $absenceOuverte,
            'manquees' => $absenceOuverte ? $absences->seancesManquees($absenceOuverte) : [],
            'affectationsRattrapage' => $this->panneau === 'rattrapage' && $personnelAbsence
                ? Affectation::query()->with(['classe', 'matiere'])->where('personnel_id', $personnelAbsence)
                    ->enCoursOuAVenir(CarbonImmutable::today())->get()->sortBy(fn ($a) => [$a->classe->nom, $a->matiere->libelle])->values()
                : collect(),
        ]);
    }
}
