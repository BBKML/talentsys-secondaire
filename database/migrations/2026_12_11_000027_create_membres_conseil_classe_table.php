<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Conseil de classe, étape CC-1 : programmation (lieu, ordre du jour, convocation) et composition.
| Les membres viennent des données existantes : le personnel (direction, enseignants, éducateurs,
| intervenants extérieurs enregistrés sans compte), l'élève délégué de la classe et le
| représentant des parents (un responsable d'élève). Aucun compte fictif.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conseils_classe', function (Blueprint $table) {
            $table->string('lieu', 100)->nullable()->after('date_prevue');
            $table->text('ordre_du_jour')->nullable()->after('lieu');
            $table->dateTime('convoque_le')->nullable()->after('ordre_du_jour');
            $table->foreignId('programme_par')->nullable()->after('convoque_le')->constrained('users')->restrictOnDelete();
        });

        Schema::create('membres_conseil_classe', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('conseil_classe_id')->constrained('conseils_classe')->restrictOnDelete();
            // president | adjoint | professeur_principal | enseignant | educateur | inspecteur_education |
            // orientation | assistant_social | secretaire | delegue_eleve | representant_parents
            $table->string('qualite', 30);
            // Une seule des trois personnes est renseignée, selon la qualité.
            $table->foreignId('personnel_id')->nullable()->constrained('personnels')->restrictOnDelete();
            $table->foreignId('inscription_id')->nullable()->constrained('inscriptions')->restrictOnDelete();
            $table->foreignId('tuteur_id')->nullable()->constrained('tuteurs')->restrictOnDelete();
            // Matière représentée par un enseignant.
            $table->foreignId('matiere_id')->nullable()->constrained('matieres')->restrictOnDelete();
            $table->dateTime('convoque_le')->nullable();
            // null : pas encore pointé ; présence et émargement se font en séance (CC-3).
            $table->boolean('present')->nullable();
            $table->string('motif_absence', 150)->nullable();
            $table->dateTime('emarge_le')->nullable();
            $table->foreignId('ajoute_par')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['conseil_classe_id', 'qualite']);
            $table->index('personnel_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('membres_conseil_classe');
        Schema::table('conseils_classe', function (Blueprint $table) {
            $table->dropConstrainedForeignId('programme_par');
            $table->dropColumn(['lieu', 'ordre_du_jour', 'convoque_le']);
        });
    }
};
