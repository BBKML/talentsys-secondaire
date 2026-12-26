<?php

namespace Tests\Feature\Evaluations;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Evaluations\Enums\Distinction;
use App\Domaine\Evaluations\Enums\QualiteMembre;
use App\Domaine\Evaluations\Enums\Sanction;
use App\Domaine\Evaluations\Enums\StatutConseil;
use App\Domaine\Evaluations\Modeles\Bulletin;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Modeles\DecisionConseil;
use App\Domaine\Evaluations\Modeles\MembreConseil;
use App\Domaine\Evaluations\Modeles\MesureConseil;
use App\Domaine\Evaluations\Modeles\TypeEvaluation;
use App\Domaine\Evaluations\Services\ImportConseil;
use App\Domaine\Evaluations\Services\Notes;
use App\Domaine\Evaluations\Services\ProgrammationConseils;
use App\Domaine\Evaluations\Services\Resultats;
use App\Domaine\Evaluations\Services\SeancesConseil;
use App\Domaine\Evaluations\Services\Verrouillages;
use App\Domaine\Pedagogie\Services\Personnels;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Periode;
use App\Livewire\Evaluations\SeanceConseil;
use App\Livewire\Parametres\Evaluations as ParametresEvaluations;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\PermissionRegistrar;

/**
 * Conseil de classe, étape CC-3 : séance en cinq étapes, décisions explicites (rien n'est retenu
 * d'office), mesures du catalogue, observation confidentielle, clôture qui fige les bulletins.
 */
class SeancesConseilTest extends EvaluationsTestCase
{
    private SeancesConseil $seances;

    private Periode $trimestre;

    private User $directeur;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seances = app(SeancesConseil::class);
        $this->trimestre = Periode::query()->where('annee_scolaire_id', $this->annee->id)->orderBy('ordre')->firstOrFail();

        $type = fn (string $code) => TypeEvaluation::query()->where('code', $code)->value('id');
        $ie = $this->evaluation(['type_evaluation_id' => $type('IE'), 'date_evaluation' => '2026-10-05']);
        $ds = $this->evaluation(['type_evaluation_id' => $type('DS'), 'date_evaluation' => '2026-10-12']);
        $esp = $this->evaluation(['matiere_id' => $this->espagnol->id, 'type_evaluation_id' => $type('IE'), 'date_evaluation' => '2026-10-06']);
        [$adou, $brou, $coulibaly] = $this->eleves;
        $notes = app(Notes::class);
        // Moyennes générales : Adou 13,33 (TH proposé) ; Brou 13,00 (TH proposé) ; Coulibaly 6,67 (blâme de travail proposé).
        foreach ([[$adou, '12', '14'], [$brou, '16', '10'], [$coulibaly, '8', '6']] as [$eleve, $interro, $devoir]) {
            $notes->saisir($ie, $eleve, $interro, $this->professeur);
            $notes->saisir($ds, $eleve, $devoir, $this->professeur);
        }
        $notes->saisir($esp, $brou, '15', $this->professeur);

