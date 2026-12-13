<?php

namespace Tests\Feature\Eleves;

use App\Domaine\Communication\Modeles\MessageSortant;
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

    public function test_l_anonymisation_efface_le_texte_des_messages_de_la_famille_et_garde_les_pieces(): void
    {
        app(Parametres::class)->definir('donnees.anonymisation_annees', 10);
        $ancien = $this->inscrire(['identite' => ['nom' => 'Bamba', 'prenoms' => 'Ali', 'date_naissance' => '2002-06-15'],
            'responsables' => [['telephone' => '0709000001', 'email' => 'bamba@example.test', 'nom' => 'Bamba', 'prenoms' => 'Issa']]])->eleve;
        // Awa est partie aussi, mais son parent a encore un enfant scolarisé : il reste identifiable.
        $awa = $this->inscrire(['identite' => ['nom' => 'Koné', 'prenoms' => 'Awa', 'date_naissance' => '2003-02-02'], 'responsables' => [['telephone' => '0709000002', 'nom' => 'Koné', 'prenoms' => 'Moussa']]])->eleve;
        $this->inscrire(['identite' => ['nom' => 'Koné', 'prenoms' => 'Ibrahim'], 'responsables' => [['telephone' => '0709000002', 'nom' => 'Koné', 'prenoms' => 'Moussa']]]);
        $vieille = $this->ancienneAnnee($ancien);
        DB::table('inscriptions')->where('eleve_id', $awa->id)->update(['annee_scolaire_id' => $vieille->id]);
        $tuteur = $ancien->tuteurs()->firstOrFail();
        // Une autre famille partage le numéro de M. Bamba (S2-11) : ce numéro reste le sien.
        Tuteur::query()->create(['nom' => 'Bamba', 'prenoms' => 'Fatou', 'telephone' => '+2250709000001']);

        $message = fn (string $canal, string $destinataire, string $contenu, string $statut, array $plus = []) => MessageSortant::query()->create($plus + [
            'entite_id' => $this->entite->id, 'canal' => $canal, 'destinataire' => $destinataire, 'sujet' => 'Message de l’établissement',
            'contenu' => $contenu, 'statut' => $statut, 'tentatives' => 1, 'envoye_le' => $statut === MessageSortant::ENVOYE ? now() : null,
        ]);
        $recu = $message('email', 'bamba@example.test', 'Paiement reçu pour Ali BAMBA.', MessageSortant::ENVOYE,
            ['piece_jointe' => 'recus/1/recu-R-0001.pdf', 'piece_jointe_nom' => 'recu-R-0001.pdf', 'sujet' => 'Reçu de paiement : Ali BAMBA']);
        $sms = $message('sms', '+2250709000001', 'Ali BAMBA est absent ce matin.', MessageSortant::ECHEC, ['nb_sms' => 1, 'derniere_erreur' => 'Numéro +2250709000001 injoignable']);
        $courrier = $message(MessageSortant::CANAL_COURRIER, $tuteur->nomComplet(), 'Convocation : Ali BAMBA est convoqué en conseil de discipline.', MessageSortant::A_IMPRIMER);
        $homonyme = $message(MessageSortant::CANAL_COURRIER, $tuteur->nomComplet(), 'Réunion des parents de la 3e 2 samedi.', MessageSortant::IMPRIME);
        $deAwa = $message('sms', '+2250709000002', 'Awa KONÉ est absente ce matin.', MessageSortant::ENVOYE);
        $dIbrahim = $message('sms', '+2250709000002', 'Ibrahim KONÉ est absent ce matin.', MessageSortant::ENVOYE);
        $autreFamille = $message('email', 'autre@example.test', 'Ali BAMBA a rendu son livre.', MessageSortant::ENVOYE);

        $this->artisan('talensys:anonymiser-anciens')->expectsOutputToContain('2 ancien(s) élève(s) anonymisé(s).')->assertSuccessful();

        // Le parent anonymisé : ni texte ni adresse ; la trace (canal, date, statut, SMS) reste.
        $recu->refresh();
        $this->assertSame([DonneesPersonnelles::DESTINATAIRE_EFFACE, null, DonneesPersonnelles::CONTENU_EFFACE, MessageSortant::ENVOYE],
            [$recu->destinataire, $recu->sujet, $recu->contenu, $recu->statut]);
        $this->assertNotNull($recu->envoye_le);
        $this->assertSame('recus/1/recu-R-0001.pdf', $recu->piece_jointe, 'Le reçu joint est une pièce comptable : il reste.');
        $sms->refresh();
        $this->assertSame(['+2250709000001', DonneesPersonnelles::CONTENU_EFFACE, MessageSortant::ABANDONNE, 1],
            [$sms->destinataire, $sms->contenu, $sms->statut, $sms->nb_sms], 'Numéro partagé : il reste, le texte qui nomme Ali part ; le message en attente ne part plus.');
        $courrier->refresh();
        $this->assertSame([DonneesPersonnelles::DESTINATAIRE_EFFACE, MessageSortant::ABANDONNE], [$courrier->destinataire, $courrier->statut]);
        $this->assertSame('Réunion des parents de la 3e 2 samedi.', $homonyme->fresh()->contenu, 'Un courrier au même nom qui ne concerne pas cette famille reste.');

        // Le parent encore identifiable : seul le message qui nomme Awa perd son texte, pas son adresse.
        $this->assertSame(['+2250709000002', DonneesPersonnelles::CONTENU_EFFACE], [$deAwa->fresh()->destinataire, $deAwa->fresh()->contenu]);
        $this->assertSame('Ibrahim KONÉ est absent ce matin.', $dIbrahim->fresh()->contenu);
        $this->assertSame('Ali BAMBA a rendu son livre.', $autreFamille->fresh()->contenu, 'Hors de la famille, rien n’est touché.');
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
