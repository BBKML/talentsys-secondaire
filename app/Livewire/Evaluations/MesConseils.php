<?php

namespace App\Livewire\Evaluations;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Evaluations\Enums\QualiteMembre;
use App\Domaine\Evaluations\Enums\RubriqueSignalement;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Modeles\ContributionConseil;
use App\Domaine\Evaluations\Modeles\MembreConseil;
use App\Domaine\Evaluations\Services\PreparationConseils;
use App\Domaine\Evaluations\Services\Resultats;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * « Mes conseils » (CC-2) : le professeur, le professeur principal ou l'éducateur prépare les
 * conseils où il siège — une observation sur la classe et, au besoin, un signalement par élève.
 */
#[Title('Mes conseils de classe')]
class MesConseils extends Component
{
    #[Url(as: 'conseil', except: null)]
    public ?int $conseilId = null;

    /** @var array<int, string> observation sur la classe, par membre */
    public array $observations = [];

    /** Panneau de signalement : membre et élève concernés. */
    #[Locked]
    public ?int $membreId = null;

    #[Locked]
    public ?int $eleveId = null;

    /** @var array{rubrique?: string, texte?: string} */
    public array $signalement = [];

    public function mount(PreparationConseils $preparation): void
    {
        $this->authorize('conseils.contribuer');
        $conseils = $preparation->conseilsDe($this->auteur());
        if ($this->conseilId === null || ! $conseils->contains('id', $this->conseilId)) {
            // Le prochain conseil encore ouvert, sinon le plus ancien.
            $choix = $conseils->first(fn (ConseilClasse $c) => $c->statut->estModifiable()) ?? $conseils->first();
            $this->conseilId = $choix?->id;
        }
        $this->chargerObservations($preparation);
    }

    public function choisir(int $conseilId, PreparationConseils $preparation): void
    {
        $this->authorize('conseils.contribuer');
        $this->conseilId = $conseilId;
        $this->membreId = null;
        $this->chargerObservations($preparation);
    }

    public function enregistrerObservation(int $membreId, PreparationConseils $preparation): void
    {
        $this->authorize('conseils.contribuer');
        $this->resetErrorBag();
        try {
            $preparation->contribuer($this->membre($membreId, $preparation), null, null, (string) ($this->observations[$membreId] ?? ''), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('observation.'.$membreId, $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: 'Observation enregistrée.');
    }

    public function ouvrirSignalement(int $membreId, int $inscriptionId, PreparationConseils $preparation): void
    {
        $this->authorize('conseils.contribuer');
        $this->resetErrorBag();
        $membre = $this->membre($membreId, $preparation);
        $existant = ContributionConseil::query()->where('membre_conseil_id', $membre->id)->where('inscription_id', $inscriptionId)->first();
        $this->membreId = $membre->id;
        $this->eleveId = $inscriptionId;
        // Un signalement sur un élève a toujours un objet.
        $this->signalement = ['rubrique' => $existant !== null ? (string) $existant->rubrique?->value : '', 'texte' => $existant->texte ?? ''];
    }

    public function enregistrerSignalement(PreparationConseils $preparation): void
    {
        $this->authorize('conseils.contribuer');
        $this->resetErrorBag();
        try {
            $preparation->contribuer($this->membre((int) $this->membreId, $preparation), (int) $this->eleveId,
                (string) ($this->signalement['rubrique'] ?? ''), (string) ($this->signalement['texte'] ?? ''), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('signalement', $erreur->getMessage());

            return;
        }
        $this->fermerPanneau();
        $this->dispatch('notifier', message: 'Signalement enregistré.');
    }

    public function retirerSignalement(PreparationConseils $preparation): void
    {
        $this->signalement['texte'] = '';
        $this->enregistrerSignalement($preparation);
    }

    public function fermerPanneau(): void
    {
        $this->membreId = null;
        $this->eleveId = null;
    }

    private function chargerObservations(PreparationConseils $preparation): void
    {
        $conseil = $this->conseil($preparation);
        $this->observations = [];
        if ($conseil === null) {
            return;
        }
        $membres = $preparation->membresPour($conseil, $this->auteur());
        $textes = ContributionConseil::query()->whereIn('membre_conseil_id', $membres->pluck('id'))->whereNull('inscription_id')->pluck('texte', 'membre_conseil_id');
        foreach ($membres as $membre) {
            $this->observations[$membre->id] = (string) ($textes[$membre->id] ?? '');
        }
    }

    private function conseil(PreparationConseils $preparation): ?ConseilClasse
    {
        return $this->conseilId === null ? null : $preparation->conseilsDe($this->auteur())->firstWhere('id', $this->conseilId);
    }

    private function membre(int $membreId, PreparationConseils $preparation): MembreConseil
    {
        $conseil = $this->conseil($preparation) ?? throw new RegleMetierException('Choisissez un conseil.');

        return $preparation->membresPour($conseil, $this->auteur())->firstWhere('id', $membreId)
            ?? throw new RegleMetierException('Vous ne siégez pas à ce titre dans ce conseil.');
    }

    private function auteur(): User
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }

        return $utilisateur;
    }

    public function render(PreparationConseils $preparation, Resultats $resultats)
    {
        $utilisateur = $this->auteur();
        $conseils = $preparation->conseilsDe($utilisateur);
        $conseil = $this->conseilId === null ? null : $conseils->firstWhere('id', $this->conseilId);
        $membres = $conseil ? $preparation->membresPour($conseil, $utilisateur) : collect();
        $donnees = $conseil ? $resultats->classe($conseil->classe, $conseil->periode, $conseil) : null;
        $signalements = $conseil ? ContributionConseil::query()->whereIn('membre_conseil_id', $membres->pluck('id'))->whereNotNull('inscription_id')->get()
            ->keyBy(fn (ContributionConseil $c) => $c->membre_conseil_id.'|'.$c->inscription_id) : collect();

        return view('livewire.evaluations.mes-conseils', [
            'conseils' => $conseils,
            'conseil' => $conseil,
            'membres' => $membres,
            'resultats' => $donnees,
            'signalements' => $signalements,
            'ouvert' => $conseil !== null && in_array($conseil->statut->value, ['programme', 'preparation'], true),
            'rubriques' => RubriqueSignalement::cases(),
            'membreOuvert' => $this->membreId ? $membres->firstWhere('id', $this->membreId) : null,
            'eleveOuvert' => $this->eleveId && $donnees ? collect($donnees['eleves'])->first(fn (array $l) => $l['inscription']->id === $this->eleveId) : null,
            'parMatiere' => fn (MembreConseil $m) => $m->qualite === QualiteMembre::Enseignant && $m->matiere_id !== null,
        ]);
    }
}
