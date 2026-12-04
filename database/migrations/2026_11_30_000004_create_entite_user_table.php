<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('entite_user', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('entite_id')->constrained('entites')->cascadeOnDelete();
            $table->primary(['user_id', 'entite_id']);
        });

        // Les attributions de rôles et de permissions se font par entité (spatie, mode « équipes »).
        Schema::table('model_has_roles', function (Blueprint $table) {
            $table->foreign('entite_id')->references('id')->on('entites')->restrictOnDelete();
        });
        Schema::table('model_has_permissions', function (Blueprint $table) {
            $table->foreign('entite_id')->references('id')->on('entites')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('model_has_permissions', fn (Blueprint $table) => $table->dropForeign(['entite_id']));
        Schema::table('model_has_roles', fn (Blueprint $table) => $table->dropForeign(['entite_id']));
        Schema::dropIfExists('entite_user');
    }
};
