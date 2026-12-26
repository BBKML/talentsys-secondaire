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
 * ceux des clubs, et règle la charte des parents. Lot 5 (24/12/2026) : ouvre aussi les groupes des élèves
 * et des parents de chaque niveau, et ceux des disciplines (et des disciplines dans un niveau).
 */
#[Title('Paramètres')]
class Forum extends Component
{
    public const MODULE = 'forum';

    public string $debut = '06:00';

    public string $fin = '21:00';

    public string $charte = '';

    /** Sortes de groupes proposées, par public : clé de CharteForum::GROUPES => [titre, ce qu'il réunit]. */
    public const SORTES = [
        'Pour les familles' => [
            'parents' => ['Un groupe pour les parents de chaque classe', 'Les parents qui ont l’accès au portail, le professeur principal et l’éducateur de la classe, qui le modèrent. Les parents acceptent leur charte (ci-dessous) et écrivent à toute heure. Ils ne voient jamais les groupes des élèves.'],
            'parents_niveaux' => ['Un groupe pour les parents de chaque niveau', '« Parents de 3e » : les parents de tous les élèves du niveau. Les professeurs principaux et les éducateurs de ses classes y publient les informations, les parents les lisent ; l’administration peut y ouvrir l’écriture à tous (bouton « Infos » du groupe).'],
        ],
        'Pour les élèves' => [
            'niveaux' => ['Un groupe pour les élèves de chaque niveau', '« Élèves de 3e », et par série au second cycle : « Élèves de Tle D ». Les professeurs principaux, les éducateurs et la vie scolaire y publient, les élèves lisent ; l’administration peut y ouvrir l’écriture à tous.'],
            'clubs' => ['Un groupe pour chaque club', 'Les élèves membres du club cette année et son encadreur, qui le modère. Mêmes règles que le groupe de la classe : charte, heures d’écriture.'],
        ],
        'Pour les enseignants' => [
            'disciplines' => ['Un groupe pour chaque discipline', '« Enseignants · Mathématiques » : ceux qui enseignent la matière cette année, pour partager une progression ou préparer un devoir commun. L’administration le modère.'],
            'disciplines_niveaux' => ['Un groupe pour chaque discipline dans un niveau', '« Enseignants · Mathématiques · 3e » : ceux qui l’enseignent dans ce niveau, pour un sujet commun ou un examen blanc.'],
        ],
    ];

    /** Pour le message de confirmation : ce qu'ouvre chaque sorte. */
    private const OUVERTS = [
        'parents' => 'les parents de chaque classe',
        'parents_niveaux' => 'les parents de chaque niveau',
        'niveaux' => 'les élèves de chaque niveau',
        'clubs' => 'chaque club',
        'disciplines' => 'chaque discipline',
        'disciplines_niveaux' => 'chaque discipline dans un niveau',
    ];

    /** @var array<string, bool> sorte de groupe (clé de CharteForum::GROUPES) => ouverte */
    public array $groupes = [];

    public string $charteParents = '';

    public function mount(CharteForum $charte, EntiteCourante $entite): void
    {
        $this->authorize('modules.gerer');
        $entiteId = (int) $entite->principale();
        ['debut' => $this->debut, 'fin' => $this->fin] = $charte->horaires($entiteId);
        $this->charte = $charte->texte($entiteId);
        $this->groupes = $charte->groupes($entiteId);
        $this->charteParents = $charte->texte($entiteId, parents: true);
    }

    public function enregistrerGroupes(CharteForum $charte, EntiteCourante $entite): void
    {
        $this->authorize('modules.gerer');
        $choix = array_map(fn ($valeur) => (bool) $valeur, array_intersect_key($this->groupes, CharteForum::GROUPES));
        $charte->modifierGroupes($entite->pourSaisie(), $choix);
        $this->groupes = $charte->groupes($entite->pourSaisie());
        $ouverts = array_values(array_intersect_key(self::OUVERTS, array_filter($this->groupes)));
        $this->dispatch('notifier', message: $ouverts === []
            ? 'Groupes enregistrés : seuls ceux des classes, des enseignants et du personnel restent ouverts. Les autres conversations sont conservées.'
            : 'Groupes enregistrés. Ont aussi leur groupe : '.(count($ouverts) > 1 ? implode(', ', array_slice($ouverts, 0, -1)).' et '.end($ouverts) : $ouverts[0]).'.');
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
