<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nouveaux accès envoyés par e-mail après une réinitialisation (demande du client du 17/12/2026) :
 * le mot de passe temporaire n'est jamais écrit dans le texte du message. Il est gardé chiffré
 * (clé APP_KEY) dans `secret`, placé dans l'e-mail au moment de l'envoi, puis effacé dès que le
 * message est parti. Migration additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages_sortants', function (Blueprint $table) {
            $table->text('secret')->nullable()->after('contenu');
        });
    }

    public function down(): void
    {
        Schema::table('messages_sortants', function (Blueprint $table) {
            $table->dropColumn('secret');
        });
    }
};
