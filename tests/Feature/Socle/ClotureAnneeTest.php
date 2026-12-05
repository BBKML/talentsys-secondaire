<?php

namespace Tests\Feature\Socle;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Evaluations\Enums\StatutConseil;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Finances\Modeles\ModePaiement;
use App\Domaine\Finances\Services\ComptesEleves;
use App\Domaine\Finances\Services\Encaissements;
use App\Domaine\Finances\Services\SessionsCaisse;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Enums\EtatAnnee;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Periode;
use App\Domaine\Socle\Modeles\RapportCloture;
use App\Domaine\Socle\Services\AnneesScolaires;
use App\Domaine\Socle\Services\ClotureAnnee;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Livewire\Parametres\Cloture;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * SOC-16 (v1.1), P-ADM-2 : clôture de l'année. Contrôles bloquants et avertissements
 * (RG-SOC-06), un rapport de fin d'année par établissement (décision du client du 04/12/2026),
 * année en lecture seule, nouvelle version du rapport après réouverture.
 */
class ClotureAnneeTest extends EvaluationsTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stockageIsole();
        $this->admin = $this->creerUtilisateur($this->entite, 'administrateur', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
    }

    private function cloture(): ClotureAnnee
    {
        return app(ClotureAnnee::class);
    }

    /** Conseil du dernier trimestre validé (par défaut pour la 6e 1, seule classe à avoir des élèves). */
    private function validerDernierConseil(?Classe $classe = null): ConseilClasse
    {
        $derniere = Periode::query()->where('annee_scolaire_id', $this->annee->id)->orderByDesc('ordre')->firstOrFail();

        return app(EntiteCourante::class)->pour($this->entite->id, fn () => ConseilClasse::query()->create([
            'entite_id' => $this->entite->id, 'periode_id' => $derniere->id, 'classe_id' => ($classe ?? $this->sixieme1)->id,
            'avec_decisions_annuelles' => true, 'statut' => StatutConseil::Valide, 'valide_le' => now(), 'valide_par' => $this->censeur->id,
        ]));
    }

    /** @return list<string> */
    private function codes(string $niveau): array
    {
        return collect($this->cloture()->controles($this->annee->refresh()))->where('niveau', $niveau)->pluck('code')->values()->all();
    }

    /** RG-SOC-06, CA-SOC-06 */
    public function test_rg_soc_06_conseil_non_valide_caisse_ouverte_et_demande_en_attente_bloquent_la_cloture(): void
    {
        $this->assertSame(['conseils'], $this->codes(ClotureAnnee::BLOQUANT), 'Le conseil du dernier trimestre de la 6e 1 manque ; la 6e 2, vide, ne compte pas.');

        $this->validerDernierConseil();
        $caissier = $this->creerUtilisateur($this->entite, 'caissier', ['doit_changer_mdp' => false]);
        $this->connecter($caissier, $this->entite);
        $session = app(SessionsCaisse::class)->ouvrir($caissier, 0);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $this->assertSame(['caisse'], $this->codes(ClotureAnnee::BLOQUANT));

        try {
            $this->cloture()->cloturer($this->annee->refresh(), $this->admin);
            $this->fail('Une caisse ouverte doit bloquer la clôture.');
        } catch (RegleMetierException $erreur) {
            // CA-SOC-06 : le message nomme le caissier et la session.
            $this->assertStringContainsString('session n° '.$session->id, $erreur->getMessage());
            $this->assertStringContainsString($caissier->nomComplet(), $erreur->getMessage());
        }
        $this->assertSame(EtatAnnee::Active, $this->annee->refresh()->etat);
        $this->assertSame(0, app(EntiteCourante::class)->sansCloisonnement(fn () => RapportCloture::query()->count()));

        $this->connecter($caissier, $this->entite);
        app(SessionsCaisse::class)->cloturer($session, $caissier, 0, null);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $this->assertSame([], $this->codes(ClotureAnnee::BLOQUANT));
    }

    public function test_soc_16_un_rapport_par_etablissement_avec_les_avertissements_et_l_annee_en_lecture_seule(): void
    {
        $this->validerDernierConseil();
        $autre = $this->creerEntite();
        // Aucune classe ouverte dans le second établissement : rien ne le bloque, il a quand même son rapport.

        $rapports = $this->cloture()->cloturer($this->annee->refresh(), $this->admin, 'Fin d’année');

        $this->assertCount(2, $rapports);
        $this->assertSame([$this->entite->id, $autre->id], collect($rapports)->pluck('entite_id')->all());
        $this->assertSame(EtatAnnee::Cloturee, $this->annee->refresh()->etat);
        $this->assertDatabaseHas('journal_audit', ['sujet_type' => 'annee_scolaire', 'sujet_id' => $this->annee->id, 'action' => 'cloture', 'motif' => 'Fin d’année']);

        $notre = $rapports[0];
        $this->assertSame(1, $notre->version);
        $this->assertSame(3, $notre->donnees['effectif']);
        $this->assertSame(1, $notre->donnees['garcons']);
        $this->assertSame('6e 1', $notre->donnees['classes'][0]['classe']);
        $this->assertTrue(Storage::disk('local')->exists($notre->pdf_chemin));
        $this->assertStringStartsWith('%PDF', $this->cloture()->contenuPdf($notre));

        // Lecture seule : les périodes ne bougent plus.
        $this->expectException(RegleMetierException::class);
        app(EntiteCourante::class)->pour($this->entite->id, fn () => Periode::query()->where('annee_scolaire_id', $this->annee->id)->firstOrFail()->update(['poids' => 3]));
    }

    public function test_rg_soc_06_un_avertissement_laisse_cloturer_mais_figure_dans_le_rapport(): void
    {
        $this->validerDernierConseil();
        // La terminale est un niveau d'examen (BAC) : un candidat sans résultat saisi est un avertissement.
        $this->inscrire(['identite' => ['nom' => 'Ehui', 'prenoms' => 'Paul', 'sexe' => 'M', 'date_naissance' => '2008-05-05']], $this->terminaleD);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $this->validerDernierConseil($this->terminaleD);

        $this->assertSame([], $this->codes(ClotureAnnee::BLOQUANT));
        $this->assertSame(['examens'], $this->codes(ClotureAnnee::AVERTISSEMENT));

        $rapport = $this->cloture()->cloturer($this->annee->refresh(), $this->admin)[0];
        $this->assertSame('examens', $rapport->controles[0]['code']);
        $this->assertStringContainsString('sans résultat', $rapport->controles[0]['message']);
    }

    public function test_soc_16_reouverture_puis_nouvelle_cloture_donne_la_version_2_sans_toucher_la_premiere(): void
    {
        $this->validerDernierConseil();
        $premier = $this->cloture()->cloturer($this->annee->refresh(), $this->admin)[0];
        $empreinte = $premier->empreinte_sha256;

        $this->actingAs($this->admin);
        app(AnneesScolaires::class)->rouvrir($this->annee->refresh(), 'Correction d’une moyenne du 3e trimestre');
        $second = $this->cloture()->cloturer($this->annee->refresh(), $this->admin)[0];

        $this->assertSame(2, $second->version);
        $this->assertNotSame($premier->pdf_chemin, $second->pdf_chemin);
        $this->assertSame($empreinte, $premier->fresh()->empreinte_sha256);
        $this->assertSame($premier->id, $this->cloture()->rapports($this->annee)->last()->id, 'Dernière version d’abord.');
        $this->assertStringStartsWith('%PDF', $this->cloture()->contenuPdf($premier->fresh()));

        // Fichier altéré : refusé.
        Storage::disk('local')->put($premier->pdf_chemin, 'falsifié');
        $this->expectException(RegleMetierException::class);
        $this->cloture()->contenuPdf($premier->fresh());
    }

    public function test_p_adm_2_l_ecran_montre_les_controles_cloture_et_propose_le_rapport(): void
    {
        $this->connecter($this->admin, $this->entite);
        $this->get(route('parametres.cloture', $this->annee))->assertOk()->assertSee('Clôturer l’année '.$this->annee->libelle);

        Livewire::test(Cloture::class, ['annee' => $this->annee])
            ->assertSee('Bloquant')->assertSee('non validé')->assertSee('1 contrôle(s) bloquant(s)')
            ->call('cloturer')->assertHasErrors('cloture');

        $this->validerDernierConseil();
        Livewire::test(Cloture::class, ['annee' => $this->annee->refresh()])
            ->assertSee('Tous les contrôles sont passés')->assertSee('Aperçu du rapport')->assertSee('6e 1')
            ->set('motif', 'Fin d’année')->call('cloturer')->assertHasNoErrors()
            ->assertSee('Année clôturée')->assertSee('Télécharger le PDF');
        $this->assertSame(EtatAnnee::Cloturee, $this->annee->refresh()->etat);

        $rapport = app(EntiteCourante::class)->sansCloisonnement(fn () => RapportCloture::query()->firstOrFail());
        $this->get(route('parametres.rapport-cloture', $rapport))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // Le directeur n'accède pas à la clôture.
        $this->connecter($this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]), $this->entite);
        $this->get(route('parametres.cloture', $this->annee))->assertForbidden();
    }

    public function test_rg_fin_15_le_reste_du_devient_un_arriere_encaissable_apres_la_cloture(): void
    {
        $this->validerDernierConseil();
        $rapport = $this->cloture()->cloturer($this->annee->refresh(), $this->admin)[0];
        $situation = fn () => app(EntiteCourante::class)->pour($this->entite->id, fn () => app(ComptesEleves::class)->situation($this->eleves[0]->fresh()));
        $reste = $situation()['reste'];
        $this->assertGreaterThan(0, $reste);
        $this->assertSame($rapport->donnees['arrieres'], $rapport->donnees['attendu'] - $rapport->donnees['encaisse']);

        // L'année est close, mais la caisse encaisse encore l'arriéré.
        $caissier = $this->creerUtilisateur($this->entite, 'caissier', ['doit_changer_mdp' => false]);
        $this->connecter($caissier, $this->entite);
        app(SessionsCaisse::class)->ouvrir($caissier, 0);
        app(Encaissements::class)->encaisser($this->eleves[0]->fresh(), ModePaiement::query()->where('code', 'ESP')->firstOrFail(), 1000, (string) Str::uuid(), $caissier);

        $this->assertSame($reste - 1000, $situation()['reste']);
    }
}
