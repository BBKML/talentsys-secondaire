<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ELV-15 (v1.1) : rôles d'élèves dans la classe. Le catalogue (chef de classe, sous-chef…) est
 * commun au groupe ; les mandats, datés et historisés, appartiennent à l'établissement de la
 * classe. RG-ELV-10 : un seul mandat en cours par classe pour un rôle « un par classe »
 * (colonne en_cours_unique à 1 tant que le mandat court, NULL ensuite).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles_eleve', function (Blueprint $table) {
            $table->id();
            $table->string('libelle', 60)->unique();
            $table->boolean('un_par_classe')->default(true);
            $table->boolean('actif')->default(true);
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->timestamps();
        });

        Schema::create('roles_classe', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('classe_id')->constrained('classes')->restrictOnDelete();
            $table->foreignId('inscription_id')->constrained('inscriptions')->restrictOnDelete();
            $table->foreignId('role_eleve_id')->constrained('roles_eleve')->restrictOnDelete();
            $table->date('date_debut');
            $table->date('date_fin')->nullable();
            $table->unsignedTinyInteger('en_cours_unique')->nullable();
            $table->foreignId('designe_par')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['classe_id', 'role_eleve_id', 'en_cours_unique']);
            $table->index(['inscription_id', 'date_fin']);
        });

        $maintenant = now();
        DB::table('roles_eleve')->insert([
            ['libelle' => 'Chef de classe', 'un_par_classe' => true, 'actif' => true, 'ordre' => 1, 'created_at' => $maintenant, 'updated_at' => $maintenant],
            ['libelle' => 'Sous-chef de classe', 'un_par_classe' => true, 'actif' => true, 'ordre' => 2, 'created_at' => $maintenant, 'updated_at' => $maintenant],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('roles_classe');
        Schema::dropIfExists('roles_eleve');
    }
};
