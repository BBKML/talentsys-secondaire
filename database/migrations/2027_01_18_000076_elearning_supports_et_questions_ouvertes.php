<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * E-learning, deuxième version (demande du 18/12/2026) :
 * - un cours porte plusieurs supports (fichiers PDF, image, son, vidéo, et liens) : table
 *   `elearning_supports`, qui reprend le fichier et le lien des cours déjà publiés (les colonnes du
 *   cours restent, vides, migrations additives) ;
 * - une question a un type (choix, réponse courte, nombre, rédaction), un barème en points, une image
 *   facultative et, pour un nombre, un écart accepté ; les réponses attendues d'une réponse courte ou
 *   d'un nombre sont des lignes de `elearning_choix` (justes) ;
 * - chaque question d'un essai a sa correction (`elearning_corrections`) : la réponse écrite, les points
 *   obtenus (vides tant que l'enseignant n'a pas corrigé une rédaction) et son commentaire ; l'essai a
 *   ses points, son total et sa date de correction ; sa note reste vide tant qu'il attend.
 * Les essais déjà faits (QCM, un point par question) sont repris tels quels.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('elearning_supports', function (Blueprint $table) {
            $table->id();
            // Table enfant : lue par son cours.
            $table->foreignId('cours_id')->constrained('elearning_cours')->restrictOnDelete();
            $table->unsignedSmallInteger('ordre');
            $table->string('titre', 150)->nullable();
            $table->string('fichier_chemin', 255)->nullable();
            $table->string('fichier_nom', 160)->nullable();
            $table->unsignedInteger('fichier_taille')->nullable();
            $table->string('fichier_type', 60)->nullable();
            $table->string('lien', 500)->nullable();
            $table->timestamps();
            $table->index(['cours_id', 'ordre']);
        });

        $maintenant = now();
        foreach (DB::table('elearning_cours')->where(fn ($q) => $q->whereNotNull('fichier_chemin')->orWhereNotNull('lien'))->orderBy('id')->get() as $cours) {
            $ordre = 0;
            if ($cours->fichier_chemin !== null) {
                DB::table('elearning_supports')->insert(['cours_id' => $cours->id, 'ordre' => ++$ordre, 'fichier_chemin' => $cours->fichier_chemin,
                    'fichier_nom' => $cours->fichier_nom, 'fichier_taille' => $cours->fichier_taille, 'fichier_type' => $cours->fichier_type,
                    'created_at' => $maintenant, 'updated_at' => $maintenant]);
            }
            if ($cours->lien !== null) {
                DB::table('elearning_supports')->insert(['cours_id' => $cours->id, 'ordre' => ++$ordre, 'lien' => $cours->lien,
                    'created_at' => $maintenant, 'updated_at' => $maintenant]);
            }
        }
        DB::table('elearning_cours')->update(['fichier_chemin' => null, 'fichier_nom' => null, 'fichier_taille' => null, 'fichier_type' => null, 'lien' => null]);

        Schema::table('elearning_questions', function (Blueprint $table) {
            // choix, courte (réponse courte), nombre, redaction.
            $table->string('type', 20)->default('choix')->after('ordre');
            $table->decimal('points', 5, 2)->default(1)->after('type');
            // Nombre : écart accepté autour de la réponse attendue (vide = valeur exacte).
            $table->decimal('tolerance', 12, 4)->nullable()->after('points');
            $table->string('image_chemin', 255)->nullable();
            $table->string('image_nom', 160)->nullable();
            $table->unsignedInteger('image_taille')->nullable();
            $table->string('image_type', 60)->nullable();
        });

        Schema::table('elearning_tentatives', function (Blueprint $table) {
            $table->decimal('note', 4, 2)->nullable()->change();
            $table->decimal('points', 7, 2)->nullable()->after('total');
            $table->decimal('points_total', 7, 2)->default(0)->after('points');
            // Vide tant qu'une rédaction attend la correction de l'enseignant.
            $table->dateTime('corrigee_le')->nullable()->after('note');
        });
        DB::table('elearning_tentatives')->update([
            'points' => DB::raw('bonnes'), 'points_total' => DB::raw('total'), 'corrigee_le' => DB::raw('created_at'),
        ]);

        Schema::create('elearning_corrections', function (Blueprint $table) {
            $table->id();
            // Table enfant : lue par son essai.
            $table->foreignId('tentative_id')->constrained('elearning_tentatives')->restrictOnDelete();
            $table->foreignId('question_id')->constrained('elearning_questions')->restrictOnDelete();
            // Réponse écrite (réponse courte, nombre, rédaction) ; vide pour un choix multiple.
            $table->text('texte')->nullable();
            // Vide : à corriger par l'enseignant.
            $table->decimal('points', 5, 2)->nullable();
            $table->text('commentaire')->nullable();
            $table->foreignId('corrige_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('corrige_le')->nullable();
            $table->timestamps();
            $table->unique(['tentative_id', 'question_id']);
        });

        // Essais déjà faits : un point par question juste (toutes les cases justes, et elles seules).
        $justes = DB::table('elearning_choix')->where('correct', true)->get(['id', 'question_id'])->groupBy('question_id')
            ->map(fn ($lignes) => $lignes->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all());
        foreach (DB::table('elearning_tentatives')->orderBy('id')->get(['id', 'exercice_id', 'created_at']) as $tentative) {
            $cochees = DB::table('elearning_reponses')->where('tentative_id', $tentative->id)->get(['question_id', 'choix_id'])->groupBy('question_id')
                ->map(fn ($lignes) => $lignes->pluck('choix_id')->map(fn ($id) => (int) $id)->sort()->values()->all());
            foreach (DB::table('elearning_questions')->where('exercice_id', $tentative->exercice_id)->pluck('id') as $questionId) {
                DB::table('elearning_corrections')->insert([
                    'tentative_id' => $tentative->id, 'question_id' => $questionId,
                    'points' => ($cochees->get($questionId, []) === $justes->get($questionId, [])) ? 1 : 0,
                    'corrige_le' => $tentative->created_at, 'created_at' => $maintenant, 'updated_at' => $maintenant,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('elearning_corrections');
        Schema::table('elearning_tentatives', function (Blueprint $table) {
            $table->dropColumn(['points', 'points_total', 'corrigee_le']);
        });
        Schema::table('elearning_questions', function (Blueprint $table) {
            $table->dropColumn(['type', 'points', 'tolerance', 'image_chemin', 'image_nom', 'image_taille', 'image_type']);
        });
        Schema::dropIfExists('elearning_supports');
    }
};
