<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Moyenne générale retenue par le conseil de classe à la place de la moyenne calculée (demande du
 * 29/12/2026) : la moyenne calculée ce jour-là, le motif, l'auteur et la date sont gardés.
 * Vide : la moyenne calculée s'applique. Migration additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('decisions_conseil', function (Blueprint $table) {
            $table->decimal('moyenne_retenue', 4, 2)->nullable();
            $table->decimal('moyenne_calculee', 4, 2)->nullable();
            $table->string('motif_moyenne', 255)->nullable();
            $table->foreignId('moyenne_retenue_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('moyenne_retenue_le')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('decisions_conseil', function (Blueprint $table) {
            $table->dropConstrainedForeignId('moyenne_retenue_par');
            $table->dropColumn(['moyenne_retenue', 'moyenne_calculee', 'motif_moyenne', 'moyenne_retenue_le']);
        });
    }
};
