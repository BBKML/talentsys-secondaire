<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S2-09 : les bulletins d'un conseil validé se génèrent dans la file d'attente. Le conseil garde
 * l'état de la génération (attente, en cours, terminée, échec), sa progression et son bilan.
 * Un conseil validé avant cette migration a ses bulletins (état vide = rien à suivre).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conseils_classe', function (Blueprint $table) {
            $table->string('generation_etat', 20)->nullable()->after('annuels_empreinte');
            $table->unsignedSmallInteger('generation_total')->default(0)->after('generation_etat');
            $table->unsignedSmallInteger('generation_faits')->default(0)->after('generation_total');
            $table->json('generation_compte')->nullable()->after('generation_faits');
            $table->string('generation_erreur', 255)->nullable()->after('generation_compte');
            $table->string('generation_jeton', 36)->nullable()->after('generation_erreur');
            $table->foreignId('generation_par')->nullable()->after('generation_jeton')->constrained('users')->restrictOnDelete();
            $table->timestamp('generation_maj_le')->nullable()->after('generation_par');
        });
    }

    public function down(): void
    {
        Schema::table('conseils_classe', function (Blueprint $table) {
            $table->dropConstrainedForeignId('generation_par');
            $table->dropColumn(['generation_etat', 'generation_total', 'generation_faits', 'generation_compte', 'generation_erreur', 'generation_jeton', 'generation_maj_le']);
        });
    }
};
