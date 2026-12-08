<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Génération automatique des emplois du temps, lot EDT-B (cahier des charges v4, § 2.3, M3 et M9).
 * M3 : une génération par campus, son état de calcul (repris par tranches), son rapport.
 * M9 : l'appel porte le groupe d'option (D-EDT-22, C1) ; la clé unique devient « classe, date,
 * créneau, option » avec la colonne générée option_cle = IFNULL(option_id, 0). Migration
 * additive : les appels existants ont une option vide et restent uniques.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generations_edt', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('annee_scolaire_id')->constrained('annees_scolaires')->restrictOnDelete();
            $table->foreignId('auteur_id')->constrained('users')->restrictOnDelete();
            // globale | exceptionnelle
            $table->string('type', 16);
            $table->string('motif', 30)->nullable();
            $table->string('motif_detail', 255)->nullable();
            // Classes recalculées (toutes pour une génération globale), classes écartées.
            $table->json('classes');
            $table->json('classes_ecartees')->nullable();
            $table->foreignId('emploi_base_id')->nullable()->constrained('emplois_du_temps')->restrictOnDelete();
            $table->foreignId('emploi_produit_id')->nullable()->constrained('emplois_du_temps')->restrictOnDelete();
            $table->date('valide_du');
            $table->json('reglages');
            $table->unsignedInteger('graine');
            $table->char('empreinte_base', 64)->nullable();
            $table->char('empreinte_donnees', 64)->nullable();
            // en_cours | terminee | echouee | arretee | abandonnee | publiee
            $table->string('statut', 12);
            // « Une seule génération en cours par campus » : 1 ou NULL, unique par campus.
            $table->unsignedTinyInteger('en_cours_unique')->nullable();
            $table->unsignedInteger('tranche')->default(0);
            $table->string('jeton', 40)->nullable();
            $table->dateTime('jeton_le')->nullable();
            $table->boolean('arret_demande')->default(false);
            $table->longText('probleme')->nullable();
            $table->longText('etat')->nullable();
            $table->unsignedTinyInteger('progression')->default(0);
            $table->unsignedInteger('secondes_calcul')->default(0);
            $table->json('rapport')->nullable();
            $table->string('erreur', 500)->nullable();
            $table->dateTime('demarree_le')->nullable();
            $table->dateTime('derniere_avancee_le')->nullable();
            $table->dateTime('terminee_le')->nullable();
            $table->timestamps();
            $table->unique(['entite_id', 'en_cours_unique']);
            $table->index(['entite_id', 'annee_scolaire_id', 'created_at']);
        });

        Schema::table('appels', function (Blueprint $table) {
            $table->foreignId('option_id')->nullable()->after('matiere_id')->constrained('options')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE appels ADD COLUMN option_cle BIGINT UNSIGNED AS (IFNULL(option_id, 0)) STORED AFTER option_id');
        Schema::table('appels', function (Blueprint $table) {
            // La nouvelle clé commence par classe_id : la clé étrangère garde son index.
            $table->unique(['classe_id', 'date_appel', 'creneau', 'option_cle'], 'appels_classe_date_creneau_option_unique');
            $table->dropUnique(['classe_id', 'date_appel', 'creneau']);
        });
    }

    public function down(): void
    {
        Schema::table('appels', function (Blueprint $table) {
            $table->unique(['classe_id', 'date_appel', 'creneau']);
            $table->dropUnique('appels_classe_date_creneau_option_unique');
        });
        Schema::table('appels', function (Blueprint $table) {
            $table->dropColumn('option_cle');
            $table->dropConstrainedForeignId('option_id');
        });
        Schema::dropIfExists('generations_edt');
    }
};
