<?php

namespace App\Domaine\Portail\Services;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Communication\Services\MessagesFamilles;
use App\Domaine\Communication\Services\ModelesMessages;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Portail\Modeles\Annonce;
use App\Domaine\Portail\Modeles\FichierAnnonce;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use finfo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Annonces aux familles (POR-04) : tout l'établissement, un niveau ou une classe de
 * l'année active ; affichées sur le portail et, au choix, envoyées par e-mail au contact
 * prioritaire de chaque élève visé (un seul e-mail par adresse, même pour plusieurs enfants).
 * Pièces jointes (demande du client du 07/12/2026) : documents, images, sons, vidéos, archives,
 * ouverts ou téléchargés depuis le portail ; l'e-mail les annonce sans les joindre.
 * Demande du client du 14/12/2026 : cible « enseignants » (leur accueil seulement, jamais le
 * portail ni les e-mails aux parents) ; les enseignants lisent aussi celles de tout l'établissement.
 */
final class Annonces
{
    /** Pièces jointes par annonce. */
    public const FICHIERS_MAXIMUM = 5;

    public const POIDS_MAXIMUM = 20 * 1024 * 1024;

    /** Un son ou une vidéo filmée au téléphone. */
    public const POIDS_MAXIMUM_MEDIA = 50 * 1024 * 1024;

    /**
     * Formats acceptés : extension => [type servi, s'ouvre dans le navigateur]. Le type servi ne
     * vient jamais du fichier envoyé ; un programme, un script ou une page web n'est jamais accepté.
     */
    public const FORMATS = [
        'pdf' => ['application/pdf', true],
        'doc' => ['application/msword', false],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', false],
        'xls' => ['application/vnd.ms-excel', false],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', false],
        'ppt' => ['application/vnd.ms-powerpoint', false],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', false],
        'odt' => ['application/vnd.oasis.opendocument.text', false],
        'ods' => ['application/vnd.oasis.opendocument.spreadsheet', false],
        'odp' => ['application/vnd.oasis.opendocument.presentation', false],
        'rtf' => ['application/rtf', false],
        'txt' => ['text/plain; charset=UTF-8', true],
        'csv' => ['text/csv; charset=UTF-8', false],
        'jpg' => ['image/jpeg', true],
        'jpeg' => ['image/jpeg', true],
        'png' => ['image/png', true],
        'gif' => ['image/gif', true],
        'webp' => ['image/webp', true],
        'mp3' => ['audio/mpeg', true],
        'm4a' => ['audio/mp4', true],
        'wav' => ['audio/wav', true],
        'ogg' => ['audio/ogg', true],
        'aac' => ['audio/aac', true],
        'mp4' => ['video/mp4', true],
        'mov' => ['video/quicktime', true],
        'webm' => ['video/webm', true],
        '3gp' => ['video/3gpp', true],
        'zip' => ['application/zip', false],
    ];

    private const MEDIAS = ['mp3', 'm4a', 'wav', 'ogg', 'aac', 'mp4', 'mov', 'webm', '3gp'];

    /** Contenus refusés quelle que soit l'extension annoncée : ce qui s'exécute ou s'affiche comme une page. */
    private const CONTENUS_REFUSES = ['text/html', 'application/xhtml+xml', 'image/svg+xml', 'application/javascript', 'text/javascript',
        'application/x-dosexec', 'application/x-msdownload', 'application/x-executable', 'application/x-sharedlib', 'application/x-mach-binary',
        'text/x-php', 'application/x-php', 'text/x-shellscript', 'application/x-sh', 'application/java-archive', 'text/x-python', 'application/x-msi'];

    public const MESSAGE_FORMAT = 'Format non accepté. Joignez un document (PDF, Word, Excel, PowerPoint, texte), une image, un son, une vidéo ou une archive ZIP.';

    public function __construct(
        private readonly ModelesMessages $modeles,
        private readonly MessagesFamilles $familles,
    ) {}

