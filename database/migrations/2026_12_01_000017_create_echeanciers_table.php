<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Échéancier personnalisé (FIN-10) : nouvelles dates pour ce qui reste à payer
| sur un frais, proposées par la comptabilité et validées par la direction.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('echeanciers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('obligation_id')->constrained('obligations')->restrictOnDelete();
            // [{date_limite, montant}] : le total vaut le reste à payer au moment de la demande.
            $table->json('lignes');
            $table->unsignedBigInteger('montant_total');
            $table->string('motif');
            $table->string('statut', 20);
            $table->foreignId('demande_validation_id')->nullable()->constrained('demandes_validation')->restrictOnDelete();
            $table->foreignId('cree_par')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['obligation_id', 'statut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('echeanciers');
    }
};
