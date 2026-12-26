<?php

namespace App\Domaine\Elearning\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Elearning\Modeles\Choix;
use App\Domaine\Elearning\Modeles\Correction;
use App\Domaine\Elearning\Modeles\Cours;
use App\Domaine\Elearning\Modeles\Critere;
use App\Domaine\Elearning\Modeles\Exercice;
use App\Domaine\Elearning\Modeles\FichierRendu;
use App\Domaine\Elearning\Modeles\Question;
use App\Domaine\Elearning\Modeles\Reponse;
use App\Domaine\Elearning\Modeles\Tentative;
use App\Domaine\Elearning\Support\ReponseCourte;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Modeles\Evaluation;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Support\FichierLisible;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection as Liste;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Exercices en ligne (E-learning, demande du responsable du 17/12/2026) : écrits par l'enseignant pour
 * ses classes, faits depuis le portail. Demande du 18/12/2026 : quatre types de questions (choix
 * multiple, réponse courte comme une définition, nombre pour un calcul, rédaction), un barème en points
 * par question et une image facultative. Les trois premiers types se corrigent aussitôt ; une rédaction
 * attend l'enseignant, qui donne les points et un commentaire (il peut aussi revoir les points d'une
 * réponse écrite). La note est sur 20, calculée sur les points (calcul exact, bcmath, tronqué) ; la
 * meilleure des essais corrigés est retenue. Ces notes ne comptent pas dans les moyennes du bulletin.
 * Demande du 18/12/2026 (suite) : interrogations en temps limité et devoirs à rendre (une seule copie,
 * notes cachées jusqu'à ce que l'enseignant les montre, report au cahier de notes : ReportDesNotes) et
 * question « copie à rendre » (photos ou PDF du travail de l'élève).
 */
final class ExercicesEnLigne
{
    public const QUESTIONS_MAXIMUM = 30;

    public const CHOIX_MINIMUM = 2;

    public const CHOIX_MAXIMUM = 6;

    /** Réponses acceptées d'une réponse courte (synonymes, orthographes admises). */
    public const ACCEPTEES_MAXIMUM = 6;

    public const ESSAIS_MAXIMUM = 3;

    /** Barème d'une question : plus de 0 et 100 points au plus. */
    public const POINTS_MAXIMUM = '100';

    /** Critères de la grille de correction d'une rédaction ou d'une copie (lot 3 du 23/12/2026). */
    public const CRITERES_MAXIMUM = 10;

    /** Mots à repérer d'un critère, séparés par des virgules. */
    public const MOTS_MAXIMUM = 10;

    /** Longueur maximale d'une réponse, par type de question. */
    public const LONGUEURS = [Question::COURTE => 255, Question::NOMBRE => 50, Question::REDACTION => 10000, Question::COPIE => 2000];

    public function __construct(
        private readonly EntiteCourante $entiteCourante,
        private readonly CoursEnLigne $cours,
    ) {}

    /**
     * Crée ou modifie un exercice. Après le premier essai d'un élève, ses questions ne changent plus.
     *
     * @param  array<string, mixed>  $donnees  groupe, classes, chapitre_id (leçon), cours_id, nature, titre, consigne, essais, date_limite,
     *                                         ouvre_le (« 2027-01-20T15:00 ») et duree en minutes pour une interrogation,
     *                                         questions (liste de {type, enonce, explication, points, tolerance,
     *                                         choix: liste de {libelle, correct}, acceptees: liste de textes,
     *                                         valeur, image_de: identifiant de la question dont on garde l'image,
     *                                         criteres: liste de {libelle, points, mots} pour une rédaction ou une copie})
     * @param  array<int|string, mixed>  $images  rang de la question => nouvelle image (UploadedFile)
     */
    public function enregistrer(?Exercice $exercice, array $donnees, User $auteur, array $images = []): Exercice
    {
        $this->cours->exigerPublication($auteur);
        if ($exercice !== null && ! $this->cours->peutModifier($auteur, $exercice)) {
            throw new RegleMetierException('Vous modifiez seulement vos exercices, ou ceux de vos classes et de vos matières.');
        }
        $annee = AnneeScolaire::active() ?? throw new RegleMetierException('Aucune année scolaire n’est ouverte.');
        $choix = $this->cours->choixVerifie($auteur, $donnees['groupe'] ?? '', (array) ($donnees['classes'] ?? []));
        $titre = trim((string) ($donnees['titre'] ?? ''));
        if (mb_strlen($titre) < 2 || mb_strlen($titre) > 150) {
            throw new RegleMetierException('Donnez le titre de l’exercice (150 caractères au plus).');
        }
        $consigne = trim((string) ($donnees['consigne'] ?? '')) ?: null;
        if ($consigne !== null && mb_strlen($consigne) > 2000) {
            throw new RegleMetierException('La consigne est trop longue (2 000 caractères au plus).');
        }
        $nature = (string) ($donnees['nature'] ?? Exercice::ENTRAINEMENT);
        if (! array_key_exists($nature, Exercice::NATURES)) {
            throw new RegleMetierException('Choisissez la nature de l’épreuve : exercice d’entraînement, interrogation ou devoir à rendre.');
        }
        [$essais, $ouvreLe, $duree, $limite] = $this->calendrier($nature, $donnees);
        $coursId = (int) ($donnees['cours_id'] ?? 0) ?: null;
        if ($coursId !== null && ! Cours::query()->where('annee_scolaire_id', $annee->id)->where('matiere_id', $choix['matiere_id'])
            ->where('niveau_id', $choix['niveau_id'])->whereKey($coursId)->exists()) {
            throw new RegleMetierException('Ce cours n’est pas de cette matière et de ce niveau.');
        }
        // La leçon de la progression (présentation du 23/12/2026) : celle choisie, sinon celle du cours accompagné.
        $chapitreId = $this->cours->leconVerifiee($annee, $choix, $donnees['chapitre_id'] ?? null)?->id;
        $leconDuCours = $coursId !== null ? Cours::query()->whereKey($coursId)->value('chapitre_id') : null;
        if ($chapitreId !== null && $coursId !== null && (int) $leconDuCours !== $chapitreId) {
            $coursId = null;
        }
        $chapitreId ??= $leconDuCours !== null ? (int) $leconDuCours : null;
        // Un devoir (23/12/2026) porte sur plusieurs cours, d'une ou de plusieurs leçons : il est rangé dans
        // l'onglet « Devoirs », pas sous un cours ni dans une leçon.
        $couverts = $nature === Exercice::DEVOIR ? $this->coursCouverts($annee, $choix, $donnees['cours_couverts'] ?? []) : [];
        if ($nature === Exercice::DEVOIR) {
            [$coursId, $chapitreId] = [null, null];
        }
        $actuelles = $exercice === null ? new Collection : $exercice->questions()->with('choix')->get();
        $verrouille = $exercice !== null && $exercice->tentatives()->exists();
        if ($verrouille && $exercice->nature !== $nature) {
            throw new RegleMetierException('Des élèves ont déjà rendu leur copie : la nature de l’épreuve ne change plus.');
        }
        $questions = $this->questions($donnees['questions'] ?? [], $images, $actuelles);
        // La grille de correction (lot 3 du 23/12/2026) reste modifiable après un essai : elle aide à corriger
        // et ne change aucun point déjà donné. Elle doit alors faire le barème de la question, qui est fixé.
        foreach ($verrouille ? $questions : [] as $rang => $question) {
            $actuelle = $actuelles->values()->get($rang);
            if ($question['criteres'] !== [] && $actuelle !== null && $actuelle->type === $question['type'] && bccomp($question['points'], $actuelle->points, 2) !== 0) {
                throw new RegleMetierException('Question '.($rang + 1).' : la grille fait '.self::points($question['points']).' point'.(bccomp($question['points'], '1', 2) > 0 ? 's' : '')
                    .', le barème de la question '.self::points($actuelle->points).' ; il ne change plus, des élèves ont répondu. Ajustez les points des critères.');
            }
        }
        // Après un essai, questions, réponses, barème et images restent ceux que les élèves ont eus (leurs
        // notes en dépendent) ; seules les explications, qui ne changent aucune note, se corrigent encore.
        if ($verrouille && $this->empreinte($questions) !== $this->empreinte($this->questionsActuelles($actuelles))) {
            throw new RegleMetierException('Des élèves ont déjà fait cet exercice : ses questions, ses réponses et son barème ne changent plus (seules les explications se corrigent). Retirez-le et créez-en un nouveau.');
        }

        $entiteId = $exercice->entite_id ?? $this->entiteCourante->pourSaisie();
        $stockees = [];
        try {
            foreach ($questions as $rang => $question) {
                if ($question['image'] instanceof UploadedFile) {
                    $stockees[$rang] = FichierLisible::stockerPieceDeQuestion($question['image'], 'elearning/'.$entiteId.'/questions');
                }
            }
            [$exercice, $aEffacer] = DB::transaction(function () use ($exercice, $annee, $choix, $nature, $titre, $consigne, $essais, $ouvreLe, $duree, $limite, $coursId, $chapitreId, $couverts, $questions, $verrouille, $auteur, $entiteId, $stockees, $actuelles) {
                $valeurs = [
                    'matiere_id' => $choix['matiere_id'], 'niveau_id' => $choix['niveau_id'], 'cours_id' => $coursId, 'chapitre_id' => $chapitreId, 'nature' => $nature,
                    'titre' => $titre, 'consigne' => $consigne, 'essais' => $essais, 'ouvre_le' => $ouvreLe, 'duree' => $duree, 'date_limite' => $limite,
                ];
                if ($exercice === null) {
                    $exercice = Exercice::query()->create($valeurs + [
                        'entite_id' => $entiteId, 'annee_scolaire_id' => $annee->id,
                        'personnel_id' => $this->cours->ficheDeLAuteur($auteur), 'cree_par' => $auteur->id,
                    ]);
                } else {
                    $exercice->update($valeurs + ['modifie_par' => $auteur->id]);
                }
                $exercice->classes()->sync($choix['classes']);
                $exercice->coursCouverts()->sync($couverts);
                $aEffacer = [];
                if (! $verrouille) {
                    $aEffacer = $this->remplacerQuestions($exercice, $questions, $stockees, $actuelles);
                } else {
                    foreach ($actuelles->values() as $rang => $question) {
                        $question->update(['explication' => $questions[$rang]['explication']]);
                        $this->synchroniserGrille($question, $questions[$rang]['criteres']);
                    }
                }

                return [$exercice->refresh(), $aEffacer];
            });
        } catch (Throwable $erreur) {
            foreach ($stockees as $stockee) {
                Storage::disk('local')->delete($stockee['fichier_chemin']);
            }
            throw $erreur;
        }
        // Images des questions remplacées ou retirées : effacées une fois l'enregistrement validé.
        foreach ($aEffacer as $chemin) {
            Storage::disk('local')->delete($chemin);
        }

        return $exercice;
    }

    /**
     * Les cours sur lesquels porte un devoir : de sa matière et de son niveau, cette année ; 30 au plus.
     *
     * @param  array{matiere_id: int, niveau_id: int}  $choix
     * @return list<int>
     */
    private function coursCouverts(AnneeScolaire $annee, array $choix, mixed $saisis): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', is_array($saisis) ? $saisis : []), fn (int $id) => $id > 0)));
        if (count($ids) > 30) {
            throw new RegleMetierException('Un devoir porte sur 30 cours au plus.');
        }
        $trouves = Cours::query()->where('annee_scolaire_id', $annee->id)->where('matiere_id', $choix['matiere_id'])
            ->where('niveau_id', $choix['niveau_id'])->whereKey($ids)->count();
        if ($trouves !== count($ids)) {
            throw new RegleMetierException('Un cours choisi n’est pas de cette matière et de ce niveau.');
        }

        return $ids;
    }

    /** Met l'exercice sur le portail des classes choisies (ou l'y remet après un retrait). */
    public function publier(Exercice $exercice, User $auteur): void
    {
        $this->exigerModification($auteur, $exercice);
        if ($exercice->date_limite !== null && $exercice->date_limite->isPast()) {
            throw new RegleMetierException($exercice->nature === Exercice::INTERROGATION
                ? 'L’heure de cette interrogation est passée : changez son jour ou son heure avant de la mettre en ligne.'
                : 'Sa date limite est passée : reportez-la avant de le mettre en ligne.');
        }
        $exercice->update(['publie_le' => $exercice->publie_le ?? CarbonImmutable::now(), 'retire_le' => null, 'retire_par' => null, 'modifie_par' => $auteur->id]);
    }

    /** Retire l'exercice du portail ; les essais et les notes restent. */
    public function retirer(Exercice $exercice, User $auteur): void
    {
        $this->exigerModification($auteur, $exercice);
        if ($exercice->publie_le === null) {
            throw new RegleMetierException('Cet exercice n’est pas encore en ligne.');
        }
        $exercice->update(['retire_le' => CarbonImmutable::now(), 'retire_par' => $auteur->id]);
    }

    /**
     * Interrogation ou devoir : l'enseignant montre les notes et la correction aux élèves, une fois
     * l'épreuve finie (personne ne compose plus) et toutes les copies corrigées.
     */
    public function publierResultats(Exercice $exercice, User $auteur): void
    {
        $this->exigerModification($auteur, $exercice);
        if (! $exercice->notee()) {
            throw new RegleMetierException('Les notes d’un exercice d’entraînement s’affichent déjà aux élèves dès leur envoi.');
        }
        if (! $exercice->termine()) {
            throw new RegleMetierException('Les élèves peuvent composer jusqu’au '.$exercice->date_limite?->translatedFormat('j F à H\hi').' : montrez les notes après.');
        }
        $aCorriger = $exercice->tentatives()->whereNull('corrigee_le')->count();
        if ($aCorriger > 0) {
            throw new RegleMetierException($aCorriger === 1 ? 'Une copie attend votre correction : corrigez-la avant de montrer les notes.'
                : $aCorriger.' copies attendent votre correction : corrigez-les avant de montrer les notes.');
        }
        if ($exercice->resultats_publies_le === null) {
            $exercice->update(['resultats_publies_le' => CarbonImmutable::now(), 'resultats_publies_par' => $auteur->id]);
        }
    }

    /**
     * Exercices visibles dans l'écran : ceux de l'enseignant, ou tous pour le suivi et la gestion.
     *
     * @return Builder<Exercice>
     */
    public function pourEcran(User $utilisateur, ?int $classeId = null, ?int $matiereId = null): Builder
    {
        $annee = AnneeScolaire::active();

        return Exercice::query()->with(['classes', 'matiere', 'niveau', 'personnel', 'createur'])
            ->withCount(['questions', 'tentatives', 'tentatives as a_corriger_count' => fn (Builder $t) => $t->whereNull('corrigee_le')])
            ->where('annee_scolaire_id', $annee->id ?? 0)
            ->when(! $this->cours->voitTout($utilisateur), fn (Builder $q) => $this->cours->restreindreAuxClassesDe($q, $utilisateur))
            ->when($classeId, fn (Builder $q) => $q->whereHas('classes', fn (Builder $c) => $c->where('classes.id', $classeId)))
            ->when($matiereId, fn (Builder $q) => $q->where('matiere_id', $matiereId));
    }

    /** L'exercice, s'il est visible dans l'écran de cet utilisateur ; null sinon. */
    public function pourEcranParId(User $utilisateur, int $id): ?Exercice
    {
        return $this->pourEcran($utilisateur)->find($id);
    }

    public function peutModifier(User $utilisateur, Exercice $exercice): bool
    {
        return $this->cours->peutModifier($utilisateur, $exercice);
    }

    /**
     * Exercices en ligne de la classe de l'élève, avec où il en est.
     *
     * Pour une interrogation ou un devoir, la note reste cachée (null) tant que l'enseignant ne l'a pas montrée.
     *
     * @return list<array{exercice: Exercice, essais_faits: int, meilleure: ?string, restants: int, ouvert: bool, commence: bool, resultats: bool, en_attente: bool}>
     */
    public function pourEleve(Inscription $inscription): array
    {
        $exercices = $this->deLaClasse($inscription)->with(['matiere', 'coursCouverts'])->withCount('questions')->orderByDesc('publie_le')->get();
        $tentatives = Tentative::query()->whereIn('exercice_id', $exercices->pluck('id'))->where('eleve_id', $inscription->eleve_id)->get()->groupBy('exercice_id');

        return $exercices->map(function (Exercice $exercice) use ($tentatives) {
            $siennes = $tentatives->get($exercice->id, collect());
            $visibles = $exercice->resultatsVisibles();

            return [
                'exercice' => $exercice,
                'essais_faits' => $siennes->count(),
                'meilleure' => $visibles ? $this->meilleureNote($siennes) : null,
                'restants' => max(0, $exercice->essais - $siennes->count()),
                'ouvert' => $exercice->ouvert(),
                'commence' => $exercice->commence(),
                'resultats' => $visibles,
                'en_attente' => $siennes->isNotEmpty() && (! $visibles || $siennes->contains(fn (Tentative $t) => $t->aCorriger())),
            ];
        })->values()->all();
    }

    /** Un exercice en ligne de la classe de l'élève, avec ses questions, ou null (adresse introuvable). */
    public function visiblePourEleve(int $id, Inscription $inscription): ?Exercice
    {
        return $this->deLaClasse($inscription)->with(['questions.choix', 'matiere', 'cours'])->find($id);
    }

    /**
     * Où en est l'élève : essais faits, restants, meilleure note, et si la correction complète (bonnes
     * réponses et explications) se montre : après le dernier essai, ou une fois la date limite passée.
     * Interrogation ou devoir : rien de la correction ni de la note avant que l'enseignant les montre ;
     * pendant une interrogation, les secondes qui restent (compte à rebours de la page).
     *
     * @return array{tentatives: Collection<int, Tentative>, essais_faits: int, restants: int, meilleure: ?string, peut_repondre: bool, correction_complete: bool, en_attente: bool, resultats: bool, commence: bool, secondes_restantes: ?int}
     */
    public function etatPourEleve(Exercice $exercice, int $eleveId): array
    {
        $tentatives = Tentative::query()->where('exercice_id', $exercice->id)->where('eleve_id', $eleveId)->with(['reponses', 'corrections.fichiers'])->orderBy('numero')->get();
        $restants = max(0, $exercice->essais - $tentatives->count());
        $visibles = $exercice->resultatsVisibles();
        $maintenant = CarbonImmutable::now();

        return [
            'tentatives' => $tentatives,
            'essais_faits' => $tentatives->count(),
            'restants' => $restants,
            'meilleure' => $visibles ? $this->meilleureNote($tentatives) : null,
            'peut_repondre' => $restants > 0 && $exercice->ouvert($maintenant),
            'correction_complete' => $visibles && $tentatives->isNotEmpty() && ($exercice->notee() || $restants === 0 || ! $exercice->ouvert($maintenant)),
            'en_attente' => $tentatives->isNotEmpty() && (! $visibles || $tentatives->contains(fn (Tentative $t) => $t->aCorriger())),
            'resultats' => $visibles,
            'commence' => $exercice->commence($maintenant),
            'secondes_restantes' => $exercice->nature === Exercice::INTERROGATION && $exercice->date_limite !== null
                ? max(0, $exercice->date_limite->getTimestamp() - $maintenant->getTimestamp()) : null,
        ];
    }

    /**
     * Questions dans l'ordre où l'élève les voit : celui de l'enseignant, ou, pour une interrogation, un
     * ordre propre à chaque élève (questions et réponses proposées), toujours le même pour lui.
     *
     * @return Collection<int, Question>
     */
    public function questionsPourEleve(Exercice $exercice, int $eleveId): Collection
    {
        $questions = $exercice->questions;
        if ($exercice->nature !== Exercice::INTERROGATION) {
            return $questions;
        }
        $cle = fn (string $element) => hash('crc32b', $exercice->id.'-'.$eleveId.'-'.$element);

        return $questions->sortBy(fn (Question $q) => $cle('q'.$q->id))->values()
            ->each(fn (Question $q) => $q->setRelation('choix', $q->choix->sortBy(fn (Choix $c) => $cle('c'.$c->id))->values()));
    }

    /**
     * Enregistre et corrige les réponses de l'élève. Pour un exercice, toutes les questions doivent avoir
     * une réponse ; pour une interrogation ou un devoir, la copie part comme elle est (fin du temps,
     * envoi automatique) : une question sans réponse ou un nombre illisible vaut 0 point.
     *
     * @param  array<int|string, mixed>  $reponses  identifiant de question => choix cochés (choix multiple) ou texte écrit
     * @param  array<int|string, mixed>  $fichiers  identifiant de question « copie à rendre » => photos ou PDF (UploadedFile)
     */
    public function repondre(Exercice $exercice, Inscription $inscription, array $reponses, User $faitPar, array $fichiers = []): Tentative
    {
        if (! $faitPar->exists) {
            throw new RegleMetierException('Aperçu du portail : les réponses ne s’envoient pas.');
        }
        if ($this->visiblePourEleve($exercice->id, $inscription) === null) {
            throw new RegleMetierException('Cet exercice n’est pas proposé à votre classe.');
        }
        if (! $exercice->commence()) {
            throw new RegleMetierException('Cette épreuve commence le '.$exercice->ouvre_le?->translatedFormat('l j F à H\hi').' : revenez à cette heure-là.');
        }
        if (! $exercice->accepteUneCopie()) {
            throw new RegleMetierException(match ($exercice->nature) {
                Exercice::INTERROGATION => 'Le temps de l’interrogation est écoulé : la copie n’a pas été acceptée.',
                Exercice::DEVOIR => 'La date limite du devoir est passée : la copie n’a pas été acceptée.',
                default => 'La date limite de cet exercice est passée.',
            });
        }
        $souple = $exercice->notee();
        $questions = $exercice->questions()->with('choix')->get();
        $saisies = [];
        $envois = [];
        $sansReponse = 0;
        foreach ($questions->values() as $rang => $question) {
            $valeur = $reponses[$question->id] ?? null;
            if ($question->type === Question::COPIE) {
                $joints = array_values(array_filter((array) ($fichiers[$question->id] ?? []), fn ($f) => $f instanceof UploadedFile));
                if (count($joints) > FichierRendu::MAXIMUM) {
                    throw new RegleMetierException('Question '.($rang + 1).' : '.FichierRendu::MAXIMUM.' photos ou PDF au plus.');
                }
                $envois[$question->id] = $joints;
                $sansReponse += $joints === [] ? 1 : 0;
            }
            if ($question->type === Question::CHOIX) {
                $ids = array_values(array_unique(array_map('intval', is_array($valeur) ? $valeur : ($valeur === null ? [] : [$valeur]))));
                $cochees = array_values(array_intersect($ids, $question->choix->pluck('id')->map(fn ($id) => (int) $id)->all()));
                sort($cochees);
                $saisies[$question->id] = ['choix' => $cochees, 'texte' => null];
                $sansReponse += $cochees === [] ? 1 : 0;

                continue;
            }
            $texte = is_string($valeur) || is_int($valeur) ? trim(str_replace("\r\n", "\n", (string) $valeur)) : '';
            $saisies[$question->id] = ['choix' => [], 'texte' => $texte];
            if ($texte === '') {
                // Le mot qui accompagne une copie rendue est facultatif.
                $sansReponse += $question->type === Question::COPIE ? 0 : 1;

                continue;
            }
            $numero = $rang + 1;
            $longueur = self::LONGUEURS[$question->type] ?? 255;
            if (mb_strlen($texte) > $longueur) {
                throw new RegleMetierException("Question $numero : votre réponse est trop longue (".number_format($longueur, 0, ',', ' ').' caractères au plus).');
            }
            if ($question->type === Question::NOMBRE && self::nombre($texte) === null && ! $souple) {
                throw new RegleMetierException("Question $numero : écrivez un nombre, par exemple 12,5 ou -3 ou 3/4.");
            }
        }
        if ($sansReponse > 0 && ! $souple) {
            throw new RegleMetierException($sansReponse === 1 ? 'Une question n’a pas de réponse : répondez à toutes les questions.' : $sansReponse.' questions n’ont pas de réponse : répondez à toutes les questions.');
        }

        // Photos et PDF rendus : enregistrés avant la transaction, effacés si la copie est refusée.
        $stockes = [];
        try {
            foreach ($envois as $questionId => $joints) {
                foreach ($joints as $joint) {
                    $stockes[$questionId][] = FichierLisible::stockerCopie($joint, 'elearning/'.$exercice->entite_id.'/copies/'.$exercice->id);
                }
            }

            return $this->enregistrerCopie($exercice, $inscription, $questions, $saisies, $stockes, $faitPar);
        } catch (Throwable $erreur) {
            foreach ($stockes as $liste) {
                foreach ($liste as $stocke) {
                    Storage::disk('local')->delete($stocke['fichier_chemin']);
                }
            }
            throw $erreur;
        }
    }

    /**
     * @param  Collection<int, Question>  $questions
     * @param  array<int, array{choix: list<int>, texte: ?string}>  $saisies
     * @param  array<int, list<array{fichier_chemin: string, fichier_nom: string, fichier_taille: int, fichier_type: string}>>  $stockes
     */
    private function enregistrerCopie(Exercice $exercice, Inscription $inscription, Collection $questions, array $saisies, array $stockes, User $faitPar): Tentative
    {
        return DB::transaction(function () use ($exercice, $inscription, $questions, $saisies, $stockes, $faitPar) {
            // Deux envois à la fois (double clic, deux téléphones) : un seul essai compte.
            $verrou = Exercice::query()->lockForUpdate()->findOrFail($exercice->id);
            $faits = Tentative::query()->where('exercice_id', $exercice->id)->where('eleve_id', $inscription->eleve_id)->count();
            if ($faits >= $verrou->essais) {
                throw new RegleMetierException(match (true) {
                    $verrou->notee() => 'Votre copie est déjà rendue : une seule copie par élève.',
                    $verrou->essais === 1 => 'Vous avez déjà fait cet exercice.',
                    default => 'Vous avez utilisé vos '.$verrou->essais.' essais.',
                });
            }
            $accepteesApres = $this->accepteesParLEnseignant($questions);
            $obtenus = $questions->mapWithKeys(fn (Question $q) => [$q->id => $this->pointsAutomatiques($q, $saisies[$q->id], $accepteesApres[$q->id] ?? [])])->all();
            $tentative = Tentative::query()->create([
                'entite_id' => $exercice->entite_id, 'exercice_id' => $exercice->id, 'eleve_id' => $inscription->eleve_id,
                'inscription_id' => $inscription->id, 'numero' => $faits + 1, 'total' => $questions->count(), 'fait_par' => $faitPar->id,
            ] + $this->bilan($questions, $obtenus));
            $maintenant = CarbonImmutable::now();
            foreach ($questions as $question) {
                foreach ($saisies[$question->id]['choix'] as $choixId) {
                    Reponse::query()->create(['tentative_id' => $tentative->id, 'question_id' => $question->id, 'choix_id' => $choixId]);
                }
                $correction = Correction::query()->create([
                    'tentative_id' => $tentative->id, 'question_id' => $question->id, 'texte' => $saisies[$question->id]['texte'],
                    'points' => $obtenus[$question->id], 'corrige_le' => $obtenus[$question->id] !== null ? $maintenant : null,
                ]);
                foreach ($stockes[$question->id] ?? [] as $ordre => $stocke) {
                    FichierRendu::query()->create(['correction_id' => $correction->id, 'ordre' => $ordre + 1] + $stocke);
                }
            }

            return $tentative;
        });
    }

    /**
     * L'enseignant corrige une copie : les points d'une rédaction (ou d'une réponse écrite qu'il juge
     * autrement que la plateforme) et un commentaire par question. La note se calcule quand toutes les
     * rédactions ont leurs points ; une case laissée vide reste à corriger. Lot 3 du 23/12/2026 : les
     * critères cochés dans la grille d'une question sont gardés (l'élève les voit) ; sans points écrits,
     * la question reçoit leur somme.
     *
     * @param  array<int|string, mixed>  $points  identifiant de question => points donnés
     * @param  array<int|string, mixed>  $commentaires  identifiant de question => commentaire
     * @param  array<int|string, mixed>  $atteints  identifiant de question => critères cochés (identifiants)
     */
    public function corriger(Tentative $tentative, array $points, array $commentaires, User $auteur, array $atteints = []): Tentative
    {
        $tentative->loadMissing(['exercice', 'inscription.classe']);
        $exercice = $tentative->exercice;
        if (! $this->cours->peutModifier($auteur, $exercice)) {
            throw new RegleMetierException('Vous corrigez seulement les copies de vos exercices, ou de vos classes et de vos matières.');
        }
        // Notes reportées au cahier : c'est là qu'elles se changent désormais (historique des notes).
        $classeId = $tentative->inscription->classe_id;
        if (Evaluation::query()->where('exercice_en_ligne_id', $exercice->id)->where('classe_id', $classeId)->exists()) {
            throw new RegleMetierException('Les notes de la '.$tentative->inscription->classe->nom.' sont déjà dans le cahier de notes : changez cette note dans Notes.');
        }

        return DB::transaction(function () use ($tentative, $exercice, $points, $commentaires, $auteur, $atteints) {
            $tentative = Tentative::query()->lockForUpdate()->findOrFail($tentative->id);
            $questions = $exercice->questions()->with(['choix', 'criteres'])->get();
            $corrections = Correction::query()->where('tentative_id', $tentative->id)->with('criteresAtteints')->get()->keyBy('question_id');
            $maintenant = CarbonImmutable::now();
            $obtenus = [];
            foreach ($questions->values() as $rang => $question) {
                $correction = $corrections->get($question->id) ?? new Correction(['tentative_id' => $tentative->id, 'question_id' => $question->id]);
                $nouveaux = $correction->points;
                // Critères cochés : seulement ceux de la grille de cette question.
                $coches = $question->criteres->isNotEmpty() && array_key_exists($question->id, $atteints)
                    ? $question->criteres->whereIn('id', array_map('intval', (array) $atteints[$question->id]))->values() : null;
                if ($question->ecrite() && array_key_exists($question->id, $points)) {
                    $saisi = trim((string) $points[$question->id]);
                    if ($saisi === '' && $coches !== null && $coches->isNotEmpty()) {
                        $saisi = $coches->reduce(fn (string $somme, Critere $critere) => bcadd($somme, $critere->points, 2), '0');
                    }
                    $nouveaux = $saisi === '' ? ($question->automatique() ? $correction->points : null) : $this->pointsDonnes($saisi, $question, $rang + 1);
                }
                $commentaire = trim((string) ($commentaires[$question->id] ?? $correction->commentaire ?? '')) ?: null;
                if ($commentaire !== null && mb_strlen($commentaire) > 2000) {
                    throw new RegleMetierException('Question '.($rang + 1).' : le commentaire tient en 2 000 caractères.');
                }
                if (! $correction->exists || $nouveaux !== $correction->points || $commentaire !== $correction->commentaire) {
                    $correction->fill(['points' => $nouveaux, 'commentaire' => $commentaire, 'corrige_par' => $auteur->id,
                        'corrige_le' => $nouveaux !== null ? $maintenant : null])->save();
                }
                if ($coches !== null) {
                    $correction->criteresAtteints()->sync($coches->pluck('id')->all());
                }
                $obtenus[$question->id] = $nouveaux;
            }
            $tentative->update($this->bilan($questions, $obtenus));

            return $tentative->refresh();
        });
    }

    /**
     * Copies de l'exercice pour l'enseignant : celles à corriger d'abord, puis les plus récentes.
     *
     * @return Collection<int, Tentative>
     */
    public function copies(Exercice $exercice): Collection
    {
        return Tentative::query()->where('exercice_id', $exercice->id)->with(['eleve', 'inscription.classe', 'auteur'])
            ->orderByRaw('corrigee_le is null desc')->orderByDesc('created_at')->orderByDesc('id')->get();
    }

    /** Une copie de cet exercice, avec ses réponses et ses corrections ; null si elle n'en est pas. */
    public function copie(Exercice $exercice, int $id): ?Tentative
    {
        return Tentative::query()->where('exercice_id', $exercice->id)->with(['eleve', 'inscription.classe', 'auteur', 'reponses', 'corrections.fichiers'])->find($id);
    }

    /**
     * Photo ou PDF rendu pour cet exercice, lu par son essai ; seulement ceux de cet élève s'il est donné
     * (portail). Null si le fichier n'en est pas.
     */
    public function fichierRendu(Exercice $exercice, int $id, ?int $eleveId = null): ?FichierRendu
    {
        return FichierRendu::query()->whereHas('correction.tentative', fn (Builder $t) => $t->where('exercice_id', $exercice->id)
            ->when($eleveId !== null, fn (Builder $q) => $q->where('eleve_id', $eleveId)))->find($id);
    }

    /** Note sur 20, à deux décimales, tronquée (jamais arrondie au-dessus de ce qui est acquis). */
    public static function noteSur20(int|string $points, int|string $total): string
    {
        return bccomp((string) $total, '0', 2) <= 0 ? '0.00' : bcdiv(bcmul((string) $points, '20', 4), (string) $total, 2);
    }

    /**
     * Nombre écrit par un élève ou un enseignant, en décimal exact (10 décimales), ou null : virgule ou
     * point, espaces entre les milliers, signe, fraction « 3/4 ».
     */
    public static function nombre(string $texte): ?string
    {
        $texte = str_replace([' ', "\u{00A0}", "\u{202F}", ','], ['', '', '', '.'], trim($texte));
        $decimal = '[+-]?(?:\d+(?:\.\d*)?|\.\d+)';
        if (preg_match('~^'.$decimal.'$~', $texte) === 1) {
            return bcadd(self::sansPointFinal($texte), '0', 10);
        }
        if (preg_match('~^('.$decimal.')/('.$decimal.')$~', $texte, $parties) === 1 && bccomp(self::sansPointFinal($parties[2]), '0', 10) !== 0) {
            return bcdiv(self::sansPointFinal($parties[1]), self::sansPointFinal($parties[2]), 10);
        }

        return null;
    }

    /** Réponse courte comparable : sans majuscules, accents, espaces en trop ni ponctuation finale. */
    public static function normaliser(string $texte): string
    {
        $texte = mb_strtolower(Str::ascii(str_replace(['’', '‘', 'ʼ'], "'", $texte)));
        $texte = (string) preg_replace('/\s+/', ' ', $texte);

        return trim($texte, " \t\n.,;:!?");
    }

    /**
     * Correction d'un essai, question par question : réponse donnée, points obtenus (null : à corriger
     * par l'enseignant), commentaire et état (juste, partiel, faux, attente). Lot 3 du 23/12/2026 : la
     * grille de correction de la question, chaque critère coché ou non.
     *
     * @return list<array{question: Question, cochees: list<int>, texte: ?string, points: ?string, commentaire: ?string, etat: string, juste: bool, fichiers: Collection<int, FichierRendu>, criteres: list<array{critere: Critere, atteint: bool}>}>
     */
    public function correction(Exercice $exercice, Tentative $tentative): array
    {
        // Les choix aussi : une copie qui a une question à choix les affiche (sans eux, une requête par question).
        $exercice->loadMissing(['questions.criteres', 'questions.choix']);
        $tentative->loadMissing('corrections.criteresAtteints');
        $parQuestion = $tentative->reponses->groupBy('question_id');
        $corrections = $tentative->corrections->keyBy('question_id');

        return $exercice->questions->map(function (Question $question) use ($parQuestion, $corrections) {
            $cochees = $parQuestion->get($question->id, collect())->pluck('choix_id')->map(fn ($id) => (int) $id)->sort()->values()->all();
            $correction = $corrections->get($question->id);
            $points = $correction !== null ? $correction->points : ($cochees === $question->bonnesReponses() ? $question->points : '0.00');
            $etat = match (true) {
                $points === null => 'attente',
                bccomp($points, $question->points, 2) >= 0 => 'juste',
                bccomp($points, '0', 2) > 0 => 'partiel',
                default => 'faux',
            };

            $atteints = $correction !== null ? $correction->criteresAtteints->pluck('id')->all() : [];

            return ['question' => $question, 'cochees' => $cochees, 'texte' => $correction?->texte, 'points' => $points,
                'commentaire' => $correction?->commentaire, 'etat' => $etat, 'juste' => $etat === 'juste',
                'fichiers' => $correction !== null ? $correction->fichiers : new Collection,
                'criteres' => $question->criteres->map(fn (Critere $critere) => ['critere' => $critere, 'atteint' => in_array($critere->id, $atteints, true)])->values()->all()];
        })->values()->all();
    }

    /**
     * Résultats de l'exercice, classe par classe : chaque élève présent, son meilleur essai corrigé, la
     * moyenne de ceux qui ont une note ; et la réussite de chaque question, en part des points obtenus
     * (sur le meilleur essai corrigé de chacun).
     *
     * @return array{classes: list<array{nom: string, eleves: list<array{nom: string, essais: int, note: ?string, attente: bool, le: ?CarbonImmutable}>, faits: int, moyenne: ?string}>, questions: list<array{question: Question, reussite: ?int}>, a_corriger: int}
     */
    public function resultats(Exercice $exercice): array
    {
        $exercice->loadMissing(['classes', 'questions.choix']);
        $tentatives = Tentative::query()->where('exercice_id', $exercice->id)->with('corrections')->get()->groupBy('eleve_id');
        $meilleures = $tentatives->map(fn ($siennes) => $siennes->filter(fn (Tentative $t) => $t->note !== null)
            ->sortByDesc(fn (Tentative $t) => [$t->note, -$t->numero])->first())->filter();
        $classes = [];
        foreach ($exercice->classes->sortBy('nom') as $classe) {
            $inscriptions = Inscription::query()->actives()->where('classe_id', $classe->id)->with('eleve')->get()
                ->sortBy(fn (Inscription $i) => $i->eleve->nom.' '.$i->eleve->prenoms);
            $eleves = [];
            $somme = '0';
            $faits = 0;
            foreach ($inscriptions as $inscription) {
                $meilleure = $meilleures->get($inscription->eleve_id);
                $siennes = $tentatives->get($inscription->eleve_id);
                $eleves[] = ['nom' => $inscription->eleve->nom.' '.$inscription->eleve->prenoms, 'essais' => $siennes?->count() ?? 0,
                    'note' => $meilleure?->note, 'attente' => $siennes?->contains(fn (Tentative $t) => $t->aCorriger()) ?? false,
                    'le' => $meilleure !== null ? $meilleure->created_at : $siennes?->max('created_at')];
                if ($meilleure !== null) {
                    $somme = bcadd($somme, (string) $meilleure->note, 2);
                    $faits++;
                }
            }
            $classes[] = ['nom' => $classe->nom, 'eleves' => $eleves, 'faits' => $faits, 'moyenne' => $faits > 0 ? bcdiv($somme, (string) $faits, 2) : null];
        }
        $questions = $exercice->questions->map(function (Question $question) use ($meilleures) {
            $obtenus = '0';
            $possibles = '0';
            foreach ($meilleures as $tentative) {
                $points = $tentative->corrections->firstWhere('question_id', $question->id)?->points;
                if ($points !== null) {
                    $obtenus = bcadd($obtenus, $points, 2);
                    $possibles = bcadd($possibles, $question->points, 2);
                }
            }

            return ['question' => $question, 'reussite' => bccomp($possibles, '0', 2) === 0 ? null : (int) bcdiv(bcmul($obtenus, '100', 4), $possibles, 0)];
        })->values()->all();

        return ['classes' => $classes, 'questions' => $questions,
            'a_corriger' => $tentatives->flatten()->filter(fn (Tentative $t) => $t->aCorriger())->count()];
    }

    /**
     * Points, total, note, questions justes et date de correction d'un essai, d'après les points de
     * chaque question (null : à corriger par l'enseignant, l'essai n'a pas encore de note).
     *
     * @param  Collection<int, Question>  $questions
     * @param  array<int, ?string>  $obtenus
     * @return array{bonnes: int, points: ?string, points_total: string, note: ?string, corrigee_le: ?CarbonImmutable}
     */
    private function bilan(Collection $questions, array $obtenus): array
    {
        $total = '0';
        $points = '0';
        $bonnes = 0;
        $attente = false;
        foreach ($questions as $question) {
            $total = bcadd($total, $question->points, 2);
            $obtenu = $obtenus[$question->id] ?? null;
            if ($obtenu === null) {
                $attente = true;

                continue;
            }
            $points = bcadd($points, $obtenu, 2);
            $bonnes += bccomp($obtenu, $question->points, 2) >= 0 ? 1 : 0;
        }

        return ['bonnes' => $bonnes, 'points' => $attente ? null : $points, 'points_total' => $total,
            'note' => $attente ? null : self::noteSur20($points, $total), 'corrigee_le' => $attente ? null : CarbonImmutable::now()];
    }

    /**
     * Points donnés par la plateforme ; null pour une rédaction (l'enseignant la corrige). Une réponse
     * courte est juste d'après ses réponses attendues et ses réglages (ReponseCourte), ou si l'enseignant
     * a déjà accepté la même réponse chez un autre élève (« Réponses à valider », lot 2 du 23/12/2026).
     *
     * @param  array{choix: list<int>, texte: ?string}  $saisie
     * @param  list<string>  $accepteesApres  formes comparables des réponses acceptées par l'enseignant
     */
    private function pointsAutomatiques(Question $question, array $saisie, array $accepteesApres = []): ?string
    {
        $juste = match ($question->type) {
            Question::CHOIX => $saisie['choix'] === $question->bonnesReponses(),
            Question::COURTE => ReponseCourte::juste((string) $saisie['texte'], $question)
                || in_array(ReponseCourte::cle((string) $saisie['texte'], (bool) $question->petits_mots_ignores), $accepteesApres, true),
            Question::NOMBRE => $this->nombreJuste((string) $saisie['texte'], $question),
            default => null,
        };

        return $juste === null ? null : ($juste ? $question->points : '0.00');
    }

    /**
     * Réponses courtes que l'enseignant a acceptées après coup : celles d'une copie qu'il a corrigée avec
     * tous les points, sous leur forme comparable.
     *
     * @param  Collection<int, Question>  $questions
     * @return array<int, list<string>> identifiant de question => formes comparables
     */
    private function accepteesParLEnseignant(Collection $questions): array
    {
        $courtes = $questions->where('type', Question::COURTE)->keyBy('id');
        if ($courtes->isEmpty()) {
            return [];
        }
        $acceptees = [];
        Correction::query()->whereIn('question_id', $courtes->keys())->whereNotNull('corrige_par')->whereNotNull('texte')
            ->get(['question_id', 'texte', 'points'])
            ->each(function (Correction $correction) use ($courtes, &$acceptees) {
                $question = $courtes->get($correction->question_id);
                if ($question !== null && $correction->points !== null && bccomp($correction->points, $question->points, 2) >= 0) {
                    $acceptees[$question->id][] = ReponseCourte::cle((string) $correction->texte, (bool) $question->petits_mots_ignores);
                }
            });

        return array_map(fn (array $cles) => array_values(array_unique($cles)), $acceptees);
    }

    /**
     * Recalcule points, note et date de correction d'un essai d'après les points de ses questions (après
     * une validation de réponses regroupées : ReponsesAValider).
     */
    public function recompter(Tentative $tentative): void
    {
        $questions = Question::query()->where('exercice_id', $tentative->exercice_id)->orderBy('ordre')->get();
        $obtenus = Correction::query()->where('tentative_id', $tentative->id)->pluck('points', 'question_id')
            ->map(fn ($points) => $points === null ? null : (string) $points)->all();
        $tentative->update($this->bilan($questions, $obtenus));
    }

    private function nombreJuste(string $texte, Question $question): bool
    {
        $donne = self::nombre($texte);
        if ($donne === null) {
            return false;
        }
        foreach ($question->reponsesAttendues() as $attendue) {
            $valeur = self::nombre($attendue);
            if ($valeur === null) {
                continue;
            }
            $ecart = bcsub($donne, $valeur, 10);
            $ecart = str_starts_with($ecart, '-') ? substr($ecart, 1) : $ecart;
            if (bccomp($ecart, (string) ($question->tolerance ?? '0'), 10) <= 0) {
                return true;
            }
        }

        return false;
    }

    /** Points donnés par l'enseignant à une question : de 0 au barème, deux décimales au plus. */
    private function pointsDonnes(string $saisi, Question $question, int $numero): string
    {
        $texte = str_replace([',', ' '], ['.', ''], $saisi);
        if (preg_match('/^\d{1,3}(\.\d{1,2})?$/', $texte) !== 1 || bccomp($texte, $question->points, 2) > 0) {
            throw new RegleMetierException("Question $numero : donnez de 0 à ".self::points($question->points).' point(s), par exemple 1,5.');
        }

        return bcadd($texte, '0', 2);
    }

    /** « 1.50 » s'écrit « 1,5 » ; « 2.00 », « 2 ». */
    public static function points(?string $valeur): string
    {
        if ($valeur === null) {
            return '';
        }

        return str_replace('.', ',', rtrim(rtrim($valeur, '0'), '.'));
    }

    /**
     * Questions telles qu'elles s'enregistrent, vérifiées.
     *
     * @param  array<int|string, mixed>  $images
     * @param  Collection<int, Question>  $actuelles
     * @return list<array{type: string, enonce: string, explication: ?string, points: string, tolerance: ?string, petits_mots_ignores: bool, faute_acceptee: bool, mots_cles: bool, choix: list<array{libelle: string, correct: bool}>, image: UploadedFile|int|null, criteres: list<array{id: ?int, libelle: string, points: string, mots: ?string}>}>
     */
    private function questions(mixed $saisies, array $images, Collection $actuelles): array
    {
        $saisies = array_values(is_array($saisies) ? $saisies : []);
        if (count($saisies) > self::QUESTIONS_MAXIMUM) {
            throw new RegleMetierException('30 questions au plus par exercice : faites-en un second.');
        }
        $questions = [];
        foreach ($saisies as $rang => $saisie) {
            $saisie = is_array($saisie) ? $saisie : [];
            $numero = $rang + 1;
            $type = (string) ($saisie['type'] ?? Question::CHOIX);
            if (! array_key_exists($type, Question::TYPES)) {
                throw new RegleMetierException("Question $numero : choisissez son type.");
            }
            $enonce = trim((string) ($saisie['enonce'] ?? ''));
            if ($enonce === '' || mb_strlen($enonce) > 2000) {
                throw new RegleMetierException("Question $numero : écrivez la question (2 000 caractères au plus).");
            }
            $explication = trim((string) ($saisie['explication'] ?? '')) ?: null;
            if ($explication !== null && mb_strlen($explication) > 2000) {
                throw new RegleMetierException("Question $numero : ".($type === Question::REDACTION ? 'le corrigé est trop long' : 'l’explication est trop longue').' (2 000 caractères au plus).');
            }
            $tolerance = null;
            // Réglages d'une réponse courte (lot 2 du 23/12/2026) ; sans objet pour les autres types.
            $reglages = ['petits_mots_ignores' => false, 'faute_acceptee' => false, 'mots_cles' => false];
            if ($type === Question::COURTE) {
                $reglages = ['petits_mots_ignores' => filter_var($saisie['petits_mots'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    'faute_acceptee' => filter_var($saisie['faute'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    'mots_cles' => filter_var($saisie['mots_cles'] ?? false, FILTER_VALIDATE_BOOLEAN)];
            }
            $choix = match ($type) {
                Question::CHOIX => $this->choixProposes($saisie['choix'] ?? null, $numero),
                Question::COURTE => $this->reponsesAcceptees($saisie['acceptees'] ?? null, $numero, $reglages['mots_cles']),
                Question::NOMBRE => $this->valeurAttendue($saisie['valeur'] ?? null, $numero),
                default => [],
            };
            if ($type === Question::NOMBRE) {
                $tolerance = $this->tolerance($saisie['tolerance'] ?? null, $numero);
            }
            // Grille de correction d'une rédaction ou d'une copie : le barème est alors la somme des critères.
            $criteres = in_array($type, [Question::REDACTION, Question::COPIE], true) ? $this->grille($saisie['criteres'] ?? null, $numero) : [];
            $points = $criteres === [] ? $this->bareme($saisie['points'] ?? null, $numero)
                : array_reduce($criteres, fn (string $somme, array $critere) => bcadd($somme, $critere['points'], 2), '0');
            if (bccomp($points, self::POINTS_MAXIMUM, 2) > 0) {
                throw new RegleMetierException("Question $numero : la grille fait plus de 100 points ; réduisez les points des critères.");
            }
            $image = $images[$rang] ?? null;
            if (! $image instanceof UploadedFile) {
                $garde = (int) ($saisie['image_de'] ?? 0);
                $image = $garde > 0 && $actuelles->contains(fn (Question $q) => $q->id === $garde && $q->image_chemin !== null) ? $garde : null;
            }
            $questions[] = ['type' => $type, 'enonce' => $enonce, 'explication' => $explication, 'points' => $points,
                'tolerance' => $tolerance] + $reglages + ['choix' => $choix, 'image' => $image, 'criteres' => $criteres];
        }
        if ($questions === []) {
            throw new RegleMetierException('Ajoutez au moins une question.');
        }

        return $questions;
    }

    /** @return list<array{libelle: string, correct: bool}> */
    private function choixProposes(mixed $saisis, int $numero): array
    {
        $choix = [];
        foreach (array_values(is_array($saisis) ? $saisis : []) as $propose) {
            $libelle = trim((string) ($propose['libelle'] ?? ''));
            if ($libelle === '') {
                continue; // ligne laissée vide
            }
            if (mb_strlen($libelle) > 255) {
                throw new RegleMetierException("Question $numero : une réponse proposée est trop longue (255 caractères au plus).");
            }
            $choix[] = ['libelle' => $libelle, 'correct' => filter_var($propose['correct'] ?? false, FILTER_VALIDATE_BOOLEAN)];
        }
        if (count($choix) < self::CHOIX_MINIMUM || count($choix) > self::CHOIX_MAXIMUM) {
            throw new RegleMetierException("Question $numero : proposez de 2 à 6 réponses.");
        }
        if (! in_array(true, array_column($choix, 'correct'), true)) {
            throw new RegleMetierException("Question $numero : cochez la ou les bonnes réponses.");
        }
        if (! in_array(false, array_column($choix, 'correct'), true)) {
            throw new RegleMetierException("Question $numero : toutes les réponses sont cochées justes ; laissez au moins une réponse fausse.");
        }

        return $choix;
    }

    /** @return list<array{libelle: string, correct: bool}> */
    private function reponsesAcceptees(mixed $saisies, int $numero, bool $motsCles = false): array
    {
        $acceptees = [];
        foreach (array_values(is_array($saisies) ? $saisies : []) as $saisie) {
            $libelle = trim((string) (is_array($saisie) ? ($saisie['libelle'] ?? '') : $saisie));
            if ($libelle === '') {
                continue;
            }
            if (mb_strlen($libelle) > 255) {
                throw new RegleMetierException("Question $numero : ".($motsCles ? 'un mot-clé est trop long' : 'une réponse acceptée est trop longue').' (255 caractères au plus).');
            }
            $acceptees[self::normaliser($libelle)] ??= ['libelle' => $libelle, 'correct' => true];
        }
        if ($acceptees === [] || count($acceptees) > self::ACCEPTEES_MAXIMUM) {
            throw new RegleMetierException($motsCles
                ? "Question $numero : écrivez de 1 à ".self::ACCEPTEES_MAXIMUM.' mots-clés que la réponse doit contenir.'
                : "Question $numero : écrivez la réponse attendue (et, si vous voulez, jusqu’à 5 autres façons de l’écrire).");
        }

        return array_values($acceptees);
    }

    /** @return list<array{libelle: string, correct: bool}> */
    private function valeurAttendue(mixed $saisie, int $numero): array
    {
        $valeur = trim((string) $saisie);
        if ($valeur === '' || mb_strlen($valeur) > 50 || self::nombre($valeur) === null) {
            throw new RegleMetierException("Question $numero : écrivez le résultat attendu, un nombre (par exemple 12,5 ou -3 ou 3/4).");
        }

        return [['libelle' => $valeur, 'correct' => true]];
    }

    private function tolerance(mixed $saisie, int $numero): ?string
    {
        $texte = trim((string) $saisie);
        if ($texte === '') {
            return null;
        }
        $valeur = self::nombre($texte);
        if ($valeur === null || bccomp($valeur, '0', 10) < 0 || bccomp($valeur, '99999999', 10) > 0) {
            throw new RegleMetierException("Question $numero : l’écart accepté est un nombre positif (par exemple 0,01), ou rien pour la valeur exacte.");
        }

        return bccomp($valeur, '0', 4) === 0 ? null : bcadd($valeur, '0', 4);
    }

    /** Barème d'une question : 1 point si rien n'est donné. */
    private function bareme(mixed $saisie, int $numero): string
    {
        $texte = str_replace([',', ' '], ['.', ''], trim((string) $saisie));
        if ($texte === '') {
            return '1.00';
        }
        if (preg_match('/^\d{1,3}(\.\d{1,2})?$/', $texte) !== 1 || bccomp($texte, '0', 2) <= 0 || bccomp($texte, self::POINTS_MAXIMUM, 2) > 0) {
            throw new RegleMetierException("Question $numero : le barème est un nombre de points, plus de 0 et 100 au plus (par exemple 2 ou 1,5).");
        }

        return bcadd($texte, '0', 2);
    }

    /**
     * Grille de correction d'une rédaction ou d'une copie (lot 3 du 23/12/2026) : des critères notés, chacun
     * avec ses mots à repérer (facultatifs). Une ligne laissée vide ne compte pas. L'identifiant d'un critère
     * déjà enregistré le garde (et ses cases cochées) ; il est revérifié à l'enregistrement.
     *
     * @return list<array{id: ?int, libelle: string, points: string, mots: ?string}>
     */
    private function grille(mixed $saisies, int $numero): array
    {
        $criteres = [];
        foreach (array_values(is_array($saisies) ? $saisies : []) as $saisie) {
            $saisie = is_array($saisie) ? $saisie : [];
            $libelle = trim((string) ($saisie['libelle'] ?? ''));
            $points = str_replace([',', ' '], ['.', ''], trim((string) ($saisie['points'] ?? '')));
            $mots = $this->motsAReperer($saisie['mots'] ?? '', $numero);
            if ($libelle === '' && $points === '' && $mots === null) {
                continue;
            }
            if ($libelle === '' || mb_strlen($libelle) > 160) {
                throw new RegleMetierException("Question $numero : nommez chaque critère de la grille, par exemple « Idée principale » (160 caractères au plus).");
            }
            if (preg_match('/^\d{1,3}(\.\d{1,2})?$/', $points) !== 1 || bccomp($points, '0', 2) <= 0 || bccomp($points, self::POINTS_MAXIMUM, 2) > 0) {
                throw new RegleMetierException("Question $numero : donnez les points du critère « $libelle », plus de 0 (par exemple 2 ou 0,5).");
            }
            $criteres[] = ['id' => (int) ($saisie['id'] ?? 0) ?: null, 'libelle' => $libelle, 'points' => bcadd($points, '0', 2), 'mots' => $mots];
        }
        if (count($criteres) > self::CRITERES_MAXIMUM) {
            throw new RegleMetierException("Question $numero : la grille a ".self::CRITERES_MAXIMUM.' critères au plus.');
        }

        return $criteres;
    }

    /** Mots à repérer d'un critère, séparés par des virgules, sans doublon ; null si aucun. */
    private function motsAReperer(mixed $saisie, int $numero): ?string
    {
        $mots = [];
        foreach (explode(',', (string) $saisie) as $mot) {
            $mot = trim((string) preg_replace('/\s+/u', ' ', $mot));
            if ($mot === '') {
                continue;
            }
            if (mb_strlen($mot) > 60) {
                throw new RegleMetierException("Question $numero : un mot à repérer tient en 60 caractères ; séparez les mots par des virgules.");
            }
            $mots[self::normaliser($mot)] ??= $mot;
        }
        if (count($mots) > self::MOTS_MAXIMUM) {
            throw new RegleMetierException("Question $numero : ".self::MOTS_MAXIMUM.' mots à repérer au plus par critère.');
        }
        $texte = implode(', ', $mots);
        if (mb_strlen($texte) > 300) {
            throw new RegleMetierException("Question $numero : les mots à repérer d’un critère tiennent en 300 caractères.");
        }

        return $texte === '' ? null : $texte;
    }

    /**
     * Enregistre la grille d'une question dans l'ordre donné. Un critère reconnu à son identifiant (de cette
     * question) est mis à jour et garde ses cases cochées dans les copies déjà corrigées ; un critère
     * retiré les perd (les points donnés restent).
     *
     * @param  list<array{id: ?int, libelle: string, points: string, mots: ?string}>  $criteres
     */
    private function synchroniserGrille(Question $question, array $criteres): void
    {
        $actuels = $question->criteres()->get()->keyBy('id');
        $gardes = [];
        foreach ($criteres as $rang => $critere) {
            $valeurs = ['ordre' => $rang + 1, 'libelle' => $critere['libelle'], 'points' => $critere['points'], 'mots' => $critere['mots']];
            $existant = $critere['id'] !== null && ! in_array($critere['id'], $gardes, true) ? $actuels->get($critere['id']) : null;
            if ($existant !== null) {
                $existant->update($valeurs);
                $gardes[] = $existant->id;
            } else {
                $question->criteres()->create($valeurs);
            }
        }
        $retires = $actuels->keys()->diff($gardes);
        if ($retires->isNotEmpty()) {
            Critere::query()->whereIn('id', $retires->all())->delete();
        }
    }

    /**
     * Ce qui fixe la note d'une question (tout sauf l'explication et la grille de correction), pour comparer deux versions.
     *
     * @param  list<array{type: string, enonce: string, explication: ?string, points: string, tolerance: ?string, petits_mots_ignores: bool, faute_acceptee: bool, mots_cles: bool, choix: list<array{libelle: string, correct: bool}>, image: UploadedFile|int|null, criteres: list<array{id: ?int, libelle: string, points: string, mots: ?string}>}>  $questions
     * @return list<array<string, mixed>>
     */
    private function empreinte(array $questions): array
    {
        return array_map(fn (array $q) => ['explication' => null, 'criteres' => null, 'image' => $q['image'] instanceof UploadedFile ? 'nouvelle' : $q['image']] + $q, $questions);
    }

    /**
     * @param  Collection<int, Question>  $actuelles
     * @return list<array{type: string, enonce: string, explication: ?string, points: string, tolerance: ?string, petits_mots_ignores: bool, faute_acceptee: bool, mots_cles: bool, choix: list<array{libelle: string, correct: bool}>, image: int|null, criteres: list<array{id: ?int, libelle: string, points: string, mots: ?string}>}>
     */
    private function questionsActuelles(Collection $actuelles): array
    {
        return $actuelles->map(fn (Question $q) => [
            'type' => $q->type, 'enonce' => $q->enonce, 'explication' => $q->explication, 'points' => $q->points, 'tolerance' => $q->tolerance,
            'petits_mots_ignores' => (bool) $q->petits_mots_ignores, 'faute_acceptee' => (bool) $q->faute_acceptee, 'mots_cles' => (bool) $q->mots_cles,
            'choix' => $q->choix->map(fn ($c) => ['libelle' => $c->libelle, 'correct' => (bool) $c->correct])->values()->all(),
            'image' => $q->image_chemin !== null ? $q->id : null, 'criteres' => [],
        ])->values()->all();
    }

    /**
     * Remplace les questions (aucun essai encore : rien ne pointe vers elles). Renvoie les images des
     * anciennes questions qui ne servent plus, à effacer après l'enregistrement.
     *
     * @param  list<array{type: string, enonce: string, explication: ?string, points: string, tolerance: ?string, petits_mots_ignores: bool, faute_acceptee: bool, mots_cles: bool, choix: list<array{libelle: string, correct: bool}>, image: UploadedFile|int|null, criteres: list<array{id: ?int, libelle: string, points: string, mots: ?string}>}>  $questions
     * @param  array<int, array{fichier_chemin: string, fichier_nom: string, fichier_taille: int, fichier_type: string}>  $stockees
     * @param  Collection<int, Question>  $actuelles
     * @return list<string>
     */
    private function remplacerQuestions(Exercice $exercice, array $questions, array $stockees, Collection $actuelles): array
    {
        $anciennes = $actuelles->keyBy('id');
        DB::table('elearning_choix')->whereIn('question_id', $anciennes->keys())->delete();
        Critere::query()->whereIn('question_id', $anciennes->keys())->delete();
        Question::query()->whereIn('id', $anciennes->keys())->delete();
        $gardees = [];
        foreach ($questions as $rang => $donnees) {
            $image = ['image_chemin' => null, 'image_nom' => null, 'image_taille' => null, 'image_type' => null];
            if (isset($stockees[$rang])) {
                $image = ['image_chemin' => $stockees[$rang]['fichier_chemin'], 'image_nom' => $stockees[$rang]['fichier_nom'],
                    'image_taille' => $stockees[$rang]['fichier_taille'], 'image_type' => $stockees[$rang]['fichier_type']];
            } elseif (is_int($donnees['image']) && ($source = $anciennes->get($donnees['image'])) !== null) {
                $image = $source->only(['image_chemin', 'image_nom', 'image_taille', 'image_type']);
                $gardees[] = $source->image_chemin;
            }
            $question = Question::query()->create(['exercice_id' => $exercice->id, 'ordre' => $rang + 1, 'type' => $donnees['type'], 'points' => $donnees['points'],
                'tolerance' => $donnees['tolerance'], 'petits_mots_ignores' => $donnees['petits_mots_ignores'], 'faute_acceptee' => $donnees['faute_acceptee'],
                'mots_cles' => $donnees['mots_cles'], 'enonce' => $donnees['enonce'], 'explication' => $donnees['explication']] + $image);
            foreach ($donnees['choix'] as $ordre => $choix) {
                $question->choix()->create(['ordre' => $ordre + 1, 'libelle' => $choix['libelle'], 'correct' => $choix['correct']]);
            }
            $this->synchroniserGrille($question, $donnees['criteres']);
        }

        return $anciennes->pluck('image_chemin')->filter()->diff($gardees)->values()->all();
    }

    /**
     * Essais, ouverture, durée et date limite selon la nature : un exercice garde ses 1 à 3 essais et sa
     * date limite facultative ; une interrogation a un jour, une heure et une durée (sa fin devient la
     * date limite) ; un devoir, une date limite. Une seule copie pour une interrogation ou un devoir.
     *
     * @param  array<string, mixed>  $donnees
     * @return array{0: int, 1: ?CarbonImmutable, 2: ?int, 3: ?CarbonImmutable}
     */
    private function calendrier(string $nature, array $donnees): array
    {
        if ($nature === Exercice::INTERROGATION) {
            $texte = trim((string) ($donnees['ouvre_le'] ?? ''));
            try {
                $ouvre = $texte === '' ? null : CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $texte);
            } catch (Throwable) {
                $ouvre = null;
            }
            if (! $ouvre instanceof CarbonImmutable) {
                throw new RegleMetierException('Indiquez le jour et l’heure de l’interrogation.');
            }
            $duree = (int) ($donnees['duree'] ?? 0);
            if ($duree < Exercice::DUREE_MINIMUM || $duree > Exercice::DUREE_MAXIMUM) {
                throw new RegleMetierException('Donnez la durée de l’interrogation, de '.Exercice::DUREE_MINIMUM.' à '.Exercice::DUREE_MAXIMUM.' minutes.');
            }

            return [1, $ouvre, $duree, $ouvre->addMinutes($duree)];
        }
        $limite = $this->dateLimite($donnees['date_limite'] ?? null);
        if ($nature === Exercice::DEVOIR) {
            return [1, null, null, $limite ?? throw new RegleMetierException('Indiquez la date limite du devoir.')];
        }
        $essais = (int) ($donnees['essais'] ?? 1);
        if ($essais < 1 || $essais > self::ESSAIS_MAXIMUM) {
            throw new RegleMetierException('Choisissez 1, 2 ou 3 essais.');
        }

        return [$essais, null, null, $limite];
    }

    /** « 2027-01-20 » (fin de journée) ou « 2027-01-20T18:00 » ; null si vide. */
    private function dateLimite(mixed $valeur): ?CarbonImmutable
    {
        $texte = trim((string) $valeur);
        if ($texte === '') {
            return null;
        }
        try {
            $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $texte) === 1
                ? CarbonImmutable::createFromFormat('!Y-m-d', $texte)?->endOfDay()->startOfMinute()
                : CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $texte);
        } catch (Throwable) {
            $date = null;
        }
        if (! $date instanceof CarbonImmutable) {
            throw new RegleMetierException('Date limite incorrecte.');
        }

        return $date;
    }

    /**
     * Meilleure note parmi les essais corrigés ; null si aucun n'a encore de note.
     *
     * @param  Liste<int, Tentative>  $tentatives
     */
    private function meilleureNote(Liste $tentatives): ?string
    {
        $notes = $tentatives->filter(fn (Tentative $t) => $t->note !== null);

        return $notes->isEmpty() ? null : (string) $notes->max(fn (Tentative $t) => $t->note);
    }

    private static function sansPointFinal(string $nombre): string
    {
        $nombre = str_ends_with($nombre, '.') ? substr($nombre, 0, -1) : $nombre;

        return str_starts_with($nombre, '.') || str_starts_with($nombre, '-.') || str_starts_with($nombre, '+.')
            ? (string) preg_replace('/^([+-]?)\./', '${1}0.', $nombre) : $nombre;
    }

    /** @return Builder<Exercice> */
    private function deLaClasse(Inscription $inscription): Builder
    {
        return Exercice::query()->enLigne()->where('entite_id', $inscription->entite_id)->where('annee_scolaire_id', $inscription->annee_scolaire_id)
            ->whereHas('classes', fn (Builder $c) => $c->where('classes.id', $inscription->classe_id));
    }

    private function exigerModification(User $auteur, Exercice $exercice): void
    {
        if (! $this->cours->peutModifier($auteur, $exercice)) {
            throw new RegleMetierException('Vous modifiez seulement vos exercices, ou ceux de vos classes et de vos matières.');
        }
    }
}
