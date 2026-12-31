<?php

namespace Tests\Feature\Finances;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Finances\Enums\StatutEncaissement;
use App\Domaine\Finances\Modeles\Allocation;
use App\Domaine\Finances\Modeles\Echeance;
use App\Domaine\Finances\Modeles\Encaissement;
use App\Domaine\Finances\Modeles\ModePaiement;
use App\Domaine\Finances\Services\Encaissements;
use App\Domaine\Finances\Services\SessionsCaisse;
use App\Domaine\Socle\Services\Parametres;
use App\Domaine\Socle\Support\Montant;
use App\Livewire\Eleves\FinancesEleve;
use App\Livewire\Finances\Caisse;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Feature\Eleves\ElevesTestCase;

/** P-CPT-1 à P-CPT-3 au guichet : répartition (D10), annulation (D6), fratrie, ticket, e-mail avec le reçu en PDF, rapport de caisse. */
class CaisseGuichetTest extends ElevesTestCase
{
    private User $caissier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->caissier = $this->creerUtilisateur($this->entite, 'caissier', ['doit_changer_mdp' => false]);
        $this->connecter($this->caissier, $this->entite);
        app(SessionsCaisse::class)->ouvrir($this->caissier, 0);
    }

    /** Inscription (25 000) et scolarité (150 000) sont dues dès l'inscription, l'inscription d'abord. */
    private function echeance(string $code, int $inscriptionId): Echeance
    {
        return Echeance::query()->whereHas('obligation', fn ($q) => $q->where('inscription_id', $inscriptionId)
            ->whereHas('typeFrais', fn ($t) => $t->where('code', $code)))->sole();
    }

    public function test_la_repartition_s_affiche_et_le_caissier_la_modifie_avant_de_valider(): void
    {
        $inscription = $this->inscrire();
        $ins = $this->echeance('INS', $inscription->id);
        $sco = $this->echeance('SCO', $inscription->id);

        $ecran = Livewire::test(Caisse::class)
            ->call('selectionner', $inscription->id)
            ->set('montant', '30 000')
            ->assertSee('Ce que ce paiement règle')
            ->assertSee(Montant::formater(25000, false))->assertSee(Montant::formater(5000, false));
        $this->assertSame([[$ins->id, 25000], [$sco->id, 5000]], array_map(fn ($l) => [$l['echeance']->id, $l['part']],
            app(Encaissements::class)->apercuRepartition($inscription, 30000)));

        // D10 : le parent veut solder la scolarité d'abord.
        $ecran->call('modifierRepartition')
            ->set('repartition.'.$ins->id, '')
            ->set('repartition.'.$sco->id, '30000')
            ->assertSee('Réparti')
            ->call('encaisser')
            ->assertHasNoErrors();

        $this->assertSame([$sco->id => 30000], Allocation::query()->pluck('montant', 'echeance_id')->all());
        $this->assertSame([0, 30000], [$ins->refresh()->montant_regle, $sco->refresh()->montant_regle]);
        $ecran->assertSet('repartitionManuelle', false);
    }

    public function test_annuler_un_recu_depuis_la_caisse(): void
    {
        $inscription = $this->inscrire();
        $ecran = Livewire::test(Caisse::class)->call('selectionner', $inscription->id)->set('montant', '10000')->call('encaisser')->assertHasNoErrors();
        $recu = Encaissement::query()->sole();

        $ecran->call('demanderAnnulation', $recu->id)->call('annulerRecu')->assertHasErrors('annulation');
        $ecran->set('motifAnnulation', 'Montant saisi deux fois')->call('annulerRecu')->assertHasNoErrors()->assertSet('recuAAnnuler', null);

        $this->assertSame(StatutEncaissement::Annule, $recu->refresh()->statut);
        $this->assertSame(0, $this->echeance('INS', $inscription->id)->montant_regle);
    }

    public function test_les_freres_et_soeurs_s_affichent_au_guichet(): void
    {
        $aine = $this->inscrire();
        $cadette = $this->inscrire(['identite' => ['prenoms' => 'Ama', 'date_naissance' => '2015-03-02']], $this->sixieme2);

        Livewire::test(Caisse::class)
            ->call('selectionner', $aine->id)
            ->assertSee('Frères et sœurs inscrits')
            ->assertSee('Ama · 6e 2')
            ->call('selectionner', $cadette->id)
            ->assertSet('inscriptionId', $cadette->id);
    }

    public function test_recu_au_format_ticket(): void
    {
        $inscription = $this->inscrire();
        $recu = app(Encaissements::class)->encaisser($inscription, ModePaiement::query()->where('code', 'ESP')->firstOrFail(), 10000, (string) Str::uuid(), $this->caissier);

        $this->get(route('encaissements.recu', ['encaissement' => $recu->id, 'format' => 'ticket']))
            ->assertOk()->assertSee('format-ticket', false)->assertSee('size: 80mm auto', false);
    }

    public function test_p_cpt_3_email_de_confirmation_avec_le_recu_en_pdf_seulement_si_l_etablissement_l_active(): void
    {
        $this->stockageIsole();
        Mail::fake();
        $especes = ModePaiement::query()->where('code', 'ESP')->firstOrFail();
        $inscription = $this->inscrire();
        $inscription->eleve->tuteurs()->firstOrFail()->update(['email' => 'kouassi.jean@exemple.ci']);

        app(Encaissements::class)->encaisser($inscription, $especes, 10000, (string) Str::uuid(), $this->caissier);
        $this->assertSame(0, MessageSortant::query()->count(), 'Désactivé par défaut.');

        app(Parametres::class)->definir('finances.email_confirmation', true);
        $cle = (string) Str::uuid();
        $recu = app(Encaissements::class)->encaisser($inscription, $especes, 5000, $cle, $this->caissier);
        app(Encaissements::class)->encaisser($inscription, $especes, 5000, $cle, $this->caissier);

        $message = MessageSortant::query()->sole();
        $this->assertSame(['email', 'kouassi.jean@exemple.ci'], [$message->canal, $message->destinataire]);
        $this->assertSame('Paiement reçu pour KOUASSI Aya', $message->sujet);
        $this->assertStringContainsString('reçu n° '.$recu->numero_recu, $message->contenu);
        $this->assertStringContainsString('Reste à payer', $message->contenu);
        // Le reçu PDF est conservé et joint à l'envoi, sans consommer l'original papier du guichet.
        $this->assertNotNull($message->piece_jointe);
        $this->assertStringStartsWith('%PDF', (string) Storage::disk('local')->get($message->piece_jointe));
        $this->assertNull($recu->refresh()->premiere_impression_le);
        $this->assertSame(MessageSortant::ENVOYE, $message->refresh()->statut);
    }

    public function test_recu_annule_la_famille_est_prevenue_sans_le_motif_interne(): void
    {
        $this->stockageIsole();
        Mail::fake();
        $especes = ModePaiement::query()->where('code', 'ESP')->firstOrFail();
        $inscription = $this->inscrire();
        $inscription->eleve->tuteurs()->firstOrFail()->update(['email' => 'kouassi.jean@exemple.ci']);
        $recu = app(Encaissements::class)->encaisser($inscription, $especes, 10000, (string) Str::uuid(), $this->caissier);
        $this->connecter($this->caissier, $this->entite);
        app(Encaissements::class)->annuler($recu, 'Saisie en double', $this->caissier);
        $this->assertSame(0, MessageSortant::query()->count(), 'Comme la confirmation : rien si l’établissement ne l’a pas activée.');

        app(Parametres::class)->definir('finances.email_confirmation', true);
        $second = app(Encaissements::class)->encaisser($inscription, $especes, 10000, (string) Str::uuid(), $this->caissier);
        app(Encaissements::class)->annuler($second, 'Je me suis trompé', $this->caissier);

        $message = MessageSortant::query()->where('sujet', 'like', 'Reçu n°%')->sole();
        $this->assertSame('kouassi.jean@exemple.ci', $message->destinataire);
        $this->assertSame('Reçu n° '.$second->numero_recu.' annulé — KOUASSI Aya', $message->sujet);
        $this->assertStringContainsString('Le paiement de '.Montant::formater(10000).' pour KOUASSI Aya (reçu n° '.$second->numero_recu.') a été annulé', $message->contenu);
        $this->assertStringContainsString('Reste à payer pour l’année', $message->contenu);
        $this->assertStringNotContainsString('trompé', $message->contenu);
    }

    public function test_rapport_de_caisse_imprimable_apres_cloture(): void
    {
        $inscription = $this->inscrire();
        app(Encaissements::class)->encaisser($inscription, ModePaiement::query()->where('code', 'ESP')->firstOrFail(), 20000, (string) Str::uuid(), $this->caissier);
        $session = app(SessionsCaisse::class)->ouvertePour($this->caissier);
        app(SessionsCaisse::class)->cloturer($session, $this->caissier, 20000, null);

        Livewire::test(Caisse::class)->assertSee('Imprimer le rapport de caisse');
        $this->get(route('rapports.imprimer', ['rapport' => 'journal', 'session' => $session->id]))
            ->assertOk()->assertSee('Journal de caisse')->assertSee('Espèces attendues')->assertSee('Espèces comptées');
    }

    /**
     * Demande du responsable du 17/12/2026 : dans la fiche, chaque frais dit d'un coup d'œil ce qui est
     * réglé, ce qui reste et son état ; chaque paiement, ce qu'il a réglé.
     */
    public function test_la_fiche_dit_par_frais_ce_qui_est_regle_et_ce_qui_reste(): void
    {
        $inscription = $this->inscrire();
        app(Encaissements::class)->encaisser($inscription, ModePaiement::query()->where('code', 'ESP')->firstOrFail(), 40000, (string) Str::uuid(), $this->caissier);
        $f = fn (int $montant) => Montant::formater($montant, false);

        $this->connecter($this->creerUtilisateur($this->entite, 'comptable'), $this->entite);
        Livewire::test(FinancesEleve::class, ['inscriptionId' => $inscription->id])
            ->assertSeeInOrder(['Inscription', $f(25000), $f(25000), '0', 'Soldé', 'Scolarité', $f(150000), $f(15000), $f(135000), 'En retard'])
            ->assertSeeInOrder(['Payé pour', 'Inscription', Montant::formater(25000), 'Scolarité', Montant::formater(15000), Montant::formater(40000)]);
    }
}
