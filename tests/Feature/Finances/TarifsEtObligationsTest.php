<?php

namespace Tests\Feature\Finances;

use App\Domaine\Eleves\Enums\Regime;
use App\Domaine\Eleves\Enums\StatutAffectation;
use App\Domaine\Eleves\Enums\TypeDepart;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Services\Inscriptions;
use App\Domaine\Eleves\Services\Mouvements;
use App\Domaine\Finances\Enums\EtatEcheance;
use App\Domaine\Finances\Modeles\Echeance;
use App\Domaine\Finances\Modeles\GrilleTarifaire;
use App\Domaine\Finances\Modeles\Obligation;
use App\Domaine\Finances\Modeles\TypeFrais;
use App\Domaine\Finances\Services\ApercuFrais;
use App\Domaine\Finances\Services\Obligations;
use App\Domaine\Finances\Services\PlansPaiement;
use App\Domaine\Finances\Services\SessionsCaisse;
use App\Domaine\Finances\Services\Tarifs;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Serie;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Support\Montant;
use App\Livewire\Finances\Caisse;
use App\Livewire\Finances\EcartsGrille;
use App\Livewire\Finances\GrillesTarifaires;
use App\Livewire\Finances\PlansPaiement as EcranPlans;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Feature\Eleves\ElevesTestCase;

/** FIN-01 à FIN-04, RG-FIN-02, RG-FIN-03, D11 / RG-FIN-14 : tarifs, plans, obligations, échéances. */
class TarifsEtObligationsTest extends ElevesTestCase
{
    private function type(string $code): TypeFrais
    {
        return TypeFrais::query()->where('code', $code)->firstOrFail();
    }

