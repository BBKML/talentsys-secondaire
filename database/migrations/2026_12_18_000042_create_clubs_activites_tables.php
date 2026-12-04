<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ETB-03 et ETB-04 (v1.1, L8) : clubs et activités scolaires. Cotisations et frais : un type de frais
 * « Activités » de la grille tarifaire ; l'obligation créée est reliée au membre ou au participant.
 * RG-ETB-04 : l'autorisation du responsable (portail, ou coupon saisi par le personnel) précède le départ.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clubs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->string('nom', 100);
            $table->text('description')->nullable();
            $table->foreignId('encadreur_id')->nullable()->constrained('personnels')->restrictOnDelete();
            $table->foreignId('type_frais_id')->nullable()->constrained('types_frais')->restrictOnDelete();
            $table->boolean('actif')->default(true);
            $table->timestamps();
            $table->unique(['entite_id', 'nom']);
        });

        Schema::create('club_membres', function (Blueprint $table) {
            $table->id();
            $table->foreignId('club_id')->constrained('clubs')->restrictOnDelete();
            $table->foreignId('inscription_id')->constrained('inscriptions')->restrictOnDelete();
            $table->date('depuis');
            $table->date('jusqu_au')->nullable();
            $table->foreignId('obligation_id')->nullable()->constrained('obligations')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['club_id', 'inscription_id']);
        });

        Schema::create('activites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->string('titre', 150);
            // sortie | competition | journee_culturelle | fete | autre
            $table->string('type', 30);
            $table->dateTime('date_debut');
            $table->dateTime('date_fin')->nullable();
            $table->string('lieu', 150)->nullable();
            $table->foreignId('club_id')->nullable()->constrained('clubs')->restrictOnDelete();
            // {classes: [ids]} : classes concernées ; sans classe, les membres du club.
            $table->json('cible')->nullable();
            $table->boolean('autorisation_requise')->default(true);
            $table->foreignId('type_frais_id')->nullable()->constrained('types_frais')->restrictOnDelete();
            $table->unsignedBigInteger('budget')->nullable();
            $table->text('bilan')->nullable();
            // prevue | tenue | annulee
            $table->string('statut', 10);
            $table->dateTime('validee_le')->nullable();
            $table->foreignId('validee_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('motif_annulation')->nullable();
            $table->foreignId('creee_par')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['entite_id', 'date_debut']);
        });

        Schema::create('activite_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activite_id')->constrained('activites')->restrictOnDelete();
            $table->foreignId('inscription_id')->constrained('inscriptions')->restrictOnDelete();
            $table->dateTime('autorisee_le')->nullable();
            $table->foreignId('autorisee_par')->nullable()->constrained('tuteurs')->restrictOnDelete();
            // Coupon papier saisi par le personnel (vide si le parent a autorisé sur le portail).
            $table->foreignId('autorisation_saisie_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->boolean('present')->nullable();
            $table->foreignId('obligation_id')->nullable()->constrained('obligations')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['activite_id', 'inscription_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activite_participants');
        Schema::dropIfExists('activites');
        Schema::dropIfExists('club_membres');
        Schema::dropIfExists('clubs');
    }
};
