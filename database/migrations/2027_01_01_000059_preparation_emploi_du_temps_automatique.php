<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Génération automatique des emplois du temps, lot EDT-A (cahier des charges v4, § 2.3,
 * migrations M1, M2 et M4 à M8). Migration additive : aucune donnée n'est supprimée ni
 * réécrite. Les volumes déjà saisis prennent le statut « à valider » et la source
 * « Saisie antérieure » ; salles à 1 classe simultanée, classes au rythme « journée »,
 * cours non épinglés.
 */
return new class extends Migration
{
    public function up(): void
    {
        // M1 — Indisponibilités du personnel, en heures (les créneaux diffèrent d'un campus à l'autre).
        // Donnée de groupe, sans entite_id, comme le personnel.
        Schema::create('indisponibilites_personnel', function (Blueprint $table) {
            $table->id();
            $table->foreignId('personnel_id')->constrained('personnels')->restrictOnDelete();
            $table->foreignId('annee_scolaire_id')->constrained('annees_scolaires')->restrictOnDelete();
            $table->unsignedTinyInteger('jour');
            $table->time('heure_debut');
            $table->time('heure_fin');
            $table->string('niveau', 12);
            $table->string('motif', 200)->nullable();
            $table->foreignId('saisie_par')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['personnel_id', 'annee_scolaire_id']);
        });

        // M2 — Temps de trajet entre deux campus (une ligne par paire, campus A < campus B).
        Schema::create('trajets_campus', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_a_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('entite_b_id')->constrained('entites')->restrictOnDelete();
            $table->unsignedSmallInteger('minutes');
            $table->timestamps();
            $table->unique(['entite_a_id', 'entite_b_id']);
        });

        // M4 — Source et validation des volumes, règles des matières.
        Schema::table('programmes', function (Blueprint $table) {
            $table->string('volume_source', 200)->nullable()->after('volume_horaire');
            $table->string('volume_statut', 12)->default('a_valider')->after('volume_source');
            $table->dateTime('volume_valide_le')->nullable()->after('volume_statut');
            $table->foreignId('volume_valide_par')->nullable()->after('volume_valide_le')->constrained('users')->restrictOnDelete();
            $table->string('decoupage', 20)->nullable()->after('volume_valide_par');
            $table->unsignedTinyInteger('heures_max_jour')->nullable()->after('decoupage');
            $table->string('type_salle', 30)->nullable()->after('heures_max_jour');
            $table->string('moment_prefere', 20)->nullable()->after('type_salle');
        });

        // M5 — Le volume propre à une classe se valide comme les autres.
        Schema::table('affectations_enseignement', function (Blueprint $table) {
            $table->string('volume_source', 200)->nullable()->after('volume_horaire');
            $table->string('volume_statut', 12)->default('a_valider')->after('volume_source');
            $table->dateTime('volume_valide_le')->nullable()->after('volume_statut');
            $table->foreignId('volume_valide_par')->nullable()->after('volume_valide_le')->constrained('users')->restrictOnDelete();
        });

        // M6 — Nombre de classes qu'une salle accueille en même temps (terrain d'EPS…).
        Schema::table('salles', function (Blueprint $table) {
            $table->unsignedTinyInteger('classes_simultanees')->default(1)->after('type');
        });

        // M7 — Rythme de la classe (double vacation).
        Schema::table('classes', function (Blueprint $table) {
            $table->string('rythme', 12)->default('journee')->after('salle_id');
        });

        // M8 — Cours à ne pas déplacer par le calcul.
        Schema::table('cours_planifies', function (Blueprint $table) {
            $table->boolean('epingle')->default(false)->after('semaine');
        });

        DB::table('programmes')->whereNotNull('volume_horaire')->update(['volume_source' => 'Saisie antérieure']);
        DB::table('affectations_enseignement')->whereNotNull('volume_horaire')->update(['volume_source' => 'Saisie antérieure']);
    }

    public function down(): void
    {
        Schema::table('cours_planifies', fn (Blueprint $table) => $table->dropColumn('epingle'));
        Schema::table('classes', fn (Blueprint $table) => $table->dropColumn('rythme'));
        Schema::table('salles', fn (Blueprint $table) => $table->dropColumn('classes_simultanees'));
        Schema::table('affectations_enseignement', function (Blueprint $table) {
            $table->dropConstrainedForeignId('volume_valide_par');
            $table->dropColumn(['volume_source', 'volume_statut', 'volume_valide_le']);
        });
        Schema::table('programmes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('volume_valide_par');
            $table->dropColumn(['volume_source', 'volume_statut', 'volume_valide_le', 'decoupage', 'heures_max_jour', 'type_salle', 'moment_prefere']);
        });
        Schema::dropIfExists('trajets_campus');
        Schema::dropIfExists('indisponibilites_personnel');
    }
};
