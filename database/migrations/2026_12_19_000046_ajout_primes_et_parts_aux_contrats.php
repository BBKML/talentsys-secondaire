<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * GES-08 (v1.1, L9-d) : primes fixes du contrat (libellé, montant mensuel, imposable ou transport)
 * et nombre de parts pour la réduction d'impôt pour charges de famille.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contrats', function (Blueprint $table) {
            $table->json('primes_fixes')->nullable()->after('taux_horaire');
            $table->decimal('parts_fiscales', 3, 1)->default(1)->after('primes_fixes');
        });
    }

    public function down(): void
    {
        Schema::table('contrats', function (Blueprint $table) {
            $table->dropColumn(['primes_fixes', 'parts_fiscales']);
        });
    }
};
