<?php

namespace App\Livewire\Parametres;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\EmploisDuTemps\Services\Trajets;
use App\Domaine\Socle\Enums\TypeEntite;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\Entites;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Title('Paramètres')]
class Etablissement extends Component
{
    use WithFileUploads;

    public bool $panneau = false;

    #[Locked]
    public ?int $entiteEditee = null;

    /** @var array<string, ?string> */
    public array $form = [];

    /** Logo et cachet déposés (fichiers temporaires de Livewire). */
    public mixed $logo = null;

    public mixed $cachet = null;

    /** Responsable choisi dans le panneau (identifiant du compte, vide = aucun). */
    public string $responsable = '';

    public string $motifDesactivation = '';

    /** S2-10 : préréglage « Démarrage pilote » à la création (4 modules, les autres s'activent ensuite). */
    public bool $demarragePilote = true;

    /** Temps de trajet entre campus, en minutes, par paire « a-b » (super administrateur, D-EDT-16). @var array<string, string> */
    public array $trajets = [];

    /** « Ajouter un campus » depuis la page Campus : le formulaire s'ouvre d'emblée. */
    public function mount(): void
    {
        if (request()->query('ajouter') === '1' && auth()->user()?->can('entites.creer')) {
            $this->creer();
        }
    }

    public function creer(): void
    {
        $this->authorize('entites.creer');
        $this->resetErrorBag();
        $this->entiteEditee = null;
        $this->responsable = '';
        $this->demarragePilote = true;
        $this->form = array_fill_keys($this->champs(), '') + ['type' => TypeEntite::College->value];
        $this->panneau = true;
    }

    public function editer(int $id): void
    {
        $this->authorize('entites.modifier');
        $this->resetErrorBag();
        $entite = $this->entiteModifiable($id);
        $this->entiteEditee = $entite->id;
        $this->responsable = (string) ($entite->responsable_id ?? '');
        $this->form = collect($this->champs())->mapWithKeys(fn (string $champ) => [$champ => (string) ($entite->{$champ} instanceof TypeEntite ? $entite->{$champ}->value : $entite->{$champ})])->all();
        $this->form['telephone'] = Telephone::formater($entite->telephone);
        $this->panneau = true;
    }

    public function enregistrer(Entites $entites): void
    {
        $this->authorize($this->entiteEditee ? 'entites.modifier' : 'entites.creer');

        $donnees = $this->validate([
            'form.code' => [$this->entiteEditee ? 'nullable' : 'required', 'alpha_dash', 'max:20'],
            'form.nom' => ['required', 'string', 'max:150'],
            'form.sigle' => ['nullable', 'string', 'max:30'],
            'form.type' => ['required', Rule::enum(TypeEntite::class)],
            'form.adresse' => ['nullable', 'string', 'max:255'],
            'form.telephone' => ['nullable', 'string', 'max:30'],
            'form.email' => ['nullable', 'email', 'max:150'],
            'form.numero_autorisation' => ['nullable', 'string', 'max:80'],
            'form.reglement_interieur' => ['nullable', 'string', 'max:10000'],
            'form.signataire_nom' => ['nullable', 'string', 'max:120'],
            'form.signataire_titre' => ['nullable', 'string', 'max:80'],
        ])['form'];

        if (($donnees['telephone'] ?? '') !== '' && ! Telephone::estValide($donnees['telephone'])) {
            $this->addError('form.telephone', 'Le numéro doit comporter 10 chiffres, par exemple 27 22 41 00 00.');

            return;
        }

        $donnees = array_map(fn ($valeur) => $valeur === '' ? null : $valeur, $donnees);
        $donnees['telephone'] = Telephone::normaliser($donnees['telephone']);

        try {
            if ($this->entiteEditee) {
                $entite = $this->entiteModifiable($this->entiteEditee);
                $entites->modifier($entite, $donnees, $this->auteur());
                $entites->nommerResponsable($entite, $this->responsable === '' ? null : (int) $this->responsable, $this->auteur());
                $message = 'Entité modifiée.';
            } else {
                $entites->creer($donnees, $this->demarragePilote);
                $message = 'Entité créée. Ses périodes ont été préparées pour les années ouvertes.'
                    .($this->demarragePilote ? ' Démarrage pilote : activez les autres modules dans Paramètres › Modules.' : '');
            }
        } catch (RegleMetierException $erreur) {
            $this->addError('form.code', $erreur->getMessage());

            return;
        }

        $this->fermerPanneau();
        $this->dispatch('notifier', message: $message);
    }

    public function updatedLogo(): void
    {
        $this->deposerImage('logo', app(Entites::class));
    }

    public function updatedCachet(): void
    {
        $this->deposerImage('cachet', app(Entites::class));
    }

