<?php

namespace App\Domaine\Bibliotheque\Services;

use App\Domaine\Bibliotheque\Enums\CategorieRessource;
use App\Domaine\Bibliotheque\Modeles\Exemplaire;
use App\Domaine\Bibliotheque\Modeles\Ressource;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Pedagogie\Modeles\Affectation;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\EntiteCourante;
use Carbon\CarbonImmutable;
use finfo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Catalogue de la bibliothèque (décision du client du 06/12/2026) :
 * - le bibliothécaire (bibliotheque.gerer) tient tout : ouvrages papier et leurs exemplaires,
 *   ressources numériques pour tous, pour le personnel ou pour des classes ;
 * - un enseignant (bibliotheque.publier) publie des ressources numériques pour ses classes, dans
 *   une matière qu'il y enseigne, ou pour ses collègues ; il modifie et archive les siennes ;
 * - le personnel lit tout le catalogue de l'établissement ; une famille, ce qui est publié pour
 *   tous et pour la classe de ses enfants, jamais ce qui est réservé au personnel.
 * Les fichiers restent sur le disque privé et ne sont servis qu'après ce contrôle.
 */
final class Catalogue
{
    /** Poids maximal d'un document (PDF, image, texte). */
    public const POIDS_MAXIMUM = 10 * 1024 * 1024;

    /** Poids maximal d'une vidéo MP4 ou d'un son MP3 (une leçon filmée de 10 à 15 minutes). */
    public const POIDS_MAXIMUM_MEDIA = 50 * 1024 * 1024;

    /** Au-delà, un fichier texte n'est pas affiché dans la page : il se télécharge. */
    public const TEXTE_AFFICHABLE = 300 * 1024;

    /**
     * Extension => types reconnus par le contenu du fichier (un fichier renommé est refusé).
     * Seuls les formats que la plateforme sait lire sont acceptés (décision du client du 06/12/2026 :
     * tout se lit dans la bibliothèque) ; un document Word, PowerPoint ou Excel s'enregistre en PDF.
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

    public const MESSAGE_FORMAT = 'Format non accepté : PDF, image JPG ou PNG, texte, MP3 ou MP4. Un document Word, PowerPoint ou Excel '
        .'s’enregistre d’abord en PDF (Fichier › Enregistrer sous › PDF) pour se lire dans la plateforme.';

    public function __construct(private readonly EntiteCourante $entiteCourante) {}

    public function peutGerer(User $utilisateur): bool
    {
        return $utilisateur->can('bibliotheque.gerer');
    }

    public function peutPublier(User $utilisateur): bool
    {
        return $utilisateur->can('bibliotheque.gerer') || $utilisateur->can('bibliotheque.publier');
    }

    public function peutModifier(User $utilisateur, Ressource $ressource): bool
    {
        return $this->peutGerer($utilisateur)
            || ($ressource->estNumerique() && $ressource->publie_par === $utilisateur->id && $utilisateur->can('bibliotheque.publier'));
    }

    /**
     * Classes où l'on peut publier, avec les matières qu'on y enseigne ; null = toutes les classes
     * et toutes les matières (bibliothécaire).
     *
     * @return Collection<int, non-empty-list<int>>|null classe_id => matières (au moins une)
     */
    public function classesDe(User $utilisateur): ?Collection
    {
        if ($this->peutGerer($utilisateur)) {
            return null;
        }
        if ($utilisateur->personnel_id === null || ! $utilisateur->can('bibliotheque.publier')) {
            return collect();
        }

        $parClasse = [];
        $affectations = Affectation::query()->where('personnel_id', $utilisateur->personnel_id)
            ->enCoursOuAVenir(CarbonImmutable::today())
            ->whereHas('classe', fn (Builder $q) => $q->where('archivee', false))
            ->get(['classe_id', 'matiere_id']);
        foreach ($affectations as $affectation) {
            $parClasse[$affectation->classe_id][$affectation->matiere_id] = $affectation->matiere_id;
        }

        return collect(array_map(fn (array $matieres) => array_values($matieres), $parClasse));
    }

    /** Classes proposées dans le formulaire de publication (année active). @return Collection<int, Classe> */
    public function classesProposees(User $utilisateur): Collection
    {
        $permises = $this->classesDe($utilisateur);
        $annee = AnneeScolaire::active();

        return Classe::query()->where('archivee', false)
            ->when($annee, fn (Builder $q) => $q->where('annee_scolaire_id', $annee->id))
            ->when($permises !== null, fn (Builder $q) => $q->whereIn('id', $permises->keys()))
            ->orderBy('nom')->get();
    }

