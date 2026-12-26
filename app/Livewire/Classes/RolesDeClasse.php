<?php

namespace App\Livewire\Classes;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\RoleClasse;
use App\Domaine\Eleves\Modeles\RoleEleve;
use App\Domaine\Eleves\Services\RolesClasse;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Support\Redaction;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * ELV-15 : chef de classe, sous-chef et autres rôles, élus en début d'année. Le censeur gère
 * toutes les classes ; le professeur principal et l'éducateur, les leurs.
 */
#[Title('Responsables de classe')]
class RolesDeClasse extends Component
{
    #[Url(as: 'classe')]
    public ?int $classeId = null;

    public bool $panneauDesignation = false;

    /** @var array{role: ?int, inscription: ?int, date: string} */
    public array $designation = ['role' => null, 'inscription' => null, 'date' => ''];

    #[Locked]
    public ?int $mandatATerminer = null;

    public string $dateFin = '';

    public function mount(RolesClasse $roles): void
    {
        $this->authorize('roles-classe.gerer');
        $annee = AnneeScolaire::active();
        $classes = $annee ? $roles->classesGerables($this->utilisateur(), $annee) : collect();
        if ($this->classeId === null || ! $classes->contains('id', $this->classeId)) {
            $this->classeId = $classes->first()?->id;
        }
    }

    public function ouvrirDesignation(?int $roleId = null): void
    {
        $this->authorize('roles-classe.gerer');
        $this->resetErrorBag();
        $this->designation = ['role' => $roleId, 'inscription' => null, 'date' => CarbonImmutable::today()->toDateString()];
        $this->panneauDesignation = true;
    }

    public function designer(RolesClasse $roles): void
    {
        $this->authorize('roles-classe.gerer');
        $classe = $this->classe() ?? abort(404);

        try {
            $role = RoleEleve::query()->find($this->designation['role'] ?? 0) ?? throw new RegleMetierException('Choisissez le rôle.');
            $inscription = Inscription::query()->with('eleve')->find($this->designation['inscription'] ?? 0) ?? throw new RegleMetierException('Choisissez l’élève.');
            $date = CarbonImmutable::createFromFormat('!Y-m-d', (string) $this->designation['date']) ?: throw new RegleMetierException('Indiquez la date de l’élection.');
            $roles->designer($classe, $inscription, $role, $date, $this->utilisateur());
        } catch (RegleMetierException $erreur) {
            $this->addError('designation', $erreur->getMessage());

            return;
        }

        $this->panneauDesignation = false;
        $this->dispatch('notifier', message: "{$inscription->eleve->nomComplet()} est désormais ".Redaction::dansLaPhrase($role->libelle).'.');
    }

    public function demanderFin(int $mandatId): void
    {
        $this->authorize('roles-classe.gerer');
        $this->resetErrorBag();
        $this->mandatATerminer = $mandatId;
        $this->dateFin = CarbonImmutable::today()->toDateString();
    }

    public function terminer(RolesClasse $roles): void
    {
        $this->authorize('roles-classe.gerer');

        try {
            $mandat = RoleClasse::query()->where('classe_id', $this->classeId)->findOrFail($this->mandatATerminer);
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $this->dateFin) ?: throw new RegleMetierException('Indiquez la date de fin.');
            $roles->terminer($mandat, $date, $this->utilisateur());
        } catch (RegleMetierException $erreur) {
            $this->addError('fin', $erreur->getMessage());

            return;
        }

        $this->mandatATerminer = null;
        $this->dispatch('notifier', message: 'Mandat terminé : il reste dans l’historique.');
    }

    public function fermerPanneau(): void
    {
        $this->panneauDesignation = false;
        $this->mandatATerminer = null;
    }

    private function classe(): ?Classe
    {
        $classe = $this->classeId === null ? null : Classe::query()->with('anneeScolaire')->find($this->classeId);

        return $classe !== null && app(RolesClasse::class)->peutGerer($this->utilisateur(), $classe) ? $classe : null;
    }

    private function utilisateur(): User
    {
        $utilisateur = Auth::user();
        abort_unless($utilisateur instanceof User, 403);

        return $utilisateur;
    }

    public function render(RolesClasse $roles)
    {
        $annee = AnneeScolaire::active();
        $classe = $this->classe();

        return view('livewire.classes.roles-de-classe', [
            'classes' => $annee ? $roles->classesGerables($this->utilisateur(), $annee) : collect(),
            'classe' => $classe,
            'enCours' => $classe ? $roles->enCours($classe) : collect(),
            'historique' => $classe ? $roles->historique($classe) : collect(),
            'rolesProposes' => RoleEleve::query()->actifs()->get(),
            'eleves' => $classe && $this->panneauDesignation ? Inscription::query()->with('eleve')->where('classe_id', $classe->id)
                ->where('etat', EtatInscription::Active)->get()->sortBy(fn (Inscription $i) => mb_strtoupper($i->eleve->nom.' '.$i->eleve->prenoms))->values() : collect(),
            'mandatATerminerModele' => $this->mandatATerminer ? RoleClasse::query()->with(['role', 'inscription.eleve'])->find($this->mandatATerminer) : null,
        ]);
    }
}
