<?php

namespace App\Domaine\Elearning\Services;

use App\Domaine\CahierTextes\Modeles\Chapitre;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Elearning\Modeles\Cours;
use App\Domaine\Elearning\Modeles\Exercice;
use App\Domaine\Elearning\Modeles\Support;
use App\Domaine\Elearning\Modeles\Tentative;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Services\Evaluations;
use App\Domaine\Pedagogie\Modeles\Affectation;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Programme;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Support\FichierLisible;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Cours en ligne (E-learning, demande du responsable du 17/12/2026, d'après TalentSys Supérieur) :
 * l'enseignant publie une leçon pour ses classes d'un niveau, dans une de ses matières (texte et
 * supports : PDF, vidéo, son, image, liens) ; les élèves la lisent depuis le portail. Fichiers et lecteur sont ceux de la bibliothèque
 * (FichierLisible). Le censeur et le directeur suivent tout (elearning.suivre), sans modifier.
 * Demande du 18/12/2026 : l'administration (ou tout rôle qui reçoit « elearning.gerer ») publie et
 * gère les contenus de toutes les classes et de toutes les matières, sans fiche du personnel.
 */
final class CoursEnLigne
{
    public const CONTENU_MAXIMUM = 20000;

    public function __construct(
        private readonly EntiteCourante $entiteCourante,
        private readonly Evaluations $evaluations,
    ) {}

    /**
     * Ce que l'enseignant peut mettre en ligne : ses matières par niveau, avec ses classes (affectations
     * en cours ou à venir de l'année active).
     *
     * @return list<array{cle: string, matiere_id: int, niveau_id: int, libelle: string, classes: array<int, string>}>
     */
    public function groupesDe(User $utilisateur): array
    {
        $annee = AnneeScolaire::active();
        if ($annee === null) {
            return [];
        }
        if ($this->gereTout($utilisateur)) {
            return $this->groupesDeToutes($annee);
        }
        $groupes = [];
        foreach ($this->evaluations->affectationsDe($utilisateur, $annee) as $affectation) {
            /** @var Affectation $affectation */
            $cle = $affectation->matiere_id.'-'.$affectation->classe->niveau_id;
            $groupes[$cle] ??= ['cle' => $cle, 'matiere_id' => $affectation->matiere_id, 'niveau_id' => $affectation->classe->niveau_id,
                'libelle' => $affectation->matiere->libelle.' · '.$affectation->classe->niveau->libelle, 'classes' => []];
            $groupes[$cle]['classes'][$affectation->classe_id] = $affectation->classe->nom;
        }

        return array_values($groupes);
    }

    /**
     * La matière, le niveau et les classes choisis, vérifiés parmi ceux de l'enseignant.
     *
     * @param  array<int|string, mixed>  $classes
     * @return array{matiere_id: int, niveau_id: int, classes: list<int>}
     */
    public function choixVerifie(User $auteur, mixed $groupe, array $classes): array
    {
        $trouve = collect($this->groupesDe($auteur))->firstWhere('cle', (string) $groupe)
            ?? throw new RegleMetierException('Choisissez une de vos matières et son niveau.');
        $retenues = array_values(array_intersect(array_map('intval', $classes), array_keys($trouve['classes'])));
        if ($retenues === []) {
            throw new RegleMetierException('Cochez au moins une de vos classes de '.$trouve['libelle'].'.');
        }

        return ['matiere_id' => $trouve['matiere_id'], 'niveau_id' => $trouve['niveau_id'], 'classes' => $retenues];
    }

    /**
     * Crée ou modifie un cours : un texte et des supports (demande du 18/12/2026 : PDF, vidéo, son,
     * image, texte et liens pour une même leçon, dix au plus), l'un au moins.
     *
     * @param  array<string, mixed>  $donnees  groupe (« matière-niveau »), classes, chapitre_id, titre, contenu,
     *                                         liens (liste de {lien, titre}), titres_fichiers (rang du fichier => titre),
     *                                         titres_supports (identifiant d'un support gardé => titre)
     * @param  array<int|string, mixed>  $fichiers  fichiers envoyés (UploadedFile)
     * @param  array<int|string, mixed>  $aRetirer  identifiants des supports du cours à retirer
     */
    public function enregistrer(?Cours $cours, array $donnees, array $fichiers, array $aRetirer, User $auteur): Cours
    {
        $this->exigerPublication($auteur);
        if ($cours !== null && ! $this->peutModifier($auteur, $cours)) {
            throw new RegleMetierException('Vous modifiez seulement vos cours, ou ceux de vos classes et de vos matières.');
        }
        $annee = AnneeScolaire::active() ?? throw new RegleMetierException('Aucune année scolaire n’est ouverte.');
        $choix = $this->choixVerifie($auteur, $donnees['groupe'] ?? '', (array) ($donnees['classes'] ?? []));
        $titre = trim((string) ($donnees['titre'] ?? ''));
        if (mb_strlen($titre) < 2 || mb_strlen($titre) > 150) {
            throw new RegleMetierException('Donnez le titre du cours (150 caractères au plus).');
        }
        $contenu = trim((string) ($donnees['contenu'] ?? '')) ?: null;
        if ($contenu !== null && mb_strlen($contenu) > self::CONTENU_MAXIMUM) {
            throw new RegleMetierException('Le texte du cours est trop long (20 000 caractères au plus) : mettez le reste dans un fichier PDF.');
        }
        $chapitre = ($id = (int) ($donnees['chapitre_id'] ?? 0)) > 0
            ? Chapitre::query()->where('annee_scolaire_id', $annee->id)->where('niveau_id', $choix['niveau_id'])->where('matiere_id', $choix['matiere_id'])->find($id)
                ?? throw new RegleMetierException('Cette leçon n’est pas dans la progression de ce niveau et de cette matière.')
            : null;

        // Supports : ceux qu'on garde, les fichiers envoyés, les liens ajoutés.
        $retires = array_values(array_unique(array_map('intval', $aRetirer)));
        $gardes = $cours === null ? collect() : Support::query()->where('cours_id', $cours->id)->orderBy('ordre')->get()
            ->reject(fn (Support $support) => in_array($support->id, $retires, true))->values();
        $titresGardes = is_array($donnees['titres_supports'] ?? null) ? $donnees['titres_supports'] : [];
        $titresFichiers = is_array($donnees['titres_fichiers'] ?? null) ? $donnees['titres_fichiers'] : [];
        $envoyes = [];
        foreach ($fichiers as $rang => $fichier) {
            if ($fichier instanceof UploadedFile) {
                $envoyes[] = ['fichier' => $fichier, 'titre' => $this->titreDeSupport($titresFichiers[$rang] ?? null)];
            }
        }
        $liens = $this->liens($donnees['liens'] ?? []);
        $nombre = $gardes->count() + count($envoyes) + count($liens);
        if ($nombre > Support::MAXIMUM) {
            throw new RegleMetierException('Dix supports au plus par cours (fichiers et liens) : retirez-en, ou faites un second cours pour la suite de la leçon.');
        }
        if ($contenu === null && $nombre === 0) {
            throw new RegleMetierException('Donnez le contenu du cours : un texte, un fichier (PDF, vidéo, son, image) ou un lien.');
        }
        $titresGardes = $gardes->mapWithKeys(fn (Support $support) => [$support->id => array_key_exists($support->id, $titresGardes)
            ? $this->titreDeSupport($titresGardes[$support->id]) : $support->titre])->all();

        $entiteId = $cours->entite_id ?? $this->entiteCourante->pourSaisie();
        $stockes = [];
        try {
            foreach ($envoyes as $envoye) {
                $stockes[] = FichierLisible::stocker($envoye['fichier'], 'elearning/'.$entiteId) + ['titre' => $envoye['titre']];
            }
            [$cours, $anciens] = DB::transaction(function () use ($cours, $annee, $choix, $chapitre, $titre, $contenu, $entiteId, $auteur, $gardes, $titresGardes, $stockes, $liens) {
                $valeurs = ['matiere_id' => $choix['matiere_id'], 'niveau_id' => $choix['niveau_id'], 'chapitre_id' => $chapitre?->id, 'titre' => $titre, 'contenu' => $contenu];
                if ($cours === null) {
                    $cours = Cours::query()->create($valeurs + [
                        'entite_id' => $entiteId, 'annee_scolaire_id' => $annee->id,
                        'personnel_id' => $this->ficheDeLAuteur($auteur), 'cree_par' => $auteur->id,
                    ]);
                } else {
                    $cours->update($valeurs + ['modifie_par' => $auteur->id]);
                }
                $cours->classes()->sync($choix['classes']);

                $partants = Support::query()->where('cours_id', $cours->id)->whereNotIn('id', $gardes->pluck('id'))->get();
                Support::query()->whereIn('id', $partants->pluck('id'))->delete();
                $ordre = 0;
                foreach ($gardes as $support) {
                    $support->update(['ordre' => ++$ordre, 'titre' => $titresGardes[$support->id]]);
                }
                foreach ($stockes as $stocke) {
                    Support::query()->create(['cours_id' => $cours->id, 'ordre' => ++$ordre] + $stocke);
                }
                foreach ($liens as $lien) {
                    Support::query()->create(['cours_id' => $cours->id, 'ordre' => ++$ordre, 'lien' => $lien['lien'], 'titre' => $lien['titre']]);
                }

                return [$cours->refresh(), $partants->pluck('fichier_chemin')->filter()->values()->all()];
            });
        } catch (Throwable $erreur) {
            foreach ($stockes as $stocke) {
                Storage::disk('local')->delete($stocke['fichier_chemin']);
            }
            throw $erreur;
        }
        // Fichiers des supports retirés : effacés une fois l'enregistrement validé.
        foreach ($anciens as $chemin) {
            Storage::disk('local')->delete($chemin);
        }

        return $cours;
    }

    /** Met le cours sur le portail des classes choisies (ou l'y remet après un retrait). */
    public function publier(Cours $cours, User $auteur): void
    {
        $this->exigerModification($auteur, $cours);
        $cours->update(['publie_le' => $cours->publie_le ?? CarbonImmutable::now(), 'retire_le' => null, 'retire_par' => null, 'modifie_par' => $auteur->id]);
    }

    /** Retire le cours du portail, sans l'effacer : il peut y revenir. */
    public function retirer(Cours $cours, User $auteur): void
    {
        $this->exigerModification($auteur, $cours);
        if ($cours->publie_le === null) {
            throw new RegleMetierException('Ce cours n’est pas encore en ligne.');
        }
        $cours->update(['retire_le' => CarbonImmutable::now(), 'retire_par' => $auteur->id]);
    }

    /**
     * L'auteur du cours, ou un enseignant d'une de ses classes dans sa matière (remplaçant compris).
     * Une liste passe les groupes de l'enseignant déjà calculés (groupesDe) : une requête de moins par ligne.
     *
     * @param  list<array{cle: string, matiere_id: int, niveau_id: int, libelle: string, classes: array<int, string>}>|null  $groupes
     */
    public function peutModifier(User $utilisateur, Cours|Exercice $contenu, ?array $groupes = null): bool
    {
        if ($this->gereTout($utilisateur)) {
            return true;
        }
        if (! $utilisateur->can('elearning.publier')) {
            return false;
        }
        if ($utilisateur->personnel_id !== null && $utilisateur->personnel_id === $contenu->personnel_id) {
            return true;
        }
        $groupe = collect($groupes ?? $this->groupesDe($utilisateur))->firstWhere('cle', $contenu->matiere_id.'-'.$contenu->niveau_id);
        if ($groupe === null) {
            return false;
        }
        $classes = $contenu->relationLoaded('classes') ? $contenu->classes->pluck('id') : $contenu->classes()->pluck('classes.id');

        return array_intersect($classes->map(fn ($id) => (int) $id)->all(), array_keys($groupe['classes'])) !== [];
    }

    /**
     * Cours visibles dans l'écran : ceux de l'enseignant (ses classes et ses matières), ou tous pour le
     * suivi (censeur, directeur) et pour qui gère tout l'e-learning (administration).
     *
     * @return Builder<Cours>
     */
    public function pourEcran(User $utilisateur, ?int $classeId = null, ?int $matiereId = null): Builder
    {
        $annee = AnneeScolaire::active();

        return Cours::query()->with(['classes', 'matiere', 'niveau', 'personnel', 'createur'])
            ->where('annee_scolaire_id', $annee->id ?? 0)
            ->when(! $this->voitTout($utilisateur), fn (Builder $q) => $this->restreindreAuxClassesDe($q, $utilisateur))
            ->when($classeId, fn (Builder $q) => $q->whereHas('classes', fn (Builder $c) => $c->where('classes.id', $classeId)))
            ->when($matiereId, fn (Builder $q) => $q->where('matiere_id', $matiereId));
    }

    /**
     * Réservé à ses classes et ses matières (ou à ses propres contenus).
     *
     * @template T of Cours|Exercice
     *
     * @param  Builder<T>  $requete
     */
    public function restreindreAuxClassesDe(Builder $requete, User $utilisateur): void
    {
        $paires = [];
        foreach ($this->groupesDe($utilisateur) as $groupe) {
            foreach (array_keys($groupe['classes']) as $classeId) {
                $paires[] = [$classeId, $groupe['matiere_id']];
            }
        }
        $requete->where(function (Builder $q) use ($paires, $utilisateur) {
            $q->where('personnel_id', $utilisateur->personnel_id ?? 0);
            foreach ($paires as [$classeId, $matiereId]) {
                $q->orWhere(fn (Builder $p) => $p->where('matiere_id', $matiereId)->whereHas('classes', fn (Builder $c) => $c->where('classes.id', $classeId)));
            }
        });
    }

    /**
     * Cours en ligne de la classe de l'élève, du plus récent au plus ancien.
     *
     * @return Collection<int, Cours>
     */
    public function pourEleve(Inscription $inscription): Collection
    {
        return $this->deLaClasse($inscription)->with('matiere')->orderByDesc('publie_le')->get();
    }

    /**
     * Cours en ligne d'une matière pour la classe de l'élève, dans l'ordre du programme : d'abord ceux que
     * l'enseignant a rattachés à une leçon de la progression, puis les autres, du plus récent au plus ancien.
     *
     * @return Collection<int, Cours>
     */
    public function deLaMatiere(Inscription $inscription, int $matiereId): Collection
    {
        [$rattaches, $autres] = $this->deLaClasse($inscription)->where('matiere_id', $matiereId)
            ->with(['supports', 'chapitre', 'personnel', 'createur'])->orderByDesc('publie_le')->orderByDesc('id')->get()
            ->partition(fn (Cours $c) => $c->chapitre !== null);

        return $rattaches->sortBy(fn (Cours $c) => [$c->chapitre->ordre ?? 0, $c->publie_le?->getTimestamp(), $c->id])->concat($autres)->values();
    }

    /** Un cours en ligne de la classe de l'élève, ou null (l'adresse est alors introuvable). */
    public function visiblePourEleve(int $id, Inscription $inscription): ?Cours
    {
        return $this->deLaClasse($inscription)->find($id);
    }

    /** La classe a-t-elle au moins un cours ou un exercice en ligne ? (rubrique du portail) */
    public function aDuContenu(Inscription $inscription): bool
    {
        return $this->deLaClasse($inscription)->exists()
            || Exercice::query()->enLigne()->where('entite_id', $inscription->entite_id)->where('annee_scolaire_id', $inscription->annee_scolaire_id)
                ->whereHas('classes', fn (Builder $c) => $c->where('classes.id', $inscription->classe_id))->exists();
    }

    /** Chemin du fichier d'un support sur le disque privé, s'il existe encore. */
    public function cheminFichier(Support $support): ?string
    {
        return $support->fichier_chemin !== null && Storage::disk('local')->exists($support->fichier_chemin) ? $support->fichier_chemin : null;
    }

    /** Contenu d'un support texte à afficher dans la page, ou null. */
    public function texte(Support $support): ?string
    {
        $chemin = $this->cheminFichier($support);

        return $chemin !== null && $support->modeLecture() === 'texte' ? FichierLisible::texteAffichable($chemin) : null;
    }

    /**
     * Supports d'un cours prêts pour le lecteur : le support, l'adresse de son fichier (null si le
     * fichier manque, ou pour un lien) et le texte d'un fichier texte.
     *
     * @param  Closure(Support): string  $adresse  adresse du fichier d'un support (espace du personnel ou portail)
     * @return list<array{support: Support, url: ?string, texte: ?string}>
     */
    public function supportsALire(Cours $cours, Closure $adresse): array
    {
        return $cours->supports->map(fn (Support $support) => [
            'support' => $support,
            'url' => $this->cheminFichier($support) !== null ? $adresse($support) : null,
            'texte' => $this->texte($support),
        ])->values()->all();
    }

    /** @return Builder<Cours> */
    private function deLaClasse(Inscription $inscription): Builder
    {
        return Cours::query()->enLigne()->where('entite_id', $inscription->entite_id)->where('annee_scolaire_id', $inscription->annee_scolaire_id)
            ->whereHas('classes', fn (Builder $c) => $c->where('classes.id', $inscription->classe_id));
    }

    /**
     * Utilisation de l'année active, pour l'onglet Paramètres › E-learning : cours et exercices en
     * ligne, élèves qui ont fait au moins un exercice, essais envoyés.
     *
     * @return array{cours: int, exercices: int, eleves: int, essais: int}
     */
    public function chiffres(): array
    {
        $annee = AnneeScolaire::active();
        if ($annee === null) {
            return ['cours' => 0, 'exercices' => 0, 'eleves' => 0, 'essais' => 0];
        }
        $exercices = Exercice::query()->where('annee_scolaire_id', $annee->id);
        $essais = Tentative::query()->whereIn('exercice_id', (clone $exercices)->select('id'));

        return [
            'cours' => Cours::query()->where('annee_scolaire_id', $annee->id)->enLigne()->count(),
            'exercices' => (clone $exercices)->enLigne()->count(),
            'eleves' => (clone $essais)->distinct()->count('eleve_id'),
            'essais' => $essais->count(),
        ];
    }

    public function exigerPublication(User $auteur): void
    {
        if (! $auteur->can('elearning.publier') && ! $this->gereTout($auteur)) {
            throw new RegleMetierException('Votre rôle ne permet pas de publier des cours en ligne.');
        }
    }

    /** Publie et gère les contenus de toutes les classes (administration, ou rôle qui reçoit ce droit). */
    public function gereTout(User $utilisateur): bool
    {
        return $utilisateur->can('elearning.gerer');
    }

    /** Crée des cours et des exercices : un enseignant relié à sa fiche, ou qui gère tout l'e-learning. */
    public function peutPublier(User $utilisateur): bool
    {
        return $this->gereTout($utilisateur) || ($utilisateur->can('elearning.publier') && $utilisateur->personnel_id !== null);
    }

    /** Ouvre l'espace « Cours en ligne » du personnel : publier, gérer ou suivre. */
    public function peutOuvrir(User $utilisateur): bool
    {
        return $utilisateur->can('elearning.publier') || $this->gereTout($utilisateur) || $utilisateur->can('elearning.suivre');
    }

    /** Voit les contenus de toutes les classes : le suivi (censeur, directeur) ou la gestion (administration). */
    public function voitTout(User $utilisateur): bool
    {
        return $utilisateur->can('elearning.suivre') || $this->gereTout($utilisateur);
    }

    /** Fiche du personnel de l'auteur ; facultative pour qui gère tout l'e-learning (son compte suffit). */
    public function ficheDeLAuteur(User $auteur): ?int
    {
        if ($auteur->personnel_id === null && ! $this->gereTout($auteur)) {
            throw new RegleMetierException('Votre compte n’est relié à aucune fiche du personnel.');
        }

        return $auteur->personnel_id;
    }

    /**
     * Tout l'établissement : chaque matière de chaque classe de l'année, celles du
     * programme du niveau et de la série comme celles qui ont un enseignant affecté.
     *
     * @return list<array{cle: string, matiere_id: int, niveau_id: int, libelle: string, classes: array<int, string>}>
     */
    public function groupesDeToutes(AnneeScolaire $annee): array
    {
        $classes = Classe::query()->with('niveau')->where('annee_scolaire_id', $annee->id)->enService()->get()
            ->sortBy(fn (Classe $classe) => [$classe->niveau->ordre, $classe->nom]);
        $programme = Programme::query()->where('annee_scolaire_id', $annee->id)->get(['niveau_id', 'serie_id', 'matiere_id']);
        $affectees = Affectation::query()->where('annee_scolaire_id', $annee->id)->get(['classe_id', 'matiere_id']);
        $libelles = Matiere::query()->whereIn('id', $programme->pluck('matiere_id')->merge($affectees->pluck('matiere_id'))->unique()->values())->pluck('libelle', 'id');

        $groupes = [];
        foreach ($classes as $classe) {
            /** @var Classe $classe */
            $matieres = $programme
                ->filter(fn (Programme $ligne) => (int) $ligne->niveau_id === (int) $classe->niveau_id && (int) ($ligne->serie_id ?? 0) === (int) ($classe->serie_id ?? 0))
                ->pluck('matiere_id')
                ->merge($affectees->where('classe_id', $classe->id)->pluck('matiere_id'))
                ->map(fn ($id) => (int) $id)->unique();
            foreach ($matieres as $matiereId) {
                if (! isset($libelles[$matiereId])) {
                    continue;
                }
                $cle = $matiereId.'-'.$classe->niveau_id;
                $groupes[$cle] ??= ['cle' => $cle, 'matiere_id' => $matiereId, 'niveau_id' => (int) $classe->niveau_id,
                    'libelle' => $libelles[$matiereId].' · '.$classe->niveau->libelle, 'classes' => []];
                $groupes[$cle]['classes'][$classe->id] = $classe->nom;
            }
        }
        $ordres = $classes->mapWithKeys(fn (Classe $classe) => [$classe->niveau_id => $classe->niveau->ordre])->all();
        uasort($groupes, fn (array $a, array $b) => [$ordres[$a['niveau_id']], $a['libelle']] <=> [$ordres[$b['niveau_id']], $b['libelle']]);

        return array_values($groupes);
    }

    /**
     * Liens ajoutés au cours, vérifiés ; une ligne laissée vide est ignorée.
     *
     * @return list<array{lien: string, titre: ?string}>
     */
    private function liens(mixed $saisies): array
    {
        $liens = [];
        foreach (is_array($saisies) ? $saisies : [] as $saisie) {
            $lien = FichierLisible::lien(is_array($saisie) ? ($saisie['lien'] ?? null) : $saisie);
            if ($lien !== null) {
                $liens[] = ['lien' => $lien, 'titre' => $this->titreDeSupport(is_array($saisie) ? ($saisie['titre'] ?? null) : null)];
            }
        }

        return $liens;
    }

    private function titreDeSupport(mixed $valeur): ?string
    {
        $titre = trim((string) $valeur) ?: null;
        if ($titre !== null && mb_strlen($titre) > 150) {
            throw new RegleMetierException('Le titre d’un support tient en 150 caractères.');
        }

        return $titre;
    }

    private function exigerModification(User $auteur, Cours $cours): void
    {
        if (! $this->peutModifier($auteur, $cours)) {
            throw new RegleMetierException('Vous modifiez seulement vos cours, ou ceux de vos classes et de vos matières.');
        }
    }
}
