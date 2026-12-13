<?php

namespace App\Domaine\CahierTextes\Services;

use App\Domaine\CahierTextes\Enums\NatureObservation;
use App\Domaine\CahierTextes\Modeles\ObservationCahier;
use App\Domaine\CahierTextes\Modeles\PageCahier;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Pedagogie\Modeles\Affectation;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Documents\Pdf;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Modeles\Periode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Le cahier de textes d'un enseignant dans une matière, tel qu'on le présente à l'inspecteur
 * (modèle papier du client, au programme éducatif ivoirien) : période par période, les séances
 * rangées par compétence et thème ; une même leçon faite dans plusieurs classes tient sur une
 * ligne ; en bas de chaque période, les observations de l'inspection et de la direction.
 *
 * @phpstan-type Seance array{classe: string, date: CarbonImmutable, debut: string, fin: string}
 * @phpstan-type Ligne array{classes: list<string>, seances: list<Seance>, activite: ?string, titre: string, objectifs: ?string,
 *     support: ?string, contenu: ?string, travail: ?string, ecrit_le: CarbonImmutable, pages: int, visees: int, vise_le: ?CarbonImmutable}
 * @phpstan-type Section array{competence: ?string, theme: ?string, lignes: list<Ligne>}
 * @phpstan-type Bloc array{periode: Periode, sections: list<Section>, seances: int, observations: array<string, list<ObservationCahier>>}
 */
final class CahierEnseignant
{
    public function __construct(private readonly Pdf $pdf) {}

    /** L'enseignant consulte et imprime son propre cahier ; qui suit les cahiers, celui de tout enseignant. */
    public function peutConsulter(User $utilisateur, int $personnelId): bool
    {
        return $utilisateur->can('cahier-textes.voir')
            || ($utilisateur->can('cahier-textes.remplir') && $utilisateur->personnel_id !== null && $utilisateur->personnel_id === $personnelId);
    }

    /**
     * Les cahiers de l'année : un par enseignant et par matière de ses affectations (les siens seulement
     * si un enseignant est donné).
     *
     * @return list<array{cle: string, personnel_id: int, matiere_id: int, enseignant: string, matiere: string}>
     */
    public function enseignements(AnneeScolaire $annee, ?int $personnelId = null): array
    {
        return Affectation::query()->with(['personnel', 'matiere'])->where('annee_scolaire_id', $annee->id)
            ->when($personnelId !== null, fn ($q) => $q->where('personnel_id', $personnelId))->get()
            ->unique(fn (Affectation $a) => $a->personnel_id.'-'.$a->matiere_id)
            ->map(fn (Affectation $a) => [
                'cle' => $a->personnel_id.'-'.$a->matiere_id, 'personnel_id' => $a->personnel_id, 'matiere_id' => $a->matiere_id,
                'enseignant' => $a->personnel->nomComplet(), 'matiere' => $a->matiere->libelle,
            ])
            ->sortBy(fn (array $e) => [$e['enseignant'], $e['matiere']])->values()->all();
    }

    /** @return Collection<int, Periode> */
    public function periodes(AnneeScolaire $annee): Collection
    {
        return Periode::query()->where('annee_scolaire_id', $annee->id)->orderBy('ordre')->get()->toBase();
    }

    /**
     * La période en cours, sinon la dernière commencée, sinon la première.
     *
     * @param  Collection<int, Periode>  $periodes
     */
    public function periodeCourante(Collection $periodes): ?Periode
    {
        $aujourdhui = CarbonImmutable::today();

        return $periodes->first(fn (Periode $p) => $p->date_debut->lte($aujourdhui) && $p->date_fin->gte($aujourdhui))
            ?? $periodes->filter(fn (Periode $p) => $p->date_debut->lte($aujourdhui))->last()
            ?? $periodes->first();
    }

