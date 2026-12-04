<?php

namespace App\Domaine\Socle\Services;

use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Socle\Enums\EtatAnnee;
use App\Domaine\Socle\Enums\TypePeriode;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Licence\VerificateurLicence;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Entités du groupe (SOC-03). Leur nombre est limité par la licence (D7). */
final class Entites
{
    public function __construct(
        private readonly VerificateurLicence $licence,
        private readonly AnneesScolaires $annees,
        private readonly Comptes $comptes,
    ) {}

    /** @param  array<string, mixed>  $donnees */
    public function creer(array $donnees): Entite
    {
        $limite = $this->licence->limiteEntites();

        if (Entite::query()->count() >= $limite) {
            throw new RegleMetierException($limite === 1
                ? 'Sans licence de groupe, une seule entité peut être créée. Contactez l’éditeur pour étendre votre licence.'
                : "Votre licence couvre $limite entités. Contactez l’éditeur pour l’étendre.");
        }

        $donnees['code'] = mb_strtoupper(trim((string) $donnees['code']));

        if (Entite::query()->where('code', $donnees['code'])->exists()) {
            throw new RegleMetierException("Le code {$donnees['code']} est déjà utilisé par une autre entité.");
        }

        return DB::transaction(function () use ($donnees) {
            $entite = Entite::query()->create($donnees + ['actif' => true]);

            // La nouvelle entité reçoit les périodes des années ouvertes.
            AnneeScolaire::query()->where('etat', '!=', EtatAnnee::Cloturee)->get()
                ->each(fn (AnneeScolaire $annee) => $this->annees->creerPeriodes($annee, $entite->id, TypePeriode::Trimestre));

            $this->comptes->ouvrirAuxSuperAdministrateurs($entite);

            return $entite;
        });
    }

    /**
     * Logo ou cachet des documents officiels (SOC-03) : PNG ou JPEG, ramené à
     * 600 px au plus (transparence gardée), rangé hors du dossier public.
     */
    public function enregistrerImage(Entite $entite, string $quoi, string $contenu): void
    {
        if (! in_array($quoi, ['logo', 'cachet'], true)) {
            throw new RegleMetierException('Image inconnue.');
        }
        $infos = @getimagesizefromstring($contenu);
        if ($infos === false || ! in_array($infos[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true) || strlen($contenu) > 4 * 1024 * 1024) {
            throw new RegleMetierException('Le '.$quoi.' doit être une image PNG ou JPEG de 4 Mo au plus.');
        }

        $source = imagecreatefromstring($contenu) ?: throw new RegleMetierException('Cette image ne peut pas être lue.');
        $echelle = min(1, 600 / max(imagesx($source), imagesy($source)));
        [$largeur, $hauteur] = [max(1, (int) round(imagesx($source) * $echelle)), max(1, (int) round(imagesy($source) * $echelle))];
        $image = imagecreatetruecolor($largeur, $hauteur);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagecopyresampled($image, $source, 0, 0, 0, 0, $largeur, $hauteur, imagesx($source), imagesy($source));

        ob_start();
        imagepng($image);
        $chemin = 'entites/'.$entite->id.'/'.$quoi.'-'.Str::uuid().'.png';
        Storage::disk('local')->put($chemin, (string) ob_get_clean());

        $champ = $quoi.'_chemin';
        $ancien = $entite->{$champ};
        $entite->update([$champ => $chemin]);
        if ($ancien) {
            Storage::disk('local')->delete($ancien);
        }
    }

    public function retirerImage(Entite $entite, string $quoi): void
    {
        $champ = $quoi === 'cachet' ? 'cachet_chemin' : 'logo_chemin';
        $ancien = $entite->{$champ};
        $entite->update([$champ => null]);
        if ($ancien) {
            Storage::disk('local')->delete($ancien);
        }
    }

    /** @param  array<string, mixed>  $donnees */
    public function modifier(Entite $entite, array $donnees): void
    {
        unset($donnees['code']);
        $entite->update($donnees);
    }
}
