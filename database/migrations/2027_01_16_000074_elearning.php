<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * E-learning (demande du responsable du 17/12/2026, d'après le module de TalentSys Supérieur, réduit à
 * l'essentiel pour un collège ou un lycée) : cours en ligne publiés par l'enseignant pour ses classes
 * (texte, fichier lisible dans la plateforme, lien vidéo), et exercices QCM corrigés automatiquement,
 * faits depuis le portail. Rien ne s'efface : un cours ou un exercice se retire du portail (date,
 * auteur) ; les essais des élèves restent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('elearning_cours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('annee_scolaire_id')->constrained('annees_scolaires')->restrictOnDelete();
            $table->foreignId('matiere_id')->constrained('matieres')->restrictOnDelete();
            $table->foreignId('niveau_id')->constrained('niveaux')->restrictOnDelete();
            // Leçon de la progression (cahier de textes), facultative.
            $table->foreignId('chapitre_id')->nullable()->constrained('chapitres')->restrictOnDelete();
            $table->string('titre', 150);
            $table->text('contenu')->nullable();
            // Fichier lisible dans la plateforme (FichierLisible), disque privé.
            $table->string('fichier_chemin', 255)->nullable();
            $table->string('fichier_nom', 160)->nullable();
            $table->unsignedBigInteger('fichier_taille')->nullable();
            $table->string('fichier_type', 60)->nullable();
            // Vidéo YouTube, Vimeo ou Dailymotion (intégrée), ou autre site.
            $table->string('lien', 500)->nullable();
            // Null : brouillon, que les élèves ne voient pas.
            $table->dateTime('publie_le')->nullable();
            $table->dateTime('retire_le')->nullable();
            $table->foreignId('retire_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('personnel_id')->constrained('personnels')->restrictOnDelete();
            $table->foreignId('cree_par')->constrained('users')->restrictOnDelete();
            $table->foreignId('modifie_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['entite_id', 'annee_scolaire_id', 'matiere_id']);
        });

        Schema::create('elearning_cours_classe', function (Blueprint $table) {
            $table->foreignId('cours_id')->constrained('elearning_cours')->cascadeOnDelete();
            $table->foreignId('classe_id')->constrained('classes')->cascadeOnDelete();
            $table->primary(['cours_id', 'classe_id']);
        });

        Schema::create('elearning_exercices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('annee_scolaire_id')->constrained('annees_scolaires')->restrictOnDelete();
            $table->foreignId('matiere_id')->constrained('matieres')->restrictOnDelete();
            $table->foreignId('niveau_id')->constrained('niveaux')->restrictOnDelete();
            // Cours qu'il accompagne, facultatif.
            $table->foreignId('cours_id')->nullable()->constrained('elearning_cours')->restrictOnDelete();
            $table->string('titre', 150);
            $table->text('consigne')->nullable();
            // Nombre d'essais permis à chaque élève (1 à 3) ; la note retenue est la meilleure.
            $table->unsignedTinyInteger('essais')->default(1);
            $table->dateTime('date_limite')->nullable();
            $table->dateTime('publie_le')->nullable();
            $table->dateTime('retire_le')->nullable();
            $table->foreignId('retire_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('personnel_id')->constrained('personnels')->restrictOnDelete();
            $table->foreignId('cree_par')->constrained('users')->restrictOnDelete();
            $table->foreignId('modifie_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['entite_id', 'annee_scolaire_id', 'matiere_id']);
        });

        Schema::create('elearning_exercice_classe', function (Blueprint $table) {
            $table->foreignId('exercice_id')->constrained('elearning_exercices')->cascadeOnDelete();
            $table->foreignId('classe_id')->constrained('classes')->cascadeOnDelete();
            $table->primary(['exercice_id', 'classe_id']);
        });

        // Questions et choix : lus seulement par leur exercice (tables enfants, sans entite_id).
        Schema::create('elearning_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exercice_id')->constrained('elearning_exercices')->restrictOnDelete();
            $table->unsignedSmallInteger('ordre');
            $table->text('enonce');
            // Montrée avec la correction.
            $table->text('explication')->nullable();
            $table->timestamps();
            $table->index(['exercice_id', 'ordre']);
        });

        Schema::create('elearning_choix', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained('elearning_questions')->restrictOnDelete();
            $table->unsignedTinyInteger('ordre');
            $table->string('libelle', 255);
            $table->boolean('correct')->default(false);
            $table->timestamps();
            $table->index(['question_id', 'ordre']);
        });

        Schema::create('elearning_tentatives', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('exercice_id')->constrained('elearning_exercices')->restrictOnDelete();
            $table->foreignId('eleve_id')->constrained('eleves')->restrictOnDelete();
            $table->foreignId('inscription_id')->constrained('inscriptions')->restrictOnDelete();
            // 1er, 2e ou 3e essai de l'élève.
            $table->unsignedTinyInteger('numero');
            $table->unsignedSmallInteger('bonnes');
            $table->unsignedSmallInteger('total');
            $table->decimal('note', 4, 2);
            // Compte qui a envoyé les réponses : l'élève, ou un parent avec lui.
            $table->foreignId('fait_par')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['exercice_id', 'eleve_id', 'numero']);
            $table->index(['eleve_id', 'exercice_id']);
        });

        Schema::create('elearning_reponses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tentative_id')->constrained('elearning_tentatives')->restrictOnDelete();
            $table->foreignId('question_id')->constrained('elearning_questions')->restrictOnDelete();
            $table->foreignId('choix_id')->constrained('elearning_choix')->restrictOnDelete();
            $table->unique(['tentative_id', 'choix_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('elearning_reponses');
        Schema::dropIfExists('elearning_tentatives');
        Schema::dropIfExists('elearning_choix');
        Schema::dropIfExists('elearning_questions');
        Schema::dropIfExists('elearning_exercice_classe');
        Schema::dropIfExists('elearning_exercices');
        Schema::dropIfExists('elearning_cours_classe');
        Schema::dropIfExists('elearning_cours');
    }
};
