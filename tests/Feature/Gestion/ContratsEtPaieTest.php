<?php

namespace Tests\Feature\Gestion;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\EmploisDuTemps\Modeles\Creneau;
use App\Domaine\EmploisDuTemps\Services\EmploisDuTemps;
use App\Domaine\Enseignants\Services\HeuresEnseignants;
use App\Domaine\Finances\Enums\ModeReglement;
use App\Domaine\Finances\Modeles\Depense;
use App\Domaine\Gestion\Modeles\BulletinPaie;
use App\Domaine\Gestion\Modeles\Contrat;
use App\Domaine\Gestion\Services\Contrats;
use App\Domaine\Gestion\Services\Paie;
use App\Domaine\Pedagogie\Enums\StatutContrat;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Livewire\Gestion\PersonnelPaie;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * GES-06 (contrats, alerte à 30 jours, liste CNPS) et GES-07 (fiche des vacataires). CA-GES-03 : la
 * fiche égale les heures effectuées × le taux horaire ; RG-GES-05 : fiche validée figée, corrigée par
 * une fiche rectificative ; RG-GES-06 : contrats et salaires réservés au comptable et au directeur.
 * M. Bamba, vacataire, a maths en 6e 2 le mardi à 07:30 (55 minutes) en septembre 2026.
 */
class ContratsEtPaieTest extends EvaluationsTestCase
{
    private User $comptable;

    private User $directeur;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stockageIsole();
        $emplois = app(EmploisDuTemps::class);
        $emplois->creneauxHabituels($this->entite->id, $this->censeur);
        $creneau = Creneau::query()->orderBy('heure_debut')->first();
        $emploi = $emplois->creer(['libelle' => 'Emploi du temps 2026-2027', 'valide_du' => '2026-09-07'], $this->entite->id, $this->censeur);
        $emplois->placer($emploi, ['classe_id' => $this->sixieme2->id, 'matiere_id' => $this->maths->id, 'jour' => 2, 'creneau_id' => $creneau->id], $this->censeur);
        $emplois->publier($emploi, $this->censeur);
        $this->comptable = $this->creerUtilisateur($this->entite, 'comptable', ['doit_changer_mdp' => false]);
        $this->directeur = $this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $this->travelTo(CarbonImmutable::parse('2026-10-02 10:00'));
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

    /** Le censeur confirme les mardis de septembre donnés (55 minutes chacun). */
    private function confirmerMardis(string ...$jours): void
    {
        foreach ($jours as $jour) {
            app(HeuresEnseignants::class)->confirmer($this->entite->id, $this->bamba->id, $this->sixieme2->id, $this->maths->id, '2026-09-'.$jour, '07:30', $this->censeur);
        }
    }

    private function contratVacation(string $taux = '3000'): Contrat
    {
        return app(Contrats::class)->enregistrer($this->bamba, null, ['type' => 'vacation', 'date_debut' => '2026-09-01', 'date_fin' => '2027-07-31', 'taux_horaire' => $taux], $this->comptable);
    }

    private function ficheDeSeptembre(): BulletinPaie
    {
        return BulletinPaie::query()->where('personnel_id', $this->bamba->id)->where('mois', '2026-09')->orderByDesc('version')->firstOrFail();
    }

