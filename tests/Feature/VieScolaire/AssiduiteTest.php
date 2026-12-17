<?php

namespace Tests\Feature\VieScolaire;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Evaluations\Modeles\Note;
use App\Domaine\Evaluations\Services\Notes;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\Parametres;
use App\Domaine\VieScolaire\Enums\StatutAbsence;
use App\Domaine\VieScolaire\Enums\TypeAbsence;
use App\Domaine\VieScolaire\Modeles\Absence;
use App\Domaine\VieScolaire\Modeles\Appel;
use App\Domaine\VieScolaire\Modeles\MotifAbsence;
use App\Domaine\VieScolaire\Modeles\PassageInfirmerie;
use App\Domaine\VieScolaire\Modeles\VisiteMedicale;
use App\Domaine\VieScolaire\Services\Absences;
use App\Domaine\VieScolaire\Services\Appels;
use App\Domaine\VieScolaire\Services\Infirmerie;
use App\Domaine\VieScolaire\Services\NotificationsAbsences;
use App\Livewire\Parametres\VieScolaire as ParametresVieScolaire;
use App\Livewire\VieScolaire\FaireAppel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * L5-a : appel (VIE-01, RG-VIE-01), retards à l'entrée (P-SUR-1, VIE-02), justification
 * d'une journée (VIE-03, P-SUR-3), SMS aux parents (VIE-05, RG-VIE-03), cumuls (VIE-09, RG-VIE-02).
 * Lundi 7 septembre 2026, 8 h ; Mme Kouassi enseigne en 6e 1, pas en 6e 2.
 */
class AssiduiteTest extends EvaluationsTestCase
{
    private User $surveillant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->surveillant = $this->creerUtilisateur($this->entite, 'surveillant', ['doit_changer_mdp' => false]);
        // creerUtilisateur remet l'établissement des droits à null : on le rétablit.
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

    public function test_l_appel_n_a_d_effet_qu_une_fois_valide_et_se_corrige(): void
    {
        $appels = app(Appels::class);
        $appel = $appels->ouvrir($this->sixieme1, CarbonImmutable::today(), 'matin', $this->professeur);

        // Tous présents par défaut, rien en base avant la validation (RG-VIE-01).
        $this->assertSame(['present', 'present', 'present'], array_column($appels->feuille($appel), 'statut'));
        $this->assertSame(0, Absence::query()->count());

        $compte = $appels->valider($appel, [
            $this->eleves[0]->id => ['statut' => 'absent'],
            $this->eleves[1]->id => ['statut' => 'retard', 'minutes' => 10],
        ], $this->professeur);

        $this->assertSame(['absents' => 1, 'retards' => 1], $compte);
        $absence = Absence::query()->where('inscription_id', $this->eleves[0]->id)->firstOrFail();
        $this->assertSame(TypeAbsence::Absence, $absence->type);
        $this->assertSame(240, $absence->minutes, 'Une demi-journée du matin compte 4 h.');
        $retard = Absence::query()->where('inscription_id', $this->eleves[1]->id)->firstOrFail();
        $this->assertSame('07:40:00', $retard->heure_arrivee);

        // Correction le jour même : l'élève était là.
        $appels->valider($appel, [$this->eleves[1]->id => ['statut' => 'retard', 'minutes' => 10]], $this->professeur);
        $this->assertSame(1, Absence::query()->count());

        $this->refus(fn () => $appels->valider($appel, [$this->eleves[2]->id => ['statut' => 'retard', 'minutes' => 0]], $this->professeur), 'durée du retard');
    }

