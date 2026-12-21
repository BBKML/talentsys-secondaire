<?php

namespace App\Domaine\Socle\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Finances\Enums\StatutDepense;
use App\Domaine\Finances\Enums\StatutEncaissement;
use App\Domaine\Finances\Services\RapportsFinanciers;
use App\Domaine\Pedagogie\Enums\FonctionPersonnel;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Support\Classeur;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Tableau de bord consolidé du groupe (Phase 2, module 5) : les indicateurs clés de chaque
 * campus côte à côte, et leur total. Un compte ne voit que les campus actifs où il a
 * « groupe.voir » (le super administrateur : tous) ; les montants, que là où il a
 * « finances.voir ». Lecture seule : rien n'est écrit.
 */
final class TableauGroupe
{
    public function __construct(
        private readonly Comptes $comptes,
        private readonly EntiteCourante $entiteCourante,
        private readonly RapportsFinanciers $rapports,
    ) {}

    /** @return Collection<int, Entite> */
    public function campus(User $utilisateur): Collection
    {
        return Entite::query()->actives()->orderByDesc('siege_unique')->orderBy('nom')->get()->toBase()
            ->filter(fn (Entite $e) => $this->peut($utilisateur, $e->id, 'groupe.voir'))->values();
    }

    public function peut(User $utilisateur, int $entiteId, string $permission): bool
    {
        return in_array($permission, $this->comptes->permissionsDans($utilisateur, $entiteId), true);
    }

    /**
     * @return array{annee: ?AnneeScolaire, lignes: list<array<string, mixed>>, total: array<string, mixed>, finances: bool}
     */
    public function indicateurs(User $utilisateur): array
    {
        $annee = AnneeScolaire::active();
        $campus = $this->campus($utilisateur);
        $lignes = $campus->map(fn (Entite $entite) => $this->ligne($entite, $annee, $this->peut($utilisateur, $entite->id, 'finances.voir')))->all();

        return [
            'annee' => $annee,
            'lignes' => $lignes,
            'total' => $this->total($lignes),
            'finances' => collect($lignes)->contains(fn (array $l) => $l['finances'] !== null),
        ];
    }

    /** @return array<string, mixed> */
    private function ligne(Entite $entite, ?AnneeScolaire $annee, bool $finances): array
    {
        $debutMois = CarbonImmutable::today()->startOfMonth();
        $inscrits = $annee === null ? collect() : DB::table('inscriptions')->join('eleves', 'eleves.id', '=', 'inscriptions.eleve_id')
            ->where('inscriptions.entite_id', $entite->id)->where('inscriptions.annee_scolaire_id', $annee->id)
            ->where('inscriptions.etat', EtatInscription::Active->value)
            ->groupBy('eleves.sexe')->pluck(DB::raw('count(*)'), 'eleves.sexe');
        $personnel = DB::table('entite_personnel')->join('personnels', 'personnels.id', '=', 'entite_personnel.personnel_id')
            ->where('entite_personnel.entite_id', $entite->id)->where('personnels.actif', true)
            ->groupBy('personnels.fonction')->pluck(DB::raw('count(*)'), 'personnels.fonction');
        $absences = DB::table('absences')->where('entite_id', $entite->id)->where('date_absence', '>=', $debutMois)
            ->groupBy('type')->pluck(DB::raw('count(*)'), 'type');

        return [
            'entite' => $entite,
            'eleves' => (int) $inscrits->sum(),
            'filles' => (int) ($inscrits['F'] ?? 0),
            'garcons' => (int) ($inscrits['M'] ?? 0),
            'classes' => $annee === null ? 0 : DB::table('classes')->where('entite_id', $entite->id)->where('annee_scolaire_id', $annee->id)->where('archivee', false)->count(),
            'personnel' => (int) $personnel->sum(),
            'enseignants' => (int) ($personnel[FonctionPersonnel::Enseignant->value] ?? 0),
            'absences_mois' => (int) ($absences['absence'] ?? 0),
            'retards_mois' => (int) ($absences['retard'] ?? 0),
            'resultats' => $annee === null ? null : $this->resultats($entite, $annee),
            'finances' => $finances && $annee !== null ? $this->finances($entite, $annee, $debutMois) : null,
        ];
    }

