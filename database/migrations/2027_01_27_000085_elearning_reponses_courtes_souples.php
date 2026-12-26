<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Réponses courtes plus souples (lot 2 de la présentation du 23/12/2026, sans intelligence artificielle),
 * migration additive. Trois réglages par question « réponse courte », choisis par l'enseignant :
 *
 * - `petits_mots_ignores` : le, la, les, un, de, du… et les traits d'union ne comptent pas
 *   (« la photosynthèse » vaut « photosynthèse ») ;
 * - `faute_acceptee` : une faute de frappe par mot de 7 lettres ou plus (pas quand l'orthographe est notée) ;
 * - `mots_cles` : la réponse est juste si elle contient tous les mots-clés donnés, plutôt que d'être l'une
 *   des réponses prévues.
 *
 * Faux par défaut : les questions déjà écrites se corrigent comme avant, et leurs notes ne bougent pas.
 * Les réponses que l'enseignant accepte après coup (« Réponses à valider ») se lisent dans
 * `elearning_corrections` (corrigées par lui, tous les points) : pas de table de plus.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('elearning_questions', function (Blueprint $table) {
            $table->boolean('petits_mots_ignores')->default(false)->after('tolerance');
            $table->boolean('faute_acceptee')->default(false)->after('petits_mots_ignores');
            $table->boolean('mots_cles')->default(false)->after('faute_acceptee');
        });
    }

    public function down(): void
    {
        Schema::table('elearning_questions', function (Blueprint $table) {
            $table->dropColumn(['petits_mots_ignores', 'faute_acceptee', 'mots_cles']);
        });
    }
};
