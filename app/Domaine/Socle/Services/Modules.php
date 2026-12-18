<?php

namespace App\Domaine\Socle\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * S2-10 : modules activables par établissement (config/talensys/modules.php). La liste des
 * modules désactivés est un paramètre de l'établissement (`modules.desactives`, vide par
 * défaut : tout reste actif pour les établissements existants). Un module désactivé retire
 * ses droits (menu, accueil, écrans, services), ferme ses adresses et arrête ses tâches
 * planifiées ; aucune donnée n'est supprimée. Un module « sur demande » (E-learning) est au
 * contraire désactivé tant qu'il ne figure pas dans `modules.actives`, et seul son droit
 * (« droit » de sa définition) le bascule.
 */
final class Modules
{
    public const PARAMETRE = 'modules.desactives';

    /** Modules « sur demande » activés dans l'établissement. */
    public const ACTIVES = 'modules.actives';

    /** @var array<int, list<string>> modules désactivés, par établissement (mémoire de la requête) */
    private array $desactives = [];

    /** @var array<string, ?string>|null module de chaque permission */
    private ?array $parPermission = null;

    public function __construct(
        private readonly Parametres $parametres,
        private readonly EntiteCourante $entiteCourante,
        private readonly JournalAudit $journal,
    ) {}

    /** @return array<string, array{libelle: string, description: string, obligatoire?: bool, pilote?: bool, sur_demande?: bool, droit?: string, onglet?: string, dependances: list<string>, permissions: list<string>, routes: list<string>}> */
    public function definitions(): array
    {
        return config('talensys.modules');
    }

    /** @return list<string> */
    public function desactives(?int $entiteId = null): array
    {
        $entiteId ??= $this->entiteCourante->principale();
        if ($entiteId === null) {
            return [];
        }
        if (! array_key_exists($entiteId, $this->desactives)) {
            $actives = $this->liste(self::ACTIVES, $entiteId);
            $enAttente = array_keys(array_filter($this->definitions(), fn (array $d, string $cle) => ($d['sur_demande'] ?? false) && ! in_array($cle, $actives, true), ARRAY_FILTER_USE_BOTH));
            $this->desactives[$entiteId] = array_values(array_unique([...$this->liste(self::PARAMETRE, $entiteId), ...$enAttente]));
        }

        return $this->desactives[$entiteId];
    }

    /**
     * Dernière activation ou désactivation d'un module (journal d'audit) : pour l'onglet du module.
     *
     * @return array{actif: bool, le: CarbonImmutable, par: ?string}|null
     */
    public function derniereBascule(string $module, int $entiteId): ?array
    {
        $ligne = DB::table('journal_audit')
            ->leftJoin('users', 'users.id', '=', 'journal_audit.user_id')
            ->where('journal_audit.sujet_type', 'entite')->where('journal_audit.sujet_id', $entiteId)
            ->whereIn('journal_audit.action', ['module_active', 'module_desactive'])
            ->where('journal_audit.apres->module', $module)
            ->orderByDesc('journal_audit.id')
            ->first(['journal_audit.action', 'journal_audit.cree_le', 'users.prenoms', 'users.nom']);

        return $ligne === null ? null : [
            'actif' => $ligne->action === 'module_active',
            'le' => CarbonImmutable::parse($ligne->cree_le),
            'par' => $ligne->nom === null ? null : trim($ligne->prenoms.' '.$ligne->nom),
        ];
    }

    public function actif(string $module, ?int $entiteId = null): bool
    {
        return ! in_array($module, $this->desactives($entiteId), true);
    }

    /** Module auquel appartient une permission, ou null (hors modules : toujours active). */
    public function moduleDe(string $permission): ?string
    {
        if ($this->parPermission === null) {
            $this->parPermission = [];
            foreach (array_keys(config('talensys.permissions')) as $cle) {
                $this->parPermission[$cle] = null;
                foreach ($this->definitions() as $module => $definition) {
                    foreach ($definition['permissions'] as $motif) {
                        if ($motif === $cle || (str_ends_with($motif, '.*') && str_starts_with($cle, substr($motif, 0, -1)))) {
                            $this->parPermission[$cle] = $module;
                        }
                    }
                }
            }
        }

        return $this->parPermission[$permission] ?? null;
    }

    /** Droit retiré parce que son module est désactivé dans l'établissement courant. */
    public function permissionBloquee(string $permission, ?int $entiteId = null): bool
    {
        $module = $this->moduleDe($permission);

        return $module !== null && ! $this->actif($module, $entiteId);
    }

