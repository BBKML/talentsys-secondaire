<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ville de l'établissement (critique des documents du 20/12/2026), migration additive : les documents
 * signés portent « Fait à Abidjan, le … » et les courriers « Abidjan, le … ». Facultative : sans ville,
 * « Fait le … ».
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('entites', function (Blueprint $table) {
            $table->string('ville', 80)->nullable()->after('adresse');
        });
    }

    public function down(): void
    {
        Schema::table('entites', function (Blueprint $table) {
            $table->dropColumn('ville');
        });
    }
};
