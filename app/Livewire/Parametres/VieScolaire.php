<?php

namespace App\Livewire\Parametres;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\RoleEleve;
use App\Domaine\Eleves\Services\RolesClasse;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Parametres;
use App\Domaine\VieScolaire\Services\Absences;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Réglages de la vie scolaire (L5) : mode d'appel, horaires des demi-journées, durée
 * d'une heure de cours, seuil du long retard (RG-VIE-02), e-mail d'absence aux parents (VIE-05).
 */
#[Title('Paramètres de la vie scolaire')]
class VieScolaire extends Component
{
    private const HEURE = 'regex:/^([01]\d|2[0-3]):[0-5]\d$/';

    public string $modeAppel = 'demi_journee';

    public string $debutMatin = '';

    public string $minutesMatin = '';

    public string $debutApresMidi = '';

    public string $minutesApresMidi = '';

    public string $minutesSeance = '';

    public string $retardAbsence = '';

    public string $joursAppelRetard = '';

    public string $avisAbsence = 'desactive';

    public string $heureRecapitulatif = '';

    /** @var list<string> */
    public array $jours = [];

    public string $risqueHeures = '';

    public string $risqueRetards = '';

    public string $risqueSanctions = '';

    /** ELV-15 : nouveau rôle d'élève (catalogue commun au groupe). */
    public string $nouveauRole = '';

    public bool $nouveauRoleUnique = true;

    public function mount(Parametres $parametres, EntiteCourante $entite): void
    {
        $this->authorize('vie-scolaire.parametrer');
        $id = $entite->pourSaisie();
        $this->modeAppel = (string) $parametres->valeur('vie_scolaire.mode_appel', $id);
        $this->debutMatin = (string) $parametres->valeur('vie_scolaire.debut_matin', $id);
        $this->minutesMatin = (string) $parametres->entier('vie_scolaire.minutes_matin', $id);
        $this->debutApresMidi = (string) $parametres->valeur('vie_scolaire.debut_apres_midi', $id);
        $this->minutesApresMidi = (string) $parametres->entier('vie_scolaire.minutes_apres_midi', $id);
        $this->minutesSeance = (string) $parametres->entier('vie_scolaire.minutes_seance', $id);
        $this->retardAbsence = (string) $parametres->entier('vie_scolaire.retard_absence', $id);
        $this->joursAppelRetard = (string) $parametres->entier('vie_scolaire.jours_appel_retard', $id);
        $this->avisAbsence = (string) $parametres->valeur('vie_scolaire.avis_absence', $id);
        $this->heureRecapitulatif = (string) $parametres->valeur('vie_scolaire.heure_recapitulatif', $id);
        $this->jours = array_map('strval', (array) $parametres->valeur('vie_scolaire.jours', $id));
        $this->risqueHeures = (string) $parametres->entier('vie_scolaire.risque_heures', $id);
        $this->risqueRetards = (string) $parametres->entier('vie_scolaire.risque_retards', $id);
        $this->risqueSanctions = (string) $parametres->entier('vie_scolaire.risque_sanctions', $id);
    }

