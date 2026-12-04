<?php

namespace App\Domaine\Socle\Licence;

use Carbon\CarbonImmutable;

final readonly class EtatLicence
{
    public const VALIDE = 'valide';

    public const SUPPORT_EXPIRE = 'support_expire';

    public const ABSENTE = 'absente';

    public const INVALIDE = 'invalide';

    public function __construct(
        public string $statut,
        public ?string $titulaire = null,
        public ?int $entitesMax = null,
        public ?CarbonImmutable $supportJusquAu = null,
    ) {}

    /** Signature vérifiée : la licence compte, même après la fin du support. */
    public function estAuthentique(): bool
    {
        return in_array($this->statut, [self::VALIDE, self::SUPPORT_EXPIRE], true);
    }

    public function message(): string
    {
        return match ($this->statut) {
            self::VALIDE => "Licence valide jusqu'au {$this->supportJusquAu?->format('d/m/Y')} (support et mises à jour).",
            self::SUPPORT_EXPIRE => "Le support a pris fin le {$this->supportJusquAu?->format('d/m/Y')}. Le logiciel reste entièrement utilisable ; seules les mises à jour sont interrompues.",
            self::ABSENTE => 'Aucune licence installée. Le logiciel fonctionne avec une seule entité.',
            default => 'Le fichier de licence est invalide. Le logiciel fonctionne avec une seule entité. Contactez l’éditeur.',
        };
    }
}
