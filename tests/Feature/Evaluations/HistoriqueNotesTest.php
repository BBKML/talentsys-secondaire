<?php

namespace Tests\Feature\Evaluations;

use App\Domaine\Evaluations\Enums\EtatNote;
use App\Domaine\Evaluations\Enums\SourceNote;
use App\Domaine\Evaluations\Modeles\Evaluation;
use App\Domaine\Evaluations\Modeles\HistoriqueNote;
use App\Domaine\Evaluations\Services\HistoriqueNotes;
use App\Domaine\Evaluations\Services\ImportNotes;
use App\Domaine\Evaluations\Services\Notes;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Livewire\Evaluations\SaisieNotes;
use Livewire\Livewire;

/**
 * S1-02 : toute modification ou tout effacement d'une note existante est conservé,
 * quelle qu'en soit la source ; la première saisie et une saisie identique ne le sont pas.
 */
class HistoriqueNotesTest extends EvaluationsTestCase
{
    private Evaluation $evaluation;

    private Notes $notes;

    protected function setUp(): void
    {
        parent::setUp();
        $this->notes = app(Notes::class);
        $this->evaluation = $this->evaluation();
    }

    /** @return list<HistoriqueNote> */
    private function historique(): array
    {
        return HistoriqueNote::query()->where('evaluation_id', $this->evaluation->id)->orderBy('id')->get()->all();
    }

    public function test_premiere_saisie_et_saisie_identique_non_journalisees(): void
    {
        $this->notes->saisir($this->evaluation, $this->eleves[0], '8', $this->professeur);
        $this->notes->saisir($this->evaluation, $this->eleves[0], '8,00', $this->professeur);

        $this->assertSame([], $this->historique());
    }

    public function test_modification_a_l_ecran_puis_effacement(): void
    {
        $this->notes->saisir($this->evaluation, $this->eleves[0], '8', $this->professeur);
        $this->notes->saisir($this->evaluation, $this->eleves[0], '14', $this->professeur);
        $this->notes->saisir($this->evaluation, $this->eleves[0], 'a', $this->professeur);
        $this->notes->saisir($this->evaluation, $this->eleves[0], '', $this->professeur);

        $lignes = $this->historique();
        $this->assertCount(3, $lignes);
        $this->assertSame([EtatNote::Notee, '8.00', EtatNote::Notee, '14.00', SourceNote::Ecran, $this->professeur->id],
            [$lignes[0]->ancien_etat, $lignes[0]->ancienne_valeur, $lignes[0]->nouvel_etat, $lignes[0]->nouvelle_valeur, $lignes[0]->source, $lignes[0]->auteur_id]);
        $this->assertSame([EtatNote::Absent, null], [$lignes[1]->nouvel_etat, $lignes[1]->nouvelle_valeur]);
        $this->assertSame([EtatNote::Absent, null, null], [$lignes[2]->ancien_etat, $lignes[2]->nouvel_etat, $lignes[2]->nouvelle_valeur], 'Effacement : plus de note.');

        $phrases = app(HistoriqueNotes::class)->phrases($this->evaluation, $this->eleves[0]->id, $this->professeur);
        $this->assertMatchesRegularExpression('#^Le \d{2}/\d{2}/\d{4} à \d{1,2} h \d{2}, '.preg_quote($this->professeur->nomComplet(), '#').' a changé la note de 8 à 14 \(écran de saisie\)\.$#u', $phrases[0]);
        $this->assertStringContainsString('a effacé la note « absent »', $phrases[2]);
    }

    public function test_import_excel_qui_ecrase_une_note(): void
    {
        $this->notes->saisir($this->evaluation, $this->eleves[0], '8', $this->professeur);

        app(ImportNotes::class)->importer($this->evaluation, [
            ['inscription_id' => $this->eleves[0]->id, 'saisie' => '11', 'erreur' => null, 'change' => true],
            ['inscription_id' => $this->eleves[1]->id, 'saisie' => '13', 'erreur' => null, 'change' => true],
        ], $this->professeur);

        $lignes = $this->historique();
        $this->assertCount(1, $lignes, 'La note de Brou était une première saisie.');
        $this->assertSame([SourceNote::Import, '8.00', '11.00'], [$lignes[0]->source, $lignes[0]->ancienne_valeur, $lignes[0]->nouvelle_valeur]);
    }