    /**
     * @param  array<string, mixed>  $donnees  titre, contenu, cible, niveau_id, classe_id, par_email
     * @param  list<UploadedFile>  $fichiers  pièces jointes
     */
    public function publier(array $donnees, int $entiteId, User $auteur, array $fichiers = []): Annonce
    {
        if (! $auteur->can('annonces.publier')) {
            throw new RegleMetierException('Votre rôle ne permet pas de publier une annonce.');
        }
        $annee = AnneeScolaire::active() ?? throw new RegleMetierException('Aucune année active : activez l’année avant de publier.');
        [$titre, $contenu] = $this->texteVerifie($donnees);
        [$cible, $niveauId, $classeId] = $this->cible($donnees, $annee, $entiteId);
        if (count($fichiers) > self::FICHIERS_MAXIMUM) {
            throw new RegleMetierException('Joignez '.self::FICHIERS_MAXIMUM.' fichiers au plus.');
        }
        array_map(fn (UploadedFile $f) => $this->verifierFichier($f), $fichiers);
        $stockes = [];

        try {
            return DB::transaction(function () use ($entiteId, $annee, $titre, $contenu, $cible, $niveauId, $classeId, $donnees, $auteur, $fichiers, &$stockes) {
                $annonce = Annonce::query()->create([
                    'entite_id' => $entiteId, 'annee_scolaire_id' => $annee->id, 'titre' => $titre, 'contenu' => $contenu,
                    'cible' => $cible, 'niveau_id' => $niveauId, 'classe_id' => $classeId, 'emails_envoyes' => 0,
                    // Réservée aux enseignants : rien ne part aux parents.
                    'par_email' => $cible !== Annonce::ENSEIGNANTS && (bool) ($donnees['par_email'] ?? false),
                    'publiee_par' => $auteur->id, 'publiee_le' => now(),
                ]);
                foreach ($fichiers as $ordre => $fichier) {
                    $ligne = $this->stocker($fichier, $annonce);
                    $stockes[] = $ligne['chemin'];
                    FichierAnnonce::query()->create($ligne + ['entite_id' => $entiteId, 'annonce_id' => $annonce->id, 'ordre' => $ordre]);
                }
                if ($annonce->par_email) {
                    $annonce->update(['emails_envoyes' => $this->envoyer($annonce)]);
                }

                return $annonce;
            });
        } catch (Throwable $erreur) {
            // Annonce non publiée : aucun fichier ne reste sur le disque.
            Storage::disk('local')->delete($stockes);
            throw $erreur;
        }
    }

    /**
     * Modifie une annonce de l'année active, en ligne ou désactivée (demande du client du 14/12/2026) :
     * titre, texte, cible et pièces jointes. Rien n'est renvoyé aux familles : les messages déjà partis
     * restent tels quels, la nouvelle version se lit sur le portail. Le journal garde l'ancienne version.
     *
     * @param  array<string, mixed>  $donnees  titre, contenu, cible, niveau_id, classe_id
     * @param  list<UploadedFile>  $ajouts  pièces jointes ajoutées
     * @param  list<int>  $retraits  pièces jointes de cette annonce à enlever (les autres identifiants sont ignorés)
     */
    public function modifier(Annonce $annonce, array $donnees, User $auteur, array $ajouts = [], array $retraits = []): Annonce
    {
        if (! $auteur->can('annonces.publier')) {
            throw new RegleMetierException('Votre rôle ne permet pas de modifier une annonce.');
        }
        $annee = $this->anneeModifiable($annonce);
        [$titre, $contenu] = $this->texteVerifie($donnees);
        [$cible, $niveauId, $classeId] = $this->cible($donnees, $annee, $annonce->entite_id);
        $existants = $annonce->fichiers()->get();
        $enleves = $existants->whereIn('id', array_map('intval', $retraits));
        $gardes = $existants->diff($enleves)->values();
        if ($gardes->count() + count($ajouts) > self::FICHIERS_MAXIMUM) {
            throw new RegleMetierException('Joignez '.self::FICHIERS_MAXIMUM.' fichiers au plus : enlevez-en un avant d’en ajouter.');
        }
        array_map(fn (UploadedFile $f) => $this->verifierFichier($f), $ajouts);
        $stockes = [];

        try {
            DB::transaction(function () use ($annonce, $titre, $contenu, $cible, $niveauId, $classeId, $enleves, $gardes, $ajouts, &$stockes) {
                $annonce->update(['titre' => $titre, 'contenu' => $contenu, 'cible' => $cible, 'niveau_id' => $niveauId, 'classe_id' => $classeId]);
                $enleves->each(fn (FichierAnnonce $fichier) => $fichier->delete());
                // Les pièces gardées sont renumérotées à la suite, puis les nouvelles après elles.
                foreach ($gardes as $ordre => $fichier) {
                    if ($fichier->ordre !== $ordre) {
                        $fichier->update(['ordre' => $ordre]);
                    }
                }
                foreach ($ajouts as $position => $fichier) {
                    $ligne = $this->stocker($fichier, $annonce);
                    $stockes[] = $ligne['chemin'];
                    FichierAnnonce::query()->create($ligne + ['entite_id' => $annonce->entite_id, 'annonce_id' => $annonce->id, 'ordre' => $gardes->count() + $position]);
                }
            });
        } catch (Throwable $erreur) {
            // Modification refusée : les nouveaux fichiers ne restent pas, les anciens n'ont pas bougé.
            Storage::disk('local')->delete($stockes);
            throw $erreur;
        }
        // Après l'enregistrement seulement : un échec ne fait perdre aucune pièce jointe.
        Storage::disk('local')->delete($enleves->pluck('chemin')->all());

        return $annonce->refresh();
    }

