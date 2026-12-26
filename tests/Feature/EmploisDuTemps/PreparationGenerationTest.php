<?php

namespace Tests\Feature\EmploisDuTemps;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\EmploisDuTemps\Modeles\CoursPlanifie;
use App\Domaine\EmploisDuTemps\Modeles\Creneau;
use App\Domaine\EmploisDuTemps\Modeles\EmploiDuTemps;
use App\Domaine\EmploisDuTemps\Modeles\IndisponibilitePersonnel;
use App\Domaine\EmploisDuTemps\Modeles\TrajetCampus;
use App\Domaine\EmploisDuTemps\Services\Diagnostic;
use App\Domaine\EmploisDuTemps\Services\EmploisDuTemps;
use App\Domaine\EmploisDuTemps\Services\Ouvertures;
use App\Domaine\EmploisDuTemps\Services\Preparation;
use App\Domaine\EmploisDuTemps\Services\Trajets;
use App\Domaine\Pedagogie\Enums\RythmeClasse;
use App\Domaine\Pedagogie\Modeles\Affectation;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Programme;
use App\Domaine\Pedagogie\Modeles\Salle;
use App\Domaine\Pedagogie\Services\Programmes;
use App\Domaine\Pedagogie\Services\RepriseStructure;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Livewire\EmploisDuTemps\Grille;
use App\Livewire\EmploisDuTemps\Preparation as EcranPreparation;
use App\Livewire\Groupe\Campus;
use App\Livewire\Parametres\Etablissement;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleRequests\HandleRequests;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * Génération automatique des emplois du temps, lot EDT-A (cahier des charges v4) : protection des
 * versions publiées (CA-EDT-14), moments sans cours (CA-EDT-05), volumes et leur validation
 * (D-EDT-18), réglages du censeur (P2), trajets (D-EDT-16), liste d'état et diagnostic (CA-EDT-11).
 * Lundi 7 septembre 2026 ; créneaux habituels (5 le matin, 3 l'après-midi après la pause de midi).
 */
class PreparationGenerationTest extends EvaluationsTestCase
{
    private EmploisDuTemps $service;

    private Preparation $preparation;

    private EmploiDuTemps $emploi;

    /** @var list<Creneau> */
    private array $creneaux;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(EmploisDuTemps::class);
        $this->preparation = app(Preparation::class);
        $this->service->creneauxHabituels($this->entite->id, $this->censeur);
        $this->creneaux = Creneau::query()->orderBy('heure_debut')->get()->all();
        $this->emploi = $this->service->creer(['libelle' => 'Emploi du temps 2026-2027', 'valide_du' => '2026-09-07'], $this->entite->id, $this->censeur);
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

    /** @param  array<string, mixed>  $plus */
    private function placer(int $classeId, int $matiereId, int $jour, int $creneau, array $plus = []): CoursPlanifie
    {
        return $this->service->placer($this->emploi, $plus + ['classe_id' => $classeId, 'matiere_id' => $matiereId, 'jour' => $jour, 'creneau_id' => $this->creneaux[$creneau]->id], $this->censeur);
    }

    private function volume(string $code, string $heures): Programme
    {
        $sixieme = Niveau::query()->where('code', '6e')->firstOrFail();
        $matiere = $code === 'MATH' ? $this->maths : $this->espagnol;
        app(Programmes::class)->definirVolume($this->annee, $matiere, $sixieme, null, $heures);

        return Programme::query()->where('matiere_id', $matiere->id)->where('niveau_id', $sixieme->id)->firstOrFail();
    }

    /** @return list<string> messages de la liste d'état, préfixés de leur état */
    private function etat(): array
    {
        return array_map(fn (array $l) => $l['etat'].' · '.$l['controle'].' · '.$l['message'], app(Diagnostic::class)->analyser($this->entite->id)['lignes']);
    }

    private function contient(array $lignes, string $debut, string $texte): bool
    {
        return collect($lignes)->contains(fn (string $l) => str_starts_with($l, $debut) && str_contains($l, $texte));
    }

    // ── CA-EDT-14 : versions publiées ──────────────────────────

    public function test_ca_edt_14_une_version_publiee_ne_change_plus_ni_par_le_service_ni_par_le_modele(): void
    {
        $cours = $this->placer($this->sixieme1->id, $this->maths->id, 1, 0);
        $this->service->publier($this->emploi, $this->censeur);

        // Le service.
        $this->refus(fn () => $this->placer($this->sixieme1->id, $this->maths->id, 2, 0), 'publié');
        $this->refus(fn () => $this->service->placer($this->emploi, ['classe_id' => $this->sixieme1->id, 'matiere_id' => $this->maths->id, 'jour' => 2, 'creneau_id' => $this->creneaux[0]->id], $this->censeur, $cours), 'publié');
        $this->refus(fn () => $this->service->retirer($cours, $this->censeur), 'publié');
        $this->refus(fn () => $this->service->epingler($cours, true, $this->censeur), 'publié');
        $this->refus(fn () => $this->service->suivreAffectations($this->emploi, $this->censeur), 'publié');
        $this->refus(fn () => $this->service->modifier($this->emploi, ['libelle' => 'EDT', 'valide_du' => '2026-09-14'], $this->censeur), 'seuls son nom et sa date de fin');
        $this->refus(fn () => $this->service->modifier($this->emploi, ['libelle' => 'EDT', 'valide_du' => '2026-09-07', 'alternance' => true], $this->censeur), 'seuls son nom et sa date de fin');

        // Le modèle, quel que soit le chemin, y compris une commande hors de toute entité.
        $this->refus(fn () => $cours->update(['jour' => 4]), 'publié');
        $this->refus(fn () => $cours->delete(), 'publié');
        $this->refus(fn () => CoursPlanifie::query()->create($cours->only(['entite_id', 'emploi_du_temps_id', 'classe_id', 'matiere_id', 'personnel_id', 'jour']) + ['creneau_id' => $this->creneaux[2]->id]), 'publié');
        $this->refus(fn () => app(EntiteCourante::class)->sansCloisonnement(fn () => CoursPlanifie::query()->findOrFail($cours->id)->update(['jour' => 5])), 'publié');
        $this->refus(fn () => $this->emploi->update(['valide_du' => '2026-09-14']), 'seuls son nom et sa date de fin');
        $this->refus(fn () => $this->emploi->delete(), 'ne se supprime pas');
        $this->assertSame([1, $this->creneaux[0]->id], [$cours->fresh()->jour, $cours->fresh()->creneau_id]);

        // P3 : le nom change ; la fin se fixe à aujourd'hui ou plus tard, jamais avant.
        $this->service->modifier($this->emploi, ['libelle' => 'Premier trimestre', 'valide_du' => '2026-09-07', 'valide_au' => '2026-12-18'], $this->censeur);
        $this->assertSame(['Premier trimestre', '2026-12-18'], [$this->emploi->fresh()->libelle, $this->emploi->fresh()->valide_au?->toDateString()]);
        $this->refus(fn () => $this->service->modifier($this->emploi->fresh(), ['libelle' => 'Premier trimestre', 'valide_du' => '2026-09-07', 'valide_au' => '2026-09-06'], $this->censeur), 'La fin de validité doit suivre son début');
    }

    public function test_p3_la_fin_d_une_version_publiee_ne_recule_pas_dans_le_passe(): void
    {
        $this->placer($this->sixieme1->id, $this->maths->id, 1, 0);
        $this->service->publier($this->emploi, $this->censeur);
        $this->travelTo(now()->addDays(10));
        $this->refus(fn () => $this->service->modifier($this->emploi, ['libelle' => 'EDT', 'valide_du' => '2026-09-07', 'valide_au' => '2026-09-10'], $this->censeur), 'pas être avant aujourd’hui');
        $this->service->modifier($this->emploi, ['libelle' => 'EDT', 'valide_du' => '2026-09-07', 'valide_au' => '2026-09-17'], $this->censeur);
        // Terminée : sa période ne change plus.
        $this->travelTo(now()->addDays(10));
        $this->refus(fn () => $this->service->modifier($this->emploi->fresh(), ['libelle' => 'EDT', 'valide_du' => '2026-09-07', 'valide_au' => ''], $this->censeur), 'terminé depuis le 17/09/2026');
    }

    public function test_un_brouillon_reste_modifiable_et_l_epinglage_suit_le_cours_entier(): void
    {
        $cours = $this->placer($this->sixieme1->id, $this->maths->id, 1, 0, ['creneau_fin_id' => $this->creneaux[1]->id]);
        $this->service->epingler($cours, true, $this->censeur);
        $this->assertSame([true, true], CoursPlanifie::query()->orderBy('creneau_id')->pluck('epingle')->all());
        $this->refus(fn () => $this->service->epingler($cours, false, $this->professeur), 'Votre rôle');

        // Une copie garde tout, épinglage compris.
        $copie = $this->service->creer(['libelle' => 'Copie', 'valide_du' => '2026-10-05'], $this->entite->id, $this->censeur, $this->emploi->load('cours'));
        $this->assertSame([true, true], $copie->cours()->pluck('epingle')->all());
    }

    public function test_l_ecran_n_ouvre_plus_les_cours_d_une_version_publiee(): void
    {
        $this->placer($this->sixieme1->id, $this->maths->id, 1, 0);
        $this->service->publier($this->emploi, $this->censeur);
        $this->connecter($this->censeur, $this->entite);
        Livewire::test(Grille::class)
            ->assertDontSeeHtml('aria-label="Placer un cours')
            ->call('case', 2, $this->creneaux[0]->id)
            ->assertSet('panneau', null)
            ->assertDispatched('notifier');
    }

    // ── CA-EDT-05 : samedi, mercredi après-midi, rythme ────────

    public function test_ca_edt_05_samedi_mercredi_apres_midi_et_rythme_refuses_au_placement(): void
    {
        $this->refus(fn () => $this->placer($this->sixieme1->id, $this->maths->id, 6, 0), 'Pas de cours le samedi');
        $this->refus(fn () => $this->placer($this->sixieme1->id, $this->maths->id, 3, 5), 'Pas de cours le mercredi après-midi');
        $this->placer($this->sixieme1->id, $this->maths->id, 3, 4);

        $this->preparation->reglerRythme($this->sixieme2, RythmeClasse::Matin->value, $this->censeur);
        $this->refus(fn () => $this->placer($this->sixieme2->id, $this->maths->id, 1, 5), 'le matin seulement');
        $this->placer($this->sixieme2->id, $this->maths->id, 1, 4);
        $this->preparation->reglerRythme($this->sixieme2->fresh(), RythmeClasse::ApresMidi->value, $this->censeur);
        $this->refus(fn () => $this->placer($this->sixieme2->id, $this->maths->id, 2, 0), 'l’après-midi seulement');

        // L'aperçu le dit avant l'enregistrement.
        $apercu = $this->service->apercuConflits($this->emploi, ['classe_id' => $this->sixieme1->id, 'matiere_id' => $this->maths->id, 'jour' => 6, 'creneau_id' => $this->creneaux[0]->id]);
        $this->assertSame(['Pas de cours le samedi.'], $apercu);
    }

    public function test_ca_edt_05_la_copie_garde_tout_mais_la_publication_attend_le_deplacement(): void
    {
        $this->placer($this->sixieme2->id, $this->maths->id, 1, 5);
        // Après coup, la 6e 2 passe au matin seulement : son cours de l'après-midi est sur un moment fermé.
        $this->preparation->reglerRythme($this->sixieme2, RythmeClasse::Matin->value, $this->censeur);
        $copie = $this->service->creer(['libelle' => 'Copie', 'valide_du' => '2026-09-07'], $this->entite->id, $this->censeur, $this->emploi->load('cours'));
        $this->assertSame(1, $copie->cours()->count());
        $this->refus(fn () => $this->service->publier($copie, $this->censeur), '1 cours est placé sur un moment sans cours');

        $cours = $copie->cours()->firstOrFail();
        $this->service->placer($copie, ['classe_id' => $this->sixieme2->id, 'matiere_id' => $this->maths->id, 'jour' => 1, 'creneau_id' => $this->creneaux[2]->id], $this->censeur, $cours);
        $this->service->publier($copie, $this->censeur);
        $this->assertTrue($copie->fresh()->estPublie());
    }

    public function test_sans_longue_pause_l_apres_midi_commence_a_midi(): void
    {
        $ouvertures = app(Ouvertures::class);
        $this->assertSame('14:30:00', $ouvertures->debutApresMidi($this->creneaux));
        $continus = collect([['07:30', '09:00'], ['09:00', '10:30'], ['10:45', '12:15'], ['12:15', '13:45']])
            ->map(fn (array $h, int $i) => new Creneau(['libelle' => 'C'.$i, 'heure_debut' => $h[0].':00', 'heure_fin' => $h[1].':00']));
        $this->assertSame('12:00:00', $ouvertures->debutApresMidi($continus));
        $this->assertTrue($ouvertures->estApresMidi($continus[3], $continus));
        $this->assertFalse($ouvertures->estApresMidi($continus[2], $continus));
        // 4 jours entiers et le mercredi matin : 8 × 4 + 5.
        $this->assertSame(37, collect($ouvertures->ouverts($this->sixieme1, $this->creneaux))->flatten()->count());
    }

    // ── Volumes (D-EDT-18) ─────────────────────────────────────

    public function test_d_edt_18_un_volume_est_valide_avec_sa_source_et_repasse_a_valider_s_il_change(): void
    {
        $maths = $this->volume('MATH', '4');
        $this->assertSame([Programme::VOLUME_A_VALIDER, null], [$maths->volume_statut, $maths->volume_source]);
        $this->assertFalse($maths->volumeValide());

        $this->refus(fn () => $this->preparation->validerVolumes([$maths->id], [], null, null, $this->censeur), 'n’a pas de source');
        $this->refus(fn () => $this->preparation->validerVolumes([$maths->id], [], 'document_officiel', '', $this->censeur), 'Précisez la référence du document');
        $this->refus(fn () => $this->preparation->validerVolumes([$maths->id], [], 'annee_precedente', null, $this->professeur), 'Votre rôle');
        $this->refus(fn () => $this->preparation->validerVolumes([], [], 'annee_precedente', null, $this->censeur), 'Cochez');

        $this->assertSame(1, $this->preparation->validerVolumes([$maths->id], [], 'document_officiel', 'Arrêté n° 2024-015 du MENA', $this->censeur));
        $maths->refresh();
        $this->assertTrue($maths->volumeValide());
        $this->assertSame(['Document officiel : Arrêté n° 2024-015 du MENA', $this->censeur->id], [$maths->volume_source, $maths->volume_valide_par]);
        $this->assertDatabaseHas('journal_audit', ['sujet_type' => $maths->getMorphClass(), 'sujet_id' => $maths->id, 'action' => 'modification']);

        // Modifié par l'administrateur : à revalider, sans source.
        $this->volume('MATH', '5');
        $maths->refresh();
        $this->assertSame([Programme::VOLUME_A_VALIDER, null, null], [$maths->volume_statut, $maths->volume_source, $maths->volume_valide_par]);

        // La même valeur ne change rien.
        $this->preparation->validerVolumes([$maths->id], [], 'document_etablissement', 'Grille horaire du 02/09/2026', $this->censeur);
        $this->volume('MATH', '5.0');
        $this->assertTrue($maths->fresh()->volumeValide());
    }

    public function test_d_edt_18_le_volume_propre_a_une_classe_se_valide_aussi(): void
    {
        $affectation = Affectation::query()->where('classe_id', $this->sixieme1->id)->where('matiere_id', $this->maths->id)->firstOrFail();
        $affectation->update(['volume_horaire' => '3']);
        $this->assertSame(Affectation::VOLUME_A_VALIDER, $affectation->fresh()->volume_statut);
        $this->preparation->validerVolumes([], [$affectation->id], 'document_etablissement', 'Note du proviseur', $this->censeur);
        $this->assertTrue($affectation->fresh()->volumeValide());
    }

    public function test_d_edt_18_la_reprise_d_annee_et_la_copie_de_colonne_donnent_la_source(): void
    {
        $maths = $this->volume('MATH', '4');
        $this->preparation->validerVolumes([$maths->id], [], 'document_officiel', 'Arrêté 2024', $this->censeur);
        $this->preparation->reglerMatiere($this->annee, $this->maths->id, ['decoupage' => 'deux_possibles', 'type_salle' => 'salle_de_classe'], $this->censeur);
        $this->preparation->reglerRythme($this->sixieme1, 'matin', $this->censeur);

        $cinquieme = Niveau::query()->where('code', '5e')->firstOrFail();
        $sixieme = Niveau::query()->where('code', '6e')->firstOrFail();
        app(Programmes::class)->copierColonne($this->annee, $sixieme, null, $cinquieme, null);
        $copie = Programme::query()->where('niveau_id', $cinquieme->id)->where('matiere_id', $this->maths->id)->firstOrFail();
        $this->assertSame(['Document officiel : Arrêté 2024', Programme::VOLUME_A_VALIDER, 'deux_possibles'], [$copie->volume_source, $copie->volume_statut, $copie->decoupage]);

        $suivante = $this->creerAnnee('2027-2028', false);
        app(RepriseStructure::class)->reprendre($this->annee, $suivante);
        $repris = Programme::query()->where('annee_scolaire_id', $suivante->id)->where('niveau_id', $sixieme->id)->where('matiere_id', $this->maths->id)->firstOrFail();
        $this->assertSame(['Année précédente (2026-2027)', Programme::VOLUME_A_VALIDER, 'deux_possibles'], [$repris->volume_source, $repris->volume_statut, $repris->decoupage]);
        $this->assertSame(RythmeClasse::Matin, Classe::query()->where('annee_scolaire_id', $suivante->id)->where('nom', $this->sixieme1->nom)->firstOrFail()->rythme);
    }

    // ── Réglages du censeur (P2) ───────────────────────────────

    public function test_p2_reglages_des_salles_et_des_matieres(): void
    {
        $terrain = Salle::query()->create(['nom' => 'Terrain', 'capacite' => 200, 'type' => 'Plein air']);
        $this->assertSame('salle_de_classe', $terrain->typeSalle()->value);
        $this->preparation->reglerSalle($terrain, 'terrain_eps', 3, $this->censeur);
        $this->assertSame(['terrain_eps', 3], [$terrain->fresh()->type, $terrain->fresh()->classes_simultanees]);
        $this->refus(fn () => $this->preparation->reglerSalle($terrain, 'piscine', 1, $this->censeur), 'type de salle');
        $this->refus(fn () => $this->preparation->reglerSalle($terrain, null, 0, $this->censeur), 'de 1 à 10');
        $this->refus(fn () => $this->preparation->reglerSalle($terrain, null, 2, $this->professeur), 'Votre rôle');
        $this->refus(fn () => $this->preparation->reglerRythme($this->sixieme1, 'nuit', $this->censeur), 'Choisissez le rythme');

        $this->assertSame(1, $this->preparation->reglerMatiere($this->annee, $this->maths->id, ['decoupage' => '2+2+1', 'heures_max_jour' => '3', 'moment_prefere' => 'matin'], $this->censeur));
        $ligne = Programme::query()->where('matiere_id', $this->maths->id)->firstOrFail();
        $this->assertSame(['2+2+1', 3, 'matin', null], [$ligne->decoupage, $ligne->heures_max_jour, $ligne->moment_prefere, $ligne->type_salle]);
        $this->assertSame('Séances de 2 h + 2 h + 1 h', Preparation::libelleDecoupage($ligne->decoupage));
        $this->refus(fn () => $this->preparation->reglerMatiere($this->annee, $this->maths->id, ['decoupage' => '2+7'], $this->censeur), 'Découpage précis');
        $this->refus(fn () => $this->preparation->reglerMatiere($this->annee, $this->maths->id, ['heures_max_jour' => '6'], $this->censeur), 'de 1 à 4');
    }

    public function test_d_edt_13_indisponibilite_avertit_au_placement_sans_l_empecher(): void
    {
        $donnees = ['personnel_id' => $this->kouassi->id, 'jour' => 2, 'heure_debut' => '07:00', 'heure_fin' => '10:15', 'niveau' => 'impossible', 'motif' => 'Cours au lycée voisin'];
        $indispo = $this->preparation->enregistrerIndisponibilite($donnees, $this->censeur);
        $this->refus(fn () => $this->preparation->enregistrerIndisponibilite(['heure_debut' => '09:00', 'heure_fin' => '11:00'] + $donnees, $this->censeur), 'a déjà une indisponibilité');
        $this->refus(fn () => $this->preparation->enregistrerIndisponibilite(['jour' => 6] + $donnees, $this->censeur), 'du lundi au vendredi');
        $this->refus(fn () => $this->preparation->enregistrerIndisponibilite($donnees, $this->professeur), 'Votre rôle');

        $cours = ['classe_id' => $this->sixieme1->id, 'matiere_id' => $this->maths->id, 'jour' => 2, 'creneau_id' => $this->creneaux[1]->id];
        $this->assertSame([$this->kouassi->nomComplet().' est indisponible (impossible) le mardi de 07 h 00 à 10 h 15 : Cours au lycée voisin.'], $this->service->avertissements($this->emploi, $cours));
        // Placement à la main : un avertissement, pas un refus.
        $this->service->placer($this->emploi, $cours, $this->censeur);
        $this->assertSame([], $this->service->avertissements($this->emploi, ['jour' => 2, 'creneau_id' => $this->creneaux[5]->id] + $cours));

        $this->connecter($this->censeur, $this->entite);
        Livewire::test(Grille::class)->call('case', 2, $this->creneaux[2]->id)->set('cours.matiere_id', $this->maths->id)
            ->assertSee('À vérifier (le cours peut tout de même être placé)')->assertSee('est indisponible (impossible)');

        $this->preparation->supprimerIndisponibilite($indispo, $this->censeur);
        $this->assertSame(0, IndisponibilitePersonnel::query()->count());
        $this->assertDatabaseHas('journal_audit', ['sujet_type' => $indispo->getMorphClass(), 'sujet_id' => $indispo->id, 'action' => 'suppression']);
    }

    // ── Trajets (D-EDT-16) ─────────────────────────────────────

    public function test_d_edt_16_les_trajets_sont_saisis_par_le_super_administrateur_seul(): void
    {
        $lycee = $this->creerEntite(['nom' => 'Lycée Les Flamboyants', 'code' => 'LYC']);
        $super = $this->creerUtilisateur($this->entite, 'administrateur', ['telephone' => '+2250100000001']);
        $this->artisan('talensys:super-administrateur', ['identifiant' => '0100000001'])->assertSuccessful();
        $admin = $this->creerUtilisateur($this->entite, 'administrateur', ['telephone' => '+2250100000002']);
        $trajets = app(Trajets::class);

        $this->refus(fn () => $trajets->enregistrer($this->entite->id, $lycee->id, 45, $admin), 'super administrateur');
        $this->refus(fn () => $trajets->enregistrer($this->entite->id, $lycee->id, 45, $this->censeur), 'super administrateur');
        $this->refus(fn () => $trajets->enregistrer($this->entite->id, $this->entite->id, 45, $super->fresh()), 'deux campus différents');
        $this->refus(fn () => $trajets->enregistrer($this->entite->id, $lycee->id, '-3', $super->fresh()), 'de 0 à 600');
        $trajets->enregistrer($lycee->id, $this->entite->id, '45', $super->fresh());
        $this->assertSame(45, $trajets->minutes($this->entite->id, $lycee->id));
        $this->assertSame(45, $trajets->minutes($lycee->id, $this->entite->id));
        $trajets->enregistrer($this->entite->id, $lycee->id, 0, $super->fresh());
        $this->assertSame(0, $trajets->minutes($lycee->id, $this->entite->id));
        $trajets->enregistrer($this->entite->id, $lycee->id, '', $super->fresh());
        $this->assertNull($trajets->minutes($lycee->id, $this->entite->id));

        // La page « Tous les campus » du super administrateur (déplacée de Paramètres le 15/12/2026).
        $this->connecter($super->fresh(), $this->entite);
        Livewire::test(Campus::class)->assertSee('Temps de trajet entre campus')
            ->set('trajets.'.min($this->entite->id, $lycee->id).'-'.max($this->entite->id, $lycee->id), '30')
            ->call('enregistrerTrajets')->assertDispatched('notifier', message: 'Temps de trajet enregistrés.');
        $this->assertSame(30, TrajetCampus::query()->sole()->minutes);
        Livewire::test(Etablissement::class)->assertDontSee('Temps de trajet entre campus')->assertSee('« Tous les campus »');
        $this->connecter($admin, $this->entite);
        Livewire::test(Campus::class)->assertForbidden();
        Livewire::test(Etablissement::class)->assertDontSee('Temps de trajet entre campus')->assertDontSee('« Tous les campus »');
    }

    // ── Liste d'état et diagnostic (CA-EDT-11) ─────────────────

    public function test_ca_edt_11_la_liste_d_etat_dit_ce_qui_manque(): void
    {
        $etat = $this->etat();
        $this->assertTrue($this->contient($etat, 'bloquant · Volumes horaires · 3 volume(s) absent(s)', 'Mathématiques en 6e 1'));
        $this->assertTrue($this->contient($etat, 'avertissement · Classes et séries', 'Classe sans élève : 6e 2'));
        $this->assertTrue($this->contient($etat, 'avertissement · Options', 'Espagnol en 6e 2'));
        $this->assertTrue($this->contient($etat, 'pret · Créneaux', 'avec la pause de midi'));
        $this->assertTrue($this->contient($etat, 'avertissement · Salles', 'sans salle habituelle'));

        $maths = $this->volume('MATH', '4');
        $espagnol = $this->volume('ESP', '2');
        $this->assertTrue($this->contient($this->etat(), 'bloquant · Volumes horaires', 'à valider'));
        $this->preparation->validerVolumes([$maths->id, $espagnol->id], [], 'document_etablissement', 'Grille 2026', $this->censeur);
        $etat = $this->etat();
        $this->assertFalse($this->contient($etat, 'bloquant · Volumes horaires', ''));
        $this->assertTrue($this->contient($etat, 'pret · Affectations', 'Chaque matière a son enseignant'));

        // Salle exigée absente du campus.
        $this->preparation->reglerMatiere($this->annee, $this->maths->id, ['type_salle' => 'labo_pc'], $this->censeur);
        $this->assertTrue($this->contient($this->etat(), 'bloquant · Salles', 'Laboratoire de physique-chimie'));

        // Rythme impossible : aucun créneau d'après-midi.
        foreach (array_slice($this->creneaux, 5) as $creneau) {
            $this->service->supprimerCreneau($creneau, $this->censeur);
        }
        $this->preparation->reglerRythme($this->sixieme2, 'apres_midi', $this->censeur);
        $resultat = app(Diagnostic::class)->analyser($this->entite->id);
        $this->assertTrue($this->contient(array_map(fn ($l) => $l['etat'].' · '.$l['controle'].' · '.$l['message'], $resultat['lignes']), 'bloquant · Rythme des classes', '6e 2'));
        $this->assertContains('aucun créneau pour son rythme', $resultat['classes_bloquees'][$this->sixieme2->id]);
        $this->assertTrue($resultat['bloquant']);
    }

    public function test_ca_edt_11_le_diagnostic_trouve_les_impossibilites_en_moins_de_5_secondes(): void
    {
        $maths = $this->volume('MATH', '40');
        $espagnol = $this->volume('ESP', '2');
        $this->preparation->validerVolumes([$maths->id, $espagnol->id], [], 'document_etablissement', 'Essai', $this->censeur);
        $resultat = app(Diagnostic::class)->analyser($this->entite->id);
        $lignes = array_map(fn ($l) => $l['etat'].' · '.$l['message'], $resultat['lignes']);
        $this->assertTrue($this->contient($lignes, 'bloquant', '6e 1 : 42 h de cours pour 37 créneaux ouverts'));
        $this->assertTrue($this->contient($lignes, 'bloquant', $this->kouassi->nomComplet().' : 42 h de cours pour 37 créneaux où il est libre'));
        $this->assertLessThan(5000, $resultat['duree_ms']);

        // Bloc de 2 h obligatoire sans plage commune : l'enseignante n'est libre qu'à la première heure.
        $this->volume('MATH', '4');
        $this->preparation->validerVolumes([$maths->id], [], 'document_etablissement', 'Essai', $this->censeur);
        $this->preparation->reglerMatiere($this->annee, $this->maths->id, ['decoupage' => 'deux_obligatoires'], $this->censeur);
        foreach ([1, 2, 3, 4, 5] as $jour) {
            $this->preparation->enregistrerIndisponibilite(['personnel_id' => $this->kouassi->id, 'jour' => $jour, 'heure_debut' => '08:25', 'heure_fin' => '18:00', 'niveau' => 'impossible'], $this->censeur);
        }
        $lignes = array_map(fn ($l) => $l['etat'].' · '.$l['message'], app(Diagnostic::class)->analyser($this->entite->id)['lignes']);
        $this->assertTrue($this->contient($lignes, 'bloquant', 'Mathématiques en 6e 1 : aucune plage de 2 h consécutives'));
        $this->assertFalse($this->contient($lignes, 'bloquant', 'Mathématiques en 6e 2 : aucune plage'));

        // Volume impair : l'obligation ne s'applique pas, le diagnostic le dit.
        $this->volume('MATH', '3');
        $this->preparation->validerVolumes([$maths->id], [], 'document_etablissement', 'Essai', $this->censeur);
        $lignes = array_map(fn ($l) => $l['etat'].' · '.$l['message'], app(Diagnostic::class)->analyser($this->entite->id)['lignes']);
        $this->assertTrue($this->contient($lignes, 'avertissement', 'volume impair, l’obligation des séances de 2 h ne s’applique pas'));
    }

    public function test_ca_edt_11_enseignant_partage_sans_trajet_et_cours_publies_ailleurs(): void
    {
        $lycee = $this->creerEntite(['nom' => 'Lycée Les Flamboyants', 'code' => 'LYC']);
        app(EntiteCourante::class)->pour($lycee->id, function () {
            $classe = Classe::query()->create(['annee_scolaire_id' => $this->annee->id, 'niveau_id' => $this->sixieme1->niveau_id, 'nom' => '6e A', 'capacite' => 50]);
            Affectation::query()->create(['annee_scolaire_id' => $this->annee->id, 'classe_id' => $classe->id, 'matiere_id' => $this->maths->id,
                'personnel_id' => $this->bamba->id, 'date_debut' => '2026-09-07']);
        });
        $maths = $this->volume('MATH', '4');
        $this->preparation->validerVolumes([$maths->id], [], 'document_etablissement', 'Essai', $this->censeur);
        $etat = $this->etat();
        $this->assertTrue($this->contient($etat, 'bloquant · Autres campus', 'Lycée Les Flamboyants : le temps de trajet n’est pas saisi'));
        $this->assertTrue($this->contient($etat, 'avertissement · Autres campus', 'Aucun emploi du temps publié sur Lycée Les Flamboyants'));

        TrajetCampus::query()->create(['entite_a_id' => min($this->entite->id, $lycee->id), 'entite_b_id' => max($this->entite->id, $lycee->id), 'minutes' => 45]);
        $this->assertFalse($this->contient($this->etat(), 'bloquant · Autres campus', ''));
    }

    public function test_ca_edt_11_les_cours_de_la_version_en_vigueur_sur_un_moment_ferme(): void
    {
        $this->placer($this->sixieme2->id, $this->maths->id, 1, 6);
        $this->service->publier($this->emploi, $this->censeur);
        $this->assertTrue($this->contient($this->etat(), 'pret · Mercredi, samedi et rythme', ''));
        $this->preparation->reglerRythme($this->sixieme2, 'matin', $this->censeur);
        $this->assertTrue($this->contient($this->etat(), 'bloquant · Mercredi, samedi et rythme', '6e 2 · Maths (lundi 15 h 25 – 16 h 20)'));
    }

    // ── Écrans et droits (CA-EDT-21) ───────────────────────────

    public function test_ca_edt_21_l_onglet_est_reserve_a_qui_gere_les_emplois_du_temps(): void
    {
        $this->connecter($this->censeur, $this->entite);
        Livewire::test(Grille::class)->assertSee('Génération automatique')->set('vue', 'generation')->assertSeeLivewire(EcranPreparation::class);
        Livewire::test(EcranPreparation::class)->assertSee('État de préparation')->assertSee('Volumes horaires')
            ->set('section', 'volumes')->assertSee('Rien à valider')
            ->set('section', 'salles')->assertSee('Aucune salle')
            ->set('section', 'classes')->assertSee('6e 1')
            ->call('reglerRythme', $this->sixieme1->id, 'apres_midi')->assertDispatched('notifier')
            ->set('section', 'indisponibilites')->call('editerIndisponibilite')
            ->set('indisponibilite.personnel_id', $this->kouassi->id)->set('indisponibilite.heure_debut', '14:30')->set('indisponibilite.heure_fin', '17:15')
            ->call('enregistrerIndisponibilite')->assertHasNoErrors()->assertSet('panneau', null)
            ->set('section', 'matieres')->call('editerMatiere', $this->maths->id)->set('regles.decoupage', 'precis')->set('regles.precis', '')
            ->call('enregistrerMatiere')->assertHasErrors('matiere');
        $this->assertSame(RythmeClasse::ApresMidi, $this->sixieme1->fresh()->rythme);
        $this->assertSame(1, IndisponibilitePersonnel::query()->count());

        $this->connecter($this->professeur, $this->entite);
        Livewire::test(EcranPreparation::class)->assertForbidden();
        Livewire::test(Grille::class)->set('vue', 'generation')->assertSet('vue', 'enseignant')->assertDontSee('Génération automatique');
    }

    /**
     * « Corriger » des créneaux : la préparation est dans Calcul, lui-même dans la grille. Le bouton
     * prévient la grille par un événement ; `$parent.$set('vue', …)` visait Calcul, qui n'a pas de
     * `vue` (PublicPropertyNotFoundException du 22/12/2026).
     */
    public function test_corriger_les_creneaux_depuis_la_preparation_ouvre_l_onglet_creneaux(): void
    {
        $this->connecter($this->censeur, $this->entite);
        Creneau::query()->delete();
        Livewire::test(EcranPreparation::class)->assertSee('Aucun créneau horaire')
            ->assertSeeHtml("wire:click=\"\$dispatch('afficher-vue', { vue: 'creneaux' })\"")->assertDontSeeHtml('$parent');
        Livewire::test(Grille::class)->set('vue', 'generation')
            ->dispatch('afficher-vue', vue: 'creneaux')->assertSet('vue', 'creneaux')
            ->dispatch('afficher-vue', vue: 'inconnue')->assertSet('vue', 'creneaux');

        $this->connecter($this->professeur, $this->entite);
        Livewire::test(Grille::class)->dispatch('afficher-vue', vue: 'creneaux')->assertSet('vue', 'enseignant');
    }

    public function test_ca_edt_21_une_action_de_preparation_par_la_vraie_requete(): void
    {
        $this->reponse($this->censeur, 'reglerRythme', [$this->sixieme2->id, 'matin'])->assertOk();
        $this->assertSame(RythmeClasse::Matin, $this->sixieme2->fresh()->rythme);

        $this->reponse($this->censeur, 'validerVolumes', [])->assertOk();
    }

    /**
     * Comme dans le navigateur : la page, puis le clic sur l'onglet (requête Livewire), puis
     * l'action du composant de préparation (seconde requête), chacune par /livewire/update.
     *
     * @param  list<mixed>  $parametres
     */
    private function reponse(User $utilisateur, string $methode, array $parametres): TestResponse
    {
        $this->actingAs($utilisateur)->withSession(['entite_id' => $this->entite->id]);
        $page = $this->get(route('emplois-du-temps'))->assertOk();
        $grille = $this->snapshot($page->getContent(), 'emplois-du-temps.grille');
        $this->assertNotNull($grille, 'Grille introuvable.');
        $onglet = $this->requete($utilisateur, ['snapshot' => $grille, 'updates' => ['vue' => 'generation'], 'calls' => []])->assertOk();
        $preparation = $this->snapshot((string) $onglet->json('components.0.effects.html'), 'emplois-du-temps.preparation');
        $this->assertNotNull($preparation, 'Onglet de préparation introuvable.');

        return $this->requete($utilisateur, ['snapshot' => $preparation, 'updates' => [], 'calls' => [['path' => '', 'method' => $methode, 'params' => $parametres]]]);
    }

    private function snapshot(string $html, string $composant): ?string
    {
        return collect(preg_match_all('/wire:snapshot="([^"]+)"/', $html, $trouves) ? $trouves[1] : [])
            ->map(fn (string $brut) => html_entity_decode($brut, ENT_QUOTES))
            ->first(fn (string $json) => (json_decode($json, true)['memo']['name'] ?? null) === $composant);
    }

    /** @param  array<string, mixed>  $composant */
    private function requete(User $utilisateur, array $composant): TestResponse
    {
        // Nouvelle requête, comme sur un vrai serveur : rien n'est gardé en mémoire de la précédente.
        // Sur un serveur, chaque requête repart de zéro : Livewire rejoue alors les middlewares de la page.
        Livewire::flushState();
        $this->app->forgetScopedInstances();
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        $this->actingAs(User::query()->findOrFail($utilisateur->id))->withSession(['entite_id' => $this->entite->id]);

        return $this->withHeader('X-Livewire', 'true')->postJson(app(HandleRequests::class)->getUpdateUri(), ['components' => [$composant]]);
    }
}
