<?php

namespace App\Domaine\Socle\Services;

use App\Domaine\Communication\Notifications\AlerteAdministration;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Enums\StatutDemande;
use App\Domaine\Socle\Enums\TypeDemande;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\DemandeValidation;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Demandes soumises à validation (remise, annulation…) : personne ne valide sa
 * propre demande (RG-ROL-05, CA-ROL-02) ; une demande n'est décidée qu'une fois.
 */
final class DemandesValidation
{
    public function creer(TypeDemande $type, Model $sujet, string $resume, User $auteur, int $entiteId): DemandeValidation
    {
        $demande = DemandeValidation::query()->create([
            'entite_id' => $entiteId,
            'type' => $type,
            'sujet_type' => $sujet->getMorphClass(),
            'sujet_id' => $sujet->getKey(),
            'resume' => mb_substr($resume, 0, 255),
            'statut' => StatutDemande::EnAttente,
            'demandee_par' => $auteur->id,
        ]);

        foreach ($this->decideurs($type, $entiteId) as $decideur) {
            if ($decideur->id !== $auteur->id) {
                $decideur->notify(new AlerteAdministration($type->libelle().' à valider', $resume, 'validations', 'attention'));
            }
        }

        return $demande;
    }

    /**
     * Demandes en attente que ce compte peut décider dans l'entité active.
     *
     * @return Collection<int, DemandeValidation>
     */
    public function enAttentePour(User $utilisateur): Collection
    {
        $types = array_filter(TypeDemande::cases(), fn (TypeDemande $t) => $utilisateur->can($t->permission()));

        return DemandeValidation::query()
            ->with(['demandeur', 'sujet'])
            ->where('statut', StatutDemande::EnAttente)
            ->whereIn('type', array_map(fn (TypeDemande $t) => $t->value, $types))
            ->orderBy('created_at')
            ->get();
    }

    public function decider(DemandeValidation $demande, User $decideur, bool $valider, ?string $commentaire = null): void
    {
        if (! $decideur->can($demande->type->permission())) {
            throw new RegleMetierException('Votre rôle ne permet pas de décider de ce type de demande.');
        }
        if ($demande->demandee_par === $decideur->id) {
            throw new RegleMetierException('Vous ne pouvez pas valider votre propre demande : un autre compte doit décider.');
        }
        $commentaire = trim((string) $commentaire) ?: null;
        if (! $valider && $commentaire === null) {
            throw new RegleMetierException('Indiquez le motif du refus : il sera communiqué au demandeur.');
        }

        DB::transaction(function () use ($demande, $decideur, $valider, $commentaire) {
            // Deux décideurs au même instant : le second trouve la demande déjà traitée.
            $verrouillee = DemandeValidation::query()->lockForUpdate()->findOrFail($demande->id);
            if ($verrouillee->statut !== StatutDemande::EnAttente) {
                throw new RegleMetierException('Cette demande a déjà été traitée.');
            }

            $verrouillee->update([
                'statut' => $valider ? StatutDemande::Validee : StatutDemande::Refusee,
                'decidee_par' => $decideur->id,
                'decidee_le' => now(),
                'commentaire' => $commentaire,
            ]);
            app($verrouillee->type->traitement())->appliquerDecision($verrouillee, $valider);
            $demande->setRawAttributes($verrouillee->getAttributes(), true);
        });

        $demande->loadMissing('demandeur');
        $demande->demandeur->notify(new AlerteAdministration(
            $demande->type->libelle().($valider ? ' validée' : ' refusée'),
            $demande->resume.($commentaire ? ' — '.$commentaire : ''),
            null,
            $valider ? 'succes' : 'attention',
        ));
    }

    /**
     * Comptes de l'entité qui peuvent décider de ce type de demande.
     *
     * @return Collection<int, User>
     */
    private function decideurs(TypeDemande $type, int $entiteId): Collection
    {
        $ids = DB::table('model_has_roles')
            ->join('role_has_permissions', 'role_has_permissions.role_id', '=', 'model_has_roles.role_id')
            ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->where('permissions.name', $type->permission())
            ->where('model_has_roles.'.config('permission.column_names.team_foreign_key'), $entiteId)
            ->where('model_has_roles.model_type', (new User)->getMorphClass())
            ->distinct()->pluck('model_has_roles.model_id');

        return User::query()->whereIn('id', $ids)->where('actif', true)->get();
    }
}
