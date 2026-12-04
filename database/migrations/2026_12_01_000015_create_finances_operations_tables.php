<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sessions_caisse', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('caissier_id')->constrained('users')->restrictOnDelete();
            $table->dateTime('ouverte_le');
            $table->unsignedBigInteger('fond_initial');
            $table->dateTime('cloturee_le')->nullable();
            $table->unsignedTinyInteger('ouverte_unique')->nullable()->storedAs('IF(cloturee_le IS NULL, 1, NULL)');
            $table->unsignedBigInteger('especes_attendues')->nullable();
            $table->unsignedBigInteger('especes_comptees')->nullable();
            $table->bigInteger('ecart')->nullable();
            $table->string('commentaire_ecart', 255)->nullable();
            $table->json('billetage')->nullable();
            $table->timestamps();
            $table->unique(['caissier_id', 'ouverte_unique'], 'sessions_caisse_ouverte_unique');
            $table->index(['entite_id', 'ouverte_le']);
        });

        Schema::create('encaissements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('session_caisse_id')->constrained('sessions_caisse')->restrictOnDelete();
            $table->foreignId('inscription_id')->constrained('inscriptions')->restrictOnDelete();
            $table->string('numero_recu', 30);
            $table->foreignId('mode_paiement_id')->constrained('modes_paiement')->restrictOnDelete();
            $table->string('reference_externe', 60)->nullable();
            $table->string('banque', 100)->nullable();
            $table->date('date_valeur')->nullable();
            $table->unsignedBigInteger('montant');
            $table->string('paye_par', 150)->nullable();
            $table->dateTime('encaisse_le');
            $table->foreignId('caissier_id')->constrained('users')->restrictOnDelete();
            $table->uuid('cle_idempotence')->unique();
            $table->string('statut', 20);
            $table->dateTime('annule_le')->nullable();
            $table->foreignId('annule_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('motif_annulation', 255)->nullable();
            $table->foreignId('demande_validation_id')->nullable()->constrained('demandes_validation')->restrictOnDelete();
            // Première impression du reçu : toute impression suivante porte « DUPLICATA » (FIN-07).
            $table->dateTime('premiere_impression_le')->nullable();
            $table->timestamps();
            $table->unique(['entite_id', 'numero_recu'], 'encaissements_numero_recu_unique');
            $table->unique(['mode_paiement_id', 'reference_externe'], 'encaissements_reference_unique');
            $table->index(['entite_id', 'encaisse_le']);
            $table->index('inscription_id');
            $table->index('session_caisse_id');
        });

        Schema::create('allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('encaissement_id')->constrained('encaissements')->restrictOnDelete();
            $table->foreignId('echeance_id')->constrained('echeances')->restrictOnDelete();
            $table->unsignedBigInteger('montant');
            $table->timestamps();
            $table->unique(['encaissement_id', 'echeance_id']);
            $table->index('echeance_id');
        });

        Schema::create('categories_depense', function (Blueprint $table) {
            $table->id();
            $table->string('libelle', 80)->unique();
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('depenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('categorie_depense_id')->constrained('categories_depense')->restrictOnDelete();
            $table->string('libelle', 150);
            $table->string('beneficiaire', 150);
            $table->unsignedBigInteger('montant');
            $table->string('mode_reglement', 20);
            $table->foreignId('session_caisse_id')->nullable()->constrained('sessions_caisse')->restrictOnDelete();
            $table->string('piece_chemin')->nullable();
            $table->date('date_depense');
            $table->string('statut', 20);
            $table->foreignId('demande_validation_id')->nullable()->constrained('demandes_validation')->restrictOnDelete();
            $table->foreignId('saisie_par')->constrained('users')->restrictOnDelete();
            $table->foreignId('validee_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('payee_le')->nullable();
            $table->timestamps();
            $table->index(['entite_id', 'statut', 'date_depense']);
        });

        Schema::create('mouvements_caisse', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_caisse_id')->constrained('sessions_caisse')->restrictOnDelete();
            $table->string('type', 20);
            $table->foreignId('mode_paiement_id')->constrained('modes_paiement')->restrictOnDelete();
            $table->bigInteger('montant');
            $table->foreignId('encaissement_id')->nullable()->constrained('encaissements')->restrictOnDelete();
            $table->foreignId('depense_id')->nullable()->constrained('depenses')->restrictOnDelete();
            $table->dateTime('survenu_le');
            $table->timestamps();
            $table->index(['session_caisse_id', 'mode_paiement_id']);
        });

        Schema::create('relances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('inscription_id')->constrained('inscriptions')->restrictOnDelete();
            $table->string('canal', 10);
            $table->unsignedBigInteger('montant_du');
            $table->foreignId('message_sortant_id')->nullable()->constrained('messages_sortants')->restrictOnDelete();
            $table->foreignId('creee_par')->constrained('users')->restrictOnDelete();
            $table->dateTime('cree_le');
            $table->timestamps();
            $table->index(['entite_id', 'inscription_id', 'cree_le']);
        });

        DB::statement('ALTER TABLE encaissements ADD CONSTRAINT encaissements_montant_positif CHECK (montant > 0)');
        DB::statement('ALTER TABLE allocations ADD CONSTRAINT allocations_montant_positif CHECK (montant > 0)');
        DB::statement('ALTER TABLE depenses ADD CONSTRAINT depenses_montant_positif CHECK (montant > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('relances');
        Schema::dropIfExists('mouvements_caisse');
        Schema::dropIfExists('depenses');
        Schema::dropIfExists('categories_depense');
        Schema::dropIfExists('allocations');
        Schema::dropIfExists('encaissements');
        Schema::dropIfExists('sessions_caisse');
    }
};