    /**
     * Publie une ressource numérique : un fichier, un lien, ou les deux.
     *
     * @param  array<string, mixed>  $donnees  titre, auteurs, categorie, matiere_id, niveau_id, description, lien, visibilite, classes
     */
    public function publier(array $donnees, ?UploadedFile $fichier, User $auteur): Ressource
    {
        if (! $this->peutPublier($auteur)) {
            throw new RegleMetierException('Seuls le bibliothécaire et les enseignants publient dans la bibliothèque.');
        }
        $champs = $this->champsCommuns($donnees);
        [$visibilite, $classes] = $this->diffusion($donnees, $champs['matiere_id'], $auteur);
        $lien = $this->lien($donnees['lien'] ?? null);
        if ($fichier === null && $lien === null) {
            throw new RegleMetierException('Joignez le fichier, ou indiquez le lien de la ressource.');
        }
        $stocke = $fichier ? $this->stocker($fichier) : null;

        try {
            return DB::transaction(function () use ($champs, $visibilite, $classes, $lien, $stocke, $auteur) {
                $ressource = Ressource::query()->create($champs + [
                    'entite_id' => $this->entiteCourante->pourSaisie(), 'nature' => Ressource::NUMERIQUE,
                    'lien' => $lien, 'visibilite' => $visibilite, 'publie_par' => $auteur->id,
                ] + ($stocke ?? []));
                $ressource->classes()->sync($classes);

                return $ressource;
            });
        } catch (Throwable $erreur) {
            if ($stocke !== null) {
                Storage::disk('local')->delete($stocke['fichier_chemin']);
            }
            throw $erreur;
        }
    }

    /**
     * Modifie une ressource (fiche, diffusion ; fichier remplacé s'il en vient un nouveau).
     *
     * @param  array<string, mixed>  $donnees
     */
    public function modifier(Ressource $ressource, array $donnees, ?UploadedFile $fichier, User $auteur): Ressource
    {
        if (! $this->peutModifier($auteur, $ressource)) {
            throw new RegleMetierException('Vous modifiez seulement les ressources que vous avez publiées.');
        }
        if ($ressource->archivee_le !== null) {
            throw new RegleMetierException('Cette ressource est archivée.');
        }
        $champs = $this->champsCommuns($donnees);
        if ($ressource->estNumerique()) {
            [$visibilite, $classes] = $this->diffusion($donnees, $champs['matiere_id'], $auteur);
            $champs['lien'] = $this->lien($donnees['lien'] ?? null);
            if ($fichier === null && $champs['lien'] === null && $ressource->fichier_chemin === null) {
                throw new RegleMetierException('Joignez le fichier, ou indiquez le lien de la ressource.');
            }
        } else {
            [$visibilite, $classes] = [$this->visibilitePapier($donnees['visibilite'] ?? null), []];
            $champs += $this->champsPapier($donnees);
        }
        $stocke = $fichier && $ressource->estNumerique() ? $this->stocker($fichier) : null;
        $ancien = $stocke ? $ressource->fichier_chemin : null;

        DB::transaction(function () use ($ressource, $champs, $visibilite, $classes, $stocke) {
            $ressource->update($champs + ['visibilite' => $visibilite] + ($stocke ?? []));
            $ressource->classes()->sync($classes);
        });
        if ($ancien !== null) {
            Storage::disk('local')->delete($ancien);
        }

        return $ressource->refresh();
    }

    /** Archive une ressource : elle quitte les rayons ; ses emprunts en cours doivent être rendus avant. */
    public function archiver(Ressource $ressource, string $motif, User $auteur): void
    {
        if (! $this->peutModifier($auteur, $ressource)) {
            throw new RegleMetierException('Vous archivez seulement les ressources que vous avez publiées.');
        }
        if ($ressource->archivee_le !== null) {
            return;
        }
        if (mb_strlen(trim($motif)) < 3) {
            throw new RegleMetierException('Indiquez pourquoi vous archivez cette ressource (par exemple : programme changé, édition remplacée).');
        }
        if (! $ressource->estNumerique() && $ressource->exemplaires()->whereHas('empruntEnCours')->exists()) {
            throw new RegleMetierException('Des exemplaires de cet ouvrage sont encore prêtés : enregistrez d’abord leur retour.');
        }
        $ressource->update(['archivee_le' => now(), 'archivee_par' => $auteur->id, 'motif_archivage' => mb_substr(trim($motif), 0, 255)]);
    }

