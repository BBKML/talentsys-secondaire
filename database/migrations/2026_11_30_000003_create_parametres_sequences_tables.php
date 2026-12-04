<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parametres', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->nullable()->constrained('entites')->restrictOnDelete();
            $table->string('cle', 100);
            $table->json('valeur');
            // NULL = paramètre du groupe ; la colonne générée rend l'unicité effective.
            $table->unsignedBigInteger('entite_cle')->storedAs('IFNULL(entite_id, 0)');
            $table->timestamps();
            $table->unique(['entite_cle', 'cle']);
        });

        Schema::create('sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->nullable()->constrained('entites')->restrictOnDelete();
            $table->string('cle', 50);
            $table->string('portee', 20);
            $table->unsignedBigInteger('valeur')->default(0);
            $table->unsignedBigInteger('entite_cle')->storedAs('IFNULL(entite_id, 0)');
            $table->timestamps();
            $table->unique(['entite_cle', 'cle', 'portee']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sequences');
        Schema::dropIfExists('parametres');
    }
};
