<?php

namespace App\Domaine\Comptes\Services;

use App\Domaine\Comptes\Modeles\JetonActivation;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\JournalAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Liens d'activation envoyés par e-mail (POR-03, SOC-07) : le titulaire choisit lui-même son
 * mot de passe. Un lien sert une seule fois, expire après 72 heures et un nouveau lien
 * annule le précédent.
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
     * à la fois : le précédent, quelle que soit sa nature, ne fonctionne plus.
     */
    public function emettre(User $compte, ?User $auteur = null, string $nature = JetonActivation::ACTIVATION, ?int $minutes = null): string
    {
        $jeton = Str::random(48);
        DB::transaction(function () use ($compte, $auteur, $jeton, $nature, $minutes) {
            JetonActivation::query()->where('user_id', $compte->id)->whereNull('utilise_le')->whereNull('annule_le')
                ->update(['annule_le' => now()]);
            JetonActivation::query()->create([
                'user_id' => $compte->id,
                'empreinte' => hash('sha256', $jeton),
                'nature' => $nature,
                'expire_le' => $minutes !== null ? now()->addMinutes($minutes) : now()->addHours(self::DUREE_HEURES),
                'emis_par' => $auteur?->id,
            ]);
        });

        return $nature === JetonActivation::REINITIALISATION ? route('mot-de-passe.reinitialiser', $jeton) : route('activation', $jeton);
    }

    /** Le compte que ce lien permet d'activer, ou null s'il n'est plus valable. */
    public function compte(string $jeton): ?User
    {
        $ligne = $this->ligne($jeton);

        return $ligne !== null && $ligne->estValable() && $ligne->utilisateur->actif ? $ligne->utilisateur : null;
    }

    /** Enregistre le mot de passe choisi et « consomme » le lien. */
    public function activer(string $jeton, string $motDePasse): User
    {
        return DB::transaction(function () use ($jeton, $motDePasse) {
            $ligne = JetonActivation::query()->where('empreinte', hash('sha256', $jeton))->lockForUpdate()->first();
            if ($ligne === null || ! $ligne->estValable() || ! $ligne->utilisateur->actif) {
                throw new RegleMetierException(self::LIEN_INVALIDE);
            }
            $ligne->update(['utilise_le' => now()]);
            $compte = $ligne->utilisateur;
            $this->comptes->changerMotDePasse($compte, $motDePasse);
            $compte->forceFill(['echecs_connexion' => 0, 'verrouille_jusqu_au' => null])->save();
            $this->journal->noter($compte, $ligne->nature === JetonActivation::REINITIALISATION ? 'mdp_reinitialise' : 'activation_compte');
            if ($ligne->nature === JetonActivation::REINITIALISATION) {
                // Les sessions ouvertes ailleurs avec l'ancien mot de passe sont fermées.
                if (Schema::hasTable((string) config('session.table'))) {
                    DB::table((string) config('session.table'))->where('user_id', $compte->id)->delete();
                }
            }

            return $compte;
        });
    }

    private function ligne(string $jeton): ?JetonActivation
    {
        return JetonActivation::query()->with('utilisateur')->where('empreinte', hash('sha256', $jeton))->first();
    }
}