    /**
     * Module désactivé dont relève une route (par son nom ou par les droits qu'elle exige),
     * ou null si elle reste ouverte.
     *
     * @param  list<string>  $permissions  droits exigés par la route (middleware « can: »)
     */
    public function moduleInactifDeRoute(?string $nom, array $permissions = [], ?int $entiteId = null): ?string
    {
        foreach ($permissions as $permission) {
            $module = $this->moduleDe($permission);
            if ($module !== null && ! $this->actif($module, $entiteId)) {
                return $module;
            }
        }
        if ($nom !== null) {
            foreach ($this->desactives($entiteId) as $module) {
                foreach ($this->definitions()[$module]['routes'] as $route) {
                    if ($nom === $route || str_starts_with($nom, $route.'.')) {
                        return $module;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Écran Paramètres › Modules (ou l'onglet d'un module « sur demande ») : active ou désactive
     * un module, dépendances vérifiées.
     */
    public function basculer(string $module, bool $actif, User $auteur, int $entiteId): void
    {
        $definitions = $this->definitions();
        $definition = $definitions[$module] ?? throw new RegleMetierException('Module inconnu.');
        if (isset($definition['droit'])) {
            if (! $auteur->can($definition['droit'])) {
                throw new RegleMetierException('« '.$definition['libelle'].' » s’active ou se désactive par le super administrateur, dans Paramètres › '.$definition['libelle'].'.');
            }
        } elseif (! $auteur->can('modules.gerer')) {
            throw new RegleMetierException('Seuls le directeur et le super administrateur activent ou désactivent les modules.');
        }
        $desactives = $this->desactives($entiteId);
        $enregistres = $this->liste(self::PARAMETRE, $entiteId);
        $actives = $this->liste(self::ACTIVES, $entiteId);
        $surDemande = $definition['sur_demande'] ?? false;

        if ($actif) {
            $manquants = array_values(array_filter($definition['dependances'], fn (string $d) => in_array($d, $desactives, true)));
            if ($manquants !== []) {
                throw new RegleMetierException('« '.$definition['libelle'].' » a besoin de : '.$this->libelles($manquants).'. Activez d’abord ce module.');
            }
            $enregistres = array_values(array_diff($enregistres, [$module]));
            if ($surDemande) {
                $actives = array_values(array_unique([...$actives, $module]));
            }
        } else {
            if ($definition['obligatoire'] ?? false) {
                throw new RegleMetierException('« '.$definition['libelle'].' » ne se désactive pas : le reste de l’application en dépend.');
            }
            $dependants = array_keys(array_filter($definitions, fn (array $d, string $cle) => in_array($module, $d['dependances'], true) && ! in_array($cle, $desactives, true), ARRAY_FILTER_USE_BOTH));
            if ($dependants !== []) {
                throw new RegleMetierException('« '.$definition['libelle'].' » ne peut pas être désactivé : '.$this->libelles($dependants).' en dépend. Désactivez d’abord ce module.');
            }
            if ($surDemande) {
                $actives = array_values(array_diff($actives, [$module]));
            } else {
                $enregistres = array_values(array_unique([...$enregistres, $module]));
            }
        }

        $this->parametres->definir(self::PARAMETRE, $enregistres, $entiteId);
        if ($surDemande) {
            $this->parametres->definir(self::ACTIVES, $actives, $entiteId);
        }
        $this->oublier();
        $entite = Entite::query()->findOrFail($entiteId);
        $this->journal->noter($entite, $actif ? 'module_active' : 'module_desactive', null, ['module' => $module, 'par' => $auteur->id]);
    }

    /**
     * Préréglage « Démarrage pilote » : seuls les modules marqués « pilote » restent actifs, et
     * l'appel se fait par demi-journée (Sprint 2.1 : il n'a pas besoin de l'emploi du temps, désactivé).
     */
    public function appliquerPilote(int $entiteId): void
    {
        $desactives = array_keys(array_filter($this->definitions(), fn (array $d) => ! ($d['pilote'] ?? false) && ! ($d['obligatoire'] ?? false)));
        $this->parametres->definir(self::PARAMETRE, $desactives, $entiteId);
        $this->parametres->definir(self::ACTIVES, [], $entiteId);
        $this->parametres->definir('vie_scolaire.mode_appel', 'demi_journee', $entiteId);
        $this->oublier();
    }

    public function oublier(): void
    {
        $this->desactives = [];
    }

    /** @return list<string> modules connus d'un paramètre de liste (désactivés ou activés sur demande) */
    private function liste(string $parametre, int $entiteId): array
    {
        $valeur = $this->parametres->valeur($parametre, $entiteId);

        return array_values(array_intersect(is_array($valeur) ? $valeur : [], array_keys($this->definitions())));
    }

    /** @param  list<string>  $modules */
    private function libelles(array $modules): string
    {
        return implode(', ', array_map(fn (string $m) => '« '.$this->definitions()[$m]['libelle'].' »', $modules));
    }
}