    public function enregistrer(Parametres $parametres, EntiteCourante $entite): void
    {
        $this->authorize('vie-scolaire.parametrer');
        $this->validate([
            'modeAppel' => ['required', 'in:demi_journee,seance'],
            'debutMatin' => ['required', self::HEURE],
            'minutesMatin' => ['required', 'integer', 'min:30', 'max:480'],
            'debutApresMidi' => ['required', self::HEURE],
            'minutesApresMidi' => ['required', 'integer', 'min:30', 'max:480'],
            'minutesSeance' => ['required', 'integer', 'min:15', 'max:240'],
            'retardAbsence' => ['required', 'integer', 'min:1', 'max:240'],
            'joursAppelRetard' => ['required', 'integer', 'min:0', 'max:30'],
            'avisAbsence' => ['required', 'in:desactive,immediat,recapitulatif'],
            'heureRecapitulatif' => ['required', self::HEURE],
            'jours' => ['required', 'array', 'min:1'],
            'jours.*' => ['integer', 'between:1,6'],
            'risqueHeures' => ['required', 'integer', 'min:0', 'max:500'],
            'risqueRetards' => ['required', 'integer', 'min:0', 'max:200'],
            'risqueSanctions' => ['required', 'integer', 'min:0', 'max:50'],
        ], [
            'debutMatin.regex' => 'Heure au format 07:30.',
            'debutApresMidi.regex' => 'Heure au format 14:30.',
            'heureRecapitulatif.regex' => 'Heure au format 10:00.',
            'jours.required' => 'Cochez au moins un jour de classe.',
        ], [
            'minutesMatin' => 'durée du matin', 'minutesApresMidi' => 'durée de l’après-midi', 'minutesSeance' => 'durée d’une heure de cours',
            'retardAbsence' => 'seuil du long retard', 'joursAppelRetard' => 'délai de l’appel en retard',
            'risqueHeures' => 'heures d’absence non justifiée', 'risqueRetards' => 'nombre de retards', 'risqueSanctions' => 'nombre de sanctions',
        ]);
        if ($this->debutApresMidi <= $this->debutMatin) {
            $this->addError('debutApresMidi', 'L’après-midi commence après le matin.');

            return;
        }

        $id = $entite->pourSaisie();
        $parametres->definir('vie_scolaire.mode_appel', $this->modeAppel, $id);
        $parametres->definir('vie_scolaire.debut_matin', $this->debutMatin, $id);
        $parametres->definir('vie_scolaire.minutes_matin', (int) $this->minutesMatin, $id);
        $parametres->definir('vie_scolaire.debut_apres_midi', $this->debutApresMidi, $id);
        $parametres->definir('vie_scolaire.minutes_apres_midi', (int) $this->minutesApresMidi, $id);
        $parametres->definir('vie_scolaire.minutes_seance', (int) $this->minutesSeance, $id);
        $parametres->definir('vie_scolaire.retard_absence', (int) $this->retardAbsence, $id);
        $parametres->definir('vie_scolaire.jours_appel_retard', (int) $this->joursAppelRetard, $id);
        $parametres->definir('vie_scolaire.avis_absence', $this->avisAbsence, $id);
        $parametres->definir('vie_scolaire.heure_recapitulatif', $this->heureRecapitulatif, $id);
        $jours = array_map('intval', $this->jours);
        sort($jours);
        $parametres->definir('vie_scolaire.jours', array_values(array_unique($jours)), $id);
        $parametres->definir('vie_scolaire.risque_heures', (int) $this->risqueHeures, $id);
        $parametres->definir('vie_scolaire.risque_retards', (int) $this->risqueRetards, $id);
        $parametres->definir('vie_scolaire.risque_sanctions', (int) $this->risqueSanctions, $id);
        $this->dispatch('notifier', message: 'Paramètres de la vie scolaire enregistrés.');
    }

    public function ajouterRole(RolesClasse $roles): void
    {
        $this->authorize('vie-scolaire.parametrer');
        $utilisateur = Auth::user();
        abort_unless($utilisateur instanceof User, 403);

        try {
            $role = $roles->creerRole($this->nouveauRole, $this->nouveauRoleUnique, $utilisateur);
        } catch (RegleMetierException $erreur) {
            $this->addError('nouveauRole', $erreur->getMessage());

            return;
        }

        $this->reset('nouveauRole', 'nouveauRoleUnique');
        $this->dispatch('notifier', message: "Rôle « {$role->libelle} » ajouté.");
    }

    public function basculerRole(int $id, RolesClasse $roles): void
    {
        $this->authorize('vie-scolaire.parametrer');
        $utilisateur = Auth::user();
        abort_unless($utilisateur instanceof User, 403);
        $roles->basculerRole(RoleEleve::query()->findOrFail($id), $utilisateur);
    }

    /**
     * La phrase sous chaque durée suit la valeur tapée et le mode d'appel choisi.
     *
     * @return array{matin: ?string, apres_midi: ?string, seance: ?string}
     */
    private function aides(): array
    {
        $clair = fn (string $minutes, int $fois = 1) => (int) $minutes > 0 ? Absences::dureeEnClair((int) $minutes * $fois) : null;
        $seance = $clair($this->minutesSeance);
        if ($this->modeAppel === 'seance') {
            return ['matin' => null, 'apres_midi' => null, 'seance' => $seance === null ? null
                : "Un élève absent est compté {$seance} pour 1 heure de cours, {$clair($this->minutesSeance, 2)} pour 2 heures."];
        }
        $matin = $clair($this->minutesMatin);
        $apresMidi = $clair($this->minutesApresMidi);

        return [
            'matin' => $matin === null ? null : "Un élève absent le matin est compté {$matin}.",
            'apres_midi' => $apresMidi === null ? null : "Un élève absent l’après-midi est compté {$apresMidi}.",
            'seance' => null,
        ];
    }

    public function render()
    {
        return view('livewire.parametres.vie-scolaire', [
            'aides' => $this->aides(),
            'rolesEleve' => RoleEleve::query()->orderBy('ordre')->orderBy('libelle')->get(),
            'nomsJours' => ['1' => 'Lundi', '2' => 'Mardi', '3' => 'Mercredi', '4' => 'Jeudi', '5' => 'Vendredi', '6' => 'Samedi'],
        ]);
    }
}
