<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * GES-06 (v1.1, L9) : contrats du personnel (permanent, temporaire, vacation), un seul actif par
 * personne et par établissement. GES-07 et GES-08 : fiches et bulletins de paie ; RG-GES-05 : un
 * bulletin validé est figé (PDF et empreinte), une correction crée un bulletin rectificatif.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contrats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('personnel_id')->constrained('personnels')->restrictOnDelete();
            // permanent | temporaire | vacation
            $table->string('type', 20);
            $table->date('date_debut');
            $table->date('date_fin')->nullable();
            $table->unsignedBigInteger('salaire_base')->nullable();
            $table->unsignedBigInteger('taux_horaire')->nullable();
            $table->string('numero_cnps', 30)->nullable();
            $table->date('declare_cnps_le')->nullable();
            $table->string('piece_chemin')->nullable();
            // actif | termine | resilie
            $table->string('statut', 10);
            $table->unsignedTinyInteger('actif_unique')->nullable()->storedAs("IF(statut = 'actif', 1, NULL)");
            $table->date('cloture_le')->nullable();
            $table->string('motif_fin')->nullable();
            $table->foreignId('cloture_par')->nullable()->constrained('users')->restrictOnDelete();
            // Alerte « fin dans 30 jours » envoyée une seule fois.
            $table->dateTime('alerte_envoyee_le')->nullable();
            $table->foreignId('saisi_par')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['entite_id', 'personnel_id', 'actif_unique'], 'contrats_un_actif');
            $table->index(['personnel_id', 'statut']);
            $table->index(['entite_id', 'date_fin']);
        });

        Schema::create('bulletins_paie', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('personnel_id')->constrained('personnels')->restrictOnDelete();
            $table->foreignId('contrat_id')->constrained('contrats')->restrictOnDelete();
            $table->char('mois', 7);
            // Vacataires : heures effectuées du mois (ENS-04).
            $table->decimal('heures', 6, 2)->nullable();
            $table->unsignedBigInteger('brut');
            // Détail figé à la validation : taux, retenues, primes, cotisations, impôt.
            $table->json('elements');
            $table->unsignedBigInteger('net');
            $table->unsignedTinyInteger('version')->default(1);
            $table->foreignId('remplace_id')->nullable()->constrained('bulletins_paie')->restrictOnDelete();
            $table->string('motif_rectification')->nullable();
            // brouillon | valide | paye | remplace
            $table->string('statut', 10);
            $table->foreignId('depense_id')->nullable()->constrained('depenses')->restrictOnDelete();
            $table->string('pdf_chemin')->nullable();
            $table->char('empreinte_sha256', 64)->nullable();
            $table->foreignId('prepare_par')->constrained('users')->restrictOnDelete();
            $table->foreignId('valide_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('valide_le')->nullable();
            $table->timestamps();
            $table->unique(['entite_id', 'personnel_id', 'mois', 'version'], 'bulletins_paie_version_unique');
            $table->index(['entite_id', 'mois']);
        });

        DB::statement("ALTER TABLE contrats ADD CONSTRAINT contrats_type CHECK (type IN ('permanent', 'temporaire', 'vacation'))");
        DB::statement("ALTER TABLE contrats ADD CONSTRAINT contrats_statut CHECK (statut IN ('actif', 'termine', 'resilie'))");
        DB::statement("ALTER TABLE bulletins_paie ADD CONSTRAINT bulletins_paie_statut CHECK (statut IN ('brouillon', 'valide', 'paye', 'remplace'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('bulletins_paie');
        Schema::dropIfExists('contrats');
    }
};
