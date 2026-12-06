<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Photo de profil de chaque compte (personnel, parent, élève), choisie par son titulaire
 * (décision du client du 06/12/2026). Fichier privé, servi au seul titulaire. Distincte de la
 * photo officielle de l'élève (carte scolaire, documents), que seul le secrétariat change.
 * Migration additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('photo_chemin')->nullable()->after('email');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('photo_chemin');
        });
    }
};
