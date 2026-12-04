<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Conseil de classe, étape CC-4 : rédaction du procès-verbal par le secrétaire de séance, soumission
| au président, vérification (renvoi motivé ou validation officielle), archivage. Le PDF validé est
| conservé avec son empreinte ; une correction exceptionnelle produit une nouvelle version, l'ancienne
| reste sur le disque et le journal d'audit garde l'auteur, la date et le motif.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conseils_classe', function (Blueprint $table) {
            $table->dateTime('pv_soumis_le')->nullable();
            $table->foreignId('pv_soumis_par')->nullable()->constrained('users')->restrictOnDelete();
            // Remarque du président quand il renvoie le procès-verbal au secrétaire.
            $table->string('pv_retour', 500)->nullable();
            $table->dateTime('pv_valide_le')->nullable();
            $table->foreignId('pv_valide_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedSmallInteger('pv_version')->default(0);
            $table->string('pv_empreinte', 64)->nullable();
            $table->dateTime('archive_le')->nullable();
            $table->foreignId('archive_par')->nullable()->constrained('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('conseils_classe', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pv_soumis_par');
            $table->dropConstrainedForeignId('pv_valide_par');
            $table->dropConstrainedForeignId('archive_par');
            $table->dropColumn(['pv_soumis_le', 'pv_retour', 'pv_valide_le', 'pv_version', 'pv_empreinte', 'archive_le']);
        });
    }
};
