<?php

namespace App\Domaine\Evaluations\Services;

use App\Domaine\Communication\Notifications\NotificationInterne;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\MouvementClasse;
use App\Domaine\Evaluations\Enums\EtatEvaluation;
use App\Domaine\Evaluations\Modeles\Evaluation;
use App\Domaine\Evaluations\Modeles\TypeEvaluation;
use App\Domaine\Pedagogie\Enums\NatureMatiere;
use App\Domaine\Pedagogie\Modeles\Affectation;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Programme;
use App\Domaine\Pedagogie\Modeles\Serie;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Periode;
use App\Domaine\Socle\Services\JournalAudit;
use App\Domaine\Socle\Support\Nombre;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Évaluations (EVA-02) : créées par l'enseignant pour ses affectations (RG-EVA-02),
 * ou par le censeur en composition commune à un niveau ; la période se déduit de la date.
 * Le super administrateur agit comme l'enseignant de toute classe (décision du client, 01/12/2026).
 */
final class Evaluations
{
    public function __construct(
        private readonly Verrouillages $verrouillages,
        private readonly Comptes $comptes,
        private readonly JournalAudit $journal,
    ) {}

    /** La période de l'entité qui contient cette date. */
    public function periodeDe(CarbonImmutable $date, Classe $classe): Periode
    {
        return Periode::query()->where('annee_scolaire_id', $classe->annee_scolaire_id)
            ->where('date_debut', '<=', $date->toDateString())->where('date_fin', '>=', $date->toDateString())
            ->first()
            ?? throw new RegleMetierException('Le '.$date->format('d/m/Y').' ne tombe dans aucune période de l’année : vérifiez la date, ou les périodes dans Paramètres › Années scolaires.');
    }

    /**
     * Affectations de l'enseignant pour l'année : ses classes et ses matières.
     *
     * @return Collection<int, Affectation>
     */
    public function affectationsDe(User $utilisateur, AnneeScolaire $annee): Collection
    {
        if ($utilisateur->personnel_id === null) {
            return new Collection;
        }

        return Affectation::query()->with(['classe.niveau', 'classe.serie', 'matiere'])
            ->where('annee_scolaire_id', $annee->id)->where('personnel_id', $utilisateur->personnel_id)
            ->enCoursOuAVenir(CarbonImmutable::today()->min($annee->date_fin))
            ->get()->sortBy(fn (Affectation $a) => [$a->classe->niveau->ordre, $a->classe->nom, $a->matiere->libelle])->values();
    }

    /** L'affectation (classe, matière) qui couvre cette date : son enseignant note l'évaluation. */
    public function affectation(Classe $classe, int $matiereId, CarbonImmutable $date): ?Affectation
    {
        return Affectation::query()->with('personnel')
            ->where('classe_id', $classe->id)->where('matiere_id', $matiereId)
            ->where('date_debut', '<=', $date->toDateString())
            ->where(fn ($q) => $q->whereNull('date_fin')->orWhere('date_fin', '>=', $date->toDateString()))
            ->orderByDesc('est_remplacement')->orderByDesc('date_debut')
            ->first();
    }

    /**
     * Les affectations qui couvrent cette date pour plusieurs classes, en une requête : même règle
     * qu'affectation() (le remplacement d'abord, puis la plus récente), par « classe|matière ».
     *
     * @param  list<int>  $classeIds
     * @return array<string, Affectation>
     */
    public function affectationsALaDate(array $classeIds, CarbonImmutable $date): array
    {
        $retenues = [];
        Affectation::query()->with('personnel')
            ->whereIn('classe_id', $classeIds)
            ->where('date_debut', '<=', $date->toDateString())
            ->where(fn ($q) => $q->whereNull('date_fin')->orWhere('date_fin', '>=', $date->toDateString()))
            ->orderByDesc('est_remplacement')->orderByDesc('date_debut')
            ->get()
            ->each(function (Affectation $a) use (&$retenues) {
                $retenues[$a->classe_id.'|'.$a->matiere_id] ??= $a;
            });

        return $retenues;
    }

