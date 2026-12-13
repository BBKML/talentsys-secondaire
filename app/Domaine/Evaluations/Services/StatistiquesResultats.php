<?php

namespace App\Domaine\Evaluations\Services;

use App\Domaine\Evaluations\Enums\StatutBulletin;
use App\Domaine\Evaluations\Modeles\Bulletin;
use App\Domaine\Evaluations\Modeles\MoyenneBulletin;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Periode;
use App\Domaine\Socle\Services\Parametres;
use Illuminate\Support\Collection;

/**
 * Résultats officiels (EVA-13, EVA-14) : tableau d'honneur, palmarès par niveau,
 * statistiques par classe, matière et enseignant. Ils se lisent sur les bulletins
 * validés, jamais sur des moyennes provisoires ; par matière, sur leurs moyennes en nombres
 * (`moyennes_bulletin`, audit B-02), pas sur le texte imprimé.
 *
 * @phpstan-type Statistique array{effectif: int, moyenne: ?string, reussite: int, taux: ?int}
 */
final class StatistiquesResultats
{
    public function __construct(
        private readonly Resultats $resultats,
        private readonly Parametres $parametres,
    ) {}

    /**
     * Bulletins en vigueur d'une période (ou annuels si la période est vide), pour un niveau ou tous.
     *
     * @return Collection<int, Bulletin>
     */
    public function bulletins(AnneeScolaire $annee, ?Periode $periode, ?int $niveauId = null): Collection
    {
        return Bulletin::query()->with(['inscription.eleve', 'inscription.classe.niveau', 'moyennesMatieres.matiere'])
            ->where('statut', StatutBulletin::Valide)
            ->when($periode, fn ($q) => $q->where('periode_id', $periode->id), fn ($q) => $q->whereNull('periode_id'))
            ->whereHas('inscription', fn ($q) => $q->where('annee_scolaire_id', $annee->id)
                ->when($niveauId, fn ($r) => $r->whereHas('classe', fn ($c) => $c->where('niveau_id', $niveauId))))
            ->get()->toBase();
    }

    /**
     * @param  Collection<int, Bulletin>  $bulletins
     * @return list<array{classe: string, niveau: int, effectif: int, classes: int, moyenne: ?string, plus_forte: ?string, plus_faible: ?string, reussite: int, taux: ?int, tranches: array<string, int>, conseil: ?int}>
     */
    public function parClasse(Collection $bulletins, int $entiteId): array
    {
        $moteur = $this->resultats->moteur($entiteId);

        return $bulletins->groupBy(fn (Bulletin $b) => $b->donnees['contenu']['classe'])
            ->map(function (Collection $liste, string $classe) use ($moteur) {
                $moyennes = $this->moyennes($liste);
                $stats = $moteur->moyennes()->statistiques($moyennes);

                return [
                    'classe' => $classe,
                    'niveau' => $liste->first()->inscription->classe->niveau->ordre,
                    'effectif' => $liste->count(),
                    'classes' => count($moyennes),
                    'moyenne' => $stats['moyenne'],
                    'plus_forte' => $stats['plus_forte'],
                    'plus_faible' => $stats['plus_faible'],
                    'reussite' => $stats['au_moins_10'],
                    'taux' => $moyennes === [] ? null : (int) round($stats['au_moins_10'] * 100 / count($moyennes)),
                    'tranches' => $moteur->tranches($moyennes),
                    'conseil' => $liste->first()->conseil_classe_id,
                ];
            })
            ->sortBy(fn (array $l) => [$l['niveau'], $l['classe']])->values()->all();
    }

    /**
     * Par matière, sur les bulletins de période.
     *
     * @param  Collection<int, Bulletin>  $bulletins
     * @return list<array{matiere: string, effectif: int, moyenne: ?string, reussite: int, taux: ?int}>
     */
    public function parMatiere(Collection $bulletins, int $entiteId): array
    {
        $parMatiere = [];
        foreach ($bulletins as $bulletin) {
            foreach ($bulletin->moyennesMatieres as $moyenne) {
                if ($moyenne->etat === MoyenneBulletin::NOTEE) {
                    $parMatiere[$this->libelle($moyenne)][] = (string) $moyenne->moyenne;
                }
            }
        }
        ksort($parMatiere);

        $lignes = [];
        foreach ($parMatiere as $matiere => $moyennes) {
            $lignes[] = ['matiere' => (string) $matiere] + $this->statistique($moyennes, $entiteId);
        }

        return $lignes;
    }

