<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Forum (demande du responsable du 18/12/2026), migration additive : des groupes de discussion comme
 * sur WhatsApp, mais surveillés par l'établissement.
 *
 * - `forum_groupes` : un groupe par classe, un pour les enseignants, un pour tout le personnel (créés
 *   d'eux-mêmes, clé `cle` unique par établissement), et des groupes libres créés par l'administration.
 *   Les membres des groupes automatiques se déduisent des inscriptions, des affectations et des rôles ;
 *   ceux des groupes libres sont dans `forum_membres` (retirés avec une date, jamais effacés).
 * - `forum_participations` : ce que chacun a lu dans un groupe, et la mise en lecture seule d'un membre.
 * - `forum_messages` : texte, réponse à un autre message ; un message n'est jamais effacé, la
 *   modération le masque (date, auteur, motif). Photos et PDF dans `forum_pieces`.
 * - `forum_signalements` : un membre signale un message ; un modérateur le masque ou le laisse.
 * - `forum_chartes_acceptees` : l'élève accepte la charte de l'établissement avant d'écrire (empreinte
 *   du texte accepté : un nouveau texte se fait accepter de nouveau).
 *
 * Tables enfants (sans entite_id) : membres, participations, messages, pièces, signalements, lus par
 * leur groupe.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('forum_groupes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            // classe | enseignants | personnel | libre
            $table->string('type', 20);
            // Groupe automatique : « classe-12 », « enseignants », « personnel » ; groupe libre : null.
            $table->string('cle', 40)->nullable();
            $table->foreignId('classe_id')->nullable()->constrained('classes')->restrictOnDelete();
            $table->foreignId('annee_scolaire_id')->nullable()->constrained('annees_scolaires')->restrictOnDelete();
            $table->string('nom', 120);
            $table->string('description', 500)->nullable();
            // Seuls les modérateurs écrivent (groupe d'information).
            $table->boolean('ecriture_moderateurs')->default(false);
            // Lecture seule décidée par un modérateur, jusqu'à une date.
            $table->dateTime('lecture_seule_jusqu_au')->nullable();
            $table->string('lecture_seule_motif', 300)->nullable();
            // Dernier message, recopié ici : la page demande « quoi de neuf ? » sans lire les messages.
            $table->unsignedBigInteger('dernier_message_id')->nullable();
            $table->dateTime('dernier_message_le')->nullable();
            // +1 à chaque changement visible (message envoyé, masqué ou rétabli, réglage) : la page ouverte
            // compare ce nombre toutes les quelques secondes pour savoir s'il faut se rafraîchir.
            $table->unsignedInteger('revision')->default(0);
            $table->foreignId('cree_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('archive_le')->nullable();
            $table->foreignId('archive_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['entite_id', 'cle']);
            $table->index(['entite_id', 'type']);
        });

        Schema::create('forum_membres', function (Blueprint $table) {
            $table->id();
            $table->foreignId('groupe_id')->constrained('forum_groupes')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->boolean('moderateur')->default(false);
            $table->foreignId('ajoute_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('retire_le')->nullable();
            $table->foreignId('retire_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['groupe_id', 'user_id']);
        });

        Schema::create('forum_participations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('groupe_id')->constrained('forum_groupes')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('dernier_lu_id')->default(0);
            // Membre en lecture seule (sanction d'un modérateur), jusqu'à une date.
            $table->dateTime('muet_jusqu_au')->nullable();
            $table->string('muet_motif', 300)->nullable();
            $table->foreignId('muet_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['groupe_id', 'user_id']);
        });

        Schema::create('forum_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('groupe_id')->constrained('forum_groupes')->restrictOnDelete();
            $table->foreignId('auteur_id')->constrained('users')->restrictOnDelete();
            $table->text('texte')->nullable();
            $table->foreignId('reponse_a_id')->nullable()->constrained('forum_messages')->restrictOnDelete();
            $table->dateTime('masque_le')->nullable();
            $table->foreignId('masque_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('masque_motif', 300)->nullable();
            $table->timestamps();
            $table->index(['groupe_id', 'id']);
        });

        Schema::create('forum_pieces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->constrained('forum_messages')->restrictOnDelete();
            $table->unsignedSmallInteger('ordre');
            $table->string('fichier_chemin', 255);
            $table->string('fichier_nom', 160);
            $table->unsignedInteger('fichier_taille');
            $table->string('fichier_type', 60);
            $table->timestamps();
            $table->index(['message_id', 'ordre']);
        });

        Schema::create('forum_signalements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->constrained('forum_messages')->restrictOnDelete();
            $table->foreignId('signale_par')->constrained('users')->restrictOnDelete();
            // moquerie | choquant | triche | autre
            $table->string('motif', 20);
            $table->string('precision', 300)->nullable();
            $table->dateTime('traite_le')->nullable();
            $table->foreignId('traite_par')->nullable()->constrained('users')->restrictOnDelete();
            // masque | maintenu
            $table->string('decision', 20)->nullable();
            $table->timestamps();
            $table->unique(['message_id', 'signale_par']);
        });

        Schema::create('forum_chartes_acceptees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('version', 40);
            $table->dateTime('acceptee_le');
            $table->timestamps();
            $table->unique(['entite_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('forum_chartes_acceptees');
        Schema::dropIfExists('forum_signalements');
        Schema::dropIfExists('forum_pieces');
        Schema::dropIfExists('forum_messages');
        Schema::dropIfExists('forum_participations');
        Schema::dropIfExists('forum_membres');
        Schema::dropIfExists('forum_groupes');
    }
};
