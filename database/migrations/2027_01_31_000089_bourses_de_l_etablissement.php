<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bourses de l'établissement (demande du 25/12/2026) : la direction crée les bourses que l'école
 * accorde (« Bourse sociale » 25 000 F, « Réduction fratrie » 10 %…), puis on les attribue aux élèves
 * dans le registre des bourses : la remise s'applique tout de suite sur la scolarité. Les seuils de
 * validation des remises (Paramètres › Finances) disparaissent : les montants sont fixés d'avance par
 * la direction. Une bourse attribuée garde son montant si la bourse change ensuite. Rien n'est effacé :
 * une bourse qu'on n'accorde plus est désactivée. Migration additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bourses_etablissement', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->string('libelle', 100);
            // montant | pourcentage (de la scolarité de l'élève)
            $table->string('mode', 20);
            $table->unsignedBigInteger('montant')->nullable();
            $table->decimal('pourcentage', 5, 2)->nullable();
            $table->boolean('actif')->default(true);
            $table->foreignId('creee_par')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['entite_id', 'libelle']);
        });

        Schema::table('bourses', function (Blueprint $table) {
            $table->foreignId('bourse_etablissement_id')->nullable()->after('remise_id')
                ->constrained('bourses_etablissement')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('bourses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('bourse_etablissement_id');
        });
        Schema::dropIfExists('bourses_etablissement');
    }
};
