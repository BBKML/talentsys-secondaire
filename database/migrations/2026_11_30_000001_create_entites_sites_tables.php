<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('entites', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('nom', 150);
            $table->string('sigle', 30)->nullable();
            $table->string('type', 30);
            $table->string('adresse')->nullable();
            $table->string('telephone', 20)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('numero_autorisation', 80)->nullable();
            $table->string('logo_chemin')->nullable();
            $table->string('cachet_chemin')->nullable();
            $table->string('signataire_nom', 120)->nullable();
            $table->string('signataire_titre', 80)->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('sites', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 120)->unique();
            $table->string('adresse')->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sites');
        Schema::dropIfExists('entites');
    }
};