    /** RG-EVA-02 : l'enseignant affecté à la classe et à la matière à cette date. */
    public function enseigne(User $utilisateur, Classe $classe, int $matiereId, CarbonImmutable $date): bool
    {
        return $utilisateur->personnel_id !== null && Affectation::query()
            ->where('classe_id', $classe->id)->where('matiere_id', $matiereId)->where('personnel_id', $utilisateur->personnel_id)
            ->where('date_debut', '<=', $date->toDateString())
            ->where(fn ($q) => $q->whereNull('date_fin')->orWhere('date_fin', '>=', $date->toDateString()))
            ->exists();
    }

    /**
     * Note sans motif, comme l'enseignant : l'enseignant affecté (RG-EVA-02), ou le
     * super administrateur, qui peut tout faire (décision du client, 01/12/2026). Chaque
     * note garde son auteur et ses modifications sont au journal.
     */
    public function noteCommeEnseignant(User $utilisateur, Classe $classe, int $matiereId, CarbonImmutable $date): bool
    {
        return $this->enseigne($utilisateur, $classe, $matiereId, $date) || $this->comptes->estSuperAdministrateur($utilisateur);
    }

    /** L'enseignant a eu cette matière dans cette classe à un moment de la période. */
    public function affecteSurPeriode(User $utilisateur, Classe $classe, int $matiereId, Periode $periode): bool
    {
        return $utilisateur->personnel_id !== null && Affectation::query()
            ->where('classe_id', $classe->id)->where('matiere_id', $matiereId)->where('personnel_id', $utilisateur->personnel_id)
            ->where('date_debut', '<=', $periode->date_fin->toDateString())
            ->where(fn ($q) => $q->whereNull('date_fin')->orWhere('date_fin', '>=', $periode->date_debut->toDateString()))
            ->exists();
    }

    /**
     * Cours de l'enseignant (ses affectations), sous la forme utilisée par l'écran « Notes ».
     *
     * @return list<array{cle: string, classe: Classe, matiere: Matiere, enseignant: ?string}>
     */
    public function coursEnseignes(User $utilisateur, AnneeScolaire $annee): array
    {
        return $this->affectationsDe($utilisateur, $annee)
            ->unique(fn (Affectation $a) => $a->classe_id.'-'.$a->matiere_id)
            ->map(fn (Affectation $a) => ['cle' => $a->classe_id.'-'.$a->matiere_id, 'classe' => $a->classe, 'matiere' => $a->matiere, 'enseignant' => null])
            ->values()->all();
    }

    /**
     * Toutes les matières au programme d'une classe, avec l'enseignant affecté ce jour-là
     * (écran « Notes » du super administrateur).
     *
     * @return list<array{cle: string, classe: Classe, matiere: Matiere, enseignant: ?string}>
     */
    public function coursDeLaClasse(Classe $classe, CarbonImmutable $jour): array
    {
        $enseignants = Affectation::query()->with('personnel')->where('classe_id', $classe->id)
            ->where('date_debut', '<=', $jour->toDateString())
            ->where(fn ($q) => $q->whereNull('date_fin')->orWhere('date_fin', '>=', $jour->toDateString()))
            ->orderByDesc('est_remplacement')->orderByDesc('date_debut')
            ->get()->unique('matiere_id')->keyBy('matiere_id');

        $auProgramme = Programme::query()->where('annee_scolaire_id', $classe->annee_scolaire_id)
            ->where('niveau_id', $classe->niveau_id)->where('serie_cle', $classe->serie_id ?? 0)->pluck('matiere_id');

        return Matiere::query()->whereIn('id', $auProgramme)->where('nature', '!=', NatureMatiere::Conduite->value)->ordreBulletin()->orderBy('libelle')->get()
            ->map(fn (Matiere $matiere) => [
                'cle' => $classe->id.'-'.$matiere->id, 'classe' => $classe, 'matiere' => $matiere,
                'enseignant' => $enseignants->get($matiere->id)?->personnel?->nomComplet(),
            ])
            ->values()->all();
    }