    /**
     * Par enseignant et par matière, avec ses classes.
     *
     * @param  Collection<int, Bulletin>  $bulletins
     * @return list<array{enseignant: string, matiere: string, classes: list<string>, effectif: int, moyenne: ?string, reussite: int, taux: ?int}>
     */
    public function parEnseignant(Collection $bulletins, int $entiteId): array
    {
        $parCle = [];
        foreach ($bulletins as $bulletin) {
            foreach ($bulletin->moyennesMatieres as $moyenne) {
                if ($moyenne->enseignant === null || $moyenne->etat !== MoyenneBulletin::NOTEE) {
                    continue;
                }
                $cle = $moyenne->enseignant.'|'.$this->libelle($moyenne);
                $parCle[$cle]['classes'][$bulletin->donnees['contenu']['classe']] = true;
                $parCle[$cle]['moyennes'][] = (string) $moyenne->moyenne;
            }
        }
        ksort($parCle);
        $lignes = [];
        foreach ($parCle as $cle => $donnees) {
            [$enseignant, $matiere] = explode('|', $cle, 2);
            $classes = array_keys($donnees['classes']);
            sort($classes);
            $lignes[] = ['enseignant' => $enseignant, 'matiere' => $matiere, 'classes' => $classes] + $this->statistique($donnees['moyennes'], $entiteId);
        }

        return $lignes;
    }

    /**
     * Palmarès (EVA-13) : élèves classés du niveau, du premier au dernier, rang sur le niveau.
     *
     * @param  Collection<int, Bulletin>  $bulletins
     * @return list<array{rang: string, eleve: string, classe: string, moyenne: string, distinction: ?string}>
     */
    public function palmares(Collection $bulletins, int $entiteId): array
    {
        $classes = $bulletins->reject(fn (Bulletin $b) => $b->non_classe || $b->moyenne === null)->values();
        $rangs = $this->resultats->moteur($entiteId)->moyennes()->rangs($classes->map(fn (Bulletin $b) => (string) $b->moyenne)->all());

        return $classes->map(fn (Bulletin $b, int $i) => [
            'rang' => (string) $rangs[$i],
            'eleve' => $b->donnees['contenu']['eleve']['nom'],
            'classe' => $b->donnees['contenu']['classe'],
            'moyenne' => str_replace('.', ',', (string) $b->moyenne),
            'distinction' => $b->donnees['contenu']['distinction'] ?? null,
        ])->sortBy(fn (array $l) => [(int) $l['rang'], $l['eleve']])->values()->all();
    }

    /**
     * Tableau d'honneur (EVA-13) : les distinctions du conseil pour une période ; pour l'année,
     * les moyennes annuelles qui atteignent le seuil du tableau d'honneur.
     *
     * @param  Collection<int, Bulletin>  $bulletins
     * @return list<array{rang: string, eleve: string, classe: string, moyenne: string, distinction: ?string}>
     */
    public function tableauHonneur(Collection $bulletins, int $entiteId, bool $annuel): array
    {
        $seuil = (string) ((array) $this->parametres->valeur('evaluations.distinctions', $entiteId))['tableau_honneur'];

        return array_values(array_filter($this->palmares($bulletins, $entiteId), fn (array $l) => $annuel
            ? bccomp(str_replace(',', '.', $l['moyenne']), $seuil, 2) >= 0
            : $l['distinction'] !== null));
    }

    /** Libellé de la matière comme sur le bulletin (« (facultative) » compris). */
    private function libelle(MoyenneBulletin $moyenne): string
    {
        return $moyenne->matiere->libelle.($moyenne->facultative ? ' (facultative)' : '');
    }

    /**
     * @param  Collection<int, Bulletin>  $bulletins
     * @return list<string>
     */
    private function moyennes(Collection $bulletins): array
    {
        return $bulletins->reject(fn (Bulletin $b) => $b->non_classe || $b->moyenne === null)->map(fn (Bulletin $b) => (string) $b->moyenne)->values()->all();
    }

    /**
     * @param  list<string>  $moyennes
     * @return Statistique
     */
    private function statistique(array $moyennes, int $entiteId): array
    {
        $stats = $this->resultats->moteur($entiteId)->moyennes()->statistiques($moyennes);

        return [
            'effectif' => count($moyennes),
            'moyenne' => $stats['moyenne'],
            'reussite' => $stats['au_moins_10'],
            'taux' => $moyennes === [] ? null : (int) round($stats['au_moins_10'] * 100 / count($moyennes)),
        ];
    }
}