    public function test_l_enseignant_fait_l_appel_de_ses_classes_dans_le_delai_de_rattrapage(): void
    {
        $appels = app(Appels::class);

        $this->refus(fn () => $appels->ouvrir($this->sixieme2, CarbonImmutable::today(), 'matin', $this->professeur), 'vos classes');
        $this->refus(fn () => $appels->ouvrir($this->sixieme1, CarbonImmutable::tomorrow(), 'matin', $this->professeur), 'à l’avance');
        $this->assertSame([$this->sixieme1->id], $appels->classesPour($this->professeur, $this->annee, CarbonImmutable::today())->modelKeys());

        $appel = $appels->ouvrir($this->sixieme1, CarbonImmutable::today(), 'matin', $this->professeur);
        $appels->valider($appel, [$this->eleves[0]->id => ['statut' => 'absent']], $this->professeur);

        // Appel papier recopié : 7 jours (par défaut) pour le saisir ou le corriger, à la date du jour d'appel.
        $this->travelTo(CarbonImmutable::parse('2026-09-14 08:00'));
        $appels->valider($appel->fresh(), [$this->eleves[1]->id => ['statut' => 'absent']], $this->professeur);
        $this->assertSame(['2026-09-07'], Absence::query()->pluck('date_absence')->map(fn ($d) => substr((string) $d, 0, 10))->all());
        $mardi = $appels->ouvrir($this->sixieme1, CarbonImmutable::parse('2026-09-08'), 'apres_midi', $this->professeur);
        $this->assertSame('2026-09-08', $mardi->date_appel->toDateString());

        $this->travelTo(CarbonImmutable::parse('2026-09-15 08:00'));
        $this->refus(fn () => $appels->valider($appel->fresh(), [], $this->professeur), 'jusqu’à 7 jour(s) après) : la vie scolaire le corrige');
        $this->refus(fn () => $appels->ouvrir($this->sixieme1, CarbonImmutable::parse('2026-09-07'), 'apres_midi', $this->professeur), 'la vie scolaire le corrige');

        // La vie scolaire corrige à toute date.
        $appels->valider($appel->fresh(), [], $this->surveillant);
        $this->assertSame(0, Absence::query()->count());

        // Délai à 0 : le jour même seulement.
        app(Parametres::class)->definir('vie_scolaire.jours_appel_retard', 0, $this->entite->id);
        $this->refus(fn () => $appels->ouvrir($this->sixieme1, CarbonImmutable::parse('2026-09-14'), 'matin', $this->professeur), 'le jour même');
        $this->connecter($this->professeur, $this->entite)->get(route('appel'))->assertOk()->assertDontSee('Appel d’un jour passé');
        app(Parametres::class)->definir('vie_scolaire.jours_appel_retard', 7, $this->entite->id);
        $this->get(route('appel', ['date' => '2026-09-10']))->assertOk()->assertSee('Appel d’un jour passé')->assertSee('jusqu’à 7 jour(s) après');
    }

    public function test_retard_a_l_entree_et_absence_de_l_appel_changee_en_retard(): void
    {
        $absences = app(Absences::class);
        $this->travelTo(CarbonImmutable::parse('2026-09-07 08:10'));

        $this->refus(fn () => $absences->retardEntree($this->eleves[0], CarbonImmutable::now(), $this->professeur), 'Seule la vie scolaire');
        $retard = $absences->retardEntree($this->eleves[0], CarbonImmutable::now(), $this->surveillant);
        $this->assertSame(40, $retard->minutes, 'Compté depuis 7 h 30.');
        $this->assertNull($retard->appel_id);

        // Noté absent à l'appel, puis arrivé : l'absence devient un retard.
        $appels = app(Appels::class);
        $appel = $appels->ouvrir($this->sixieme1, CarbonImmutable::today(), 'matin', $this->professeur);
        $appels->valider($appel, [$this->eleves[1]->id => ['statut' => 'absent']], $this->professeur);
        $this->travelTo(CarbonImmutable::parse('2026-09-07 08:20'));
        $converti = $absences->retardEntree($this->eleves[1], CarbonImmutable::now(), $this->surveillant);
        $this->assertSame($appel->id, $converti->appel_id);
        $this->assertSame(TypeAbsence::Retard, $converti->type);
        $this->assertSame(50, $converti->minutes);

        $this->travelTo(CarbonImmutable::parse('2026-09-07 07:20'));
        $this->refus(fn () => $absences->retardEntree($this->eleves[2], CarbonImmutable::now(), $this->surveillant), 'pas un retard');
    }

    public function test_les_absences_d_une_journee_se_justifient_ensemble(): void
    {
        $appels = app(Appels::class);
        $this->travelTo(CarbonImmutable::parse('2026-09-07 15:00'));
        foreach (['matin', 'apres_midi'] as $creneau) {
            $appel = $appels->ouvrir($this->sixieme1, CarbonImmutable::today(), $creneau, $this->surveillant);
            $appels->valider($appel, [$this->eleves[0]->id => ['statut' => 'absent']], $this->surveillant);
        }
        $matin = Absence::query()->where('demi_journee', 'matin')->firstOrFail();
        $motif = MotifAbsence::query()->where('libelle', 'Maladie')->firstOrFail();

        $this->refus(fn () => app(Absences::class)->justifier([$matin->id], $motif->id, null, null, $this->professeur), 'Seule la vie scolaire');
        $nombre = app(Absences::class)->justifier([$matin->id], $motif->id, 'Certificat médical', null, $this->surveillant);

        $this->assertSame(2, $nombre);
        $this->assertSame([StatutAbsence::Justifiee], Absence::query()->pluck('statut')->unique()->values()->all());
        $this->assertSame('Certificat médical', Absence::query()->where('demi_journee', 'apres_midi')->value('commentaire'));
    }

