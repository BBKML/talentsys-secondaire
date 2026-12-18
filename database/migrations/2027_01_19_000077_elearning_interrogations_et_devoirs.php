<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Interrogations et devoirs en ligne (demande du responsable du 18/12/2026), migration additive.
 *
 * - Une épreuve en ligne a une nature : exercice d'entraînement (comme avant), interrogation en temps
 *   limité (heure d'ouverture et durée, une seule copie) ou devoir à rendre (date limite, une seule
 *   copie). Les notes d'une interrogation ou d'un devoir restent cachées aux élèves jusqu'à ce que
 *   l'enseignant les montre (`resultats_publies_le`).
 * - L'enseignant peut reporter les notes dans le cahier de notes : une évaluation par classe, qui garde
 *   l'épreuve d'où elle vient (`evaluations.exercice_en_ligne_id`, une seule par épreuve et par classe).
 *   Effacer cette évaluation (sans note) défait simplement le lien.
 * - Une question « copie à rendre » reçoit la photo ou le PDF du travail de l'élève :
 *   `elearning_fichiers_rendus`, rattachés à la réponse de l'élève (table enfant, lue par son essai).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('elearning_exercices', function (Blueprint $table) {
            // exercice | interrogation | devoir
            $table->string('nature', 20)->default('exercice')->after('cours_id');
            // Interrogation : heure d'ouverture et durée en minutes ; la fin est la date limite.
            $table->dateTime('ouvre_le')->nullable()->after('essais');
            $table->unsignedSmallInteger('duree')->nullable()->after('ouvre_le');
            $table->dateTime('resultats_publies_le')->nullable()->after('date_limite');
            $table->foreignId('resultats_publies_par')->nullable()->after('resultats_publies_le')->constrained('users')->restrictOnDelete();
        });

        Schema::table('evaluations', function (Blueprint $table) {
            $table->foreignId('exercice_en_ligne_id')->nullable()->constrained('elearning_exercices')->restrictOnDelete();
            $table->unique(['exercice_en_ligne_id', 'classe_id']);
        });

        Schema::create('elearning_fichiers_rendus', function (Blueprint $table) {
            $table->id();
            // Table enfant (pas d'entite_id) : la réponse de l'élève à une question « copie à rendre ».
            $table->foreignId('correction_id')->constrained('elearning_corrections')->restrictOnDelete();
            $table->unsignedSmallInteger('ordre');
            $table->string('fichier_chemin', 255);
            $table->string('fichier_nom', 160);
            $table->unsignedInteger('fichier_taille');
            $table->string('fichier_type', 60);
            $table->timestamps();
            $table->index(['correction_id', 'ordre']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('elearning_fichiers_rendus');
        Schema::table('evaluations', function (Blueprint $table) {
            $table->dropUnique(['exercice_en_ligne_id', 'classe_id']);
            $table->dropConstrainedForeignId('exercice_en_ligne_id');
        });
        Schema::table('elearning_exercices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('resultats_publies_par');
            $table->dropColumn(['nature', 'ouvre_le', 'duree', 'resultats_publies_le']);
        });
    }
};
