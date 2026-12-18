<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * E-learning (demande du 18/12/2026) : l'administration, ou tout rôle qui reçoit « elearning.gerer »,
 * publie pour toutes les classes sans être enseignant. Son compte peut n'avoir aucune fiche du
 * personnel : la fiche de l'auteur devient facultative (le compte reste dans `cree_par`).
 * Assouplissement sans perte : les cours et exercices existants gardent leur enseignant.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['elearning_cours', 'elearning_exercices'] as $table) {
            Schema::table($table, function (Blueprint $colonnes) {
                $colonnes->unsignedBigInteger('personnel_id')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        foreach (['elearning_cours', 'elearning_exercices'] as $table) {
            Schema::table($table, function (Blueprint $colonnes) {
                $colonnes->unsignedBigInteger('personnel_id')->nullable(false)->change();
            });
        }
    }
};
