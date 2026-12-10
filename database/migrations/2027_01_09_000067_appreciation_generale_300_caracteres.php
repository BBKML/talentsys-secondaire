<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Appréciation générale du conseil : 300 caractères au plus (au lieu de 255). Élargissement de la
 * colonne, sans perte : les appréciations existantes restent telles quelles. L'appréciation par
 * matière reste limitée à 255 caractères par le service (Appreciations::LONGUEUR_MAX).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appreciations', function (Blueprint $table) {
            $table->string('texte', 300)->change();
        });
    }

    public function down(): void
    {
        Schema::table('appreciations', function (Blueprint $table) {
            $table->string('texte', 255)->change();
        });
    }
};
