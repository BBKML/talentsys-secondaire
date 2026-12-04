<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * GES-01, 02, 03, 05 (v1.1, L9) : magasins, articles, mouvements de stock et inventaires. Le stock
 * n'est jamais stocké : il se calcule à partir des mouvements (RG-GES-01). Un mouvement validé n'est
 * jamais modifié : on le corrige par un mouvement inverse (RG-GES-04). Le lien aux prêts
 * (pret_ligne_id) reçoit sa clé étrangère avec les prêts (L9-b).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('magasins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->string('nom', 80);
            $table->boolean('actif')->default(true);
            $table->timestamps();
            $table->unique(['entite_id', 'nom']);
        });

        Schema::create('articles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            // tenue | tenue_sport | cantine | eps | fournitures | autre
            $table->string('categorie', 20);
            $table->string('libelle', 120);
            $table->string('variante', 40)->nullable();
            $table->string('variante_cle', 40)->storedAs("IFNULL(variante, '')");
            $table->string('unite', 20)->default('pièce');
            $table->boolean('vendable')->default(false);
            $table->boolean('pretable')->default(false);
            // GES-03 : tenue payée à la caisse avec ce type de frais.
            $table->foreignId('type_frais_id')->nullable()->constrained('types_frais')->restrictOnDelete();
            $table->unsignedInteger('seuil_alerte')->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();
            $table->unique(['entite_id', 'libelle', 'variante_cle']);
        });

        Schema::create('inventaires', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('magasin_id')->constrained('magasins')->restrictOnDelete();
            $table->date('date_inventaire');
            // en_cours | soumis | valide | refuse
            $table->string('statut', 10);
            $table->foreignId('demande_validation_id')->nullable()->constrained('demandes_validation')->restrictOnDelete();
            $table->foreignId('saisi_par')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['magasin_id', 'statut']);
        });

        Schema::create('inventaire_lignes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inventaire_id')->constrained('inventaires')->restrictOnDelete();
            $table->foreignId('article_id')->constrained('articles')->restrictOnDelete();
            $table->integer('theorique');
            $table->integer('compte')->nullable();
            $table->timestamps();
            $table->unique(['inventaire_id', 'article_id']);
        });

        Schema::create('mouvements_stock', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('magasin_id')->constrained('magasins')->restrictOnDelete();
            $table->foreignId('article_id')->constrained('articles')->restrictOnDelete();
            // Signée : positive en entrée, négative en sortie.
            $table->integer('quantite');
            // achat | don | retour | remise_eleve | consommation | perte | ajustement | pret | retour_pret | annulation
            $table->string('type', 20);
            $table->string('fournisseur', 150)->nullable();
            $table->unsignedBigInteger('prix_unitaire')->nullable();
            $table->string('piece_chemin')->nullable();
            $table->foreignId('inscription_id')->nullable()->constrained('inscriptions')->restrictOnDelete();
            $table->foreignId('obligation_id')->nullable()->constrained('obligations')->restrictOnDelete();
            $table->unsignedBigInteger('pret_ligne_id')->nullable();
            $table->foreignId('inventaire_id')->nullable()->constrained('inventaires')->restrictOnDelete();
            $table->foreignId('annule_mouvement_id')->nullable()->constrained('mouvements_stock')->restrictOnDelete();
            $table->string('motif')->nullable();
            $table->dateTime('date_mouvement');
            $table->foreignId('saisi_par')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['article_id', 'magasin_id']);
            $table->index('inscription_id');
            $table->index('obligation_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mouvements_stock');
        Schema::dropIfExists('inventaire_lignes');
        Schema::dropIfExists('inventaires');
        Schema::dropIfExists('articles');
        Schema::dropIfExists('magasins');
    }
};
