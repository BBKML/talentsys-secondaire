<?php

namespace App\Livewire\Eleves;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Enums\MotifDispense;
use App\Domaine\Evaluations\Modeles\DispenseMatiere;
use App\Domaine\Evaluations\Services\DispensesMatiere;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Periode;
use Carbon\CarbonImmutable;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * S2-05 : dispenses de matière, dans la fiche de l'élève (section Scolarité). Tout le monde
 * qui voit la fiche voit les dispenses ; accorder et lever demandent `eleves.dispenser`.
 */
class DispensesEleve extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $inscriptionId;

    /** « accorder » ou « lever » */
    public ?string $panneau = null;

    /** @var array{matiere_id: string, periode_id: string, motif: string, precision: string} */
    public array $form = ['matiere_id' => '', 'periode_id' => '', 'motif' => 'certificat_medical', 'precision' => ''];

    public mixed $piece = null;

    #[Locked]
    public ?int $aLever = null;

    public string $finLevee = '';

    public string $motifLevee = '';

    public function mount(int $inscription): void
    {
        $this->authorize('eleves.voir');
        $this->inscriptionId = Inscription::query()->findOrFail($inscription)->id;
    }

    public function ouvrir(): void
    {
        $this->authorize('eleves.dispenser');
        $this->resetErrorBag();
        $this->form = ['matiere_id' => '', 'periode_id' => '', 'motif' => 'certificat_medical', 'precision' => ''];
        $this->piece = null;
        $this->panneau = 'accorder';
    }

    public function accorder(DispensesMatiere $dispenses): void
    {
        $this->authorize('eleves.dispenser');
        $this->validate([
            'form.matiere_id' => ['required', 'integer'],
            'form.periode_id' => ['nullable', 'integer'],
            'form.precision' => ['nullable', 'string', 'max:255'],
            'piece' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ], attributes: ['form.matiere_id' => 'matière', 'piece' => 'justificatif']);
        $inscription = $this->inscription();
        $matiere = $dispenses->matieresSuivies($inscription)->firstWhere('id', (int) $this->form['matiere_id']);
        if (! $matiere instanceof Matiere) {
            $this->addError('form.matiere_id', 'Choisissez une matière que l’élève suit.');

            return;
        }
        $periode = $this->form['periode_id'] === '' ? null
            : Periode::query()->where('annee_scolaire_id', $inscription->annee_scolaire_id)->find((int) $this->form['periode_id']);
        try {
            $dispenses->accorder($inscription, $matiere, $periode, $this->form['motif'], $this->form['precision'],
                $this->piece ? (string) file_get_contents($this->piece->getRealPath()) : null, $this->auteur(),
                $this->piece ? $this->piece->getClientOriginalExtension() : 'pdf');
        } catch (RegleMetierException $erreur) {
            $this->addError('form.matiere_id', $erreur->getMessage());

            return;
        }
        $this->fermerPanneau();
        $this->dispatch('notifier', message: 'Dispense enregistrée : l’élève est « Dispensé » dans les évaluations de '.$matiere->libelle.'.');
    }

    public function ouvrirLevee(int $id): void
    {
        $this->authorize('eleves.dispenser');
        $this->resetErrorBag();
        $this->aLever = DispenseMatiere::query()->where('inscription_id', $this->inscriptionId)->whereNull('levee_le')->findOrFail($id)->id;
        $this->finLevee = now()->format('d/m/Y');
        $this->motifLevee = '';
        $this->panneau = 'lever';
    }

    public function lever(DispensesMatiere $dispenses): void
    {
        $this->authorize('eleves.dispenser');
        $dispense = DispenseMatiere::query()->where('inscription_id', $this->inscriptionId)->findOrFail($this->aLever);
        try {
            $fin = CarbonImmutable::createFromFormat('d/m/Y', trim($this->finLevee));
        } catch (\Throwable) {
            $fin = false;
        }
        if (! $fin instanceof CarbonImmutable) {
            $this->addError('finLevee', 'Date au format jj/mm/aaaa, par exemple 20/11/2026.');

            return;
        }
        try {
            $dispenses->lever($dispense, $fin->startOfDay(), $this->motifLevee, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('motifLevee', $erreur->getMessage());

            return;
        }
        $this->fermerPanneau();
        $this->dispatch('notifier', message: 'Dispense levée : l’élève se note de nouveau dans cette matière.');
    }

    public function fermerPanneau(): void
    {
        $this->panneau = null;
        $this->aLever = null;
    }

    private function inscription(): Inscription
    {
        return Inscription::query()->with(['classe', 'options'])->findOrFail($this->inscriptionId);
    }

    private function auteur(): User
    {
        /** @var User */
        return auth()->user();
    }

    public function render(DispensesMatiere $dispenses)
    {
        $inscription = $this->inscription();

        return view('livewire.eleves.dispenses', [
            'dispenses' => $dispenses->historique($inscription),
            'matieres' => $this->panneau === 'accorder' ? $dispenses->matieresSuivies($inscription) : collect(),
            'periodes' => $this->panneau === 'accorder' ? Periode::query()->where('annee_scolaire_id', $inscription->annee_scolaire_id)->orderBy('ordre')->get() : collect(),
            'motifs' => MotifDispense::cases(),
        ]);
    }
}
