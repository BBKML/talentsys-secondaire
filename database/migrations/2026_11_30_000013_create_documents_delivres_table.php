<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Registre des documents délivrés (ELV-10) : chaque document garde son PDF, son
| empreinte et un jeton aléatoire, lu par le QR de la page de vérification (ELV-11).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents_delivres', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('eleve_id')->constrained('eleves')->restrictOnDelete();
            $table->foreignId('inscription_id')->nullable()->constrained('inscriptions')->restrictOnDelete();
            $table->string('type', 40);
            $table->string('numero', 30);
            $table->char('jeton_verification', 32)->unique();
            $table->string('fichier_chemin');
            $table->char('empreinte_sha256', 64);
            $table->foreignId('delivre_par')->constrained('users')->restrictOnDelete();
            $table->dateTime('delivre_le');
            $table->dateTime('annule_le')->nullable();
            $table->string('motif_annulation')->nullable();
            $table->timestamps();
            $table->unique(['entite_id', 'type', 'numero']);
            $table->index(['eleve_id', 'delivre_le']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents_delivres');
    }
};
