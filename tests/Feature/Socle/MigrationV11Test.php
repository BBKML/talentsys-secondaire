<?php

namespace Tests\Feature\Socle;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\FeatureTestCase;

/**
 * Migration 000031 (cahier des charges v1.1) : colonnes « SMS » renommées pour l'e-mail (D18),
 * pièce jointe des e-mails (P-CPT-3), mouvement de classe préparé pour le changement de série (ELV-13),
 * clés des paramètres renommées sans perdre la valeur déjà réglée par l'établissement.
 */
class MigrationV11Test extends FeatureTestCase
{
    public function test_les_colonnes_de_la_v1_1_existent(): void
    {
        $this->assertTrue(Schema::hasColumn('eleve_tuteur', 'recoit_emails'));
        $this->assertFalse(Schema::hasColumn('eleve_tuteur', 'recoit_sms'));
        $this->assertTrue(Schema::hasColumns('annonces', ['par_email', 'emails_envoyes']));
        $this->assertFalse(Schema::hasColumn('annonces', 'par_sms'));
        $this->assertTrue(Schema::hasColumns('messages_sortants', ['piece_jointe', 'piece_jointe_nom']));
        $this->assertTrue(Schema::hasColumns('mouvements_classe', ['type', 'statut', 'demande_validation_id']));
    }

    public function test_les_parametres_regles_avant_la_v1_1_gardent_leur_valeur(): void
    {
        $migration = require database_path('migrations/2026_12_13_000031_passage_des_messages_a_l_email.php');
        $entite = $this->creerEntite();
        // État d'avant la v1.1, simulé : anciennes clés et modèle personnalisé « sms ».
        DB::table('parametres')->insert([
            ['entite_id' => $entite->id, 'cle' => 'finances.sms_confirmation', 'valeur' => 'true', 'created_at' => now(), 'updated_at' => now()],
            ['entite_id' => $entite->id, 'cle' => 'vie_scolaire.sms_absence', 'valeur' => '"immediat"', 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('modeles_message')->insert(['entite_id' => $entite->id, 'cle' => 'sanction', 'canal' => 'sms', 'contenu' => 'Texte de l’établissement', 'actif' => true, 'created_at' => now(), 'updated_at' => now()]);

        // Partie « données » seule : le DDL de la migration validerait la transaction du test.
        $migration->reprendreLesReglages();

        $this->assertSame('true', DB::table('parametres')->where('cle', 'finances.email_confirmation')->value('valeur'));
        $this->assertSame('"immediat"', DB::table('parametres')->where('cle', 'vie_scolaire.avis_absence')->value('valeur'));
        $this->assertSame(0, DB::table('parametres')->where('cle', 'like', '%sms%')->count());
        $this->assertSame('email', DB::table('modeles_message')->where('cle', 'sanction')->value('canal'));
    }
}
