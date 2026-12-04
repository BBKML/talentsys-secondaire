<?php

namespace Tests\Feature\Socle;

use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Socle\Services\Sequences;
use Illuminate\Support\Facades\DB;
use Tests\FeatureTestCase;

class SequencesEtAuditTest extends FeatureTestCase
{
    public function test_sequences_independantes_par_cle_entite_et_portee(): void
    {
        $sequences = app(Sequences::class);
        $college = $this->creerEntite();
        $lycee = $this->creerEntite();

        $this->assertSame(1, $sequences->suivant('recu', $college->id, '2026-2027'));
        $this->assertSame(2, $sequences->suivant('recu', $college->id, '2026-2027'));
        $this->assertSame(1, $sequences->suivant('recu', $lycee->id, '2026-2027'), 'chaque entité a sa propre numérotation');
        $this->assertSame(1, $sequences->suivant('recu', $college->id, '2027-2028'), 'nouvelle année, nouvelle série');
        $this->assertSame(1, $sequences->suivant('matricule'), 'séquence de groupe (sans entité)');
        $this->assertSame(2, $sequences->suivant('matricule'));
    }

    public function test_journal_avant_apres_avec_auteur_sans_mot_de_passe(): void
    {
        $entite = $this->creerEntite(['nom' => 'Lycée Ancien Nom']);
        $admin = $this->creerUtilisateur($entite, 'administrateur');
        $this->actingAs($admin);

        $entite->update(['nom' => 'Lycée Nouveau Nom']);

        $entree = DB::table('journal_audit')->where('sujet_type', 'entite')->where('action', 'modification')->latest('id')->first();
        $this->assertSame($admin->id, (int) $entree->user_id);
        $this->assertSame(['nom' => 'Lycée Ancien Nom'], json_decode($entree->avant, true));
        $this->assertSame(['nom' => 'Lycée Nouveau Nom'], json_decode($entree->apres, true));

        app(Comptes::class)->changerMotDePasse($admin, 'NouveauSecret42');
        $journalCompte = DB::table('journal_audit')->where('sujet_type', 'utilisateur')->where('sujet_id', $admin->id)->get();
        foreach ($journalCompte as $ligne) {
            $this->assertStringNotContainsString('password', (string) $ligne->apres);
            $this->assertStringNotContainsString('NouveauSecret42', (string) $ligne->apres);
        }
        $this->assertTrue($journalCompte->contains('action', 'changement_mdp'));
    }
}
