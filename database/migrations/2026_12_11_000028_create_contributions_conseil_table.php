<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Conseil de classe, étape CC-2 : contributions préparatoires. Chaque professeur, le professeur
| principal et l'éducateur donnent, avant la séance, leur observation sur la classe et, au besoin,
| un signalement sur un élève (travail, comportement, assiduité, progrès, difficulté, orientation,
| situation particulière). Ces textes servent au conseil : ils ne vont ni sur le bulletin ni au portail.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contributions_conseil', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('conseil_classe_id')->constrained('conseils_classe')->restrictOnDelete();
            // Le membre au titre duquel on contribue (professeur d'une matière, PP, éducateur).
            $table->foreignId('membre_conseil_id')->constrained('membres_conseil_classe')->restrictOnDelete();
            // NULL : observation sur la classe ; sinon signalement sur un élève.
            $table->foreignId('inscription_id')->nullable()->constrained('inscriptions')->restrictOnDelete();
            // travail | comportement | assiduite | progres | difficulte | orientation | situation (élève seulement)
            $table->string('rubrique', 20)->nullable();
            $table->text('texte');
            $table->foreignId('auteur_id')->constrained('users')->restrictOnDelete();
            // Une observation de la classe et un signalement par élève, au plus, pour chaque membre.
            $table->unsignedBigInteger('inscription_cle')->storedAs('IFNULL(inscription_id, 0)');
            $table->timestamps();
            $table->unique(['membre_conseil_id', 'inscription_cle'], 'contributions_conseil_unique');
            $table->index(['conseil_classe_id', 'inscription_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contributions_conseil');
    }
};