        $personnels = app(Personnels::class);
        $base = ['sexe' => 'M', 'statut_contrat' => 'permanent'];
        $proviseur = $personnels->creer(['nom' => 'Yao', 'prenoms' => 'Konan', 'telephone' => '0102030401', 'fonction' => 'direction'] + $base, []);
        $secretaire = $personnels->creer(['nom' => 'Diallo', 'prenoms' => 'Fanta', 'telephone' => '0102030402', 'fonction' => 'administratif', 'sexe' => 'F'] + $base, []);
        $this->sixieme1->forceFill(['professeur_principal_id' => $this->kouassi->id])->save();
        $this->directeur = $this->creerUtilisateur($this->entite, 'directeur', ['personnel_id' => $proviseur->id, 'doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);

        $this->travelTo(CarbonImmutable::parse('2026-11-20 08:00'));
        $programmation = app(ProgrammationConseils::class);
        $programmation->programmer($this->trimestre, $this->sixieme1, ['date' => '2026-12-10', 'heure' => '15:00', 'lieu' => 'Salle des professeurs'], $this->censeur);
        $programmation->composerParDefaut($this->conseil(), $this->censeur);
        $programmation->ajouterMembre($this->conseil(), ['qualite' => 'secretaire', 'personnel_id' => $secretaire->id], $this->censeur);
        $programmation->convoquer($this->conseil(), $this->censeur);
        $this->travelTo(CarbonImmutable::parse('2026-12-10 15:05'));
    }

    private function conseil(): ConseilClasse
    {
        return ConseilClasse::query()->where('periode_id', $this->trimestre->id)->where('classe_id', $this->sixieme1->id)->firstOrFail();
    }

    private function membre(QualiteMembre $qualite): MembreConseil
    {
        return MembreConseil::query()->where('conseil_classe_id', $this->conseil()->id)->where('qualite', $qualite)->firstOrFail();
    }

    private function toutPointer(bool $president = true): void
    {
        foreach (MembreConseil::query()->where('conseil_classe_id', $this->conseil()->id)->get() as $membre) {
            $this->seances->pointer($membre, $membre->qualite !== QualiteMembre::President || $president, $membre->qualite === QualiteMembre::President && ! $president ? 'En mission' : null, $this->censeur);
        }
    }

    private function ouvrir(): void
    {
        $this->toutPointer();
        $this->seances->ouvrir($this->conseil(), $this->directeur);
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

    public function test_ouverture_presences_president_et_secretaire(): void
    {
        $this->refus(fn () => $this->seances->ouvrir($this->conseil(), $this->directeur), 'Pointez d’abord');
        $this->refus(fn () => $this->seances->ouvrir($this->conseil(), $this->professeur), 'chef d’établissement et son adjoint');

        // Sans le chef d'établissement ni son adjoint, le conseil ne siège pas.
        $this->toutPointer(president: false);
        $this->assertSame('En mission', $this->membre(QualiteMembre::President)->motif_absence);
        $this->refus(fn () => $this->seances->ouvrir($this->conseil(), $this->directeur), 'ne siège qu’en présence');

        $this->seances->pointer($this->membre(QualiteMembre::President), true, null, $this->censeur);
        $this->seances->pointer($this->membre(QualiteMembre::Secretaire), false, 'Malade', $this->censeur);
        $this->refus(fn () => $this->seances->ouvrir($this->conseil(), $this->directeur), 'secrétaire de séance présent');

        $this->seances->pointer($this->membre(QualiteMembre::Secretaire), true, null, $this->censeur);
        $this->seances->ouvrir($this->conseil(), $this->directeur);
        $conseil = $this->conseil();
        $this->assertSame([StatutConseil::EnCours, 2, '2026-12-10 15:05'], [$conseil->statut, $conseil->etape, $conseil->seance_ouverte_le->format('Y-m-d H:i')]);
        $this->assertNotNull($this->membre(QualiteMembre::Secretaire)->emarge_le);
        $this->assertNull($this->membre(QualiteMembre::Secretaire)->motif_absence);
        // En séance, les notes restent modifiables : la période n'est verrouillée qu'à la clôture.
        $this->assertFalse(app(Verrouillages::class)->estVerrouillee($this->trimestre, $this->sixieme1));
    }

    public function test_rien_n_est_retenu_d_office(): void
    {
        [$adou, $brou, $coulibaly] = $this->eleves;
        $this->refus(fn () => $this->seances->decider($this->conseil(), $adou, 'distinction', 'felicitations', $this->directeur), 'Ouvrez d’abord la séance');
        $this->ouvrir();

        $lignes = collect(app(Resultats::class)->classe($this->sixieme1, $this->trimestre)['eleves'])->keyBy(fn ($l) => $l['inscription']->id);
        $this->assertSame([Distinction::TableauHonneur, Distinction::Aucune, false], [$lignes[$adou->id]['distinction_proposee'], $lignes[$adou->id]['distinction'], $lignes[$adou->id]['distinction_decidee']]);
        $this->assertSame([Sanction::Blame, Sanction::Aucune], [$lignes[$coulibaly->id]['sanction_travail_proposee'], $lignes[$coulibaly->id]['sanction_travail']]);

        // Le conseil décide autrement que le barème, élève par élève…
        $this->seances->decider($this->conseil(), $adou, 'distinction', 'felicitations', $this->directeur);
        $this->seances->retenirPropositions($this->conseil(), $coulibaly, $this->directeur);
        $decision = DecisionConseil::query()->where('inscription_id', $coulibaly->id)->sole();
        $this->assertSame([Distinction::Aucune, Sanction::Blame, $this->directeur->id], [$decision->distinction, $decision->sanction_travail, $decision->decide_par]);
        $this->assertNotNull($decision->examine_le);
        // … ou retient le barème pour le reste de la classe (tracé au journal).
        $this->assertSame(3, $this->seances->retenirPropositions($this->conseil(), null, $this->directeur), 'Adou : travail ; Brou : distinction et travail.');
        $this->assertSame(Distinction::Felicitations, DecisionConseil::query()->where('inscription_id', $adou->id)->sole()->distinction, 'Un choix explicite n’est pas écrasé.');
        $this->assertSame(Distinction::TableauHonneur, DecisionConseil::query()->where('inscription_id', $brou->id)->sole()->distinction);
        $this->assertNull(DecisionConseil::query()->where('inscription_id', $brou->id)->sole()->examine_le, 'Retenir pour la classe ne vaut pas examen.');
        $this->assertTrue(DB::table('journal_audit')->where('action', 'propositions')->exists());
        $this->refus(fn () => $this->seances->retenirPropositions($this->conseil(), null, $this->directeur), 'déjà décidées');

        // Pas d'exclusion en conseil de classe ; le secrétaire ne décide pas.
        $this->refus(fn () => $this->seances->decider($this->conseil(), $brou, 'sanction_conduite', 'exclusion', $this->directeur), 'Sanction inconnue');
        $this->refus(fn () => $this->seances->decider($this->conseil(), $brou, 'distinction', 'aucune', $this->secretaire), 'chef d’établissement et son adjoint');
    }

    public function test_mesures_et_observation_confidentielle(): void
    {
        $coulibaly = $this->eleves[2];
        $this->ouvrir();
        $soutien = MesureConseil::query()->where('code', 'soutien')->sole();
        $social = MesureConseil::query()->where('code', 'service_social')->sole();

        $ligne = $this->seances->ajouterMesure($this->conseil(), $coulibaly, ['mesure_conseil_id' => $soutien->id, 'motif' => 'Lacunes en calcul', 'recommandation' => 'Cours de soutien le mercredi'], $this->directeur);
        $this->assertTrue($ligne->visible_parents);
        $this->assertFalse($this->seances->ajouterMesure($this->conseil(), $coulibaly, ['mesure_conseil_id' => $social->id], $this->directeur)->visible_parents, 'Le service social reste interne.');
        $this->refus(fn () => $this->seances->ajouterMesure($this->conseil(), $coulibaly, ['mesure_conseil_id' => $soutien->id], $this->directeur), 'déjà décidée');
        $this->refus(fn () => $this->seances->ajouterMesure($this->conseil(), $coulibaly, ['mesure_conseil_id' => 0], $this->directeur), 'catalogue');

        $this->seances->decider($this->conseil(), $coulibaly, 'observation_conseil', 'Situation familiale difficile (décès du père).', $this->directeur);
        $this->seances->rediger($this->conseil(), ['bilan_general' => 'Classe moyenne, géométrie en difficulté.', 'recommandations' => 'Renforcer les exercices.'], $this->secretaire);
        $this->refus(fn () => $this->seances->rediger($this->conseil(), ['statut' => 'valide'], $this->secretaire), 'Rubrique inconnue');
        $this->assertSame('Classe moyenne, géométrie en difficulté.', $this->conseil()->bilan_general);

        // Clôture : chaque élève doit avoir été examiné.
        $this->refus(fn () => $this->seances->cloturer($this->conseil(), $this->directeur), '2 élève(s) pas encore examiné(s) : ADOU Marc, BROU Ines');
        $this->seances->examiner($this->conseil(), $this->eleves[0], $this->directeur);
        $this->seances->examiner($this->conseil(), $this->eleves[1], $this->directeur);
        $this->assertSame(3, $this->seances->bilan($this->conseil())['non_decidees']);
        $compte = $this->seances->cloturer($this->conseil(), $this->directeur);

        $conseil = $this->conseil();
        $this->assertSame([StatutConseil::Termine, 3, 3], [$conseil->statut, $compte['a_generer'], $conseil->generation_compte['nouveaux'] ?? null]);
        $this->assertNotNull($conseil->seance_close_le);
        $this->assertTrue(app(Verrouillages::class)->estVerrouillee($this->trimestre, $this->sixieme1));
        // Aucune mention d'office : Adou avait le tableau d'honneur proposé, le conseil n'a rien retenu.
        $bulletin = Bulletin::query()->where('inscription_id', $this->eleves[0]->id)->sole();
        $this->assertNull($bulletin->donnees['contenu']['distinction']);
        $this->assertNull(Bulletin::query()->where('inscription_id', $coulibaly->id)->sole()->donnees['contenu']['sanction_travail']);
        // L'observation confidentielle n'entre pas dans le bulletin.
        $this->assertStringNotContainsString('décès', json_encode(Bulletin::query()->pluck('donnees')->all(), JSON_UNESCAPED_UNICODE));

        $this->refus(fn () => $this->seances->ajouterMesure($this->conseil(), $coulibaly, ['mesure_conseil_id' => $soutien->id], $this->directeur), 'séance est close');
        $this->refus(fn () => $this->seances->pointer($this->membre(QualiteMembre::Secretaire), false, null, $this->censeur), 'séance est close');
    }

    public function test_catalogue_des_mesures_configurable(): void
    {
        $this->assertSame(10, MesureConseil::query()->count(), 'Catalogue ivoirien préchargé.');
        $mesure = $this->seances->enregistrerMesureCatalogue(null, ['libelle' => 'Tutorat par un élève de Terminale', 'categorie' => 'accompagnement', 'visible_parents' => true]);
        $this->assertSame('tutorat_par_un_eleve_de', $mesure->code);
        $this->refus(fn () => $this->seances->enregistrerMesureCatalogue(null, ['libelle' => 'Compliments', 'categorie' => 'positive']), 'déjà ce libellé');
        $this->refus(fn () => $this->seances->enregistrerMesureCatalogue(null, ['libelle' => 'Autre', 'categorie' => 'exclusion']), 'famille');
        $this->seances->enregistrerMesureCatalogue($mesure, ['libelle' => 'Tutorat', 'categorie' => 'accompagnement', 'actif' => false]);
        $this->assertFalse($this->seances->catalogue()->contains('id', $mesure->id), 'Une mesure désactivée ne se propose plus.');

        $admin = $this->creerUtilisateur($this->entite, 'administrateur', ['doit_changer_mdp' => false]);
        $this->connecter($admin, $this->entite);
        $this->get(route('parametres.evaluations'))->assertOk()->assertSee('Mesures du conseil de classe')->assertSee('Signalement au service social');
        Livewire::test(ParametresEvaluations::class)->call('editerMesure')
            ->set('mesure.libelle', 'Félicitations orales du chef d’établissement')->set('mesure.categorie', 'positive')
            ->call('enregistrerMesure')->assertHasNoErrors()->assertSee('Félicitations orales du chef d’établissement');
    }

    public function test_ecran_de_seance_et_droits(): void
    {
        $this->connecter($this->professeur, $this->entite);
        $this->get(route('conseils.seance', $this->conseil()->id))->assertForbidden();

        // Le secrétariat pointe et rédige, sans ouvrir ni décider.
        $this->connecter($this->secretaire, $this->entite);
        $this->get(route('conseils.seance', $this->conseil()->id))->assertOk()->assertSee('Présences et émargement')->assertDontSee('Ouvrir la séance');

        $this->connecter($this->directeur, $this->entite);
        $this->toutPointer();
        $composant = Livewire::test(SeanceConseil::class, ['conseil' => $this->conseil()->id])
            ->assertSee('YAO Konan')->assertSee('Ouvrir la séance')
            ->call('ouvrir')->assertSet('etape', 2)->assertSee('Analyse des résultats et difficultés générales')
            ->call('aller', 3)->assertSee('Retenir toutes les propositions')
            ->call('choisirEleve', $this->eleves[2]->id)->assertSee('Proposition du barème : Aucune · Blâme de travail')
            ->call('decider', 'sanction_travail', 'avertissement')
            ->set('mesure.mesure_conseil_id', (string) MesureConseil::query()->where('code', 'rencontre_parents')->value('id'))
            ->set('mesure.motif', 'Résultats en baisse')->call('ajouterMesure')->assertHasNoErrors()->assertSee('Rencontre avec les parents')
            ->call('examineSuivant')->assertSet('eleveId', null);
        foreach ([$this->eleves[0], $this->eleves[1]] as $eleve) {
            $composant->call('choisirEleve', $eleve->id)->call('examineSuivant');
        }
        // Double clic sur le dernier élève : le second clic ne fait rien (« Page introuvable » avant, D-31).
        $composant->call('examineSuivant')->assertOk()->assertSet('eleveId', null)->assertHasNoErrors();
        $composant->call('aller', 4)->set('textes.points_forts', 'Classe disciplinée.')->call('enregistrerTextes')
            ->call('aller', 5)->assertSee('3 élève(s) examiné(s) sur 3')->call('cloturer')->assertHasNoErrors()->assertSee('Séance close le');

        $this->assertSame('Classe disciplinée.', $this->conseil()->points_forts);
        $this->assertSame(StatutConseil::Termine, $this->conseil()->statut);
        $this->get(route('conseils'))->assertSee('Terminé');
    }

    /**
     * Fiche du conseil remplie : matricule => [colonne (F distinction … K observation) => valeur].
     *
     * @param  array<string, array<string, string>>  $cases
     */
    private function ficheRemplie(array $cases): string
    {
        $fichier = tempnam(sys_get_temp_dir(), 'conseil').'.xlsx';
        file_put_contents($fichier, app(ImportConseil::class)->modele($this->conseil()));
        $classeur = IOFactory::load($fichier);
        $feuille = $classeur->getSheet(0);
        foreach ($feuille->toArray() as $i => $ligne) {
            foreach ($cases[(string) $ligne[0]] ?? [] as $colonne => $valeur) {
                $feuille->setCellValue($colonne.($i + 1), $valeur);
            }
        }
        IOFactory::createWriter($classeur, 'Xlsx')->save($fichier);

        return $fichier;
    }

    /** Conseil tenu sur papier : fiche imprimée, remplie, déposée pendant la séance ouverte. */
    public function test_conseil_tenu_sur_papier_puis_fiche_deposee(): void
    {
        $this->stockageIsole();
        [$adou, $brou, $coulibaly] = array_map(fn ($i) => $i->eleve->matricule, $this->eleves);
        $import = app(ImportConseil::class);

        // La fiche porte moyennes, rangs et propositions du barème.
        $relu = IOFactory::load($this->ficheRemplie([]))->getSheet(0)->toArray();
        $this->assertSame(array_values(ImportConseil::COLONNES), array_slice($relu[3], 0, 11));
        $this->assertSame([$adou, '13,33', '1er', 'TH · aucune'], array_map('strval', [$relu[4][0], $relu[4][2], $relu[4][3], $relu[4][4]]));

        $fiche = $this->ficheRemplie([
            $adou => ['F' => 'TH', 'J' => 'Bon trimestre.'],
            $brou => ['G' => 'blame', 'I' => '15'],
            $coulibaly => ['F' => 'médaille'],
        ]);
        $lignes = $import->analyser($this->conseil(), $fiche);
        $this->assertSame(['Distinction : TH', 'Appréciation générale : Bon trimestre.'], $lignes[0]['libelles']);
        $this->assertStringContainsString('choisissez aucune, TH', $lignes[2]['erreurs'][0]);
        $this->refus(fn () => $import->importer($this->conseil(), $lignes, $this->directeur), 'Ouvrez d’abord la séance');

        $this->ouvrir();
        $this->refus(fn () => $import->importer($this->conseil(), $lignes, $this->professeur), 'chef d’établissement et son adjoint');
        $this->assertSame(2, $import->importer($this->conseil(), $lignes, $this->censeur), 'le censeur, adjoint, tient la séance et saisit l’appréciation');
        $decisions = DecisionConseil::query()->where('conseil_classe_id', $this->conseil()->id)->get()->keyBy('inscription_id');
        $this->assertSame(Distinction::TableauHonneur, $decisions[$this->eleves[0]->id]->distinction);
        $this->assertNotNull($decisions[$this->eleves[0]->id]->examine_le);
        $this->assertSame(Sanction::Blame, $decisions[$this->eleves[1]->id]->sanction_travail);
        $this->assertSame('15.00', (string) $decisions[$this->eleves[1]->id]->note_conduite);
        $this->assertFalse($decisions->has($this->eleves[2]->id), 'ligne en erreur ignorée');
        $this->assertSame('Bon trimestre.', app(Resultats::class)->classe($this->sixieme1, $this->trimestre, $this->conseil())['eleves'][0]['appreciation']);

        // Par l'écran : Coulibaly corrigée. Retour à l'heure réelle : Livewire efface les dépôts de plus de 24 h.
        $this->travelBack();
        $this->connecter($this->directeur, $this->entite);
        Livewire::test(SeanceConseil::class, ['conseil' => $this->conseil()->id])
            ->call('aller', 3)->assertSee('Conseil tenu sur papier')
            ->call('telechargerFiche')->assertFileDownloaded()
            ->set('fichier', UploadedFile::fake()->createWithContent('conseil.xlsx', (string) file_get_contents($this->ficheRemplie([$coulibaly => ['G' => 'avertissement']]))))
            ->call('analyserFiche')->assertHasNoErrors()->assertSee('Décisions de la fiche')->assertSee('Sanction de travail : avertissement')
            ->call('importerFiche')->assertHasNoErrors()->assertSet('apercu', null);
        $this->assertSame(Sanction::Avertissement, DecisionConseil::query()->where('conseil_classe_id', $this->conseil()->id)->where('inscription_id', $this->eleves[2]->id)->value('sanction_travail'));
        $this->assertSame([], $this->seances->bilan($this->conseil())['non_examines'], 'tous examinés : la clôture se fait à l’écran');
    }

    /**
     * Fiche reprenant les propositions retenues : les cases confirmées notent l'élève « examiné » ;
     * une ligne en erreur ne montre que ses erreurs ; l'appréciation relue se compare sans tenir
     * compte des retours à la ligne ni des espaces doublés.
     */
    public function test_fiche_qui_confirme_les_propositions_retenues(): void
    {
        $this->stockageIsole();
        [$adou, $brou, $coulibaly] = array_map(fn ($i) => $i->eleve->matricule, $this->eleves);
        $import = app(ImportConseil::class);
        $this->ouvrir();
        $this->seances->retenirPropositions($this->conseil(), null, $this->directeur);

        $relu = IOFactory::load($this->ficheRemplie([]))->getSheet(0)->toArray();
        $this->assertSame(['TH', 'aucune'], [$relu[4][5], $relu[6][5]], 'la distinction « aucune » s’écrit comme dans la liste déroulante');

        $lignes = $import->analyser($this->conseil(), $this->ficheRemplie([
            $adou => ['J' => "Bon   trimestre,\nà poursuivre."],
            $coulibaly => ['F' => 'médaille', 'G' => 'avertissement'],
        ]));
        $this->assertSame(['Appréciation générale : Bon trimestre, à poursuivre.'], $lignes[0]['libelles']);
        $this->assertSame([[], ['Cases inchangées : élève noté « examiné ».'], true], [$lignes[1]['valeurs'], $lignes[1]['libelles'], $lignes[1]['examiner']]);
        $this->assertSame([], $lignes[2]['libelles'], 'ligne en erreur : rien ne laisse croire à un enregistrement partiel');
        $this->assertNotSame([], $lignes[2]['erreurs']);

        $this->assertSame(2, $import->importer($this->conseil(), $lignes, $this->censeur));
        $this->assertSame([$this->eleves[2]->eleve->nomComplet()], $this->seances->bilan($this->conseil())['non_examines']);
        $this->assertSame('Bon trimestre, à poursuivre.', app(Resultats::class)->classe($this->sixieme1, $this->trimestre, $this->conseil())['eleves'][0]['appreciation']);

        // Fiche retéléchargée : même texte recopié avec un retour à la ligne, rien de nouveau pour Adou ;
        // la ligne de Coulibaly reprend ses propositions retenues et le note « examiné ».
        $relue = $import->analyser($this->conseil(), $this->ficheRemplie([$adou => ['J' => "Bon trimestre,\nà poursuivre."]]));
        $this->assertSame([[], [], false], [$relue[0]['valeurs'], $relue[0]['libelles'], $relue[0]['examiner']]);
        $this->assertFalse($relue[1]['examiner'], 'Brou est déjà examiné');
        $this->assertTrue($relue[2]['examiner']);
        $this->assertSame(1, $import->importer($this->conseil(), $relue, $this->censeur));
        $this->assertSame([], $this->seances->bilan($this->conseil())['non_examines'], 'la clôture peut se faire');
        $this->refus(fn () => $import->importer($this->conseil(), [$relue[0]], $this->censeur), 'Rien à enregistrer');
    }
}
