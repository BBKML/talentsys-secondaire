<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Forum, lot 3 (demande du responsable du 18/12/2026), migration additive.
 *
 * Deux nouveaux types de groupes automatiques, sans nouvelle table :
 * - « parents » : un groupe par classe de l'année pour les parents qui ont l'accès au portail, avec le
 *   professeur principal et l'éducateur (`cle` « parents-12 », `classe_id`, `annee_scolaire_id`) ;
 * - « club » : un groupe par club en activité et par année, pour ses élèves membres et son encadreur
 *   (`cle` « club-3-5 », `club_id` ci-dessous, `annee_scolaire_id`).
 *
 * Les deux se règlent dans Paramètres › Forum (`forum.groupes_parents`, `forum.groupes_clubs`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('forum_groupes', function (Blueprint $table) {
            $table->foreignId('club_id')->nullable()->after('classe_id')->constrained('clubs')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('forum_groupes', function (Blueprint $table) {
            $table->dropForeign(['club_id']);
            $table->dropColumn('club_id');
        });
    }
};
