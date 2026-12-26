<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Forum, lot 5 (24/12/2026), migration additive : groupes automatiques par niveau et par discipline,
 * sans nouvelle table.
 *
 * - « niveau » : les élèves d'un niveau pour l'année, par série au second cycle (`cle`
 *   « niveau-4-0-5 », « niveau-7-3-5 » : niveau, série ou 0, année) ;
 * - « parents_niveau » : les parents des élèves d'un niveau pour l'année (`cle` « parents-niveau-4-5 ») ;
 * - « discipline » : les enseignants d'une matière (`cle` « discipline-2 »), et s'il le faut d'une
 *   matière dans un niveau (`cle` « discipline-2-niveau-4 »).
 *
 * Chacun s'ouvre dans Paramètres › Forum (`forum.groupes_niveaux`, `forum.groupes_parents_niveaux`,
 * `forum.groupes_disciplines`, `forum.groupes_disciplines_niveaux`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('forum_groupes', function (Blueprint $table) {
            $table->foreignId('niveau_id')->nullable()->after('club_id')->constrained('niveaux')->restrictOnDelete();
            $table->foreignId('serie_id')->nullable()->after('niveau_id')->constrained('series')->restrictOnDelete();
            $table->foreignId('matiere_id')->nullable()->after('serie_id')->constrained('matieres')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('forum_groupes', function (Blueprint $table) {
            $table->dropForeign(['niveau_id']);
            $table->dropForeign(['serie_id']);
            $table->dropForeign(['matiere_id']);
            $table->dropColumn(['niveau_id', 'serie_id', 'matiere_id']);
        });
    }
};
