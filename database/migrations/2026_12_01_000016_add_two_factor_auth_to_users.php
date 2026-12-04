<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('deux_facteurs_secret')->nullable();
            $table->text('deux_facteurs_codes')->nullable();
            $table->dateTime('deux_facteurs_active_le')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['deux_facteurs_secret', 'deux_facteurs_codes', 'deux_facteurs_active_le']);
        });
    }
};
