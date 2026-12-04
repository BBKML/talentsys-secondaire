<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Lot L4-b : appréciations (EVA-08), conseil de classe (EVA-09), bulletins figés et
| versionnés (EVA-10, RG-EVA-04). Les moyennes ne sont pas mises en cache (table
| « resultats » du modèle) : elles se recalculent, et le bulletin validé en garde la copie.
*/
return new class extends Migration
{
    public function up(): void
    {
        // Banque de phrases (EVA-08), commune au groupe ; suggérées selon la moyenne.
        Schema::create('banque_appreciations', function (Blueprint $table) {
            $table->id();
            $table->string('texte');
            // matiere | conseil
            $table->string('portee', 20);
            $table->decimal('moyenne_min', 5, 2)->nullable();
            $table->decimal('moyenne_max', 5, 2)->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('appreciations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('periode_id')->constrained('periodes')->restrictOnDelete();
            $table->foreignId('inscription_id')->constrained('inscriptions')->restrictOnDelete();
            // Vide : appréciation générale du conseil de classe.
            $table->foreignId('matiere_id')->nullable()->constrained('matieres')->restrictOnDelete();
            $table->string('texte');
            $table->foreignId('auteur_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('matiere_cle')->storedAs('IFNULL(matiere_id, 0)');
            $table->timestamps();
            $table->unique(['periode_id', 'inscription_id', 'matiere_cle']);
        });

        Schema::create('decisions_conseil', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conseil_classe_id')->constrained('conseils_classe')->restrictOnDelete();
            $table->foreignId('inscription_id')->constrained('inscriptions')->restrictOnDelete();
            // Note de conduite saisie par le conseil (D13), si la conduite est au programme.
            $table->decimal('note_conduite', 5, 2)->nullable();
            // Vide : la proposition du moteur s'applique ; remplie au moment de la validation.
            $table->string('distinction', 30)->nullable();
            $table->string('sanction_travail', 20)->nullable();
            $table->string('sanction_conduite', 20)->default('aucune');
            // Fin d'année (L4-c).
            $table->string('decision_annuelle', 30)->nullable();
            $table->foreignId('niveau_destination_id')->nullable()->constrained('niveaux')->restrictOnDelete();
            $table->foreignId('serie_orientation_id')->nullable()->constrained('series')->restrictOnDelete();
            $table->json('proposition')->nullable();
            $table->string('motif_ecart')->nullable();
            $table->timestamps();
            $table->unique(['conseil_classe_id', 'inscription_id']);
        });

        Schema::create('bulletins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('inscription_id')->constrained('inscriptions')->restrictOnDelete();
            // Vide : bulletin annuel (L4-c).
            $table->foreignId('periode_id')->nullable()->constrained('periodes')->restrictOnDelete();
            $table->foreignId('conseil_classe_id')->nullable()->constrained('conseils_classe')->restrictOnDelete();
            $table->unsignedSmallInteger('version')->default(1);
            // Copie figée de tout ce qui est imprimé (RG-EVA-04).
            $table->json('donnees');
            $table->decimal('moyenne', 5, 2)->nullable();
            $table->unsignedSmallInteger('rang')->nullable();
            $table->boolean('ex_aequo')->default(false);
            $table->boolean('non_classe')->default(false);
            $table->char('empreinte_sha256', 64);
            $table->char('jeton_verification', 32)->unique();
            // valide | remplace
            $table->string('statut', 20);
            $table->string('motif_rectification')->nullable();
            $table->foreignId('genere_par')->constrained('users')->restrictOnDelete();
            $table->dateTime('genere_le');
            $table->dateTime('publie_le')->nullable();
            $table->unsignedBigInteger('periode_cle')->storedAs('IFNULL(periode_id, 0)');
            $table->timestamps();
            $table->unique(['inscription_id', 'periode_cle', 'version']);
        });

        Schema::table('conseils_classe', function (Blueprint $table) {
            // Motif de la dernière réouverture : il devient celui des bulletins rectificatifs.
            $table->string('motif_reouverture')->nullable()->after('publie_le');
            // PDF de la classe conservé à la validation, avec son empreinte (RG-EVA-04).
            $table->string('bulletins_chemin')->nullable()->after('pv_chemin');
            $table->char('bulletins_empreinte', 64)->nullable()->after('bulletins_chemin');
        });
    }

    public function down(): void
    {
        Schema::table('conseils_classe', function (Blueprint $table) {
            $table->dropColumn(['motif_reouverture', 'bulletins_chemin', 'bulletins_empreinte']);
        });
        Schema::dropIfExists('bulletins');
        Schema::dropIfExists('decisions_conseil');
        Schema::dropIfExists('appreciations');
        Schema::dropIfExists('banque_appreciations');
    }
};
