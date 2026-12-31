<?php

namespace App\Domaine\Eleves\Services;

use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\JournalAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Identité de l'élève (ELV-02), doublons (RG-ELV-02), matricule (RG-ELV-03), photo. */
final class Eleves
{
    /** Photo d'identité : 4 × 5, assez nette pour la carte scolaire. */
    public const PHOTO_LARGEUR = 480;

    public const PHOTO_HAUTEUR = 600;

    public function __construct(
        private readonly EntiteCourante $entiteCourante,
        private readonly JournalAudit $journal,
    ) {}

    /**
     * Élèves du groupe aux mêmes nom, prénoms et date de naissance (RG-ELV-02).
     * Des jumeaux ont des prénoms différents : ils ne se signalent pas.
     *
     * @return Collection<int, Eleve>
     */
    public function doublons(string $nom, string $prenoms, ?string $dateNaissance, ?int $sauf = null): Collection
    {
        if (trim($nom) === '' || trim($prenoms) === '' || ! $dateNaissance) {
            return new Collection;
        }

        // Comparaison sans accents ni majuscules, grâce à la collation utf8mb4_unicode_ci.
        return $this->entiteCourante->sansCloisonnement(fn () => Eleve::query()
            ->where('nom', trim($nom))
            ->where('prenoms', trim($prenoms))
            ->where('date_naissance', rescue(fn () => CarbonImmutable::parse($dateNaissance)->toDateString(), '0000-00-00', false))
            ->when($sauf, fn ($q) => $q->whereKeyNot($sauf))
            ->get());
    }

    /**
     * Fiche d'un nouvel élève. Un doublon possible bloque, sauf confirmation
     * explicite qu'il s'agit d'une autre personne (journalisée).
     *
     * @param  array<string, mixed>  $identite
     */
    public function creer(array $identite, string $matricule, bool $autrePersonneConfirmee = false): Eleve
    {
        $valeurs = $this->valider($identite);
        $doublons = $this->doublons($valeurs['nom'], $valeurs['prenoms'], $valeurs['date_naissance']->toDateString());

        if ($doublons->isNotEmpty() && ! $autrePersonneConfirmee) {
            throw new RegleMetierException("Un élève porte déjà ce nom et cette date de naissance (matricule {$doublons->first()->matricule}). Choisissez sa fiche, ou confirmez qu'il s'agit d'une autre personne.");
        }

        $eleve = Eleve::query()->create($valeurs + ['matricule' => $matricule]);

        if ($doublons->isNotEmpty()) {
            $this->journal->noter($eleve, 'doublon_ecarte', 'Homonyme confirmé comme une autre personne', ['homonymes' => $doublons->pluck('matricule')->all()]);
        }

        return $eleve;
    }

    /** @param  array<string, mixed>  $identite */
    public function modifier(Eleve $eleve, array $identite): void
    {
        $eleve->update($this->valider($identite, $eleve));
    }

    /** RG-ELV-03 : réservé à l'administrateur, motif journalisé. */
    public function corrigerMatricule(Eleve $eleve, string $matricule, string $motif): void
    {
        $matricule = mb_strtoupper(trim($matricule));
        if ($matricule === '' || mb_strlen($matricule) > 20) {
            throw new RegleMetierException('Le matricule est obligatoire (20 caractères au plus).');
        }
        if (mb_strlen(trim($motif)) < 10) {
            throw new RegleMetierException('Indiquez le motif de la correction (10 caractères au moins).');
        }
        if (Eleve::query()->where('matricule', $matricule)->whereKeyNot($eleve->id)->exists()) {
            throw new RegleMetierException("Le matricule $matricule est déjà attribué.");
        }

        $ancien = $eleve->matricule;
        $eleve->update(['matricule' => $matricule]);
        $this->journal->noter($eleve, 'correction_matricule', trim($motif), ['avant' => $ancien, 'apres' => $matricule]);
    }

    /**
     * Photo d'identité (fichier ou webcam, déjà recadrée dans le navigateur) :
     * contrôlée, ramenée à 480 × 600 en JPEG, rangée hors du dossier public.
     */
    public function enregistrerPhoto(Eleve $eleve, string $contenu): void
    {
        $jpeg = $this->photoRecadree($contenu);

        $chemin = 'photos/eleves/'.Str::uuid().'.jpg';
        Storage::disk('local')->put($chemin, $jpeg);

        $ancien = $eleve->photo_chemin;
        $eleve->update(['photo_chemin' => $chemin]);
        if ($ancien) {
            Storage::disk('local')->delete($ancien);
        }
    }

