<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2, module 4 (multi-campus) : campus siège, responsable de campus et trace de la
 * désactivation. Migration additive : le siège est d'abord l'entité la plus ancienne.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('entites', function (Blueprint $table) {
            // « Un seul siège » : 1 ou NULL, unique (convention du projet).
            $table->unsignedTinyInteger('siege_unique')->nullable()->unique()->after('actif');
            $table->foreignId('responsable_id')->nullable()->after('siege_unique')->constrained('users')->restrictOnDelete();
            $table->timestamp('desactivee_le')->nullable()->after('responsable_id');
            $table->foreignId('desactivee_par')->nullable()->after('desactivee_le')->constrained('users')->restrictOnDelete();
            $table->string('motif_desactivation', 255)->nullable()->after('desactivee_par');
        });

        $premiere = DB::table('entites')->orderBy('id')->value('id');
        if ($premiere !== null) {
            DB::table('entites')->where('id', $premiere)->update(['siege_unique' => 1]);
        }
    }

    public function down(): void
    {
        Schema::table('entites', function (Blueprint $table) {
            $table->dropConstrainedForeignId('desactivee_par');
            $table->dropConstrainedForeignId('responsable_id');
            $table->dropUnique(['siege_unique']);
            $table->dropColumn(['siege_unique', 'desactivee_le', 'motif_desactivation']);
        });
    }
};
