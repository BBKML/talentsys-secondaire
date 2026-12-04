<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Version 1.1 du cahier des charges (04/12/2026) :
 * - D18 : les messages aux familles partent par e-mail ; les colonnes et paramètres « SMS » sont renommés ;
 * - P-CPT-3 : un e-mail peut porter une pièce jointe (reçu en PDF) ;
 * - ELV-13 : un mouvement de classe peut être un changement de série, soumis à validation.
 */
return new class extends Migration
{
    /** @var array<string, string> anciennes clés de paramètres => nouvelles */
    private array $parametres = [
        'finances.sms_confirmation' => 'finances.email_confirmation',
        'vie_scolaire.sms_absence' => 'vie_scolaire.avis_absence',
    ];

    public function up(): void
    {
        Schema::table('eleve_tuteur', function (Blueprint $table) {
            $table->renameColumn('recoit_sms', 'recoit_emails');
        });

        Schema::table('annonces', function (Blueprint $table) {
            $table->renameColumn('par_sms', 'par_email');
            $table->renameColumn('sms_envoyes', 'emails_envoyes');
        });

        Schema::table('messages_sortants', function (Blueprint $table) {
            // Chemin sur le disque privé : le fichier est joint à l'envoi, puis gardé avec le message.
            $table->string('piece_jointe', 255)->nullable()->after('contenu');
            $table->string('piece_jointe_nom', 150)->nullable()->after('piece_jointe');
        });

        Schema::table('mouvements_classe', function (Blueprint $table) {
            // classe | serie (ELV-13) ; demande | effectue | refuse : un changement de série attend le directeur.
            $table->string('type', 10)->default('classe')->after('motif');
            $table->string('statut', 20)->default('effectue')->after('type');
            $table->foreignId('demande_validation_id')->nullable()->after('statut')->constrained('demandes_validation')->restrictOnDelete();
        });

        $this->reprendreLesReglages();
    }

    /** Les réglages déjà faits par l'établissement gardent leur valeur sous leur nouveau nom. */
    public function reprendreLesReglages(): void
    {
        foreach ($this->parametres as $ancienne => $nouvelle) {
            DB::table('parametres')->where('cle', $ancienne)->update(['cle' => $nouvelle]);
        }
        // Les textes personnalisés des modèles restent ; ils partent désormais par e-mail.
        DB::table('modeles_message')->where('canal', 'sms')->update(['canal' => 'email']);
    }

    public function down(): void
    {
        foreach ($this->parametres as $ancienne => $nouvelle) {
            DB::table('parametres')->where('cle', $nouvelle)->update(['cle' => $ancienne]);
        }

        Schema::table('mouvements_classe', function (Blueprint $table) {
            $table->dropConstrainedForeignId('demande_validation_id');
            $table->dropColumn(['type', 'statut']);
        });

        Schema::table('messages_sortants', function (Blueprint $table) {
            $table->dropColumn(['piece_jointe', 'piece_jointe_nom']);
        });

        Schema::table('annonces', function (Blueprint $table) {
            $table->renameColumn('par_email', 'par_sms');
            $table->renameColumn('emails_envoyes', 'sms_envoyes');
        });

        Schema::table('eleve_tuteur', function (Blueprint $table) {
            $table->renameColumn('recoit_emails', 'recoit_sms');
        });
    }
};
