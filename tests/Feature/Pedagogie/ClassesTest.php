<?php

namespace Tests\Feature\Pedagogie;

use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Salle;
use App\Domaine\Pedagogie\Modeles\Serie;
use App\Domaine\Pedagogie\Services\Classes;
use App\Domaine\Pedagogie\Services\Salles;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\AnneesScolaires;
use App\Domaine\Socle\Services\EntiteCourante;
use Tests\FeatureTestCase;

/** STR-03, RG-STR-02, CA-STR-01 : classes de l'année. */
class ClassesTest extends FeatureTestCase
{
    private Entite $entite;

    private AnneeScolaire $annee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->chargerReferentiels();
        $this->entite = $this->creerEntite();
        $this->annee = $this->creerAnnee();
        app(EntiteCourante::class)->definir([$this->entite->id]);
    }

    private function niveau(string $code): Niveau
    {
        return Niveau::query()->where('code', $code)->firstOrFail();
    }

    private function serie(string $code): Serie
    {
        return Serie::query()->where('code', $code)->firstOrFail();
    }

    /** CA-STR-01 : « Créer 4 classes de 6e » produit 6e 1 à 6e 4. */
    public function test_creer_quatre_classes_de_sixieme(): void
    {
        $classes = app(Classes::class)->creerGroupe($this->annee, $this->niveau('6e'), null, 4, 55);

        $this->assertSame(['6e 1', '6e 2', '6e 3', '6e 4'], $classes->pluck('nom')->all());
        $this->assertSame([55], $classes->pluck('capacite')->unique()->values()->all());
        $this->assertSame([$this->entite->id], $classes->pluck('entite_id')->unique()->values()->all());

        // La numérotation reprend à la suite.
        $this->assertSame(['6e 5', '6e 6'], app(Classes::class)->creerGroupe($this->annee, $this->niveau('6e'), null, 2, 55)->pluck('nom')->all());
    }

    public function test_le_nom_porte_la_serie(): void
    {
        $service = app(Classes::class);

        $this->assertSame(['Tle D1', 'Tle D2'], $service->creerGroupe($this->annee, $this->niveau('Tle'), $this->serie('D'), 2, 50)->pluck('nom')->all());
        $this->assertSame(['Tle A1 1'], $service->creerGroupe($this->annee, $this->niveau('Tle'), $this->serie('A1'), 1, 50)->pluck('nom')->all());
        $this->assertSame(['2nde C1'], $service->creerGroupe($this->annee, $this->niveau('2nde'), $this->serie('C'), 1, 50)->pluck('nom')->all());
    }

    public function test_un_nom_libere_est_reutilise_et_un_nom_modifie_est_respecte(): void
    {
        $service = app(Classes::class);
        [$premiere, $deuxieme] = $service->creerGroupe($this->annee, $this->niveau('5e'), null, 2, 60)->all();
        $service->modifier($deuxieme, ['nom' => '5e Excellence', 'capacite' => 40, 'salle_id' => null]);

        $this->assertSame(['5e 2'], $service->proposerNoms($this->annee, $this->niveau('5e'), null, 1));
        $this->assertSame('5e 1', $premiere->nom);
    }

    public function test_la_serie_est_controlee(): void
    {
        $service = app(Classes::class);
        $cas = [
            'Choisissez la série' => fn () => $service->creerGroupe($this->annee, $this->niveau('Tle'), null, 1, 50),
            "n'est pas proposée en 6e" => fn () => $service->creerGroupe($this->annee, $this->niveau('6e'), $this->serie('D'), 1, 50),
            'La série E est archivée' => fn () => $service->creerGroupe($this->annee, $this->niveau('Tle'), $this->serie('E'), 1, 50),
            'nombre de classes entre 1 et 20' => fn () => $service->creerGroupe($this->annee, $this->niveau('6e'), null, 25, 50),
            'capacité doit être comprise' => fn () => $service->creerGroupe($this->annee, $this->niveau('6e'), null, 1, 0),
        ];

        foreach ($cas as $message => $action) {
            try {
                $action();
                $this->fail("Refus attendu : $message");
            } catch (RegleMetierException $erreur) {
                $this->assertStringContainsString($message, $erreur->getMessage());
            }
        }

        $this->assertSame(0, $this->nombreLignes('classes'));
    }

    public function test_une_annee_cloturee_est_en_lecture_seule(): void
    {
        $classe = app(Classes::class)->creerGroupe($this->annee, $this->niveau('6e'), null, 1, 50)->first();
        app(AnneesScolaires::class)->cloturer($this->annee, $this->creerUtilisateur($this->entite, 'administrateur'));

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionMessage("L'année 2026-2027 est clôturée");
        app(Classes::class)->modifier($classe->refresh(), ['nom' => '6e A', 'capacite' => 50, 'salle_id' => null]);
    }

    public function test_deux_classes_ne_portent_pas_le_meme_nom(): void
    {
        [$a, $b] = app(Classes::class)->creerGroupe($this->annee, $this->niveau('4e'), null, 2, 50)->all();

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionMessage('Une classe s\'appelle déjà « 4e 1 » cette année.');
        app(Classes::class)->modifier($b, ['nom' => '4e 1', 'capacite' => 50, 'salle_id' => null]);
    }

    /** RG-STR-02 : supprimer une classe vide, archiver une classe utilisée. */
    public function test_supprimer_archiver_et_salle_utilisee(): void
    {
        $service = app(Classes::class);
        [$vide, $equipee] = $service->creerGroupe($this->annee, $this->niveau('3e'), null, 2, 50)->all();
        $salle = app(Salles::class)->creer(['nom' => 'Salle 12', 'capacite' => 60, 'type' => null]);
        $service->modifier($equipee, ['nom' => '3e 2', 'capacite' => 50, 'salle_id' => $salle->id]);

        $service->supprimer($vide);
        $this->assertNull(Classe::query()->find($vide->id));

        // La salle est référencée par une classe : la base refuse, le message dit quoi faire.
        try {
            app(Salles::class)->supprimer($salle);
            $this->fail('Une salle attribuée ne doit pas être supprimée.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('attribuée à une classe', $erreur->getMessage());
        }
        $this->assertNotNull(Salle::query()->find($salle->id));

        $service->archiver($equipee, true);
        $this->assertTrue($equipee->refresh()->archivee);
        $this->assertSame(0, Classe::query()->enService()->count());
    }

    /** Chaque entité numérote ses propres classes et ne voit pas celles des autres. */
    public function test_les_classes_sont_propres_a_chaque_entite(): void
    {
        app(Classes::class)->creerGroupe($this->annee, $this->niveau('6e'), null, 3, 50);
        $lycee = $this->creerEntite();

        $classesDuLycee = app(EntiteCourante::class)->pour($lycee->id, function () {
            $this->assertSame(0, Classe::query()->count());

            return app(Classes::class)->creerGroupe($this->annee, $this->niveau('6e'), null, 1, 50);
        });

        $this->assertSame('6e 1', $classesDuLycee->first()?->nom);
        $this->assertSame(3, Classe::query()->count());
    }

    public function test_une_salle_d_une_autre_entite_est_introuvable(): void
    {
        $classe = app(Classes::class)->creerGroupe($this->annee, $this->niveau('6e'), null, 1, 50)->first();
        $lycee = $this->creerEntite();
        $salleDuLycee = app(EntiteCourante::class)->pour($lycee->id, fn () => app(Salles::class)->creer(['nom' => 'Labo', 'capacite' => null, 'type' => null]));

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionMessage('Cette salle est introuvable.');
        app(Classes::class)->modifier($classe, ['nom' => '6e 1', 'capacite' => 50, 'salle_id' => $salleDuLycee->id]);
    }
}
