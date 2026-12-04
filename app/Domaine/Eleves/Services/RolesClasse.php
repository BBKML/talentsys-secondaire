<?php

namespace App\Domaine\Eleves\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\RoleClasse;
use App\Domaine\Eleves\Modeles\RoleEleve;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Rôles d'élèves dans la classe (ELV-15) : chef de classe, sous-chef et rôles paramétrables,
 * élus en début d'année, datés et historisés. Le censeur désigne dans toutes les classes ; le
 * professeur principal et l'éducateur, dans les leurs (décision du client du 04/12/2026).
 * RG-ELV-10 : au plus un chef et un sous-chef en fonction ; élire un remplaçant clôt le mandat
 * du précédent à la même date.
 */
final class RolesClasse
{
    public function __construct(private readonly Comptes $comptes) {}

    public function peutGerer(User $utilisateur, Classe $classe): bool
    {
        if (! $utilisateur->can('roles-classe.gerer')) {
            return false;
        }
        if ($this->comptes->estSuperAdministrateur($utilisateur) || $utilisateur->can('classes.modifier')) {
            return true;
        }

        return $utilisateur->personnel_id !== null
            && in_array($utilisateur->personnel_id, [$classe->professeur_principal_id, $classe->educateur_id], true);
    }

    /**
     * Classes de l'année où ce compte désigne les rôles.
     *
     * @return Collection<int, Classe>
     */
    public function classesGerables(User $utilisateur, AnneeScolaire $annee): Collection
    {
        return Classe::query()->with('niveau')->where('annee_scolaire_id', $annee->id)->where('archivee', false)->get()
            ->filter(fn (Classe $c) => $this->peutGerer($utilisateur, $c))
            ->sortBy(fn (Classe $c) => [$c->niveau->ordre, $c->nom])->values();
    }

    /**
     * Mandats en cours dans la classe à cette date, élèves toujours présents.
     *
     * @return Collection<int, RoleClasse>
     */
    public function enCours(Classe $classe, ?CarbonImmutable $le = null): Collection
    {
        $le ??= CarbonImmutable::today();

        return RoleClasse::query()->with(['role', 'inscription.eleve'])->where('classe_id', $classe->id)->enCoursLe($le)->get()
            ->filter(fn (RoleClasse $r) => $r->inscription->etat === EtatInscription::Active || ($r->inscription->date_depart !== null && $r->inscription->date_depart->gt($le)))
            ->sortBy(fn (RoleClasse $r) => [$r->role->ordre, $r->role->libelle])->values();
    }

    /**
     * Rôles en cours d'un élève, pour sa fiche et la liste de classe.
     *
     * @return list<string>
     */
    public function rolesDe(Inscription $inscription, ?CarbonImmutable $le = null): array
    {
        return RoleClasse::query()->with('role')->where('inscription_id', $inscription->id)->where('classe_id', $inscription->classe_id)
            ->enCoursLe($le ?? CarbonImmutable::today())->get()->sortBy(fn (RoleClasse $r) => $r->role->ordre)
            ->map(fn (RoleClasse $r) => $r->role->libelle)->values()->all();
    }

    /** @return Collection<int, RoleClasse> tous les mandats de la classe, les plus récents d'abord */
    public function historique(Classe $classe): Collection
    {
        return RoleClasse::query()->with(['role', 'inscription.eleve'])->where('classe_id', $classe->id)
            ->orderByDesc('date_debut')->orderByDesc('id')->get();
    }

