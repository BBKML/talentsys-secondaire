<?php

namespace App\Domaine\Evaluations\Services;

use App\Domaine\Evaluations\Enums\DecisionAnnuelle;
use App\Domaine\Evaluations\Enums\Distinction;
use App\Domaine\Evaluations\Enums\EtatGenerationBulletins;
use App\Domaine\Evaluations\Modeles\Bulletin;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Modeles\MoyenneBulletin;
use App\Domaine\Pedagogie\Enums\GroupeBulletin;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Socle\Documents\Pdf;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Modeles\Periode;
use App\Domaine\Socle\Support\Nombre;
use App\Domaine\Socle\Support\Redaction;
use Illuminate\Support\Collection;

/**
 * Procès-verbal de notes d'une classe (demande du 28/12/2026, d'après TalentSys Supérieur) : une ligne par
 * élève, une colonne par matière, total, moyenne, rang et distinction. À ne pas confondre avec le
 * procès-verbal du conseil (ProcesVerbaux), qui raconte la séance.
 *
 * Avant la clôture du conseil, il est calculé sur les notes du moment et marqué « provisoire » ; ensuite il
 * reprend les bulletins en vigueur, valeur pour valeur. Le PV annuel n'existe qu'après le conseil de fin d'année.
 *
 * @phpstan-type ColonnePv array{id: int, libelle: string, court: string, coefficient: string, facultative: bool, groupe: string, statistiques: array{moyenne: ?string, plus_forte: ?string, plus_faible: ?string, classes: int, au_moins_10: int}}
 * @phpstan-type LignePv array{inscription_id: int, matricule: string, nom: string, sexe: string, naissance: string, lieu: string, nationalite: string, groupes: array<string, array{points: ?string, moyenne: ?string}>, notes: array<int, string>, points: string, coefficients: string, moyenne: string, rang: string, distinction: string}
 * @phpstan-type DonneesPv array{provisoire: bool, colonnes: list<ColonnePv>, lignes: list<LignePv>, statistiques: array{moyenne: ?string, plus_forte: ?string, plus_faible: ?string, classes: int, au_moins_10: int}}
 * @phpstan-type DonneesAnnuelles array{periodes: list<string>, statistiques_periodes: list<array{moyenne: ?string, plus_forte: ?string, plus_faible: ?string, classes: int, au_moins_10: int}>, examen: ?string, lignes: list<array{inscription_id: int, matricule: string, nom: string, sexe: string, naissance: string, lieu: string, nationalite: string, periodes: list<string>, rangs: list<string>, moyenne: string, rang: string, examen: string, decision: string, issue: string}>, statistiques: array{moyenne: ?string, plus_forte: ?string, plus_faible: ?string, classes: int, au_moins_10: int}, decisions: list<array{libelle: string, nombre: int, part: string}>}
 */
final class PvNotes
{
    public function __construct(
        private readonly Resultats $resultats,
        private readonly Bulletins $bulletins,
        private readonly Pdf $pdf,
        private readonly PvNotesExcel $excel,
    ) {}

    /**
     * Classes de l'année de la période (d'un niveau, au choix) et état de leur PV de notes.
     *
     * @param  Periode|null  $periode  vide : le PV annuel
     * @return list<array{id: int, nom: string, definitif: bool}>
     */
    public function classes(int $anneeId, ?Periode $periode, ?int $niveauId = null): array
    {
        $classes = Classe::query()->with('niveau')->where('annee_scolaire_id', $anneeId)->where('archivee', false)
            ->when($niveauId, fn ($q) => $q->where('niveau_id', $niveauId))->get()
            ->sortBy(fn (Classe $c) => [$c->niveau->ordre, $c->nom]);
        $jugement = $periode ?? $this->dernierePeriode($anneeId);
        $conseils = $jugement === null ? collect()
            : ConseilClasse::query()->where('periode_id', $jugement->id)->whereIn('classe_id', $classes->modelKeys())->get()->keyBy('classe_id');

        return $classes->map(fn (Classe $c) => [
            'id' => $c->id, 'nom' => $c->nom, 'definitif' => $this->estArrete($conseils->get($c->id), $periode === null),
        ])->values()->all();
    }

