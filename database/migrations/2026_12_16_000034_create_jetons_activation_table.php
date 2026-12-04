<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * POR-03, SOC-07 (v1.1) : lien d'activation envoyé par e-mail au responsable. Seule l'empreinte
 * du jeton est gardée ; un lien sert une fois et expire. Comptes = données du groupe.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jetons_activation', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            // SHA-256 du jeton envoyé.
            $table->char('empreinte', 64)->unique();
            $table->dateTime('expire_le');
            $table->dateTime('utilise_le')->nullable();
            // Remplacé par un lien plus récent (renvoi) : ne fonctionne plus.
            $table->dateTime('annule_le')->nullable();
            $table->foreignId('emis_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'utilise_le']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jetons_activation');
    }
};
