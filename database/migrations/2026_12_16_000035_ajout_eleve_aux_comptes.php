<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * POR-02 (v1.1) : compte du portail élève, relié à sa fiche. L'élève se connecte avec son
 * matricule et un code remis par l'établissement (décision du client du 04/12/2026) : un tel
 * compte n'a ni téléphone ni e-mail, la contrainte d'identifiant l'accepte désormais.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('eleve_id')->nullable()->unique()->after('tuteur_id')->constrained('eleves')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_identifiant_check');
        DB::statement('ALTER TABLE users ADD CONSTRAINT users_identifiant_check CHECK (telephone IS NOT NULL OR email IS NOT NULL OR eleve_id IS NOT NULL)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_identifiant_check');
        DB::statement('ALTER TABLE users ADD CONSTRAINT users_identifiant_check CHECK (telephone IS NOT NULL OR email IS NOT NULL)');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('eleve_id');
        });
    }
};
