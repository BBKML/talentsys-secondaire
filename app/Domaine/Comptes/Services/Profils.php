<?php

namespace App\Domaine\Comptes\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Eleves\Modeles\Tuteur;
use App\Domaine\Eleves\Services\Responsables;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\JournalAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Profil de chaque compte, tenu par son titulaire (décision du client du 06/12/2026) :
 * - photo de profil, carrée, réencodée en JPEG (aucune donnée cachée du fichier d'origine
 *   n'est gardée), montrée partout où la personne apparaît (peutVoirPhoto) ; elle ne remplace
 *   jamais la photo officielle d'un élève, qui reste celle des écrans et des documents ;
 * - téléphone et e-mail, après le mot de passe actuel (ils servent à se connecter et à
 *   recevoir le lien « mot de passe oublié ») ; ils sont recopiés sur la fiche du parent ou
 *   du membre du personnel, pour que l'établissement le joigne à la bonne adresse.
 * Le nom et les prénoms restent tenus par l'établissement (ils figurent sur les documents).
 */
final class Profils
{
    public const COTE_PHOTO = 256;

    public const POIDS_MAXIMUM = 8 * 1024 * 1024;

    public function __construct(
        private readonly Comptes $comptes,
        private readonly JournalAudit $journal,
    ) {}

    public function changerPhoto(User $compte, string $contenu): void
    {
        if (strlen($contenu) > self::POIDS_MAXIMUM) {
            throw new RegleMetierException('Photo trop lourde : 8 Mo au plus.');
        }
        $infos = @getimagesizefromstring($contenu);
        if ($infos === false || ! in_array($infos[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw new RegleMetierException('Choisissez une photo JPEG, PNG ou WebP.');
        }
        $source = @imagecreatefromstring($contenu);
        if ($source === false) {
            throw new RegleMetierException('Cette image ne peut pas être lue : essayez une autre photo.');
        }

        // Carré centré, fond blanc (une image PNG transparente ne devient pas noire).
        [$largeur, $hauteur] = [imagesx($source), imagesy($source)];
        $cote = min($largeur, $hauteur);
        $photo = imagecreatetruecolor(self::COTE_PHOTO, self::COTE_PHOTO);
        imagefill($photo, 0, 0, (int) imagecolorallocate($photo, 255, 255, 255));
        imagecopyresampled($photo, $source, 0, 0, (int) (($largeur - $cote) / 2), (int) (($hauteur - $cote) / 2), self::COTE_PHOTO, self::COTE_PHOTO, $cote, $cote);
        ob_start();
        imagejpeg($photo, null, 85);
        $jpeg = (string) ob_get_clean();

        $chemin = 'photos/comptes/'.Str::uuid().'.jpg';
        Storage::disk('local')->put($chemin, $jpeg);
        $ancien = $compte->photo_chemin;
        $compte->forceFill(['photo_chemin' => $chemin])->save();
        if ($ancien !== null) {
            Storage::disk('local')->delete($ancien);
        }
    }

    public function retirerPhoto(User $compte): void
    {
        $ancien = $compte->photo_chemin;
        if ($ancien === null) {
            return;
        }
        $compte->forceFill(['photo_chemin' => null])->save();
        Storage::disk('local')->delete($ancien);
    }

    /**
     * Qui voit la photo de profil d'un compte (décision du client du 06/12/2026 : elle s'applique
     * partout où la personne apparaît) :
     * - son titulaire et le super administrateur ;
     * - le personnel de l'établissement, pour tout compte (comptes, annuaires, fiches, listes d'élèves) ;
     * - une famille (parent ou élève), pour les membres du personnel (contacts de la classe) et, pour
     *   un parent, les comptes élèves de ses enfants. Jamais la photo d'une autre famille.
     */
    public function peutVoirPhoto(User $demandeur, User $compte): bool
    {
        if ($demandeur->id === $compte->id) {
            return true;
        }
        $roles = $demandeur->attributions()->flatten();
        if ($roles->diff(['parent', 'eleve'])->isNotEmpty()) {
            return true; // personnel, super administrateur compris
        }
        if ($compte->personnel_id !== null) {
            return true;
        }

        return $demandeur->tuteur_id !== null && $compte->eleve_id !== null
            && Responsabilite::query()->whereIn('tuteur_id', app(Responsables::class)->tuteursDuCompte($demandeur))->where('eleve_id', $compte->eleve_id)->exists();
    }

    /** Chemin de la photo sur le disque privé, si elle existe encore. */
    public function cheminPhoto(User $compte): ?string
    {
        return $compte->photo_chemin !== null && Storage::disk('local')->exists($compte->photo_chemin) ? $compte->photo_chemin : null;
    }

    /**
     * Change le téléphone et l'adresse e-mail du compte, recopiés sur la fiche du parent ou du personnel.
     *
     * @return bool vrai si quelque chose a changé
     */
    public function modifierCoordonnees(User $compte, ?string $telephone, ?string $email, string $motDePasseActuel): bool
    {
        if (! Hash::check($motDePasseActuel, $compte->password)) {
            throw new RegleMetierException('Le mot de passe actuel est incorrect : il protège votre compte quand vous changez ces coordonnées.');
        }
        // L'élève se connecte par son matricule : téléphone et e-mail lui sont facultatifs.
        [$telephone, $email] = $this->comptes->identifiants($telephone, $email, $compte->id, $compte->eleve_id === null);
        if ($compte->tuteur_id !== null && $telephone === null) {
            throw new RegleMetierException('Gardez un numéro de téléphone : l’établissement vous joint par ce numéro.');
        }
        // S2-11 : depuis le portail, jamais le numéro d'un autre responsable (il verrait ses enfants) ;
        // les fiches qui partagent déjà ce compte ne comptent pas.
        $fiches = app(Responsables::class)->tuteursDuCompte($compte);
        if ($compte->tuteur_id !== null && Tuteur::query()->where('telephone', $telephone)->whereNotIn('id', $fiches)->exists()) {
            throw new RegleMetierException('Ce numéro est déjà celui d’un autre responsable d’élève : adressez-vous au secrétariat.');
        }
        if ($telephone === $compte->telephone && $email === $compte->email) {
            return false;
        }

        DB::transaction(function () use ($compte, $telephone, $email, $fiches) {
            $compte->forceFill(['telephone' => $telephone, 'email' => $email])->save();
            if ($compte->tuteur_id !== null) {
                // Le numéro suit sur toutes les fiches du compte partagé ; l'adresse, sur la sienne seulement.
                Tuteur::query()->whereIn('id', $fiches)->get()->each(fn (Tuteur $t) => $t->update(['telephone' => $telephone]));
                Tuteur::query()->whereKey($compte->tuteur_id)->first()?->update(['email' => $email]);
            }
            if ($compte->personnel_id !== null) {
                Personnel::query()->whereKey($compte->personnel_id)->first()?->update(['telephone' => $telephone, 'email' => $email]);
            }
            $this->journal->noter($compte, 'profil_modifie', 'Coordonnées changées par le titulaire du compte');
        });

        return true;
    }
}