    /**
     * Annonces que lisent les enseignants dans l'écran « Annonces » de leur menu (demande du client du
     * 14/12/2026) : en ligne, de l'année active et de l'établissement courant, pour tout l'établissement
     * ou pour eux seuls, la plus récente d'abord.
     *
     * @return Collection<int, Annonce>
     */
    public function pourLesEnseignants(): Collection
    {
        $annee = AnneeScolaire::active();
        if ($annee === null) {
            return new Collection;
        }

        return Annonce::query()->with('fichiers')->whereNull('retiree_le')->where('annee_scolaire_id', $annee->id)
            ->whereIn('cible', [Annonce::ETABLISSEMENT, Annonce::ENSEIGNANTS])
            ->orderByDesc('publiee_le')->orderByDesc('id')->get()->toBase();
    }

    /** La pièce jointe, si son annonce est de celles que lisent les enseignants (null sinon). */
    public function fichierPourLesEnseignants(int $fichierId): ?FichierAnnonce
    {
        $fichier = FichierAnnonce::query()->find($fichierId);
        if ($fichier === null) {
            return null;
        }

        return $this->pourLesEnseignants()->pluck('id')->contains($fichier->annonce_id) ? $fichier : null;
    }

    /**
     * La pièce jointe, si la famille de l'un de ces élèves voit son annonce (portail).
     *
     * @param  Collection<int, Inscription>  $inscriptions
     */
    public function fichierPour(int $fichierId, Collection $inscriptions): ?FichierAnnonce
    {
        $fichier = FichierAnnonce::query()->find($fichierId);
        if ($fichier === null) {
            return null;
        }
        $visibles = $this->pour($inscriptions, 1000)->pluck('id');

        return $visibles->contains($fichier->annonce_id) ? $fichier : null;
    }

    /**
     * Type servi d'une pièce jointe, et si elle s'ouvre dans le navigateur (sinon, téléchargée).
     *
     * @return array{0: string, 1: bool}
     */
    public static function service(FichierAnnonce $fichier): array
    {
        $extension = mb_strtolower(pathinfo($fichier->nom, PATHINFO_EXTENSION));

        return self::FORMATS[$extension] ?? ['application/octet-stream', false];
    }

    private function verifierFichier(UploadedFile $fichier): void
    {
        $extension = mb_strtolower($fichier->getClientOriginalExtension());
        $taille = (int) $fichier->getSize();
        if (! isset(self::FORMATS[$extension])) {
            throw new RegleMetierException(self::MESSAGE_FORMAT.' « '.$fichier->getClientOriginalName().' » n’est pas accepté.');
        }
        if ($taille === 0) {
            throw new RegleMetierException('« '.$fichier->getClientOriginalName().' » est vide.');
        }
        $media = in_array($extension, self::MEDIAS, true);
        if ($taille > ($media ? self::POIDS_MAXIMUM_MEDIA : self::POIDS_MAXIMUM)) {
            throw new RegleMetierException('« '.$fichier->getClientOriginalName().' » est trop lourd : '.($media ? '50 Mo au plus pour un son ou une vidéo.' : '20 Mo au plus par fichier.'));
        }
        // Type lu dans le contenu : ce qui s'exécute est refusé, même renommé en .pdf ou .jpg.
        $type = (string) (new finfo(FILEINFO_MIME_TYPE))->file((string) $fichier->getRealPath());
        if (in_array($type, self::CONTENUS_REFUSES, true)) {
            throw new RegleMetierException('« '.$fichier->getClientOriginalName().' » contient un programme ou une page web : il n’est pas accepté.');
        }
    }

