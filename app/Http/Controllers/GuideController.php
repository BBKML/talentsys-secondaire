<?php

namespace App\Http\Controllers;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Guide d'utilisation illustré (docs/guide-utilisateur) : le PDF complet et un PDF par rôle, ouverts
 * dans le navigateur depuis l'aide. Lecture seule ; seuls les fichiers de la liste sont servis.
 */
class GuideController extends Controller
{
    /** Clé de l'adresse => fichier du dossier docs/guide-utilisateur. */
    public const FICHIERS = [
        'complet' => 'Guide-TalentSys-Secondaire-v1.3.pdf',
        'secretaire' => 'Guide-Secretaire.pdf',
        'caissier' => 'Guide-Caissier.pdf',
        'comptable' => 'Guide-Comptable.pdf',
        'enseignant' => 'Guide-Enseignant.pdf',
        'educateur' => 'Guide-Educateur.pdf',
        'censeur' => 'Guide-Censeur.pdf',
        'directeur' => 'Guide-Directeur.pdf',
        'administrateur' => 'Guide-Administrateur.pdf',
        'parent' => 'Guide-Parent.pdf',
    ];

    /** Personnel : n'importe lequel des guides (un compte peut avoir plusieurs rôles). */
    public function personnel(string $guide): BinaryFileResponse
    {
        return $this->servir($guide);
    }

    /** Portail des familles : le guide des parents et des élèves seulement. */
    public function portail(): BinaryFileResponse
    {
        return $this->servir('parent');
    }

    private function servir(string $guide): BinaryFileResponse
    {
        $fichier = self::FICHIERS[$guide] ?? null;
        $chemin = $fichier ? base_path('docs/guide-utilisateur/'.$fichier) : null;
        abort_unless($chemin && is_file($chemin), 404);

        return response()->file($chemin, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$fichier.'"',
        ]);
    }
}
