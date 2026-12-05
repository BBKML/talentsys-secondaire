<?php

namespace Tests\Feature\Gestion;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Gestion\Enums\TypeMouvementStock;
use App\Domaine\Gestion\Modeles\Article;
use App\Domaine\Gestion\Modeles\LignePret;
use App\Domaine\Gestion\Modeles\Magasin;
use App\Domaine\Gestion\Modeles\MouvementStock;
use App\Domaine\Gestion\Modeles\Pret;
use App\Domaine\Gestion\Services\Prets;
use App\Domaine\Gestion\Services\Stock;
use App\Domaine\Pedagogie\Services\Personnels;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Livewire\Eleves\FicheEleve;
use App\Livewire\Gestion\Prets as EcranPrets;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Eleves\ElevesTestCase;

/**
 * GES-04 (v1.1, L9) : prêts de matériel. CA-GES-01 : prêter 5 ballons quand 4 sont disponibles est
 * refusé (« Il reste 4 ballons disponibles ») ; CA-GES-02 : 10 prêtés, 9 rendus en bon état et 1 perdu,
 * le prêt est clôturé et le stock compte 1 ballon de moins ; RG-GES-02 : enseignant responsable
 * toujours renseigné ; RG-GES-03 : clôture quand tout est rendu ou perdu, perte avec motif.
 */
class PretsTest extends ElevesTestCase
{
    private User $magasinier;

    private User $prof;

    private User $autreProf;

    private Magasin $magasin;

    private Article $ballon;

