<?php

namespace App\View\Composers;

use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\Apparence;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\View\View;

/**
 * Couleur et logo du campus (Phase 2, module 6) pour les mises en page : le campus de
 * travail une fois connecté, sinon le siège (page de connexion, portail).
 */
final class ApparenceComposer
{
    public function __construct(
        private readonly Apparence $apparence,
        private readonly EntiteCourante $entiteCourante,
    ) {}

    public function compose(View $vue): void
    {
        $entiteId = $this->entiteCourante->principale();
        $entite = $entiteId !== null ? Entite::query()->find($entiteId) : $this->apparence->siege();

        $vue->with([
            'apparenceCss' => $this->apparence->css($entite?->id),
            'apparenceLogo' => $entite?->logo_chemin ? route('apparence.logo', ['entite' => $entite->id, 'v' => substr(md5($entite->logo_chemin), 0, 8)]) : null,
            'apparenceNom' => $entite?->nom,
        ]);
    }
}
