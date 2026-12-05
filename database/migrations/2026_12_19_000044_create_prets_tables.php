<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * GES-04 (v1.1, L9) : prêts de matériel non vendu. RG-GES-02 : un prêt porte toujours un enseignant
 * responsable ; RG-GES-03 : il se clôture quand tout est rendu ou déclaré perdu. Les sorties et
 * retours sont des mouvements de stock reliés à la ligne du prêt.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('magasin_id')->constrained('magasins')->restrictOnDelete();
            // personnel | eleve
            $table->string('emprunteur_type', 10);
            $table->foreignId('personnel_id')->nullable()->constrained('personnels')->restrictOnDelete();
            $table->foreignId('inscription_id')->nullable()->constrained('inscriptions')->restrictOnDelete();
            $table->foreignId('enseignant_responsable_id')->constrained('personnels')->restrictOnDelete();
            $table->dateTime('sorti_le');
            $table->dateTime('retour_prevu_le');
            // en_cours | cloture
            $table->string('statut', 10);
            $table->dateTime('cloture_le')->nullable();
            $table->string('observation')->nullable();
            $table->foreignId('saisi_par')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['entite_id', 'statut', 'retour_prevu_le']);
        });

        Schema::create('pret_lignes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pret_id')->constrained('prets')->restrictOnDelete();
            $table->foreignId('article_id')->constrained('articles')->restrictOnDelete();
            $table->unsignedInteger('quantite');
            $table->unsignedInteger('rendu_bon')->default(0);
            $table->unsignedInteger('rendu_abime')->default(0);
            $table->unsignedInteger('perdu')->default(0);
            $table->dateTime('rendu_le')->nullable();
            $table->foreignId('recu_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['pret_id', 'article_id']);
        });

        Schema::table('mouvements_stock', function (Blueprint $table) {
            $table->foreign('pret_ligne_id')->references('id')->on('pret_lignes')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('mouvements_stock', function (Blueprint $table) {
            $table->dropForeign(['pret_ligne_id']);
        });
        Schema::dropIfExists('pret_lignes');
        Schema::dropIfExists('prets');
    }
};
