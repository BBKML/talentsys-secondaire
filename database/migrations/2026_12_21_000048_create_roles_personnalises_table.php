<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2, module 3 : rôles personnalisés, composés par le super administrateur (ou la personne
 * à qui il délègue la gestion des rôles) à partir des permissions du registre. Le rôle lui-même
 * est un rôle spatie (table roles) ; cette table porte son libellé et sa traçabilité.
 * Données de niveau groupe : pas d'entite_id. Migration additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles_personnalises', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id')->unique()->constrained('roles')->restrictOnDelete();
            $table->string('libelle', 80)->unique();
            $table->string('description', 255)->nullable();
            $table->foreignId('cree_par')->constrained('users')->restrictOnDelete();
            $table->foreignId('modifie_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('roles_personnalises');
    }
};
