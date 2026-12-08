<?php

namespace App\Domaine\Socle\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Page d'accueil publique, avant la connexion (décision du client du 08/12/2026) : logo et nom du
 * siège, un titre, une accroche, une phrase et une photo de fond, puis « Accédez à votre espace »
 * (Administration, Enseignant, Élève / Parent). Textes et photo sont communs au groupe et réglés
 * dans Paramètres › Apparence. Sans photo déposée : public/images/accueil-defaut.jpg.
 */
final class PageAccueil
{
    public const TEXTES = ['titre' => 80, 'accroche' => 80, 'phrase' => 240];

    public const PHOTO_DEFAUT = 'images/accueil-defaut.jpg';

    public function __construct(
        private readonly Parametres $parametres,
        private readonly JournalAudit $journal,
    ) {}

    /** @return array{titre: string, accroche: string, phrase: string} */
    public function textes(): array
    {
        $textes = [];
        foreach (array_keys(self::TEXTES) as $cle) {
            $textes[$cle] = (string) $this->parametres->valeur('accueil.'.$cle);
        }

        return $textes;
    }

    /** Adresse de la photo de fond : celle de l'établissement, sinon celle livrée. */
    public function photo(): string
    {
        $chemin = $this->chemin();

        return $chemin !== null ? route('accueil.photo', ['v' => substr(md5($chemin), 0, 8)]) : asset(self::PHOTO_DEFAUT);
    }

    public function chemin(): ?string
    {
        $chemin = $this->parametres->valeur('accueil.photo');

        return is_string($chemin) && $chemin !== '' && Storage::disk('local')->exists($chemin) ? $chemin : null;
    }

    /** @param  array<string, mixed>  $textes */
    public function definirTextes(array $textes, User $auteur): void
    {
        foreach (self::TEXTES as $cle => $max) {
            $texte = trim((string) ($textes[$cle] ?? ''));
            if ($cle !== 'accroche' && $texte === '') {
                throw new RegleMetierException('Indiquez le titre et la phrase de la page d’accueil (l’accroche est facultative).');
            }
            if (mb_strlen($texte) > $max) {
                throw new RegleMetierException('Le texte « '.$cle.' » de la page d’accueil tient en '.$max.' caractères.');
            }
            $this->parametres->definir('accueil.'.$cle, $texte);
        }
        $this->noter('accueil_textes', $auteur);
    }

    /** Photo JPEG ou PNG de 8 Mo au plus, ramenée à 1920 px de large en JPEG (connexion lente). */
    public function enregistrerPhoto(string $contenu, User $auteur): void
    {
        $infos = @getimagesizefromstring($contenu);
        if ($infos === false || ! in_array($infos[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true) || strlen($contenu) > 8 * 1024 * 1024) {
            throw new RegleMetierException('La photo doit être une image JPEG ou PNG de 8 Mo au plus.');
        }
        $source = imagecreatefromstring($contenu) ?: throw new RegleMetierException('Cette photo ne peut pas être lue.');
        $echelle = min(1, 1920 / imagesx($source));
        [$largeur, $hauteur] = [max(1, (int) round(imagesx($source) * $echelle)), max(1, (int) round(imagesy($source) * $echelle))];
        $image = imagecreatetruecolor($largeur, $hauteur);
        imagecopyresampled($image, $source, 0, 0, 0, 0, $largeur, $hauteur, imagesx($source), imagesy($source));

        ob_start();
        imagejpeg($image, null, 80);
        $chemin = 'accueil/fond-'.Str::uuid().'.jpg';
        Storage::disk('local')->put($chemin, (string) ob_get_clean());

        $ancien = $this->chemin();
        $this->parametres->definir('accueil.photo', $chemin);
        if ($ancien !== null) {
            Storage::disk('local')->delete($ancien);
        }
        $this->noter('accueil_photo', $auteur);
    }

    /** Retour à la photo livrée. */
    public function retirerPhoto(User $auteur): void
    {
        $ancien = $this->chemin();
        $this->parametres->definir('accueil.photo', null);
        if ($ancien !== null) {
            Storage::disk('local')->delete($ancien);
        }
        $this->noter('accueil_photo', $auteur);
    }

    private function noter(string $action, User $auteur): void
    {
        $siege = Entite::query()->where('siege_unique', 1)->first();
        if ($siege !== null) {
            $this->journal->noter($siege, $action, null, ['par' => $auteur->id]);
        }
    }
}
