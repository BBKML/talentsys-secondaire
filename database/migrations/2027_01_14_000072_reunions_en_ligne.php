<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Réunions en ligne (demande du responsable du 17/12/2026, sur le modèle de TalentSys Supérieur) :
 * chacun rejoint la réunion depuis son espace (administration, personnel, portail des parents),
 * dans une salle Jitsi Meet intégrée ou par le lien d'une autre plateforme. La première connexion
 * d'un participant est notée (présence en ligne).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reunions', function (Blueprint $table) {
            $table->boolean('en_ligne')->default(false)->after('lieu');
            // Durée prévue : la salle ferme 30 minutes après la fin prévue.
            $table->unsignedSmallInteger('duree_minutes')->default(60)->after('en_ligne');
            // Nom de la salle Jitsi, tiré au hasard (impossible à deviner), fixé à la programmation.
            $table->string('salle', 64)->nullable()->unique()->after('duree_minutes');
            // Lien d'une autre plateforme (Google Meet, Zoom, Teams…) ; vide : la salle intégrée.
            $table->string('lien_externe', 500)->nullable()->after('salle');
        });

        Schema::table('reunion_participants', function (Blueprint $table) {
            $table->dateTime('connecte_le')->nullable()->after('present');
        });
    }

    public function down(): void
    {
        Schema::table('reunion_participants', function (Blueprint $table) {
            $table->dropColumn('connecte_le');
        });
        Schema::table('reunions', function (Blueprint $table) {
            $table->dropUnique(['salle']);
            $table->dropColumn(['en_ligne', 'duree_minutes', 'salle', 'lien_externe']);
        });
    }
};
