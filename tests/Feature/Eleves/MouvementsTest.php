<?php

namespace Tests\Feature\Eleves;

use App\Domaine\Eleves\Enums\TypeDepart;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\MouvementClasse;
use App\Domaine\Eleves\Services\Inscriptions;
use App\Domaine\Eleves\Services\ListesClasse;
use App\Domaine\Eleves\Services\Mouvements;
use App\Domaine\Pedagogie\Services\Classes;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Livewire\Eleves\FicheEleve;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/** ELV-07, ELV-08, RG-ELV-05, RG-ELV-06, CA-ELV-03. */
class MouvementsTest extends ElevesTestCase
{
    private function refus(callable $action, string $message): void
    {
        try {
            $action();
            $this->fail("Refus attendu : $message");
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString($message, $erreur->getMessage());
        }
    }

    /** P-SEC-5, RG-ELV-06 : même niveau et même série ; l'historique est gardé. */
    public function test_changer_de_classe(): void
    {
        $inscription = $this->inscrire();
        $mouvements = app(Mouvements::class);
        $aujourdhui = CarbonImmutable::today();

        $this->refus(fn () => $mouvements->changerDeClasse($inscription, $this->terminaleD, $aujourdhui, null, $this->secretaire), 'même niveau et la même série');
        $this->refus(fn () => $mouvements->changerDeClasse($inscription, $this->sixieme1, $aujourdhui, null, $this->secretaire), 'est déjà en 6e 1');
        $this->refus(fn () => $mouvements->changerDeClasse($inscription, $this->sixieme2, $aujourdhui->addDay(), null, $this->secretaire), 'entre l\'inscription');

        app(Classes::class)->modifier($this->sixieme2, ['nom' => '6e 2', 'capacite' => 0 + 1, 'salle_id' => null]);
        $this->inscrire(['identite' => ['nom' => 'Bamba', 'prenoms' => 'Issa', 'sexe' => 'M']], $this->sixieme2);

        $avertissements = $mouvements->changerDeClasse($inscription, $this->sixieme2, $aujourdhui, 'Rapprochement de sa sœur', $this->secretaire);

        $this->assertSame($this->sixieme2->id, $inscription->refresh()->classe_id);
        $mouvement = MouvementClasse::query()->sole();
        $this->assertSame([$this->sixieme1->id, $this->sixieme2->id, 'Rapprochement de sa sœur'], [$mouvement->classe_origine_id, $mouvement->classe_destination_id, $mouvement->motif]);
        $this->assertSame(['La classe 6e 2 compte désormais 2 élèves pour 1 places.'], $avertissements);
    }

    /** CA-ELV-03 : transféré le 15 janvier, il n'apparaît plus dans les listes à partir de cette date. */
    public function test_un_depart_retire_l_eleve_des_listes_a_sa_date(): void
    {
        $this->travelTo(CarbonImmutable::create(2026, 12, 1));
        $inscription = $this->inscrire();
        $this->inscrire(['identite' => ['nom' => 'Bamba', 'prenoms' => 'Issa', 'sexe' => 'M']]);
        $this->travelTo(CarbonImmutable::create(2027, 1, 20));
        $mouvements = app(Mouvements::class);
        $quinzeJanvier = CarbonImmutable::create(2027, 1, 15);

        $this->refus(fn () => $mouvements->enregistrerDepart($inscription, TypeDepart::Transfert, $quinzeJanvier, 'Mutation du père', ''), "l'établissement qui accueille");
        $this->refus(fn () => $mouvements->enregistrerDepart($inscription, TypeDepart::Exclusion, $quinzeJanvier, 'Faute grave', null), 'conseil de discipline');

        $mouvements->enregistrerDepart($inscription, TypeDepart::Transfert, $quinzeJanvier, 'Mutation du père', 'Lycée moderne de Bouaké');

        $listes = app(ListesClasse::class);
        $this->assertSame(['BAMBA', 'KOUASSI'], $listes->eleves($this->sixieme1, CarbonImmutable::create(2027, 1, 14))->pluck('eleve.nom')->all());
        $this->assertSame(['BAMBA'], $listes->eleves($this->sixieme1, $quinzeJanvier)->pluck('eleve.nom')->all());
        $this->assertSame(1, app(Inscriptions::class)->effectifs($this->annee)->get($this->sixieme1->id));

        // Rien n'est supprimé : l'élève reste dans l'historique de sa classe.
        $inscription->refresh();
        $this->assertSame(['partie', $this->sixieme1->id, 'Lycée moderne de Bouaké'], [$inscription->etat->value, $inscription->classe_id, $inscription->etablissement_accueil]);
        $this->refus(fn () => $mouvements->changerDeClasse($inscription, $this->sixieme2, $quinzeJanvier, null, $this->secretaire), 'a quitté l\'établissement');
    }

    /** ELV-08 : réintégration sur la même fiche, départ annulé gardé au journal. */
    public function test_reintegrer_un_eleve(): void
    {
        $inscription = $this->inscrire();
        $mouvements = app(Mouvements::class);
        $mouvements->enregistrerDepart($inscription, TypeDepart::Abandon, CarbonImmutable::today(), 'Raisons familiales', null);

        $this->refus(fn () => $mouvements->reintegrer($inscription->refresh(), ''), 'motif de la réintégration');
        $mouvements->reintegrer($inscription, 'Retour après accord de la famille');

        $inscription->refresh();
        $this->assertSame(['active', null, null], [$inscription->etat->value, $inscription->date_depart, $inscription->type_depart]);
        $this->assertTrue(DB::table('journal_audit')->where('sujet_id', $inscription->id)->where('action', 'reintegration')->exists());
        $this->assertSame(1, Inscription::query()->count());
    }

    public function test_depart_et_changement_depuis_la_fiche(): void
    {
        $inscription = $this->inscrire();
        $this->connecter($this->secretaire, $this->entite);

        Livewire::test(FicheEleve::class, ['eleve' => $inscription->eleve_id])
            ->call('ouvrirChangement')->assertSee('6e 2')
            ->set('mouvement.classe', $this->sixieme2->id)->call('changerDeClasse')->assertHasNoErrors()
            ->set('section', 'historique')->assertSee('6e 1 → 6e 2')
            ->set('section', 'scolarite')
            ->call('ouvrirDepart')->set('mouvement.type', 'abandon')->set('mouvement.motif', 'Déménagement')
            ->call('enregistrerDepart')->assertHasNoErrors()
            ->assertSee('Partie')->assertSee('Réintégrer');

        $this->assertSame('partie', $inscription->refresh()->etat->value);

        // La secrétaire n'agit que dans son rôle : le directeur consulte.
        $this->connecter($this->creerUtilisateur($this->entite, 'directeur'), $this->entite);
        Livewire::test(FicheEleve::class, ['eleve' => $inscription->eleve_id])->call('ouvrirReintegration')->assertForbidden();
    }
}
