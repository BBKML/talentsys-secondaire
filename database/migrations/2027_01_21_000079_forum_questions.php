<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Forum, lot 2 (demande du responsable du 18/12/2026), migration additive.
 *
 * - `forum_questions` : un message posé comme une question (entraide sur un exercice) : sa matière, le
 *   cours ou l'exercice en ligne dont il part, « résolue » (par son auteur ou un modérateur) et la bonne
 *   réponse choisie par un modérateur. Une ligne par question, à côté de son message.
 * - `forum_messages.question_id` : la réponse fait partie du fil de cette question (réponse à la
 *   question ou à l'une de ses réponses) ; l'onglet « Questions » les retrouve sans lire tout le groupe.
 * - `forum_mentions` : les membres cités par « @Prénom Nom » dans un message : la pastille « @ » de la
 *   liste des groupes et la cloche du personnel.
 *
 * Tables enfants (sans entite_id) : lues par leur groupe ou leur message.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('forum_messages', function (Blueprint $table) {
            $table->foreignId('question_id')->nullable()->after('reponse_a_id')->constrained('forum_messages')->restrictOnDelete();
            $table->index(['question_id', 'id']);
        });

        Schema::create('forum_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->unique()->constrained('forum_messages')->restrictOnDelete();
            $table->foreignId('groupe_id')->constrained('forum_groupes')->restrictOnDelete();
            $table->foreignId('matiere_id')->nullable()->constrained('matieres')->restrictOnDelete();
            // Question posée depuis un cours ou un exercice d'entraînement de l'E-learning.
            $table->foreignId('cours_id')->nullable()->constrained('elearning_cours')->restrictOnDelete();
            $table->foreignId('exercice_id')->nullable()->constrained('elearning_exercices')->restrictOnDelete();
            $table->dateTime('resolue_le')->nullable();
            $table->foreignId('resolue_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('bonne_reponse_id')->nullable()->constrained('forum_messages')->restrictOnDelete();
            $table->foreignId('bonne_reponse_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['groupe_id', 'resolue_le']);
            $table->index(['groupe_id', 'matiere_id']);
        });

        Schema::create('forum_mentions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->constrained('forum_messages')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['message_id', 'user_id']);
            $table->index(['user_id', 'message_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('forum_mentions');
        Schema::dropIfExists('forum_questions');
        Schema::table('forum_messages', function (Blueprint $table) {
            $table->dropForeign(['question_id']);
            $table->dropIndex(['question_id', 'id']);
            $table->dropColumn('question_id');
        });
    }
};
