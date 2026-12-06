<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Droits ajoutés ou retirés à un rôle livré (décision du client du 06/12/2026). On garde l'écart
 * avec la définition livrée (config/talensys/roles.php), jamais la liste complète : une version
 * suivante qui donne un nouveau droit à ce rôle le lui donne encore, sauf s'il a été retiré ici.
 * Données de niveau groupe (les rôles valent pour tout le groupe) : pas d'entite_id. Migration additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ajustements_roles', function (Blueprint $table) {
            $table->id();
            // Nom technique du rôle livré (« comptable ») et clé du registre (« depenses.valider »).
            $table->string('role', 125);
            $table->string('permission', 125);
            // ajout | retrait
            $table->string('sens', 10);
            $table->foreignId('modifie_par')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['role', 'permission']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ajustements_roles');
    }
};