    public function test_un_renvoi_ne_justifie_que_les_appels_du_meme_jour_apres_le_renvoi(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-09-07 10:00'));
        PassageInfirmerie::query()->create([
            'entite_id' => $this->entite->id,
            'inscription_id' => $this->eleves[0]->id,
            'arrive_le' => CarbonImmutable::now(),
            'motif' => 'Fièvre',
            'suite' => 'renvoi_maison',
            'saisi_par' => $this->surveillant->id,
        ]);
        $infirmerie = app(Infirmerie::class);

        $this->assertFalse($infirmerie->renvoyeAvant($this->eleves[0], CarbonImmutable::parse('2026-09-08 08:00')));
        $this->assertFalse($infirmerie->renvoyeAvant($this->eleves[0], CarbonImmutable::parse('2026-09-07 09:00')));
        $this->assertTrue($infirmerie->renvoyeAvant($this->eleves[0], CarbonImmutable::parse('2026-09-07 10:15')));
        $this->assertNotSame('Fièvre', DB::table('passages_infirmerie')->value('motif'));
        $this->assertSame('Fièvre', PassageInfirmerie::query()->value('motif'));

        VisiteMedicale::query()->create([
            'entite_id' => $this->entite->id,
            'inscription_id' => $this->eleves[0]->id,
            'date_visite' => '2026-09-07',
            'type' => 'Vaccination',
            'observations' => 'Rappel effectué',
            'saisi_par' => $this->surveillant->id,
        ]);
        $this->assertNotSame('Vaccination', DB::table('visites_medicales')->value('type'));
        $this->assertSame('Vaccination', VisiteMedicale::query()->value('type'));
        $this->assertNotSame('Rappel effectué', DB::table('visites_medicales')->value('observations'));
    }

