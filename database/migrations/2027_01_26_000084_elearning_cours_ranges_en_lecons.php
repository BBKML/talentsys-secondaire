<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Les cours écrits avant les leçons (avant le 23/12/2026) entrent chacun dans une leçon, migration de données
 * (aucune table ni colonne ne change). Sans cela, une matière comme l'Anglais (« Lesson 1:Temps verbaux »,
 * « Lesson 1:AN,A et THE ») n'affichait que des « Autres cours », au lieu de la liste de ses leçons.
 *
 * Comme le bouton « En faire une leçon » : le titre du cours sans « Leçon 1 : » nomme la leçon ; une leçon
 * de la progression qui porte déjà ce nom (sans tenir compte des majuscules ni des accents) la reçoit, sinon
 * une leçon s'ajoute à la fin de la progression du niveau et de la matière. Seul dans sa leçon, le cours
 * devient « Cours 1 » ; ses exercices le suivent (un devoir, lui, n'a pas de leçon).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('elearning_cours')->whereNull('chapitre_id')->orderBy('id')
            ->get(['id', 'entite_id', 'annee_scolaire_id', 'niveau_id', 'matiere_id', 'titre', 'cree_par'])
            ->each(function (object $cours) {
                $titre = $this->titreDeLecon((string) $cours->titre);
                $progression = DB::table('chapitres')->where('entite_id', $cours->entite_id)->where('annee_scolaire_id', $cours->annee_scolaire_id)
                    ->where('niveau_id', $cours->niveau_id)->where('matiere_id', $cours->matiere_id);
                $chapitre = (clone $progression)->orderBy('ordre')->get(['id', 'titre'])
                    ->first(fn (object $c) => $this->comparable((string) $c->titre) === $this->comparable($titre))?->id;
                $chapitre ??= DB::table('chapitres')->insertGetId([
                    'entite_id' => $cours->entite_id, 'annee_scolaire_id' => $cours->annee_scolaire_id, 'niveau_id' => $cours->niveau_id,
                    'matiere_id' => $cours->matiere_id, 'ordre' => (int) (clone $progression)->max('ordre') + 1, 'titre' => $titre,
                    'cree_par' => $cours->cree_par, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $seul = ! DB::table('elearning_cours')->where('chapitre_id', $chapitre)->exists();
                DB::table('elearning_cours')->where('id', $cours->id)->update(['chapitre_id' => $chapitre, 'titre' => $seul ? 'Cours 1' : $titre]);
                DB::table('elearning_exercices')->where('cours_id', $cours->id)->where('nature', '!=', 'devoir')->update(['chapitre_id' => $chapitre]);
            });
    }

    /** Données rangées : rien à défaire (un cours se sort d'une leçon par « Modifier »). */
    public function down(): void {}

    /** « Lesson 1:Temps verbaux » donne « Temps verbaux » (comme CoursEnLigne::titreDeLecon, recopié ici pour rester figé). */
    private function titreDeLecon(string $titre): string
    {
        $sans = trim((string) preg_replace('/^\s*(?:le[çc]on|lesson|chapitre|unit[ée]?|s[ée]quence)\s*(?:n\s*[°o]\s*)?\d*\s*[:.\-–—]\s*/iu', '', $titre));

        return mb_substr(mb_strlen($sans) >= 2 ? $sans : trim($titre), 0, 150);
    }

    private function comparable(string $titre): string
    {
        return Str::lower(Str::ascii((string) preg_replace('/\s+/u', ' ', trim($titre))));
    }
};