    /** @return array{chemin: string, nom: string, taille: int, type: string} */
    private function stocker(UploadedFile $fichier, Annonce $annonce): array
    {
        $extension = mb_strtolower($fichier->getClientOriginalExtension());
        $nom = Str::limit(Str::ascii(pathinfo($fichier->getClientOriginalName(), PATHINFO_FILENAME)), 120, '');
        $nom = trim((string) preg_replace('/[^A-Za-z0-9 ._-]+/', '-', $nom), ' .-') ?: 'piece-jointe';
        $chemin = $fichier->storeAs('annonces/'.$annonce->entite_id.'/'.$annonce->id, Str::uuid().'.'.$extension, 'local');
        if ($chemin === false) {
            throw new RegleMetierException('« '.$fichier->getClientOriginalName().' » n’a pas pu être enregistré : réessayez.');
        }

        return ['chemin' => $chemin, 'nom' => $nom.'.'.$extension, 'taille' => (int) $fichier->getSize(), 'type' => self::FORMATS[$extension][0]];
    }

    /** Désactive une annonce : elle disparaît du portail, sans être supprimée. */
    public function retirer(Annonce $annonce, User $auteur): void
    {
        if (! $auteur->can('annonces.publier')) {
            throw new RegleMetierException('Votre rôle ne permet pas de désactiver une annonce.');
        }
        if ($annonce->retiree_le !== null) {
            throw new RegleMetierException('Cette annonce est déjà désactivée.');
        }
        $annonce->update(['retiree_par' => $auteur->id, 'retiree_le' => now()]);
    }

    /**
     * Remet en ligne une annonce désactivée de l'année active (demande du client du 14/12/2026) : elle
     * reprend sa place sur le portail, à sa date de publication. Aucun message n'est renvoyé ; le journal
     * garde qui l'avait désactivée et quand.
     */
    public function reactiver(Annonce $annonce, User $auteur): void
    {
        if (! $auteur->can('annonces.publier')) {
            throw new RegleMetierException('Votre rôle ne permet pas d’activer une annonce.');
        }
        if ($annonce->retiree_le === null) {
            throw new RegleMetierException('Cette annonce est déjà en ligne.');
        }
        $this->anneeModifiable($annonce);
        $annonce->update(['retiree_par' => null, 'retiree_le' => null]);
    }

    /** L'année de l'annonce, si c'est l'année active : une annonce d'une autre année ne change plus. */
    private function anneeModifiable(Annonce $annonce): AnneeScolaire
    {
        $annee = AnneeScolaire::active();
        if ($annee === null || $annee->id !== $annonce->annee_scolaire_id) {
            throw new RegleMetierException('Cette annonce date d’une autre année scolaire : elle ne peut plus être modifiée ni activée.');
        }

        return $annee;
    }

    /**
     * Titre et texte contrôlés (publication et modification).
     *
     * @param  array<string, mixed>  $donnees
     * @return array{0: string, 1: string}
     */
    private function texteVerifie(array $donnees): array
    {
        $titre = trim((string) ($donnees['titre'] ?? ''));
        $contenu = trim((string) ($donnees['contenu'] ?? ''));
        if (mb_strlen($titre) < 3 || mb_strlen($titre) > 120) {
            throw new RegleMetierException('Donnez un titre de 3 à 120 caractères.');
        }
        if (mb_strlen($contenu) < 5 || mb_strlen($contenu) > 2000) {
            throw new RegleMetierException('Écrivez le texte de l’annonce (2 000 caractères au plus).');
        }

        return [$titre, $contenu];
    }

    /**
     * Adresses qui recevront l'annonce (aperçu avant publication et envoi).
     *
     * @param  array<string, mixed>  $donnees
     * @return list<string>
     */
    public function destinataires(array $donnees, int $entiteId): array
    {
        $annee = AnneeScolaire::active();
        if ($annee === null) {
            return [];
        }
        try {
            [$cible, $niveauId, $classeId] = $this->cible($donnees, $annee, $entiteId);
        } catch (RegleMetierException) {
            return [];
        }
        if ($cible === Annonce::ENSEIGNANTS) {
            return [];
        }

        return $this->destinatairesPour($this->eleves($entiteId, $annee->id, $cible, $niveauId, $classeId));
    }