    private function niveau(string $code): Niveau
    {
        return Niveau::query()->where('code', $code)->firstOrFail();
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

    /** @return array<string, list<array{libelle: string, date: string, montant: int, etat: string}>> échéances par code de frais */
    private function echeancier(Inscription $inscription): array
    {
        return Obligation::query()->with(['echeances', 'typeFrais'])->where('inscription_id', $inscription->id)->get()
            ->mapWithKeys(fn (Obligation $o) => [$o->typeFrais->code => $o->echeances->map(fn (Echeance $e) => [
                'libelle' => $e->libelle, 'date' => $e->date_limite->toDateString(), 'montant' => $e->montant, 'etat' => $e->etat->value,
            ])->all()])->all();
    }

    /** Scolarité de 6e en trois tranches : 40 % au 15/09, 30 % au 15/12, 30 % au 15/03. */
    private function planScolarite6e(): void
    {
        app(PlansPaiement::class)->enregistrer($this->annee, $this->type('SCO'), $this->niveau('6e'), [
            ['libelle' => '1re tranche', 'date_limite' => '2026-09-15', 'pourcentage' => '40'],
            ['libelle' => '2e tranche', 'date_limite' => '2026-12-15', 'pourcentage' => '30'],
            ['libelle' => '3e tranche', 'date_limite' => '2027-03-15', 'pourcentage' => '30'],
        ]);
    }

    public function test_la_ligne_la_plus_precise_s_applique(): void
    {
        $tleD = Serie::query()->where('code', 'D')->firstOrFail();
        app(Tarifs::class)->enregistrer($this->annee, $this->type('SCO'), [
            ['montant' => '150 000'],
            ['niveau_id' => $this->niveau('6e')->id, 'montant' => '120000'],
            ['niveau_id' => $this->niveau('6e')->id, 'statut_affectation' => 'affecte', 'montant' => '60000'],
            ['niveau_id' => $this->niveau('Tle')->id, 'serie_id' => $tleD->id, 'statut_affectation' => 'non_affecte', 'montant' => '200000'],
            ['niveau_id' => $this->niveau('Tle')->id, 'serie_id' => $tleD->id, 'statut_affectation' => 'non_affecte', 'regime' => 'interne', 'montant' => '260000'],
        ]);
        $scolarite = fn ($classe, StatutAffectation $statut, Regime $regime) => collect(app(Obligations::class)->fraisApplicables($classe, $statut, $regime))
            ->first(fn (array $f) => $f['type']->code === 'SCO')['montant'];

        $this->assertSame(120000, $scolarite($this->sixieme1, StatutAffectation::NonAffecte, Regime::Externe));
        $this->assertSame(60000, $scolarite($this->sixieme1, StatutAffectation::Affecte, Regime::Externe));
        $this->assertSame(200000, $scolarite($this->terminaleD, StatutAffectation::NonAffecte, Regime::DemiPensionnaire));
        $this->assertSame(260000, $scolarite($this->terminaleD, StatutAffectation::NonAffecte, Regime::Interne));
        $this->assertSame(150000, $scolarite($this->terminaleD, StatutAffectation::Affecte, Regime::Interne));

        // Deux lignes aux mêmes critères : refusé.
        $this->refus(fn () => app(Tarifs::class)->enregistrer($this->annee, $this->type('SCO'), [['montant' => 1], ['montant' => 2]]), 'mêmes critères');
    }

    public function test_un_tarif_obligatoire_manquant_bloque_l_inscription(): void
    {
        app(Tarifs::class)->enregistrer($this->annee, $this->type('INS'), [['niveau_id' => $this->niveau('6e')->id, 'montant' => 25000]]);

        $this->refus(fn () => $this->inscrire([], $this->terminaleD), 'Tarif d’inscription manquant pour Terminale D non affecté');
        $this->assertSame(0, Eleve::query()->count());
        $this->assertSame(0, Obligation::query()->count());

        // La 6e a son tarif : l'inscription passe.
        $this->inscrire();
        $this->assertSame(1, Eleve::query()->count());
    }

    public function test_l_inscription_cree_les_obligations_et_les_echeances(): void
    {
        $this->planScolarite6e();
        $this->travelTo(CarbonImmutable::parse('2026-10-01 09:00'));

        $inscription = $this->inscrire();

        // La 1re tranche, échue avant l'inscription, est due le jour de l'inscription.
        $this->assertSame([
            'INS' => [['libelle' => 'Inscription', 'date' => '2026-10-01', 'montant' => 25000, 'etat' => 'a_payer']],
            'SCO' => [
                ['libelle' => '1re tranche', 'date' => '2026-10-01', 'montant' => 60000, 'etat' => 'a_payer'],
                ['libelle' => '2e tranche', 'date' => '2026-12-15', 'montant' => 45000, 'etat' => 'a_payer'],
                ['libelle' => '3e tranche', 'date' => '2027-03-15', 'montant' => 45000, 'etat' => 'a_payer'],
            ],
        ], $this->echeancier($inscription));
        $this->assertSame([25000, 150000], Obligation::query()->orderBy('type_frais_id')->pluck('montant_brut')->all());
    }

    public function test_frais_facultatifs_et_mensualites(): void
    {
        $tarifs = app(Tarifs::class);
        $tarifs->enregistrer($this->annee, $this->type('CAN'), [['regime' => 'demi_pensionnaire', 'montant' => 15000]]);
        $tarifs->enregistrer($this->annee, $this->type('TRA'), [['montant' => 10000]]);
        $this->travelTo(CarbonImmutable::parse('2026-10-14 09:00'));

        // Demi-pensionnaire : la cantine est due d'office, chaque mois, le 10 (pas avant l'inscription).
        $demi = $this->inscrire(['regime' => 'demi_pensionnaire']);
        $cantine = $this->echeancier($demi)['CAN'];
        $this->assertCount(10, $cantine);
        $this->assertSame(['libelle' => 'Cantine – octobre 2026', 'date' => '2026-10-14', 'montant' => 15000, 'etat' => 'a_payer'], $cantine[0]);
        $this->assertSame(['libelle' => 'Cantine – juillet 2027', 'date' => '2027-07-10', 'montant' => 15000, 'etat' => 'a_payer'], $cantine[9]);
        $this->assertArrayNotHasKey('TRA', $this->echeancier($demi), 'Un frais facultatif sans lien avec le régime n’est pas imposé.');

        // Externe qui choisit le transport.
        $externe = $this->inscrire(['identite' => ['prenoms' => 'Ama', 'date_naissance' => '2014-06-01'], 'responsables' => [['telephone' => '0505050505']],
            'frais_facultatifs' => [$this->type('TRA')->id]]);
        $this->assertSame(['INS', 'SCO', 'TRA'], array_keys($this->echeancier($externe)));
        $this->assertSame(100000, Obligation::query()->where('inscription_id', $externe->id)->where('type_frais_id', $this->type('TRA')->id)->value('montant_brut'));
    }

    public function test_plans_de_paiement_controles(): void
    {
        $plans = app(PlansPaiement::class);
        $sco = $this->type('SCO');

        $this->refus(fn () => $plans->enregistrer($this->annee, $sco, null, [
            ['date_limite' => '2026-10-01', 'pourcentage' => '50'], ['date_limite' => '2027-01-01', 'pourcentage' => '40'],
        ]), 'totalisent 90 %');
        $this->refus(fn () => $plans->enregistrer($this->annee, $sco, null, [
            ['date_limite' => '2026-10-01', 'pourcentage' => '50'], ['date_limite' => '2027-01-01', 'montant' => '50000'],
        ]), 'ou toutes en montant');
        $this->refus(fn () => $plans->enregistrer($this->annee, $sco, null, [
            ['date_limite' => '2027-01-01', 'pourcentage' => '50'], ['date_limite' => '2026-10-01', 'pourcentage' => '50'],
        ]), 'doivent se suivre');
        // Audit du 26/12/2026 : lu en décimal exact ; « 1e1 » menait à une erreur de bcadd, « 33,333 » était arrondi en base.
        foreach (['1e1', '33,333', '0', '-10'] as $saisie) {
            $this->refus(fn () => $plans->enregistrer($this->annee, $sco, null, [
                ['date_limite' => '2026-10-01', 'pourcentage' => $saisie], ['date_limite' => '2027-01-01', 'pourcentage' => '50'],
            ]), 'deux décimales au plus');
        }
        $tiers = $plans->enregistrer($this->annee, $sco, $this->niveau('5e'), [
            ['date_limite' => '2026-10-01', 'pourcentage' => '33,33 %'], ['date_limite' => '2027-01-01', 'pourcentage' => '33.33'],
            ['date_limite' => '2027-03-01', 'pourcentage' => '33,34'],
        ]);
        $this->assertSame(['33.33', '33.33', '33.34'], $tiers->tranches->pluck('pourcentage')->map(fn ($p) => (string) $p)->all());

        // En montants : la dernière tranche reçoit le reste.
        $plan = $plans->enregistrer($this->annee, $sco, null, [
            ['libelle' => 'Rentrée', 'date_limite' => '2026-09-15', 'montant' => '100 000'],
            ['libelle' => 'Solde', 'date_limite' => '2027-01-15', 'montant' => '1'],
        ]);
        $this->assertSame([100000, 50000], array_column($plans->decouper(150000, $plan, CarbonImmutable::parse('2026-09-01')), 'montant'));
        $this->assertSame([80000], array_column($plans->decouper(80000, $plan, CarbonImmutable::parse('2026-09-01')), 'montant'));
    }

    public function test_reappliquer_la_grille_apres_apercu(): void
    {
        $this->planScolarite6e();
        $inscription = $this->inscrire();
        $sco = $this->type('SCO');

        // RG-FIN-03 : une grille modifiée ne change rien à ce qui est déjà dû…
        app(Tarifs::class)->enregistrer($this->annee, $sco, [['montant' => 165000]]);
        $obligation = Obligation::query()->where('inscription_id', $inscription->id)->where('type_frais_id', $sco->id)->sole();
        $this->assertSame(150000, $obligation->montant_brut);

        // … jusqu'à l'action explicite, après l'aperçu des écarts.
        $ecarts = app(Obligations::class)->ecartsGrille($this->annee);
        $this->assertCount(1, $ecarts);
        $this->assertSame([150000, 165000, null], [$ecarts[0]['actuel'], $ecarts[0]['nouveau'], $ecarts[0]['conflit']]);

        $this->assertSame(['appliques' => 1, 'ecartes' => 0], app(Obligations::class)->reappliquerGrille($this->annee, $this->secretaire));
        $this->assertSame([66000, 49500, 49500], $obligation->echeances()->pluck('montant')->all());
        $this->assertSame(165000, $obligation->refresh()->montant_brut);
        $this->assertSame([], app(Obligations::class)->ecartsGrille($this->annee));

        // Déjà réglé au-delà d'un tarif baissé : signalé, jamais appliqué.
        $obligation->echeances()->update(['montant_regle' => DB::raw('montant'), 'etat' => 'soldee']);
        app(Tarifs::class)->enregistrer($this->annee, $sco, [['montant' => 100000]]);
        $ecarts = app(Obligations::class)->ecartsGrille($this->annee);
        $this->assertStringContainsString('Déjà réglé', (string) $ecarts[0]['conflit']);
        $this->assertSame(['appliques' => 0, 'ecartes' => 1], app(Obligations::class)->reappliquerGrille($this->annee, $this->secretaire));
        $this->assertSame(165000, $obligation->refresh()->montant_brut);
    }

    /**
     * Demande du responsable du 17/12/2026 (10 frais, des centaines d'élèves) : ce qui change, une ligne
     * par frais ; puis une ligne par élève, avec recherche et filtres ; un tarif manquant dit une fois.
     */
    public function test_l_apercu_resume_par_frais_puis_liste_les_eleves(): void
    {
        $kouassi = $this->inscrire();
        $this->inscrire(['identite' => ['nom' => 'Traoré', 'prenoms' => 'Serge', 'sexe' => 'M']]);
        // Kouassi a déjà tout réglé de sa scolarité : la baisse ne s'applique pas à lui.
        Obligation::query()->where('inscription_id', $kouassi->id)->where('type_frais_id', $this->type('SCO')->id)->sole()
            ->echeances()->update(['montant_regle' => DB::raw('montant'), 'etat' => 'soldee']);
        $this->tarifsDeBase($this->annee, $this->entite, 30000, 100000);
        TypeFrais::query()->where('code', 'ASS')->update(['obligatoire' => true]);
        $f = fn (int $montant) => Montant::formater($montant);

        $this->connecter($this->creerUtilisateur($this->entite, 'comptable'), $this->entite);
        $ecran = Livewire::test(EcartsGrille::class)
            ->assertSeeInOrder(['Frais obligatoires sans prix', 'Assurance', '6e 1 (2 élèves)', 'Saisir les prix manquants'])
            ->assertSee('1 élève à vérifier')
            ->assertSeeInOrder(['Ce qui change', 'Appliquer 3 changements',
                'Inscription', $f(25000).' → '.$f(30000), '2', '+ '.$f(10000),
                'Scolarité', $f(150000).' → '.$f(100000), '1', '− '.$f(50000),
                'Total', '− '.$f(40000)])
            ->assertSeeInOrder(['Élèves concernés (2)', 'KOUASSI Aya', 'À vérifier', 'TRAORÉ Serge'])
            ->assertDontSee('Tarif manquant dans la grille');
        $this->assertSame(1, substr_count($ecran->html(), 'KOUASSI Aya</span>'));

        $ecran->call('filtrer', null, true)->assertSee('KOUASSI Aya')->assertDontSee('TRAORÉ Serge')->assertSee('1 élève sur 2');
        $ecran->call('filtrer')->set('recherche', 'serge trao')->assertSee('TRAORÉ Serge')->assertDontSee('KOUASSI Aya');
        $ecran->set('recherche', 'Inconnu')->assertSee('Aucun élève ne correspond');
    }

    /** Après « Appliquer », la page dit ce qui a été fait au lieu d'un simple « Aucun écart » (responsable, 17/12/2026). */
    public function test_appliquer_laisse_un_bilan_visible(): void
    {
        $this->inscrire();
        $this->tarifsDeBase($this->annee, $this->entite, 30000, 165000);
        $this->connecter($this->creerUtilisateur($this->entite, 'comptable'), $this->entite);

        Livewire::test(EcartsGrille::class)->assertDontSee('changements appliqués')
            ->call('appliquer')
            ->assertSee('2 changements appliqués à')
            ->assertSee('onglet Finances')
            ->assertSee('Tous les élèves inscrits ont les bons prix')
            ->assertDontSee('Aucun écart')
            ->assertDontSee('laissé de côté');
    }

    public function test_le_depart_annule_les_echeances_futures_et_la_reintegration_les_retablit(): void
    {
        $this->planScolarite6e();
        $this->travelTo(CarbonImmutable::parse('2026-09-10 09:00'));
        $inscription = $this->inscrire();
        $this->travelTo(CarbonImmutable::parse('2027-01-20 09:00'));

        app(Mouvements::class)->enregistrerDepart($inscription->refresh(), TypeDepart::Transfert, CarbonImmutable::parse('2027-01-20'), 'Mutation des parents', 'Lycée moderne de Bouaké');

        // D11 : la 3e tranche (15/03) tombe après le départ ; les tranches échues restent dues.
        $this->assertSame(['a_payer', 'a_payer', 'annulee'], array_column($this->echeancier($inscription)['SCO'], 'etat'));
        $this->assertSame(45000, Echeance::query()->where('libelle', '3e tranche')->value('montant_annule'));

        app(Mouvements::class)->reintegrer($inscription->refresh(), 'Retour de la famille');
        $this->assertSame(['a_payer', 'a_payer', 'a_payer'], array_column($this->echeancier($inscription)['SCO'], 'etat'));
        $this->assertSame(0, Echeance::query()->where('libelle', '3e tranche')->value('montant_annule'));
    }

    public function test_un_changement_de_regime_arrete_puis_reprend_la_cantine(): void
    {
        app(Tarifs::class)->enregistrer($this->annee, $this->type('CAN'), [['regime' => 'demi_pensionnaire', 'montant' => 15000]]);
        $this->travelTo(CarbonImmutable::parse('2026-09-07 09:00'));
        $inscription = $this->inscrire(['regime' => 'demi_pensionnaire']);
        $this->travelTo(CarbonImmutable::parse('2027-01-05 09:00'));

        app(Inscriptions::class)->corriger($inscription->refresh(), ['statut_affectation' => 'non_affecte', 'regime' => 'externe'], $this->secretaire);
        $etats = array_count_values(array_column($this->echeancier($inscription)['CAN'], 'etat'));
        $this->assertSame(['a_payer' => 4, 'annulee' => 7], $etats, 'Septembre à décembre restent dus ; janvier à juillet sont annulés.');

        app(Inscriptions::class)->corriger($inscription->refresh(), ['statut_affectation' => 'non_affecte', 'regime' => 'demi_pensionnaire'], $this->secretaire);
        $this->assertSame(['a_payer' => 11], array_count_values(array_column($this->echeancier($inscription)['CAN'], 'etat')));
        $this->assertSame(1, Obligation::query()->where('inscription_id', $inscription->id)->where('type_frais_id', $this->type('CAN')->id)->count());
    }

    public function test_reprise_des_grilles_avec_augmentation(): void
    {
        $this->planScolarite6e();
        app(Tarifs::class)->enregistrer($this->annee, $this->type('SCO'), [['montant' => 150000], ['niveau_id' => $this->niveau('6e')->id, 'montant' => 120000]]);
        $rentree = $this->creerAnnee('2027-2028', activer: false);

        $this->assertSame(['lignes' => 3, 'plans' => 1], app(Tarifs::class)->reprendre($this->annee, $rentree, '5'));
        $this->assertSame([26250, 157500, 126000], GrilleTarifaire::query()->where('annee_scolaire_id', $rentree->id)
            ->orderBy('type_frais_id')->orderBy('niveau_cle')->pluck('montant')->all());
        $plan = app(PlansPaiement::class)->planPour($rentree->id, $this->type('SCO')->id, $this->niveau('6e')->id);
        $this->assertSame(['2027-09-15', '2027-12-15', '2028-03-15'], $plan->tranches->map(fn ($t) => $t->date_limite->toDateString())->all());

        // Une seconde reprise n'ajoute rien et ne touche pas aux montants saisis.
        $this->assertSame(['lignes' => 0, 'plans' => 0], app(Tarifs::class)->reprendre($this->annee, $rentree, '10'));
        $this->assertSame(['lignes' => 0, 'plans' => 0], app(Tarifs::class)->reprendre($this->annee, $rentree, '-2,5 %'));

        // Audit du 26/12/2026 : lu en décimal exact ; « 1e1 » menait à une erreur de bcmul.
        foreach (['1e1', '2,555', '-51', '101', 'cinq'] as $saisie) {
            $this->refus(fn () => app(Tarifs::class)->reprendre($this->annee, $rentree, $saisie), 'entre -50 et 100');
        }
    }

    /** RG-FIN-03 à l'écran : élèves inscrits avant les tarifs signalés, « Aucun frais » à la caisse, puis réapplication. */
    public function test_les_eleves_inscrits_avant_les_tarifs_sont_signales(): void
    {
        $inscription = $this->inscrire();
        // Comme un élève inscrit avant l'arrivée du module Finances : aucun frais.
        DB::table('echeances')->delete();
        DB::table('obligations')->delete();
        $comptable = $this->creerUtilisateur($this->entite, 'comptable');
        $this->connecter($comptable, $this->entite);

        Livewire::test(GrillesTarifaires::class)
            ->assertSee('1 élève est inscrit sans frais')->assertSee('Voir et corriger');
        app(SessionsCaisse::class)->ouvrir($comptable, 0);
        Livewire::test(Caisse::class)->set('recherche', 'Kouassi')->assertSee('Aucun frais');

        $this->assertSame(['appliques' => 2, 'ecartes' => 0], app(Obligations::class)->reappliquerGrille($this->annee, $comptable));
        $this->assertSame(2, $inscription->obligations()->count());
        Livewire::test(GrillesTarifaires::class)->assertDontSee('sans frais');
    }

    /**
     * Saisie « sous forme de formulaire » (demande du responsable, 26/12/2026), comme TalentSys Supérieur :
     * la liste des tarifs de chaque frais ; « Ajouter un prix » et « Modifier » ouvrent un formulaire
     * (frais, niveaux, série, statut, régime, montant). Classes : 6e 1, 6e 2, Tle D.
     */
    public function test_les_tarifs_se_saisissent_dans_un_formulaire(): void
    {
        $this->connecter($this->creerUtilisateur($this->entite, 'comptable'), $this->entite);
        $transport = $this->type('TRA');
        $sixieme = $this->niveau('6e');
        $terminale = $this->niveau('Tle');
        $lignes = fn (TypeFrais $type) => GrilleTarifaire::query()->where('annee_scolaire_id', $this->annee->id)->where('type_frais_id', $type->id)->get();
        $resume = fn (TypeFrais $type) => $lignes($type)->map(fn (GrilleTarifaire $l) => [$l->niveau_id, $l->statut_affectation?->value, $l->montant])->sortBy(fn ($l) => $l[0] ?? 0)->values()->all();

        // La liste : les tarifs de base pour tous les élèves ; un frais sans tarif le dit.
        $ecran = Livewire::test(GrillesTarifaires::class)
            ->assertSeeInOrder(['Inscription', 'Tous les élèves', Montant::formater(25000), 'Scolarité', 'Tous les élèves', Montant::formater(150000),
                'frais que vous n’utilisez pas', 'Transport'])
            ->assertDontSee('Variable')->assertDontSee('Change selon');

        // Nouveau tarif : tous les niveaux cochés d'avance ; tout coché, un seul tarif « tous les niveaux ».
        $ecran->call('ajouter', $transport->id)->assertSee('Ajouter un prix')->assertSee('Affectés et non affectés')
            ->assertSet('frais', (string) $transport->id)->assertSet('niveaux', [(string) $sixieme->id, (string) $terminale->id])
            ->set('montant', '20 000')->call('enregistrer')->assertHasNoErrors()->assertSet('panneau', false);
        $this->assertSame([[null, null, 20000]], $resume($transport));

        // Un tarif pour les 6e affectés : il passe avant « Tous les niveaux » pour ces élèves.
        $ecran->call('ajouter', $transport->id)->set('niveaux', [(string) $sixieme->id])->set('statut', 'affecte')->set('montant', '15000')
            ->call('enregistrer')->assertHasNoErrors();
        // (assertSeeInOrder lit la réponse JSON après une action : vérifié sur l'écran rechargé.)
        Livewire::test(GrillesTarifaires::class)->assertSeeInOrder(['Transport', 'Tous les élèves', Montant::formater(20000), '6e · affectés', Montant::formater(15000)]);
        $applicable = fn (StatutAffectation $statut) => app(Tarifs::class)->ligneApplicable($lignes($transport), $sixieme->id, null, $statut, Regime::Externe)?->montant;
        $this->assertSame(15000, $applicable(StatutAffectation::Affecte));
        $this->assertSame(20000, $applicable(StatutAffectation::NonAffecte));

        // Modifier : le formulaire reprend le tarif, le nouveau montant remplace l'ancien.
        $ligne6e = $lignes($transport)->firstWhere('niveau_id', $sixieme->id);
        $ecran->call('modifier', $transport->id, [$ligne6e->id])->assertSee('Modifier le prix')
            ->assertSet('niveaux', [(string) $sixieme->id])->assertSet('statut', 'affecte')->assertSet('montant', '15 000')
            ->set('montant', '17000')->call('enregistrer')->assertHasNoErrors();
        $this->assertSame([[null, null, 20000], [$sixieme->id, 'affecte', 17000]], $resume($transport));

        // Mêmes montant, statut et régime pour la 6e et la Tle : une seule ligne de la liste.
        app(Tarifs::class)->definir($this->annee, $transport, $terminale->id, null, StatutAffectation::Affecte, null, '17000');
        $ecran = Livewire::test(GrillesTarifaires::class)->assertSee('6e, Tle · affectés');
        $groupe = $lignes($transport)->whereNotNull('niveau_id')->pluck('id')->sort()->values()->all();

        // Retirer ce tarif : ses deux lignes partent, « Tous les élèves » reste.
        $ecran->call('retirer', $transport->id, $groupe)->assertHasNoErrors()->assertDontSee('6e, Tle');
        $this->assertSame([[null, null, 20000]], $resume($transport));

        // La série, pour un seul niveau ; le régime ; un frais mensuel se lit « par mois ».
        $cantine = $this->type('CAN');
        $tleD = Serie::query()->where('code', 'D')->firstOrFail();
        $ecran->call('ajouter', $cantine->id)->set('niveaux', [(string) $terminale->id])->assertSee('Toutes les séries de Tle')
            ->set('serie', (string) $tleD->id)->set('regime', 'demi_pensionnaire')->set('montant', '15000')->call('enregistrer')->assertHasNoErrors()
            ->assertSee('Tle D · demi-pensionnaires')->assertSee('par mois');
        $this->assertSame([[$terminale->id, $tleD->id, 'demi_pensionnaire', 15000]],
            $lignes($cantine)->map(fn (GrilleTarifaire $l) => [$l->niveau_id, $l->serie_id, $l->regime?->value, $l->montant])->all());
        $ecran->call('ajouter', $cantine->id)->set('niveaux', [(string) $terminale->id])->set('serie', (string) $tleD->id)
            ->set('niveaux', [(string) $terminale->id, (string) $sixieme->id])->assertSet('serie', '')->call('fermerPanneau');

        // Refus : frais non choisi, montant vide, aucun niveau ; lignes d'un autre frais (requête forgée).
        $ecran->call('ajouter')->set('montant', '1000')->call('enregistrer')->assertHasErrors('frais')->assertSee('Choisissez le frais.');
        $ecran->set('frais', (string) $cantine->id)->set('montant', '')->call('enregistrer')->assertSee('Écrivez le prix.');
        $ecran->set('montant', '1000')->set('niveaux', [])->call('enregistrer')->assertSee('Cochez au moins un niveau.')->assertSet('panneau', true);
        $ecran->call('fermerPanneau')->call('retirer', $cantine->id, [$lignes($transport)->first()->id])->assertSee('Ce prix a changé entre-temps');
        $this->assertCount(1, $lignes($transport));

        // Une grille d'avant (« tous » et une exception de 6e) se lit telle quelle dans la liste.
        $tenue = $this->type('TEN');
        app(Tarifs::class)->definir($this->annee, $tenue, null, null, null, null, '12000');
        app(Tarifs::class)->definir($this->annee, $tenue, $sixieme->id, null, null, null, '10000');
        $ecran = Livewire::test(GrillesTarifaires::class)
            ->assertSeeInOrder(['Tenue scolaire', 'Tous les élèves', Montant::formater(12000), '6e', Montant::formater(10000)]);

        // Un frais obligatoire sans tarif : « à remplir », l'inscription y serait bloquée.
        $scolarite = $this->type('SCO');
        $ecran->call('retirer', $scolarite->id, $lignes($scolarite)->pluck('id')->all())
            ->assertSee('Prix à saisir, sinon on ne peut inscrire personne.')->assertSee('On ne peut pas inscrire ces élèves, il manque un prix');
    }

    /** « Combien paie un élève de 6e ? » (31/12/2026) : le même total que l'inscription, et les dates. */
    public function test_la_page_dit_combien_paie_un_eleve_et_quand(): void
    {
        $this->connecter($this->creerUtilisateur($this->entite, 'comptable'), $this->entite);
        $sixieme = $this->niveau('6e');
        $scolarite = $this->type('SCO');
        app(Tarifs::class)->definir($this->annee, $scolarite, $sixieme->id, null, StatutAffectation::Affecte, null, '40000');
        app(Tarifs::class)->definir($this->annee, $this->type('TRA'), null, null, null, null, '10000');

        $ecran = Livewire::test(GrillesTarifaires::class)
            ->assertSee('Combien paie un élève de 6e')->assertSee(Montant::formater(175000))
            ->assertSee('En plus, si la famille le choisit')->assertSee('À l’inscription');
        $ecran->set('apercuStatut', 'affecte')->assertSee(Montant::formater(65000))->assertDontSee(Montant::formater(175000));

        // Le total annoncé est celui que l'inscription crée, aux mêmes dates.
        $this->travelTo(CarbonImmutable::parse($this->annee->date_debut));
        $inscription = $this->inscrire();
        $prevu = app(ApercuFrais::class)->pour($this->annee, $sixieme, null, $inscription->statut_affectation, $inscription->regime);
        $this->assertSame((int) $inscription->obligations()->sum('montant_brut'), $prevu['total']);
        $this->assertSame($prevu['total'], array_sum(array_column($prevu['dates'], 'montant')));

        // La phrase relit le prix avant d'enregistrer ; la page montre ensuite les élèves visés.
        $ecran->call('ajouter', $scolarite->id)->set('niveaux', [(string) $sixieme->id])->set('statut', 'non_affecte')->set('montant', '180000')
            ->assertSee('Les élèves non affectés de 6e paieront '.Montant::formater(180000).' pour « '.$scolarite->libelle.' ».')
            ->call('enregistrer')->assertHasNoErrors()->assertSet('apercuStatut', 'non_affecte')
            ->assertSee(Montant::formater(205000))->assertSee('L’appliquer aux élèves déjà inscrits');

        // « Changer les dates » ouvre tout de suite les dates du niveau regardé.
        Livewire::withQueryParams(['frais' => $scolarite->id, 'niveau' => $sixieme->id])->test(EcranPlans::class)
            ->assertSet('panneau', true)->assertSee('Dates de paiement');
    }

    public function test_un_frais_ajoute_en_cours_d_annee_puis_annule(): void
    {
        app(Tarifs::class)->enregistrer($this->annee, $this->type('TRA'), [['montant' => 10000]]);
        $this->travelTo(CarbonImmutable::parse('2026-09-07 09:00'));
        $inscription = $this->inscrire();
        $this->travelTo(CarbonImmutable::parse('2026-11-20 09:00'));

        $transport = app(Obligations::class)->ajouterFrais($inscription, $this->type('TRA'), $this->secretaire);
        $this->assertSame(['2026-11-20', '2026-12-10'], $transport->echeances()->limit(2)->get()->map(fn ($e) => $e->date_limite->toDateString())->all());
        $this->assertSame(90000, $transport->montant_brut, 'Novembre à juillet : 9 mensualités.');
        $this->refus(fn () => app(Obligations::class)->ajouterFrais($inscription->refresh(), $this->type('TRA'), $this->secretaire), 'déjà dû');

        $this->refus(fn () => app(Obligations::class)->annuler($transport, ''), 'motif');
        app(Obligations::class)->annuler($transport, 'Transport finalement non souscrit');
        $this->assertSame('annulee', $transport->refresh()->etat->value);
        $this->assertSame(0, $transport->echeances()->where('etat', '!=', EtatEcheance::Annulee->value)->count());
    }
}
