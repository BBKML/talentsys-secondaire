<?php

namespace App\Domaine\Socle\Support;

use App\Domaine\Socle\Exceptions\RegleMetierException;
use finfo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Fichier qui se lit dans la plateforme (décision du client du 06/12/2026 : tout se lit en ligne) :
 * ressources de la bibliothèque et supports des cours en ligne. Formats acceptés, poids maximaux et
 * enregistrement sur le disque privé, avec le type lu dans le contenu (un fichier renommé est refusé).
 */
final class FichierLisible
{
    /** Poids maximal d'un document (PDF, image, texte). */
    public const POIDS_MAXIMUM = 10 * 1024 * 1024;

    /** Poids maximal d'une vidéo MP4 ou d'un son MP3 (une leçon filmée de 10 à 15 minutes). */
    public const POIDS_MAXIMUM_MEDIA = 50 * 1024 * 1024;

    /**
     * Extension => types reconnus par le contenu du fichier. Seuls les formats que la plateforme sait
     * lire sont acceptés ; un document Word, PowerPoint ou Excel s'enregistre en PDF.
     */
    public const FORMATS = [
        'pdf' => ['application/pdf'],
        'txt' => ['text/plain'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'mp3' => ['audio/mpeg'],
        'mp4' => ['video/mp4'],
    ];

    /** Formats lourds, soumis à POIDS_MAXIMUM_MEDIA. */
    public const FORMATS_MEDIA = ['mp3', 'mp4'];

    /** Extension => lecteur de la plateforme. */
    public const LECTURE = ['pdf' => 'pdf', 'mp4' => 'video', 'mp3' => 'audio', 'jpg' => 'image', 'jpeg' => 'image', 'png' => 'image', 'txt' => 'texte'];

    public const MESSAGE_FORMAT = 'Format non accepté : PDF, image JPG ou PNG, texte, MP3 ou MP4. Un document Word, PowerPoint ou Excel '
        .'s’enregistre d’abord en PDF (Fichier › Enregistrer sous › PDF) pour se lire dans la plateforme.';

    /**
     * Vérifie le fichier et l'enregistre sur le disque privé, dans ce dossier.
     *
     * @return array{fichier_chemin: string, fichier_nom: string, fichier_taille: int, fichier_type: string}
     */
    public static function stocker(UploadedFile $fichier, string $dossier): array
    {
        $taille = (int) $fichier->getSize();
        $extension = mb_strtolower($fichier->getClientOriginalExtension());
        if (! isset(self::FORMATS[$extension])) {
            throw new RegleMetierException(self::MESSAGE_FORMAT);
        }
        if (in_array($extension, self::FORMATS_MEDIA, true) && $taille > self::POIDS_MAXIMUM_MEDIA) {
            throw new RegleMetierException('Fichier trop lourd : 50 Mo au plus pour une vidéo ou un son. Découpez la leçon en plusieurs parties, ou publiez-la sur YouTube et donnez son lien.');
        }
        if (! in_array($extension, self::FORMATS_MEDIA, true) && $taille > self::POIDS_MAXIMUM) {
            throw new RegleMetierException('Fichier trop lourd : 10 Mo au plus pour un document. Pour un document scanné, réduisez sa résolution.');
        }
        if ($taille === 0) {
            throw new RegleMetierException('Ce fichier est vide.');
        }
        // Type lu dans le contenu du fichier, jamais déduit de son nom.
        $type = (string) (new finfo(FILEINFO_MIME_TYPE))->file((string) $fichier->getRealPath());
        if (! in_array($type, self::FORMATS[$extension], true)) {
            throw new RegleMetierException(self::MESSAGE_FORMAT);
        }
        $nom = Str::limit(Str::ascii(pathinfo($fichier->getClientOriginalName(), PATHINFO_FILENAME)), 120, '');
        $nom = trim((string) preg_replace('/[^A-Za-z0-9 ._-]+/', '-', $nom), ' .-') ?: 'document';
        $chemin = $fichier->storeAs($dossier, Str::uuid().'.'.$extension, 'local');
        if ($chemin === false) {
            throw new RegleMetierException('Le fichier n’a pas pu être enregistré : réessayez.');
        }

        return ['fichier_chemin' => $chemin, 'fichier_nom' => $nom.'.'.$extension, 'fichier_taille' => $taille, 'fichier_type' => $type];
    }

    /** Taille lisible par tous : « 340 ko », « 2,4 Mo ». */
    public static function taille(int $octets): string
    {
        return $octets >= 1048576
            ? number_format($octets / 1048576, 1, ',', ' ').' Mo'
            : max(1, (int) round($octets / 1024)).' ko';
    }

    /** Poids maximal de l'image d'une question d'exercice en ligne (figure, schéma, photo). */
    public const POIDS_MAXIMUM_IMAGE = 2 * 1024 * 1024;

    /**
     * Image JPG ou PNG (question d'un exercice en ligne), vérifiée puis enregistrée comme un fichier lisible.
     *
     * @return array{fichier_chemin: string, fichier_nom: string, fichier_taille: int, fichier_type: string}
     */
    public static function stockerImage(UploadedFile $fichier, string $dossier): array
    {
        if (! in_array(mb_strtolower($fichier->getClientOriginalExtension()), ['jpg', 'jpeg', 'png'], true)) {
            throw new RegleMetierException('Image en JPG ou PNG seulement (une figure, un schéma, une photo).');
        }
        if ((int) $fichier->getSize() > self::POIDS_MAXIMUM_IMAGE) {
            throw new RegleMetierException('Image trop lourde : 2 Mo au plus. Une capture d’écran de la figure suffit.');
        }

        return self::stocker($fichier, $dossier);
    }

    /**
     * Pièce jointe d'une question (18/12/2026) : une image JPG ou PNG de 2 Mo au plus (figure, schéma),
     * ou un PDF de 10 Mo au plus (le sujet d'un devoir).
     *
     * @return array{fichier_chemin: string, fichier_nom: string, fichier_taille: int, fichier_type: string}
     */
    public static function stockerPieceDeQuestion(UploadedFile $fichier, string $dossier): array
    {
        if (mb_strtolower($fichier->getClientOriginalExtension()) === 'pdf') {
            return self::stocker($fichier, $dossier);
        }
        if (! in_array(mb_strtolower($fichier->getClientOriginalExtension()), ['jpg', 'jpeg', 'png'], true)) {
            throw new RegleMetierException('Image en JPG ou PNG (une figure, un schéma, une photo), ou sujet en PDF.');
        }

        return self::stockerImage($fichier, $dossier);
    }

    /**
     * Copie rendue par un élève (18/12/2026) : photo JPG ou PNG de son travail, ou PDF, 10 Mo au plus.
     *
     * @return array{fichier_chemin: string, fichier_nom: string, fichier_taille: int, fichier_type: string}
     */
    public static function stockerCopie(UploadedFile $fichier, string $dossier): array
    {
        if (! in_array(mb_strtolower($fichier->getClientOriginalExtension()), ['jpg', 'jpeg', 'png', 'pdf'], true)) {
            throw new RegleMetierException('Votre copie se rend en photo (JPG ou PNG) ou en PDF.');
        }
        if ((int) $fichier->getSize() > self::POIDS_MAXIMUM) {
            throw new RegleMetierException('Photo trop lourde : 10 Mo au plus. Reprenez-la en qualité normale plutôt qu’en haute définition.');
        }

        return self::stocker($fichier, $dossier);
    }

    /**
     * Pièce jointe d'un message du forum (18/12/2026) : photo JPG ou PNG (un exercice, un schéma au
     * tableau) ou PDF, 10 Mo au plus.
     *
     * @return array{fichier_chemin: string, fichier_nom: string, fichier_taille: int, fichier_type: string}
     */
    public static function stockerPieceDeForum(UploadedFile $fichier, string $dossier): array
    {
        if (! in_array(mb_strtolower($fichier->getClientOriginalExtension()), ['jpg', 'jpeg', 'png', 'pdf'], true)) {
            throw new RegleMetierException('Photo (JPG ou PNG) ou PDF seulement. Un document Word s’enregistre d’abord en PDF.');
        }
        if ((int) $fichier->getSize() > self::POIDS_MAXIMUM) {
            throw new RegleMetierException('Fichier trop lourd : 10 Mo au plus. Reprenez la photo en qualité normale plutôt qu’en haute définition.');
        }

        return self::stocker($fichier, $dossier);
    }

    /** Au-delà, un fichier texte n'est pas affiché dans la page : il se télécharge. */
    public const TEXTE_AFFICHABLE = 300 * 1024;

    /** Contenu d'un fichier texte du disque privé, en UTF-8, s'il n'est pas trop long pour la page. */
    public static function texteAffichable(string $chemin): ?string
    {
        $disque = Storage::disk('local');
        if (! $disque->exists($chemin) || $disque->size($chemin) > self::TEXTE_AFFICHABLE) {
            return null;
        }
        $contenu = (string) $disque->get($chemin);
        $contenu = str_starts_with($contenu, "\xEF\xBB\xBF") ? substr($contenu, 3) : $contenu;

        return mb_check_encoding($contenu, 'UTF-8') ? $contenu : mb_convert_encoding($contenu, 'UTF-8', 'Windows-1252');
    }

    /** Lien internet complet (https://…), ou null s'il est vide. */
    public static function lien(mixed $valeur): ?string
    {
        $lien = trim((string) $valeur);
        if ($lien === '') {
            return null;
        }
        if (mb_strlen($lien) > 500 || ! preg_match('~^https?://~i', $lien) || filter_var($lien, FILTER_VALIDATE_URL) === false) {
            throw new RegleMetierException('Le lien doit être une adresse internet complète, commençant par https://');
        }

        return $lien;
    }
}
