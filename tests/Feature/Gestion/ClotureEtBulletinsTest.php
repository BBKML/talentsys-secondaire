<?php

namespace Tests\Feature\Gestion;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Gestion\Modeles\BulletinPaie;
use App\Domaine\Gestion\Modeles\Contrat;
use App\Domaine\Gestion\Services\Contrats;
use App\Domaine\Gestion\Services\Paie;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Livewire\Gestion\PersonnelPaie;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * Contrat clôturé en retard (demande du client du 14/12/2026) : les bulletins encore en préparation
 * après la date de fin ne doivent ni rester dans la liste du mois, ni pouvoir être validés et payés.
 */
class ClotureEtBulletinsTest extends EvaluationsTestCase
{
    private User $comptable;

    private User $directeur;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stockageIsole();
        $this->comptable = $this->creerUtilisateur($this->entite, 'comptable', ['doit_changer_mdp' => false]);
        $this->directeur = $this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $this->travelTo(CarbonImmutable::parse('2026-11-20 10:00'));
    }

    /** Mme Kouassi, permanente depuis 2025 : 250 000 F de base, sans date de fin. */
    private function contratKouassi(): Contrat
    {
        return app(Contrats::class)->enregistrer($this->kouassi, null, [
            'type' => 'permanent', 'date_debut' => '2025-09-01', 'salaire_base' => '250000', 'parts_fiscales' => '1',
        ], $this->comptable);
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

    private function bulletin(string $mois): ?BulletinPaie
    {
        return BulletinPaie::query()->where('personnel_id', $this->kouassi->id)->where('mois', $mois)->orderByDesc('version')->first();
    }

    public function test_les_bulletins_en_preparation_apres_la_fin_disparaissent_a_la_cloture(): void
    {
        $contrat = $this->contratKouassi();
        $paie = app(Paie::class);
        foreach (['2026-09', '2026-10', '2026-11'] as $mois) {
            $paie->preparerSalaires($mois, $this->comptable);
        }
        $this->assertSame(31, $this->bulletin('2026-10')->elements['jours']);

        $novembre = $this->bulletin('2026-11');

        // Clôture oubliée, faite le 20 novembre avec la vraie date de départ : le 15 octobre.
        $resultat = app(Contrats::class)->cloturer($contrat, Contrat::TERMINE, '2026-10-15', null, $this->comptable);
        $this->assertSame(['enlevees' => 1, 'recalculees' => 1, 'a_rectifier' => 0], $resultat['fiches']);

        // Septembre ne bouge pas ; octobre est recalculé au prorata (15 jours) ; novembre n'a plus de bulletin.
        $this->assertSame(30, $this->bulletin('2026-09')->elements['jours']);
        $octobre = $this->bulletin('2026-10');
        $this->assertSame([15, 31, BulletinPaie::BROUILLON], [$octobre->elements['jours'], $octobre->elements['jours_mois'], $octobre->statut]);
        $this->assertNull($this->bulletin('2026-11'));
        $this->assertTrue($paie->fichesDuMois('2026-11', $this->directeur, false)->isEmpty());
        // La fiche enlevée reste tracée dans le journal d'audit.
        $this->assertTrue(DB::table('journal_audit')->where('sujet_type', 'bulletin_paie')->where('sujet_id', $novembre->id)->where('action', 'suppression')->exists());
        // Préparer de nouveau novembre ne la recrée pas.
        $this->assertSame(['preparees' => 0, 'figees' => 0, 'enlevees' => 0], $paie->preparerSalaires('2026-11', $this->comptable));
        $this->assertNull($this->bulletin('2026-11'));
    }

    public function test_les_fiches_deja_validees_ne_bougent_pas_et_sont_signalees(): void
    {
        $contrat = $this->contratKouassi();
        $paie = app(Paie::class);
        foreach (['2026-09', '2026-10', '2026-11'] as $mois) {
            $paie->preparerSalaires($mois, $this->comptable);
            $paie->valider($this->bulletin($mois), $this->directeur);
        }

        // Septembre est dû en entier ; octobre a été validé pour 31 jours au lieu de 15 ; novembre n'était pas dû.
        $resultat = app(Contrats::class)->cloturer($contrat, Contrat::TERMINE, '2026-10-15', null, $this->comptable);
        $this->assertSame(['enlevees' => 0, 'recalculees' => 0, 'a_rectifier' => 2], $resultat['fiches']);
        foreach (['2026-09', '2026-10', '2026-11'] as $mois) {
            $this->assertSame(BulletinPaie::VALIDE, $this->bulletin($mois)->statut, "Fiche de $mois figée (RG-GES-05).");
        }
        $this->assertSame(31, $this->bulletin('2026-10')->elements['jours']);

        // Le rectificatif de novembre ramène la fiche à zéro, et se valide malgré la fin du contrat.
        $rectificatif = $paie->rectifier($this->bulletin('2026-11'), 'Départ le 15 octobre', $this->comptable);
        $this->assertSame([0, 0], [$rectificatif->elements['jours'], $rectificatif->brut]);
        $this->assertSame(BulletinPaie::VALIDE, $paie->valider($rectificatif, $this->directeur)->statut);
    }

    public function test_une_fiche_restee_d_avant_la_correction_ne_se_valide_pas_et_s_enleve(): void
    {
        $contrat = $this->contratKouassi();
        $paie = app(Paie::class);
        $paie->preparerSalaires('2026-11', $this->comptable);
        // Contrat clôturé avant cette correction : la fiche de novembre est restée en préparation.
        $contrat->forceFill(['statut' => Contrat::TERMINE, 'cloture_le' => '2026-10-15', 'cloture_par' => $this->comptable->id])->save();

        $this->refus(fn () => $paie->valider($this->bulletin('2026-11'), $this->directeur), 'a pris fin le 15/10/2026, avant ce mois');
        $this->assertSame(['preparees' => 0, 'figees' => 0, 'enlevees' => 1], $paie->preparerSalaires('2026-11', $this->comptable));
        $this->assertNull($this->bulletin('2026-11'));
    }

    public function test_l_onglet_fins_de_contrat_montre_aussi_les_contrats_clotures(): void
    {
        $kouassi = $this->contratKouassi();
        app(Contrats::class)->enregistrer($this->bamba, null, ['type' => 'temporaire', 'date_debut' => '2026-09-01', 'date_fin' => '2026-11-30', 'salaire_base' => '200000'], $this->comptable);
        app(Contrats::class)->cloturer($kouassi, Contrat::RESILIE, '2026-11-14', 'Démission', $this->comptable);
        $this->connecter($this->comptable, $this->entite);

        // À traiter d'abord (le temporaire qui finit dans 10 jours), puis le contrat résilié, avec sa date et son motif.
        $this->get(route('personnel-paie', ['onglet' => 'echeances']))->assertOk()
            ->assertSeeInOrder(['À renouveler ou à clôturer', $this->bamba->nomComplet(), 'Dans 10 jour(s)',
                'Terminés ou résiliés', $this->kouassi->nomComplet(), '14/11/2026', 'Résilié', 'Démission']);
    }

    public function test_l_ecran_dit_ce_que_la_cloture_a_fait_des_fiches(): void
    {
        $contrat = $this->contratKouassi();
        foreach (['2026-10', '2026-11'] as $mois) {
            app(Paie::class)->preparerSalaires($mois, $this->comptable);
        }
        $this->connecter($this->comptable, $this->entite);

        Livewire::test(PersonnelPaie::class)
            ->call('ouvrirCloture', $contrat->id)->set('cloture.date', '2026-10-15')->call('cloturer')
            ->assertHasNoErrors()
            ->assertDispatched('notifier', fn (string $nom, array $parametres) => $parametres['message']
                === 'Contrat clôturé. 1 fiche(s) de paie en préparation après la date de fin enlevée(s). 1 fiche(s) en préparation recalculée(s) jusqu’à la date de fin.');
    }
}