    /**
     * Ajoute un ouvrage papier au catalogue du CDI, avec ses premiers exemplaires.
     *
     * @param  array<string, mixed>  $donnees  titre, auteurs, editeur, annee_parution, isbn, cote, categorie, matiere_id, niveau_id, description, visibilite
     */
    public function ajouterOuvrage(array $donnees, int $exemplaires, User $auteur): Ressource
    {
        $this->exigerGestion($auteur);
        if ($exemplaires < 1 || $exemplaires > 200) {
            throw new RegleMetierException('Indiquez le nombre d’exemplaires reçus, entre 1 et 200.');
        }
        $champs = $this->champsCommuns($donnees) + $this->champsPapier($donnees);

        return DB::transaction(function () use ($champs, $donnees, $exemplaires, $auteur) {
            $ressource = Ressource::query()->create($champs + [
                'entite_id' => $this->entiteCourante->pourSaisie(), 'nature' => Ressource::PAPIER,
                'visibilite' => $this->visibilitePapier($donnees['visibilite'] ?? null), 'publie_par' => $auteur->id,
            ]);
            $this->creerExemplaires($ressource, $exemplaires);

            return $ressource;
        });
    }

    /** @return Collection<int, Exemplaire> */
    public function ajouterExemplaires(Ressource $ressource, int $nombre, User $auteur): Collection
    {
        $this->exigerGestion($auteur);
        if ($ressource->estNumerique() || $ressource->archivee_le !== null) {
            throw new RegleMetierException('On ajoute des exemplaires à un ouvrage papier en rayon seulement.');
        }
        if ($nombre < 1 || $nombre > 200) {
            throw new RegleMetierException('Indiquez le nombre d’exemplaires reçus, entre 1 et 200.');
        }

        return DB::transaction(function () use ($ressource, $nombre) {
            Ressource::query()->whereKey($ressource->id)->lockForUpdate()->first();

            return $this->creerExemplaires($ressource, $nombre);
        });
    }

    /** Retire un exemplaire (abîmé, désherbé) : il ne se prête plus, son historique reste. */
    public function retirerExemplaire(Exemplaire $exemplaire, string $motif, User $auteur): void
    {
        $this->exigerGestion($auteur);
        if ($exemplaire->retire_le !== null) {
            return;
        }
        if (mb_strlen(trim($motif)) < 3) {
            throw new RegleMetierException('Indiquez pourquoi vous retirez cet exemplaire (par exemple : trop abîmé, désherbage).');
        }
        if ($exemplaire->empruntEnCours()->exists()) {
            throw new RegleMetierException('Cet exemplaire est prêté : enregistrez d’abord son retour, ou déclarez-le perdu.');
        }
        $exemplaire->update(['retire_le' => now(), 'retire_par' => $auteur->id, 'motif_retrait' => mb_substr(trim($motif), 0, 255)]);
    }

    /**
     * Ressources en rayon pour le personnel : tout le catalogue de l'établissement.
     *
     * @param  array<string, mixed>  $filtres  nature, q, categorie, matiere_id
     * @return Builder<Ressource>
     */
    public function pourPersonnel(array $filtres): Builder
    {
        return $this->filtrer(Ressource::query()->enRayon(), $filtres);
    }

    /**
     * Ressources en rayon pour une famille : publiées pour tous, ou pour l'une de ces classes.
     *
     * @param  list<int>  $classes
     * @param  array<string, mixed>  $filtres
     * @return Builder<Ressource>
     */
    public function pourFamille(array $classes, array $filtres): Builder
    {
        return $this->filtrer(Ressource::query()->enRayon(), $filtres)
            ->where(fn (Builder $q) => $q->where('visibilite', Ressource::VISIBLE_TOUS)
                ->orWhere(fn (Builder $c) => $c->where('visibilite', Ressource::VISIBLE_CLASSES)
                    ->whereHas('classes', fn (Builder $k) => $k->whereIn('classes.id', $classes))));
    }

    /** @param  list<int>  $classes */
    public function visiblePourFamille(Ressource $ressource, array $classes): bool
    {
        return $this->pourFamille($classes, [])->whereKey($ressource->id)->exists();
    }

    /** Chemin du fichier sur le disque privé, s'il existe encore. */
    public function cheminFichier(Ressource $ressource): ?string
    {
        return $ressource->fichier_chemin !== null && Storage::disk('local')->exists($ressource->fichier_chemin) ? $ressource->fichier_chemin : null;
    }

