<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Une seule justification en ligne en attente par élève et par journée : un double envoi
 * du formulaire du portail (double clic, page rechargée) ne crée pas une seconde demande.
 * Colonne générée « un seul actif » (1 ou NULL), comme les sessions de caisse ouvertes.
 * Migration additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('demandes_justification', function (Blueprint $table) {
            $table->unsignedTinyInteger('en_attente_unique')->nullable()->storedAs("IF(statut = 'en_attente', 1, NULL)")->after('statut');
            $table->unique(['inscription_id', 'date_absence', 'en_attente_unique'], 'demandes_justification_en_attente_unique');
        });
    }

    public function down(): void
    {
        Schema::table('demandes_justification', function (Blueprint $table) {
            $table->dropUnique('demandes_justification_en_attente_unique');
            $table->dropColumn('en_attente_unique');
        });
    }
};
