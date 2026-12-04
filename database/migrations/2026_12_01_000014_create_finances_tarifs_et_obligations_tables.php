<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Finances, première partie (FIN-01 à FIN-05) : types de frais, modes de paiement,
| grilles tarifaires, plans de paiement, obligations et échéances de chaque
| inscription, remises ; demandes de validation (RG-ROL-05) du socle.
| Montants en entiers dans l'unité de la devise (RG-FIN-01).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demandes_validation', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->string('type', 40);
            $table->string('sujet_type', 100);
            $table->unsignedBigInteger('sujet_id');
            $table->string('resume');
            $table->string('statut', 30);
            $table->foreignId('demandee_par')->constrained('users')->restrictOnDelete();
            // Toujours un autre compte que le demandeur (RG-ROL-05), contrôlé par le service.
            $table->foreignId('decidee_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('decidee_le')->nullable();
            $table->string('commentaire')->nullable();
            $table->timestamps();
            $table->index(['entite_id', 'statut']);
            $table->index(['sujet_type', 'sujet_id']);
        });

        Schema::create('types_frais', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('libelle', 80);
            $table->string('nature', 20);
            $table->boolean('obligatoire');
            $table->string('periodicite', 20);
            // Ordre d'imputation d'un encaissement (RG-FIN-05) : inscription d'abord.
            $table->unsignedSmallInteger('ordre_imputation');
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('modes_paiement', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('libelle', 40);
            $table->boolean('est_especes');
            // Hors espèces : référence obligatoire et unique pour le mode (RG-FIN-08).
            $table->boolean('reference_obligatoire');
            // Virement et chèque : banque et date de valeur (RG-FIN-08).
            $table->boolean('banque_obligatoire')->default(false);
            $table->unsignedTinyInteger('ordre');
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('grilles_tarifaires', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('annee_scolaire_id')->constrained('annees_scolaires')->restrictOnDelete();
            $table->foreignId('type_frais_id')->constrained('types_frais')->restrictOnDelete();
            // Critère vide = tous ; la ligne la plus précise s'applique (RG-FIN-02).
            $table->foreignId('niveau_id')->nullable()->constrained('niveaux')->restrictOnDelete();
            $table->foreignId('serie_id')->nullable()->constrained('series')->restrictOnDelete();
            $table->string('statut_affectation', 20)->nullable();
            $table->string('regime', 30)->nullable();
            $table->unsignedBigInteger('montant');
            $table->unsignedBigInteger('niveau_cle')->storedAs('IFNULL(niveau_id, 0)');
            $table->unsignedBigInteger('serie_cle')->storedAs('IFNULL(serie_id, 0)');
            $table->string('statut_cle', 20)->storedAs("IFNULL(statut_affectation, '*')");
            $table->string('regime_cle', 30)->storedAs("IFNULL(regime, '*')");
            $table->timestamps();
            $table->unique(['entite_id', 'annee_scolaire_id', 'type_frais_id', 'niveau_cle', 'serie_cle', 'statut_cle', 'regime_cle'], 'grilles_tarifaires_unicite');
        });

        Schema::create('plans_paiement', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('annee_scolaire_id')->constrained('annees_scolaires')->restrictOnDelete();
            $table->foreignId('type_frais_id')->constrained('types_frais')->restrictOnDelete();
            $table->foreignId('niveau_id')->nullable()->constrained('niveaux')->restrictOnDelete();
            $table->unsignedBigInteger('niveau_cle')->storedAs('IFNULL(niveau_id, 0)');
            $table->timestamps();
            $table->unique(['entite_id', 'annee_scolaire_id', 'type_frais_id', 'niveau_cle'], 'plans_paiement_unicite');
        });

        Schema::create('tranches_plan', function (Blueprint $table) {
            $table->id();
            // Configuration enfant du plan : supprimée avec lui.
            $table->foreignId('plan_paiement_id')->constrained('plans_paiement')->cascadeOnDelete();
            $table->unsignedTinyInteger('ordre');
            $table->string('libelle', 60);
            $table->date('date_limite');
            $table->decimal('pourcentage', 5, 2)->nullable();
            $table->unsignedBigInteger('montant')->nullable();
            $table->timestamps();
            $table->unique(['plan_paiement_id', 'ordre']);
        });

        Schema::create('obligations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('inscription_id')->constrained('inscriptions')->restrictOnDelete();
            $table->foreignId('type_frais_id')->constrained('types_frais')->restrictOnDelete();
            $table->string('libelle', 120);
            $table->unsignedBigInteger('montant_brut');
            $table->unsignedBigInteger('montant_remise')->default(0);
            $table->string('origine', 20);
            $table->string('etat', 20);
            $table->dateTime('annulee_le')->nullable();
            $table->string('motif_annulation')->nullable();
            $table->foreignId('creee_par')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index('inscription_id');
        });

        Schema::create('echeances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('obligation_id')->constrained('obligations')->restrictOnDelete();
            $table->unsignedTinyInteger('ordre');
            $table->string('libelle', 80);
            $table->date('date_limite');
            $table->unsignedBigInteger('montant');
            // Tenu par le service des encaissements (L3-b).
            $table->unsignedBigInteger('montant_regle')->default(0);
            // Part annulée au départ de l'élève (D11), rétablie s'il est réintégré.
            $table->unsignedBigInteger('montant_annule')->default(0);
            $table->string('etat', 20);
            $table->timestamps();
            $table->index('obligation_id');
            $table->index(['entite_id', 'etat', 'date_limite']);
        });

        Schema::create('remises', function (Blueprint $table) {
            $table->id();
            $table->foreignId('obligation_id')->constrained('obligations')->restrictOnDelete();
            $table->string('type', 20);
            $table->string('mode', 20);
            $table->decimal('valeur', 12, 2);
            $table->unsignedBigInteger('montant');
            $table->string('motif');
            $table->string('statut', 20);
            $table->foreignId('demande_validation_id')->nullable()->constrained('demandes_validation')->restrictOnDelete();
            $table->foreignId('creee_par')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index('obligation_id');
        });

        // Gardes en base : aucun montant ne dépasse ce qu'il complète.
        DB::statement('ALTER TABLE obligations ADD CONSTRAINT obligations_remise_max CHECK (montant_remise <= montant_brut)');
        DB::statement('ALTER TABLE echeances ADD CONSTRAINT echeances_regle_max CHECK (montant_regle + montant_annule <= montant)');
        DB::statement('ALTER TABLE tranches_plan ADD CONSTRAINT tranches_plan_valeur CHECK ((pourcentage IS NULL) <> (montant IS NULL))');
    }

    public function down(): void
    {
        Schema::dropIfExists('remises');
        Schema::dropIfExists('echeances');
        Schema::dropIfExists('obligations');
        Schema::dropIfExists('tranches_plan');
        Schema::dropIfExists('plans_paiement');
        Schema::dropIfExists('grilles_tarifaires');
        Schema::dropIfExists('modes_paiement');
        Schema::dropIfExists('types_frais');
        Schema::dropIfExists('demandes_validation');
    }
};