    public function test_ges_06_contrats_un_seul_actif_et_controles(): void
    {
        $contrats = app(Contrats::class);
        $this->refus(fn () => $contrats->enregistrer($this->kouassi, null, ['type' => 'permanent', 'date_debut' => '2026-09-01', 'salaire_base' => '250000'], $this->directeur), 'Seul le comptable');
        $this->refus(fn () => $contrats->enregistrer($this->kouassi, null, ['type' => 'permanent', 'date_debut' => '2026-09-01'], $this->comptable), 'salaire de base');
        $this->refus(fn () => $contrats->enregistrer($this->kouassi, null, ['type' => 'temporaire', 'date_debut' => '2026-09-01', 'salaire_base' => '150000'], $this->comptable), 'date de fin');
        $this->refus(fn () => $contrats->enregistrer($this->kouassi, null, ['type' => 'permanent', 'date_debut' => '2026-09-01', 'salaire_base' => '250 000,50'], $this->comptable), 'sans décimales');
        $this->refus(fn () => $contrats->enregistrer($this->kouassi, null, ['type' => 'permanent', 'date_debut' => '2026-09-01', 'salaire_base' => '250000', 'declare_cnps_le' => '2026-09-05'], $this->comptable), 'numéro CNPS');

        $permanent = $contrats->enregistrer($this->kouassi, null, ['type' => 'permanent', 'date_debut' => '2026-09-01', 'salaire_base' => '250 000', 'numero_cnps' => '1234567', 'declare_cnps_le' => '2026-09-05'], $this->comptable);
        $this->assertSame(250000, $permanent->salaire_base);
        $this->assertNull($permanent->taux_horaire);
        $this->refus(fn () => $contrats->enregistrer($this->kouassi, null, ['type' => 'temporaire', 'date_debut' => '2026-10-01', 'date_fin' => '2026-12-31', 'salaire_base' => '1'], $this->comptable), 'déjà un contrat en cours');

        // Le statut de la fiche du personnel suit le contrat : vacation = vacataire, temporaire = payé au mois.
        $vacation = $this->contratVacation();
        $this->assertSame(StatutContrat::Vacataire, $this->bamba->fresh()->statut_contrat);
        $contrats->cloturer($vacation, Contrat::RESILIE, '2026-09-30', 'Fin de la suppléance', $this->comptable);
        $this->refus(fn () => $contrats->cloturer($vacation, Contrat::TERMINE, '2026-09-30', null, $this->comptable), 'déjà clôturé');
        $contrats->enregistrer($this->bamba, null, ['type' => 'temporaire', 'date_debut' => '2026-10-01', 'date_fin' => '2027-06-30', 'salaire_base' => '180000'], $this->comptable);
        $this->assertSame(StatutContrat::Permanent, $this->bamba->fresh()->statut_contrat);
        $this->refus(fn () => $contrats->cloturer(Contrat::query()->where('statut', 'actif')->where('personnel_id', $this->bamba->id)->sole(), Contrat::RESILIE, '2026-10-15', '', $this->comptable), 'motif de la résiliation');

        // Liste des permanents déclarés à la CNPS (le temporaire n'y figure pas).
        $this->assertSame([$this->kouassi->id], $contrats->declaresCnps($this->directeur)->pluck('personnel_id')->all());
        $this->assertNotEmpty($contrats->excelCnps($this->directeur));
        $this->assertStringStartsWith('%PDF', $contrats->pdfCnps($this->directeur));
    }

    public function test_ges_06_alerte_trente_jours_avant_la_fin(): void
    {
        $contrats = app(Contrats::class);
        $contrats->enregistrer($this->kouassi, null, ['type' => 'temporaire', 'date_debut' => '2026-09-01', 'date_fin' => '2026-11-15', 'salaire_base' => '150000'], $this->comptable);
        $this->assertCount(0, $contrats->aEcheance($this->comptable));
        $this->assertSame(0, $contrats->signalerEcheances());

        $this->travelTo(CarbonImmutable::parse('2026-10-16 07:30'));
        $this->assertCount(1, $contrats->aEcheance($this->directeur));
        $this->artisan('talensys:contrats-echeance')->assertSuccessful()->expectsOutputToContain('1 contrat(s) signalé(s)');
        $this->assertSame(1, $this->comptable->notifications()->count());
        $this->assertSame(1, $this->directeur->notifications()->count());
        $this->assertSame(0, $this->censeur->notifications()->count(), 'RG-GES-06 : le censeur n’est pas prévenu.');
        $this->assertStringContainsString('se termine le 15/11/2026', (string) $this->directeur->notifications()->first()?->data['texte']);
        $this->assertSame(0, $contrats->signalerEcheances(), 'Une seule alerte par contrat.');

        // Échu sans clôture : reste dans la liste, à clôturer. Page d'accueil du directeur.
        $this->travelTo(CarbonImmutable::parse('2026-11-20 09:00'));
        $this->assertSame(-5, $contrats->aEcheance($this->comptable)->sole()->joursRestants());
        $this->connecter($this->directeur, $this->entite);
        $this->get(route('accueil'))->assertOk()->assertSee('1 contrat du personnel se termine dans 30 jours ou moins');
    }

