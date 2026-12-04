<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Journal de tous les SMS et e-mails sortants (SOC-11), envoyés par la file d'attente.
        Schema::create('messages_sortants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->nullable()->constrained('entites')->restrictOnDelete();
            $table->string('canal', 10);
            $table->string('destinataire', 150);
            $table->string('sujet', 150)->nullable();
            $table->text('contenu');
            $table->unsignedTinyInteger('nb_sms')->nullable();
            $table->string('statut', 20);
            $table->unsignedTinyInteger('tentatives')->default(0);
            $table->text('derniere_erreur')->nullable();
            $table->string('ref_fournisseur', 100)->nullable();
            $table->string('origine_type', 100)->nullable();
            $table->unsignedBigInteger('origine_id')->nullable();
            $table->dateTime('envoye_le')->nullable();
            $table->timestamps();
            $table->index('statut');
            $table->index(['origine_type', 'origine_id']);
            $table->index('created_at');
        });

        Schema::create('modeles_message', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->nullable()->constrained('entites')->restrictOnDelete();
            $table->string('cle', 60);
            $table->string('canal', 10);
            $table->text('contenu');
            $table->boolean('actif')->default(true);
            $table->unsignedBigInteger('entite_cle')->storedAs('IFNULL(entite_id, 0)');
            $table->timestamps();
            $table->unique(['entite_cle', 'cle', 'canal']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('modeles_message');
        Schema::dropIfExists('messages_sortants');
    }
};
