<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ETB-02 (v1.1, L8) : réunions, convocations, présences et procès-verbal. RG-ETB-03 : un PV validé
 * est figé ; une correction crée la version suivante (les PDF des versions précédentes restent).
 * CA-ETB-02 : un participant convoqué sans message (message_sortant_id vide) l'est sur papier.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reunions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            // parents | conseil_enseignement | personnel | ag_coges | autre
            $table->string('type', 30);
            $table->string('titre', 150);
            $table->dateTime('debut_le');
            $table->string('lieu', 120)->nullable();
            $table->text('ordre_du_jour')->nullable();
            // {classes: [ids], personnels: [ids]} : classes dont les parents, personnel convoqué.
            $table->json('cible')->nullable();
            // prevue | tenue | annulee
            $table->string('statut', 10);
            $table->dateTime('convoquee_le')->nullable();
            $table->text('pv_contenu')->nullable();
            $table->string('pv_chemin')->nullable();
            $table->unsignedTinyInteger('pv_version')->default(1);
            $table->dateTime('pv_valide_le')->nullable();
            $table->foreignId('pv_valide_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('pv_motif_correction')->nullable();
            $table->string('motif_annulation')->nullable();
            $table->foreignId('creee_par')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['entite_id', 'debut_le']);
        });

        Schema::create('reunion_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reunion_id')->constrained('reunions')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('tuteur_id')->nullable()->constrained('tuteurs')->restrictOnDelete();
            $table->foreignId('personnel_id')->nullable()->constrained('personnels')->restrictOnDelete();
            $table->foreignId('membre_coges_id')->nullable()->constrained('membres_coges')->restrictOnDelete();
            // Nom affiché (et élève concerné pour un parent), figé à la convocation.
            $table->string('nom', 200);
            $table->dateTime('convoque_le')->nullable();
            $table->foreignId('message_sortant_id')->nullable()->constrained('messages_sortants')->restrictOnDelete();
            $table->boolean('present')->nullable();
            $table->timestamps();
            $table->index('reunion_id');
        });

        Schema::table('budgets_coges', function (Blueprint $table) {
            // Assemblée générale du COGES qui a adopté le budget.
            $table->foreignId('reunion_id')->nullable()->after('adopte_le')->constrained('reunions')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('budgets_coges', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reunion_id');
        });
        Schema::dropIfExists('reunion_participants');
        Schema::dropIfExists('reunions');
    }
};
