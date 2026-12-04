<?php

namespace Tests\Feature\Eleves;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Services\Inscriptions;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Serie;
use App\Domaine\Pedagogie\Services\Classes;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use Tests\FeatureTestCase;

/** Un établissement prêt à inscrire : 6e 1, 6e 2 (60 places) et Tle D1 (40 places) en 2026-2027, tarifs de base saisis. */
abstract class ElevesTestCase extends FeatureTestCase
{
    protected Entite $entite;

    protected AnneeScolaire $annee;

    protected User $secretaire;

    protected Classe $sixieme1;

    protected Classe $sixieme2;

    protected Classe $terminaleD;

    protected function setUp(): void
    {
        parent::setUp();

        $this->chargerReferentiels();
        $this->entite = $this->creerEntite(['nom' => 'Collège Les Flamboyants']);
        $this->annee = $this->creerAnnee();
        $this->secretaire = $this->creerUtilisateur($this->entite, 'secretaire');
        app(EntiteCourante::class)->definir([$this->entite->id]);

        $classes = app(Classes::class);
        [$this->sixieme1, $this->sixieme2] = $classes->creerGroupe($this->annee, Niveau::query()->where('code', '6e')->firstOrFail(), null, 2, 60)->all();
        $this->terminaleD = $classes->creerGroupe($this->annee, Niveau::query()->where('code', 'Tle')->firstOrFail(), Serie::query()->where('code', 'D')->firstOrFail(), 1, 40)->first();
        $this->tarifsDeBase($this->annee, $this->entite);
    }

    /**
     * Inscription par le service, avec un élève et un parent par défaut.
     *
     * @param  array<string, mixed>  $valeurs
     */
    protected function inscrire(array $valeurs = [], ?Classe $classe = null): Inscription
    {
        $donnees = array_replace_recursive([
            'classe_id' => ($classe ?? $this->sixieme1)->id,
            'type' => 'nouvelle',
            'statut_affectation' => 'non_affecte',
            'regime' => 'externe',
            'identite' => ['nom' => 'Kouassi', 'prenoms' => 'Aya', 'sexe' => 'F', 'date_naissance' => '2014-05-12'],
            'responsables' => [['telephone' => '07 07 12 34 56', 'nom' => 'Kouassi', 'prenoms' => 'Jean', 'lien' => 'pere']],
        ], $valeurs);

        return app(Inscriptions::class)->inscrire($donnees, $this->secretaire)['inscription'];
    }
}
