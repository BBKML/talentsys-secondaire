<?php

namespace Tests\Feature\Finances;

use App\Domaine\Communication\Notifications\AlerteAdministration;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Finances\Enums\EtatEcheance;
use App\Domaine\Finances\Enums\StatutEncaissement;
use App\Domaine\Finances\Enums\TypeMouvementCaisse;
use App\Domaine\Finances\Modeles\Encaissement;
use App\Domaine\Finances\Modeles\ModePaiement;
use App\Domaine\Finances\Modeles\MouvementCaisse;
use App\Domaine\Finances\Modeles\SessionCaisse;
use App\Domaine\Finances\Modeles\TypeFrais;
use App\Domaine\Finances\Services\ComptesEleves;
use App\Domaine\Finances\Services\Encaissements;
use App\Domaine\Finances\Services\RapportsFinanciers;
use App\Domaine\Finances\Services\SessionsCaisse;
use App\Domaine\Finances\Services\Tarifs;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\DemandeValidation;
use App\Domaine\Socle\Services\DemandesValidation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Eleves\ElevesTestCase;

/** CA-FIN-01 à CA-FIN-05 et CA-FIN-07 : reçus, idempotence, concurrence, clôture, contrepassation, référence. */
class EncaissementsTest extends ElevesTestCase
{
    private User $caissier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->caissier = $this->creerUtilisateur($this->entite, 'caissier', ['doit_changer_mdp' => false]);
        $this->connecter($this->caissier, $this->entite);
    }

    private function inscriptionAvecDettes(int $scolarite = 50000, int $cantine = 15000): Inscription
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-15 09:00'));
        $tarifs = app(Tarifs::class);
        $tarifs->enregistrer($this->annee, TypeFrais::query()->where('code', 'INS')->firstOrFail(), [['montant' => 0]]);
        $tarifs->enregistrer($this->annee, TypeFrais::query()->where('code', 'SCO')->firstOrFail(), [['montant' => $scolarite]]);
        $tarifs->enregistrer($this->annee, TypeFrais::query()->where('code', 'CAN')->firstOrFail(), [['regime' => 'demi_pensionnaire', 'montant' => $cantine]]);

        return $this->inscrire(['regime' => 'demi_pensionnaire']);
    }

    private function ouvrirCaisse(User $caissier, int $fond = 0): SessionCaisse
    {
        $this->connecter($caissier, $this->entite);

        return app(SessionsCaisse::class)->ouvrir($caissier, $fond);
    }

    private function encaisser(Inscription $inscription, User $caissier, int $montant, string $cle, ?string $reference = null): Encaissement
    {
        $this->connecter($caissier, $this->entite);

        return app(Encaissements::class)->encaisser(
            $inscription,
            ModePaiement::query()->where('code', $reference === null ? 'ESP' : 'OM')->firstOrFail(),
            $montant,
            $cle,
            $caissier,
            reference: $reference,
        );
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

    public function test_un_paiement_est_reparti_sur_les_echeances_echues_et_le_recu_est_numerote(): void
    {
        $inscription = $this->inscriptionAvecDettes();
        $this->ouvrirCaisse($this->caissier);

        $encaissement = $this->encaisser($inscription, $this->caissier, 65000, (string) Str::uuid());

        $this->assertSame('R-2026-000001', $encaissement->numero_recu);
        $this->assertSame(65000, (int) $encaissement->allocations()->sum('montant'));
        $this->assertSame([EtatEcheance::Soldee, EtatEcheance::Soldee], $encaissement->allocations->map(fn ($a) => $a->echeance->etat)->all());
        $this->assertSame(0, app(ComptesEleves::class)->situation($inscription)['echu']);
    }

    public function test_une_requete_rejouee_avec_la_meme_cle_ne_cree_pas_un_second_paiement(): void
    {
        $inscription = $this->inscriptionAvecDettes();
        $this->ouvrirCaisse($this->caissier);
        $cle = (string) Str::uuid();

        $premier = $this->encaisser($inscription, $this->caissier, 50000, $cle);
        $second = $this->encaisser($inscription, $this->caissier, 50000, $cle);

        $this->assertSame($premier->id, $second->id);
        $this->assertSame(1, Encaissement::query()->count());
    }

    public function test_deux_caissiers_ne_peuvent_pas_encaisser_deux_fois_le_solde_restant(): void
    {
        $inscription = $this->inscriptionAvecDettes(50000, 0);
        $secondCaissier = $this->creerUtilisateur($this->entite, 'caissier', ['doit_changer_mdp' => false]);
        $this->ouvrirCaisse($this->caissier);
        $this->ouvrirCaisse($secondCaissier);

        $this->encaisser($inscription, $this->caissier, 50000, (string) Str::uuid());
        $this->refus(
            fn () => $this->encaisser($inscription, $secondCaissier, 50000, (string) Str::uuid()),
            'dépasse le reste à payer',
        );

        $this->assertSame(1, Encaissement::query()->count());
    }

    public function test_annulation_par_operation_inverse_garde_le_numero_et_retablit_le_solde(): void
    {
        $inscription = $this->inscriptionAvecDettes(50000, 0);
        $this->ouvrirCaisse($this->caissier);
        $encaissement = $this->encaisser($inscription, $this->caissier, 50000, (string) Str::uuid());
        $numero = $encaissement->numero_recu;

        $this->connecter($this->caissier, $this->entite);
        app(Encaissements::class)->annuler($encaissement, 'Saisie en double', $this->caissier);

        $this->assertSame(StatutEncaissement::Annule, $encaissement->refresh()->statut);
        $this->assertSame($numero, $encaissement->numero_recu);
        $this->assertSame(-50000, (int) $encaissement->sessionCaisse->mouvements()->where('type', 'annulation')->sum('montant'));
        $this->assertSame(50000, app(ComptesEleves::class)->situation($inscription)['echu']);
    }

    /** RG-FIN-12 : une caisse clôturée reste figée ; l'annulation validée ensuite ne l'atteint pas (remboursement = dépense, D11). */
    public function test_annulation_validee_apres_cloture_laisse_la_caisse_cloturee_intacte(): void
    {
        $inscription = $this->inscriptionAvecDettes(50000, 0);
        $session = $this->ouvrirCaisse($this->caissier);
        $encaissement = $this->encaisser($inscription, $this->caissier, 50000, (string) Str::uuid());
        app(SessionsCaisse::class)->cloturer($session, $this->caissier, 50000, null);
        $avant = [(int) $session->mouvements()->sum('montant'), $session->refresh()->especes_attendues];

        $demande = app(Encaissements::class)->annuler($encaissement, 'Erreur d’élève', $this->caissier);
        $this->assertInstanceOf(DemandeValidation::class, $demande, 'Caisse clôturée : la direction décide.');
        $directeur = $this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]);
        $this->connecter($directeur, $this->entite);
        app(DemandesValidation::class)->decider($demande, $directeur, true);

        $this->assertSame(StatutEncaissement::Annule, $encaissement->refresh()->statut);
        $this->assertSame($avant, [(int) $session->mouvements()->sum('montant'), $session->refresh()->especes_attendues]);
        $this->assertSame(0, $session->mouvements()->where('type', 'annulation')->count());
        $this->assertSame(50000, app(ComptesEleves::class)->situation($inscription)['echu']);
    }

    /** RG-FIN-11 : une caisse déjà ouverte dans un autre établissement est signalée clairement. */
    public function test_une_caisse_ouverte_ailleurs_empeche_d_en_ouvrir_une_seconde(): void
    {
        $this->ouvrirCaisse($this->caissier);
        $lycee = $this->creerEntite(['nom' => 'Lycée Les Flamboyants']);
        $this->caissier->entites()->attach($lycee->id);
        app(PermissionRegistrar::class)->setPermissionsTeamId($lycee->id);
        $this->caissier->unsetRelation('roles')->assignRole('caissier');

        $this->connecter($this->caissier->refresh(), $lycee);
        $this->refus(fn () => app(SessionsCaisse::class)->ouvrir($this->caissier, 0), 'déjà une caisse ouverte à Collège Les Flamboyants');
    }

    public function test_annulation_hors_delai_est_soumise_et_garde_un_motif_si_la_direction_ne_commente_pas(): void
    {
        $inscription = $this->inscriptionAvecDettes(50000, 0);
        $this->ouvrirCaisse($this->caissier);
        $encaissement = $this->encaisser($inscription, $this->caissier, 50000, (string) Str::uuid());
        $this->travelTo(now()->addMinutes(31));

        $demande = app(Encaissements::class)->annuler($encaissement, 'Saisie erronée', $this->caissier);

        $this->assertInstanceOf(DemandeValidation::class, $demande);
        $directeur = $this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]);
        $this->connecter($directeur, $this->entite);
        app(DemandesValidation::class)->decider($demande, $directeur, true);

        $this->assertSame(StatutEncaissement::Annule, $encaissement->refresh()->statut);
        $this->assertStringContainsString('Saisie erronée', $encaissement->motif_annulation);
    }

    public function test_cloture_calcule_le_solde_attendu_exige_un_commentaire_et_bloque_les_paiements(): void
    {
        $inscription = $this->inscriptionAvecDettes(50000, 0);
        $session = $this->ouvrirCaisse($this->caissier, 10000);
        $this->encaisser($inscription, $this->caissier, 50000, (string) Str::uuid());
        MouvementCaisse::query()->create([
            'session_caisse_id' => $session->id,
            'type' => TypeMouvementCaisse::Depense,
            'mode_paiement_id' => ModePaiement::query()->where('code', 'ESP')->value('id'),
            'montant' => -5000,
            'survenu_le' => now(),
        ]);
        $directeur = $this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]);
        $sessions = app(SessionsCaisse::class);

        $this->refus(fn () => $sessions->cloturer($session, $this->caissier, 54000, null), 'Indiquez un commentaire');
        Notification::fake();
        $cloturee = $sessions->cloturer($session, $this->caissier, 54000, 'Écart constaté au comptage');

        $this->assertSame(55000, $cloturee->especes_attendues);
        $this->assertSame(-1000, $cloturee->ecart);
        $this->assertFalse($cloturee->estOuverte());
        Notification::assertSentTo($directeur, AlerteAdministration::class);
        $this->refus(
            fn () => $this->encaisser($inscription, $this->caissier, 1000, (string) Str::uuid()),
            'Ouvrez votre session de caisse',
        );
    }

    public function test_recouvrement_de_classe_est_la_somme_des_releves_de_ses_eleves(): void
    {
        $premiere = $this->inscriptionAvecDettes(50000, 0);
        $deuxieme = $this->inscrire([
            'regime' => 'demi_pensionnaire',
            'identite' => ['nom' => 'Traore', 'prenoms' => 'Mariam'],
        ]);
        $autreClasse = $this->inscrire([
            'regime' => 'demi_pensionnaire',
            'identite' => ['nom' => 'Diomande', 'prenoms' => 'Yao'],
        ], $this->sixieme2);
        $this->ouvrirCaisse($this->caissier);
        $this->encaisser($premiere, $this->caissier, 20000, (string) Str::uuid());
        $this->encaisser($deuxieme, $this->caissier, 10000, (string) Str::uuid());
        $this->encaisser($autreClasse, $this->caissier, 5000, (string) Str::uuid());
        $comptes = app(ComptesEleves::class);

        $sommeReleves = $comptes->situation($premiere)['regle'] + $comptes->situation($deuxieme)['regle'];

        $this->assertSame($sommeReleves, app(RapportsFinanciers::class)->recouvrementClasse($this->sixieme1));
        $this->assertSame(30000, $sommeReleves);
    }

    public function test_reference_mobile_money_est_unique_par_mode(): void
    {
        $inscription = $this->inscriptionAvecDettes(100000, 0);
        $this->ouvrirCaisse($this->caissier);

        $this->encaisser($inscription, $this->caissier, 10000, (string) Str::uuid(), 'OM-REF-001');
        $this->refus(
            fn () => $this->encaisser($inscription, $this->caissier, 10000, (string) Str::uuid(), 'OM-REF-001'),
            'existe déjà sur le reçu',
        );
    }
}