    /** @return DonneesPv */
    public function donnees(Classe $classe, Periode $periode): array
    {
        $conseil = ConseilClasse::query()->where('periode_id', $periode->id)->where('classe_id', $classe->id)->first();

        return $conseil !== null && $this->estArrete($conseil) ? $this->depuisBulletins($classe, $conseil) : $this->depuisNotes($classe, $periode);
    }

    /**
     * PV annuel : bulletins annuels en vigueur, figés par le conseil de fin d'année.
     *
     * @return DonneesAnnuelles
     */
    public function donneesAnnuelles(Classe $classe): array
    {
        $periode = $this->dernierePeriode($classe->annee_scolaire_id);
        $conseil = $periode === null ? null : ConseilClasse::query()->where('periode_id', $periode->id)->where('classe_id', $classe->id)->first();
        if ($conseil === null || ! $this->estArrete($conseil, true)) {
            throw new RegleMetierException('Le PV de notes annuel s’édite après le conseil de fin d’année : tenez d’abord le conseil de la dernière période.');
        }
        $bulletins = $this->bulletins->enVigueur($conseil, true);
        $premier = $bulletins->first()?->donnees['contenu'] ?? [];

        $comptes = ['Admis' => 0, 'Redoublants' => 0, 'Réorientés' => 0, 'Exclus' => 0, 'Sans décision' => 0];
        $lignes = [];
        foreach ($bulletins as $bulletin) {
            $c = $bulletin->donnees['contenu'];
            $issue = match ($c['decision_courte'] ?? null) {
                DecisionAnnuelle::Admis->court() => 'Admis',
                DecisionAnnuelle::Redouble->court(), DecisionAnnuelle::AutoriseRedoubler->court() => 'Redoublants',
                DecisionAnnuelle::Reoriente->court() => 'Réorientés',
                DecisionAnnuelle::Exclu->court() => 'Exclus',
                default => 'Sans décision',
            };
            $comptes[$issue]++;
            $lignes[] = $this->identiteFigee($bulletin) + [
                'issue' => $issue,
                'rangs' => array_map(fn (array $p) => (string) ($p['rang'] ?? ''), $c['periodes']),
                'periodes' => array_map(fn (array $p) => ($p['moyenne'] ?? '—').(($p['reportee'] ?? null) ? ' (rep.)' : ''), $c['periodes']),
                'moyenne' => $c['moyenne'] ?? 'NC',
                'rang' => $c['non_classe'] ? 'NC' : (string) $c['rang'],
                'examen' => (string) ($c['examen']['resultat'] ?? ''),
                'decision' => Redaction::accorder($c['decision'] ?? '', $c['eleve']['sexe'] ?? null),
            ];
        }
        $effectif = (string) max(1, count($lignes));

        return [
            'periodes' => array_column($premier['periodes'] ?? [], 'libelle'),
            // Par le moteur, comme les bulletins (moyenne tronquée ou arrondie selon le réglage) ; sans les moyennes reportées.
            'statistiques_periodes' => array_map(fn (int $p) => $this->resultats->moteur($classe->entite_id)->moyennes()->statistiques(
                $bulletins->map(fn (Bulletin $b) => $b->donnees['contenu']['periodes'][$p] ?? [])
                    ->filter(fn (array $lue) => ($lue['moyenne'] ?? null) !== null && ! ($lue['reportee'] ?? null))
                    ->map(fn (array $lue) => str_replace(',', '.', (string) $lue['moyenne']))
                    ->filter(fn (string $moyenne) => is_numeric($moyenne))->values()->all()), array_keys($premier['periodes'] ?? [])),
            'examen' => $premier['examen']['nom'] ?? null,
            'lignes' => $lignes,
            'statistiques' => $this->statistiquesGenerales($bulletins, $classe),
            'decisions' => array_map(fn (string $libelle, int $nombre) => [
                'libelle' => $libelle, 'nombre' => $nombre, 'part' => Nombre::pourcentage(bcdiv(bcadd(bcdiv((string) ($nombre * 100), $effectif, 4), '0.05', 4), '1', 1)),
            ], array_keys($comptes), $comptes),
        ];
    }

    public function pdf(Classe $classe, ?Periode $periode): string
    {
        $classe->loadMissing(['anneeScolaire', 'professeurPrincipal']);

        return $this->pdf->depuisVue($periode === null ? 'pdf.evaluations.pv-notes-annuel' : 'pdf.evaluations.pv-notes', [
            'classe' => $classe,
            'periode' => $periode,
            'annee' => $classe->anneeScolaire,
            'entite' => Entite::query()->findOrFail($classe->entite_id),
            'pv' => $periode === null ? $this->donneesAnnuelles($classe) : $this->donnees($classe, $periode),
        ], 'landscape');
    }

