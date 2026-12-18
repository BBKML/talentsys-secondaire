<?php

namespace Tests\Feature\VieScolaire;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Support\Menu;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Enums\TypeDepart;
use App\Domaine\Pedagogie\Services\Personnels;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\DemandeValidation;
use App\Domaine\Socle\Services\DemandesValidation;
use App\Domaine\Socle\Services\Parametres;
use App\Domaine\VieScolaire\Enums\StatutAbsence;
use App\Domaine\VieScolaire\Enums\StatutConseilDiscipline;
use App\Domaine\VieScolaire\Enums\StatutSanction;
use App\Domaine\VieScolaire\Modeles\Absence;
use App\Domaine\VieScolaire\Modeles\ConseilDiscipline;
use App\Domaine\VieScolaire\Modeles\MembreConseilDiscipline;
use App\Domaine\VieScolaire\Modeles\MotifDisciplinaire;
use App\Domaine\VieScolaire\Modeles\Sanction;
use App\Domaine\VieScolaire\Modeles\TypeSanction;
use App\Domaine\VieScolaire\Services\Absences;
use App\Domaine\VieScolaire\Services\Appels;
use App\Domaine\VieScolaire\Services\ConseilsDiscipline;
use App\Domaine\VieScolaire\Services\ElevesARisque;
use App\Domaine\VieScolaire\Services\NotificationsAbsences;
use App\Domaine\VieScolaire\Services\Sanctions;
use App\Livewire\VieScolaire\Discipline;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use ReflectionMethod;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * L5-b : sanctions (VIE-06, P-SUR-4), propositions des enseignants, exclusions validées par le
 * directeur (RG-VIE-04, RG-VIE-05), conseil de discipline (VIE-07), élèves à risque (VIE-08).
 * Lundi 7 septembre 2026, 8 h.
 */
class DisciplineTest extends EvaluationsTestCase
{
    private User $surveillant;

    private User $directeur;

