<?php

namespace App\Domaine\Finances\Services;

use App\Domaine\Communication\Notifications\AlerteAdministration;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Finances\Modeles\ModePaiement;
use App\Domaine\Finances\Modeles\MouvementCaisse;
use App\Domaine\Finances\Modeles\SessionCaisse;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Parametres;
use App\Domaine\Socle\Support\Montant;
use Illuminate\Support\Facades\DB;

final class SessionsCaisse
{
    public function __construct(
        private readonly EntiteCourante $entite,
        private readonly Parametres $parametres,
    ) {}

    public function ouvertePour(User $caissier): ?SessionCaisse
    {
        return SessionCaisse::query()
            ->where('entite_id', $this->entite->pourSaisie())
            ->where('caissier_id', $caissier->id)
            ->whereNull('cloturee_le')
            ->first();
    }

    public function ouvrir(User $caissier, int $fondInitial): SessionCaisse
    {
        if (! $caissier->can('caisse.gerer')) {
            throw new RegleMetierException('Votre rôle ne permet pas d’ouvrir une caisse.');
        }
        if ($fondInitial < 0) {
            throw new RegleMetierException('Le fond initial doit être un montant entier positif ou nul.');
        }

        return DB::transaction(function () use ($caissier, $fondInitial) {
            // RG-FIN-11 : une seule session ouverte par caissier, quel que soit l'établissement.
            $ouverte = $this->entite->sansCloisonnement(fn () => SessionCaisse::query()->with('entite')
                ->where('caissier_id', $caissier->id)->whereNull('cloturee_le')->lockForUpdate()->first());
            if ($ouverte !== null) {
                throw new RegleMetierException($ouverte->entite_id === $this->entite->pourSaisie()
                    ? 'Vous avez déjà une session de caisse ouverte. Clôturez-la avant d’en ouvrir une autre.'
                    : "Vous avez déjà une caisse ouverte à {$ouverte->entite->nom}. Clôturez-la avant d’en ouvrir une ici.");
            }

            $session = SessionCaisse::query()->create([
                'entite_id' => $this->entite->pourSaisie(),
                'caissier_id' => $caissier->id,
                'ouverte_le' => now(),
                'fond_initial' => $fondInitial,
            ]);

            return $session;
        });
    }

    /**
     * @param  array<string, int>|null  $billetage
     */
    public function cloturer(SessionCaisse $session, User $caissier, int $especesComptees, ?string $commentaire, ?array $billetage = null): SessionCaisse
    {
        if (! $caissier->can('caisse.gerer') || $session->caissier_id !== $caissier->id) {
            throw new RegleMetierException('Seul le caissier propriétaire de cette session peut la clôturer.');
        }
        if ($especesComptees < 0) {
            throw new RegleMetierException('Le montant compté doit être un nombre entier positif ou nul.');
        }

        return DB::transaction(function () use ($session, $especesComptees, $commentaire, $billetage) {
            $verrouillee = SessionCaisse::query()->lockForUpdate()->findOrFail($session->id);
            if (! $verrouillee->estOuverte()) {
                throw new RegleMetierException('Cette session est déjà clôturée.');
            }

            $idsEspeces = ModePaiement::query()->where('est_especes', true)->pluck('id');
            $mouvements = (int) MouvementCaisse::query()
                ->where('session_caisse_id', $verrouillee->id)
                ->whereIn('mode_paiement_id', $idsEspeces)
                ->sum('montant');
            $attendues = $verrouillee->fond_initial + $mouvements;
            $ecart = $especesComptees - $attendues;
            $seuil = $this->parametres->entier('finances.seuil_ecart_caisse', $verrouillee->entite_id);
            $commentaire = trim((string) $commentaire) ?: null;

            if (abs($ecart) > $seuil && $commentaire === null) {
                throw new RegleMetierException('Indiquez un commentaire pour expliquer cet écart de caisse; le directeur en sera informé.');
            }

            $verrouillee->update([
                'cloturee_le' => now(),
                'especes_attendues' => $attendues,
                'especes_comptees' => $especesComptees,
                'ecart' => $ecart,
                'commentaire_ecart' => $commentaire,
                'billetage' => $billetage,
            ]);

            if (abs($ecart) > $seuil) {
                $this->alerterDirecteurs($verrouillee->load('caissier'), $ecart);
            }

            return $verrouillee->refresh();
        });
    }

    private function alerterDirecteurs(SessionCaisse $session, int $ecart): void
    {
        $ids = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', 'directeur')
            ->where('model_has_roles.'.config('permission.column_names.team_foreign_key'), $session->entite_id)
            ->where('model_has_roles.model_type', (new User)->getMorphClass())
            ->pluck('model_has_roles.model_id');

        foreach (User::query()->whereIn('id', $ids)->where('actif', true)->get() as $directeur) {
            $directeur->notify(new AlerteAdministration(
                'Écart de caisse à vérifier',
                sprintf('Caisse de %s, ouverte le %s : %s %s (attendu %s, compté %s). Commentaire : %s',
                    $session->caissier->nomComplet(), $session->ouverte_le->format('d/m/Y à H:i'),
                    $ecart < 0 ? 'manque' : 'excédent', Montant::formater(abs($ecart)),
                    Montant::formater((int) $session->especes_attendues), Montant::formater((int) $session->especes_comptees),
                    $session->commentaire_ecart ?? '—'),
                null,
                'attention',
            ));
        }
    }
}
