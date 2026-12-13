<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cahier de textes au programme éducatif ivoirien (demande du client du 13/12/2026, d'après son
 * modèle papier) : la progression suit Compétence → Thème → Leçon ; chaque page porte l'activité,
 * les objectifs d'apprentissage et le support ; la direction et l'inspection laissent leurs
 * observations sur le cahier d'un enseignant, période par période. Migration additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chapitres', function (Blueprint $table) {
            $table->string('competence', 255)->nullable()->after('matiere_id');
            $table->string('theme', 150)->nullable()->after('competence');
        });

        Schema::table('cahier_textes', function (Blueprint $table) {
            $table->string('activite', 100)->nullable()->after('chapitre_id');
            $table->text('objectifs')->nullable()->after('titre');
            $table->string('support', 255)->nullable()->after('objectifs');
        });

        Schema::create('observations_cahier', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            // Le cahier observé : celui d'un enseignant dans une matière, pour une période.
            $table->foreignId('personnel_id')->constrained('personnels')->restrictOnDelete();
            $table->foreignId('matiere_id')->constrained('matieres')->restrictOnDelete();
            $table->foreignId('periode_id')->constrained('periodes')->restrictOnDelete();
            // « inspection » (recopiée pour l'inspecteur, qui n'a pas de compte) ou « direction ».
            $table->string('nature', 20);
            $table->string('observateur', 120);
            $table->string('fonction', 120)->nullable();
            $table->date('date_observation');
            $table->text('texte');
            $table->foreignId('saisi_par')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['personnel_id', 'matiere_id', 'periode_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('observations_cahier');
        Schema::table('cahier_textes', function (Blueprint $table) {
            $table->dropColumn(['activite', 'objectifs', 'support']);
        });
        Schema::table('chapitres', function (Blueprint $table) {
            $table->dropColumn(['competence', 'theme']);
        });
    }
};