    protected function setUp(): void
    {
        parent::setUp();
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

    /** @return array<string, mixed> */
    private function donnees(string $code, array $plus = []): array
    {
        return $plus + [
            'type_sanction_id' => TypeSanction::query()->where('code', $code)->value('id'),
            'motif_disciplinaire_id' => MotifDisciplinaire::query()->where('libelle', 'Indiscipline')->value('id'),
            'date_faits' => CarbonImmutable::today()->toDateString(),
            'description' => 'Bavardages répétés malgré les rappels.',
        ];
    }

    private function valider(Sanction $sanction, bool $accord = true): void
    {
        app(DemandesValidation::class)->decider(DemandeValidation::query()->findOrFail($sanction->fresh()->demande_validation_id), $this->directeur, $accord, $accord ? null : 'Disproportionné');
    }

    public function test_un_avertissement_est_prononce_et_le_parent_prevenu(): void
    {
        $sanctions = app(Sanctions::class);

        $this->refus(fn () => $sanctions->prononcer($this->eleves[0], $this->donnees('AVT'), $this->professeur), 'Seule la vie scolaire');
        $this->refus(fn () => $sanctions->prononcer($this->eleves[0], $this->donnees('AVT', ['date_faits' => '2026-09-08']), $this->surveillant), 'date des faits');

        $sanction = $sanctions->prononcer($this->eleves[0], $this->donnees('AVT'), $this->surveillant);

        $this->assertSame(StatutSanction::Prononcee, $sanction->statut);
        $this->assertNotNull($sanction->parent_notifie_le);
        $this->assertStringContainsString('avertissement', (string) DB::table('messages_sortants')->value('contenu'));
    }

    public function test_l_enseignant_propose_pour_ses_classes_et_la_vie_scolaire_tranche(): void
    {
        $sanctions = app(Sanctions::class);
        $autreClasse = $this->inscrire(['identite' => ['nom' => 'Diallo', 'prenoms' => 'Ali', 'sexe' => 'M', 'date_naissance' => '2014-04-04'], 'responsables' => [['telephone' => '0701010104']]], $this->sixieme2);

        $this->refus(fn () => $sanctions->proposer($autreClasse, $this->donnees('BLA'), $this->professeur), 'vos classes');
        $proposition = $sanctions->proposer($this->eleves[1], $this->donnees('BLA'), $this->professeur);
        $this->assertSame(StatutSanction::Proposee, $proposition->statut);
        $this->assertSame(0, DB::table('messages_sortants')->count(), 'Une proposition ne prévient personne.');

        // La vie scolaire la reprend en avertissement.
        $prononcee = $sanctions->prononcer($this->eleves[1], $this->donnees('AVT'), $this->surveillant, null, $proposition);
        $this->assertSame($proposition->id, $prononcee->id);
        $this->assertSame(StatutSanction::Prononcee, $prononcee->fresh()->statut);
        $this->assertSame($this->professeur->id, $prononcee->fresh()->proposee_par);
        $this->refus(fn () => $sanctions->prononcer($this->eleves[1], $this->donnees('AVT'), $this->surveillant, null, $proposition), 'déjà été traitée');

        $autre = $sanctions->proposer($this->eleves[2], $this->donnees('RET'), $this->professeur);
        $this->refus(fn () => $sanctions->ecarter($autre, '', $this->surveillant), 'pourquoi');
        $sanctions->ecarter($autre, 'Déjà réglé avec la famille', $this->surveillant);
        $this->assertSame(StatutSanction::Annulee, $autre->fresh()->statut);
    }

    public function test_exclusion_temporaire_validee_par_le_directeur_et_notee_exclu_aux_appels(): void
    {
        $sanctions = app(Sanctions::class);
        $appels = app(Appels::class);
        $this->travelTo(CarbonImmutable::parse('2026-09-09 15:00'));
        $donnees = $this->donnees('EXT', ['date_debut' => '2026-09-09', 'date_fin' => '2026-09-10']);

        $this->refus(fn () => $sanctions->prononcer($this->eleves[0], ['date_debut' => '', 'date_fin' => ''] + $donnees, $this->surveillant), 'dates de l’exclusion');
        $exclusion = $sanctions->prononcer($this->eleves[0], $donnees, $this->surveillant);
        $this->assertSame(StatutSanction::EnAttente, $exclusion->statut);
        $this->assertFalse($sanctions->estExclu($this->eleves[0]->id, CarbonImmutable::today()), 'Sans effet avant la validation.');

        // Noté absent ce matin, avant la validation.
        $appels->valider($appels->ouvrir($this->sixieme1, CarbonImmutable::today(), 'matin', $this->surveillant), [$this->eleves[0]->id => ['statut' => 'absent']], $this->surveillant);
        $this->refus(fn () => app(DemandesValidation::class)->decider(DemandeValidation::query()->findOrFail($exclusion->fresh()->demande_validation_id), $this->surveillant, true), 'Votre rôle');
        $this->valider($exclusion);

        $this->assertSame(StatutSanction::Prononcee, $exclusion->fresh()->statut);
        $this->assertSame(StatutAbsence::Exclusion, Absence::query()->firstOrFail()->statut, 'RG-VIE-04 : l’absence du matin devient une heure d’exclusion.');

        // Le lendemain : la feuille le marque exclu et l'appel le note « exclusion », sans SMS d'absence.
        $this->travelTo(CarbonImmutable::parse('2026-09-10 15:00'));
        $appel = $appels->ouvrir($this->sixieme1, CarbonImmutable::today(), 'matin', $this->surveillant);
        $ligne = collect($appels->feuille($appel))->firstWhere('inscription.id', $this->eleves[0]->id);
        $this->assertTrue($ligne['exclu']);
        $this->assertSame('absent', $ligne['statut']);
        $appels->valider($appel, [$this->eleves[0]->id => ['statut' => 'absent']], $this->surveillant);
        $this->assertSame(2, Absence::query()->where('statut', StatutAbsence::Exclusion)->count());
        $this->assertSame(0, app(NotificationsAbsences::class)->notifier($this->entite->id, CarbonImmutable::today())['envoyes']);
        $cumul = app(Absences::class)->cumuls([$this->eleves[0]->id], CarbonImmutable::parse('2026-09-01'), CarbonImmutable::parse('2026-12-20'), $this->entite->id)[$this->eleves[0]->id];
        $this->assertSame(['justifiees' => 0, 'non_justifiees' => 0, 'exclusion' => 480, 'retards' => 0], $cumul);

        // Annulée : les heures redeviennent des absences à justifier.
        $sanctions->annuler($exclusion->fresh(), 'Recours accepté', $this->surveillant);
        $this->assertSame(0, Absence::query()->where('statut', StatutAbsence::Exclusion)->count());
        $this->assertFalse($sanctions->estExclu($this->eleves[0]->id, CarbonImmutable::today()));
    }

    public function test_exclusion_refusee_par_le_directeur(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-09-09 15:00'));
        $exclusion = app(Sanctions::class)->prononcer($this->eleves[0], $this->donnees('EXT', ['date_debut' => '2026-09-10', 'date_fin' => '2026-09-11']), $this->surveillant);
        $this->valider($exclusion, false);

        $this->assertSame(StatutSanction::Refusee, $exclusion->fresh()->statut);
        $this->assertSame(0, DB::table('messages_sortants')->count());
    }

    public function test_conseil_de_discipline_et_exclusion_definitive(): void
    {
        $sanctions = app(Sanctions::class);
        $conseils = app(ConseilsDiscipline::class);
        $membres = [['nom' => 'M. Koné', 'qualite' => 'Proviseur'], ['nom' => 'Mme Yao', 'qualite' => 'Censeur'], ['nom' => 'M. Traoré', 'qualite' => 'Professeur principal']];
        $motif = (int) MotifDisciplinaire::query()->where('libelle', 'Violence')->value('id');

        $this->refus(fn () => $sanctions->prononcer($this->eleves[0], $this->donnees('EXD'), $this->surveillant), 'conseil de discipline');
        $this->refus(fn () => $conseils->convoquer($this->eleves[0], $motif, 'Bagarre dans la cour', CarbonImmutable::parse('2026-09-14 10:00'), array_slice($membres, 0, 2), $this->surveillant), 'trois membres');
        $conseil = $conseils->convoquer($this->eleves[0], $motif, 'Bagarre dans la cour avec un camarade blessé', CarbonImmutable::parse('2026-09-14 10:00'), $membres, $this->surveillant);
        $this->assertNotNull($conseil->parent_convoque_le);
        $this->refus(fn () => $conseils->convoquer($this->eleves[0], $motif, 'Bagarre dans la cour, deuxième fois', CarbonImmutable::parse('2026-09-15 10:00'), $membres, $this->surveillant), 'déjà convoqué');
        $this->refus(fn () => $conseils->tenir($conseil, 'Exclusion définitive prononcée.', $membres, null, $this->surveillant), 'pas encore eu lieu');

        $this->travelTo(CarbonImmutable::parse('2026-09-14 12:00'));
        $this->assertSame($membres, $conseils->convoques($conseil), 'La liste des présents se préremplit avec les convoqués.');
        // M. Traoré est absent, Mme Yao est écrite autrement, un représentant des parents s'ajoute.
        $presents = [['nom' => 'M. Koné', 'qualite' => 'Proviseur'], ['nom' => 'MME  YAO', 'qualite' => 'Censeure'], ['nom' => 'M. Diallo', 'qualite' => 'Représentant des parents']];
        $conseils->tenir($conseil, 'Après avoir entendu l’élève et sa famille, le conseil prononce l’exclusion définitive.', $presents, ['type_sanction_id' => TypeSanction::query()->where('code', 'EXD')->value('id')], $this->surveillant);

        $conseil->refresh();
        $this->assertSame(StatutConseilDiscipline::Tenu, $conseil->statut);
        // Audit B-07 : la liste des convoqués n'est plus écrasée par celle des présents.
        $this->assertSame([
            [1, 'M. Koné', 'Proviseur', true, true],
            [2, 'MME  YAO', 'Censeure', true, true],
            [3, 'M. Traoré', 'Professeur principal', true, false],
            [4, 'M. Diallo', 'Représentant des parents', false, true],
        ], $conseil->composition->map(fn (MembreConseilDiscipline $m) => [$m->ordre, $m->nom, $m->qualite, $m->convoque, $m->present])->all());
        $inscription = $conseil->inscription->load(['eleve', 'classe', 'anneeScolaire']);
        $pv = view('pdf.vie-scolaire.proces-verbal', ['conseil' => $conseil, 'inscription' => $inscription, 'responsable' => null,
            'entite' => $this->entite, 'annee' => $inscription->anneeScolaire, 'police' => fn (string $fichier) => resource_path('fonts/'.$fichier)])->render();
        $this->assertStringContainsString('M. Diallo', $pv);
        $this->assertStringContainsString('Convoqués absents : M. Traoré (Professeur principal).', $pv);
        $this->connecter($this->surveillant, $this->entite)->get(route('discipline.proces-verbal', $conseil->id))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $sanction = Sanction::query()->findOrFail($conseil->sanction_id);
        $this->assertSame(StatutSanction::EnAttente, $sanction->statut);
        $this->assertSame(EtatInscription::Active, $this->eleves[0]->fresh()->etat, 'Pas de départ avant la validation du directeur.');

        $this->valider($sanction);
        $inscription = $this->eleves[0]->fresh();
        $this->assertSame(EtatInscription::Partie, $inscription->etat);
        $this->assertSame(TypeDepart::Exclusion, $inscription->type_depart);
        $this->refus(fn () => $sanctions->annuler($sanction->fresh(), 'Erreur', $this->surveillant), 'réintégrez-le');
    }

    /**
     * Audit B-07 : la mise à jour reprend les membres écrits en JSON. Pour un conseil tenu, la
     * colonne ne gardait que les présents : les convoqués sont relus dans le journal d'audit.
     */
    public function test_reprise_des_membres_ecrits_en_json(): void
    {
        $conseils = app(ConseilsDiscipline::class);
        $motif = (int) MotifDisciplinaire::query()->value('id');
        $convoques = [['nom' => 'M. Koné', 'qualite' => 'Proviseur'], ['nom' => 'Mme Yao', 'qualite' => 'Censeur'], ['nom' => 'M. Traoré', 'qualite' => 'Professeur principal']];
        $presents = [['nom' => 'M. Koné', 'qualite' => 'Proviseur'], ['nom' => 'M. Traoré', 'qualite' => 'Professeur principal'], ['nom' => 'M. Diallo', 'qualite' => 'Parent']];
        $tenu = $conseils->convoquer($this->eleves[0], $motif, 'Bagarre dans la cour avec un camarade blessé', CarbonImmutable::parse('2026-09-14 10:00'), $convoques, $this->surveillant);
        $prevu = $conseils->convoquer($this->eleves[1], $motif, 'Insultes répétées envers un professeur', CarbonImmutable::parse('2026-09-15 10:00'), $convoques, $this->surveillant);
        DB::table('membres_conseil_discipline')->delete();
        DB::table('conseils_discipline')->where('id', $tenu->id)->update(['statut' => 'tenu', 'membres' => json_encode($presents)]);
        DB::table('conseils_discipline')->where('id', $prevu->id)->update(['membres' => json_encode($convoques)]);
        DB::table('journal_audit')->insert(['sujet_type' => 'conseil_discipline', 'sujet_id' => $tenu->id, 'action' => 'modification',
            'avant' => json_encode(['membres' => $convoques, 'statut' => 'convoque']), 'apres' => json_encode(['membres' => $presents, 'statut' => 'tenu']), 'cree_le' => now()]);

        $migration = require database_path('migrations/2027_01_12_000070_normalisation_json.php');
        (new ReflectionMethod($migration, 'reprendreMembres'))->invoke($migration);

        $lignes = fn (int $id) => MembreConseilDiscipline::query()->where('conseil_discipline_id', $id)->orderBy('ordre')->get()
            ->map(fn (MembreConseilDiscipline $m) => [$m->nom, $m->convoque, $m->present])->all();
        $this->assertSame([['M. Koné', true, true], ['Mme Yao', true, false], ['M. Traoré', true, true], ['M. Diallo', false, true]], $lignes($tenu->id));
        $this->assertSame([['M. Koné', true, null], ['Mme Yao', true, null], ['M. Traoré', true, null]], $lignes($prevu->id));
        $this->assertSame(0, DB::table('conseils_discipline')->whereNotNull('membres')->count(), 'Une seule source : la colonne JSON est vidée.');
    }

    public function test_eleves_a_risque_et_cumuls_du_bulletin(): void
    {
        app(Parametres::class)->definir('vie_scolaire.risque_retards', 2, $this->entite->id);
        $absences = app(Absences::class);
        foreach (['2026-09-07 07:45', '2026-09-08 07:50'] as $arrivee) {
            $this->travelTo(CarbonImmutable::parse($arrivee));
            $absences->retardEntree($this->eleves[2], CarbonImmutable::now(), $this->surveillant);
        }
        $sanctions = app(Sanctions::class);
        $sanctions->prononcer($this->eleves[1], $this->donnees('AVT'), $this->surveillant);
        $sanctions->prononcer($this->eleves[1], $this->donnees('BLA'), $this->surveillant);

        $liste = app(ElevesARisque::class)->liste($this->annee, $this->entite->id);

        $this->assertSame([$this->eleves[1]->id, $this->eleves[2]->id], array_map(fn ($l) => $l['inscription']->id, $liste));
        $this->assertSame(['2 sanctions'], $liste[0]['raisons']);
        $this->assertSame(['2 retards'], $liste[1]['raisons']);
        $this->assertSame([$this->eleves[1]->id => 2], $sanctions->nombres(array_map(fn ($i) => $i->id, $this->eleves), $this->annee->date_debut, $this->annee->date_fin));
    }

    public function test_ecrans_de_la_discipline_selon_le_role(): void
    {
        $sanction = app(Sanctions::class)->prononcer($this->eleves[0], $this->donnees('AVT'), $this->surveillant);
        $this->travelTo(CarbonImmutable::parse('2026-09-07 08:30'));
        $conseil = app(ConseilsDiscipline::class)->convoquer($this->eleves[1], (int) MotifDisciplinaire::query()->value('id'), 'Insolence grave envers un professeur',
            CarbonImmutable::parse('2026-09-14 10:00'), [['nom' => 'A', 'qualite' => 'P'], ['nom' => 'B', 'qualite' => 'C'], ['nom' => 'C', 'qualite' => 'E']], $this->surveillant);

        $this->connecter($this->surveillant, $this->entite)->get(route('discipline'))->assertOk()->assertSee('Prononcer une sanction');
        $this->get(route('discipline.courrier', $sanction->id))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('discipline.convocation', $conseil->id))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        Livewire::test(Discipline::class)->call('ouvrirDecision', $conseil->id)
            ->assertSet('membres', [['nom' => 'A', 'qualite' => 'P'], ['nom' => 'B', 'qualite' => 'C'], ['nom' => 'C', 'qualite' => 'E']]);
        $this->get(route('eleves.fiche', ['eleve' => $this->eleves[0]->eleve_id, 'section' => 'discipline']))->assertOk()->assertSee('Avertissement');

        $this->connecter($this->professeur, $this->entite)->get(route('discipline'))->assertOk()->assertSee('Proposer une sanction')->assertDontSee('Élèves à risque');
        $this->get(route('discipline.courrier', $sanction->id))->assertForbidden();
        $this->assertSame(1, collect(Menu::pour($this->professeur))->where('route', 'discipline')->count());

        $this->connecter($this->secretaire, $this->entite)->get(route('discipline'))->assertForbidden();
        $this->connecter($this->directeur, $this->entite)->get(route('discipline'))->assertOk();
    }