    /**
     * Dernière période de l'année dont des bulletins sont validés : moyenne des moyennes et
     * part des élèves à 10 ou plus.
     *
     * @return array{periode: string, bulletins: int, somme: string, moyenne: ?string, reussis: int}|null
     */
    private function resultats(Entite $entite, AnneeScolaire $annee): ?array
    {
        $periode = DB::table('periodes')->where('entite_id', $entite->id)->where('annee_scolaire_id', $annee->id)
            ->whereExists(fn ($q) => $q->from('bulletins')->whereColumn('bulletins.periode_id', 'periodes.id')->where('bulletins.statut', 'valide'))
            ->orderByDesc('ordre')->first(['id', 'libelle']);
        if ($periode === null) {
            return null;
        }
        $stats = DB::table('bulletins')->where('entite_id', $entite->id)->where('periode_id', $periode->id)->where('statut', 'valide')->whereNotNull('moyenne')
            ->selectRaw('count(*) as n, sum(moyenne) as somme, sum(case when moyenne >= 10 then 1 else 0 end) as reussis')->first();
        $n = (int) ($stats->n ?? 0);

        return [
            'periode' => (string) $periode->libelle,
            'bulletins' => $n,
            'somme' => $n > 0 ? (string) $stats->somme : '0',
            'moyenne' => $n > 0 ? bcdiv((string) $stats->somme, (string) $n, 2) : null,
            'reussis' => (int) ($stats->reussis ?? 0),
        ];
    }

