<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SOC-16 (v1.1) : rapport de fin d'année de chaque établissement, figé à la clôture (PDF et
 * empreinte). Une clôture après réouverture ajoute la version suivante ; rien n'est modifié.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rapports_cloture', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('annee_scolaire_id')->constrained('annees_scolaires')->restrictOnDelete();
            $table->unsignedSmallInteger('version');
            // Contrôles relevés à la clôture (avertissements : RG-SOC-06) et chiffres du rapport.
            $table->json('controles');
            $table->json('donnees');
            $table->string('pdf_chemin');
            $table->char('empreinte_sha256', 64);
            $table->string('motif', 500)->nullable();
            $table->foreignId('cloture_par')->constrained('users')->restrictOnDelete();
            $table->dateTime('cree_le');
            $table->unique(['entite_id', 'annee_scolaire_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rapports_cloture');
    }
};
