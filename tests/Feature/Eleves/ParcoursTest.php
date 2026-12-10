<?php

namespace Tests\Feature\Eleves;

use App\Domaine\Eleves\Enums\TypeDocument;
use App\Domaine\Eleves\Modeles\ParcoursAnterieur;
use App\Domaine\Eleves\Services\DocumentsEleves;
use App\Domaine\Eleves\Services\Parcours;
use App\Domaine\Evaluations\Enums\StatutBulletin;
use App\Domaine\Evaluations\Modeles\Bulletin;
use App\Domaine\Evaluations\Services\ConseilsClasse;
use App\Domaine\Evaluations\Services\Notes;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Periode;
use App\Livewire\Eleves\FicheEleve;
use App\Livewire\Inscriptions\NouvelleInscription;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * ELV-14 (v1.1) : parcours scolaire. CA-ELV-07 : une ligne par année, identique aux bulletins
 * annuels validés ; années d'avant l'arrivée saisies à l'inscription ou sur la fiche ;
 * imprimable pour un dossier de transfert.
 */
class ParcoursTest extends EvaluationsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->stockageIsole();
    }

    /** Trois trimestres notés puis trois conseils validés : bulletins annuels de la 6e 1. */
    private function finirLAnnee(): void
    {
        $notes = app(Notes::class);
        foreach (['2026-10-05', '2027-01-20', '2027-05-10'] as $date) {
            $evaluation = $this->evaluation(['date_evaluation' => $date]);
            foreach ([0 => '14', 1 => '9', 2 => '6'] as $indice => $note) {
                $notes->saisir($evaluation, $this->eleves[$indice], $note, $this->professeur);
            }
        }
        $this->noterEspagnolCommeLesMaths();
        $this->connecter($this->censeur, $this->entite);
        $conseils = app(ConseilsClasse::class);
        foreach (Periode::query()->where('annee_scolaire_id', $this->annee->id)->orderBy('ordre')->get() as $periode) {
            $conseils->valider($conseils->ouvrir($periode, $this->sixieme1), $this->censeur);
        }
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
    }

    public function test_ca_elv_07_le_parcours_reprend_les_bulletins_annuels_valides_et_les_annees_d_avant(): void
    {
        $marc = $this->eleves[0];
        app(Parcours::class)->enregistrer($marc->eleve, [
            'annee' => '2025-2026', 'etablissement' => 'EPP Cocody 2', 'classe' => 'CM2', 'moyenne' => '15,5', 'rang' => '3', 'decision' => 'Admis en 6e',
        ], $this->secretaire);
        $this->finirLAnnee();

        $lignes = app(Parcours::class)->lignes($marc->eleve->fresh());
        $this->assertSame(['2025-2026', '2026-2027'], array_column($lignes, 'annee'));
        $this->assertSame(['EPP Cocody 2', 'CM2', '15,50', '3', 'Admis en 6e'], [$lignes[0]['etablissement'], $lignes[0]['classe'], $lignes[0]['moyenne'], $lignes[0]['rang'], $lignes[0]['decision']]);

        $annuel = Bulletin::query()->where('inscription_id', $marc->id)->whereNull('periode_id')->where('statut', StatutBulletin::Valide)->sole()->donnees['contenu'];
        $this->assertSame('Collège Les Flamboyants', $lignes[1]['etablissement']);
        $this->assertSame($this->sixieme1->nom, $lignes[1]['classe']);
        $this->assertSame([$annuel['moyenne'], $annuel['rang'], $annuel['decision']], [$lignes[1]['moyenne'], $lignes[1]['rang'], $lignes[1]['decision']], 'Identique au bulletin annuel validé.');
        $this->assertSame(['14,00', '1er', 'Admis(e) en Cinquième'], [$lignes[1]['moyenne'], $lignes[1]['rang'], $lignes[1]['decision']]);

        // Imprimable pour un dossier de transfert.
        $document = app(DocumentsEleves::class)->delivrer($marc->fresh(), TypeDocument::ParcoursScolaire, $this->secretaire);
        $this->assertStringStartsWith('PS-2026-', $document->numero);
        $this->assertStringStartsWith('%PDF', app(DocumentsEleves::class)->contenu($document));
    }

    public function test_elv_14_controles_de_saisie(): void
    {
        $parcours = app(Parcours::class);
        $eleve = $this->eleves[1]->eleve;
        $base = ['annee' => '2025-2026', 'etablissement' => 'Collège Moderne', 'classe' => 'CM2'];
        foreach ([
            'année mal écrite' => ['annee' => '2025'] + $base,
            'établissement manquant' => ['etablissement' => ''] + $base,
            'moyenne sur 20' => ['moyenne' => '21'] + $base,
            'examen inconnu' => ['examen' => 'CEPE'] + $base,
            'année déjà chez nous' => ['annee' => '2026-2027'] + $base,
        ] as $cas => $donnees) {
            try {
                $parcours->enregistrer($eleve, $donnees, $this->secretaire);
                $this->fail("Refus attendu : $cas.");
            } catch (RegleMetierException) {
            }
        }

        $ligne = $parcours->enregistrer($eleve, $base, $this->secretaire);
        try {
            $parcours->enregistrer($eleve, $base, $this->secretaire);
            $this->fail('Une seule ligne par année.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('figure déjà', $erreur->getMessage());
        }
        $parcours->enregistrer($eleve, ['moyenne' => '12,75'] + $base, $this->secretaire, $ligne);
        $this->assertSame('12.75', $ligne->fresh()->moyenne_annuelle);

        $this->expectException(RegleMetierException::class);
        $parcours->enregistrer($eleve, ['annee' => '2024-2025'] + $base, $this->professeur);
    }

    public function test_elv_14_annee_precedente_saisie_a_l_inscription_puis_completee_sur_la_fiche(): void
    {
        $this->connecter($this->secretaire, $this->entite);
        Livewire::test(NouvelleInscription::class)
            ->set('nom', 'Yao')->set('prenoms', 'Jean')->set('sexe', 'M')->set('dateNaissance', '2013-03-03')
            ->set('responsables.0.telephone', '0709090909')->set('responsables.0.nom', 'Yao')->set('responsables.0.prenoms', 'Paul')->set('responsables.0.lien', 'pere')
            ->set('niveauId', $this->sixieme1->niveau_id)->set('classeId', $this->sixieme1->id)
            ->set('anterieur.annee', '2025-2026')->set('anterieur.etablissement', 'EPP Plateau')->set('anterieur.classe', 'CM2')->set('anterieur.moyenne', '13,4')
            ->call('inscrire')->assertHasNoErrors();

        $ligne = ParcoursAnterieur::query()->sole();
        $this->assertSame(['2025-2026', 'EPP Plateau', 'CM2', '13.40'], [$ligne->annee_libelle, $ligne->etablissement, $ligne->classe_libelle, $ligne->moyenne_annuelle]);

        Livewire::test(FicheEleve::class, ['eleve' => $ligne->eleve_id])
            ->set('section', 'historique')
            ->assertSee('Parcours scolaire')->assertSee('EPP Plateau')->assertSee('13,40')
            ->call('ouvrirAnterieur')
            ->set('anterieur.annee', '2024-2025')->set('anterieur.etablissement', 'EPP Plateau')->set('anterieur.classe', 'CM1')
            ->call('enregistrerAnterieur')->assertHasNoErrors()
            ->assertSee('CM1');
        $this->assertSame(2, ParcoursAnterieur::query()->count());
    }
}
