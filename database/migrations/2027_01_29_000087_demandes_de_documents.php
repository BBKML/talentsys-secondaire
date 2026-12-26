<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * « Demander un document » depuis le portail (lot 4 du 24/12/2026) : le parent, ou l'élève pour les
 * documents simples, demande un certificat, une attestation ou un autre document ; le secrétariat le
 * prépare, puis la famille le télécharge ou vient le retirer. Une seule demande en cours par document
 * du registre (colonne « un seul actif » ; « autre » en est exclu, il peut y en avoir plusieurs). Le
 * mode de remise, les frais et la date annoncée sont ceux du jour de la demande. Les réglages de
 * l'établissement vont dans `parametres` (clé documents.demandes_en_ligne). Migration additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demandes_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('inscription_id')->constrained('inscriptions')->restrictOnDelete();
            // Valeur de TypeDocument, ou « autre » (précisé par la famille).
            $table->string('type', 40);
            $table->string('precision', 160)->nullable();
            $table->string('usage', 160)->nullable();
            // recue | en_preparation | prete | remise | refusee | retiree
            $table->string('statut', 20)->default('recue');
            $table->unsignedTinyInteger('en_cours_unique')->nullable()
                ->storedAs("IF(statut IN ('recue', 'en_preparation', 'prete') AND type <> 'autre', 1, NULL)");
            // telechargement | retrait
            $table->string('mode', 20);
            $table->unsignedBigInteger('montant')->default(0);
            $table->dateTime('prevue_le');
            $table->foreignId('demandee_par')->constrained('users')->restrictOnDelete();
            $table->dateTime('demandee_le');
            $table->foreignId('traitee_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('preparee_le')->nullable();
            $table->dateTime('prete_le')->nullable();
            $table->dateTime('remise_le')->nullable();
            $table->dateTime('refusee_le')->nullable();
            $table->dateTime('retiree_le')->nullable();
            $table->string('motif_refus')->nullable();
            $table->foreignId('document_delivre_id')->nullable()->constrained('documents_delivres')->restrictOnDelete();
            $table->timestamps();
            $table->index(['entite_id', 'statut', 'demandee_le']);
            $table->unique(['inscription_id', 'type', 'en_cours_unique'], 'demandes_documents_en_cours_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demandes_documents');
    }
};