    /** @param  array{classe_id?: mixed, matiere_id?: mixed, type_evaluation_id?: mixed, date_evaluation?: mixed, bareme?: mixed, titre?: mixed, coefficient?: mixed}  $donnees */
    public function creer(array $donnees, User $auteur): Evaluation
    {
        $classe = Classe::query()->with(['anneeScolaire', 'niveau', 'serie'])->find((int) ($donnees['classe_id'] ?? 0))
            ?? throw new RegleMetierException('Choisissez la classe.');
        $matiere = Matiere::query()->find((int) ($donnees['matiere_id'] ?? 0)) ?? throw new RegleMetierException('Choisissez la matière.');
        $type = TypeEvaluation::query()->where('actif', true)->find((int) ($donnees['type_evaluation_id'] ?? 0)) ?? throw new RegleMetierException('Choisissez le type d’évaluation.');
        $date = $this->date($donnees['date_evaluation'] ?? null);
        if ($matiere->nature === NatureMatiere::Conduite) {
            throw new RegleMetierException('La conduite ne s’évalue pas : sa note est saisie par le conseil de classe.');
        }
        $periode = $this->controler($classe, $matiere, $date);

        if ($this->enseigne($auteur, $classe, $matiere->id, $date)) {
            $personnelId = (int) $auteur->personnel_id;
        } elseif ($auteur->can('notes.corriger')) {
            $personnelId = $this->affectation($classe, $matiere->id, $date)->personnel_id
                ?? throw new RegleMetierException("Aucun enseignant n’est affecté en {$matiere->libelle} dans la {$classe->nom} : faites d’abord l’affectation (page « Affectations »).");
        } else {
            throw new RegleMetierException("Vous n’enseignez pas {$matiere->libelle} dans la {$classe->nom} à cette date : seules vos affectations peuvent être évaluées (RG-EVA-02).");
        }

        return Evaluation::query()->create([
            'entite_id' => $classe->entite_id, 'periode_id' => $periode->id, 'classe_id' => $classe->id, 'matiere_id' => $matiere->id,
            'type_evaluation_id' => $type->id, 'personnel_id' => $personnelId, 'titre' => $this->titre($donnees['titre'] ?? null),
            'date_evaluation' => $date->toDateString(), 'bareme' => $this->bareme($donnees['bareme'] ?? '20'),
            'coefficient' => $this->coefficient($donnees['coefficient'] ?? '1'), 'etat' => EtatEvaluation::EnSaisie, 'creee_par' => $auteur->id,
        ]);
    }

    /**
     * Composition commune à toutes les classes d'un niveau (EVA-02), créée par le censeur.
     * Une classe sans enseignant affecté est signalée, pas évaluée.
     *
     * @return array{creees: list<Evaluation>, sans_enseignant: list<string>}
     */
    public function creerCompositionCommune(AnneeScolaire $annee, Niveau $niveau, ?Serie $serie, Matiere $matiere, mixed $date, mixed $bareme, mixed $titre, User $auteur): array
    {
        if (! $auteur->can('notes.corriger')) {
            throw new RegleMetierException('Seul le censeur crée une composition commune à un niveau.');
        }
        $date = $this->date($date);
        $type = TypeEvaluation::query()->where('code', 'COMP')->first() ?? throw new RegleMetierException('Le type « Composition » est introuvable : rétablissez-le dans Paramètres › Évaluations.');
        $classes = Classe::query()->with(['anneeScolaire', 'niveau', 'serie'])->where('annee_scolaire_id', $annee->id)
            ->where('niveau_id', $niveau->id)->when($serie, fn ($q) => $q->where('serie_id', $serie->id))->where('archivee', false)
            ->orderBy('nom')->get();
        if ($classes->isEmpty()) {
            throw new RegleMetierException("Aucune classe de {$niveau->libelle}".($serie ? ' '.$serie->code : '').' cette année.');
        }

        return DB::transaction(function () use ($classes, $matiere, $date, $type, $bareme, $titre, $auteur) {
            $reference = (string) Str::ulid();
            $resultat = ['creees' => [], 'sans_enseignant' => []];
            foreach ($classes as $classe) {
                try {
                    $periode = $this->controler($classe, $matiere, $date);
                } catch (RegleMetierException $erreur) {
                    $resultat['sans_enseignant'][] = $classe->nom.' : '.$erreur->getMessage();

                    continue;
                }
                $affectation = $this->affectation($classe, $matiere->id, $date);
                if ($affectation === null) {
                    $resultat['sans_enseignant'][] = $classe->nom;

                    continue;
                }
                $resultat['creees'][] = Evaluation::query()->create([
                    'entite_id' => $classe->entite_id, 'periode_id' => $periode->id, 'classe_id' => $classe->id, 'matiere_id' => $matiere->id,
                    'type_evaluation_id' => $type->id, 'personnel_id' => $affectation->personnel_id, 'titre' => $this->titre($titre),
                    'date_evaluation' => $date->toDateString(), 'bareme' => $this->bareme($bareme), 'coefficient' => '1',
                    'etat' => EtatEvaluation::EnSaisie, 'composition_ref' => $reference, 'creee_par' => $auteur->id,
                ]);
            }
            if ($resultat['creees'] === []) {
                throw new RegleMetierException('Aucune composition créée : '.implode(' ; ', $resultat['sans_enseignant']).'.');
            }

            return $resultat;
        });
    }

