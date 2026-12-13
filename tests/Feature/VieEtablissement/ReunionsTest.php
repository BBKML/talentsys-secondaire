<?php

namespace Tests\Feature\VieEtablissement;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Pedagogie\Services\Personnels;
use App\Domaine\Portail\Services\SuiviFamille;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\VieEtablissement\Enums\StatutReunion;
use App\Domaine\VieEtablissement\Modeles\ParticipantReunion;
use App\Domaine\VieEtablissement\Modeles\Reunion;
use App\Domaine\VieEtablissement\Services\Coges;
use App\Domaine\VieEtablissement\Services\Reunions;
use App\Livewire\VieEtablissement\FicheReunion;
use App\Livewire\VieEtablissement\Reunions as EcranReunions;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use ReflectionMethod;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Eleves\ElevesTestCase;

/**
 * ETB-02 (v1.1, L8) : réunions. CA-ETB-02 : la convocation des parents d'une classe part par e-mail
 * à tous les contacts prioritaires qui ont une adresse ; les autres sont listés pour une convocation
 * papier. RG-ETB-03 : un procès-verbal validé est figé ; une correction crée une version 2.
 */
class ReunionsTest extends ElevesTestCase
{
    private User $surveillant;

    private User $directeur;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-10-15 09:00'));
        $this->stockageIsole();
        $this->surveillant = $this->creerUtilisateur($this->entite, 'surveillant', ['doit_changer_mdp' => false]);
        $this->directeur = $this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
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

    /** @param  array<string, mixed>  $valeurs */
    private function programmer(array $valeurs = []): Reunion
    {
        return app(Reunions::class)->programmer($valeurs + [
            'type' => 'parents', 'titre' => 'Rencontre parents-professeurs', 'debut_le' => '2026-10-22T15:00',
            'lieu' => 'Salle polyvalente', 'ordre_du_jour' => "Résultats du 1er trimestre\nDiscipline", 'classes' => [$this->sixieme1->id],
        ], $this->surveillant);
    }

