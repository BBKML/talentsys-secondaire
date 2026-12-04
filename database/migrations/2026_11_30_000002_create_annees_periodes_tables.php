<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('annees_scolaires', function (Blueprint $table) {
            $table->id();
            $table->string('libelle', 9)->unique();
            $table->date('date_debut');
            $table->date('date_fin');
            $table->string('etat', 30);
            // 1 pour l'année active, NULL sinon : l'index unique garantit une seule année active.
            $table->unsignedTinyInteger('active_unique')->nullable()->unique();
            $table->dateTime('cloturee_le')->nullable();
            $table->foreignId('cloturee_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('periodes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('annee_scolaire_id')->constrained('annees_scolaires')->restrictOnDelete();
            $table->string('type', 30);
            $table->unsignedTinyInteger('ordre');
            $table->string('libelle', 40);
            $table->date('date_debut');
            $table->date('date_fin');
            $table->decimal('poids', 5, 2)->default(1);
            $table->dateTime('verrouillee_le')->nullable();
            $table->timestamps();
            $table->unique(['entite_id', 'annee_scolaire_id', 'ordre']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('periodes');
        Schema::dropIfExists('annees_scolaires');
    }
};