    public function designer(Classe $classe, Inscription $inscription, RoleEleve $role, CarbonImmutable $date, User $auteur): RoleClasse
    {
        if (! $this->peutGerer($auteur, $classe)) {
            throw new RegleMetierException('Seuls le censeur, le professeur principal et l’éducateur de la classe désignent ses responsables.');
        }
        $annee = $classe->anneeScolaire;
        $annee->exigerModifiable();
        if (! $role->actif) {
            throw new RegleMetierException("Le rôle « {$role->libelle} » n’est plus proposé.");
        }
        if ($inscription->classe_id !== $classe->id || $inscription->etat !== EtatInscription::Active) {
            throw new RegleMetierException("{$inscription->eleve->nomComplet()} n’est pas un élève présent de la {$classe->nom}.");
        }
        if ($date->lt($annee->date_debut) || $date->gt($annee->date_fin) || $date->gt(CarbonImmutable::today())) {
            throw new RegleMetierException('La date de l’élection doit se situer dans l’année et au plus tard aujourd’hui.');
        }

        return DB::transaction(function () use ($classe, $inscription, $role, $date, $auteur) {
            $enCours = RoleClasse::query()->with('role')->where('classe_id', $classe->id)->whereNull('date_fin')->lockForUpdate()->get();
            if ($enCours->contains(fn (RoleClasse $r) => $r->role_eleve_id === $role->id && $r->inscription_id === $inscription->id)) {
                throw new RegleMetierException("{$inscription->eleve->prenoms} est déjà {$role->libelle} : rien à changer.");
            }
            $aClore = $enCours->filter(fn (RoleClasse $r) => $role->un_par_classe && $r->role_eleve_id === $role->id)
                // Un élève ne tient qu'un rôle « un par classe » : le sous-chef élu chef quitte son ancien rôle.
                ->merge($enCours->filter(fn (RoleClasse $r) => $role->un_par_classe && $r->role->un_par_classe && $r->inscription_id === $inscription->id));
            foreach ($aClore as $mandat) {
                if ($mandat->date_debut->gt($date)) {
                    throw new RegleMetierException("Le mandat en cours ({$mandat->role->libelle}) commence le {$mandat->date_debut->format('d/m/Y')} : la nouvelle élection ne peut pas être antérieure.");
                }
                $mandat->update(['date_fin' => $date->toDateString(), 'en_cours_unique' => null]);
            }

            return RoleClasse::query()->create([
                'entite_id' => $classe->entite_id, 'classe_id' => $classe->id, 'inscription_id' => $inscription->id,
                'role_eleve_id' => $role->id, 'date_debut' => $date->toDateString(), 'date_fin' => null,
                'en_cours_unique' => $role->un_par_classe ? 1 : null, 'designe_par' => $auteur->id,
            ]);
        });
    }

    public function terminer(RoleClasse $mandat, CarbonImmutable $date, User $auteur): void
    {
        if (! $this->peutGerer($auteur, $mandat->classe)) {
            throw new RegleMetierException('Seuls le censeur, le professeur principal et l’éducateur de la classe modifient ses responsables.');
        }
        if ($mandat->date_fin !== null) {
            throw new RegleMetierException('Ce mandat est déjà terminé.');
        }
        if ($date->lt($mandat->date_debut) || $date->gt(CarbonImmutable::today())) {
            throw new RegleMetierException('La fin du mandat se situe entre son début et aujourd’hui.');
        }
        $mandat->update(['date_fin' => $date->toDateString(), 'en_cours_unique' => null]);
    }

    /** Ajoute un rôle au catalogue (Paramètres › Vie scolaire). */
    public function creerRole(string $libelle, bool $unParClasse, User $auteur): RoleEleve
    {
        if (! $auteur->can('vie-scolaire.parametrer')) {
            throw new RegleMetierException('Votre rôle ne permet pas de modifier les rôles d’élèves.');
        }
        $libelle = trim($libelle);
        if (mb_strlen($libelle) < 3 || mb_strlen($libelle) > 60) {
            throw new RegleMetierException('Indiquez le nom du rôle (3 à 60 caractères), par exemple « Responsable de la propreté ».');
        }
        if (RoleEleve::query()->where('libelle', $libelle)->exists()) {
            throw new RegleMetierException("Le rôle « $libelle » existe déjà.");
        }

        return RoleEleve::query()->create(['libelle' => $libelle, 'un_par_classe' => $unParClasse, 'actif' => true, 'ordre' => (int) RoleEleve::query()->max('ordre') + 1]);
    }

    /** Un rôle retiré n'est plus proposé ; ses mandats passés restent dans l'historique. */
    public function basculerRole(RoleEleve $role, User $auteur): void
    {
        if (! $auteur->can('vie-scolaire.parametrer')) {
            throw new RegleMetierException('Votre rôle ne permet pas de modifier les rôles d’élèves.');
        }
        $role->update(['actif' => ! $role->actif]);
    }
}