    public function test_ca_etb_02_convocation_des_parents_par_e_mail_et_liste_papier(): void
    {
        $awa = $this->inscrire(['responsables' => [['telephone' => '0707123456', 'nom' => 'Kouassi', 'prenoms' => 'Jean', 'lien' => 'pere', 'email' => 'jean.kouassi@exemple.ci'], ['telephone' => '0505123456', 'nom' => 'Kouassi', 'prenoms' => 'Marie', 'lien' => 'mere', 'email' => 'marie@exemple.ci']]]);
        $this->inscrire(['identite' => ['nom' => 'Yao', 'prenoms' => 'Paul', 'sexe' => 'M', 'date_naissance' => '2014-02-02'], 'responsables' => [['telephone' => '0708080801', 'nom' => 'Yao', 'prenoms' => 'Koffi', 'lien' => 'pere']]]);
        // Élève d'une autre classe : ses parents ne sont pas convoqués.
        $bamba = $this->inscrire(['identite' => ['nom' => 'Bamba', 'prenoms' => 'Ali', 'sexe' => 'M', 'date_naissance' => '2014-03-03'], 'responsables' => [['telephone' => '0708080802', 'nom' => 'Bamba', 'prenoms' => 'Issa', 'lien' => 'pere', 'email' => 'issa@exemple.ci']]], $this->sixieme2);

        $reunion = $this->programmer();
        // Audit B-07 : les classes convoquées sont dans reunion_classe, avec leur clé étrangère.
        $this->assertSame([$this->sixieme1->id], $reunion->classes()->allRelatedIds()->map(fn ($id) => (int) $id)->all());
        $this->refus(fn () => $this->programmer(['classes' => [$this->sixieme1->id, 999999]]), 'n’existe pas dans cet établissement');
        $agenda = fn (Inscription $inscription) => collect(app(SuiviFamille::class)->calendrier($inscription))->where('nature', 'Réunion de parents')->count();
        $this->assertSame([1, 0], [$agenda($awa), $agenda($bamba)], 'La réunion paraît dans le calendrier des familles de la classe seulement.');
        $bilan = app(Reunions::class)->convoquer($reunion, $this->surveillant);

        $this->assertSame(['emails' => 1, 'papier' => 1, 'notifies' => 0], $bilan);
        $emails = MessageSortant::query()->where('origine_type', 'reunion')->where('canal', 'email')->get();
        $this->assertSame(['jean.kouassi@exemple.ci'], $emails->pluck('destinataire')->all(), 'Le contact prioritaire seulement, pas le second parent.');
        $this->assertStringContainsString('Salle polyvalente', $emails->first()->contenu);
        $this->assertStringContainsString('Résultats du 1er trimestre', $emails->first()->contenu);
        $courrier = MessageSortant::query()->where('origine_type', 'reunion')->where('canal', MessageSortant::CANAL_COURRIER)->sole();
        $this->assertSame(MessageSortant::A_IMPRIMER, $courrier->statut);
        $this->assertStringContainsString('YAO Koffi', $courrier->destinataire);

        $papier = ParticipantReunion::query()->where('reunion_id', $reunion->id)->get()->filter->surPapier();
        $this->assertCount(1, $papier);
        $this->assertStringContainsString('YAO Paul', $papier->first()->nom);
        $this->assertNotNull(ParticipantReunion::query()->where('reunion_id', $reunion->id)->whereNotNull('message_sortant_id')->sole()->tuteur_id);
        $this->assertSame($awa->eleve->responsabilites()->where('contact_prioritaire', true)->value('tuteur_id'), ParticipantReunion::query()->whereNotNull('message_sortant_id')->value('tuteur_id'));

        // Une seconde convocation (lieu changé) prévient de nouveau, sans doubler les participants.
        app(Reunions::class)->modifier($reunion, ['type' => 'parents', 'titre' => $reunion->titre, 'debut_le' => '2026-10-22T16:00', 'lieu' => 'Préau', 'classes' => [$this->sixieme1->id]], $this->surveillant);
        app(Reunions::class)->convoquer($reunion->fresh(), $this->surveillant);
        $this->assertSame(2, ParticipantReunion::query()->where('reunion_id', $reunion->id)->count());
        $this->assertSame(2, MessageSortant::query()->where('origine_type', 'reunion')->where('canal', 'email')->count());
        $this->assertSame(0, DB::table('journal_audit')->where('action', 'public_modifie')->count(), 'Mêmes classes : rien à noter.');

        // Le public change : noté au journal, avant et après.
        app(Reunions::class)->modifier($reunion->fresh(), ['type' => 'parents', 'titre' => $reunion->titre, 'debut_le' => '2026-10-22T16:00', 'lieu' => 'Préau', 'classes' => [$this->sixieme2->id, $this->sixieme1->id]], $this->surveillant);
        $trace = DB::table('journal_audit')->where('sujet_type', 'reunion')->where('action', 'public_modifie')->sole();
        $this->assertEquals(['avant' => ['classes' => [$this->sixieme1->id], 'personnels' => []], 'apres' => ['classes' => collect([$this->sixieme1->id, $this->sixieme2->id])->sort()->values()->all(), 'personnels' => []]],
            json_decode((string) $trace->apres, true));
        $this->assertSame(1, $agenda($bamba));

        $this->travelTo(CarbonImmutable::parse('2026-10-23 09:00'));
        $this->refus(fn () => app(Reunions::class)->convoquer($reunion->fresh(), $this->surveillant), 'passée');
    }

