<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Référentiels pédagogiques du groupe (STR-01, STR-02, STR-04) : partagés par
| toutes les entités, préchargés (talensys:referentiels) et modifiables.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cycles', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();
            $table->string('libelle', 60);
            $table->unsignedTinyInteger('ordre')->unique();
            $table->string('examen', 20)->nullable();
            $table->timestamps();
        });

        Schema::create('niveaux', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cycle_id')->constrained('cycles')->restrictOnDelete();
            $table->string('code', 10)->unique();
            $table->string('libelle', 40);
            $table->unsignedTinyInteger('ordre')->unique();
            $table->boolean('est_niveau_examen')->default(false);
            $table->boolean('avec_serie')->default(false);
            $table->foreignId('niveau_suivant_id')->nullable()->constrained('niveaux')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('series', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();
            $table->string('libelle', 80);
            $table->string('type', 20);
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        // Pivot : séries proposées à chaque niveau.
        Schema::create('niveau_serie', function (Blueprint $table) {
            $table->foreignId('niveau_id')->constrained('niveaux')->cascadeOnDelete();
            $table->foreignId('serie_id')->constrained('series')->cascadeOnDelete();
            $table->primary(['niveau_id', 'serie_id']);
        });

        Schema::create('options', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('libelle', 80);
            // Options d'un même groupe : l'élève n'en choisit qu'une (LV2).
            $table->string('groupe_exclusif', 30)->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('matieres', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('libelle', 80);
            $table->string('libelle_court', 30);
            $table->string('groupe_bulletin', 20);
            $table->unsignedSmallInteger('ordre_bulletin');
            $table->string('nature', 20)->default('normale');
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('matieres');
        Schema::dropIfExists('options');
        Schema::dropIfExists('niveau_serie');
        Schema::dropIfExists('series');
        Schema::dropIfExists('niveaux');
        Schema::dropIfExists('cycles');
    }
};
