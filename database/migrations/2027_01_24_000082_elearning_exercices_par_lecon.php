<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Exercices rattachés à une leçon (questions de la présentation du 23/12/2026), migration additive :
 * la leçon de la progression réunit ses cours, ses exercices et son interrogation de fin de leçon.
 * Un exercice qui accompagnait un cours d'une leçon est rattaché à cette leçon.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('elearning_exercices', function (Blueprint $table) {
            $table->foreignId('chapitre_id')->nullable()->after('cours_id')->constrained('chapitres')->restrictOnDelete();
        });
        DB::table('elearning_exercices')->whereNull('chapitre_id')->whereNotNull('cours_id')->orderBy('id')
            ->each(function (object $exercice) {
                $chapitre = DB::table('elearning_cours')->where('id', $exercice->cours_id)->value('chapitre_id');
                if ($chapitre !== null) {
                    DB::table('elearning_exercices')->where('id', $exercice->id)->update(['chapitre_id' => $chapitre]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('elearning_exercices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('chapitre_id');
        });
    }
};
