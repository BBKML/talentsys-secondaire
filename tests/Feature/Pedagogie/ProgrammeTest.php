<?php

namespace Tests\Feature\Pedagogie;

use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Option;
use App\Domaine\Pedagogie\Modeles\Programme;
use App\Domaine\Pedagogie\Modeles\Serie;
use App\Domaine\Pedagogie\Services\Classes;
use App\Domaine\Pedagogie\Services\Programmes;
use App\Domaine\Pedagogie\Services\RepriseStructure;
use App\Domaine\Pedagogie\Services\Salles;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\AnneesScolaires;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Database\QueryException;
use Tests\FeatureTestCase;

/** STR-05, RG-STR-01, RG-STR-04, CA-STR-01, CA-STR-04 : programme annuel et reprise de structure. */
class ProgrammeTest extends FeatureTestCase
{
    private Entite $entite;

    private AnneeScolaire $annee;

    private Programmes $programmes;

    protected function setUp(): void
    {
        parent::setUp();

        $this->chargerReferentiels();
        $this->entite = $this->creerEntite();
        $this->annee = $this->creerAnnee();
        app(EntiteCourante::class)->definir([$this->entite->id]);
        $this->programmes = app(Programmes::class);
    }

    private function niveau(string $code): Niveau
    {
        return Niveau::query()->where('code', $code)->firstOrFail();
    }

    private function serie(?string $code): ?Serie
    {
        return $code ? Serie::query()->where('code', $code)->firstOrFail() : null;
    }

    private function matiere(string $code): Matiere
    {
        return Matiere::query()->where('code', $code)->firstOrFail();
    }

    private function coefficient(string $matiere, string $niveau, ?string $serie, ?string $valeur, ?AnneeScolaire $annee = null): void
    {
        $this->programmes->definirCoefficient($annee ?? $this->annee, $this->matiere($matiere), $this->niveau($niveau), $this->serie($serie), $valeur);
    }

    private function ligne(string $matiere, string $niveau, ?string $serie): ?Programme
    {
        return Programme::query()->where('matiere_id', $this->matiere($matiere)->id)->where('niveau_id', $this->niveau($niveau)->id)
            ->where('serie_cle', $this->serie($serie)?->id ?? 0)->first();
    }

    public function test_les_colonnes_suivent_les_niveaux_et_leurs_series(): void
    {
        $colonnes = $this->programmes->colonnes($this->annee)->pluck('libelle')->all();

        $this->assertSame(['6e', '5e', '4e', '3e', '2nde A', '2nde C', '1ère A1', '1ère A2', '1ère C', '1ère D', 'Tle A1', 'Tle A2', 'Tle C', 'Tle D'], $colonnes);
    }

    public function test_saisir_modifier_et_retirer_un_coefficient(): void
    {
        $this->coefficient('MATH', 'Tle', 'C', '5');
        $this->coefficient('MATH', 'Tle', 'D', '4,5');

        // Cas limite : même matière, coefficient différent selon la série.
        $this->assertSame('5.00', $this->ligne('MATH', 'Tle', 'C')?->coefficient);
        $this->assertSame('4.50', $this->ligne('MATH', 'Tle', 'D')?->coefficient);

        // RG-STR-01 : une seconde saisie modifie la ligne, elle n'en crée pas une autre.
        $this->coefficient('MATH', 'Tle', 'C', '6');
        $this->assertSame('6.00', $this->ligne('MATH', 'Tle', 'C')?->coefficient);
        $this->assertSame(2, Programme::query()->count());

        // Vide : la matière n'est plus suivie dans cette colonne.
        $this->coefficient('MATH', 'Tle', 'D', '');
        $this->assertNull($this->ligne('MATH', 'Tle', 'D'));
    }

    public function test_un_seul_coefficient_par_annee_niveau_serie_et_matiere_meme_sans_serie(): void
    {
        $this->coefficient('FR', '6e', null, '4');

        $this->expectException(QueryException::class);
        Programme::query()->create([
            'annee_scolaire_id' => $this->annee->id, 'niveau_id' => $this->niveau('6e')->id, 'serie_id' => null,
            'matiere_id' => $this->matiere('FR')->id, 'coefficient' => '3',
        ]);
    }

    public function test_les_saisies_invalides_sont_refusees_avec_un_message_clair(): void
    {
        foreach (['0', '-1', '21', 'abc', '2,555', '100'] as $saisie) {
            try {
                $this->coefficient('FR', '6e', null, $saisie);
                $this->fail("« $saisie » aurait dû être refusé.");
            } catch (RegleMetierException $erreur) {
                $this->assertStringContainsString('Le coefficient doit être un nombre supérieur à 0', $erreur->getMessage());
            }
        }

        $cas = [
            'a des séries' => fn () => $this->coefficient('FR', 'Tle', null, '3'),
            "n'a pas de série" => fn () => $this->coefficient('FR', '6e', 'C', '3'),
            "n'est pas proposée en 2nde" => fn () => $this->coefficient('FR', '2nde', 'D', '3'),
            "Indiquez d'abord le coefficient" => fn () => $this->programmes->definirVolume($this->annee, $this->matiere('FR'), $this->niveau('6e'), null, '5'),
        ];
        foreach ($cas as $message => $action) {
            try {
                $action();
                $this->fail("Refus attendu : $message");
            } catch (RegleMetierException $erreur) {
                $this->assertStringContainsString($message, $erreur->getMessage());
            }
        }

        $this->assertSame(0, Programme::query()->count());
    }

