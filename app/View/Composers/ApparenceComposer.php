<?php

namespace App\View\Composers;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\Apparence;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Support\Facades\Auth;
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
            // Pages de connexion par espace (30/12/2026) : même couleur que l'espace qui s'ouvre ensuite.
            'apparenceCss' => in_array($vue->name(), ['layouts.app', 'layouts::app', 'layouts.portail'], true) || isset($vue->getData()['connexion'])
                ? $this->apparence->cssInterieur($entite?->id, $this->espace($vue, $entiteId))
                : $this->apparence->css($entite?->id, $this->espace($vue, $entiteId)),
            'apparenceLogo' => $version ? route('apparence.logo', ['entite' => $entite->id, 'v' => $version]) : null,
            // Onglet du navigateur : le logo du campus mis au carré (layouts/icone-onglet).
            'apparenceIcone' => $version ? route('apparence.icone', ['entite' => $entite->id, 'v' => $version]) : null,
            'apparenceNom' => $entite?->nom,
        ]);
    }

    /**
     * Espace dont la page prend la couleur : le portail des familles, l'espace enseignant (même
     * règle que la coquille), la page de connexion de chaque espace (20/12/2026), sinon
     * l'administration (connexion générale et pages publiques comprises).
     */
    private function espace(View $vue, ?int $entiteId): string
    {
        $connexion = $vue->getData()['connexion'] ?? null;
        if (is_array($connexion) && is_string($connexion['apparence'] ?? null) && isset(Apparence::ESPACES[$connexion['apparence']])) {
            return $connexion['apparence'];
        }
        if ($vue->name() === 'layouts.portail') {
            // Le compte d'un élève a son propre portail (et sa couleur) ; un parent, celui des parents.
            return Auth::user()?->eleve_id !== null ? 'eleve' : 'portail';
        }
        $utilisateur = Auth::user();
        if ($entiteId === null || ! $utilisateur instanceof User || ! in_array($vue->name(), ['layouts.app', 'layouts::app'], true)) {
            return 'administration';
        }

        return Coquille::espace($utilisateur->attributions()->get($entiteId, []));
    }
}