    private Inscription $awa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-10-15 09:00'));
        $this->magasinier = $this->creerUtilisateur($this->entite, 'magasinier', ['doit_changer_mdp' => false]);
        $personnels = app(Personnels::class);
        $kone = $personnels->creer(['nom' => 'Koné', 'prenoms' => 'Ali', 'telephone' => '0102020204', 'sexe' => 'M', 'fonction' => 'enseignant', 'statut_contrat' => 'permanent', 'charge_statutaire' => '18'], []);
        $diallo = $personnels->creer(['nom' => 'Diallo', 'prenoms' => 'Awa', 'telephone' => '0102020205', 'sexe' => 'F', 'fonction' => 'enseignant', 'statut_contrat' => 'permanent', 'charge_statutaire' => '18'], []);
        $this->prof = $this->creerUtilisateur($this->entite, 'enseignant', ['doit_changer_mdp' => false, 'personnel_id' => $kone->id]);
        $this->autreProf = $this->creerUtilisateur($this->entite, 'enseignant', ['doit_changer_mdp' => false, 'personnel_id' => $diallo->id]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $stock = app(Stock::class);
        $this->magasin = $stock->creerMagasin('Magasin EPS', $this->magasinier);
        $this->ballon = $stock->enregistrerArticle(null, ['categorie' => 'eps', 'libelle' => 'Ballon', 'pretable' => true], $this->magasinier);
        $this->awa = $this->inscrire();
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

    private function approvisionner(int $quantite): void
    {
        app(Stock::class)->entree($this->magasin, $this->ballon, TypeMouvementStock::Don, $quantite, [], $this->magasinier);
    }

    /** @param  array<string, mixed>  $donnees */
    private function preter(int $quantite, array $donnees = [], ?User $auteur = null): Pret
    {
        return app(Prets::class)->preter($this->magasin, $donnees + [
            'emprunteur_type' => 'personnel', 'personnel_id' => $this->prof->personnel_id, 'retour_prevu_le' => '2026-10-15T11:00',
        ], [$this->ballon->id => (string) $quantite], $auteur ?? $this->magasinier);
    }

    public function test_ca_ges_01_preter_plus_que_le_disponible_est_refuse(): void
    {
        $this->approvisionner(4);
        $this->refus(fn () => $this->preter(5), 'Il reste 4 ballons disponibles');
        $this->assertSame(0, Pret::query()->count(), 'Rien n’est enregistré quand le prêt est refusé.');
        $this->assertSame(4, app(Stock::class)->disponible($this->ballon, $this->magasin));

        // Un article non prêtable ne se prête pas.
        $craie = app(Stock::class)->enregistrerArticle(null, ['categorie' => 'fournitures', 'libelle' => 'Boîte de craie'], $this->magasinier);
        $this->refus(fn () => app(Prets::class)->preter($this->magasin, ['emprunteur_type' => 'personnel', 'personnel_id' => $this->prof->personnel_id, 'retour_prevu_le' => '2026-10-15T11:00'],
            [$craie->id => '1'], $this->magasinier), 'ne se prête pas');
        $this->refus(fn () => $this->preter(2, ['retour_prevu_le' => '2026-10-15T08:00']), 'après la sortie');

        $pret = $this->preter(4);
        $this->assertSame($this->prof->personnel_id, $pret->enseignant_responsable_id, 'L’enseignant qui emprunte est responsable par défaut.');
        $this->assertSame(0, app(Stock::class)->disponible($this->ballon, $this->magasin));
        $this->assertSame(-4, MouvementStock::query()->where('type', 'pret')->sole()->quantite);
    }

    public function test_ca_ges_02_et_rg_ges_03_retour_partiel_perte_et_cloture(): void
    {
        $this->approvisionner(12);
        $pret = $this->preter(10);
        $ligne = LignePret::query()->where('pret_id', $pret->id)->sole();
        $prets = app(Prets::class);

        $this->refus(fn () => $prets->rendre($pret, [$ligne->id => ['bon' => '11']], null, $this->magasinier), '10 encore en prêt');
        $this->refus(fn () => $prets->rendre($pret, [], null, $this->magasinier), 'Indiquez ce qui est rendu');

        // Retour en deux fois : 6 d'abord, puis 3 bons et 1 perdu.
        $this->travelTo(CarbonImmutable::parse('2026-10-15 11:05'));
        $pret = $prets->rendre($pret, [$ligne->id => ['bon' => '5', 'abime' => '1']], null, $this->magasinier);
        $this->assertSame(Pret::EN_COURS, $pret->statut);
        $this->assertSame(8, app(Stock::class)->disponible($this->ballon, $this->magasin));
        $this->refus(fn () => $prets->rendre($pret, [$ligne->id => ['bon' => '3', 'perdu' => '1']], '', $this->magasinier), 'motif de la perte');
        $pret = $prets->rendre($pret, [$ligne->id => ['bon' => '3', 'perdu' => '1']], 'Ballon tombé dans le caniveau', $this->magasinier);

        $this->assertSame(Pret::CLOTURE, $pret->statut);
        $this->assertNotNull($pret->cloture_le);
        $this->assertSame(11, app(Stock::class)->disponible($this->ballon, $this->magasin), 'Le stock final compte 1 ballon de moins qu’avant le prêt.');
        $ligne->refresh();
        $this->assertSame([8, 1, 1], [$ligne->rendu_bon, $ligne->rendu_abime, $ligne->perdu]);
        $perte = MouvementStock::query()->where('type', 'perte')->sole();
        $this->assertSame(-1, $perte->quantite);
        $this->assertStringContainsString('caniveau', (string) $perte->motif);
        $this->assertSame($ligne->id, $perte->pret_ligne_id);
        $this->refus(fn () => $prets->rendre($pret, [$ligne->id => ['bon' => '1']], null, $this->magasinier), 'déjà clôturé');
    }

    public function test_rg_ges_02_un_pret_a_un_eleve_porte_un_enseignant_responsable(): void
    {
        $this->approvisionner(5);
        $this->refus(fn () => $this->preter(2, ['emprunteur_type' => 'eleve', 'inscription_id' => $this->awa->id]), 'responsabilité d’un enseignant');
        $pret = $this->preter(2, ['emprunteur_type' => 'eleve', 'inscription_id' => $this->awa->id, 'enseignant_responsable_id' => $this->prof->personnel_id]);
        $this->assertSame($this->prof->personnel_id, $pret->enseignant_responsable_id);
        $this->assertSame($this->awa->id, MouvementStock::query()->where('type', 'pret')->sole()->inscription_id);

        // Liste des non rendus : retards en tête ; historique par élève ; fiche de l'élève.
        $this->preter(1, ['retour_prevu_le' => '2026-10-15T10:00']);
        $this->travelTo(CarbonImmutable::parse('2026-10-15 10:30'));
        $enCours = app(Prets::class)->enCours($this->magasinier);
        $this->assertCount(2, $enCours);
        $this->assertTrue($enCours->first()->enRetard());
        $this->assertSame([$pret->id], app(Prets::class)->historique($this->magasinier, ['inscription_id' => $this->awa->id])->pluck('id')->all());
        $this->assertCount(2, app(Prets::class)->historique($this->magasinier, ['article_id' => $this->ballon->id]));

        $this->connecter($this->secretaire, $this->entite);
        Livewire::test(FicheEleve::class, ['eleve' => $this->awa->eleve_id])->assertSee('Prêts en cours')->assertSee('2 × Ballon');
    }

    public function test_ges_04_un_enseignant_ne_gere_que_ses_prets(): void
    {
        $this->approvisionner(6);
        $sien = $this->preter(2, [], $this->prof);
        $this->refus(fn () => $this->preter(1, ['personnel_id' => $this->autreProf->personnel_id], $this->prof), 'emprunteur ou l’enseignant responsable');
        $autre = $this->preter(1, ['personnel_id' => $this->autreProf->personnel_id]);

        $this->assertSame([$sien->id], app(Prets::class)->enCours($this->prof)->pluck('id')->all());
        $this->assertCount(2, app(Prets::class)->enCours($this->magasinier));
        $ligne = LignePret::query()->where('pret_id', $autre->id)->sole();
        $this->refus(fn () => app(Prets::class)->rendre($autre, [$ligne->id => ['bon' => '1']], null, $this->prof), 'vos prêts');
        $ligne = LignePret::query()->where('pret_id', $sien->id)->sole();
        $this->assertSame(Pret::CLOTURE, app(Prets::class)->rendre($sien, [$ligne->id => ['bon' => '2']], null, $this->prof)->statut);
    }

    public function test_ges_04_ecran_et_droits(): void
    {
        $this->approvisionner(4);
        $this->connecter($this->magasinier, $this->entite);
        $this->get(route('prets'))->assertOk()->assertSee('Prêts de matériel');
        Livewire::test(EcranPrets::class)
            ->call('ouvrirPret')
            ->set('pret.personnel_id', (string) $this->prof->personnel_id)
            ->set('quantites.'.$this->ballon->id, '5')
            ->call('preter')
            ->assertHasErrors('panneau')
            ->assertSee('Il reste 4 ballons disponibles');
        Livewire::test(EcranPrets::class)
            ->call('ouvrirPret')
            ->set('pret.personnel_id', (string) $this->prof->personnel_id)
            ->set('quantites.'.$this->ballon->id, '3')
            ->call('preter')
            ->assertHasNoErrors();
        $pret = Pret::query()->sole();
        Livewire::test(EcranPrets::class)->call('ouvrirRetour', $pret->id)->call('rendre')->assertHasNoErrors();
        $this->assertSame(Pret::CLOTURE, $pret->fresh()->statut);

        $this->connecter($this->autreProf, $this->entite);
        $this->get(route('prets'))->assertOk()->assertSee('Aucun prêt en cours');
        Livewire::test(EcranPrets::class)->call('ouvrirRetour', $pret->id)->assertForbidden();

        $this->connecter($this->creerUtilisateur($this->entite, 'secretaire', ['doit_changer_mdp' => false]), $this->entite);
        $this->get(route('prets'))->assertForbidden();
    }
}
