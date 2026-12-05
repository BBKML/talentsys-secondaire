<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** §8 (C-3) : date d'anonymisation des anciens élèves et de leurs responsables. Migration additive. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('eleves', function (Blueprint $table) {
            $table->timestamp('anonymise_le')->nullable()->after('contact_urgence');
        });
        Schema::table('tuteurs', function (Blueprint $table) {
            $table->timestamp('anonymise_le')->nullable()->after('adresse');
        });
    }

    public function down(): void
    {
        Schema::table('tuteurs', fn (Blueprint $table) => $table->dropColumn('anonymise_le'));
        Schema::table('eleves', fn (Blueprint $table) => $table->dropColumn('anonymise_le'));
    }
};
