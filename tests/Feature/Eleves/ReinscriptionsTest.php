<?php

namespace Tests\Feature\Eleves;

use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\PieceFournie;
use App\Domaine\Eleves\Modeles\PieceRequise;
use App\Domaine\Eleves\Services\Inscriptions;
use App\Domaine\Eleves\Services\Reinscriptions;
use App\Domaine\Finances\Enums\EtatEcheance;
use App\Domaine\Finances\Modeles\Echeance;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Services\Classes;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Support\Montant;
use App\Livewire\Inscriptions\ListeInscriptions;
use App\Livewire\Inscriptions\NouvelleInscription;
use App\Livewire\Inscriptions\Reinscriptions as EcranReinscriptions;
use Livewire\Livewire;

/** ELV-06, P-SEC-2 : réinscrire les élèves de l'an dernier, admis ou redoublants. */
class ReinscriptionsTest extends ElevesTestCase
{
    private AnneeScolaire $rentree;

    private Classe $cinquieme;

    private Classe $sixiemeRentree;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rentree = $this->creerAnnee('2027-2028', activer: false);
        $this->tarifsDeBase($this->rentree, $this->entite);
        $classes = app(Classes::class);
        $this->cinquieme = $classes->creerGroupe($this->rentree, Niveau::query()->where('code', '5e')->firstOrFail(), null, 1, 60)->first();
        $this->sixiemeRentree = $classes->creerGroupe($this->rentree, Niveau::query()->where('code', '6e')->firstOrFail(), null, 1, 60)->first();
    }

    public function test_propositions_admis_redoublant_et_sortant(): void
    {
        $this->inscrire();
        $this->inscrire(['identite' => ['nom' => 'Yao', 'prenoms' => 'Marc', 'sexe' => 'M', 'date_naissance' => '2008-01-01']], $this->terminaleD);
        $service = app(Reinscriptions::class);

        $this->assertSame($this->annee->id, $service->anneeSource($this->rentree)?->id);
        $lignes = $service->propositions($this->annee, $this->rentree)->keyBy(fn ($l) => $l['source']->eleve->nom);

        $this->assertSame(['5e', '5e 1', '6e 1'], [$lignes['KOUASSI']['niveauAdmis']?->code, $lignes['KOUASSI']['classeAdmis']?->nom, $lignes['KOUASSI']['classeRedoublement']?->nom]);
        // Terminale admis : fin de scolarité ; pas de classe de Tle en 2027-2028 pour un redoublement.
        $this->assertNull($lignes['YAO']['niveauAdmis']);
        $this->assertNull($lignes['YAO']['classeRedoublement']);
    }

    public function test_reinscrire_garde_statut_regime_et_pieces(): void
    {
        $source = $this->inscrire(['statut_affectation' => 'affecte', 'regime' => 'demi_pensionnaire']);
        $extrait = PieceRequise::query()->where('libelle', "Extrait d'acte de naissance")->firstOrFail();
        $bulletins = PieceRequise::query()->where('libelle', "Bulletins de l'année précédente")->firstOrFail();
        foreach ([$extrait, $bulletins] as $piece) {
            app(Inscriptions::class)->marquerPiece($source, $piece, true, $this->secretaire);
        }

        $nouvelle = app(Reinscriptions::class)->reinscrire($source, $this->cinquieme, false, $this->secretaire);

        $this->assertSame(['reinscription', '5e 1', 'affecte', 'demi_pensionnaire', false], [$nouvelle->type->value, $nouvelle->classe->nom, $nouvelle->statut_affectation->value, $nouvelle->regime->value, $nouvelle->redoublant]);
        $this->assertSame($source->eleve_id, $nouvelle->eleve_id);
        // L'extrait reste acquis ; les bulletins ne sont exigés qu'à une première inscription.
        $this->assertSame([$extrait->id], PieceFournie::query()->where('inscription_id', $nouvelle->id)->pluck('piece_requise_id')->all());

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionMessage('est déjà inscrit en 5e 1 pour 2027-2028');
        app(Reinscriptions::class)->reinscrire($source, $this->cinquieme, false, $this->secretaire);
    }

    public function test_un_redoublant_reste_au_meme_niveau(): void
    {
        $source = $this->inscrire();
        $service = app(Reinscriptions::class);

        try {
            $service->reinscrire($source, $this->cinquieme, true, $this->secretaire);
            $this->fail('Un redoublant de 6e doit rester en 6e.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('doit être réinscrit en 6e (redoublement)', $erreur->getMessage());
        }

        $nouvelle = $service->reinscrire($source, $this->sixiemeRentree, true, $this->secretaire);
        $this->assertTrue($nouvelle->redoublant);
    }

    /** P-SEC-2 : une classe entière en une fois. */
    public function test_reinscrire_une_classe_depuis_l_ecran(): void
    {
        $kouassi = $this->inscrire();
        $bamba = $this->inscrire(['identite' => ['nom' => 'Bamba', 'prenoms' => 'Issa', 'sexe' => 'M']]);
        $redoublant = $this->inscrire(['identite' => ['nom' => 'Diallo', 'prenoms' => 'Fanta']]);
        $this->connecter($this->secretaire, $this->entite);

        $this->get(route('inscriptions.reinscriptions'))->assertOk()->assertSee('Pour 2027-2028')->assertSee('Admis en 5e');

        Livewire::test(EcranReinscriptions::class)
            ->assertSet('anneeId', $this->rentree->id)
            ->assertSee('La décision du conseil de fin d’année est proposée quand elle existe')->assertDontSee('lot Évaluations')
            ->call('basculerDecision', $redoublant->id)
            ->assertSee('Redouble')
            // Correction S2.1 : aucun choix présélectionné pour les numéros, la secrétaire confirme chaque famille.
            ->call('confirmerFamille', $kouassi->id)
            ->call('confirmerFamille', $bamba->id)
            ->call('confirmerFamille', $redoublant->id)
            ->call('reinscrire')
            ->assertSet('erreurs', [])
            ->assertDispatched('notifier')
            ->assertSee('Réinscrit en 5e 1')
            ->assertSee('Réinscrit en 6e 1');

        $nouvelles = Inscription::query()->where('annee_scolaire_id', $this->rentree->id)->with(['eleve', 'classe'])->get()->keyBy('eleve.nom');
        $this->assertSame(['5e 1', '5e 1', '6e 1'], [$nouvelles['KOUASSI']->classe->nom, $nouvelles['BAMBA']->classe->nom, $nouvelles['DIALLO']->classe->nom]);
        $this->assertTrue($nouvelles['DIALLO']->redoublant);
    }

    /** Décision du 25/12/2026 : la dette de l'an dernier s'affiche, elle ne bloque pas la réinscription. */
    public function test_la_dette_de_l_an_dernier_est_signalee_sans_bloquer(): void
    {
        $kouassi = $this->inscrire();
        $bamba = $this->inscrire(['identite' => ['nom' => 'Bamba', 'prenoms' => 'Issa', 'sexe' => 'M']]);
        // Bamba a tout payé ; Kouassi doit encore son inscription et sa scolarité (25 000 + 150 000).
        Echeance::query()->whereHas('obligation', fn ($o) => $o->where('inscription_id', $bamba->id))->get()
            ->each(fn (Echeance $e) => $e->update(['montant_regle' => $e->montant, 'etat' => EtatEcheance::Soldee]));
        $this->connecter($this->secretaire, $this->entite);

        Livewire::test(EcranReinscriptions::class)
            ->assertSee('1 élève de cette classe doit encore de l’argent des années passées.')
            ->assertSee('Doit encore '.Montant::formater(175000).' (2026-2027)')
            ->call('confirmerFamille', $kouassi->id)
            ->call('confirmerFamille', $bamba->id)
            ->call('reinscrire')
            ->assertSet('erreurs', [])
            // Puis le portail s'ouvre (25/12/2026) : 2 coupons d'élèves ; leur parent commun n'a pas d'adresse e-mail.
            ->assertDispatched('notifier', message: '2 élèves réinscrits. 1 doit encore de l’argent des années passées : le guichet l’encaisse juste après le frais d’inscription.'
                .' Portail : 2 nouveaux codes, sur la feuille de coupons téléchargée. 1 parent sans adresse e-mail : ouvrez son accès depuis la fiche de l’élève quand il passe.');
        $this->assertSame(2, Inscription::query()->where('annee_scolaire_id', $this->rentree->id)->count());

        // Nouvelles inscriptions : frais d'inscription de la rentrée à payer, donc non confirmées.
        Livewire::withQueryParams(['anneeId' => $this->rentree->id])->test(ListeInscriptions::class)
            ->set('anneeId', $this->rentree->id)
            ->assertSee('Inscriptions non confirmées')->assertSee('Reste '.Montant::formater(25000))
            ->set('nonConfirmees', true)->assertSee('KOUASSI')->assertSee('BAMBA');
        $this->payerFraisInscription(Inscription::query()->where('annee_scolaire_id', $this->rentree->id)->where('eleve_id', $bamba->eleve_id)->sole());
        Livewire::test(ListeInscriptions::class)->set('anneeId', $this->rentree->id)->set('nonConfirmees', true)
            ->assertSee('KOUASSI')->assertDontSee('BAMBA');
        Livewire::test(ListeInscriptions::class)->set('anneeId', $this->rentree->id)->assertSee('Payé');

        // « Inscrire un élève » : l'élève connu qui doit encore est signalé dès qu'on le choisit.
        Livewire::test(NouvelleInscription::class)->set('anneeId', $this->rentree->id)->call('choisirEleve', $kouassi->eleve_id)
            ->assertSee('Aya doit encore '.Montant::formater(175000).' des années passées (2026-2027).');
    }
}
