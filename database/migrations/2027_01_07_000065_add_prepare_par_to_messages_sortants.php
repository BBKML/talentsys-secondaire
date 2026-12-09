<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S2-08 : un message WhatsApp est préparé par un utilisateur (lien wa.me) ; l'historique de
 * communication dit qui l'a préparé. Son envoi réel n'est pas vérifiable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages_sortants', function (Blueprint $table) {
            $table->foreignId('prepare_par')->nullable()->after('origine_id')->constrained('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('messages_sortants', function (Blueprint $table) {
            $table->dropConstrainedForeignId('prepare_par');
        });
    }
};