    public function test_ca_ges_03_fiche_du_vacataire_heures_fois_taux(): void
    {
        $this->contratVacation('3000');
        $this->confirmerMardis('08', '15', '22', '29');
        $paie = app(Paie::class);
        $this->refus(fn () => $paie->preparerVacations('2026-09', $this->directeur), 'Seul le comptable');
        $this->refus(fn () => $paie->preparerVacations('2026-11', $this->comptable), 'n’a pas commencé');

        $this->assertSame(['preparees' => 1, 'figees' => 0, 'enlevees' => 0], $paie->preparerVacations('2026-09', $this->comptable));
        $fiche = $this->ficheDeSeptembre();
        // 4 séances de 55 minutes = 3,67 h ; 220 min × 3 000 F / 60 = 11 000 F.
        $this->assertSame('3.67', $fiche->heures);
        $this->assertSame(11000, $fiche->brut);
        $this->assertSame(11000, $fiche->net);
        $this->assertEquals(['nature' => 'vacation', 'minutes' => 220, 'seances' => 4, 'taux_horaire' => 3000, 'retenues' => []], $fiche->elements);

        // Retenues : déduites du net ; jamais au-delà du brut.
        $fiche = $paie->ajouterRetenue($fiche, 'Avance du 15 septembre', '2 500', $this->comptable);
        $this->assertSame([11000, 8500], [$fiche->brut, $fiche->net]);
        $this->refus(fn () => $paie->ajouterRetenue($fiche, 'Trop', '9000', $this->comptable), 'dépassent le montant brut');
        $this->refus(fn () => $paie->ajouterRetenue($fiche, '', '100', $this->comptable), 'motif de la retenue');

        // Re-préparer garde les retenues et suit les heures (aucune heure de plus ici).
        $paie->preparerVacations('2026-09', $this->comptable);
        $this->assertSame(8500, $this->ficheDeSeptembre()->net);
        $this->assertSame(1, BulletinPaie::query()->count());
        $fiche = $paie->retirerRetenue($this->ficheDeSeptembre(), 0, $this->comptable);
        $this->assertSame(11000, $fiche->net);
    }

    public function test_rg_ges_05_validation_figee_paiement_en_depense_et_rectificatif(): void
    {
        $this->contratVacation('3000');
        $this->confirmerMardis('08', '15', '22');
        $paie = app(Paie::class);
        $paie->preparerVacations('2026-09', $this->comptable);
        $fiche = $this->ficheDeSeptembre();
        $this->assertSame(8250, $fiche->net);

        $this->refus(fn () => $paie->payer($fiche, ModeReglement::Banque, $this->comptable), 'doit valider la fiche');
        $this->refus(fn () => $paie->valider($fiche, $this->comptable), 'Seul le directeur');
        $fiche = $paie->valider($fiche, $this->directeur);
        $this->assertSame(BulletinPaie::VALIDE, $fiche->statut);
        $this->assertSame(hash('sha256', (string) Storage::disk('local')->get((string) $fiche->pdf_chemin)), $fiche->empreinte_sha256);
        $this->assertStringStartsWith('%PDF', $paie->contenu($fiche, $this->directeur));
        $this->refus(fn () => $paie->ajouterRetenue($fiche, 'Oubli', '100', $this->comptable), 'figée');
        $this->refus(fn () => $paie->valider($fiche, $this->directeur), 'déjà validée');

        // Une séance confirmée en retard ne touche pas la fiche figée.
        $this->confirmerMardis('29');
        $this->assertSame(['preparees' => 0, 'figees' => 1, 'enlevees' => 0], $paie->preparerVacations('2026-09', $this->comptable));
        $this->assertSame(8250, $fiche->fresh()->net);

        // Paiement : une dépense « Rémunération des vacataires » du net.
        $fiche = $paie->payer($fiche, ModeReglement::Banque, $this->comptable);
        $this->assertSame(BulletinPaie::PAYE, $fiche->statut);
        $depense = Depense::query()->with('categorie')->findOrFail($fiche->depense_id);
        $this->assertSame([8250, 'Rémunération des vacataires', $this->bamba->nomComplet()], [$depense->montant, $depense->categorie->libelle, $depense->beneficiaire]);
        $this->refus(fn () => $paie->payer($fiche, ModeReglement::Banque, $this->comptable), 'déjà payée');

        // Rectificatif : nouvelle version recalculée (4 séances), la fiche payée reste telle quelle jusqu'à sa validation.
        $this->refus(fn () => $paie->rectifier($fiche, '', $this->comptable), 'motif de la rectification');
        $rectificatif = $paie->rectifier($fiche, 'Séance du 29 confirmée après la paie', $this->comptable);
        $this->assertSame([2, $fiche->id, 11000, BulletinPaie::BROUILLON], [$rectificatif->version, $rectificatif->remplace_id, $rectificatif->net, $rectificatif->statut]);
        $this->refus(fn () => $paie->rectifier($fiche, 'Encore une fois', $this->comptable), 'déjà en préparation');
        $this->assertSame(BulletinPaie::PAYE, $fiche->fresh()->statut);
        $paie->valider($rectificatif, $this->directeur);
        $this->assertSame(BulletinPaie::REMPLACE, $fiche->fresh()->statut);
        $this->assertSame([$rectificatif->id], $paie->fichesDuMois('2026-09', $this->directeur)->pluck('id')->all());

        // Seule la différence est versée.
        $rectificatif = $paie->payer($rectificatif->fresh(), ModeReglement::Banque, $this->comptable);
        $this->assertSame(2750, Depense::query()->findOrFail($rectificatif->depense_id)->montant);
    }

