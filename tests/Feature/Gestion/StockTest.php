<?php

namespace Tests\Feature\Gestion;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Finances\Modeles\ModePaiement;
use App\Domaine\Finances\Modeles\TypeFrais;
use App\Domaine\Finances\Services\Encaissements;
use App\Domaine\Finances\Services\Obligations;
use App\Domaine\Finances\Services\SessionsCaisse;
use App\Domaine\Finances\Services\Tarifs;
use App\Domaine\Gestion\Enums\TypeMouvementStock;
use App\Domaine\Gestion\Modeles\Article;
use App\Domaine\Gestion\Modeles\Inventaire;
use App\Domaine\Gestion\Modeles\LigneInventaire;
use App\Domaine\Gestion\Modeles\Magasin;
use App\Domaine\Gestion\Modeles\MouvementStock;
use App\Domaine\Gestion\Services\Stock;
use App\Domaine\Socle\Enums\TypeDemande;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\DemandeValidation;
use App\Domaine\Socle\Services\DemandesValidation;
use App\Livewire\Gestion\FicheInventaire;
use App\Livewire\Gestion\Stock as EcranStock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Eleves\ElevesTestCase;

/**
 * GES-01, 02, 03, 05 (v1.1, L9) : stock par magasin, entrées et sorties, remise des tenues payées,
 * inventaire. RG-GES-01 : le stock n'est jamais négatif ; RG-GES-04 : un mouvement se corrige par
 * un mouvement inverse.
 */
class StockTest extends ElevesTestCase
{
    private User $magasinier;

    private User $directeur;

    private User $comptable;

