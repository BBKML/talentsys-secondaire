<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Préinscription en ligne (30/12/2026, écoles privées) : demandes des familles, traitées par le secrétariat. Migration additive. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('preinscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('niveau_id')->constrained('niveaux')->restrictOnDelete();
            $table->string('nom', 80);
            $table->string('prenoms', 120);
            $table->char('sexe', 1);
            $table->date('date_naissance');
            $table->string('lieu_naissance', 80)->nullable();
            $table->string('matricule_national', 30)->nullable();
            $table->string('etablissement_origine', 150)->nullable();
            $table->string('responsable_nom', 80);
            $table->string('responsable_prenoms', 120);
            $table->string('responsable_telephone', 20);
            $table->string('responsable_email', 150)->nullable();
            $table->string('responsable_lien', 20);
            $table->string('message', 500)->nullable();
            $table->string('statut', 20)->default('en_attente');
            $table->foreignId('inscription_id')->nullable()->constrained('inscriptions')->restrictOnDelete();
            $table->foreignId('traitee_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('traitee_le')->nullable();
            $table->timestamps();
            $table->index(['entite_id', 'statut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('preinscriptions');
    }
};
