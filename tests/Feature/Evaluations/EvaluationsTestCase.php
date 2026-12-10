<?php

namespace Tests\Feature\Evaluations;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Enums\EtatNote;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Modeles\Evaluation;
use App\Domaine\Evaluations\Modeles\TypeEvaluation;
use App\Domaine\Evaluations\Services\Evaluations;
use App\Domaine\Evaluations\Services\Notes;
use App\Domaine\Evaluations\Services\ProcesVerbaux;
use App\Domaine\Evaluations\Services\SeancesConseil;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Option;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Pedagogie\Services\Affectations;
use App\Domaine\Pedagogie\Services\Personnels;
use App\Domaine\Pedagogie\Services\Programmes;
use Carbon\CarbonImmutable;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Eleves\ElevesTestCase;

/**
 * 6e 1 et 6e 2 en 2026-2027 : Mathématiques (coef. 4) et Espagnol (LV2, coef. 2) au programme ;
 * Mme Kouassi enseigne les maths en 6e 1, M. Bamba en 6e 2. Trois élèves en 6e 1, dont une hispaniste.
 */
abstract class EvaluationsTestCase extends ElevesTestCase
{
    protected Matiere $maths;

    protected Matiere $espagnol;

    protected Option $lv2Espagnol;

    protected Personnel $kouassi;

    protected Personnel $bamba;

    protected User $professeur;

    protected User $professeur2;

    protected User $censeur;

    /** @var list<Inscription> */
    protected array $eleves = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-09-07 08:00'));
        $sixieme = Niveau::query()->where('code', '6e')->firstOrFail();
        $this->maths = Matiere::query()->where('code', 'MATH')->firstOrFail();
        $this->espagnol = Matiere::query()->where('code', 'ESP')->firstOrFail();
        $this->lv2Espagnol = Option::query()->where('code', 'LV2-ESP')->firstOrFail();
        $programmes = app(Programmes::class);
        $programmes->definirCoefficient($this->annee, $this->maths, $sixieme, null, '4');
        $programmes->definirCoefficient($this->annee, $this->espagnol, $sixieme, null, '2');
        $programmes->definirOption($this->annee, $this->espagnol, $this->lv2Espagnol);

        $personnels = app(Personnels::class);
        $enseignant = ['sexe' => 'F', 'fonction' => 'enseignant', 'statut_contrat' => 'permanent', 'charge_statutaire' => '18'];
        $this->kouassi = $personnels->creer(['nom' => 'Kouassi', 'prenoms' => 'Awa', 'telephone' => '0102020202'] + $enseignant, [$this->maths->id, $this->espagnol->id]);
        $this->bamba = $personnels->creer(['nom' => 'Bamba', 'prenoms' => 'Ali', 'telephone' => '0102020203', 'sexe' => 'M'] + $enseignant, [$this->maths->id]);
        $affectations = app(Affectations::class);
        $affectations->affecter($this->sixieme1, $this->maths, $this->kouassi);
        $affectations->affecter($this->sixieme1, $this->espagnol, $this->kouassi);
        $affectations->affecter($this->sixieme2, $this->maths, $this->bamba);

        $this->professeur = $this->creerUtilisateur($this->entite, 'enseignant', ['personnel_id' => $this->kouassi->id, 'doit_changer_mdp' => false]);
        $this->professeur2 = $this->creerUtilisateur($this->entite, 'enseignant', ['personnel_id' => $this->bamba->id, 'doit_changer_mdp' => false]);
        $this->censeur = $this->creerUtilisateur($this->entite, 'censeur', ['doit_changer_mdp' => false]);

        $this->eleves = [
            $this->inscrire(['identite' => ['nom' => 'Adou', 'prenoms' => 'Marc', 'sexe' => 'M', 'date_naissance' => '2014-01-01'], 'responsables' => [['telephone' => '0701010101', 'email' => 'parent-marc@example.test']]]),
            $this->inscrire(['identite' => ['nom' => 'Brou', 'prenoms' => 'Ines', 'date_naissance' => '2014-02-02'], 'responsables' => [['telephone' => '0701010102', 'email' => 'parent-ines@example.test']], 'options' => [$this->lv2Espagnol->id]]),
            $this->inscrire(['identite' => ['nom' => 'Coulibaly', 'prenoms' => 'Sali', 'date_naissance' => '2014-03-03'], 'responsables' => [['telephone' => '0701010103', 'email' => 'parent-sali@example.test']]]),
        ];
        // Droits par établissement (comme le middleware « entite ») pour les appels directs aux services.
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
    }

    /**
     * S3-03 : une matière à coefficient sans aucune note bloque la validation du conseil. Les
     * tests qui ne portent pas sur l'espagnol (LV2 de BROU Ines) lui donnent, en espagnol, les
     * mêmes notes qu'en mathématiques aux mêmes dates : sa moyenne générale et tous les
     * résultats attendus restent inchangés.
     */
    protected function noterEspagnolCommeLesMaths(): void
    {
        $brou = $this->eleves[1];
        $notes = app(Notes::class);
        $maths = Evaluation::query()->with('notes')->where('classe_id', $this->sixieme1->id)->where('matiere_id', $this->maths->id)->orderBy('date_evaluation')->get();
        foreach ($maths as $evaluation) {
            $note = $evaluation->notes->firstWhere('inscription_id', $brou->id);
            $deja = Evaluation::query()->where('classe_id', $this->sixieme1->id)->where('matiere_id', $this->espagnol->id)
                ->whereDate('date_evaluation', $evaluation->date_evaluation)->where('type_evaluation_id', $evaluation->type_evaluation_id)->exists();
            if ($note === null || $deja) {
                continue;
            }
            $espagnol = app(Evaluations::class)->creer([
                'classe_id' => $this->sixieme1->id, 'matiere_id' => $this->espagnol->id, 'type_evaluation_id' => $evaluation->type_evaluation_id,
                'date_evaluation' => $evaluation->date_evaluation->toDateString(), 'bareme' => (string) $evaluation->bareme,
            ], $this->professeur);
            $saisie = match ($note->etat) {
                EtatNote::Notee => (string) $note->valeur,
                EtatNote::Absent => 'a',
                EtatNote::AbsentJustifie => 'aj',
                EtatNote::Dispense => 'd',
            };
            $notes->saisir($espagnol, $brou, $saisie, $this->professeur);
        }
    }

    /**
     * Après la clôture (statut « Terminé ») : rédaction minimale, soumission et validation du
     * procès-verbal par un chef d'établissement, pour pouvoir publier les bulletins (CC-4).
     */
    protected function validerProcesVerbal(ConseilClasse $conseil): void
    {
        $president = $this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        app(SeancesConseil::class)->rediger($conseil, ['bilan_general' => 'Bilan de la classe.'], $this->censeur);
        app(ProcesVerbaux::class)->soumettre($conseil, $this->censeur);
        app(ProcesVerbaux::class)->valider($conseil, $president);
        $conseil->refresh();
    }

    /** @param  array<string, mixed>  $valeurs */
    protected function evaluation(array $valeurs = [], ?User $auteur = null): Evaluation
    {
        return app(Evaluations::class)->creer($valeurs + [
            'classe_id' => $this->sixieme1->id, 'matiere_id' => $this->maths->id,
            'type_evaluation_id' => TypeEvaluation::query()->where('code', 'IE')->value('id'),
            'date_evaluation' => '2026-10-05', 'bareme' => '20',
        ], $auteur ?? $this->professeur);
    }
}