    /** Le même PV en Excel, à la présentation de TalentSys Supérieur (PvNotesExcel). */
    public function excel(Classe $classe, ?Periode $periode): string
    {
        $classe->loadMissing(['anneeScolaire', 'professeurPrincipal']);

        return $periode === null ? $this->excel->annee($classe, $this->donneesAnnuelles($classe)) : $this->excel->periode($classe, $periode, $this->donnees($classe, $periode));
    }

    /** Séance close et bulletins tous générés : le PV ne se calcule plus, il se relit. */
    private function estArrete(?ConseilClasse $conseil, bool $annuel = false): bool
    {
        return $conseil !== null && ! $conseil->statut->estModifiable()
            && ($annuel ? $conseil->annuels_chemin : $conseil->bulletins_chemin) !== null
            && in_array($conseil->generation_etat, [null, EtatGenerationBulletins::Terminee], true);
    }

    private function dernierePeriode(int $anneeId): ?Periode
    {
        return Periode::query()->where('annee_scolaire_id', $anneeId)->orderByDesc('ordre')->first();
    }

    /** @return DonneesPv */
    private function depuisNotes(Classe $classe, Periode $periode): array
    {
        $resultats = $this->resultats->classe($classe, $periode);
        $lignes = [];
        foreach ($resultats['eleves'] as $ligne) {
            $notes = array_fill_keys($ligne['dispenses'], 'Disp.');
            foreach ($ligne['matieres'] as $matiereId => $matiere) {
                $notes[$matiereId] = Nombre::virgule($matiere['moyenne'], 'NC');
            }
            $eleve = $ligne['inscription']->eleve;
            $lignes[] = [
                'inscription_id' => $ligne['inscription']->id,
                'matricule' => (string) $eleve->matricule,
                'nom' => $eleve->nomComplet(),
                'sexe' => $eleve->sexe,
                'naissance' => $eleve->date_naissance->format('d/m/Y'),
                'lieu' => (string) $eleve->lieu_naissance,
                'nationalite' => $eleve->nationalite,
                'groupes' => $this->bilans($this->bulletins->groupes($resultats, $ligne, $classe->entite_id)),
                'notes' => $notes,
                'points' => Nombre::virgule($ligne['points']),
                'coefficients' => Nombre::decimal(bcadd($ligne['coefficients'], '0', 2)),
                'moyenne' => Nombre::virgule($ligne['moyenne'], 'NC'),
                'rang' => $ligne['classe'] ? (string) $ligne['rang'] : 'NC',
                'distinction' => $ligne['distinction'] === Distinction::Aucune ? '' : $ligne['distinction']->court(),
            ];
        }

        return [
            'provisoire' => true,
            'colonnes' => array_map(fn (array $c) => $this->colonne($c['matiere'], $c['coefficient'], $c['facultative'], $c['statistiques']), $resultats['matieres']),
            'lignes' => $lignes,
            'statistiques' => $resultats['statistiques'],
        ];
    }

