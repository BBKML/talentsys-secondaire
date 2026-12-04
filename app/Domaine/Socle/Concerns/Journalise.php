<?php

namespace App\Domaine\Socle\Concerns;

use App\Domaine\Socle\Services\JournalAudit;
use Illuminate\Database\Eloquent\Model;

/**
 * Trace création, modification et suppression dans journal_audit (SOC-08).
 * Un modèle peut exclure des champs avec `protected array $nonJournalises`.
 */
trait Journalise
{
    public static function bootJournalise(): void
    {
        static::created(fn (Model $modele) => app(JournalAudit::class)->enregistrerChangement($modele, 'creation'));
        static::updated(fn (Model $modele) => app(JournalAudit::class)->enregistrerChangement($modele, 'modification'));
        static::deleted(fn (Model $modele) => app(JournalAudit::class)->enregistrerChangement($modele, 'suppression'));
    }

    /** @return list<string> */
    public function champsNonJournalises(): array
    {
        return property_exists($this, 'nonJournalises') ? $this->nonJournalises : [];
    }
}
