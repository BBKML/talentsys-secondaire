<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Signatures des documents (demande du responsable du 17/12/2026, sur le modèle de TalentSys
 * Supérieur) : chaque campus enregistre ses signataires (nom, fonction, image de la signature,
 * délégation du chef d'établissement) et dit qui signe chaque document que l'établissement signe.
 * Un document n'a qu'un signataire par campus (clé unique). Une signature ne s'efface pas : elle
 * se désactive et n'est alors plus imprimée.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('signatures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->string('nom', 120);
            // Telle qu'elle s'imprime : « Le Proviseur », « Le Censeur »…
            $table->string('fonction', 120);
            // Imprime « Pour le chef d'établissement et par délégation » au-dessus de la fonction.
            $table->boolean('par_delegation')->default(false);
            // Image PNG hors du dossier public (disque local), jamais téléchargeable telle quelle.
            $table->string('image_chemin', 255);
            $table->boolean('actif')->default(true);
            $table->foreignId('cree_par')->constrained('users')->restrictOnDelete();
            $table->foreignId('modifie_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['entite_id', 'actif']);
        });

        Schema::create('signatures_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            // App\Domaine\Socle\Enums\DocumentSigne.
            $table->string('document', 40);
            $table->foreignId('signature_id')->constrained('signatures')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['entite_id', 'document']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('signatures_documents');
        Schema::dropIfExists('signatures');
    }
};