    public function test_volume_horaire_et_option(): void
    {
        $this->coefficient('ESP', '4e', null, '2');
        $this->coefficient('ESP', '3e', null, '2');
        $lv2 = Option::query()->where('code', 'LV2-ESP')->firstOrFail();

        $this->programmes->definirVolume($this->annee, $this->matiere('ESP'), $this->niveau('4e'), null, '3,5');
        $this->assertSame('3.5', $this->ligne('ESP', '4e', null)?->volume_horaire);

        // RG-STR-04 : l'option s'applique à toutes les colonnes de la matière, et aux suivantes.
        $this->assertSame(2, $this->programmes->definirOption($this->annee, $this->matiere('ESP'), $lv2));
        $this->coefficient('ESP', '2nde', 'A', '3');
        $this->assertSame([$lv2->id], Programme::query()->where('matiere_id', $this->matiere('ESP')->id)->pluck('option_id')->unique()->values()->all());

        $this->programmes->definirOption($this->annee, $this->matiere('ESP'), null);
        $this->assertSame([null], Programme::query()->where('matiere_id', $this->matiere('ESP')->id)->pluck('option_id')->unique()->values()->all());
    }

    public function test_copier_une_colonne_remplace_la_colonne_cible(): void
    {
        $this->coefficient('MATH', '1ère', 'C', '5');
        $this->coefficient('PC', '1ère', 'C', '5');
        $this->coefficient('FR', 'Tle', 'C', '3');

        $copiees = $this->programmes->copierColonne($this->annee, $this->niveau('1ère'), $this->serie('C'), $this->niveau('Tle'), $this->serie('C'));

        $this->assertSame(2, $copiees);
        $this->assertSame('5.00', $this->ligne('MATH', 'Tle', 'C')?->coefficient);
        $this->assertNull($this->ligne('FR', 'Tle', 'C'));

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionMessage('Choisissez une colonne différente');
        $this->programmes->copierColonne($this->annee, $this->niveau('Tle'), $this->serie('C'), $this->niveau('Tle'), $this->serie('C'));
    }

    /** CA-STR-01 : les classes de 6e suivent le programme de 6e, dans l'ordre du bulletin. */
    public function test_le_programme_s_applique_aux_classes_du_niveau(): void
    {
        $classes = app(Classes::class)->creerGroupe($this->annee, $this->niveau('6e'), null, 4, 60);
        $cinquieme = app(Classes::class)->creerGroupe($this->annee, $this->niveau('5e'), null, 1, 60)->first();
        $this->coefficient('MATH', '6e', null, '3');
        $this->coefficient('FR', '6e', null, '4');
        $this->coefficient('EPS', '6e', null, '1');

        foreach ($classes as $classe) {
            $this->assertSame(['FR', 'MATH', 'EPS'], $this->programmes->pourClasse($classe)->map(fn (Programme $ligne) => $ligne->matiere->code)->all(), $classe->nom);
        }
        $this->assertCount(0, $this->programmes->pourClasse($cinquieme));
    }

    public function test_une_annee_cloturee_garde_son_programme(): void
    {
        $this->coefficient('FR', '6e', null, '4');
        app(AnneesScolaires::class)->cloturer($this->annee, $this->creerUtilisateur($this->entite, 'administrateur'));

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionMessage('est clôturée');
        $this->coefficient('FR', '6e', null, '5', $this->annee->refresh());
    }

    /** CA-STR-04 : la reprise reproduit les classes et le programme sans ressaisie. */
    public function test_reprendre_la_structure_de_l_annee_precedente(): void
    {
        $classes = app(Classes::class);
        $salle = app(Salles::class)->creer(['nom' => 'Salle 3', 'capacite' => null, 'type' => null]);
        $classes->creerGroupe($this->annee, $this->niveau('6e'), null, 2, 55);
        $tleD = $classes->creerGroupe($this->annee, $this->niveau('Tle'), $this->serie('D'), 2, 45);
        $classes->modifier($tleD[0], ['nom' => 'Tle D1', 'capacite' => 45, 'salle_id' => $salle->id]);
        $classes->archiver($tleD[1], true);
        $this->coefficient('MATH', 'Tle', 'D', '4');
        $this->programmes->definirVolume($this->annee, $this->matiere('MATH'), $this->niveau('Tle'), $this->serie('D'), '5');

        $rentree = $this->creerAnnee('2027-2028', activer: false);
        $reprise = app(RepriseStructure::class);
        $this->assertSame($this->annee->id, $reprise->anneeSource($rentree)?->id);

        $this->assertSame(['classes' => 3, 'programme' => 1], $reprise->reprendre($this->annee, $rentree));

        $nouvelles = Classe::query()->where('annee_scolaire_id', $rentree->id)->orderBy('nom')->get();
        $this->assertSame(['6e 1', '6e 2', 'Tle D1'], $nouvelles->pluck('nom')->all());
        $this->assertSame($salle->id, $nouvelles->last()?->salle_id);
        $ligne = Programme::query()->where('annee_scolaire_id', $rentree->id)->sole();
        $this->assertSame(['4.00', '5.0'], [$ligne->coefficient, $ligne->volume_horaire]);
        // L'année précédente est intacte.
        $this->assertSame(4, Classe::query()->where('annee_scolaire_id', $this->annee->id)->count());

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionMessage('rien à reprendre');
        $reprise->reprendre($this->annee, $rentree);
    }
}
