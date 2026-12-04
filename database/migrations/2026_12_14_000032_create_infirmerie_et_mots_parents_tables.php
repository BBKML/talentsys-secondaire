<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('entites', function (Blueprint $table) {
            $table->text('reglement_interieur')->nullable();
        });

        Schema::create('passages_infirmerie', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('inscription_id')->constrained('inscriptions')->restrictOnDelete();
            $table->dateTime('arrive_le');
            $table->text('motif');
            $table->text('soins')->nullable();
            $table->string('suite', 20);
            $table->dateTime('parent_prevenu_le')->nullable();
            $table->string('parent_prevenu_par', 10)->nullable();
            $table->foreignId('saisi_par')->constrained('users')->restrictOnDelete();
            $table->index(['entite_id', 'arrive_le']);
            $table->index('inscription_id');
        });

        Schema::create('visites_medicales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('inscription_id')->constrained('inscriptions')->restrictOnDelete();
            $table->date('date_visite');
            $table->text('type');
            $table->text('observations')->nullable();
            $table->foreignId('saisi_par')->constrained('users')->restrictOnDelete();
            $table->index(['entite_id', 'date_visite']);
            $table->index('inscription_id');
        });

        Schema::create('mots_parents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('inscription_id')->constrained('inscriptions')->restrictOnDelete();
            $table->string('objet', 150);
            $table->text('contenu');
            $table->foreignId('auteur_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('message_sortant_id')->nullable()->constrained('messages_sortants')->restrictOnDelete();
            $table->dateTime('lu_le')->nullable();
            $table->foreignId('lu_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('signale_non_lu_le')->nullable();
            $table->dateTime('cree_le');
            $table->index(['inscription_id', 'cree_le']);
            $table->index(['entite_id', 'signale_non_lu_le']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mots_parents');
        Schema::dropIfExists('visites_medicales');
        Schema::dropIfExists('passages_infirmerie');
        Schema::table('entites', function (Blueprint $table) {
            $table->dropColumn('reglement_interieur');
        });
    }
};
