<?php

namespace Tests\Feature\Enseignants;

use App\Domaine\CahierTextes\Services\CahierTextes;
use App\Domaine\EmploisDuTemps\Modeles\Creneau;
use App\Domaine\EmploisDuTemps\Services\EmploisDuTemps;
use App\Domaine\Enseignants\Modeles\AbsencePersonnel;
use App\Domaine\Enseignants\Modeles\Rattrapage;
use App\Domaine\Enseignants\Services\AbsencesEnseignants;
use App\Domaine\Enseignants\Services\HeuresEnseignants;
use App\Domaine\Pedagogie\Enums\StatutContrat;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\VieScolaire\Modeles\Appel;
use App\Livewire\Enseignants\Heures;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * L6-c : heures effectuées (ENS-04, RG-ENS-01, CA-ENS-02), absences et retards des enseignants
 * avec rattrapages (ENS-05). Emploi du temps de septembre 2026 : Mme Kouassi a maths (07:30) et
 * espagnol (09:20) en 6e 1 le lundi ; M. Bamba, vacataire, maths en 6e 2 le mardi à 07:30.
 */
class HeuresEnseignantsTest extends EvaluationsTestCase
{
    private HeuresEnseignants $heures;

    private AbsencesEnseignants $absences;

    protected function setUp(): void
    {
        parent::setUp();
        $this->heures = app(HeuresEnseignants::class);
        $this->absences = app(AbsencesEnseignants::class);
        $emplois = app(EmploisDuTemps::class);
        $emplois->creneauxHabituels($this->entite->id, $this->censeur);
        $creneaux = Creneau::query()->orderBy('heure_debut')->get();
        $emploi = $emplois->creer(['libelle' => 'Emploi du temps 2026-2027', 'valide_du' => '2026-09-07'], $this->entite->id, $this->censeur);
        foreach ([[$this->sixieme1->id, $this->maths->id, 1, 0], [$this->sixieme1->id, $this->espagnol->id, 1, 2], [$this->sixieme2->id, $this->maths->id, 2, 0]] as [$classe, $matiere, $jour, $creneau]) {
            $emplois->placer($emploi, ['classe_id' => $classe, 'matiere_id' => $matiere, 'jour' => $jour, 'creneau_id' => $creneaux[$creneau]->id], $this->censeur);
        }
        $emplois->publier($emploi, $this->censeur);
        $this->bamba->forceFill(['statut_contrat' => StatutContrat::Vacataire])->save();
        $this->travelTo(CarbonImmutable::parse('2026-09-30 18:00'));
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
    private function ligne(int $personnelId, bool $vacataires = false): array
    {
        $ligne = collect($this->heures->etatMensuel($this->entite->id, '2026-09', $vacataires))->first(fn (array $l) => $l['personnel']->id === $personnelId);
        $this->assertNotNull($ligne);
        unset($ligne['personnel']);

        return $ligne;
    }

    public function test_rg_ens_01_ca_ens_02_etat_mensuel_d_un_vacataire(): void
    {
        // Mardi 8 : appel validé ; mardi 15 : cahier de textes ; mardi 22 : confirmée par le censeur ; mardi 29 : rien.
        Appel::query()->create(['entite_id' => $this->entite->id, 'classe_id' => $this->sixieme2->id, 'date_appel' => '2026-09-08', 'demi_journee' => 'matin',
            'heure_debut' => '07:30:00', 'creneau' => '07:30', 'minutes' => 55, 'matiere_id' => $this->maths->id, 'personnel_id' => $this->bamba->id,
            'fait_par' => $this->professeur2->id, 'valide_le' => '2026-09-08 07:40:00']);
        app(CahierTextes::class)->enregistrer(['classe_id' => $this->sixieme2->id, 'matiere_id' => $this->maths->id, 'date_seance' => '2026-09-15', 'heure_debut' => '07:30', 'titre' => 'Les nombres entiers'], $this->professeur2);
        $this->refus(fn () => $this->heures->confirmer($this->entite->id, $this->bamba->id, $this->sixieme2->id, $this->maths->id, '2026-09-22', '07:30', $this->professeur2), 'Seul le censeur');
        $this->heures->confirmer($this->entite->id, $this->bamba->id, $this->sixieme2->id, $this->maths->id, '2026-09-22', '07:30', $this->censeur);
        $this->refus(fn () => $this->heures->confirmer($this->entite->id, $this->bamba->id, $this->sixieme2->id, $this->maths->id, '2026-09-15', '07:30', $this->censeur), 'déjà effectuée');
        $this->refus(fn () => $this->heures->confirmer($this->entite->id, $this->bamba->id, $this->sixieme2->id, $this->maths->id, '2026-10-06', '07:30', $this->censeur), 'une fois passée');
        $this->refus(fn () => $this->heures->confirmer($this->entite->id, $this->bamba->id, $this->sixieme2->id, $this->maths->id, '2026-09-23', '07:30', $this->censeur), 'ne figure ni');

        $statuts = array_map(fn (array $s) => [$s['date']->format('d'), $s['statut'], $s['preuve']], $this->heures->seances($this->entite->id, CarbonImmutable::parse('2026-09-01'), CarbonImmutable::parse('2026-09-30'), $this->bamba->id));
        $this->assertSame([['08', 'effectuee', 'appel'], ['15', 'effectuee', 'cahier'], ['22', 'effectuee', 'censeur'], ['29', 'non_confirmee', null]], $statuts);

        // CA-ENS-02 : 3 séances effectuées de 55 minutes.
        $this->assertSame(['prevues' => 4, 'effectuees' => 3, 'minutes' => 165, 'minutes_lycee' => 0, 'non_confirmees' => 1, 'absences' => 0, 'retards' => 0], $this->ligne($this->bamba->id, true));
        $this->assertSame([$this->bamba->id], array_map(fn (array $l) => $l['personnel']->id, $this->heures->etatMensuel($this->entite->id, '2026-09', true)));
        $this->assertSame('2 h 45', HeuresEnseignants::duree(165));
    }

    public function test_ens_05_absences_retards_et_rattrapages(): void
    {
        $surveillant = $this->creerUtilisateur($this->entite, 'surveillant', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $absence = $this->absences->enregistrer(['personnel_id' => $this->kouassi->id, 'nature' => 'absence', 'date_absence' => '2026-09-14', 'motif' => 'Malade'], $this->entite->id, $surveillant);
        $this->assertSame(['07:30', '09:20'], array_column($this->absences->seancesManquees($absence), 'heure'));

        $this->refus(fn () => $this->absences->enregistrer(['personnel_id' => $this->kouassi->id, 'nature' => 'absence', 'date_absence' => '2026-09-14'], $this->entite->id, $this->censeur), 'déjà saisie');
        $this->refus(fn () => $this->absences->enregistrer(['personnel_id' => $this->kouassi->id, 'nature' => 'absence', 'date_absence' => '2026-09-21', 'heure_debut' => '10:00'], $this->entite->id, $this->censeur), 'heure de fin');
        $this->refus(fn () => $this->absences->enregistrer(['personnel_id' => $this->kouassi->id, 'nature' => 'retard', 'date_absence' => '2026-10-05', 'heure_debut' => '07:30', 'minutes_retard' => 10], $this->entite->id, $this->censeur), 'le jour même');
        $this->refus(fn () => $this->absences->enregistrer(['personnel_id' => $this->kouassi->id, 'nature' => 'retard', 'date_absence' => '2026-09-21'], $this->entite->id, $this->censeur), 'heure de la séance');
        $this->refus(fn () => $this->absences->enregistrer(['personnel_id' => $this->kouassi->id, 'nature' => 'absence', 'date_absence' => '2026-09-21'], $this->entite->id, $this->secretaire), 'Votre rôle');
        $this->absences->enregistrer(['personnel_id' => $this->kouassi->id, 'nature' => 'retard', 'date_absence' => '2026-09-21', 'heure_debut' => '7h30', 'minutes_retard' => '10'], $this->entite->id, $this->censeur);

        // Rattrapage : jamais quand la classe ou l'enseignant a cours, toujours dans une classe de l'absent.
        $this->refus(fn () => $this->absences->planifierRattrapage(['classe_id' => $this->sixieme1->id, 'matiere_id' => $this->maths->id, 'date_seance' => '2026-09-21', 'heure_debut' => '08:00'], $this->entite->id, $this->censeur, $absence), 'déjà pris');
        $this->refus(fn () => $this->absences->planifierRattrapage(['classe_id' => $this->sixieme2->id, 'matiere_id' => $this->maths->id, 'date_seance' => '2026-09-16', 'heure_debut' => '15:00'], $this->entite->id, $this->censeur, $absence), 'l’enseignant absent');
        $this->refus(fn () => $this->absences->planifierRattrapage(['classe_id' => $this->sixieme1->id, 'matiere_id' => $this->maths->id, 'date_seance' => '2026-09-10', 'heure_debut' => '15:00'], $this->entite->id, $this->censeur, $absence), 'après l’absence');
        $this->absences->planifierRattrapage(['classe_id' => $this->sixieme1->id, 'matiere_id' => $this->maths->id, 'date_seance' => '2026-09-16', 'heure_debut' => '15:00', 'minutes' => 55], $this->entite->id, $surveillant, $absence);
        $futur = $this->absences->planifierRattrapage(['classe_id' => $this->sixieme1->id, 'matiere_id' => $this->espagnol->id, 'date_seance' => '2026-10-07', 'heure_debut' => '15:00'], $this->entite->id, $this->censeur, $absence);

        // Lundis 7, 14, 21 et 28 (2 séances chacun) et le rattrapage du 16 ; le 14, absente.
        $this->assertSame(['prevues' => 9, 'effectuees' => 0, 'minutes' => 0, 'minutes_lycee' => 0, 'non_confirmees' => 7, 'absences' => 2, 'retards' => 1], $this->ligne($this->kouassi->id));
        $this->assertNotContains($this->kouassi->id, array_map(fn (array $l) => $l['personnel']->id, $this->heures->etatMensuel($this->entite->id, '2026-09', true)));

        // Annuler l'absence : ses séances redeviennent à confirmer, le rattrapage à venir est annulé.
        $this->absences->annuler($absence, $this->censeur);
        $this->assertNotNull($futur->fresh()->annule_le);
        $this->assertNull(Rattrapage::query()->whereDate('date_seance', '2026-09-16')->sole()->annule_le);
        $this->assertSame(0, $this->ligne($this->kouassi->id)['absences']);
        $this->refus(fn () => $this->absences->annuler($absence->fresh(), $this->censeur), 'déjà annulée');
    }

    public function test_ecrans_export_et_droits(): void
    {
        $this->connecter($this->censeur, $this->entite);
        $this->get(route('heures-enseignants', ['mois' => '2026-09']))->assertOk()->assertSee('BAMBA Ali')->assertSee('Exporter pour la paie');
        Livewire::test(Heures::class, ['mois' => '2026-09'])
            ->call('ouvrirDetail', $this->bamba->id)->assertSee('6e 2')
            ->call('confirmer', $this->sixieme2->id, $this->maths->id, '2026-09-29', '07:30')
            ->assertSee('confirmée par le censeur')
            ->set('onglet', 'absences')
            ->call('editerAbsence')
            ->set('absence.personnel_id', $this->kouassi->id)->set('absence.date_absence', '2026-09-28')
            ->call('enregistrerAbsence')->assertHasNoErrors()
            ->assertSet('panneau', 'absence')->assertSee('Rattraper')
            ->call('ouvrirRattrapage', $this->sixieme1->id, $this->maths->id, 55)
            ->set('rattrapage.date_seance', '2026-09-30')->set('rattrapage.heure_debut', '15:00')
            ->call('planifierRattrapage')->assertHasNoErrors()
            ->assertSet('panneau', 'absence')->assertSee('Rattrapages planifiés');
        $this->assertSame(1, AbsencePersonnel::query()->count());
        $this->assertSame(1, Rattrapage::query()->count());
        $this->get(route('heures-enseignants.export', ['mois' => '2026-09']))->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        // Le comptable consulte et exporte, sans confirmer.
        $comptable = $this->creerUtilisateur($this->entite, 'comptable', ['doit_changer_mdp' => false]);
        $this->connecter($comptable, $this->entite);
        $this->get(route('heures-enseignants'))->assertOk()->assertDontSee('Absences et retards');
        $this->get(route('heures-enseignants.export'))->assertOk();
        Livewire::test(Heures::class)->call('ouvrirDetail', $this->bamba->id)->call('confirmer', $this->sixieme2->id, $this->maths->id, '2026-09-22', '07:30')->assertForbidden();

        // La vie scolaire saisit les absences, sans voir les heures.
        $surveillant = $this->creerUtilisateur($this->entite, 'surveillant', ['doit_changer_mdp' => false]);
        $this->connecter($surveillant, $this->entite);
        $this->get(route('heures-enseignants'))->assertOk()->assertSee('Absences des enseignants')->assertDontSee('Exporter pour la paie');
        $this->get(route('heures-enseignants.export'))->assertForbidden();
        Livewire::test(Heures::class)->assertSet('onglet', 'absences')->call('ouvrirDetail', $this->bamba->id)->assertForbidden();

        $this->connecter($this->professeur, $this->entite);
        $this->get(route('heures-enseignants'))->assertForbidden();
    }
}
