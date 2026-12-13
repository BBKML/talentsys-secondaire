<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Audit B-07 : quatre colonnes JSON deviennent des tables, avec leurs clés étrangères.
 *  - conseils_discipline.membres → membres_conseil_discipline. La séance écrasait la liste des
 *    membres convoqués par celle des présents : les deux sont désormais gardées (convoqué,
 *    présent). Pour un conseil déjà tenu, la liste des convoqués est relue dans le journal d'audit.
 *  - reunions.cible → reunion_classe et reunion_personnel ; activites.cible → activite_classe.
 *  - budgets_coges.lignes → lignes_budget_coges (montants en BIGINT, comme partout).
 * Les anciennes colonnes restent (migration additive) mais sont vidées : une seule source.
 *
 * Audit B-06 : index sur messages_sortants.destinataire, pour l'anonymisation des anciens élèves.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membres_conseil_discipline', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('conseil_discipline_id')->constrained('conseils_discipline')->restrictOnDelete();
            $table->unsignedSmallInteger('ordre');
            $table->string('nom', 120);
            $table->string('qualite', 80);
            // Convoqué avec le conseil, ou ajouté le jour de la séance.
            $table->boolean('convoque');
            // Vide tant que la séance n'est pas tenue.
            $table->boolean('present')->nullable();
            $table->timestamps();
            $table->unique(['conseil_discipline_id', 'ordre']);
        });

        Schema::create('reunion_classe', function (Blueprint $table) {
            $table->foreignId('reunion_id')->constrained('reunions')->cascadeOnDelete();
            $table->foreignId('classe_id')->constrained('classes')->cascadeOnDelete();
            $table->primary(['reunion_id', 'classe_id']);
        });

        Schema::create('reunion_personnel', function (Blueprint $table) {
            $table->foreignId('reunion_id')->constrained('reunions')->cascadeOnDelete();
            $table->foreignId('personnel_id')->constrained('personnels')->cascadeOnDelete();
            $table->primary(['reunion_id', 'personnel_id']);
        });

        Schema::create('activite_classe', function (Blueprint $table) {
            $table->foreignId('activite_id')->constrained('activites')->cascadeOnDelete();
            $table->foreignId('classe_id')->constrained('classes')->cascadeOnDelete();
            $table->primary(['activite_id', 'classe_id']);
        });

        Schema::create('lignes_budget_coges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entite_id')->constrained('entites')->restrictOnDelete();
            $table->foreignId('budget_coges_id')->constrained('budgets_coges')->restrictOnDelete();
            $table->string('sens', 10);
            $table->string('categorie', 30);
            $table->unsignedBigInteger('montant');
            $table->timestamps();
            $table->unique(['budget_coges_id', 'sens', 'categorie']);
        });

        Schema::table('conseils_discipline', fn (Blueprint $table) => $table->json('membres')->nullable()->change());
        Schema::table('budgets_coges', fn (Blueprint $table) => $table->json('lignes')->nullable()->change());
        Schema::table('messages_sortants', fn (Blueprint $table) => $table->index('destinataire'));

        $this->reprendreMembres();
        $this->reprendreCibles();
        $this->reprendreBudgets();
    }

    public function down(): void
    {
        foreach (DB::table('conseils_discipline')->pluck('id') as $id) {
            $membres = DB::table('membres_conseil_discipline')->where('conseil_discipline_id', $id)
                ->where(fn ($q) => $q->where('present', true)->orWhereNull('present'))->orderBy('ordre')->get(['nom', 'qualite'])
                ->map(fn ($m) => ['nom' => $m->nom, 'qualite' => $m->qualite])->all();
            DB::table('conseils_discipline')->where('id', $id)->update(['membres' => json_encode($membres)]);
        }
        foreach (DB::table('reunions')->pluck('id') as $id) {
            DB::table('reunions')->where('id', $id)->update(['cible' => json_encode([
                'classes' => DB::table('reunion_classe')->where('reunion_id', $id)->orderBy('classe_id')->pluck('classe_id')->map(fn ($v) => (int) $v)->all(),
                'personnels' => DB::table('reunion_personnel')->where('reunion_id', $id)->orderBy('personnel_id')->pluck('personnel_id')->map(fn ($v) => (int) $v)->all(),
            ])]);
        }
        foreach (DB::table('activites')->pluck('id') as $id) {
            DB::table('activites')->where('id', $id)->update(['cible' => json_encode([
                'classes' => DB::table('activite_classe')->where('activite_id', $id)->orderBy('classe_id')->pluck('classe_id')->map(fn ($v) => (int) $v)->all(),
            ])]);
        }
        foreach (DB::table('budgets_coges')->pluck('id') as $id) {
            DB::table('budgets_coges')->where('id', $id)->update(['lignes' => json_encode(DB::table('lignes_budget_coges')->where('budget_coges_id', $id)->orderBy('id')
                ->get(['sens', 'categorie', 'montant'])->map(fn ($l) => ['sens' => $l->sens, 'categorie' => $l->categorie, 'montant' => (int) $l->montant])->all())]);
        }

        Schema::table('messages_sortants', fn (Blueprint $table) => $table->dropIndex(['destinataire']));
        Schema::table('budgets_coges', fn (Blueprint $table) => $table->json('lignes')->nullable(false)->change());
        Schema::table('conseils_discipline', fn (Blueprint $table) => $table->json('membres')->nullable(false)->change());
        Schema::dropIfExists('lignes_budget_coges');
        Schema::dropIfExists('activite_classe');
        Schema::dropIfExists('reunion_personnel');
        Schema::dropIfExists('reunion_classe');
        Schema::dropIfExists('membres_conseil_discipline');
    }

    /**
     * Un conseil tenu ne gardait que les présents. La liste des convoqués est l'« avant » de la
     * modification du journal qui a changé les membres ; sans elle, les deux listes étaient égales.
     */
    private function reprendreMembres(): void
    {
        $convoques = [];
        $journal = DB::table('journal_audit')->where('sujet_type', 'conseil_discipline')->where('action', 'modification')
            ->whereNotNull('avant')->orderBy('id')->get(['sujet_id', 'avant']);
        foreach ($journal as $ligne) {
            $membres = $this->liste(json_decode((string) $ligne->avant, true)['membres'] ?? null);
            if ($membres !== null) {
                $convoques[(int) $ligne->sujet_id] ??= $membres;
            }
        }

        $maintenant = now();
        foreach (DB::table('conseils_discipline')->orderBy('id')->get(['id', 'entite_id', 'statut', 'membres']) as $conseil) {
            $actuels = $this->liste($conseil->membres) ?? [];
            $lignes = $conseil->statut === 'tenu'
                ? $this->fusionner($convoques[(int) $conseil->id] ?? $actuels, $actuels)
                : array_map(fn (array $m) => $m + ['convoque' => true, 'present' => null], $actuels);
            foreach (array_values($lignes) as $i => $ligne) {
                DB::table('membres_conseil_discipline')->insert([
                    'entite_id' => $conseil->entite_id, 'conseil_discipline_id' => $conseil->id, 'ordre' => $i + 1,
                    'nom' => mb_substr($ligne['nom'], 0, 120), 'qualite' => mb_substr($ligne['qualite'], 0, 80),
                    'convoque' => $ligne['convoque'], 'present' => $ligne['present'],
                    'created_at' => $maintenant, 'updated_at' => $maintenant,
                ]);
            }
        }
        DB::table('conseils_discipline')->update(['membres' => null]);
    }

    /**
     * Même règle que ConseilsDiscipline::tenir : un présent retrouve le convoqué de même nom
     * (casse et espaces ignorés) ; un convoqué non retrouvé est absent ; un présent de plus est ajouté.
     *
     * @param  list<array{nom: string, qualite: string}>  $convoques
     * @param  list<array{nom: string, qualite: string}>  $presents
     * @return list<array{nom: string, qualite: string, convoque: bool, present: bool}>
     */
    private function fusionner(array $convoques, array $presents): array
    {
        $cle = fn (string $nom) => mb_strtolower((string) preg_replace('/\s+/u', ' ', trim($nom)));
        $lignes = array_map(fn (array $m) => $m + ['convoque' => true, 'present' => false], $convoques);
        foreach ($presents as $present) {
            foreach ($lignes as $i => $ligne) {
                if ($ligne['convoque'] && ! $ligne['present'] && $cle($ligne['nom']) === $cle($present['nom'])) {
                    $lignes[$i] = ['nom' => $present['nom'], 'qualite' => $present['qualite'], 'convoque' => true, 'present' => true];

                    continue 2;
                }
            }
            $lignes[] = $present + ['convoque' => false, 'present' => true];
        }

        return $lignes;
    }

    /** @return list<array{nom: string, qualite: string}>|null */
    private function liste(mixed $valeur): ?array
    {
        $valeur = is_string($valeur) ? json_decode($valeur, true) : $valeur;
        if (! is_array($valeur)) {
            return null;
        }

        return array_values(array_map(fn ($m) => ['nom' => trim((string) ($m['nom'] ?? '')), 'qualite' => trim((string) ($m['qualite'] ?? ''))],
            array_filter($valeur, fn ($m) => is_array($m) && trim((string) ($m['nom'] ?? '')) !== '')));
    }

    /** Identifiants de classes et de personnels encore présents : la table de liaison a ses clés étrangères. */
    private function reprendreCibles(): void
    {
        $classes = DB::table('classes')->pluck('id')->map(fn ($id) => (int) $id)->flip();
        $personnels = DB::table('personnels')->pluck('id')->map(fn ($id) => (int) $id)->flip();
        $ids = fn (mixed $cible, string $cle, $connus) => array_values(array_unique(array_filter(array_map('intval', (array) ($cible[$cle] ?? [])),
            fn (int $id) => $connus->has($id))));

        foreach (DB::table('reunions')->whereNotNull('cible')->orderBy('id')->get(['id', 'cible']) as $reunion) {
            $cible = json_decode((string) $reunion->cible, true);
            DB::table('reunion_classe')->insert(array_map(fn (int $id) => ['reunion_id' => $reunion->id, 'classe_id' => $id], $ids($cible, 'classes', $classes)));
            DB::table('reunion_personnel')->insert(array_map(fn (int $id) => ['reunion_id' => $reunion->id, 'personnel_id' => $id], $ids($cible, 'personnels', $personnels)));
        }
        foreach (DB::table('activites')->whereNotNull('cible')->orderBy('id')->get(['id', 'cible']) as $activite) {
            DB::table('activite_classe')->insert(array_map(fn (int $id) => ['activite_id' => $activite->id, 'classe_id' => $id],
                $ids(json_decode((string) $activite->cible, true), 'classes', $classes)));
        }
        DB::table('reunions')->update(['cible' => null]);
        DB::table('activites')->update(['cible' => null]);
    }

    private function reprendreBudgets(): void
    {
        $maintenant = now();
        foreach (DB::table('budgets_coges')->orderBy('id')->get(['id', 'entite_id', 'lignes']) as $budget) {
            $lignes = [];
            foreach ((array) json_decode((string) $budget->lignes, true) as $ligne) {
                $cle = ($ligne['sens'] ?? '').'.'.($ligne['categorie'] ?? '');
                if (! isset($ligne['sens'], $ligne['categorie']) || (int) ($ligne['montant'] ?? 0) <= 0 || isset($lignes[$cle])) {
                    continue;
                }
                $lignes[$cle] = [
                    'entite_id' => $budget->entite_id, 'budget_coges_id' => $budget->id, 'sens' => (string) $ligne['sens'],
                    'categorie' => (string) $ligne['categorie'], 'montant' => (int) $ligne['montant'],
                    'created_at' => $maintenant, 'updated_at' => $maintenant,
                ];
            }
            DB::table('lignes_budget_coges')->insert(array_values($lignes));
        }
        DB::table('budgets_coges')->update(['lignes' => null]);
    }
};