    /** Erreur de barème découverte après coup : les notes brutes sont gardées, le barème corrigé. */
    public function changerBareme(Evaluation $evaluation, mixed $nouveau, User $auteur): void
    {
        $this->exigerDroit($evaluation, $auteur);
        $bareme = $this->bareme($nouveau);
        $plusHaute = (string) ($evaluation->notes()->max('valeur') ?? '0');
        if (bccomp($plusHaute, $bareme, 2) > 0) {
            throw new RegleMetierException('La note la plus haute ('.Nombre::decimal($plusHaute).') dépasse ce barème ('.Nombre::decimal($bareme).') : corrigez d’abord les notes.');
        }
        $evaluation->update(['bareme' => $bareme]);
    }

    /** « Terminer » (P-ENS-1) : la saisie est finie ; elle reste modifiable jusqu'au dépôt ou au verrouillage, avec trace. */
    public function terminer(Evaluation $evaluation, User $auteur): void
    {
        $this->exigerDroit($evaluation, $auteur);
        if ($evaluation->etat !== EtatEvaluation::Terminee) {
            $evaluation->update(['etat' => EtatEvaluation::Terminee, 'terminee_le' => now()]);
        }
    }

    /** UX-07 : « Annuler » juste après « Terminer » : la saisie redevient en cours. */
    public function reprendre(Evaluation $evaluation, User $auteur): void
    {
        $this->exigerDroit($evaluation, $auteur);
        $evaluation->update(['etat' => EtatEvaluation::EnSaisie, 'terminee_le' => null]);
    }

    /**
     * « Déposer les notes » (décision du client, 28/12/2026) : l'enseignant remet ses notes, il ne peut
     * plus les modifier. Les familles les voient comme après « Terminer ».
     */
    public function deposer(Evaluation $evaluation, User $auteur): void
    {
        $this->exigerDroit($evaluation, $auteur);
        if (! $evaluation->notes()->exists()) {
            throw new RegleMetierException('Aucune note n’est saisie : saisissez les notes avant de les déposer.');
        }
        DB::transaction(function () use ($evaluation, $auteur) {
            $evaluation->update(['etat' => EtatEvaluation::Deposee, 'terminee_le' => now()]);
            $this->journal->noter($evaluation, 'depot_notes', null, ['par' => $auteur->id]);
        });
    }

