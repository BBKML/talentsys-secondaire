<?php

namespace Tests\Feature\Eleves;

use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Services\RechercheEleves;
use App\Domaine\Finances\Services\SessionsCaisse;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Modeles\Entite;
use App\Livewire\Eleves\ListeEleves;
use App\Livewire\Finances\Caisse;
use App\Livewire\Recherche;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;

/** S3-06 (UX-06) : seconde recherche phonétique, « Vous cherchiez peut-être : ». */
class RecherchePhonetiqueTest extends ElevesTestCase
{
    /** @return array<string, array{string, string}> */
    public static function exemples(): array
    {
        return [
            'Kwame → Kouamé' => ['Kwame', 'Kouamé'],
            'Nguessan → N\'Guessan' => ['Nguessan', 'N\'Guessan'],
            'Kone → Koné' => ['Kone', 'Koné'],
            'Watara → Ouattara' => ['Watara', 'Ouattara'],
            'Yaho → Yao' => ['Yaho', 'Yao'],
        ];
    }

    #[DataProvider('exemples')]
    public function test_les_noms_ivoiriens_ont_la_meme_cle(string $saisi, string $nom): void
    {
        $this->assertSame(RechercheEleves::cle($nom), RechercheEleves::cle($saisi));
    }

    public function test_des_noms_differents_ont_des_cles_differentes(): void
    {
        $this->assertNotSame(RechercheEleves::cle('Kone'), RechercheEleves::cle('Konan'));
        $this->assertNotSame(RechercheEleves::cle('Yao'), RechercheEleves::cle('Aya'));
        $this->assertNotSame(RechercheEleves::cle('Kouassi'), RechercheEleves::cle('Kouamé'));
    }

    #[DataProvider('exemples')]
    public function test_la_recherche_globale_propose_le_nom_proche(string $saisi, string $nom): void
    {
        $this->inscrire(['identite' => ['nom' => $nom, 'prenoms' => 'Ines']]);
        $this->connecter($this->secretaire, $this->entite);

        Livewire::test(Recherche::class)
            ->set('terme', $saisi.' ines')
            ->assertSee(mb_strtoupper($nom).' Ines');
    }

    public function test_les_suggestions_viennent_apres_la_recherche_exacte(): void
    {
        $this->inscrire(['identite' => ['nom' => 'Kouamé', 'prenoms' => 'Ines']]);
        $this->inscrire(['identite' => ['nom' => 'Kwame', 'prenoms' => 'Paul', 'date_naissance' => '2014-01-02']]);
        $this->connecter($this->secretaire, $this->entite);

        $ecran = Livewire::test(Recherche::class)->set('terme', 'kwame');
        $html = $ecran->html();
        $positions = array_map(fn (string $texte) => mb_strpos($html, $texte), ['KWAME Paul', 'Vous cherchiez peut-être :', 'KOUAMÉ Ines']);
        $this->assertNotContains(false, $positions);
        $this->assertSame($positions, collect($positions)->sort()->values()->all());
        $ecran->call('ouvrirPremier')
            ->assertRedirect(route('eleves.fiche', Eleve::query()->where('prenoms', 'Paul')->value('id')));

        Livewire::test(Recherche::class)->set('terme', 'Akissi')
            ->assertSee('Aucun élève ne correspond')->assertDontSee('Vous cherchiez peut-être');
        // Un matricule ou un téléphone ne se rapproche pas phonétiquement.
        Livewire::test(Recherche::class)->set('terme', '26-9')->assertDontSee('Vous cherchiez peut-être');
    }

    public function test_pas_de_suggestion_quand_la_recherche_trouve_trois_eleves(): void
    {
        foreach (['Aya', 'Ines', 'Paul'] as $rang => $prenom) {
            $this->inscrire(['identite' => ['nom' => 'Kwame', 'prenoms' => $prenom, 'date_naissance' => '2014-01-0'.($rang + 1)]]);
        }
        $this->inscrire(['identite' => ['nom' => 'Kouamé', 'prenoms' => 'Jean', 'date_naissance' => '2014-02-01']]);
        $this->connecter($this->secretaire, $this->entite);

        Livewire::test(Recherche::class)->set('terme', 'kwame')
            ->assertSee('KWAME Paul')->assertDontSee('Vous cherchiez peut-être')->assertDontSee('KOUAMÉ Jean');
    }

