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

        $version = $entite?->logo_chemin ? substr(md5($entite->logo_chemin), 0, 8) : null;
        $vue->with([
            'apparenceCss' => $this->apparence->css($entite?->id),
            'apparenceLogo' => $version ? route('apparence.logo', ['entite' => $entite->id, 'v' => $version]) : null,
            // Onglet du navigateur : le logo du campus mis au carré (layouts/icone-onglet).
            'apparenceIcone' => $version ? route('apparence.icone', ['entite' => $entite->id, 'v' => $version]) : null,
            'apparenceNom' => $entite?->nom,
        ]);
    }
}
