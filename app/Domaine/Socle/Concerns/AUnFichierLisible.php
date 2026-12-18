<?php

namespace App\Domaine\Socle\Concerns;

use App\Domaine\Socle\Support\FichierLisible;

/**
 * Modèle qui porte un fichier lisible dans la plateforme (colonnes fichier_chemin, fichier_nom,
 * fichier_taille, fichier_type) et un lien facultatif : ressource de la bibliothèque, cours en ligne.
 * Le lecteur commun (vue bibliotheque.lecteur) s'en sert.
 *
 * @property string|null $fichier_chemin
 * @property string|null $fichier_nom
 * @property int|null $fichier_taille
 * @property string|null $fichier_type
 * @property string|null $lien
 */
trait AUnFichierLisible
{
    /** Taille du fichier lisible par tous (« 2,4 Mo »). */
    public function tailleLisible(): ?string
    {
        if ($this->fichier_taille === null) {
            return null;
        }

        return $this->fichier_taille >= 1048576
            ? number_format($this->fichier_taille / 1048576, 1, ',', ' ').' Mo'
            : max(1, (int) round($this->fichier_taille / 1024)).' ko';
    }

    /** Extension du fichier, en majuscules (« PDF »), pour l'annoncer avant le téléchargement. */
    public function format(): ?string
    {
        return $this->fichier_nom === null ? null : mb_strtoupper(pathinfo($this->fichier_nom, PATHINFO_EXTENSION));
    }

    /**
     * Comment le fichier se lit dans la plateforme : pdf, video, audio, image ou texte ; null pour un
     * format qui ne s'affiche pas (fichier publié avant que la lecture en ligne soit la règle).
     */
    public function modeLecture(): ?string
    {
        return FichierLisible::LECTURE[mb_strtolower((string) pathinfo((string) $this->fichier_nom, PATHINFO_EXTENSION))] ?? null;
    }

    /** Adresse du lecteur intégré d'une vidéo YouTube, Vimeo ou Dailymotion donnée en lien, sinon null. */
    public function videoIntegree(): ?string
    {
        $lien = (string) $this->lien;
        if (preg_match('~^https?://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:[^#]*&)?v=|embed/|shorts/|live/)|youtu\.be/)([\w-]{11})~i', $lien, $trouve)) {
            return 'https://www.youtube-nocookie.com/embed/'.$trouve[1];
        }
        if (preg_match('~^https?://(?:www\.|player\.)?vimeo\.com/(?:video/)?(\d+)~i', $lien, $trouve)) {
            return 'https://player.vimeo.com/video/'.$trouve[1];
        }
        if (preg_match('~^https?://(?:www\.)?(?:dailymotion\.com/video/|dai\.ly/)([a-z0-9]+)~i', $lien, $trouve)) {
            return 'https://www.dailymotion.com/embed/video/'.$trouve[1];
        }

        return null;
    }

    /** Verbe du bouton qui ouvre le contenu : « Regarder », « Écouter » ou « Lire ». */
    public function actionLecture(): string
    {
        return match (true) {
            $this->modeLecture() === 'video', $this->fichier_chemin === null && $this->videoIntegree() !== null => 'Regarder',
            $this->modeLecture() === 'audio' => 'Écouter',
            default => 'Lire',
        };
    }
}