    public function test_etb_02_personnel_et_assemblee_generale_du_coges(): void
    {
        $personnels = app(Personnels::class);
        $kone = $personnels->creer(['nom' => 'Koné', 'prenoms' => 'Ali', 'telephone' => '0102020204', 'email' => 'ali.kone@exemple.ci', 'sexe' => 'M', 'fonction' => 'enseignant', 'statut_contrat' => 'permanent', 'charge_statutaire' => '18'], []);
        $yao = $personnels->creer(['nom' => 'Yao', 'prenoms' => 'Ama', 'telephone' => '0102020205', 'sexe' => 'F', 'fonction' => 'enseignant', 'statut_contrat' => 'permanent', 'charge_statutaire' => '18'], []);
        $compteYao = $this->creerUtilisateur($this->entite, 'enseignant', ['doit_changer_mdp' => false, 'personnel_id' => $yao->id]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);

        $reunion = $this->programmer(['type' => 'personnel', 'titre' => 'Réunion de rentrée', 'classes' => [], 'personnels' => [$kone->id, $yao->id]]);
        $this->assertEqualsCanonicalizing([$kone->id, $yao->id], $reunion->personnels()->allRelatedIds()->map(fn ($id) => (int) $id)->all());
        $this->assertSame(['emails' => 1, 'papier' => 0, 'notifies' => 1], app(Reunions::class)->convoquer($reunion, $this->surveillant));
        $this->assertSame(1, $compteYao->notifications()->count());

        // Assemblée générale du COGES : les membres en mandat.
        app(Coges::class)->activer(true, $this->directeur);
        $tresorier = $this->creerUtilisateur($this->entite, 'tresorier_coges', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        app(Coges::class)->enregistrerMembre(['nom' => 'Diallo', 'prenoms' => 'Fanta', 'fonction' => 'president', 'debut_mandat' => '2025-10-01', 'email' => 'fanta@exemple.ci'], $tresorier);
        app(Coges::class)->enregistrerMembre(['nom' => 'Touré', 'prenoms' => 'Moussa', 'fonction' => 'membre', 'debut_mandat' => '2025-10-01'], $tresorier);
        $ag = $this->programmer(['type' => 'ag_coges', 'titre' => 'Assemblée générale du COGES', 'classes' => []]);
        $this->assertSame(['emails' => 1, 'papier' => 1, 'notifies' => 0], app(Reunions::class)->convoquer($ag, $this->surveillant));

        $this->refus(fn () => $this->programmer(['classes' => []]), 'au moins une classe');
    }

    /** Audit B-07 : la mise à jour reprend les classes et le personnel écrits en JSON ; un identifiant disparu est écarté. */
    public function test_reprise_du_public_ecrit_en_json(): void
    {
        $reunion = $this->programmer();
        DB::table('reunion_classe')->delete();
        DB::table('reunions')->where('id', $reunion->id)->update(['cible' => json_encode(['classes' => [$this->sixieme2->id, $this->sixieme1->id, 999999], 'personnels' => [999999]])]);

        $migration = require database_path('migrations/2027_01_12_000070_normalisation_json.php');
        (new ReflectionMethod($migration, 'reprendreCibles'))->invoke($migration);

        $this->assertEqualsCanonicalizing([$this->sixieme1->id, $this->sixieme2->id], $reunion->classes()->allRelatedIds()->map(fn ($id) => (int) $id)->all());
        $this->assertSame([], $reunion->personnels()->allRelatedIds()->all());
        $this->assertNull(DB::table('reunions')->where('id', $reunion->id)->value('cible'), 'Une seule source : la colonne JSON est vidée.');
    }

    public function test_rg_etb_03_proces_verbal_valide_fige_et_correction_en_version_2(): void
    {
        $this->inscrire(['responsables' => [['telephone' => '0707123456', 'nom' => 'Kouassi', 'prenoms' => 'Jean', 'lien' => 'pere', 'email' => 'jean@exemple.ci']]]);
        $reunions = app(Reunions::class);
        $reunion = $this->programmer();
        $reunions->convoquer($reunion, $this->surveillant);
        $this->refus(fn () => $reunions->redigerPv($reunion, 'Trop tôt', $this->surveillant), 'après la réunion');

        $this->travelTo(CarbonImmutable::parse('2026-10-22 18:00'));
        $participant = ParticipantReunion::query()->where('reunion_id', $reunion->id)->sole();
        $reunions->noterPresences($reunion, [$participant->id => true], $this->surveillant);
        $reunions->ajouterPresent($reunion, 'M. Ouattara, inspecteur', $this->surveillant);
        $reunions->redigerPv($reunion->fresh(), 'Les résultats du trimestre ont été présentés.', $this->surveillant);
        $this->assertSame(StatutReunion::Tenue, $reunion->fresh()->statut);

        $this->refus(fn () => $reunions->validerPv($reunion->fresh(), $this->surveillant), 'directeur');
        $reunions->validerPv($reunion->fresh(), $this->directeur);
        $reunion->refresh();
        $this->assertNotNull($reunion->pv_valide_le);
        $v1 = Storage::disk('local')->get($reunion->pv_chemin);
        $this->assertStringStartsWith('%PDF', (string) $v1);

        // Figé : ni le texte ni les présences ne changent.
        $this->refus(fn () => $reunions->redigerPv($reunion, 'Autre texte', $this->surveillant), 'figé');
        $this->refus(fn () => $reunions->noterPresences($reunion, [], $this->surveillant), 'figée');

        // Correction : version 2, la version 1 reste.
        $this->refus(fn () => $reunions->corrigerPv($reunion, '', $this->surveillant), 'motif');
        $reunions->corrigerPv($reunion, 'Nom de l’inspecteur mal orthographié', $this->surveillant);
        $reunion->refresh();
        $this->assertSame(2, $reunion->pv_version);
        $this->assertNull($reunion->pv_valide_le);
        $this->assertSame([1], $reunions->versionsValidees($reunion));
        $this->assertSame($v1, $reunions->pdfPv($reunion, 1), 'La version 1 validée reste telle quelle.');
        $reunions->redigerPv($reunion, 'Les résultats du trimestre ont été présentés (version corrigée).', $this->surveillant);
        $reunions->validerPv($reunion->fresh(), $this->directeur);
        $this->assertSame([1, 2], $reunions->versionsValidees($reunion->fresh()));
        $this->assertTrue(Storage::disk('local')->exists('reunions/'.$this->entite->id.'/'.$reunion->id.'/pv-v2.pdf'));
    }

    public function test_etb_02_ecrans_et_droits(): void
    {
        $this->connecter($this->surveillant, $this->entite);
        $this->get(route('reunions'))->assertOk()->assertSee('Programmer une réunion');
        Livewire::test(EcranReunions::class)
            ->call('ouvrirProgrammation')->assertSee('Classes dont les parents sont convoqués')
            ->set('saisie.classes', [(string) $this->sixieme1->id])->set('saisie.lieu', 'Préau')
            ->call('programmer')->assertHasNoErrors()->assertRedirect();
        $reunion = Reunion::query()->sole();
        $this->get(route('reunions.fiche', $reunion->id))->assertOk()->assertSee('Envoyer les convocations');
        Livewire::test(FicheReunion::class, ['reunion' => $reunion->id])->call('convoquer')->assertSee('Convocations envoyées');

        // Secrétaire : lecture seule ; enseignant : aucun accès.
        $this->connecter($this->secretaire, $this->entite);
        $this->get(route('reunions'))->assertOk()->assertDontSee('Programmer une réunion');
        $this->get(route('reunions.fiche', $reunion->id))->assertOk()->assertDontSee('Envoyer les convocations');
        $this->connecter($this->creerUtilisateur($this->entite, 'enseignant', ['doit_changer_mdp' => false]), $this->entite);
        $this->get(route('reunions'))->assertForbidden();

        // Le directeur valide le PV depuis la fiche, puis le PDF figé se télécharge.
        $this->travelTo(CarbonImmutable::parse($reunion->debut_le->addHours(3)));
        $this->connecter($this->surveillant, $this->entite);
        Livewire::test(FicheReunion::class, ['reunion' => $reunion->id])->set('pv', 'Compte rendu de la rencontre.')->call('enregistrerPv');
        $this->connecter($this->directeur, $this->entite);
        Livewire::test(FicheReunion::class, ['reunion' => $reunion->id])->assertSee('Valider le procès-verbal')->call('validerPv')->assertSee('figée');
        $this->get(route('reunions.pv', $reunion->id))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }
}
