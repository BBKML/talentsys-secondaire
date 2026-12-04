<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Journaux en ajout seul : pas de clé étrangère, pour ne jamais bloquer une écriture.
        Schema::create('journal_audit', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('entite_id')->nullable();
            $table->string('sujet_type', 100);
            $table->unsignedBigInteger('sujet_id');
            $table->string('action', 20);
            $table->json('avant')->nullable();
            $table->json('apres')->nullable();
            $table->string('motif')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('agent')->nullable();
            $table->dateTime('cree_le', 3);
            $table->index(['sujet_type', 'sujet_id']);
            $table->index(['user_id', 'cree_le']);
            $table->index(['entite_id', 'cree_le']);
        });

        Schema::create('evenements_securite', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('type', 40);
            $table->string('identifiant_saisi', 150)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('agent')->nullable();
            $table->dateTime('cree_le', 3);
            $table->index(['type', 'cree_le']);
            $table->index('user_id');
        });

        Schema::create('sauvegardes', function (Blueprint $table) {
            $table->id();
            $table->string('fichier');
            $table->unsignedBigInteger('taille_octets')->nullable();
            $table->char('empreinte_sha256', 64)->nullable();
            $table->boolean('chiffree')->default(false);
            $table->boolean('copie_externe')->default(false);
            $table->string('statut', 30);
            $table->dateTime('demarree_le');
            $table->dateTime('terminee_le')->nullable();
            $table->text('erreur')->nullable();
            $table->foreignId('declenchee_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['statut', 'demarree_le']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sauvegardes');
        Schema::dropIfExists('evenements_securite');
        Schema::dropIfExists('journal_audit');
    }
};
