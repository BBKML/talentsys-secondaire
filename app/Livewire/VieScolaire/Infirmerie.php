<?php

namespace App\Livewire\VieScolaire;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\VieScolaire\Modeles\PassageInfirmerie;
use App\Domaine\VieScolaire\Modeles\VisiteMedicale;
use App\Domaine\VieScolaire\Services\Infirmerie as RegistreInfirmerie;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Infirmerie')]
class Infirmerie extends Component
{
    #[Url(except: 'passages')]
    public string $onglet = 'passages';

    public string $recherche = '';

    public ?string $panneau = null;

    public ?int $inscriptionId = null;

    public string $motif = '';

    public string $soins = '';

    public string $suite = 'retour_classe';

    public string $dateVisite = '';

    public string $typeVisite = '';

    public string $observations = '';

    public function mount(): void
    {
        $this->authorize('infirmerie.voir');
        $this->dateVisite = CarbonImmutable::today()->toDateString();
    }

    public function updatedOnglet(): void
    {
        $this->authorize('infirmerie.voir');
        if (! in_array($this->onglet, ['passages', 'visites'], true)) {
            $this->onglet = 'passages';
        }
    }

    public function ouvrirPassage(): void
    {
        $this->authorize('infirmerie.gerer');
        $this->resetErrorBag();
        $this->panneau = 'passage';
        $this->inscriptionId = null;
        $this->motif = '';
        $this->soins = '';
        $this->suite = 'retour_classe';
    }

    public function ouvrirVisite(): void
    {
        $this->authorize('infirmerie.gerer');
        $this->resetErrorBag();
        $this->panneau = 'visite';
        $this->inscriptionId = null;
        $this->dateVisite = CarbonImmutable::today()->toDateString();
        $this->typeVisite = '';
        $this->observations = '';
    }

    public function enregistrerPassage(RegistreInfirmerie $infirmerie): void
    {
        $this->authorize('infirmerie.gerer');
        $this->validate([
            'inscriptionId' => ['required', 'integer'],
            'motif' => ['required', 'string', 'max:255'],
            'soins' => ['nullable', 'string', 'max:5000'],
            'suite' => ['required', 'in:retour_classe,renvoi_maison,evacuation'],
        ], [
            'inscriptionId.required' => 'Choisissez l’élève.',
            'motif.required' => 'Indiquez le motif du passage.',
            'suite.in' => 'Choisissez la suite donnée à l’élève.',
        ]);

        try {
            $passage = $infirmerie->enregistrerPassage(
                Inscription::query()->whereKey($this->inscriptionId)->firstOrFail(),
                $this->motif,
                $this->soins,
                $this->suite,
                $this->auteur(),
            );
        } catch (RegleMetierException $erreur) {
            $this->addError('formulaire', $erreur->getMessage());

            return;
        }

        $this->panneau = null;
        $this->dispatch('notifier', message: $this->suite === 'renvoi_maison'
            ? 'Passage enregistré ; les absences du reste de la journée sont justifiées.'
            : 'Passage enregistré.');
        $this->dispatch('passage-enregistre', id: $passage->id);
    }

    public function enregistrerVisite(RegistreInfirmerie $infirmerie): void
    {
        $this->authorize('infirmerie.gerer');
        $this->validate([
            'inscriptionId' => ['required', 'integer'],
            'dateVisite' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'typeVisite' => ['required', 'string', 'max:40'],
            'observations' => ['nullable', 'string', 'max:5000'],
        ], [
            'inscriptionId.required' => 'Choisissez l’élève.',
            'dateVisite.before_or_equal' => 'La date de visite ne peut pas être dans le futur.',
            'typeVisite.required' => 'Indiquez le type de visite.',
        ]);

        try {
            $infirmerie->enregistrerVisite(
                Inscription::query()->whereKey($this->inscriptionId)->firstOrFail(),
                $this->dateVisite,
                $this->typeVisite,
                $this->observations,
                $this->auteur(),
            );
        } catch (RegleMetierException $erreur) {
            $this->addError('formulaire', $erreur->getMessage());

            return;
        }

        $this->panneau = null;
        $this->dispatch('notifier', message: 'Visite médicale enregistrée.');
    }

    public function prevenirParent(int $id, string $canal, RegistreInfirmerie $infirmerie): void
    {
        $this->authorize('infirmerie.gerer');
        try {
            $infirmerie->prevenirParent(PassageInfirmerie::query()->findOrFail($id), $canal, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }

        $this->dispatch('notifier', message: $canal === 'email' ? 'E-mail mis en envoi.' : 'Appel au responsable enregistré.');
    }

    public function fermerPanneau(): void
    {
        $this->panneau = null;
    }

    private function auteur(): User
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }

        return $utilisateur;
    }

    public function render()
    {
        $annee = AnneeScolaire::active();
        $recherche = trim($this->recherche);
        $inscriptions = $annee !== null && mb_strlen($recherche) >= 2
            ? Inscription::query()->actives()->with(['eleve', 'classe'])
                ->where('annee_scolaire_id', $annee->id)
                ->whereHas('eleve', fn ($q) => $q->where('nom', 'like', "%$recherche%")
                    ->orWhere('prenoms', 'like', "%$recherche%")
                    ->orWhere('matricule', 'like', "%$recherche%"))
                ->orderBy('id')->limit(12)->get()
            : collect();

        return view('livewire.vie-scolaire.infirmerie', [
            'passages' => $annee === null ? collect() : PassageInfirmerie::query()
                ->with(['inscription.eleve', 'inscription.classe'])
                ->whereHas('inscription', fn ($q) => $q->where('annee_scolaire_id', $annee->id))
                ->orderByDesc('arrive_le')->limit(100)->get(),
            'visites' => $annee === null ? collect() : VisiteMedicale::query()
                ->with(['inscription.eleve', 'inscription.classe'])
                ->whereHas('inscription', fn ($q) => $q->where('annee_scolaire_id', $annee->id))
                ->orderByDesc('date_visite')->limit(100)->get(),
            'inscriptions' => $inscriptions,
        ]);
    }
}