    /**
     * Annonces visibles par la famille de ces élèves (portail), les plus récentes d'abord.
     *
     * @param  Collection<int, Inscription>  $inscriptions
     * @return Collection<int, Annonce>
     */
    public function pour(Collection $inscriptions, int $limite = 20): Collection
    {
        if ($inscriptions->isEmpty()) {
            return new Collection;
        }

        return Annonce::query()->with('fichiers')->whereNull('retiree_le')
            ->where(function (Builder $q) use ($inscriptions) {
                foreach ($inscriptions as $inscription) {
                    $q->orWhere(fn (Builder $a) => $a->where('entite_id', $inscription->entite_id)->where('annee_scolaire_id', $inscription->annee_scolaire_id)
                        ->where(fn (Builder $c) => $c->where('cible', Annonce::ETABLISSEMENT)
                            ->orWhere(fn (Builder $n) => $n->where('cible', Annonce::NIVEAU)->where('niveau_id', $inscription->classe->niveau_id))
                            ->orWhere(fn (Builder $k) => $k->where('cible', Annonce::CLASSE)->where('classe_id', $inscription->classe_id))));
                }
            })
            ->orderByDesc('publiee_le')->orderByDesc('id')->limit($limite)->get()->toBase();
    }

    /** RG-POR-03 : le message tel que les parents le recevront (aperçu avant l'envoi). */
    public function texte(string $titre, string $contenu, int $entiteId): string
    {
        return $this->modeles->rendre('annonce', $this->variables($titre, $contenu, $entiteId), $entiteId);
    }

    /** RG-POR-03 : objet de l'e-mail, champs remplis. */
    public function sujet(string $titre, string $contenu, int $entiteId): string
    {
        return $this->familles->sujet('annonce', $this->variables($titre, $contenu, $entiteId));
    }

    /** @return array<string, string> */
    private function variables(string $titre, string $contenu, int $entiteId): array
    {
        return [
            'titre' => trim($titre),
            'contenu' => trim($contenu),
            'etablissement' => (string) Entite::query()->whereKey($entiteId)->value('nom'),
        ];
    }

    private function envoyer(Annonce $annonce): int
    {
        $adresses = $this->destinatairesPour($this->eleves($annonce->entite_id, $annonce->annee_scolaire_id, $annonce->cible, $annonce->niveau_id, $annonce->classe_id));
        $noms = $annonce->fichiers()->pluck('nom')->all();
        $contenu = $annonce->contenu.($noms === [] ? '' : "\n\nPièces jointes, à ouvrir sur le portail : ".implode(', ', $noms).'.');
        $variables = $this->variables($annonce->titre, $contenu, $annonce->entite_id);
        $envoyes = 0;
        foreach ($adresses as $adresse) {
            try {
                if ($this->familles->envoyer($adresse, 'annonce', $variables, $annonce, $annonce->entite_id)->statut !== MessageSortant::PLAFOND) {
                    $envoyes++;
                }
            } catch (RegleMetierException) {
                // Adresse refusée : les autres familles sont prévenues.
            }
        }

        return $envoyes;
    }

    /**
     * @param  array<string, mixed>  $donnees
     * @return array{0: string, 1: ?int, 2: ?int}
     */
    private function cible(array $donnees, AnneeScolaire $annee, int $entiteId): array
    {
        $cible = (string) ($donnees['cible'] ?? Annonce::ETABLISSEMENT);

        return match ($cible) {
            Annonce::ETABLISSEMENT, Annonce::ENSEIGNANTS => [$cible, null, null],
            Annonce::NIVEAU => [$cible, (Niveau::query()->find((int) ($donnees['niveau_id'] ?? 0)) ?? throw new RegleMetierException('Choisissez le niveau.'))->id, null],
            Annonce::CLASSE => [$cible, null, (Classe::query()->where('annee_scolaire_id', $annee->id)->where('entite_id', $entiteId)
                ->find((int) ($donnees['classe_id'] ?? 0)) ?? throw new RegleMetierException('Choisissez la classe.'))->id],
            default => throw new RegleMetierException('Choisissez à qui s’adresse l’annonce.'),
        };
    }

    /** @return Collection<int, Inscription> */
    private function eleves(int $entiteId, int $anneeId, string $cible, ?int $niveauId, ?int $classeId): Collection
    {
        return Inscription::query()->actives()->with('eleve.responsabilites.tuteur')
            ->where('entite_id', $entiteId)->where('annee_scolaire_id', $anneeId)
            ->when($cible === Annonce::CLASSE, fn ($q) => $q->where('classe_id', $classeId))
            ->when($cible === Annonce::NIVEAU, fn ($q) => $q->whereHas('classe', fn ($c) => $c->where('niveau_id', $niveauId)))
            ->get()->toBase();
    }

    /**
     * @param  Collection<int, Inscription>  $inscriptions
     * @return list<string>
     */
    private function destinatairesPour(Collection $inscriptions): array
    {
        return $inscriptions->map(fn (Inscription $i) => $this->familles->destinataire($i->eleve->responsabilites, $i->entite_id))
            ->filter()->unique()->values()->all();
    }
}