    /**
     * Recouvrement de l'année et mouvements du mois d'un campus (aussi pour la page « Campus »).
     *
     * @return array{attendu: int, encaisse: int, reste: int, mois: int, depenses_mois: int}
     */
    public function finances(Entite $entite, AnneeScolaire $annee, CarbonImmutable $debutMois): array
    {
        $classes = collect($this->entiteCourante->pour($entite->id, fn () => $this->rapports->recouvrement($annee)));

        return [
            'attendu' => (int) $classes->sum('attendu'),
            'encaisse' => (int) $classes->sum('encaisse'),
            'reste' => (int) $classes->sum('reste'),
            'mois' => (int) DB::table('encaissements')->where('entite_id', $entite->id)->where('statut', StatutEncaissement::Valide->value)->where('encaisse_le', '>=', $debutMois)->sum('montant'),
            'depenses_mois' => (int) DB::table('depenses')->where('entite_id', $entite->id)->where('statut', StatutDepense::Payee->value)->where('date_depense', '>=', $debutMois)->sum('montant'),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $lignes
     * @return array<string, mixed>
     */
    private function total(array $lignes): array
    {
        $l = collect($lignes);
        $somme = fn (string $cle) => (int) $l->sum($cle);
        $resultats = $l->pluck('resultats')->filter();
        $bulletins = (int) $resultats->sum('bulletins');
        $finances = $l->pluck('finances')->filter();

        return [
            'eleves' => $somme('eleves'), 'filles' => $somme('filles'), 'garcons' => $somme('garcons'),
            'classes' => $somme('classes'), 'personnel' => $somme('personnel'), 'enseignants' => $somme('enseignants'),
            'absences_mois' => $somme('absences_mois'), 'retards_mois' => $somme('retards_mois'),
            // Moyenne du groupe pondérée par le nombre de bulletins de chaque campus.
            'resultats' => $bulletins === 0 ? null : [
                'periode' => $resultats->pluck('periode')->unique()->implode(', '),
                'bulletins' => $bulletins,
                'moyenne' => bcdiv($resultats->reduce(fn (string $s, array $r) => bcadd($s, $r['somme'], 2), '0'), (string) $bulletins, 2),
                'reussis' => (int) $resultats->sum('reussis'),
            ],
            'finances' => $finances->isEmpty() ? null : collect(['attendu', 'encaisse', 'reste', 'mois', 'depenses_mois'])
                ->mapWithKeys(fn (string $cle) => [$cle => (int) $finances->sum($cle)])->all(),
        ];
    }

    public static function taux(int $part, int $tout): ?string
    {
        return $tout > 0 ? bcdiv(bcmul((string) $part, '100', 2), (string) $tout, 1) : null;
    }

    /** Classeur Excel du tableau consolidé : une ligne par campus, puis le total. */
    public function excel(User $utilisateur): string
    {
        $donnees = $this->indicateurs($utilisateur);
        $colonnes = ['Campus', 'Code', 'Siège', 'Élèves', 'Filles', 'Garçons', 'Classes', 'Personnel', 'Enseignants', 'Absences du mois', 'Retards du mois', 'Période', 'Moyenne', 'Réussite (%)'];
        if ($donnees['finances']) {
            array_push($colonnes, 'Attendu', 'Encaissé', 'Reste', 'Recouvrement (%)', 'Encaissé ce mois', 'Dépenses du mois');
        }

        $classeur = new Spreadsheet;
        $feuille = $classeur->getActiveSheet();
        $feuille->setTitle('Groupe');
        $feuille->fromArray([['Tableau de bord du groupe — '.($donnees['annee']->libelle ?? 'aucune année active').' — '.now()->format('d/m/Y H:i')]], null, 'A1');
        $feuille->fromArray([$colonnes], null, 'A3');

        $rangee = 4;
        $lignes = array_merge($donnees['lignes'], [['entite' => null] + $donnees['total']]);
        foreach ($lignes as $ligne) {
            $resultats = $ligne['resultats'];
            $entite = $ligne['entite'] instanceof Entite ? $ligne['entite'] : null;
            $valeurs = [
                $entite === null ? 'Total du groupe' : $entite->nom, $entite === null ? '' : $entite->code, $entite?->estSiege() ? 'Oui' : '',
                $ligne['eleves'], $ligne['filles'], $ligne['garcons'], $ligne['classes'], $ligne['personnel'], $ligne['enseignants'],
                $ligne['absences_mois'], $ligne['retards_mois'],
                $resultats['periode'] ?? '', $resultats['moyenne'] ?? '', $resultats ? self::taux($resultats['reussis'], $resultats['bulletins']) : '',
            ];
            if ($donnees['finances']) {
                $f = $ligne['finances'];
                array_push($valeurs, $f['attendu'] ?? '', $f['encaisse'] ?? '', $f['reste'] ?? '', $f ? self::taux($f['encaisse'], $f['attendu']) : '', $f['mois'] ?? '', $f['depenses_mois'] ?? '');
            }
            foreach ($valeurs as $i => $valeur) {
                $cellule = $feuille->getCell([$i + 1, $rangee]);
                is_int($valeur) ? $cellule->setValue($valeur) : $cellule->setValueExplicit((string) $valeur, DataType::TYPE_STRING);
            }
            $rangee++;
        }
        $formats = array_fill_keys(['Élèves', 'Filles', 'Garçons', 'Classes', 'Personnel', 'Enseignants', 'Absences du mois', 'Retards du mois'], Classeur::ENTIER)
            + ['Moyenne' => Classeur::DECIMAL, 'Réussite (%)' => Classeur::TAUX, 'Recouvrement (%)' => Classeur::TAUX]
            + array_fill_keys(['Attendu', 'Encaissé', 'Reste', 'Encaissé ce mois', 'Dépenses du mois'], Classeur::MONTANT);
        // Plusieurs campus : l'en-tête imprimé ne porte pas le nom d'un seul.
        Classeur::presenter($feuille, entete: 3, formats: $formats, titre: 'Tableau de bord du groupe', etablissement: '', total: true);

        ob_start();
        (new Xlsx($classeur))->save('php://output');

        return (string) ob_get_clean();
    }
}
