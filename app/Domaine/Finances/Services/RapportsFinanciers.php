<?php

namespace App\Domaine\Finances\Services;

use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Finances\Enums\EtatEcheance;
use App\Domaine\Finances\Enums\EtatObligation;
use App\Domaine\Finances\Enums\StatutDepense;
use App\Domaine\Finances\Enums\StatutEncaissement;
use App\Domaine\Finances\Enums\TypeMouvementCaisse;
use App\Domaine\Finances\Modeles\Depense;
use App\Domaine\Finances\Modeles\Echeance;
use App\Domaine\Finances\Modeles\Encaissement;
use App\Domaine\Finances\Modeles\MouvementCaisse;
use App\Domaine\Finances\Modeles\Obligation;
use App\Domaine\Finances\Modeles\SessionCaisse;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Support\Montant;
use App\Domaine\Socle\Support\Nombre;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Rapports financiers (FIN-13), produits depuis les mêmes données que les relevés
 * des élèves : le recouvrement d'une classe égale la somme de leurs relevés
 * (CA-FIN-06) ; un reçu annulé est exclu des totaux (CA-FIN-05).
 *
 * Chaque rapport est une liste de tableaux (titre, colonnes, lignes, total),
 * affichés à l'écran et exportés tels quels en Excel (FIN-14).
 */
final class RapportsFinanciers
{
    public const RAPPORTS = [
        'encaissements' => 'Encaissements de la période',
        'journal' => 'Journal de caisse',
        'recouvrement' => 'Recouvrement par classe',
        'echeances' => 'Échéances à venir',
        'depenses' => 'Dépenses par catégorie',
    ];

    public function __construct(private readonly ComptesEleves $comptes) {}

    /** Somme encaissée sur les relevés des élèves de la classe. */
    public function recouvrementClasse(Classe $classe): int
    {
        return Inscription::query()
            ->where('classe_id', $classe->id)
            ->where('annee_scolaire_id', $classe->annee_scolaire_id)
            ->get()
            ->sum(fn (Inscription $inscription) => $this->comptes->situation($inscription)['regle']);
    }

    /**
     * Valeur d'une cellule telle qu'on l'affiche : montant avec séparateur de milliers, décimal à
     * virgule (D-30). Les lignes gardent la valeur brute pour l'export Excel.
     *
     * @param  array{libelle: string, montant?: bool, decimal?: bool}  $colonne
     */
    public static function afficher(array $colonne, int|string|null $valeur): int|string|null
    {
        if ($valeur === null) {
            return null;
        }

        return match (true) {
            $colonne['montant'] ?? false => Montant::formater((int) $valeur, false),
            $colonne['decimal'] ?? false => Nombre::virgule($valeur),
            default => $valeur,
        };
    }

