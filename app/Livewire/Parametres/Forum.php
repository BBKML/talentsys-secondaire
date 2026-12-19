<?php

namespace App\Livewire\Parametres;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\RolesEtPermissions;
use App\Domaine\Forum\Services\CharteForum;
use App\Domaine\Forum\Services\GroupesForum;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Modules;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Paramètres › Forum (demande du 18/12/2026) : le super administrateur choisit d'ouvrir ou non le forum
 * dans l'établissement ouvert (module « sur demande », désactivé tant qu'il ne l'a pas activé). L'onglet
 * règle aussi les heures où les élèves écrivent et la charte qu'ils acceptent, dit qui fait quoi et
 * montre l'utilisation. Visible avec « modules.gerer » ; seul « forum.activer » (super administrateur,
 * clé réservée) active ou désactive le forum. Lot 3 : ouvre les groupes des parents de chaque classe et
 * ceux des clubs, et règle la charte des parents.
 */
#[Title('Paramètres')]
class Forum extends Component
{
    public const MODULE = 'forum';

    public string $debut = '06:00';

    public string $fin = '21:00';

    public string $charte = '';

    public bool $groupesParents = false;

    public bool $groupesClubs = true;

    public string $charteParents = '';

    public function mount(CharteForum $charte, EntiteCourante $entite): void
    {
        $this->authorize('modules.gerer');
        $entiteId = (int) $entite->principale();
        ['debut' => $this->debut, 'fin' => $this->fin] = $charte->horaires($entiteId);
        $this->charte = $charte->texte($entiteId);
        ['parents' => $this->groupesParents, 'clubs' => $this->groupesClubs] = $charte->groupes($entiteId);
        $this->charteParents = $charte->texte($entiteId, parents: true);
    }

    public function enregistrerGroupes(CharteForum $charte, EntiteCourante $entite): void
    {
        $this->authorize('modules.gerer');
        $charte->modifierGroupes($entite->pourSaisie(), $this->groupesParents, $this->groupesClubs);
        $this->dispatch('notifier', message: match (true) {
            $this->groupesParents && $this->groupesClubs => 'Groupes enregistrés : chaque classe a un groupe pour ses parents, chaque club le sien.',
            $this->groupesParents => 'Groupes enregistrés : chaque classe a un groupe pour ses parents ; les clubs n’en ont pas.',
            $this->groupesClubs => 'Groupes enregistrés : chaque club a son groupe ; les parents n’en ont pas.',
            default => 'Groupes enregistrés : ni les parents ni les clubs n’ont de groupe. Leurs conversations sont conservées.',
        });
    }

    public function enregistrerCharteParents(CharteForum $charte, EntiteCourante $entite): void
    {
        $this->authorize('modules.gerer');
        try {
            $charte->modifier($entite->pourSaisie(), $this->charteParents, parents: true);
        } catch (RegleMetierException $erreur) {
            $this->addError('charteParents', $erreur->getMessage());

            return;
        }
        $this->resetErrorBag('charteParents');
        $this->dispatch('notifier', message: 'Charte des parents enregistrée : chaque parent l’acceptera de nouveau avant d’écrire.');
    }

    public function basculer(bool $actif, Modules $modules, EntiteCourante $entite): void
    {
        $this->authorize('forum.activer');
        $auteur = Auth::user();
        if (! $auteur instanceof User) {
            abort(403);
        }
        try {
            $modules->basculer(self::MODULE, $actif, $auteur, $entite->pourSaisie());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: $actif
            ? 'Le forum est ouvert : le personnel le trouve dans son menu, les élèves sur leur portail.'
            : 'Le forum est fermé : ses écrans et la rubrique du portail disparaissent, les conversations sont conservées.');
    }

    public function enregistrerHoraires(CharteForum $charte, EntiteCourante $entite): void
    {
        $this->authorize('modules.gerer');
        try {
            $charte->modifierHoraires($entite->pourSaisie(), $this->debut, $this->fin);
        } catch (RegleMetierException $erreur) {
            $this->addError('horaires', $erreur->getMessage());

            return;
        }
        $this->resetErrorBag('horaires');
        $this->dispatch('notifier', message: 'Heures enregistrées : les élèves écrivent de '.CharteForum::heureLisible($this->debut).' à '.CharteForum::heureLisible($this->fin).'.');
    }

    public function enregistrerCharte(CharteForum $charte, EntiteCourante $entite): void
    {
        $this->authorize('modules.gerer');
        try {
            $charte->modifier($entite->pourSaisie(), $this->charte);
        } catch (RegleMetierException $erreur) {
            $this->addError('charte', $erreur->getMessage());

            return;
        }
        $this->resetErrorBag('charte');
        $this->dispatch('notifier', message: 'Charte enregistrée : chaque élève l’acceptera de nouveau avant d’écrire.');
    }

    public function render(Modules $modules, EntiteCourante $entite, RolesEtPermissions $roles, GroupesForum $groupes)
    {
        $entiteId = (int) $entite->principale();
        $avecLeDroit = fn (string $permission) => collect($roles->tous())
            ->except('super_administrateur')
            ->filter(fn (array $role) => in_array($permission, $role['permissions'], true))
            ->pluck('libelle')->values()->all();

        return view('livewire.parametres.forum', [
            'etablissement' => Entite::query()->find($entiteId),
            'actif' => $modules->actif(self::MODULE, $entiteId),
            'portailActif' => $modules->actif('portail', $entiteId),
            'clubsActif' => $modules->actif('clubs', $entiteId),
            'derniere' => $modules->derniereBascule(self::MODULE, $entiteId),
            'gerent' => $avecLeDroit('forum.gerer'),
            'surveillent' => $avecLeDroit('forum.moderer'),
            'chiffres' => $groupes->chiffres($entiteId),
        ]);
    }
}