    /** Logo ou cachet : enregistré dès qu'il est choisi (SOC-03). */
    private function deposerImage(string $propriete, Entites $entites): void
    {
        if ($this->entiteEditee === null) {
            return;
        }

        $this->authorize('entites.modifier');
        $this->validate([$propriete => ['image', 'mimes:png,jpg,jpeg', 'max:4096']]);

        try {
            $entites->enregistrerImage($this->entiteModifiable($this->entiteEditee), $propriete, (string) file_get_contents($this->{$propriete}->getRealPath()));
        } catch (RegleMetierException $erreur) {
            $this->addError($propriete, $erreur->getMessage());

            return;
        }

        $this->{$propriete} = null;
        $this->dispatch('notifier', message: ($propriete === 'logo' ? 'Logo' : 'Cachet').' enregistré : il figurera sur les documents.');
    }

    public function retirerImage(string $quoi, Entites $entites): void
    {
        $this->authorize('entites.modifier');
        $entites->retirerImage($this->entiteModifiable((int) $this->entiteEditee), $quoi);
    }

    public function designerSiege(int $id, Entites $entites): void
    {
        $this->authorize('entites.administrer');
        $this->agir(fn () => $entites->designerSiege(Entite::query()->findOrFail($id), $this->auteur()), 'Siège du groupe désigné.');
    }

    public function desactiver(int $id, Entites $entites): void
    {
        $this->authorize('entites.administrer');
        $this->agir(fn () => $entites->desactiver(Entite::query()->findOrFail($id), $this->motifDesactivation, $this->auteur()), 'Campus désactivé : rien n’est effacé, il pourra être réactivé.');
        $this->motifDesactivation = '';
    }

    public function reactiver(int $id, Entites $entites): void
    {
        $this->authorize('entites.administrer');
        $this->agir(fn () => $entites->reactiver(Entite::query()->findOrFail($id), $this->auteur()), 'Campus réactivé.');
    }

    /** D-EDT-16 : le super administrateur seul saisit les temps de trajet ; vide, la paire n'en a pas. */
    public function enregistrerTrajets(Trajets $service, Comptes $comptes): void
    {
        abort_unless($comptes->estSuperAdministrateur($this->auteur()), 403);
        $this->agir(function () use ($service) {
            foreach ($this->trajets as $paire => $minutes) {
                [$a, $b] = array_map('intval', explode('-', (string) $paire, 2) + [1 => 0]);
                $service->enregistrer($a, $b, trim((string) $minutes), $this->auteur());
            }
        }, 'Temps de trajet enregistrés.');
    }

    private function agir(callable $action, string $message): void
    {
        try {
            $action();
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', message: $erreur->getMessage(), ton: 'erreur');

            return;
        }
        $this->dispatch('notifier', message: $message);
    }

    /** Un compte ne modifie que les campus où il a ce droit (le super administrateur : tous). */
    private function entiteModifiable(int $id): Entite
    {
        $entite = Entite::query()->findOrFail($id);
        abort_unless(app(Entites::class)->peut($this->auteur(), $entite, 'entites.modifier'), 404);

        return $entite;
    }

    private function auteur(): User
    {
        /** @var User */
        return auth()->user();
    }

    public function fermerPanneau(): void
    {
        $this->panneau = false;
        $this->entiteEditee = null;
    }

    /** @return list<string> */
    private function champs(): array
    {
        return ['code', 'nom', 'sigle', 'type', 'adresse', 'telephone', 'email', 'numero_autorisation', 'reglement_interieur', 'signataire_nom', 'signataire_titre'];
    }

    public function render(Entites $service, Comptes $comptes)
    {
        $entites = $service->visiblesPar($this->auteur());
        $editee = $this->entiteEditee ? $entites->firstWhere('id', $this->entiteEditee) : null;
        $superAdministrateur = $comptes->estSuperAdministrateur($this->auteur());
        $paires = [];
        if ($superAdministrateur) {
            $actifs = $entites->where('actif', true)->sortBy('id')->values();
            $saisis = app(Trajets::class)->tous();
            foreach ($actifs as $i => $a) {
                foreach ($actifs->slice($i + 1) as $b) {
                    $cle = $a->id.'-'.$b->id;
                    $paires[$cle] = $a->nom.' ↔ '.$b->nom;
                    if (! array_key_exists($cle, $this->trajets)) {
                        $this->trajets[$cle] = isset($saisis[$cle]) ? (string) $saisis[$cle] : '';
                    }
                }
            }
        }

        return view('livewire.parametres.etablissement', [
            'entites' => $entites,
            'effectifs' => $service->effectifs($entites->pluck('id')->all()),
            'modifiables' => $entites->filter(fn (Entite $e) => $service->peut($this->auteur(), $e, 'entites.modifier'))->pluck('id')->all(),
            'administrateurGroupe' => $superAdministrateur,
            'paires' => $paires,
            'responsablesPossibles' => $editee ? $service->responsablesPossibles($editee) : collect(),
            'total' => Entite::query()->count(),
            'types' => TypeEntite::options(),
            'editee' => $editee,
        ]);
    }
}
