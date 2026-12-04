<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Lot L4-c : résultats d'examen (EVA-12), moyennes reportées d'un autre établissement
| (D9), bulletins annuels conservés avec le conseil de fin d'année.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resultats_examen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inscription_id')->constrained('inscriptions')->restrictOnDelete();
            // BEPC | BAC
            $table->string('examen', 10);
            // admis | ajourne | absent
            $table->string('resultat', 20);
            $table->string('mention', 30)->nullable();
            $table->foreignId('saisi_par')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['inscription_id', 'examen']);
        });

        // D9 : élève arrivé en cours d'année, moyennes de l'établissement d'origine.
        Schema::create('moyennes_reportees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inscription_id')->constrained('inscriptions')->restrictOnDelete();
            $table->foreignId('periode_id')->constrained('periodes')->restrictOnDelete();
            $table->decimal('moyenne', 5, 2);
            $table->string('etablissement', 150);
            $table->foreignId('saisi_par')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['inscription_id', 'periode_id']);
        });

        Schema::table('conseils_classe', function (Blueprint $table) {
            $table->string('annuels_chemin')->nullable()->after('bulletins_empreinte');
            $table->char('annuels_empreinte', 64)->nullable()->after('annuels_chemin');
        });
    }

    public function down(): void
    {
        Schema::table('conseils_classe', function (Blueprint $table) {
            $table->dropColumn(['annuels_chemin', 'annuels_empreinte']);
        });
        Schema::dropIfExists('moyennes_reportees');
        Schema::dropIfExists('resultats_examen');
    }
};