    /**
     * Recouvrement par classe : attendu (dû net, hors part annulée), encaissé, reste, taux.
     *
     * @return list<array{classe: Classe, eleves: int, attendu: int, encaisse: int, reste: int, taux: ?string}>
     */
    public function recouvrement(AnneeScolaire $annee): array
    {
        $classes = Classe::query()->with('niveau')->where('annee_scolaire_id', $annee->id)->get()
            ->sortBy(fn (Classe $c) => [$c->niveau->ordre, $c->nom])->values();
        // Totaux calculés dans la base : charger chaque obligation et ses échéances prenait 0,3 à
        // 0,5 s par campus (accueil de la direction, tableau du groupe). Même règle qu'Echeance::reste().
        $sommes = Obligation::query()
            ->join('echeances', 'echeances.obligation_id', '=', 'obligations.id')
            ->join('inscriptions', 'inscriptions.id', '=', 'obligations.inscription_id')
            ->where('obligations.etat', EtatObligation::Active->value)
            ->where('inscriptions.annee_scolaire_id', $annee->id)
            ->groupBy('inscriptions.classe_id')
            ->selectRaw('inscriptions.classe_id, SUM(echeances.montant_regle) AS encaisse,
                SUM(CASE WHEN echeances.etat = ? THEN 0 ELSE echeances.montant - echeances.montant_regle - echeances.montant_annule END) AS reste', [EtatEcheance::Annulee->value])
            ->toBase()->get()->keyBy('classe_id');
        $effectifs = Inscription::query()->where('annee_scolaire_id', $annee->id)->where('etat', EtatInscription::Active)
            ->selectRaw('classe_id, COUNT(*) AS n')->groupBy('classe_id')->pluck('n', 'classe_id');

        return $classes->map(function (Classe $classe) use ($sommes, $effectifs) {
            $encaisse = (int) ($sommes->get($classe->id)->encaisse ?? 0);
            $reste = (int) ($sommes->get($classe->id)->reste ?? 0);
            $attendu = $encaisse + $reste;

            return [
                'classe' => $classe, 'eleves' => (int) $effectifs->get($classe->id, 0),
                'attendu' => $attendu, 'encaisse' => $encaisse, 'reste' => $reste,
                'taux' => $attendu > 0 ? bcdiv(bcmul((string) $encaisse, '100', 2), (string) $attendu, 1) : null,
            ];
        })->all();
    }

    /**
     * Rapport prêt à afficher ou à exporter.
     *
     * @param  array{du?: ?string, au?: ?string, session?: ?int, jours?: ?int}  $filtres
     * @return array{titre: string, sous_titre: string, tableaux: list<array{titre: string, colonnes: list<array{libelle: string, montant?: bool}>, lignes: list<list<int|string|null>>, total: ?list<int|string|null>}>}
     */
    public function rapport(string $cle, array $filtres, ?AnneeScolaire $annee): array
    {
        $du = $this->date($filtres['du'] ?? null) ?? CarbonImmutable::today()->startOfMonth();
        $au = $this->date($filtres['au'] ?? null) ?? CarbonImmutable::today();
        $periode = 'Du '.$du->format('d/m/Y').' au '.$au->format('d/m/Y');

        return match ($cle) {
            'encaissements' => ['titre' => self::RAPPORTS['encaissements'], 'sous_titre' => $periode, 'tableaux' => $this->encaissements($du, $au)],
            'journal' => $this->journal($filtres['session'] ?? null),
            'recouvrement' => [
                'titre' => self::RAPPORTS['recouvrement'], 'sous_titre' => $annee ? 'Année '.$annee->libelle.', à ce jour' : 'Aucune année active',
                'tableaux' => $annee ? [$this->tableauRecouvrement($annee)] : [],
            ],
            'echeances' => $this->echeances(max(1, min(180, (int) ($filtres['jours'] ?? 30)))),
            'depenses' => ['titre' => self::RAPPORTS['depenses'], 'sous_titre' => $periode, 'tableaux' => $this->depenses($du, $au)],
            default => throw new \InvalidArgumentException("Rapport inconnu : $cle"),
        };
    }

    /**
     * Sessions de caisse récentes, pour choisir le journal à afficher.
     *
     * @return Collection<int, SessionCaisse>
     */
    public function sessionsRecentes(int $nombre = 30)
    {
        return SessionCaisse::query()->with('caissier')->orderByDesc('ouverte_le')->limit($nombre)->get();
    }

    /**
     * Chiffres de la direction : encaissé aujourd'hui et ce mois, recouvrement de l'année, dépenses du mois.
     *
     * @return array{jour: int, mois: int, taux: ?string, depenses: int}
     */
    public function tableauDirection(?AnneeScolaire $annee): array
    {
        $valides = fn () => Encaissement::query()->where('statut', StatutEncaissement::Valide);
        $classes = $annee ? collect($this->recouvrement($annee)) : collect();
        $attendu = $classes->sum('attendu');

        return [
            'jour' => (int) $valides()->where('encaisse_le', '>=', CarbonImmutable::today())->where('encaisse_le', '<', CarbonImmutable::tomorrow())->sum('montant'),
            'mois' => (int) $valides()->where('encaisse_le', '>=', CarbonImmutable::today()->startOfMonth())->sum('montant'),
            'taux' => $attendu > 0 ? bcdiv(bcmul((string) $classes->sum('encaisse'), '100', 2), (string) $attendu, 1) : null,
            'depenses' => (int) Depense::query()->where('statut', StatutDepense::Payee)->where('date_depense', '>=', CarbonImmutable::today()->startOfMonth())->sum('montant'),
        ];
    }

    /** @return list<array{titre: string, colonnes: list<array{libelle: string, montant?: bool}>, lignes: list<list<int|string|null>>, total: ?list<int|string|null>}> */
    private function encaissements(CarbonImmutable $du, CarbonImmutable $au): array
    {
        $recus = Encaissement::query()
            ->with(['modePaiement', 'caissier', 'inscription.eleve', 'inscription.classe', 'allocations.echeance.obligation.typeFrais'])
            ->where('statut', StatutEncaissement::Valide)
            ->whereBetween('encaisse_le', [$du->startOfDay(), $au->endOfDay()])
            ->orderBy('encaisse_le')->orderBy('id')->get();
        $total = (int) $recus->sum('montant');
        $synthese = fn (string $titre, string $colonne, $groupes) => [
            'titre' => $titre,
            'colonnes' => [['libelle' => $colonne], ['libelle' => 'Nombre'], ['libelle' => 'Montant', 'montant' => true]],
            'lignes' => $groupes->map(fn ($g, $cle) => [$cle, $g['nombre'], $g['montant']])->sortByDesc(2)->values()->all(),
            'total' => ['Total', $recus->count(), $total],
        ];

        $parType = [];
        foreach ($recus as $recu) {
            foreach ($recu->allocations as $allocation) {
                $libelle = $allocation->echeance->obligation->typeFrais->libelle;
                $parType[$libelle] ??= ['nombre' => 0, 'montant' => 0];
                $parType[$libelle]['montant'] += $allocation->montant;
                $parType[$libelle]['nombre']++;
            }
        }

        return [
            $synthese('Par mode de paiement', 'Mode', $recus->groupBy(fn ($r) => $r->modePaiement->libelle)->map(fn ($g) => ['nombre' => $g->count(), 'montant' => (int) $g->sum('montant')])),
            [
                'titre' => 'Par type de frais',
                'colonnes' => [['libelle' => 'Frais'], ['libelle' => 'Échéances réglées'], ['libelle' => 'Montant', 'montant' => true]],
                'lignes' => collect($parType)->map(fn ($g, $cle) => [$cle, $g['nombre'], $g['montant']])->sortByDesc(2)->values()->all(),
                'total' => ['Total', null, $total],
            ],
            $synthese('Par caissier', 'Caissier', $recus->groupBy(fn ($r) => $r->caissier->nomComplet())->map(fn ($g) => ['nombre' => $g->count(), 'montant' => (int) $g->sum('montant')])),
            [
                'titre' => 'Détail des reçus',
                'colonnes' => [['libelle' => 'Date'], ['libelle' => 'Reçu'], ['libelle' => 'Élève'], ['libelle' => 'Classe'], ['libelle' => 'Mode'], ['libelle' => 'Caissier'], ['libelle' => 'Montant', 'montant' => true]],
                'lignes' => $recus->map(fn ($r) => [
                    $r->encaisse_le->format('d/m/Y H:i'), $r->numero_recu, $r->inscription->eleve->nomComplet(), $r->inscription->classe->nom,
                    $r->modePaiement->libelle, $r->caissier->nomComplet(), $r->montant,
                ])->all(),
                'total' => ['Total', null, null, null, null, null, $total],
            ],
        ];
    }

    /** @return array{titre: string, sous_titre: string, tableaux: list<array<string, mixed>>} */
    private function journal(?int $sessionId): array
    {
        $session = $sessionId ? SessionCaisse::query()->with('caissier')->find($sessionId) : null;
        if ($session === null) {
            return ['titre' => self::RAPPORTS['journal'], 'sous_titre' => 'Choisissez une session de caisse.', 'tableaux' => []];
        }

        $mouvements = MouvementCaisse::query()->with(['modePaiement', 'encaissement.inscription.eleve', 'depense'])
            ->where('session_caisse_id', $session->id)->orderBy('survenu_le')->orderBy('id')->get();
        $libelle = fn (MouvementCaisse $m) => match ($m->type) {
            TypeMouvementCaisse::Encaissement => 'Reçu '.$m->encaissement?->numero_recu.' — '.$m->encaissement?->inscription->eleve->nomComplet(),
            TypeMouvementCaisse::Annulation => 'Annulation du reçu '.$m->encaissement?->numero_recu,
            TypeMouvementCaisse::Depense => 'Dépense — '.$m->depense?->libelle,
            default => ucfirst($m->type->value),
        };
        $especes = $mouvements->filter(fn (MouvementCaisse $m) => $m->modePaiement->est_especes)->sum('montant');
        $etat = $session->estOuverte() ? 'ouverte' : 'clôturée le '.$session->cloturee_le?->format('d/m/Y à H:i');

        return [
            'titre' => self::RAPPORTS['journal'],
            'sous_titre' => 'Caisse de '.$session->caissier->nomComplet().', ouverte le '.$session->ouverte_le->format('d/m/Y à H:i').', '.$etat,
            'tableaux' => [
                [
                    'titre' => 'Mouvements',
                    'colonnes' => [['libelle' => 'Heure'], ['libelle' => 'Opération'], ['libelle' => 'Mode'], ['libelle' => 'Montant', 'montant' => true]],
                    'lignes' => $mouvements->map(fn (MouvementCaisse $m) => [$m->survenu_le->format('H:i'), $libelle($m), $m->modePaiement->libelle, (int) $m->montant])->all(),
                    'total' => ['Solde des mouvements', null, null, (int) $mouvements->sum('montant')],
                ],
                [
                    'titre' => 'Par mode de paiement',
                    'colonnes' => [['libelle' => 'Mode'], ['libelle' => 'Montant', 'montant' => true]],
                    'lignes' => $mouvements->groupBy(fn ($m) => $m->modePaiement->libelle)->map(fn ($g, $mode) => [$mode, (int) $g->sum('montant')])->values()->all(),
                    'total' => null,
                ],
                [
                    'titre' => 'Espèces',
                    'colonnes' => [['libelle' => 'Poste'], ['libelle' => 'Montant', 'montant' => true]],
                    'lignes' => array_values(array_filter([
                        ['Fond initial', $session->fond_initial],
                        ['Mouvements en espèces', (int) $especes],
                        ['Espèces attendues', $session->fond_initial + (int) $especes],
                        $session->estOuverte() ? null : ['Espèces comptées', (int) $session->especes_comptees],
                        $session->estOuverte() ? null : ['Écart', (int) $session->ecart],
                    ])),
                    'total' => null,
                ],
            ],
        ];
    }

    /** @return array{titre: string, colonnes: list<array{libelle: string, montant?: bool, decimal?: bool}>, lignes: list<list<int|string|null>>, total: list<int|string|null>} */
    private function tableauRecouvrement(AnneeScolaire $annee): array
    {
        $classes = collect($this->recouvrement($annee));
        $attendu = (int) $classes->sum('attendu');
        $encaisse = (int) $classes->sum('encaisse');

        return [
            'titre' => 'Par classe',
            'colonnes' => [['libelle' => 'Classe'], ['libelle' => 'Élèves'], ['libelle' => 'Attendu', 'montant' => true], ['libelle' => 'Encaissé', 'montant' => true], ['libelle' => 'Reste', 'montant' => true], ['libelle' => 'Taux (%)', 'decimal' => true]],
            'lignes' => $classes->map(fn (array $l) => [$l['classe']->nom, $l['eleves'], $l['attendu'], $l['encaisse'], $l['reste'], $l['taux'] ?? '—'])->all(),
            'total' => ['Établissement', (int) $classes->sum('eleves'), $attendu, $encaisse, (int) $classes->sum('reste'),
                $attendu > 0 ? bcdiv(bcmul((string) $encaisse, '100', 2), (string) $attendu, 1) : '—'],
        ];
    }

    /** @return array{titre: string, sous_titre: string, tableaux: list<array<string, mixed>>} */
    private function echeances(int $jours): array
    {
        $aujourdhui = CarbonImmutable::today();
        $echeances = Echeance::query()->with(['obligation.inscription.eleve', 'obligation.inscription.classe'])
            ->where('etat', EtatEcheance::APayer)
            ->whereBetween('date_limite', [$aujourdhui->addDay()->toDateString(), $aujourdhui->addDays($jours)->toDateString()])
            ->whereHas('obligation', fn ($q) => $q->where('etat', EtatObligation::Active)->whereHas('inscription', fn ($i) => $i->where('etat', EtatInscription::Active)))
            ->orderBy('date_limite')->get()
            ->filter(fn (Echeance $e) => $e->reste() > 0)->values();

        return [
            'titre' => self::RAPPORTS['echeances'],
            'sous_titre' => 'Dans les '.$jours.' prochains jours',
            'tableaux' => [[
                'titre' => 'Échéances',
                'colonnes' => [['libelle' => 'Date limite'], ['libelle' => 'Élève'], ['libelle' => 'Classe'], ['libelle' => 'Frais'], ['libelle' => 'Reste à payer', 'montant' => true]],
                'lignes' => $echeances->map(fn (Echeance $e) => [
                    $e->date_limite->format('d/m/Y'), $e->obligation->inscription->eleve->nomComplet(), $e->obligation->inscription->classe->nom,
                    $e->obligation->libelle.' — '.$e->libelle, $e->reste(),
                ])->all(),
                'total' => ['Total', null, null, null, (int) $echeances->sum(fn (Echeance $e) => $e->reste())],
            ]],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function depenses(CarbonImmutable $du, CarbonImmutable $au): array
    {
        $depenses = Depense::query()->with('categorie')->where('statut', StatutDepense::Payee)
            ->whereBetween('date_depense', [$du->toDateString(), $au->toDateString()])->orderBy('date_depense')->get();
        $total = (int) $depenses->sum('montant');

        return [
            [
                'titre' => 'Par catégorie',
                'colonnes' => [['libelle' => 'Catégorie'], ['libelle' => 'Nombre'], ['libelle' => 'Montant', 'montant' => true]],
                'lignes' => $depenses->groupBy(fn ($d) => $d->categorie->libelle)->map(fn ($g, $cat) => [$cat, $g->count(), (int) $g->sum('montant')])->sortByDesc(2)->values()->all(),
                'total' => ['Total', $depenses->count(), $total],
            ],
            [
                'titre' => 'Détail des dépenses payées',
                'colonnes' => [['libelle' => 'Date'], ['libelle' => 'Catégorie'], ['libelle' => 'Objet'], ['libelle' => 'Bénéficiaire'], ['libelle' => 'Règlement'], ['libelle' => 'Montant', 'montant' => true]],
                'lignes' => $depenses->map(fn ($d) => [$d->date_depense->format('d/m/Y'), $d->categorie->libelle, $d->libelle, $d->beneficiaire, $d->mode_reglement->libelle(), $d->montant])->all(),
                'total' => ['Total', null, null, null, null, $total],
            ],
        ];
    }

    private function date(mixed $saisie): ?CarbonImmutable
    {
        try {
            return is_string($saisie) && $saisie !== '' ? CarbonImmutable::createFromFormat('!Y-m-d', $saisie) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
