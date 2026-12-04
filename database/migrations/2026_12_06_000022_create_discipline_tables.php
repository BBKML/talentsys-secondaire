<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Lot L5-b : sanctions (VIE-06), conseil de discipline (VIE-07). Les élèves à risque
| (VIE-08) se calculent à la demande : pas de table.
*/
return new class extends Migration
{
    public function up(): void
    {
        // Types et motifs, communs au groupe (référentiels modifiables).
        Schema::create('types_sanction', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('libelle', 80);
            // 1 (avertissement) à 4 (exclusion définitive).
            $table->unsignedTinyInteger('gravite');
            // Prononcée seulement après la validation du directeur (exclusions).
            $table->boolean('validation_direction')->default(false);
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('motifs_disciplinaires', function (Blueprint $table) {
            $table->id();
            $table->string('libelle', 80)->unique();
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('sanctions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('inscription_id')->constrained('inscriptions')->restrictOnDelete();
            $table->foreignId('type_sanction_id')->constrained('types_sanction')->restrictOnDelete();
            $table->foreignId('motif_disciplinaire_id')->constrained('motifs_disciplinaires')->restrictOnDelete();
            $table->text('description')->nullable();
            $table->date('date_faits');
            // Exclusion temporaire : période d'exclusion.
            $table->date('date_debut')->nullable();
            $table->date('date_fin')->nullable();
            // proposee | en_attente | prononcee | refusee | annulee
            $table->string('statut', 20);
            // Proposition d'un enseignant (matrice §3), reprise par la vie scolaire.
            $table->foreignId('proposee_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('decidee_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('prononcee_le')->nullable();
            $table->foreignId('demande_validation_id')->nullable()->constrained('demandes_validation')->restrictOnDelete();
            $table->dateTime('parent_notifie_le')->nullable();
            $table->foreignId('annulee_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('annulee_le')->nullable();
            $table->string('motif_annulation')->nullable();
            $table->timestamps();
            $table->index('inscription_id');
            $table->index(['entite_id', 'statut']);
        });

        Schema::create('conseils_discipline', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('inscription_id')->constrained('inscriptions')->restrictOnDelete();
            $table->foreignId('motif_disciplinaire_id')->constrained('motifs_disciplinaires')->restrictOnDelete();
            // Les faits reprochés, repris sur la convocation et le procès-verbal.
            $table->text('faits');
            $table->dateTime('date_seance');
            // Liste des membres : [{nom, qualite}].
            $table->json('membres');
            $table->text('decision')->nullable();
            $table->foreignId('sanction_id')->nullable()->constrained('sanctions')->restrictOnDelete();
            // convoque | tenu | annule
            $table->string('statut', 20);
            $table->foreignId('convoque_par')->constrained('users')->restrictOnDelete();
            $table->dateTime('parent_convoque_le')->nullable();
            $table->dateTime('tenu_le')->nullable();
            $table->string('motif_annulation')->nullable();
            $table->timestamps();
            $table->index(['entite_id', 'statut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conseils_discipline');
        Schema::dropIfExists('sanctions');
        Schema::dropIfExists('motifs_disciplinaires');
        Schema::dropIfExists('types_sanction');
    }
};
