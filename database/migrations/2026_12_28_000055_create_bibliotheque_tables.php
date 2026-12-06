<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bibliothèque (décision du client du 06/12/2026), visible dans tous les espaces :
 * - ressources numériques (manuels, cours, sujets de BEPC et de BAC…) à lire ou télécharger,
 *   publiées par le bibliothécaire ou par un enseignant pour ses classes ;
 * - catalogue papier du CDI : ouvrages, exemplaires et emprunts, retards compris.
 * On archive une ressource et on retire un exemplaire (date, auteur, motif) : rien ne s'efface.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bibliotheque_ressources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            // numerique | papier
            $table->string('nature', 10);
            $table->string('titre', 200);
            $table->string('auteurs', 150)->nullable();
            $table->string('editeur', 100)->nullable();
            $table->unsignedSmallInteger('annee_parution')->nullable();
            $table->string('isbn', 20)->nullable();
            // Cote de rangement au CDI (ouvrage papier).
            $table->string('cote', 30)->nullable();
            $table->string('categorie', 20);
            $table->foreignId('matiere_id')->nullable()->constrained('matieres')->restrictOnDelete();
            $table->foreignId('niveau_id')->nullable()->constrained('niveaux')->restrictOnDelete();
            $table->text('description')->nullable();
            // Ressource numérique : un fichier sur le disque privé, ou un lien, ou les deux.
            $table->string('fichier_chemin')->nullable();
            $table->string('fichier_nom', 150)->nullable();
            $table->unsignedInteger('fichier_taille')->nullable();
            $table->string('fichier_type', 100)->nullable();
            $table->string('lien', 500)->nullable();
            // tous (personnel, élèves et familles) | personnel | classes (classes choisies et personnel)
            $table->string('visibilite', 10);
            $table->foreignId('publie_par')->constrained('users')->restrictOnDelete();
            $table->dateTime('archivee_le')->nullable();
            $table->foreignId('archivee_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('motif_archivage')->nullable();
            $table->timestamps();
            $table->index(['entite_id', 'nature', 'archivee_le']);
        });

        Schema::create('bibliotheque_ressource_classe', function (Blueprint $table) {
            $table->foreignId('ressource_id')->constrained('bibliotheque_ressources')->cascadeOnDelete();
            $table->foreignId('classe_id')->constrained('classes')->cascadeOnDelete();
            $table->primary(['ressource_id', 'classe_id']);
        });

        Schema::create('bibliotheque_exemplaires', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('ressource_id')->constrained('bibliotheque_ressources')->restrictOnDelete();
            // Numéro d'inventaire collé sur le livre.
            $table->string('code', 30);
            // bon | abime
            $table->string('etat', 10)->default('bon');
            $table->dateTime('retire_le')->nullable();
            $table->foreignId('retire_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('motif_retrait')->nullable();
            $table->timestamps();
            $table->unique(['entite_id', 'code']);
        });

        Schema::create('bibliotheque_emprunts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('exemplaire_id')->constrained('bibliotheque_exemplaires')->restrictOnDelete();
            // eleve | personnel
            $table->string('emprunteur_type', 10);
            $table->foreignId('inscription_id')->nullable()->constrained('inscriptions')->restrictOnDelete();
            $table->foreignId('personnel_id')->nullable()->constrained('personnels')->restrictOnDelete();
            $table->dateTime('emprunte_le');
            $table->date('retour_prevu_le');
            $table->unsignedTinyInteger('prolongations')->default(0);
            $table->dateTime('rendu_le')->nullable();
            // rendu | perdu
            $table->string('issue', 10)->nullable();
            // bon | abime, à la restitution
            $table->string('etat_retour', 10)->nullable();
            $table->foreignId('prete_par')->constrained('users')->restrictOnDelete();
            $table->foreignId('recu_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('observation')->nullable();
            // Un seul emprunt en cours par exemplaire.
            $table->unsignedTinyInteger('en_cours_unique')->nullable()->storedAs('IF(rendu_le IS NULL, 1, NULL)');
            $table->timestamps();
            $table->unique(['exemplaire_id', 'en_cours_unique'], 'bibliotheque_emprunts_en_cours_unique');
            $table->index(['entite_id', 'rendu_le', 'retour_prevu_le']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bibliotheque_emprunts');
        Schema::dropIfExists('bibliotheque_exemplaires');
        Schema::dropIfExists('bibliotheque_ressource_classe');
        Schema::dropIfExists('bibliotheque_ressources');
    }
};