    public function test_l_infirmerie_enregistre_previens_le_parent_et_justifie_le_reste_de_la_journee(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-09-07 10:00'));
        $infirmier = $this->creerUtilisateur($this->entite, 'infirmier', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $infirmerie = app(Infirmerie::class);
        $this->refus(
            fn () => $infirmerie->enregistrerPassage($this->eleves[0], 'Fièvre', null, 'renvoi_maison', $this->professeur),
            'registre de l’infirmerie',
        );

        $passage = $infirmerie->enregistrerPassage($this->eleves[0], 'Fièvre', 'Repos', 'renvoi_maison', $infirmier);
        $this->assertSame('Fièvre', $passage->motif);
        $this->assertNotSame('Fièvre', DB::table('passages_infirmerie')->value('motif'));

        $matin = Absence::query()->where('inscription_id', $this->eleves[0]->id)->where('demi_journee', 'matin')->firstOrFail();
        $apresMidi = Absence::query()->where('inscription_id', $this->eleves[0]->id)->where('demi_journee', 'apres_midi')->firstOrFail();
        $this->assertSame([90, 180], [$matin->minutes, $apresMidi->minutes]);
        $this->assertSame(StatutAbsence::Justifiee, $matin->statut);
        $this->assertSame(StatutAbsence::Justifiee, $apresMidi->statut);

        $infirmerie->prevenirParent($passage, 'email', $infirmier);
        $this->assertSame('email', $passage->fresh()->parent_prevenu_par);
        $this->assertSame(1, DB::table('messages_sortants')->count());
        $this->refus(fn () => $infirmerie->prevenirParent($passage->fresh(), 'email', $infirmier), 'déjà été prévenu');

        $appels = app(Appels::class);
        $appel = $appels->ouvrir($this->sixieme1, CarbonImmutable::today(), 'apres_midi', $this->professeur);
        $appels->valider($appel, [$this->eleves[0]->id => ['statut' => 'absent']], $this->professeur);
        $absenceAppel = Absence::query()->where('appel_id', $appel->id)->firstOrFail();
        $this->assertSame(StatutAbsence::Justifiee, $absenceAppel->statut);
        $this->assertSame(180, $absenceAppel->minutes);
        $this->assertSame(90, Absence::query()->whereNull('appel_id')->where('demi_journee', 'matin')->value('minutes'));
        $this->assertFalse($infirmerie->renvoyeAvant($this->eleves[0], CarbonImmutable::tomorrow()));
    }

    public function test_un_seul_email_par_enfant_et_par_jour(): void
    {
        $appels = app(Appels::class);
        $this->travelTo(CarbonImmutable::parse('2026-09-07 15:00'));
        $appel = $appels->ouvrir($this->sixieme1, CarbonImmutable::today(), 'matin', $this->surveillant);
        $appels->valider($appel, [$this->eleves[0]->id => ['statut' => 'absent'], $this->eleves[1]->id => ['statut' => 'absent']], $this->surveillant);
        $notifications = app(NotificationsAbsences::class);

        $premier = $notifications->notifier($this->entite->id, CarbonImmutable::today());
        $this->assertSame(2, $premier['envoyes']);

        // Absent aussi l'après-midi : pas de second e-mail le même jour (RG-VIE-03).
        $apresMidi = $appels->ouvrir($this->sixieme1, CarbonImmutable::today(), 'apres_midi', $this->surveillant);
        $appels->valider($apresMidi, [$this->eleves[0]->id => ['statut' => 'absent']], $this->surveillant);
        $second = $notifications->notifier($this->entite->id, CarbonImmutable::today());

        $this->assertSame(['envoyes' => 0, 'deja' => 2, 'sans_contact' => []], $second);
        $this->assertSame(2, DB::table('messages_sortants')->count());
        $this->assertStringContainsString('Marc ADOU', (string) DB::table('messages_sortants')->orderBy('id')->value('contenu'));
    }

    /** Avis « immédiat » sans tâche planifiée : il part à la première page vue après le délai d'annulation. */
    public function test_l_avis_immediat_part_apres_le_delai_d_annulation_sans_tache_planifiee(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-09-07 08:30'));
        $notifications = app(NotificationsAbsences::class);
        $appels = app(Appels::class);
        $appel = $appels->ouvrir($this->sixieme1, CarbonImmutable::today(), 'matin', $this->surveillant);
        $appels->valider($appel, [$this->eleves[0]->id => ['statut' => 'absent']], $this->surveillant);

        $this->travel(30)->seconds();
        $this->assertSame(0, $notifications->prevenirApresLesAppels(), 'Avis désactivé par défaut.');

        app(Parametres::class)->definir('vie_scolaire.avis_absence', 'immediat', $this->entite->id);
        $autre = $appels->ouvrir($this->sixieme1, CarbonImmutable::today(), 'apres_midi', $this->surveillant);
        $appels->valider($autre, [$this->eleves[1]->id => ['statut' => 'absent']], $this->surveillant);
        // Seul le premier appel ne peut plus être annulé : le second attend encore.
        $this->assertSame(1, $notifications->prevenirApresLesAppels());
        $this->travel(NotificationsAbsences::DELAI_ANNULATION_SECONDES)->seconds();
        $this->assertSame(1, $notifications->prevenirApresLesAppels());
        $this->assertSame(0, $notifications->prevenirApresLesAppels(), 'Un seul e-mail par enfant et par jour.');
        $this->assertSame(2, DB::table('messages_sortants')->count());
    }

    public function test_cumuls_du_bulletin_un_long_retard_compte_comme_une_absence(): void
    {
        $appels = app(Appels::class);
        $appel = $appels->ouvrir($this->sixieme1, CarbonImmutable::today(), 'matin', $this->professeur);
        $appels->valider($appel, [
            $this->eleves[0]->id => ['statut' => 'absent'],
            $this->eleves[1]->id => ['statut' => 'retard', 'minutes' => 10],
            $this->eleves[2]->id => ['statut' => 'retard', 'minutes' => 45],
        ], $this->professeur);

        $ids = array_map(fn ($i) => $i->id, $this->eleves);
        $cumuls = app(Absences::class)->cumuls($ids, CarbonImmutable::parse('2026-09-01'), CarbonImmutable::parse('2026-12-20'), $this->entite->id);

        $this->assertSame(['justifiees' => 0, 'non_justifiees' => 240, 'exclusion' => 0, 'retards' => 0], $cumuls[$ids[0]]);
        $this->assertSame(['justifiees' => 0, 'non_justifiees' => 0, 'exclusion' => 0, 'retards' => 1], $cumuls[$ids[1]]);
        $this->assertSame(['justifiees' => 0, 'non_justifiees' => 45, 'exclusion' => 0, 'retards' => 0], $cumuls[$ids[2]]);
        $this->assertSame('4 h', Absences::heures(240));
        $this->assertSame('0 h 45', Absences::heures(45));
    }

    public function test_la_saisie_des_notes_reporte_les_absents_justifies_a_l_appel(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-05 15:00'));
        $appels = app(Appels::class);
        $appels->valider($appels->ouvrir($this->sixieme1, CarbonImmutable::today(), 'matin', $this->surveillant), [
            $this->eleves[0]->id => ['statut' => 'absent'], $this->eleves[2]->id => ['statut' => 'absent'],
        ], $this->surveillant);
        $justifiee = Absence::query()->where('inscription_id', $this->eleves[0]->id)->firstOrFail();
        app(Absences::class)->justifier([$justifiee->id], (int) MotifAbsence::query()->value('id'), null, null, $this->surveillant);
        $evaluation = $this->evaluation();
        $notes = app(Notes::class);

        $this->assertSame([$this->eleves[0]->id], $notes->absentsJustifies($evaluation), 'Seule l’absence justifiée est reportée.');
        $this->assertSame(1, $notes->reporterAbsencesJustifiees($evaluation, $this->professeur));
        $this->assertSame('aj', Note::query()->where('inscription_id', $this->eleves[0]->id)->firstOrFail()->affichage());
        $this->assertSame([], $notes->absentsJustifies($evaluation));
    }

    /** Après le délai de l'enseignant : l'administrateur et le censeur recopient l'appel papier, sans gérer les absences. */
    public function test_administrateur_et_censeur_recopient_un_appel_passe(): void
    {
        $appels = app(Appels::class);
        $administrateur = $this->creerUtilisateur($this->entite, 'administrateur', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $this->travelTo(CarbonImmutable::parse('2026-10-20 09:00'));

        foreach ([$administrateur, $this->censeur] as $compte) {
            $this->assertTrue($compte->can('appels.rattraper'));
            $this->assertFalse($compte->can('absences.gerer'), 'ni justification ni gestion des absences');
            $this->assertContains($this->sixieme2->id, $appels->classesPour($compte, $this->annee, CarbonImmutable::today())->modelKeys(), 'toute classe');
        }
        // Un mois après, hors du délai de l'enseignant.
        $appel = $appels->ouvrir($this->sixieme2, CarbonImmutable::parse('2026-09-21'), 'matin', $administrateur);
        $this->refus(fn () => $appels->ouvrir($this->sixieme1, CarbonImmutable::parse('2026-10-21'), 'matin', $administrateur), 'à l’avance');
        $appels->valider($appel, [], $administrateur);
        $appels->valider($appels->ouvrir($this->sixieme1, CarbonImmutable::parse('2026-09-21'), 'matin', $this->censeur), [$this->eleves[0]->id => ['statut' => 'absent']], $this->censeur);
        $this->assertSame(['2026-09-21'], Absence::query()->pluck('date_absence')->map(fn ($d) => substr((string) $d, 0, 10))->all());
        $this->refus(fn () => app(Absences::class)->justifier(Absence::query()->pluck('id')->all(), 1, null, null, $this->censeur), 'Seule la vie scolaire');

        // L'écran « Appels passés » : date au choix, sans limite ; l'enseignant n'y a pas accès.
        $this->connecter($administrateur, $this->entite)->get(route('appel.rattrapage', ['date' => '2026-09-21']))->assertOk()
            ->assertSee('Appel d’un jour passé')->assertDontSee('jour(s) après');
        $this->connecter($this->professeur, $this->entite)->get(route('appel.rattrapage'))->assertForbidden();
    }

    public function test_ecrans_appel_et_vie_scolaire_selon_le_role(): void
    {
        $this->connecter($this->professeur, $this->entite)->get(route('appel'))->assertOk()->assertSee('6e 1');
        $this->get(route('vie-scolaire'))->assertForbidden();

        $this->connecter($this->surveillant, $this->entite)->get(route('vie-scolaire'))->assertOk()->assertSee('Vie scolaire');
        $this->get(route('appel'))->assertOk();

        $this->travelTo(CarbonImmutable::parse('2026-09-07 08:05'));
        $retard = app(Absences::class)->retardEntree($this->eleves[0], CarbonImmutable::now(), $this->surveillant);
        $this->get(route('vie-scolaire.billet', $retard->id))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_parametres_de_la_vie_scolaire(): void
    {
        $administrateur = $this->creerUtilisateur($this->entite, 'administrateur', ['doit_changer_mdp' => false]);
        $this->connecter($this->surveillant, $this->entite)->get(route('parametres.vie-scolaire'))->assertForbidden();
        $this->connecter($administrateur, $this->entite)->get(route('parametres.vie-scolaire'))->assertOk()->assertSee('Mode d’appel');

        Livewire::test(ParametresVieScolaire::class)
            ->set('debutApresMidi', '07:00')->call('enregistrer')->assertHasErrors('debutApresMidi')
            ->set('debutApresMidi', '15:00')->set('modeAppel', 'seance')->set('jours', ['1', '3', '6'])->set('avisAbsence', 'immediat')->set('joursAppelRetard', '3')
            ->call('enregistrer')->assertHasNoErrors();

        $parametres = app(Parametres::class);
        $this->assertSame('seance', $parametres->valeur('vie_scolaire.mode_appel', $this->entite->id));
        $this->assertSame([1, 3, 6], $parametres->valeur('vie_scolaire.jours', $this->entite->id));
        $this->assertSame(3, $parametres->entier('vie_scolaire.jours_appel_retard', $this->entite->id));

        // L'appel par séance prend l'heure du cours, et l'e-mail part une fois le délai d'annulation passé.
        $this->travelTo(CarbonImmutable::parse('2026-09-07 10:00'));
        $appels = app(Appels::class);
        $appel = $appels->ouvrir($this->sixieme1, CarbonImmutable::today(), '08:25', $this->professeur);
        $this->assertSame(55, $appel->minutes);
        $appels->valider($appel, [$this->eleves[0]->id => ['statut' => 'absent']], $this->professeur);
        $this->travel(NotificationsAbsences::DELAI_ANNULATION_SECONDES)->seconds();
        app(NotificationsAbsences::class)->prevenirApresLesAppels();
        $this->assertSame(1, DB::table('messages_sortants')->count());
    }

    /** Demande du client (15/12/2026) : un cours de 2 heures, sans emploi du temps, se compte en un seul appel. */
    public function test_sans_emploi_du_temps_l_enseignant_choisit_la_duree_de_son_cours(): void
    {
        app(Parametres::class)->definir('vie_scolaire.mode_appel', 'seance', $this->entite->id);
        $this->travelTo(CarbonImmutable::parse('2026-09-07 10:30'));
        $this->connecter($this->professeur, $this->entite);

        $ecran = Livewire::test(FaireAppel::class)->set('classe', $this->sixieme1->id)->set('creneau', '08:00')->call('ouvrir')->assertHasNoErrors()
            ->assertSet('dureeCours', 55)->assertSee('Séance de 08:00 à 08:55')
            ->assertSeeHtmlInOrder(['Durée du cours', '1 heure de cours (55 min)', '2 heures de cours (1 h 50)', '3 heures de cours (2 h 45)', '4 heures de cours (3 h 40)'])
            ->set('dureeCours', 110)
            ->assertDispatched('notifier', message: 'Durée du cours : 2 heures de cours (1 h 50).')
            ->assertSee('Séance de 08:00 à 09:50')->assertSee('Un élève absent est compté 1 h 50.')
            ->call('valider', [$this->eleves[0]->id => ['statut' => 'absent'], $this->eleves[1]->id => ['statut' => 'retard', 'minutes' => 70]]);
        $absence = Absence::query()->where('inscription_id', $this->eleves[0]->id)->firstOrFail();
        $this->assertSame(110, $absence->minutes);

        // Rouvrir l'appel garde sa durée.
        $ecran->call('changer')->call('ouvrir')->assertSet('dureeCours', 110);
        $this->assertSame(1, Appel::query()->count());

        // Un retard plus long que la nouvelle durée : refus, rien ne change, la liste revient à la bonne durée.
        $ecran->set('dureeCours', 55)->assertSet('dureeCours', 110)
            ->assertDispatched('notifier', ton: 'erreur', message: $this->eleves[1]->eleve->prenoms.' a 70 minutes de retard à ce cours : corrigez d’abord ce retard, puis la durée du cours.');
        $this->assertSame([110, 110], [Appel::query()->sole()->minutes, $absence->refresh()->minutes]);

        // Appel déjà validé : l'absence, même justifiée, prend la nouvelle durée ; le retard ne bouge pas.
        app(Absences::class)->justifier([$absence->id], MotifAbsence::query()->value('id'), null, null, $this->surveillant);
        $ecran->set('dureeCours', 165)->assertDispatched('notifier', message: 'Durée du cours : 3 heures de cours (2 h 45). Les absences déjà notées sont recalculées.');
        $this->assertSame([165, StatutAbsence::Justifiee], [$absence->refresh()->minutes, $absence->statut]);
        $this->assertSame(70, Absence::query()->where('inscription_id', $this->eleves[1]->id)->firstOrFail()->minutes);

        // Une durée hors de la liste, un appel par demi-journée ou le cours d'un collègue : refus.
        $appels = app(Appels::class);
        $appel = Appel::query()->sole();
        $this->refus(fn () => $appels->changerDuree($appel, 600, $this->professeur), 'dans la liste');
        $this->refus(fn () => $appels->changerDuree($appels->ouvrir($this->sixieme2, CarbonImmutable::today(), '08:00', $this->surveillant), 110, $this->professeur), 'la vie scolaire le corrige');
        $this->refus(fn () => $appels->changerDuree($appels->ouvrir($this->sixieme1, CarbonImmutable::today(), 'matin', $this->professeur), 110, $this->professeur), 'emploi du temps');
    }

    public function test_annuler_la_validation_remet_aussi_la_duree_du_cours(): void
    {
        app(Parametres::class)->definir('vie_scolaire.mode_appel', 'seance', $this->entite->id);
        $appels = app(Appels::class);
        $appel = $appels->ouvrir($this->sixieme1, CarbonImmutable::today(), '08:00', $this->professeur);
        $appels->valider($appel, [$this->eleves[0]->id => ['statut' => 'absent']], $this->professeur);
        $avant = $appels->instantane($appel->fresh());

        $appels->changerDuree($appel, 110, $this->professeur);
        $this->assertSame(110, Absence::query()->sole()->minutes);
        $appels->restaurer($appel, $avant, $this->professeur);
        $this->assertSame([55, 55], [$appel->fresh()->minutes, Absence::query()->sole()->minutes]);
    }

    public function test_deux_appels_qui_se_recouvrent_sont_signales(): void
    {
        app(Parametres::class)->definir('vie_scolaire.mode_appel', 'seance', $this->entite->id);
        $this->travelTo(CarbonImmutable::parse('2026-09-07 10:30'));
        $appels = app(Appels::class);
        $premier = $appels->ouvrir($this->sixieme1, CarbonImmutable::today(), '08:00', $this->professeur);
        $appels->changerDuree($premier, 110, $this->professeur);
        $second = $appels->ouvrir($this->sixieme1, CarbonImmutable::today(), '09:00', $this->professeur);
        $this->assertNull($appels->appelEnDouble($second), 'Un appel non validé ne compte rien.');

        $appels->valider($premier, [], $this->professeur);
        $this->assertSame($premier->id, $appels->appelEnDouble($second)?->id);
        $this->connecter($this->professeur, $this->entite);
        Livewire::test(FaireAppel::class)->set('classe', $this->sixieme1->id)->set('creneau', '09:00')->call('ouvrir')
            ->assertSee('séance de 08:00 à 09:50')->assertSee('compté deux fois');

        // Deux cours qui se suivent ne se recouvrent pas.
        $this->assertNull($appels->appelEnDouble($appels->ouvrir($this->sixieme1, CarbonImmutable::today(), '09:50', $this->professeur)));
    }

    /** Chaque nouvelle validation retirait 55 minutes au reste de la journée justifié par l'infirmerie. */
    public function test_revalider_un_appel_apres_un_renvoi_garde_le_total_justifie(): void
    {
        app(Parametres::class)->definir('vie_scolaire.mode_appel', 'seance', $this->entite->id);
        $this->travelTo(CarbonImmutable::parse('2026-09-07 14:30'));
        $infirmier = $this->creerUtilisateur($this->entite, 'infirmier', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        app(Infirmerie::class)->enregistrerPassage($this->eleves[0], 'Fièvre', null, 'renvoi_maison', $infirmier);

        $this->travelTo(CarbonImmutable::parse('2026-09-07 17:30'));
        $appels = app(Appels::class);
        $appel = $appels->ouvrir($this->sixieme1, CarbonImmutable::today(), '15:25', $this->professeur);
        // Minutes de l'appel, puis ce qui reste de l'après-midi (180 min en tout).
        $minutes = fn () => Absence::query()->where('inscription_id', $this->eleves[0]->id)->where('demi_journee', 'apres_midi')->orderByRaw('appel_id is null')->pluck('minutes')->all();

        $appels->valider($appel, [], $this->professeur);
        $this->assertSame([55, 125], $minutes());
        $appels->valider($appel, [], $this->professeur);
        $this->assertSame([55, 125], $minutes());
        $appels->changerDuree($appel, 110, $this->professeur);
        $this->assertSame([110, 70], $minutes());
        $appels->changerDuree($appel, 55, $this->professeur);
        $this->assertSame([55, 125], $minutes());
        $appels->changerDuree($appel, 220, $this->professeur);
        $this->assertSame([180], $minutes());
        $appels->valider($appel, [], $this->professeur);
        $this->assertSame([180], $minutes());
        $this->assertSame([StatutAbsence::Justifiee], Absence::query()->where('inscription_id', $this->eleves[0]->id)->pluck('statut')->unique()->values()->all());
    }

    /** Les durées affichées dans « L'appel » sont celles du mode choisi, et leur phrase suit la valeur tapée. */
    public function test_les_reglages_de_l_appel_suivent_le_mode_choisi(): void
    {
        $this->connecter($this->creerUtilisateur($this->entite, 'administrateur', ['doit_changer_mdp' => false]), $this->entite);

        Livewire::test(ParametresVieScolaire::class)
            ->assertSeeHtmlInOrder(['Mode d’appel', 'Durée du matin (minutes)', 'Un élève absent le matin est compté 4 h.', 'Un élève absent l’après-midi est compté 3 h.', 'Autres horaires', 'ne sert pas à l’appel par demi-journée', 'Durée d’une heure de cours (minutes)'])
            ->set('minutesMatin', '270')->assertSee('Un élève absent le matin est compté 4 h 30.')
            ->set('modeAppel', 'seance')
            ->assertSeeHtmlInOrder(['Mode d’appel', 'Durée d’une heure de cours (minutes)', 'Un élève absent est compté 55 min pour 1 heure de cours, 1 h 50 pour 2 heures.', 'Autres horaires', 'Durée du matin (minutes)'])
            ->assertDontSee('Un élève absent le matin est compté')
            ->set('minutesSeance', '60')->assertSee('compté 1 h pour 1 heure de cours, 2 h pour 2 heures.')
            ->set('minutesSeance', '')->assertDontSee('pour 1 heure de cours')
            ->call('enregistrer')->assertHasErrors('minutesSeance');
    }

    public function test_recapitulatif_quotidien_seulement_si_l_etablissement_l_a_choisi(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-09-07 10:30'));
        $appels = app(Appels::class);
        $appels->valider($appels->ouvrir($this->sixieme1, CarbonImmutable::today(), 'matin', $this->surveillant), [$this->eleves[0]->id => ['statut' => 'absent']], $this->surveillant);

        $this->artisan('talensys:absences-recapitulatif')->assertSuccessful();
        $this->assertSame(0, DB::table('messages_sortants')->count(), 'Désactivé par défaut (D12).');

        app(Parametres::class)->definir('vie_scolaire.avis_absence', 'recapitulatif', $this->entite->id);
        $this->artisan('talensys:absences-recapitulatif')->assertSuccessful();
        $this->artisan('talensys:absences-recapitulatif')->assertSuccessful();
        $this->assertSame(1, DB::table('messages_sortants')->count());
    }

    /** Lot 3 du design : avant tout appel validé, l'accueil n'affiche pas « 0 » absent mais « — » et les appels non faits. */
    public function test_l_accueil_n_annonce_pas_zero_absent_avant_les_appels(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-09-07 10:00'));
        $this->connecter($this->surveillant, $this->entite);

        $this->get(route('accueil'))->assertOk()->assertSeeInOrder(['Élèves absents aujourd’hui', '—', 'aucun appel validé,', 'non fait']);

        $appels = app(Appels::class);
        $appels->valider($appels->ouvrir($this->sixieme1, CarbonImmutable::today(), 'matin', $this->professeur),
            [$this->eleves[0]->id => ['statut' => 'absent']], $this->professeur);
        $this->get(route('accueil'))->assertOk()->assertSeeInOrder(['Élèves absents aujourd’hui', '1', '1 appel validé'])
            ->assertDontSee('aucun appel validé');
    }
}