    /** Rouvrir des notes déposées : le censeur seul, avec un motif ; l'enseignant est prévenu dans sa cloche. */
    public function rouvrir(Evaluation $evaluation, string $motif, User $auteur): void
    {
        if (! $auteur->can('notes.corriger')) {
            throw new RegleMetierException('Seul le censeur rouvre des notes déposées : adressez-lui votre demande.');
        }
        $evaluation->loadMissing(['periode', 'classe', 'matiere']);
        $this->verrouillages->exigerOuverte($evaluation->periode, $evaluation->classe);
        if ($evaluation->etat !== EtatEvaluation::Deposee) {
            throw new RegleMetierException('Ces notes ne sont pas déposées : l’enseignant peut déjà les modifier.');
        }
        if (mb_strlen(trim($motif)) < 3) {
            throw new RegleMetierException('Indiquez le motif de la réouverture : il est inscrit au journal.');
        }
        DB::transaction(function () use ($evaluation, $motif, $auteur) {
            $evaluation->update(['etat' => EtatEvaluation::Terminee]);
            $this->journal->noter($evaluation, 'reouverture_notes', trim($motif), ['par' => $auteur->id]);
        });
        User::query()->where('personnel_id', $evaluation->personnel_id)->where('actif', true)->whereKeyNot($auteur->id)->first()?->notify(new NotificationInterne(
            'Notes rouvertes : '.$evaluation->matiere->libelle.' en '.$evaluation->classe->nom,
            'Vous pouvez corriger les notes du '.$evaluation->date_evaluation->format('d/m/Y').', puis les déposer de nouveau. Motif : '.trim($motif),
            'notes.saisie',
            'attention',
            ['evaluation' => $evaluation->id],
        ));
    }

    /** Une évaluation créée par erreur, tant qu'aucune note n'y est saisie. */
    public function supprimer(Evaluation $evaluation, User $auteur): void
    {
        $this->exigerDroit($evaluation, $auteur);
        if ($evaluation->notes()->exists()) {
            throw new RegleMetierException('Des notes sont saisies pour cette évaluation : effacez-les d’abord, ou gardez l’évaluation.');
        }
        $evaluation->delete();
    }

    public function exigerNonDeposee(Evaluation $evaluation): void
    {
        if ($evaluation->etat === EtatEvaluation::Deposee) {
            throw new RegleMetierException('Ces notes sont déposées : elles ne changent plus. Pour une correction, demandez au censeur de rouvrir l’évaluation (menu Suivi des notes).');
        }
    }

    /** Droit d'agir sur une évaluation : son enseignant ou le censeur, période ouverte. */
    public function exigerDroit(Evaluation $evaluation, User $auteur): void
    {
        $evaluation->loadMissing(['periode', 'classe']);
        $this->verrouillages->exigerOuverte($evaluation->periode, $evaluation->classe);
        $this->exigerNonDeposee($evaluation);
        if (! $this->enseigne($auteur, $evaluation->classe, $evaluation->matiere_id, $evaluation->date_evaluation) && ! $auteur->can('notes.corriger')) {
            throw new RegleMetierException('Vous n’enseignez pas cette matière dans cette classe : seules vos évaluations peuvent être modifiées (RG-EVA-02).');
        }
    }

    /**
     * Élèves à noter : la classe au jour de l'évaluation (un élève changé de classe est
     * noté là où il était, RG-EVA-05), et seulement ceux de l'option si la matière en dépend (RG-STR-04).
     *
     * @return Collection<int, Inscription>
     */
    public function eleves(Evaluation $evaluation): Collection
    {
        $evaluation->loadMissing('classe');

        return $this->elevesDe($evaluation->classe, $evaluation->matiere_id, $evaluation->date_evaluation);
    }

    /**
     * Élèves de la classe à cette date qui suivent la matière (option comprise).
     *
     * @return Collection<int, Inscription>
     */
    public function elevesDe(Classe $classe, int $matiereId, CarbonImmutable $date): Collection
    {
        $optionId = Programme::query()->where('annee_scolaire_id', $classe->annee_scolaire_id)->where('niveau_id', $classe->niveau_id)
            ->where('serie_cle', $classe->serie_id ?? 0)->where('matiere_id', $matiereId)->value('option_id');

        return $this->elevesDeLaClasse($classe, $date)
            ->filter(fn (Inscription $i) => $optionId === null || $i->options->contains('id', $optionId))
            ->values();
    }

