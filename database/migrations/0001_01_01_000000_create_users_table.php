<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Table unique des comptes (architecture §5). Les liens vers les fiches
     * personnel, tuteur et élève sont ajoutés par les migrations des lots L1 et L2.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 80);
            $table->string('prenoms', 120);
            $table->string('telephone', 20)->nullable()->unique();
            $table->string('email', 150)->nullable()->unique();
            $table->string('password');
            $table->boolean('actif')->default(true);
            $table->boolean('doit_changer_mdp')->default(true);
            $table->unsignedSmallInteger('echecs_connexion')->default(0);
            $table->dateTime('verrouille_jusqu_au')->nullable();
            $table->dateTime('derniere_connexion_le')->nullable();
            $table->json('preferences')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        DB::statement('ALTER TABLE users ADD CONSTRAINT users_identifiant_check CHECK (telephone IS NOT NULL OR email IS NOT NULL)');

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }
};
