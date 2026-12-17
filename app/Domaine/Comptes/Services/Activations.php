<?php

namespace App\Domaine\Comptes\Services;

use App\Domaine\Comptes\Modeles\JetonActivation;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\JournalAudit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Liens d'activation envoyés par e-mail (POR-03, SOC-07) : le titulaire choisit lui-même son
 * mot de passe. Un lien sert une seule fois, expire après 72 heures et un nouveau lien
 * annule le précédent.
 *
 * Aucun lien ne remplace plus un mot de passe oublié (retiré le 17/12/2026, demande du responsable) :
 * l'administration remet un mot de passe temporaire (Comptes::reinitialiserMotDePasse). Les anciens
 * liens de cette nature restent en base, mais ne sont plus acceptés.
 */
final class Activations
{
    public const DUREE_HEURES = 72;

    public const LIEN_INVALIDE = 'Ce lien n’est plus valable (déjà utilisé, remplacé ou trop ancien). Demandez un nouveau lien à l’établissement.';

    public function __construct(
        private readonly Comptes $comptes,
        private readonly JournalAudit $journal,
    ) {}

    /**
     * Émet un lien pour ce compte et renvoie son adresse complète. Un compte n'a qu'un lien valable
     * à la fois : le précédent ne fonctionne plus.
     */
    public function emettre(User $compte, ?User $auteur = null): string
    {
        $jeton = Str::random(48);
        DB::transaction(function () use ($compte, $auteur, $jeton) {
            JetonActivation::query()->where('user_id', $compte->id)->whereNull('utilise_le')->whereNull('annule_le')
                ->update(['annule_le' => now()]);
            JetonActivation::query()->create([
                'user_id' => $compte->id,
                'empreinte' => hash('sha256', $jeton),
                'nature' => JetonActivation::ACTIVATION,
                'expire_le' => now()->addHours(self::DUREE_HEURES),
                'emis_par' => $auteur?->id,
            ]);
        });

        return route('activation', $jeton);
    }

    /** Le compte que ce lien permet d'activer, ou null s'il n'est plus valable. */
    public function compte(string $jeton): ?User
    {
        $ligne = $this->ligne($jeton)->with('utilisateur')->first();

        return $ligne !== null && $ligne->estValable() && $ligne->utilisateur->actif ? $ligne->utilisateur : null;
    }

    /** Enregistre le mot de passe choisi et « consomme » le lien. */
    public function activer(string $jeton, string $motDePasse): User
    {
        return DB::transaction(function () use ($jeton, $motDePasse) {
            $ligne = $this->ligne($jeton)->lockForUpdate()->first();
            if ($ligne === null || ! $ligne->estValable() || ! $ligne->utilisateur->actif) {
                throw new RegleMetierException(self::LIEN_INVALIDE);
            }
            $ligne->update(['utilise_le' => now()]);
            $compte = $ligne->utilisateur;
            $this->comptes->changerMotDePasse($compte, $motDePasse);
            $compte->forceFill(['echecs_connexion' => 0, 'verrouille_jusqu_au' => null])->save();
            // Lien renvoyé par le secrétariat à un parent qui a perdu son mot de passe : l'ancien ne sert plus nulle part.
            $this->comptes->fermerSessions($compte);
            $this->journal->noter($compte, 'activation_compte');

            return $compte;
        });
    }

    /** @return Builder<JetonActivation> */
    private function ligne(string $jeton): Builder
    {
        return JetonActivation::query()->where('empreinte', hash('sha256', $jeton))->where('nature', JetonActivation::ACTIVATION);
    }
}