    public function test_l_annuaire_et_la_caisse_proposent_les_noms_proches(): void
    {
        $this->inscrire(['identite' => ['nom' => 'Ouattara', 'prenoms' => 'Issa', 'sexe' => 'M']]);
        $this->connecter($this->secretaire, $this->entite);

        Livewire::test(ListeEleves::class)->set('recherche', 'watara')
            ->assertSee('Aucun élève ne correspond')
            ->assertSee('Vous cherchiez peut-être :')->assertSee('OUATTARA Issa');

        $caissier = $this->creerUtilisateur($this->entite, 'caissier', ['doit_changer_mdp' => false]);
        $this->connecter($caissier, $this->entite);
        app(SessionsCaisse::class)->ouvrir($caissier, 0);
        Livewire::test(Caisse::class)->set('recherche', 'Watara')
            ->assertSee('Vous cherchiez peut-être :')->assertSee('OUATTARA Issa')->assertSee('Encaisser');
    }

    public function test_les_suggestions_restent_dans_l_etablissement(): void
    {
        $autre = $this->creerEntite(['nom' => 'Lycée voisin']);
        $eleve = Eleve::query()->create(['matricule' => '26-99999', 'nom' => 'KOUAMÉ', 'prenoms' => 'Ines', 'sexe' => 'F', 'date_naissance' => '2014-05-12', 'nationalite' => 'Ivoirienne']);
        $classe = $this->creerClasseDans($autre);
        DB::table('inscriptions')->insert($this->ligneInscription($eleve->id, $classe, $autre->id, 1));
        $this->connecter($this->secretaire, $this->entite);

        Livewire::test(Recherche::class)->set('terme', 'kwame')->assertDontSee('KOUAMÉ');
    }

    /** 5 000 élèves inscrits : la seconde recherche reste rapide. */
    public function test_performance_sur_cinq_mille_eleves(): void
    {
        $noms = ['KOUASSI', 'KONAN', 'BAMBA', 'COULIBALY', 'TRAORE', 'YAO', 'KOFFI', 'DIABATE', 'OUATTARA', 'N\'GUESSAN', 'KOUAMÉ', 'KONÉ', 'TOURE', 'SORO', 'GNAHORE'];
        $prenoms = ['Aya', 'Ines', 'Paul', 'Issa', 'Akissi', 'Jean', 'Mariam', 'Brice', 'Adjoua', 'Moussa'];
        $classe = $this->sixieme1;
        $maintenant = now();

        for ($lot = 0; $lot < 10; $lot++) {
            $eleves = [];
            for ($i = 0; $i < 500; $i++) {
                $n = $lot * 500 + $i;
                $eleves[] = ['matricule' => sprintf('26-%05d', 10000 + $n), 'nom' => $noms[$n % 15], 'prenoms' => $prenoms[intdiv($n, 15) % 10].' '.$n,
                    'sexe' => 'F', 'date_naissance' => '2014-05-12', 'nationalite' => 'Ivoirienne', 'created_at' => $maintenant, 'updated_at' => $maintenant];
            }
            DB::table('eleves')->insert($eleves);
            $ids = DB::table('eleves')->orderByDesc('id')->limit(500)->pluck('id');
            DB::table('inscriptions')->insert($ids->map(fn ($id) => $this->ligneInscription((int) $id, $classe, $this->entite->id, (int) $id))->all());
        }
        $this->assertSame(5000, Eleve::query()->visibles()->count());

        $debut = microtime(true);
        $suggestions = app(RechercheEleves::class)->suggestions(Eleve::query()->visibles(), 'Watara Akissi');
        $duree = microtime(true) - $debut;

        $this->assertCount(5, $suggestions);
        $this->assertSame('OUATTARA', $suggestions->first()->nom);
        $this->assertLessThan(1.5, $duree, 'Recherche phonétique sur 5 000 élèves : '.round($duree, 3).' s');
    }

    /** @return array<string, mixed> */
    private function ligneInscription(int $eleveId, Classe $classe, int $entiteId, int $numero): array
    {
        return ['entite_id' => $entiteId, 'annee_scolaire_id' => $classe->annee_scolaire_id, 'eleve_id' => $eleveId, 'classe_id' => $classe->id,
            'numero' => 'P'.$numero, 'type' => 'nouvelle', 'statut_affectation' => 'non_affecte', 'regime' => 'externe', 'date_inscription' => '2026-09-01',
            'etat' => 'active', 'creee_par' => $this->secretaire->id, 'created_at' => now(), 'updated_at' => now()];
    }

    private function creerClasseDans(Entite $entite): Classe
    {
        $classe = $this->sixieme2->replicate();
        $classe->entite_id = $entite->id;
        $classe->nom = '6e Z';
        $classe->saveQuietly();

        return $classe;
    }
}
