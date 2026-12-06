<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2, module 8 : un lien sert à activer un compte (invitation, portail) ou à réinitialiser
 * un mot de passe oublié. Migration additive : les liens existants sont des activations.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jetons_activation', function (Blueprint $table) {
            $table->string('nature', 20)->default('activation')->after('empreinte');
        });
    }

    public function down(): void
    {
        Schema::table('jetons_activation', fn (Blueprint $table) => $table->dropColumn('nature'));
    }
};