    /** @return DonneesPv */
    private function depuisBulletins(Classe $classe, ConseilClasse $conseil): array
    {
        $bulletins = $this->bulletins->enVigueur($conseil);
        $moyennes = MoyenneBulletin::query()->with('matiere')->whereIn('bulletin_id', $bulletins->pluck('id'))->get();
        $parBulletin = $moyennes->groupBy('bulletin_id');
        $moteur = $this->resultats->moteur($classe->entite_id)->moyennes();
        $distinctions = collect(Distinction::cases())->mapWithKeys(fn (Distinction $d) => [$d->libelle() => $d->court()]);

        $ordre = Matiere::query()->ordreBulletin()->pluck('id')->flip();
        $colonnes = $moyennes->groupBy('matiere_id')->sortBy(fn ($liste, int $id) => $ordre[$id] ?? PHP_INT_MAX)
            ->map(function ($liste) use ($moteur) {
                $notees = $liste->where('etat', MoyenneBulletin::NOTEE)->map(fn (MoyenneBulletin $m) => (string) $m->moyenne)->values()->all();
                $coefficient = $liste->first(fn (MoyenneBulletin $m) => $m->coefficient !== null)?->coefficient;

                return $this->colonne($liste->first()->matiere, (string) $coefficient, $liste->first()->facultative, $moteur->statistiques($notees));
            })->values()->all();

        $lignes = [];
        foreach ($bulletins as $bulletin) {
            $c = $bulletin->donnees['contenu'];
            $notes = [];
            foreach ($parBulletin->get($bulletin->id, collect()) as $m) {
                $notes[$m->matiere_id] = match ($m->etat) {
                    MoyenneBulletin::DISPENSE => 'Disp.',
                    MoyenneBulletin::NC => 'NC',
                    default => Nombre::virgule($moteur->arrondir((string) $m->moyenne)),
                };
            }
            $lignes[] = $this->identiteFigee($bulletin) + [
                'groupes' => $this->bilans($c['groupes'] ?? []),
                'notes' => $notes,
                'points' => (string) ($c['total']['points'] ?? '—'),
                'coefficients' => (string) ($c['total']['coefficients'] ?? ''),
                'moyenne' => $c['moyenne'] ?? 'NC',
                'rang' => $c['non_classe'] ? 'NC' : (string) $c['rang'],
                'distinction' => (string) $distinctions->get($c['distinction'] ?? '', $c['distinction'] ?? ''),
            ];
        }

        return ['provisoire' => false, 'colonnes' => $colonnes, 'lignes' => $lignes, 'statistiques' => $this->statistiquesGenerales($bulletins, $classe)];
    }

    /**
     * Identité imprimée sur le bulletin.
     *
     * @return array{inscription_id: int, matricule: string, nom: string, sexe: string, naissance: string, lieu: string, nationalite: string}
     */
    private function identiteFigee(Bulletin $bulletin): array
    {
        $c = $bulletin->donnees['contenu'];
        [$date, $lieu] = array_pad(explode(' à ', (string) ($c['eleve']['naissance'] ?? ''), 2), 2, '');

        return [
            'inscription_id' => $bulletin->inscription_id,
            'matricule' => (string) $c['eleve']['matricule'],
            'nom' => $c['eleve']['nom'],
            'sexe' => ($c['eleve']['sexe'] ?? '') === 'Féminin' ? 'F' : 'M',
            'naissance' => $date,
            'lieu' => $lieu,
            // Absente des bulletins les plus anciens.
            'nationalite' => (string) ($c['complements']['nationalite'] ?? ''),
        ];
    }

    /**
     * Total et moyenne de chaque groupe de matières, tels qu'au bulletin (« Bilan Lettres »).
     *
     * @param  list<array<string, mixed>>  $groupes
     * @return array<string, array{points: ?string, moyenne: ?string}>
     */
    private function bilans(array $groupes): array
    {
        $bilans = [];
        foreach (GroupeBulletin::cases() as $groupe) {
            foreach ($groupes as $lu) {
                if ($lu['libelle'] === $groupe->libelle()) {
                    $bilans[$groupe->value] = ['points' => $lu['points'], 'moyenne' => $lu['moyenne']];
                }
            }
        }

        return $bilans;
    }

    /**
     * Sur les moyennes des bulletins en vigueur, comme l'écran « Résultats » : un rectificatif compte aussitôt.
     *
     * @param  Collection<int, Bulletin>  $bulletins
     * @return array{moyenne: ?string, plus_forte: ?string, plus_faible: ?string, classes: int, au_moins_10: int}
     */
    private function statistiquesGenerales(Collection $bulletins, Classe $classe): array
    {
        return $this->resultats->moteur($classe->entite_id)->moyennes()->statistiques(
            $bulletins->reject(fn (Bulletin $b) => $b->non_classe || $b->moyenne === null)->map(fn (Bulletin $b) => (string) $b->moyenne)->values()->all());
    }

    /**
     * @param  array{moyenne: ?string, plus_forte: ?string, plus_faible: ?string, classes: int, au_moins_10: int}  $statistiques
     * @return ColonnePv
     */
    private function colonne(Matiere $matiere, string $coefficient, bool $facultative, array $statistiques): array
    {
        return ['id' => $matiere->id, 'libelle' => $matiere->libelle, 'court' => $matiere->code, 'coefficient' => Nombre::decimal($coefficient),
            'facultative' => $facultative, 'groupe' => $matiere->groupe_bulletin->value, 'statistiques' => $statistiques];
    }
}
