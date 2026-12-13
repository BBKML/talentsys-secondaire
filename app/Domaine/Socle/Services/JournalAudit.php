<?php

namespace App\Domaine\Socle\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Écriture du journal d'audit. Jamais bloquant pour l'action tracée : le
 * journal est en ajout seul, sans clé étrangère.
 */
final class JournalAudit
{
    /** Objet des entrées d'export (B-04) : pas un modèle, pas de numéro. */
    public const EXPORT = 'export';

    /** Champs jamais copiés dans le journal. */
    private const EXCLUS = ['password', 'remember_token', 'created_at', 'updated_at'];

    public function __construct(private readonly EntiteCourante $entiteCourante) {}

    public function enregistrerChangement(Model $modele, string $action): void
    {
        $exclus = array_merge(self::EXCLUS, method_exists($modele, 'champsNonJournalises') ? $modele->champsNonJournalises() : []);

        [$avant, $apres] = match ($action) {
            'creation' => [null, $this->filtrer($modele->getAttributes(), $exclus)],
            'suppression' => [$this->filtrer($modele->getAttributes(), $exclus), null],
            default => [
                $this->filtrer(array_intersect_key($modele->getOriginal(), $modele->getChanges()), $exclus),
                $this->filtrer($modele->getChanges(), $exclus),
            ],
        };

        if ($action === 'modification' && $apres === []) {
            return;
        }

        $this->ecrire($modele, $action, $avant, $apres, null);
    }

    /**
     * Action métier sans changement de colonne évident (clôture, réouverture,
     * réinitialisation de mot de passe…), avec son motif éventuel.
     *
     * @param  array<string, mixed>  $donnees
     */
    public function noter(Model $sujet, string $action, ?string $motif = null, array $donnees = []): void
    {
        $this->ecrire($sujet, $action, null, $donnees ?: null, $motif);
    }

    /**
     * Fichier de données sorti de l'application (Excel, PDF de listes, codes d'accès…) : qui l'a
     * extrait, quand, avec quels filtres (audit B-04). Objet « export », sans numéro.
     *
     * @param  array<string, mixed>  $filtres
     */
    public function noterExport(string $libelle, array $filtres = []): void
    {
        $filtres = array_filter($filtres, fn ($valeur) => $valeur !== null && $valeur !== '' && $valeur !== []);
        $this->inserer(self::EXPORT, 0, $this->entiteCourante->principale(), 'export', null,
            ['libelle' => $libelle] + ($filtres === [] ? [] : ['filtres' => $filtres]), null);
    }

    /**
     * @param  array<string, mixed>|null  $avant
     * @param  array<string, mixed>|null  $apres
     */
    private function ecrire(Model $sujet, string $action, ?array $avant, ?array $apres, ?string $motif): void
    {
        $brut = $sujet->getAttributes()['entite_id'] ?? null;
        $entite = $brut !== null ? (int) $brut : $this->entiteCourante->principale();
        $this->inserer($sujet->getMorphClass(), (int) $sujet->getKey(), $entite, $action, $avant, $apres, $motif);
    }

    /**
     * @param  array<string, mixed>|null  $avant
     * @param  array<string, mixed>|null  $apres
     */
    private function inserer(string $type, int $id, ?int $entite, string $action, ?array $avant, ?array $apres, ?string $motif): void
    {
        $requete = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        DB::table('journal_audit')->insert([
            'user_id' => Auth::id(),
            'entite_id' => $entite,
            'sujet_type' => $type,
            'sujet_id' => $id,
            'action' => $action,
            'avant' => $avant === null ? null : json_encode($avant, JSON_UNESCAPED_UNICODE),
            'apres' => $apres === null ? null : json_encode($apres, JSON_UNESCAPED_UNICODE),
            'motif' => $motif,
            'ip' => $requete?->ip(),
            'agent' => $requete ? mb_substr((string) $requete->userAgent(), 0, 255) : null,
            'cree_le' => now()->format('Y-m-d H:i:s.v'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $valeurs
     * @param  list<string>  $exclus
     * @return array<string, mixed>
     */
    private function filtrer(array $valeurs, array $exclus): array
    {
        return array_diff_key($valeurs, array_flip($exclus));
    }
}