    /**
     * Contenu d'un fichier texte à afficher dans le lecteur, converti en UTF-8 (un texte écrit sous
     * Windows est souvent en Windows-1252) ; null s'il est absent ou trop long pour la page.
     */
    public function texte(Ressource $ressource): ?string
    {
        $chemin = $this->cheminFichier($ressource);
        if ($chemin === null || $ressource->modeLecture() !== 'texte' || Storage::disk('local')->size($chemin) > self::TEXTE_AFFICHABLE) {
            return null;
        }
        $contenu = (string) Storage::disk('local')->get($chemin);
        $contenu = str_starts_with($contenu, "\xEF\xBB\xBF") ? substr($contenu, 3) : $contenu;

        return mb_check_encoding($contenu, 'UTF-8') ? $contenu : mb_convert_encoding($contenu, 'UTF-8', 'Windows-1252');
    }

    /**
     * @param  Builder<Ressource>  $requete
     * @param  array<string, mixed>  $filtres
     * @return Builder<Ressource>
     */
    private function filtrer(Builder $requete, array $filtres): Builder
    {
        $texte = trim((string) ($filtres['q'] ?? ''));
        $categorie = CategorieRessource::tryFrom((string) ($filtres['categorie'] ?? ''));

        return $requete
            ->when(in_array($filtres['nature'] ?? null, [Ressource::NUMERIQUE, Ressource::PAPIER], true), fn (Builder $q) => $q->where('nature', $filtres['nature']))
            ->when($categorie, fn (Builder $q) => $q->where('categorie', $categorie))
            ->when((int) ($filtres['matiere_id'] ?? 0) > 0, fn (Builder $q) => $q->where('matiere_id', (int) $filtres['matiere_id']))
            ->when(mb_strlen($texte) >= 2, fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('titre', 'like', '%'.$this->echapper($texte).'%')
                ->orWhere('auteurs', 'like', '%'.$this->echapper($texte).'%')
                ->orWhere('cote', 'like', '%'.$this->echapper($texte).'%')
                ->orWhere('isbn', 'like', '%'.$this->echapper($texte).'%')));
    }

    private function echapper(string $texte): string
    {
        return addcslashes($texte, '%_\\');
    }

    /**
     * @param  array<string, mixed>  $donnees
     * @return array<string, mixed>
     */
    private function champsCommuns(array $donnees): array
    {
        $titre = trim((string) ($donnees['titre'] ?? ''));
        if (mb_strlen($titre) < 2) {
            throw new RegleMetierException('Indiquez le titre.');
        }
        $categorie = CategorieRessource::tryFrom((string) ($donnees['categorie'] ?? '')) ?? throw new RegleMetierException('Choisissez la catégorie.');
        $matiere = (int) ($donnees['matiere_id'] ?? 0) ?: null;
        if ($matiere !== null && ! Matiere::query()->whereKey($matiere)->exists()) {
            throw new RegleMetierException('La matière choisie n’existe plus.');
        }
        $niveau = (int) ($donnees['niveau_id'] ?? 0) ?: null;
        if ($niveau !== null && ! Niveau::query()->whereKey($niveau)->exists()) {
            throw new RegleMetierException('Le niveau choisi n’existe plus.');
        }

        return [
            'titre' => mb_substr($titre, 0, 200),
            'auteurs' => mb_substr(trim((string) ($donnees['auteurs'] ?? '')), 0, 150) ?: null,
            'categorie' => $categorie,
            'matiere_id' => $matiere,
            'niveau_id' => $niveau,
            'description' => mb_substr(trim((string) ($donnees['description'] ?? '')), 0, 1000) ?: null,
        ];
    }

    /**
     * @param  array<string, mixed>  $donnees
     * @return array<string, mixed>
     */
    private function champsPapier(array $donnees): array
    {
        $annee = trim((string) ($donnees['annee_parution'] ?? ''));
        if ($annee !== '' && (! ctype_digit($annee) || (int) $annee < 1800 || (int) $annee > (int) date('Y') + 1)) {
            throw new RegleMetierException('L’année de parution est une année sur quatre chiffres, par exemple 2019.');
        }

        return [
            'editeur' => mb_substr(trim((string) ($donnees['editeur'] ?? '')), 0, 100) ?: null,
            'annee_parution' => $annee === '' ? null : (int) $annee,
            'isbn' => mb_substr(preg_replace('/[^0-9Xx-]/', '', (string) ($donnees['isbn'] ?? '')) ?? '', 0, 20) ?: null,
            'cote' => mb_substr(trim((string) ($donnees['cote'] ?? '')), 0, 30) ?: null,
        ];
    }

    /**
     * Diffusion d'une ressource numérique, contrôlée selon l'auteur.
     *
     * @param  array<string, mixed>  $donnees
     * @return array{0: string, 1: list<int>}
     */
    private function diffusion(array $donnees, ?int $matiere, User $auteur): array
    {
        $visibilite = (string) ($donnees['visibilite'] ?? '');
        $classes = collect((array) ($donnees['classes'] ?? []))->map(fn ($id) => (int) $id)->filter()->unique()->values();
        $permises = $this->classesDe($auteur);

        if (! in_array($visibilite, [Ressource::VISIBLE_TOUS, Ressource::VISIBLE_PERSONNEL, Ressource::VISIBLE_CLASSES], true)) {
            throw new RegleMetierException('Choisissez à qui s’adresse la ressource.');
        }
        if ($visibilite === Ressource::VISIBLE_TOUS && $permises !== null) {
            throw new RegleMetierException('Publiez pour vos classes ou pour vos collègues : la diffusion à tout l’établissement revient au bibliothécaire.');
        }
        if ($visibilite !== Ressource::VISIBLE_CLASSES) {
            return [$visibilite, []];
        }
        if ($classes->isEmpty()) {
            throw new RegleMetierException('Choisissez au moins une classe.');
        }
        if (Classe::query()->whereIn('id', $classes)->where('archivee', false)->count() !== $classes->count()) {
            throw new RegleMetierException('Une classe choisie n’existe plus dans cet établissement.');
        }
        if ($permises !== null) {
            foreach ($classes as $classe) {
                if (! $permises->has($classe)) {
                    throw new RegleMetierException('Vous publiez seulement pour les classes où vous enseignez.');
                }
                if ($matiere === null) {
                    throw new RegleMetierException('Choisissez la matière : vous publiez pour vos classes, dans une matière que vous y enseignez.');
                }
                if (! in_array($matiere, $permises->get($classe), true)) {
                    throw new RegleMetierException('Vous n’enseignez pas cette matière dans toutes les classes choisies.');
                }
            }
        }

        return [$visibilite, $classes->all()];
    }

    private function visibilitePapier(mixed $visibilite): string
    {
        return $visibilite === Ressource::VISIBLE_PERSONNEL ? Ressource::VISIBLE_PERSONNEL : Ressource::VISIBLE_TOUS;
    }

    private function lien(mixed $lien): ?string
    {
        $lien = trim((string) $lien);
        if ($lien === '') {
            return null;
        }
        if (mb_strlen($lien) > 500 || ! preg_match('~^https?://~i', $lien) || filter_var($lien, FILTER_VALIDATE_URL) === false) {
            throw new RegleMetierException('Le lien doit être une adresse internet complète, commençant par https://');
        }

        return $lien;
    }

    /** @return array{fichier_chemin: string, fichier_nom: string, fichier_taille: int, fichier_type: string} */
    private function stocker(UploadedFile $fichier): array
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
        $chemin = $fichier->storeAs('bibliotheque/'.$this->entiteCourante->pourSaisie(), Str::uuid().'.'.$extension, 'local');
        if ($chemin === false) {
            throw new RegleMetierException('Le fichier n’a pas pu être enregistré : réessayez.');
        }

        return ['fichier_chemin' => $chemin, 'fichier_nom' => $nom.'.'.$extension, 'fichier_taille' => $taille, 'fichier_type' => $type];
    }

    /** @return Collection<int, Exemplaire> */
    private function creerExemplaires(Ressource $ressource, int $nombre): Collection
    {
        $suivant = $ressource->exemplaires()->count() + 1;
        $crees = collect();
        for ($i = 0; $i < $nombre; $i++) {
            $crees->push(Exemplaire::query()->create([
                'entite_id' => $ressource->entite_id, 'ressource_id' => $ressource->id,
                'code' => 'L'.str_pad((string) $ressource->id, 4, '0', STR_PAD_LEFT).'-'.($suivant + $i), 'etat' => Exemplaire::BON,
            ]));
        }

        return $crees;
    }

    private function exigerGestion(User $auteur): void
    {
        if (! $this->peutGerer($auteur)) {
            throw new RegleMetierException('Le catalogue papier et les prêts sont tenus par le bibliothécaire.');
        }
    }
}