    /**
     * Demande du 17/12/2026 : à la convocation, noms et qualités se remplissent seuls et restent
     * modifiables ; le choix de l'élève complète ce qui dépend de sa classe sans écraser une saisie.
     */
    public function test_les_membres_du_conseil_se_remplissent_et_se_remplacent(): void
    {
        $personnels = app(Personnels::class);
        $fiche = ['sexe' => 'M', 'statut_contrat' => 'permanent', 'charge_statutaire' => '18'];
        $proviseur = $personnels->creer(['nom' => 'Koné', 'prenoms' => 'Ibrahim', 'telephone' => '0102030401', 'fonction' => 'direction'] + $fiche, []);
        $censeur = $personnels->creer(['nom' => 'Yao', 'prenoms' => 'Marie', 'telephone' => '0102030402', 'fonction' => 'administratif', 'sexe' => 'F'] + $fiche, []);
        $educateur = $personnels->creer(['nom' => 'Diallo', 'prenoms' => 'Moussa', 'telephone' => '0102030403', 'fonction' => 'educateur'] + $fiche, []);
        $this->directeur->forceFill(['personnel_id' => $proviseur->id])->save();
        $this->censeur->forceFill(['personnel_id' => $censeur->id])->save();
        $this->sixieme1->update(['professeur_principal_id' => $this->kouassi->id, 'educateur_id' => $educateur->id]);
        $this->sixieme2->update(['professeur_principal_id' => $this->bamba->id]);
        $autre = $this->inscrire(['identite' => ['nom' => 'Diomande', 'prenoms' => 'Lou', 'date_naissance' => '2014-04-04'], 'responsables' => [['telephone' => '0701010104']]], $this->sixieme2);
        $this->travelTo(CarbonImmutable::parse('2026-09-07 08:30'));
        app(ConseilsDiscipline::class)->convoquer($this->eleves[2], (int) MotifDisciplinaire::query()->value('id'), 'Insolence grave envers un professeur', CarbonImmutable::parse('2026-09-14 10:00'),
            [['nom' => 'A', 'qualite' => 'P'], ['nom' => 'B', 'qualite' => 'C'], ['nom' => 'M. N’Guessan Paul', 'qualite' => 'Représentant des parents']], $this->surveillant);

        $this->connecter($this->surveillant, $this->entite);
        $ecran = Livewire::test(Discipline::class)->call('ouvrirConvocation')
            ->assertSet('membres', [
                ['nom' => $proviseur->nomComplet(), 'qualite' => 'Chef d’établissement, président'],
                ['nom' => $censeur->nomComplet(), 'qualite' => 'Censeur'],
                ['nom' => '', 'qualite' => 'Professeur principal'],
                ['nom' => '', 'qualite' => 'Éducateur'],
                ['nom' => 'M. N’Guessan Paul', 'qualite' => 'Représentant des parents'],
            ])
            ->assertSeeHtml('<option value="'.e($proviseur->nomComplet()).'">Direction</option>')
            ->assertSeeHtml('<option value="Délégué des élèves"></option>')
            ->call('choisirEleve', $this->eleves[0]->id)
            ->assertSet('membres.2.nom', $this->kouassi->nomComplet())
            ->assertSet('membres.3.nom', $educateur->nomComplet());

        // Un nom remplacé à la main reste quand on change d'élève ; un nom proposé suit la classe.
        $ecran->set('membres.3.nom', 'M. Ouattara Seydou')
            ->set('inscriptionId', null)->call('choisirEleve', $autre->id)
            ->assertSet('membres.2.nom', $this->bamba->nomComplet())
            ->assertSet('membres.3.nom', 'M. Ouattara Seydou')
            ->call('choisirEleve', $this->eleves[0]->id)->assertSet('membres.2.nom', $this->kouassi->nomComplet());

        // Une ligne ajoutée prend la fonction de la personne choisie ; une qualité saisie n'est pas touchée.
        $ecran->call('ajouterMembre')->set('membres.5.nom', $this->bamba->nomComplet())->assertSet('membres.5.qualite', 'Enseignant')
            ->set('membres.1.qualite', 'Censeur, rapporteur')->set('membres.1.nom', 'Mme Koffi Ama')->assertSet('membres.1.qualite', 'Censeur, rapporteur')
            ->call('ajouterMembre')->set('membres.6.nom', 'Inconnu')->assertSet('membres.6.qualite', '')
            ->call('retirerMembre', 4)->assertCount('membres', 6)
            ->set('convocation.faits', 'Bagarre dans la cour avec un camarade blessé')
            ->call('convoquer')->assertHasNoErrors()->assertSet('panneau', null);

        $conseil = app(ConseilsDiscipline::class);
        $this->assertSame([
            ['nom' => $proviseur->nomComplet(), 'qualite' => 'Chef d’établissement, président'],
            ['nom' => 'Mme Koffi Ama', 'qualite' => 'Censeur, rapporteur'],
            ['nom' => $this->kouassi->nomComplet(), 'qualite' => 'Professeur principal'],
            ['nom' => 'M. Ouattara Seydou', 'qualite' => 'Éducateur'],
            ['nom' => $this->bamba->nomComplet(), 'qualite' => 'Enseignant'],
            ['nom' => 'Inconnu', 'qualite' => ''],
        ], $conseil->convoques(ConseilDiscipline::query()->where('inscription_id', $this->eleves[0]->id)->firstOrFail()));
    }

    public function test_l_enseignant_propose_depuis_l_ecran(): void
    {
        $this->connecter($this->professeur, $this->entite);

        Livewire::test(Discipline::class)
            ->call('ouvrirSanction')->set('recherche', 'Brou')->assertSee('Ines')
            ->call('choisirEleve', $this->eleves[1]->id)
            ->set('sanction.type_sanction_id', TypeSanction::query()->where('code', 'BLA')->value('id'))
            ->call('enregistrerSanction')->assertHasNoErrors()->assertSet('panneau', null);

        $this->assertSame(StatutSanction::Proposee, Sanction::query()->firstOrFail()->statut);
    }
}