    public function test_rg_ges_06_reserve_au_comptable_et_au_directeur(): void
    {
        $contrat = app(Contrats::class)->enregistrer($this->kouassi, null, ['type' => 'permanent', 'date_debut' => '2026-09-01', 'salaire_base' => '987654'], $this->comptable);
        $contrat->update(['salaire_base' => 987655]);

        // Le journal d'audit, lu par l'administrateur, ne porte aucun montant.
        $journal = DB::table('journal_audit')->where('sujet_type', 'contrat')->get();
        $this->assertNotEmpty($journal);
        $this->assertStringNotContainsString('98765', $journal->toJson());

        foreach (['censeur' => $this->censeur, 'secretaire' => $this->secretaire, 'administrateur' => $this->creerUtilisateur($this->entite, 'administrateur', ['doit_changer_mdp' => false])] as $role => $compte) {
            $this->connecter($compte, $this->entite);
            $this->get(route('personnel-paie'))->assertForbidden();
            $this->get(route('personnel-paie.cnps.excel'))->assertForbidden();
            $this->refus(fn () => app(Contrats::class)->liste($compte), 'réservés au comptable et au directeur');
            $this->refus(fn () => app(Paie::class)->fichesDuMois('2026-09', $compte), 'réservée au comptable et au directeur');
        }

        $this->connecter($this->directeur, $this->entite);
        $this->get(route('personnel-paie'))->assertOk()->assertSee('KOUASSI Awa')->assertSee("987\u{202F}655");
        Livewire::test(PersonnelPaie::class)->call('nouveauContrat')->assertForbidden();
    }

    public function test_ecran_contrat_fiche_et_validation(): void
    {
        $this->confirmerMardis('08', '15');
        $this->connecter($this->comptable, $this->entite);
        Livewire::test(PersonnelPaie::class)
            ->call('nouveauContrat')
            ->set('contrat.personnel_id', (string) $this->bamba->id)
            ->set('contrat.type', 'vacation')
            ->set('contrat.date_debut', '2026-09-01')
            ->call('enregistrerContrat')
            ->assertHasErrors('panneau')->assertSee('taux horaire')
            ->set('contrat.taux_horaire', '2400')
            ->call('enregistrerContrat')
            ->assertHasNoErrors()->assertSet('panneau', null);

        $ecran = Livewire::test(PersonnelPaie::class, ['onglet' => 'vacations', 'mois' => '2026-09'])->call('preparer')->assertSee('BAMBA Ali');
        $fiche = $this->ficheDeSeptembre();
        $this->assertSame(4400, $fiche->net, '110 min × 2 400 F / 60.');
        $ecran->call('ouvrirFiche', $fiche->id)->set('retenue.libelle', 'Avance')->set('retenue.montant', '400')->call('ajouterRetenue')
            ->assertHasNoErrors()->assertSee('Avance')->assertDontSee('Valider la fiche');
        $this->assertSame(4000, $fiche->fresh()->net);

        $this->connecter($this->directeur, $this->entite);
        $this->get(route('accueil'))->assertSee('1 fiche de paie à valider');
        Livewire::test(PersonnelPaie::class, ['onglet' => 'vacations', 'mois' => '2026-09'])
            ->call('ouvrirFiche', $fiche->id)->call('valider')->assertHasNoErrors()->assertSee('Imprimer la fiche');
        $this->get(route('personnel-paie.fiche', $fiche->id))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->connecter($this->comptable, $this->entite);
        Livewire::test(PersonnelPaie::class, ['onglet' => 'vacations', 'mois' => '2026-09'])
            ->call('ouvrirFiche', $fiche->id)->set('modeReglement', 'banque')->call('payer')->assertHasNoErrors();
        $this->assertSame(BulletinPaie::PAYE, $fiche->fresh()->statut);
    }
}