    /**
     * Élèves présents dans la classe à cette date, d'après leurs changements de classe,
     * par ordre alphabétique (classés dans leur classe au jour du conseil, RG-EVA-05).
     *
     * @return Collection<int, Inscription>
     */
    public function elevesDeLaClasse(Classe $classe, CarbonImmutable $date): Collection
    {
        return Inscription::query()->with(['eleve', 'mouvements', 'options'])
            ->where('annee_scolaire_id', $classe->annee_scolaire_id)
            ->presentesLe($date)
            ->where(fn ($q) => $q->where('classe_id', $classe->id)->orWhereHas('mouvements', fn ($m) => $m->where('classe_origine_id', $classe->id)->orWhere('classe_destination_id', $classe->id)))
            ->get()
            ->filter(fn (Inscription $i) => $this->classeLe($i, $date) === $classe->id)
            ->sortBy(fn (Inscription $i) => mb_strtoupper($i->eleve->nom.' '.$i->eleve->prenoms))
            ->values();
    }

    /** Classe d'une inscription à une date, d'après ses changements de classe. */
    public function classeLe(Inscription $inscription, CarbonImmutable $date): int
    {
        $mouvements = $inscription->mouvements;
        $dernier = $mouvements->last(fn (MouvementClasse $m) => $m->date_effet->lte($date));
        if ($dernier !== null) {
            return $dernier->classe_destination_id;
        }

        return $mouvements->isNotEmpty() ? $mouvements->first()->classe_origine_id : $inscription->classe_id;
    }

    private function controler(Classe $classe, Matiere $matiere, CarbonImmutable $date): Periode
    {
        $annee = $classe->anneeScolaire;
        $annee->exigerModifiable();
        if ($classe->archivee) {
            throw new RegleMetierException("La {$classe->nom} est archivée.");
        }
        if ($date->lt($annee->date_debut) || $date->gt($annee->date_fin)) {
            throw new RegleMetierException("La date doit être comprise dans l’année {$annee->libelle}.");
        }
        $auProgramme = Programme::query()->where('annee_scolaire_id', $annee->id)->where('niveau_id', $classe->niveau_id)
            ->where('serie_cle', $classe->serie_id ?? 0)->where('matiere_id', $matiere->id)->exists();
        if (! $auProgramme) {
            throw new RegleMetierException("{$matiere->libelle} n’est pas au programme de la {$classe->nom} : vérifiez le programme (Classes › Programme).");
        }
        $periode = $this->periodeDe($date, $classe);
        $this->verrouillages->exigerOuverte($periode, $classe);

        return $periode;
    }

    private function date(mixed $saisie): CarbonImmutable
    {
        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', (string) $saisie);
        } catch (Throwable) {
            $date = null;
        }

        return $date instanceof CarbonImmutable ? $date : throw new RegleMetierException('Indiquez la date de l’évaluation.');
    }

    private function bareme(mixed $saisie): string
    {
        $valeur = str_replace(',', '.', trim((string) $saisie));
        if (! preg_match('/^\d{1,3}(\.\d{1,2})?$/', $valeur) || bccomp($valeur, '0', 2) <= 0 || bccomp($valeur, '100', 2) > 0) {
            throw new RegleMetierException('Barème invalide : un nombre entre 1 et 100 (10, 20, 40…).');
        }

        return bcadd($valeur, '0', 2);
    }

    private function coefficient(mixed $saisie): string
    {
        $valeur = str_replace(',', '.', trim((string) $saisie)) ?: '1';
        if (! preg_match('/^\d{1,2}(\.\d{1,2})?$/', $valeur) || bccomp($valeur, '0', 2) <= 0) {
            throw new RegleMetierException('Coefficient invalide : un nombre supérieur à zéro.');
        }

        return bcadd($valeur, '0', 2);
    }

    private function titre(mixed $saisie): ?string
    {
        $titre = trim((string) $saisie);

        return $titre === '' ? null : mb_substr($titre, 0, 120);
    }
}
