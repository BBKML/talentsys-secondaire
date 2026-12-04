<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SOC-15 (cahier des charges v1.1) : congés de l'arrêté ministériel et jours fériés, par année.
 * Une ligne sans entité vaut pour tout le groupe. Un jour non travaillé n'attend ni appel ni
 * cours et ne compte pas dans les heures (RG-SOC-07).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calendrier_jours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->nullable()->constrained('entites')->restrictOnDelete();
            $table->foreignId('annee_scolaire_id')->constrained('annees_scolaires')->restrictOnDelete();
            // conge | ferie
            $table->string('type', 20);
            $table->string('libelle', 80);
            $table->date('date_debut');
            // Égale à date_debut pour un jour férié.
            $table->date('date_fin');
            // Fête religieuse déclarée chaque année, souvent la veille.
            $table->boolean('mobile')->default(false);
            $table->foreignId('saisi_par')->constrained('users')->restrictOnDelete();
            // Retrait (erreur de saisie, date déplacée) : jamais supprimé, motif au journal.
            $table->foreignId('retire_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('retire_le')->nullable();
            $table->string('motif_retrait')->nullable();
            $table->timestamps();
            $table->index(['annee_scolaire_id', 'date_debut']);
            $table->index(['entite_id', 'date_debut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calendrier_jours');
    }
};
