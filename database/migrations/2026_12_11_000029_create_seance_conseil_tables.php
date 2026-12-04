<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Conseil de classe, étape CC-3 : tenue de la séance en cinq étapes (ouverture, bilan général,
| examen individuel, synthèse, clôture), décisions explicites et mesures configurables.
|
| - Les distinctions et sanctions de travail ne sont plus retenues d'office : le conseil les choisit
|   ou retient la proposition du barème (action tracée).
| - Les mesures (compliments, mises en garde, suivi, soutien, rencontre des parents…) forment un
|   catalogue commun au groupe, modifiable ; chacune dit si elle est visible des parents.
| - L'observation du conseil sur un élève est confidentielle : jamais sur le bulletin ni au portail.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conseils_classe', function (Blueprint $table) {
            $table->unsignedTinyInteger('etape')->default(1)->after('programme_par');
            $table->dateTime('seance_ouverte_le')->nullable()->after('etape');
            $table->foreignId('seance_ouverte_par')->nullable()->after('seance_ouverte_le')->constrained('users')->restrictOnDelete();
            $table->dateTime('seance_close_le')->nullable()->after('seance_ouverte_par');
            $table->foreignId('seance_close_par')->nullable()->after('seance_close_le')->constrained('users')->restrictOnDelete();
            // Textes de la séance, repris au procès-verbal.
            $table->text('bilan_general')->nullable();
            $table->text('bilan_pedagogique')->nullable();
            $table->text('bilan_educatif')->nullable();
            $table->text('points_forts')->nullable();
            $table->text('difficultes')->nullable();
            $table->text('mesures_accompagnement')->nullable();
            $table->text('recommandations')->nullable();
            $table->text('observations_finales')->nullable();
        });

        Schema::table('decisions_conseil', function (Blueprint $table) {
            // L'élève a été examiné en séance (étape 3).
            $table->dateTime('examine_le')->nullable();
            // Observation du conseil, confidentielle (situation personnelle, sociale…).
            $table->text('observation_conseil')->nullable();
            $table->foreignId('decide_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('decide_le')->nullable();
        });

        // Catalogue commun au groupe (référentiel modifiable, comme les types de sanction).
        Schema::create('mesures_conseil', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('libelle', 100);
            // positive | mise_en_garde | accompagnement
            $table->string('categorie', 20);
            // Proposée « visible des parents » par défaut (modifiable pour chaque élève).
            $table->boolean('visible_parents')->default(true);
            $table->boolean('actif')->default(true);
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->timestamps();
        });

        Schema::create('mesures_eleves_conseil', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('conseil_classe_id')->constrained('conseils_classe')->restrictOnDelete();
            $table->foreignId('inscription_id')->constrained('inscriptions')->restrictOnDelete();
            $table->foreignId('mesure_conseil_id')->constrained('mesures_conseil')->restrictOnDelete();
            $table->string('motif', 255)->nullable();
            $table->text('observation')->nullable();
            $table->text('recommandation')->nullable();
            $table->boolean('visible_parents')->default(true);
            $table->foreignId('saisi_par')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['conseil_classe_id', 'inscription_id', 'mesure_conseil_id'], 'mesures_eleves_conseil_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mesures_eleves_conseil');
        Schema::dropIfExists('mesures_conseil');
        Schema::table('decisions_conseil', function (Blueprint $table) {
            $table->dropConstrainedForeignId('decide_par');
            $table->dropColumn(['examine_le', 'observation_conseil', 'decide_le']);
        });
        Schema::table('conseils_classe', function (Blueprint $table) {
            $table->dropConstrainedForeignId('seance_ouverte_par');
            $table->dropConstrainedForeignId('seance_close_par');
            $table->dropColumn(['etape', 'seance_ouverte_le', 'seance_close_le', 'bilan_general', 'bilan_pedagogique', 'bilan_educatif',
                'points_forts', 'difficultes', 'mesures_accompagnement', 'recommandations', 'observations_finales']);
        });
    }
};