    private Magasin $magasin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-10-15 09:00'));
        $this->stockageIsole();
        $this->magasinier = $this->creerUtilisateur($this->entite, 'magasinier', ['doit_changer_mdp' => false]);
        $this->directeur = $this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]);
        $this->comptable = $this->creerUtilisateur($this->entite, 'comptable', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $this->magasin = app(Stock::class)->creerMagasin('Magasin principal', $this->magasinier);
    }

    private function refus(callable $action, string $message): void
    {
        try {
            $action();
            $this->fail("Refus attendu : $message");
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString($message, $erreur->getMessage());
        }
    }

    private function ballon(): Article
    {
        return app(Stock::class)->enregistrerArticle(null, ['categorie' => 'eps', 'libelle' => 'Ballon', 'pretable' => true, 'seuil_alerte' => '3'], $this->magasinier);
    }

    private function acheter(Article $article, int $quantite): MouvementStock
    {
        return app(Stock::class)->entree($this->magasin, $article, TypeMouvementStock::Achat, $quantite, ['fournisseur' => 'Sport Plus Adjamé', 'prix_unitaire' => '7 500'], $this->magasinier);
    }

    public function test_rg_ges_01_le_stock_n_est_jamais_negatif(): void
    {
        $stock = app(Stock::class);
        $ballon = $this->ballon();
        $this->refus(fn () => $stock->enregistrerArticle(null, ['categorie' => 'eps', 'libelle' => 'Ballon'], $this->magasinier), 'existe déjà');
        $this->refus(fn () => $stock->entree($this->magasin, $ballon, TypeMouvementStock::Achat, 5, [], $this->magasinier), 'fournisseur');
        $this->refus(fn () => $stock->entree($this->magasin, $ballon, TypeMouvementStock::Achat, 5, ['fournisseur' => 'Sport Plus'], $this->magasinier), 'prix unitaire');
        $this->refus(fn () => $this->acheter($ballon, 0), 'supérieur à zéro');
        // Seul le magasinier tient le stock.
        $this->refus(fn () => $stock->entree($this->magasin, $ballon, TypeMouvementStock::Don, 5, [], $this->comptable), 'magasinier');

        $achat = $this->acheter($ballon, 5);
        $this->assertSame(7500, $achat->prix_unitaire);
        $this->assertSame(5, $stock->disponible($ballon, $this->magasin));

        $this->refus(fn () => $stock->sortie($this->magasin, $ballon, TypeMouvementStock::Consommation, 6, null, $this->magasinier), 'Il reste 5 ballons disponibles');
        $this->refus(fn () => $stock->sortie($this->magasin, $ballon, TypeMouvementStock::Perte, 1, '', $this->magasinier), 'motif');
        $stock->sortie($this->magasin, $ballon, TypeMouvementStock::Perte, 1, 'Ballon crevé en match', $this->magasinier);
        $this->assertSame(4, $stock->disponible($ballon, $this->magasin));
        $this->assertSame(-1, MouvementStock::query()->where('type', 'perte')->sole()->quantite);

        // Un autre magasin a son propre stock.
        $cantine = $stock->creerMagasin('Cantine', $this->magasinier);
        $this->refus(fn () => $stock->sortie($cantine, $ballon, TypeMouvementStock::Consommation, 1, null, $this->magasinier), 'Il reste 0 ballon disponible');

        // Alerte au seuil.
        $stock->sortie($this->magasin, $ballon, TypeMouvementStock::Consommation, 1, null, $this->magasinier);
        $ligne = $stock->etat($this->magasin)->firstWhere(fn ($l) => $l['article']->is($ballon));
        $this->assertSame(3, $ligne['quantite']);
        $this->assertTrue($ligne['alerte']);
    }

    public function test_rg_ges_04_un_mouvement_se_corrige_par_un_mouvement_inverse(): void
    {
        $stock = app(Stock::class);
        $ballon = $this->ballon();
        $achat = $this->acheter($ballon, 10);
        $this->acheter($ballon, 2);
        $sortie = $stock->sortie($this->magasin, $ballon, TypeMouvementStock::Consommation, 4, null, $this->magasinier);

        $this->refus(fn () => $stock->corriger($sortie, '', $this->magasinier), 'motif');
        $correction = $stock->corriger($sortie, 'Saisie en double', $this->magasinier);
        $this->assertSame(TypeMouvementStock::Annulation, $correction->type);
        $this->assertSame(4, $correction->quantite);
        $this->assertSame($sortie->id, $correction->annule_mouvement_id);
        $this->assertSame(-4, $sortie->fresh()->quantite, 'Le mouvement d’origine n’est jamais modifié.');
        $this->assertSame(12, $stock->disponible($ballon, $this->magasin));
        $this->refus(fn () => $stock->corriger($sortie, 'Encore', $this->magasinier), 'déjà corrigé');
        $this->refus(fn () => $stock->corriger($correction, 'Encore', $this->magasinier), 'ne se corrige pas');

        // Corriger un achat dont une partie est déjà sortie rendrait le stock négatif : refusé.
        $stock->sortie($this->magasin, $ballon, TypeMouvementStock::Consommation, 5, null, $this->magasinier);
        $this->refus(fn () => $stock->corriger($achat, 'Mauvaise quantité', $this->magasinier), 'Il reste 7 ballons disponibles');
        $this->assertSame(7, $stock->disponible($ballon, $this->magasin));
        $this->assertSame(5, MouvementStock::query()->count());
    }

    public function test_ges_03_une_tenue_payee_a_la_caisse_est_remise_une_seule_fois(): void
    {
        $stock = app(Stock::class);
        $tenue = TypeFrais::query()->where('code', 'TEN')->firstOrFail();
        app(Tarifs::class)->enregistrer($this->annee, $tenue, [['montant' => 15000]]);
        $this->refus(fn () => $stock->enregistrerArticle(null, ['categorie' => 'tenue', 'libelle' => 'Tenue', 'type_frais_id' => TypeFrais::query()->where('code', 'SCO')->value('id')], $this->magasinier), 'Tenue scolaire');
        $article = $stock->enregistrerArticle(null, ['categorie' => 'tenue', 'libelle' => 'Tenue fille', 'variante' => '12 ans', 'type_frais_id' => $tenue->id], $this->magasinier);
        $autreTaille = $stock->enregistrerArticle(null, ['categorie' => 'tenue', 'libelle' => 'Tenue fille', 'variante' => '14 ans', 'type_frais_id' => $tenue->id], $this->magasinier);
        $stock->entree($this->magasin, $article, TypeMouvementStock::Achat, 3, ['fournisseur' => 'Couture du Plateau', 'prix_unitaire' => '9000'], $this->magasinier);

        $awa = $this->inscrire();
        $obligation = app(Obligations::class)->ajouterFrais($awa, $tenue, $this->comptable);
        $this->assertCount(0, $stock->tenuesARemettre());
        $this->refus(fn () => $stock->remettreTenue($obligation, $article, $this->magasin, $this->magasinier), 'pas entièrement payée');

        app(SessionsCaisse::class)->ouvrir($this->comptable, 0);
        $echeance = $obligation->echeances()->sole();
        $this->payer($awa, [$echeance->id => 10000]);
        $this->assertCount(0, $stock->tenuesARemettre(), 'Une tenue à moitié payée n’est pas remise.');
        $this->payer($awa, [$echeance->id => 5000]);
        $this->assertSame([$obligation->id], $stock->tenuesARemettre()->pluck('id')->all());

        // La taille 14 ans n'est pas en stock.
        $this->refus(fn () => $stock->remettreTenue($obligation, $autreTaille, $this->magasin, $this->magasinier), 'Il reste 0');
        $remise = $stock->remettreTenue($obligation, $article, $this->magasin, $this->magasinier);
        $this->assertSame(TypeMouvementStock::RemiseEleve, $remise->type);
        $this->assertSame($awa->id, $remise->inscription_id);
        $this->assertSame(2, $stock->disponible($article, $this->magasin));
        $this->assertCount(0, $stock->tenuesARemettre());
        $this->refus(fn () => $stock->remettreTenue($obligation, $article, $this->magasin, $this->magasinier), 'déjà été remise');

        // Remise saisie par erreur : corrigée, la tenue redevient à remettre.
        $stock->corriger($remise, 'Mauvaise élève', $this->magasinier);
        $this->assertCount(1, $stock->tenuesARemettre());
    }

    /** @param  array<int, int>  $repartition */
    private function payer(Inscription $inscription, array $repartition): void
    {
        app(Encaissements::class)->encaisser($inscription, ModePaiement::query()->where('code', 'ESP')->firstOrFail(), array_sum($repartition), (string) Str::uuid(), $this->comptable, $repartition);
    }

    public function test_ges_05_inventaire_les_ecarts_sont_ajustes_apres_validation_du_directeur(): void
    {
        $stock = app(Stock::class);
        $ballon = $this->ballon();
        $riz = $stock->enregistrerArticle(null, ['categorie' => 'cantine', 'libelle' => 'Sac de riz 25 kg', 'unite' => 'sac'], $this->magasinier);
        $this->acheter($ballon, 10);
        $stock->entree($this->magasin, $riz, TypeMouvementStock::Don, 8, ['motif' => 'Don de l’association des parents'], $this->magasinier);

        $inventaire = $stock->ouvrirInventaire($this->magasin, $this->magasinier);
        $this->refus(fn () => $stock->ouvrirInventaire($this->magasin, $this->magasinier), 'déjà en cours');
        $lignes = LigneInventaire::query()->where('inventaire_id', $inventaire->id)->get()->keyBy('article_id');
        $this->assertSame(10, $lignes[$ballon->id]->theorique);

        $stock->saisirComptes($inventaire, [$lignes[$ballon->id]->id => '8'], $this->magasinier);
        $this->refus(fn () => $stock->soumettreInventaire($inventaire, $this->magasinier), 'Comptez tous les articles');
        $this->refus(fn () => $stock->saisirComptes($inventaire, [$lignes[$riz->id]->id => '-1'], $this->magasinier), 'nombre entier');
        $stock->saisirComptes($inventaire, [$lignes[$ballon->id]->id => '8', $lignes[$riz->id]->id => '9'], $this->magasinier);
        $inventaire = $stock->soumettreInventaire($inventaire, $this->magasinier);
        $this->assertSame(Inventaire::SOUMIS, $inventaire->statut);

        // Rien n'est ajusté avant la décision du directeur.
        $this->assertSame(10, $stock->disponible($ballon, $this->magasin));
        $demande = DemandeValidation::query()->where('type', TypeDemande::Inventaire)->sole();
        $this->assertStringContainsString('2 écart(s)', $demande->resume);
        app(DemandesValidation::class)->decider($demande, $this->directeur, true);

        $this->assertSame(Inventaire::VALIDE, $inventaire->fresh()->statut);
        $this->assertSame(8, $stock->disponible($ballon, $this->magasin));
        $this->assertSame(9, $stock->disponible($riz, $this->magasin));
        $this->assertSame(2, MouvementStock::query()->where('type', 'ajustement')->count());

        // Un inventaire sans écart est validé sans demande.
        $sansEcart = $stock->ouvrirInventaire($this->magasin, $this->magasinier);
        $comptes = LigneInventaire::query()->where('inventaire_id', $sansEcart->id)->get()->mapWithKeys(fn (LigneInventaire $l) => [$l->id => (string) $l->theorique])->all();
        $stock->saisirComptes($sansEcart, $comptes, $this->magasinier);
        $this->assertSame(Inventaire::VALIDE, $stock->soumettreInventaire($sansEcart, $this->magasinier)->statut);
        $this->assertSame(1, DemandeValidation::query()->count());
    }

    public function test_ges_01_05_ecrans_export_et_droits(): void
    {
        $ballon = $this->ballon();
        $this->acheter($ballon, 4);

        $this->connecter($this->magasinier, $this->entite);
        $this->get(route('stock'))->assertOk()->assertSee('Ballon')->assertSee('4 pièces');
        Livewire::test(EcranStock::class)
            ->call('ouvrirMouvement', 'sortie')
            ->set('mouvement.article_id', (string) $ballon->id)
            ->set('mouvement.quantite', '5')
            ->call('enregistrerSortie')
            ->assertHasErrors('panneau')
            ->assertSee('Il reste 4 ballons disponibles');
        Livewire::test(EcranStock::class)->call('ouvrirInventaire')->assertRedirect();
        $inventaire = Inventaire::query()->sole();
        Livewire::test(FicheInventaire::class, ['inventaire' => $inventaire->id])
            ->set('comptes.'.LigneInventaire::query()->where('inventaire_id', $inventaire->id)->value('id'), '4')
            ->call('terminer')->assertHasNoErrors();
        $this->assertSame(Inventaire::VALIDE, $inventaire->fresh()->statut);

        $this->get(route('stock.export', ['magasin' => $this->magasin->id]))->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $this->connecter($this->directeur, $this->entite);
        $this->get(route('stock'))->assertOk();
        Livewire::test(EcranStock::class)->call('ouvrirMouvement', 'entree')->assertForbidden();

        $this->connecter($this->creerUtilisateur($this->entite, 'secretaire', ['doit_changer_mdp' => false]), $this->entite);
        $this->get(route('stock'))->assertForbidden();
    }
}