    /** Photo vérifiée, recadrée au centre et réencodée en JPEG (au format de la carte, ou réduite pour un aperçu). */
    public function photoRecadree(string $contenu, int $largeurFinale = self::PHOTO_LARGEUR, int $hauteurFinale = self::PHOTO_HAUTEUR): string
    {
        if (strlen($contenu) > 8 * 1024 * 1024) {
            throw new RegleMetierException('Photo trop lourde : 8 Mo au plus.');
        }

        $infos = @getimagesizefromstring($contenu);
        if ($infos === false || ! in_array($infos[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw new RegleMetierException('Format de photo non reconnu : JPEG, PNG ou WebP.');
        }

        $source = @imagecreatefromstring($contenu);
        if ($source === false) {
            throw new RegleMetierException('Cette image ne peut pas être lue.');
        }

        // Recadrage centré au format 4 × 5 (le navigateur a déjà cadré le visage).
        [$largeur, $hauteur] = [imagesx($source), imagesy($source)];
        $ratio = self::PHOTO_LARGEUR / self::PHOTO_HAUTEUR;
        [$l, $h] = $largeur / $hauteur > $ratio ? [(int) round($hauteur * $ratio), $hauteur] : [$largeur, (int) round($largeur / $ratio)];
        $photo = imagecreatetruecolor($largeurFinale, $hauteurFinale);
        imagecopyresampled($photo, $source, 0, 0, (int) (($largeur - $l) / 2), (int) (($hauteur - $h) / 2), $largeurFinale, $hauteurFinale, $l, $h);

        ob_start();
        imagejpeg($photo, null, 85);

        return (string) ob_get_clean();
    }

    /**
     * @param  array<string, mixed>  $identite
     * @return array<string, mixed>
     */
    private function valider(array $identite, ?Eleve $eleve = null): array
    {
        $nom = mb_strtoupper(trim((string) ($identite['nom'] ?? '')));
        $prenoms = trim((string) ($identite['prenoms'] ?? ''));
        if ($nom === '' || $prenoms === '' || mb_strlen($nom) > 80 || mb_strlen($prenoms) > 120) {
            throw new RegleMetierException("Le nom et les prénoms de l'élève sont obligatoires.");
        }

        $sexe = $identite['sexe'] ?? '';
        if (! in_array($sexe, ['F', 'M'], true)) {
            throw new RegleMetierException('Indiquez le sexe de l’élève.');
        }

        $saisie = (string) ($identite['date_naissance'] ?? '');
        $naissance = preg_match('/^\d{4}-\d{2}-\d{2}$/', $saisie) ? CarbonImmutable::createFromFormat('!Y-m-d', $saisie) : null;
        $age = $naissance ? (int) $naissance->diffInYears(CarbonImmutable::today()) : -1;
        if ($naissance === null || $age < 8 || $age > 30) {
            throw new RegleMetierException('Date de naissance invalide : un élève du secondaire a entre 8 et 30 ans.');
        }

        $national = mb_strtoupper(trim((string) ($identite['matricule_national'] ?? '')));
        if ($national !== '' && Eleve::query()->where('matricule_national', $national)->when($eleve, fn ($q) => $q->whereKeyNot($eleve->id))->exists()) {
            throw new RegleMetierException("Le matricule national $national est déjà celui d'un autre élève.");
        }

        $texte = fn (string $cle, int $max) => ($v = trim((string) ($identite[$cle] ?? ''))) === '' ? null : mb_substr($v, 0, $max);
        $valeurs = [
            'nom' => $nom,
            'prenoms' => $prenoms,
            'sexe' => $sexe,
            'date_naissance' => $naissance,
            'lieu_naissance' => $texte('lieu_naissance', 80),
            'nationalite' => $texte('nationalite', 60) ?? (string) config('talensys.general.nationalite'),
            'matricule_national' => $national === '' ? null : mb_substr($national, 0, 30),
            'quartier' => $texte('quartier', 80),
            'contact_urgence' => $texte('contact_urgence', 150),
            'droit_image' => (bool) ($identite['droit_image'] ?? false),
        ];

        // Santé : seulement si le champ est fourni (réservé à certains rôles, RG-ELV-07).
        if (array_key_exists('sante', $identite)) {
            $valeurs['sante'] = $texte('sante', 2000);
        }

        return $valeurs;
    }
}
