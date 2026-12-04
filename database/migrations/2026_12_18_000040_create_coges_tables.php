<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ETB-01 (v1.1, L8) : COGES des établissements publics, activable par entité. Ses fonds ne passent
 * jamais par la caisse de l'établissement : opérations, reçus (séquence « recu_coges ») et rapport
 * séparés (RG-ETB-01). Rien n'est effacé : une opération saisie par erreur est annulée.
 * Le lien du budget à l'assemblée générale qui l'adopte (reunion_id) arrive avec les réunions (L8-b).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membres_coges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->string('nom', 80);
            $table->string('prenoms', 120);
            $table->string('telephone', 20)->nullable();
            $table->string('email', 150)->nullable();
            // president | tresorier | secretaire | membre
            $table->string('fonction', 20);
            $table->foreignId('tuteur_id')->nullable()->constrained('tuteurs')->restrictOnDelete();
            $table->foreignId('personnel_id')->nullable()->constrained('personnels')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->date('debut_mandat');
            $table->date('fin_mandat')->nullable();
            $table->timestamps();
            $table->index(['entite_id', 'fonction']);
        });

        Schema::create('budgets_coges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('annee_scolaire_id')->constrained('annees_scolaires')->restrictOnDelete();
            // [{sens, categorie, montant}] : recettes et dépenses prévues par catégorie.
            $table->json('lignes');
            $table->date('adopte_le')->nullable();
            // Rapport financier annuel visé par le directeur : les opérations de l'année sont alors figées.
            $table->dateTime('rapport_valide_le')->nullable();
            $table->foreignId('rapport_valide_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('rapport_chemin')->nullable();
            $table->char('rapport_empreinte', 64)->nullable();
            $table->timestamps();
            $table->unique(['entite_id', 'annee_scolaire_id']);
        });

        Schema::create('operations_coges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('annee_scolaire_id')->constrained('annees_scolaires')->restrictOnDelete();
            // recette | depense
            $table->string('sens', 10);
            $table->string('categorie', 30);
            $table->string('libelle', 150);
            $table->unsignedBigInteger('montant');
            $table->string('numero', 30);
            $table->string('piece_chemin')->nullable();
            $table->date('date_operation');
            $table->string('origine_type', 100)->nullable();
            $table->unsignedBigInteger('origine_id')->nullable();
            // valide | annule
            $table->string('statut', 10);
            $table->dateTime('annule_le')->nullable();
            $table->foreignId('annule_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('motif_annulation')->nullable();
            $table->foreignId('saisie_par')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['entite_id', 'numero']);
            $table->index(['annee_scolaire_id', 'sens']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operations_coges');
        Schema::dropIfExists('budgets_coges');
        Schema::dropIfExists('membres_coges');
    }
};
