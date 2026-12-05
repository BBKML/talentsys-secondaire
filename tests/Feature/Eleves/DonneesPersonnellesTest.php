<?php

namespace Tests\Feature\Eleves;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Tuteur;
use App\Domaine\Eleves\Services\DonneesPersonnelles;
use App\Domaine\Socle\Enums\EtatAnnee;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Parametres;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Cahier des charges §8, données personnelles (proposition C-3) : export des données d'un élève à la
 * demande de sa famille ; anonymisation des anciens élèves après un délai, désactivée par défaut.
 */
class DonneesPersonnellesTest extends ElevesTestCase
{
    public function test_le_secretariat_exporte_les_donnees_d_un_eleve_et_la_sante_reste_reservee(): void
    {
        $inscription = $this->inscrire(['identite' => ['nom' => 'Yao', 'prenoms' => 'Prisca'], 'responsables' => [['telephone' => '0708090807', 'email' => 'yao@example.test']]]);
        $eleve = $inscription->eleve;
        $directeur = $this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]);
        $enseignant = $this->creerUtilisateur($this->entite, 'enseignant', ['doit_changer_mdp' => false]);
        $this->secretaire->forceFill(['doit_changer_mdp' => false])->save();

        $this->connecter($this->secretaire, $this->entite)->get(route('eleves.donnees-personnelles', $eleve->id))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->connecter($enseignant, $this->entite)->get(route('eleves.donnees-personnelles', $eleve->id))->assertForbidden();

        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $service = app(DonneesPersonnelles::class);
        $dossier = $service->dossier($eleve, $this->secretaire);
        $this->assertFalse($dossier['sante'], 'La santé n’est montrée qu’à la direction et à la vie scolaire.');
        $this->assertSame(['yao@example.test'], $dossier['responsables']->map(fn ($r) => $r->tuteur->email)->all());
        $this->assertCount(1, $dossier['inscriptions']);
        $this->assertTrue($service->dossier($eleve, $directeur)['sante']);
    }

    public function test_l_anonymisation_est_desactivee_par_defaut(): void
    {
        $eleve = $this->inscrire()->eleve;
        $this->ancienneAnnee($eleve);

        $this->artisan('talensys:anonymiser-anciens')->expectsOutputToContain('désactivée')->assertSuccessful();
        $this->assertSame('KOUASSI', $eleve->refresh()->nom);
    }

    public function test_un_ancien_eleve_est_anonymise_apres_le_delai_et_son_parent_s_il_n_a_plus_d_enfant_identifiable(): void
    {
        app(Parametres::class)->definir('donnees.anonymisation_annees', 10);
        // Ancien élève parti en 2015 ; son parent n'a pas d'autre enfant.
        $ancien = $this->inscrire(['identite' => ['nom' => 'Bamba', 'prenoms' => 'Ali', 'date_naissance' => '2002-06-15'], 'responsables' => [['telephone' => '0709000001', 'email' => 'bamba@example.test']]])->eleve;
        // Autre ancien élève, frère d'un élève encore scolarisé : le parent commun reste identifiable.
        $frere = $this->inscrire(['identite' => ['nom' => 'Koné', 'prenoms' => 'Awa', 'date_naissance' => '2003-02-02'], 'responsables' => [['telephone' => '0709000002']]])->eleve;
        $actuel = $this->inscrire(['identite' => ['nom' => 'Koné', 'prenoms' => 'Ibrahim'], 'responsables' => [['telephone' => '0709000002']]])->eleve;
        $vieille = $this->ancienneAnnee($ancien);
        DB::table('inscriptions')->where('eleve_id', $frere->id)->update(['annee_scolaire_id' => $vieille->id]);
        $tuteurAncien = $ancien->tuteurs()->firstOrFail();
        $compteParent = User::factory()->create(['tuteur_id' => $tuteurAncien->id, 'actif' => true]);

        $this->artisan('talensys:anonymiser-anciens')->expectsOutputToContain('2 ancien(s) élève(s) anonymisé(s).')->assertSuccessful();

        $ancien->refresh();
        $this->assertSame(['Ancien élève', $ancien->matricule, '2002-01-01'], [$ancien->nom, $ancien->prenoms, $ancien->date_naissance->toDateString()]);
        $this->assertNotNull($ancien->anonymise_le);
        $this->assertSame(1, Inscription::query()->where('eleve_id', $ancien->id)->count(), 'Les inscriptions (et donc notes et paiements) restent.');

        $tuteurAncien->refresh();
        $this->assertSame(['Responsable', null, 'ANONYME-'.$tuteurAncien->id], [$tuteurAncien->nom, $tuteurAncien->email, $tuteurAncien->telephone]);
        $this->assertFalse((bool) $compteParent->refresh()->actif);

        $this->assertNull(Tuteur::query()->where('telephone', '+2250709000002')->value('anonymise_le'), 'Le parent d’un élève encore scolarisé reste identifiable.');
        $this->assertSame('KONÉ', $actuel->refresh()->nom);
        $this->assertNull($actuel->anonymise_le);

        // Une seconde passe ne refait rien, et l'export n'a plus rien à donner.
        $this->artisan('talensys:anonymiser-anciens')->expectsOutputToContain('0 ancien(s)')->assertSuccessful();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $this->expectException(RegleMetierException::class);
        app(DonneesPersonnelles::class)->dossier(Eleve::query()->findOrFail($ancien->id), $this->secretaire);
    }

    /** Déplace l'inscription de l'élève dans une année 2014-2015 clôturée. */
    private function ancienneAnnee(Eleve $eleve): AnneeScolaire
    {
        $vieille = app(EntiteCourante::class)->sansCloisonnement(fn () => AnneeScolaire::query()->firstOrCreate(['libelle' => '2014-2015'],
            ['date_debut' => '2014-09-15', 'date_fin' => '2015-07-15', 'etat' => EtatAnnee::Cloturee, 'cloturee_le' => '2015-07-20 10:00']));
        DB::table('inscriptions')->where('eleve_id', $eleve->id)->update(['annee_scolaire_id' => $vieille->id]);

        return $vieille;
    }
}
