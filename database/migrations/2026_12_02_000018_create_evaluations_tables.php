<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Évaluations, première partie (EVA-01 à EVA-06) : types d'évaluation, évaluations,
| notes, et conseils de classe dont la validation verrouille la période pour la classe.
| Notes en DECIMAL, jamais en flottant.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('types_evaluation', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('libelle', 60);
            // Poids proposé dans la moyenne d'une matière (§6, à confirmer sur les bulletins réels, D4).
            $table->decimal('poids_defaut', 5, 2);
            $table->unsignedTinyInteger('ordre');
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('evaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('periode_id')->constrained('periodes')->restrictOnDelete();
            $table->foreignId('classe_id')->constrained('classes')->restrictOnDelete();
            $table->foreignId('matiere_id')->constrained('matieres')->restrictOnDelete();
            $table->foreignId('type_evaluation_id')->constrained('types_evaluation')->restrictOnDelete();
            $table->foreignId('personnel_id')->constrained('personnels')->restrictOnDelete();
            $table->string('titre', 120)->nullable();
            $table->date('date_evaluation');
            $table->decimal('bareme', 5, 2)->default(20);
            $table->decimal('coefficient', 4, 2)->default(1);
            $table->string('etat', 20);
            $table->dateTime('terminee_le')->nullable();
            // Même valeur pour toutes les classes d'une composition commune à un niveau.
            $table->char('composition_ref', 26)->nullable();
            $table->foreignId('creee_par')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['classe_id', 'matiere_id', 'periode_id']);
            $table->index('composition_ref');
        });

        Schema::create('notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evaluation_id')->constrained('evaluations')->restrictOnDelete();
            $table->foreignId('inscription_id')->constrained('inscriptions')->restrictOnDelete();
            $table->decimal('valeur', 5, 2)->nullable();
            $table->string('etat', 20);
            $table->foreignId('saisie_par')->constrained('users')->restrictOnDelete();
            $table->dateTime('saisie_le');
            // RG-EVA-03 : note changée après la fin de la saisie (l'avant/après est au journal).
            $table->boolean('modifiee_apres_fin')->default(false);
            $table->timestamps();
            // RG-EVA-01 : une seule note par évaluation et par élève.
            $table->unique(['evaluation_id', 'inscription_id']);
            $table->index('inscription_id');
        });

        Schema::create('conseils_classe', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('periode_id')->constrained('periodes')->restrictOnDelete();
            $table->foreignId('classe_id')->constrained('classes')->restrictOnDelete();
            $table->boolean('avec_decisions_annuelles')->default(false);
            $table->dateTime('date_prevue')->nullable();
            // preparation | valide | publie : la validation verrouille la période pour la classe (EVA-06).
            $table->string('statut', 20);
            $table->dateTime('valide_le')->nullable();
            $table->foreignId('valide_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('publie_le')->nullable();
            $table->string('pv_chemin')->nullable();
            $table->timestamps();
            $table->unique(['periode_id', 'classe_id']);
        });

        DB::statement("ALTER TABLE notes ADD CONSTRAINT notes_valeur_etat CHECK ((etat = 'notee') = (valeur IS NOT NULL))");
        DB::statement('ALTER TABLE notes ADD CONSTRAINT notes_valeur_positive CHECK (valeur IS NULL OR valeur >= 0)');
        DB::statement('ALTER TABLE evaluations ADD CONSTRAINT evaluations_bareme_positif CHECK (bareme > 0 AND coefficient > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('conseils_classe');
        Schema::dropIfExists('notes');
        Schema::dropIfExists('evaluations');
        Schema::dropIfExists('types_evaluation');
    }
};