    public function test_correction_du_censeur_avec_motif(): void
    {
        $this->notes->saisir($this->evaluation, $this->eleves[0], '8', $this->professeur);
        $this->notes->saisir($this->evaluation, $this->eleves[0], '9', $this->censeur, 'Erreur de report de la copie');

        $ligne = $this->historique()[0];
        $this->assertSame([SourceNote::Correction, 'Erreur de report de la copie', $this->censeur->id], [$ligne->source, $ligne->motif, $ligne->auteur_id]);
        $this->assertStringEndsWith('(correction du censeur). Motif : Erreur de report de la copie.', app(HistoriqueNotes::class)->phrase($ligne));
    }

    public function test_grille_collage_et_rejeu_hors_connexion(): void
    {
        $this->notes->saisir($this->evaluation, $this->eleves[0], '8', $this->professeur);
        $this->notes->saisir($this->evaluation, $this->eleves[1], '9', $this->professeur);
        $this->connecter($this->professeur, $this->entite);

        Livewire::test(SaisieNotes::class, ['evaluation' => $this->evaluation->id])
            ->call('enregistrerNote', $this->eleves[0]->id, '12', 'collage')
            ->assertReturned(['ok' => true, 'affichage' => '12', 'modifiee' => true])
            ->call('enregistrerNote', $this->eleves[1]->id, '15', 'hors_connexion')
            ->call('enregistrerNote', $this->eleves[2]->id, '10', 'correction')
            ->assertReturned(['ok' => true, 'affichage' => '10', 'modifiee' => false]);

        $this->assertSame([SourceNote::Collage, SourceNote::HorsConnexion], array_map(fn (HistoriqueNote $l) => $l->source, $this->historique()),
            'La grille ne peut pas se dire « correction » : seule une vraie correction l’est.');
    }

    public function test_historique_ni_modifiable_ni_supprimable(): void
    {
        $this->notes->saisir($this->evaluation, $this->eleves[0], '8', $this->professeur);
        $this->notes->saisir($this->evaluation, $this->eleves[0], '14', $this->professeur);
        $ligne = $this->historique()[0];

        try {
            $ligne->update(['nouvelle_valeur' => '20']);
            $this->fail('Modification refusée attendue.');
        } catch (RegleMetierException) {
        }
        try {
            $ligne->delete();
            $this->fail('Suppression refusée attendue.');
        } catch (RegleMetierException) {
        }

        $this->assertSame('14.00', HistoriqueNote::query()->findOrFail($ligne->id)->nouvelle_valeur);
    }

    public function test_l_enseignant_ne_voit_que_ses_modifications_le_censeur_voit_tout(): void
    {
        $this->notes->saisir($this->evaluation, $this->eleves[0], '8', $this->professeur);
        $this->notes->saisir($this->evaluation, $this->eleves[0], '9', $this->censeur, 'Erreur de report');
        $this->notes->saisir($this->evaluation, $this->eleves[1], '10', $this->professeur);
        $this->notes->saisir($this->evaluation, $this->eleves[1], '11', $this->professeur);
        $historique = app(HistoriqueNotes::class);

        $this->assertSame([$this->eleves[1]->id], $historique->inscriptionsModifiees($this->evaluation, $this->professeur));
        $this->assertCount(0, $historique->phrases($this->evaluation, $this->eleves[0]->id, $this->professeur));
        $this->assertEqualsCanonicalizing([$this->eleves[0]->id, $this->eleves[1]->id], $historique->inscriptionsModifiees($this->evaluation, $this->censeur));
        $this->assertCount(1, $historique->phrases($this->evaluation, $this->eleves[0]->id, $this->censeur));

        $this->connecter($this->professeur, $this->entite);
        Livewire::test(SaisieNotes::class, ['evaluation' => $this->evaluation->id])
            ->assertSee('Modifiée')
            ->call('voirHistorique', $this->eleves[0]->id)
            ->assertForbidden();

        $this->connecter($this->censeur, $this->entite);
        Livewire::test(SaisieNotes::class, ['evaluation' => $this->evaluation->id])
            ->call('voirHistorique', $this->eleves[0]->id)
            ->assertSee('a changé la note de 8 à 9 (correction du censeur)');
    }

    public function test_cloisonnement_par_campus(): void
    {
        $this->notes->saisir($this->evaluation, $this->eleves[0], '8', $this->professeur);
        $this->notes->saisir($this->evaluation, $this->eleves[0], '14', $this->professeur);
        $autre = $this->creerEntite(['nom' => 'Campus de Yamoussoukro']);

        $this->assertSame(1, HistoriqueNote::query()->count());
        $this->assertSame(0, app(EntiteCourante::class)->pour($autre->id, fn () => HistoriqueNote::query()->count()));
    }
}
