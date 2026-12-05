<?php

namespace Tests\Feature\Socle;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Demonstration\JeuDemonstration;
use App\Domaine\Socle\Enums\EtatAnnee;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use Illuminate\Support\Facades\Hash;
use Tests\FeatureTestCase;

/**
 * Cahier des charges §10 (étape R-2) : jeu de démonstration « talensys:demo ». Petit volume ici ;
 * la commande accepte jusqu'à 5 000 élèves pour les tests de charge.
 */
class DemonstrationTest extends FeatureTestCase
{
    public function test_le_jeu_de_demonstration_cree_un_groupe_complet_sur_trois_annees(): void
    {
        $this->stockageIsole();

        $this->artisan('talensys:demo', ['--eleves' => 40])
            ->expectsOutputToContain('Jeu de démonstration créé')
            ->assertSuccessful();

        $this->assertSame(['DEMO-C', 'DEMO-L'], Entite::query()->orderBy('code')->pluck('code')->all());
        $annees = AnneeScolaire::query()->orderBy('libelle')->get();
        $this->assertSame(['2024-2025', '2025-2026', '2026-2027'], $annees->pluck('libelle')->all());
        $this->assertSame([EtatAnnee::Cloturee, EtatAnnee::Cloturee, EtatAnnee::Active], $annees->pluck('etat')->all());

        $courante = $annees->last();
        $this->assertGreaterThanOrEqual(30, $this->compter('inscriptions', ['annee_scolaire_id' => $courante->id]));
        $this->assertGreaterThan(0, $this->nombreLignes('encaissements'));
        $this->assertGreaterThan(0, $this->nombreLignes('notes'));
        $this->assertGreaterThan(0, $this->nombreLignes('appels'));
        $this->assertGreaterThan(0, $this->nombreLignes('contrats'));
        $this->assertGreaterThan(0, $this->nombreLignes('prets'));

        // Les comptes affichés se connectent avec le mot de passe de démonstration.
        $directeur = User::query()->whereHas('roles', fn ($q) => $q->where('name', 'directeur'))->firstOrFail();
        $this->assertTrue(Hash::check(JeuDemonstration::MOT_DE_PASSE, $directeur->password));
    }

    public function test_refus_sur_une_base_deja_utilisee_et_hors_bornes(): void
    {
        $this->artisan('talensys:demo', ['--eleves' => 10])
            ->expectsOutputToContain('entre 40 et 5 000')
            ->assertFailed();

        $this->creerEntite();
        $this->artisan('talensys:demo', ['--eleves' => 40])
            ->expectsOutputToContain('base vide')
            ->assertFailed();
        $this->assertSame(1, Entite::query()->count());
    }

    /** @param  array<string, mixed>  $conditions */
    private function compter(string $table, array $conditions): int
    {
        return \DB::table($table)->where($conditions)->count();
    }
}
