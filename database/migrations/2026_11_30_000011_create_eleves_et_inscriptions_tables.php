<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Élèves, responsables et inscriptions (ELV-01 à ELV-05). Élèves et tuteurs sont
| communs au groupe ; l'inscription rattache un élève à une classe d'une entité
| pour une année (une seule par an dans tout le groupe : RG-ELV-01).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('eleves', function (Blueprint $table) {
            $table->id();
            // Attribué à la première inscription, jamais réutilisé (RG-ELV-03).
            $table->string('matricule', 20)->unique();
            $table->string('matricule_national', 30)->nullable()->unique();
            $table->string('nom', 80);
            $table->string('prenoms', 120);
            $table->char('sexe', 1);
            $table->date('date_naissance');
            $table->string('lieu_naissance', 80)->nullable();
            $table->string('nationalite', 60);
            $table->string('photo_chemin')->nullable();
            $table->string('quartier', 80)->nullable();
            $table->boolean('droit_image')->default(false);
            // Chiffré ; visible par la direction et la vie scolaire seulement (RG-ELV-07).
            $table->text('sante')->nullable();
            $table->string('contact_urgence', 150)->nullable();
            $table->timestamps();
            $table->index(['nom', 'prenoms']);
            $table->index('date_naissance');
        });

        Schema::create('tuteurs', function (Blueprint $table) {
            $table->id();
            $table->string('civilite', 10)->nullable();
            $table->string('nom', 80);
            $table->string('prenoms', 120);
            // Un responsable est reconnu par son téléphone (CA-ELV-02).
            $table->string('telephone', 20)->unique();
            $table->string('telephone_2', 20)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('profession', 80)->nullable();
            $table->string('adresse')->nullable();
            $table->timestamps();
        });

        Schema::create('eleve_tuteur', function (Blueprint $table) {
            $table->id();
            $table->foreignId('eleve_id')->constrained('eleves')->restrictOnDelete();
            $table->foreignId('tuteur_id')->constrained('tuteurs')->restrictOnDelete();
            $table->string('lien', 20);
            $table->boolean('contact_prioritaire')->default(false);
            // 1 pour le contact prioritaire, NULL sinon : un seul par élève.
            $table->unsignedTinyInteger('prioritaire_unique')->nullable();
            $table->boolean('responsable_financier')->default(false);
            $table->boolean('recoit_sms')->default(true);
            $table->boolean('acces_portail')->default(false);
            $table->timestamps();
            $table->unique(['eleve_id', 'tuteur_id']);
            $table->unique(['eleve_id', 'prioritaire_unique']);
        });

        Schema::create('inscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('annee_scolaire_id')->constrained('annees_scolaires')->restrictOnDelete();
            $table->foreignId('eleve_id')->constrained('eleves')->restrictOnDelete();
            $table->foreignId('classe_id')->constrained('classes')->restrictOnDelete();
            $table->string('numero', 20);
            $table->string('type', 30);
            $table->string('statut_affectation', 20);
            $table->string('regime', 30);
            $table->boolean('redoublant')->default(false);
            $table->date('date_inscription');
            $table->string('ref_decision_affectation', 60)->nullable();
            $table->string('etat', 20);
            $table->date('date_depart')->nullable();
            $table->string('type_depart', 20)->nullable();
            $table->string('motif_depart')->nullable();
            $table->string('etablissement_accueil', 150)->nullable();
            // Copie du calcul « pièces requises − pièces fournies », pour les listes.
            $table->boolean('dossier_complet')->default(false);
            $table->foreignId('creee_par')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['eleve_id', 'annee_scolaire_id']);
            $table->unique(['entite_id', 'numero']);
            $table->index(['entite_id', 'annee_scolaire_id', 'classe_id', 'etat']);
        });

        Schema::create('inscription_option', function (Blueprint $table) {
            $table->foreignId('inscription_id')->constrained('inscriptions')->cascadeOnDelete();
            $table->foreignId('option_id')->constrained('options')->cascadeOnDelete();
            $table->primary(['inscription_id', 'option_id']);
        });

        // Pièces du dossier exigées, selon le cycle, le niveau, le type d'inscription ou le statut (ELV-05).
        Schema::create('pieces_requises', function (Blueprint $table) {
            $table->id();
            $table->string('libelle', 120);
            $table->foreignId('cycle_id')->nullable()->constrained('cycles')->restrictOnDelete();
            $table->foreignId('niveau_id')->nullable()->constrained('niveaux')->restrictOnDelete();
            $table->string('type_inscription', 30)->nullable();
            $table->string('statut_affectation', 20)->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('pieces_fournies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inscription_id')->constrained('inscriptions')->restrictOnDelete();
            $table->foreignId('piece_requise_id')->constrained('pieces_requises')->restrictOnDelete();
            $table->date('recue_le');
            $table->string('fichier_chemin')->nullable();
            $table->foreignId('recue_par')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['inscription_id', 'piece_requise_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pieces_fournies');
        Schema::dropIfExists('pieces_requises');
        Schema::dropIfExists('inscription_option');
        Schema::dropIfExists('inscriptions');
        Schema::dropIfExists('eleve_tuteur');
        Schema::dropIfExists('tuteurs');
        Schema::dropIfExists('eleves');
    }
};