    /**
     * Le cahier, période par période (une seule si elle est donnée ; sinon les périodes commencées
     * et celles qui ont déjà des pages ou des observations).
     *
     * @return array{classes: list<string>, periodes: list<Bloc>}
     */
    public function cahier(Personnel $personnel, Matiere $matiere, AnneeScolaire $annee, ?Periode $seule = null): array
    {
        $periodes = $seule !== null ? collect([$seule]) : $this->periodes($annee);
        if ($periodes->isEmpty()) {
            return ['classes' => [], 'periodes' => []];
        }
        $pages = PageCahier::query()->with(['classe', 'chapitre'])->where('personnel_id', $personnel->id)->where('matiere_id', $matiere->id)
            ->whereBetween('date_seance', [$periodes->first()->date_debut->toDateString(), ($seule !== null ? $seule->date_fin : $annee->date_fin)->toDateString()])
            ->orderBy('date_seance')->orderBy('heure_debut')->get();
        $observations = ObservationCahier::query()->where('personnel_id', $personnel->id)->where('matiere_id', $matiere->id)
            ->whereIn('periode_id', $periodes->pluck('id'))->orderBy('date_observation')->orderBy('id')->get()->groupBy('periode_id');

        // Une page entre les dates de deux périodes (vacances) va à la période qui précède.
        $parPeriode = $pages->groupBy(fn (PageCahier $p) => ($periodes->filter(fn (Periode $periode) => $periode->date_debut->lte($p->date_seance))->last() ?? $periodes->first())->id);
        $aujourdhui = CarbonImmutable::today();
        $blocs = [];
        foreach ($periodes as $periode) {
            $siennes = $parPeriode->get($periode->id, collect());
            $sesObservations = $observations->get($periode->id, collect());
            if ($seule === null && $periode->date_debut->isAfter($aujourdhui) && $siennes->isEmpty() && $sesObservations->isEmpty()) {
                continue;
            }
            $blocs[] = [
                'periode' => $periode,
                'sections' => $this->sections($siennes),
                'seances' => $siennes->count(),
                'observations' => [
                    NatureObservation::Inspection->value => $sesObservations->where('nature', NatureObservation::Inspection)->values()->all(),
                    NatureObservation::Direction->value => $sesObservations->where('nature', NatureObservation::Direction)->values()->all(),
                ],
            ];
        }

        return [
            'classes' => $pages->pluck('classe')->unique('id')->sortBy('nom')->pluck('nom')->values()->all(),
            'periodes' => $blocs,
        ];
    }

    public function pdf(Personnel $personnel, Matiere $matiere, AnneeScolaire $annee, ?Periode $seule, int $entiteId): string
    {
        return $this->pdf->depuisVue('pdf.cahier-textes.cahier', [
            'entite' => Entite::query()->findOrFail($entiteId),
            'annee' => $annee,
            'personnel' => $personnel,
            'matiere' => $matiere,
            'seule' => $seule,
            'cahier' => $this->cahier($personnel, $matiere, $annee, $seule),
        ]);
    }

    /**
     * Les pages d'une période, rangées par compétence et thème (dans l'ordre où ils sont abordés) ;
     * les pages identiques (même leçon recopiée vers d'autres classes) forment une seule ligne.
     *
     * @param  Collection<int, PageCahier>  $pages  triées par date et heure
     * @return list<Section>
     */
    private function sections(Collection $pages): array
    {
        $sections = [];
        foreach ($pages as $page) {
            $competence = $page->chapitre?->competence;
            $theme = $page->chapitre?->theme;
            $cleSection = mb_strtolower(($competence ?? '').'|'.($theme ?? ''));
            $sections[$cleSection] ??= ['competence' => $competence, 'theme' => $theme, 'lignes' => []];
            $cleLigne = implode('|', [$page->chapitre_id ?? 0, mb_strtolower(trim($page->titre)), $page->activite, $page->objectifs, $page->support, $page->contenu, $page->travail]);
            $ligne = $sections[$cleSection]['lignes'][$cleLigne] ?? [
                'classes' => [], 'seances' => [], 'activite' => $page->activite, 'titre' => $page->titre, 'objectifs' => $page->objectifs,
                'support' => $page->support, 'contenu' => $page->contenu, 'travail' => $page->travail,
                'ecrit_le' => CarbonImmutable::parse($page->created_at), 'pages' => 0, 'visees' => 0, 'vise_le' => null,
            ];
            if (! in_array($page->classe->nom, $ligne['classes'], true)) {
                $ligne['classes'][] = $page->classe->nom;
            }
            $debut = CarbonImmutable::createFromFormat('!H:i', $page->heure()) ?: CarbonImmutable::today();
            $ligne['seances'][] = ['classe' => $page->classe->nom, 'date' => $page->date_seance, 'debut' => $page->heure(), 'fin' => $debut->addMinutes($page->minutes)->format('H:i')];
            $ligne['pages']++;
            if ($page->vise_le !== null) {
                $ligne['visees']++;
                $ligne['vise_le'] = $ligne['vise_le'] === null ? $page->vise_le : $ligne['vise_le']->max($page->vise_le);
            }
            $sections[$cleSection]['lignes'][$cleLigne] = $ligne;
        }

        return array_values(array_map(fn (array $s) => ['competence' => $s['competence'], 'theme' => $s['theme'], 'lignes' => array_values($s['lignes'])], $sections));
    }
}
