<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S2-11 (Sprint 2.1) : le contact et le compte sont séparés. Deux responsables peuvent partager un
 * numéro (fiches distinctes) ; le compte de connexion reste unique par numéro (users.telephone).
 * - tuteurs.telephone : l'unicité devient un simple index de recherche ;
 * - tuteurs.telephone_etat / _confirme_le / _par : numéro confirmé avec la famille ou « à vérifier »
 *   (numéros recyclés) ; un numéro à vérifier ne reçoit aucun SMS automatique ;
 * - users.nom_famille : nom affiché d'un compte partagé (« KOUASSI Jean et KOUASSI Ama »),
 *   modifiable par le secrétariat (nom_famille_personnalise).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tuteurs', function (Blueprint $table) {
            $table->dropUnique('tuteurs_telephone_unique');
            $table->index('telephone');
            $table->string('telephone_etat', 20)->nullable()->after('telephone_2');
            $table->timestamp('telephone_confirme_le')->nullable()->after('telephone_etat');
            $table->foreignId('telephone_confirme_par')->nullable()->after('telephone_confirme_le')->constrained('users')->restrictOnDelete();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('nom_famille', 190)->nullable()->after('prenoms');
            $table->boolean('nom_famille_personnalise')->default(false)->after('nom_famille');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['nom_famille', 'nom_famille_personnalise']);
        });

        // Échoue si deux fiches partagent déjà un numéro : à fusionner d'abord.
        Schema::table('tuteurs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('telephone_confirme_par');
            $table->dropColumn(['telephone_etat', 'telephone_confirme_le']);
            $table->dropIndex(['telephone']);
            $table->unique('telephone');
        });
    }
};
