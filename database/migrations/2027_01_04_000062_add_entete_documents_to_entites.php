<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S2-04 : en-tête officiel des documents, propre à chaque établissement (DRENA, IEPP,
 * code MENA et 3 à 5 lignes d'en-tête ; vide = en-tête officiel par défaut). Additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('entites', function (Blueprint $table) {
            $table->string('drena', 120)->nullable()->after('numero_autorisation');
            $table->string('iepp', 120)->nullable()->after('drena');
            $table->string('code_mena', 30)->nullable()->after('iepp');
            $table->json('entete_lignes')->nullable()->after('code_mena');
        });
    }

    public function down(): void
    {
        Schema::table('entites', function (Blueprint $table) {
            $table->dropColumn(['drena', 'iepp', 'code_mena', 'entete_lignes']);
        });
    }
};
