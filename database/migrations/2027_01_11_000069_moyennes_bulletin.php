<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Audit B-02 : les moyennes par matière d'un bulletin de période, en nombres, telles qu'imprimées.
 * Le JSON gelé du bulletin reste la preuve ; cette table sert aux statistiques et aux requêtes
 * (« moyenne de maths de la 3e sur trois ans ») sans relire du texte mis en forme. Remplie à la
 * génération ; les bulletins déjà générés sont repris depuis leur JSON. Migration additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('moyennes_bulletin', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('bulletin_id')->constrained('bulletins')->restrictOnDelete();
            $table->foreignId('matiere_id')->constrained('matieres')->restrictOnDelete();
            $table->boolean('facultative')->default(false);
            // « notee », « nc » (non classé dans la matière) ou « dispense ».
            $table->string('etat', 10);
            $table->decimal('coefficient', 4, 2)->nullable();
            // Moyenne imprimée (déjà arrondie selon le réglage), vide si « NC » ou « Dispensé ».
            $table->decimal('moyenne', 5, 2)->nullable();
            $table->unsignedSmallInteger('rang')->nullable();
            $table->boolean('ex_aequo')->default(false);
            // Enseignant tel qu'imprimé, et sa fiche quand elle est connue.
            $table->string('enseignant', 200)->nullable();
            $table->foreignId('personnel_id')->nullable()->constrained('personnels')->restrictOnDelete();
            $table->unique(['bulletin_id', 'matiere_id']);
            $table->index(['entite_id', 'matiere_id']);
        });

        $this->reprendre();
    }

    public function down(): void
    {
        Schema::dropIfExists('moyennes_bulletin');
    }

    /** Bulletins de période déjà générés : leurs lignes de matières, relues dans le JSON gelé. */
    private function reprendre(): void
    {
        $personnels = DB::table('personnels')->get(['id', 'nom', 'prenoms'])
            ->groupBy(fn ($p) => $p->nom.' '.$p->prenoms)
            ->filter(fn ($homonymes) => $homonymes->count() === 1)
            ->map(fn ($homonymes) => (int) $homonymes->first()->id);
        $programmes = [];

        DB::table('bulletins')
            ->join('inscriptions', 'inscriptions.id', '=', 'bulletins.inscription_id')
            ->join('classes', 'classes.id', '=', 'inscriptions.classe_id')
            ->whereNotNull('bulletins.periode_id')
            ->orderBy('bulletins.id')
            ->select(['bulletins.id', 'bulletins.entite_id', 'bulletins.donnees', 'classes.annee_scolaire_id', 'classes.niveau_id', 'classes.serie_id'])
            ->chunk(200, function ($bulletins) use ($personnels, &$programmes) {
                $lignes = [];
                foreach ($bulletins as $bulletin) {
                    $cle = $bulletin->entite_id.'|'.$bulletin->annee_scolaire_id.'|'.$bulletin->niveau_id.'|'.($bulletin->serie_id ?? 0);
                    $programmes[$cle] ??= DB::table('programmes')->join('matieres', 'matieres.id', '=', 'programmes.matiere_id')
                        ->where('programmes.entite_id', $bulletin->entite_id)->where('programmes.annee_scolaire_id', $bulletin->annee_scolaire_id)
                        ->where('programmes.niveau_id', $bulletin->niveau_id)->where('programmes.serie_cle', $bulletin->serie_id ?? 0)
                        ->get(['matieres.id', 'matieres.libelle', 'programmes.est_facultative'])
                        ->mapWithKeys(fn ($m) => [$m->libelle => ['id' => (int) $m->id, 'facultative' => (bool) $m->est_facultative]])->all();
                    $donnees = json_decode((string) $bulletin->donnees, true) ?: [];
                    $vues = [];
                    foreach ($donnees['contenu']['groupes'] ?? [] as $groupe) {
                        foreach ($groupe['lignes'] ?? [] as $ligne) {
                            $libelle = (string) ($ligne['matiere'] ?? '');
                            $matiere = $programmes[$cle][$libelle] ?? $programmes[$cle][preg_replace('/ \(facultative\)$/', '', $libelle)] ?? null;
                            if ($matiere === null || isset($vues[$matiere['id']])) {
                                continue;
                            }
                            $vues[$matiere['id']] = true;
                            $moyenne = str_replace(',', '.', (string) ($ligne['moyenne'] ?? ''));
                            $coefficient = str_replace(',', '.', (string) ($ligne['coefficient'] ?? ''));
                            $rang = (string) ($ligne['rang'] ?? '');
                            $enseignant = isset($ligne['enseignant']) ? (string) $ligne['enseignant'] : null;
                            $lignes[] = [
                                'entite_id' => $bulletin->entite_id,
                                'bulletin_id' => $bulletin->id,
                                'matiere_id' => $matiere['id'],
                                'facultative' => $matiere['facultative'],
                                'etat' => is_numeric($moyenne) ? 'notee' : ($moyenne === 'Dispensé' ? 'dispense' : 'nc'),
                                'coefficient' => is_numeric($coefficient) ? $coefficient : null,
                                'moyenne' => is_numeric($moyenne) ? $moyenne : null,
                                'rang' => preg_match('/^\d+/', $rang, $chiffres) === 1 ? (int) $chiffres[0] : null,
                                'ex_aequo' => str_contains($rang, 'ex'),
                                'enseignant' => $enseignant,
                                'personnel_id' => $enseignant === null ? null : ($personnels[$enseignant] ?? null),
                            ];
                        }
                    }
                }
                foreach (array_chunk($lignes, 500) as $paquet) {
                    DB::table('moyennes_bulletin')->insert($paquet);
                }
            });
    }
};
