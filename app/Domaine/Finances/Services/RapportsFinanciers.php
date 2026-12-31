<?php

namespace App\Domaine\Finances\Services;

use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Finances\Enums\CategorieRecette;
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
use App\Domaine\Finances\Modeles\Recette;
use App\Domaine\Finances\Modeles\SessionCaisse;
use App\Domaine\Finances\Modeles\TypeFrais;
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
        'debiteurs' => 'Élèves qui doivent',
        'depenses' => 'Dépenses par catégorie',
        'resultat' => 'Recettes et dépenses',
        'etat' => 'Dû par l’État',
    ];

    /**
     * Page Rapports (31/12/2026) : « Que voulez-vous savoir ? ». Chaque rapport répond à une question ; les
     * documents imprimés et les fichiers Excel gardent le titre de RAPPORTS.
     */
    public const QUESTIONS = [
        'Les élèves' => [
            'debiteurs' => ['Qui doit de l’argent ?', 'Les élèves en retard, classe par classe, avec le téléphone du responsable.'],
            'recouvrement' => ['Combien chaque classe a-t-elle payé ?', 'Ce qui était prévu, ce qui est payé et ce qui reste, par classe.'],
            'echeances' => ['Qui doit bientôt payer ?', 'Les paiements attendus dans les prochains jours.'],
        ],
        'L’argent reçu' => [
            'encaissements' => ['Combien les élèves ont-ils payé ?', 'Par frais, par mode de paiement et par caissier, avec chaque reçu.'],
            'journal' => ['Qu’est-ce qui est passé dans une caisse ?', 'Chaque opération d’un caissier, et l’argent compté à la fermeture.'],
            'etat' => ['Combien l’État nous doit-il ?', 'Pour les élèves affectés : prévu, reçu et reste.'],
        ],
        'Les comptes de l’école' => [
            'resultat' => ['Combien l’école a-t-elle gagné ?', 'Tout ce qui est entré moins tout ce qui est sorti, mois par mois.'],
            'depenses' => ['Où est parti l’argent ?', 'Les dépenses payées, par sorte, avec le détail.'],
        ],
    ];

    public static function question(string $cle): string
    {
        return array_merge(...array_values(self::QUESTIONS))[$cle][0];
    }

    /**
     * Chiffres qui répondent à la question, écrits en grand : le total du premier tableau, ou le dernier
     * tableau quand il fait le point (caisse, État).
     *
     * @param  array{tableaux: list<array<string, mixed>>}  $resultat
     * @return list<array{string, int}>
     */
    public static function reponse(string $cle, array $resultat): array
    {
        $tableaux = $resultat['tableaux'];
        if ($tableaux === []) {
            return [];
        }
        if (in_array($cle, ['journal', 'etat'], true)) {
            return array_map(fn (array $ligne) => [(string) $ligne[0], (int) $ligne[1]], end($tableaux)['lignes']);
        }
        $mots = ['Montant' => 'Total', 'Montant dû' => 'À payer', 'Reste à payer' => 'À payer', 'Attendu' => 'Prévu', 'Encaissé' => 'Payé', 'Reste' => 'Reste à payer',
            'Recettes' => 'Entré', 'Dépenses' => 'Sorti', 'Résultat' => 'Gagné'];
        $chiffres = [];
        foreach ($tableaux[0]['colonnes'] as $i => $colonne) {
            if (($colonne['montant'] ?? false) && isset($tableaux[0]['total'][$i])) {
                $valeur = (int) $tableaux[0]['total'][$i];
                $chiffres[] = [$colonne['libelle'] === 'Résultat' && $valeur < 0 ? 'Perdu' : ($mots[$colonne['libelle']] ?? $colonne['libelle']), $valeur];
            }
        }

        return $chiffres;
    }

    public function __construct(
        private readonly ComptesEleves $comptes,
        private readonly CreancesEtat $creances,
    ) {}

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
     * @param  array{du?: ?string, au?: ?string, session?: ?int, jours?: ?int, classe?: ?int, dette?: ?string, frais?: ?int}  $filtres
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
            'debiteurs' => $this->debiteurs($annee, $filtres['classe'] ?? null, ($filtres['dette'] ?? 'echu') === 'reste',
                isset($filtres['frais']) ? TypeFrais::query()->find($filtres['frais']) : null),
            'depenses' => ['titre' => self::RAPPORTS['depenses'], 'sous_titre' => $periode, 'tableaux' => $this->depenses($du, $au)],
            'resultat' => ['titre' => self::RAPPORTS['resultat'], 'sous_titre' => $periode, 'tableaux' => $this->resultat($du, $au)],
            'etat' => [
                'titre' => self::RAPPORTS['etat'], 'sous_titre' => $annee ? 'Année '.$annee->libelle.', à ce jour' : 'Aucune année active',
                'tableaux' => $annee ? $this->duParLEtat($annee) : [],
            ],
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
        $debutMois = CarbonImmutable::today()->startOfMonth();
        $mois = (int) $valides()->where('encaisse_le', '>=', $debutMois)->sum('montant');
        $recettes = $mois + (int) Recette::query()->valides()->where('date_recette', '>=', $debutMois->toDateString())->sum('montant');
        $depenses = (int) Depense::query()->where('statut', StatutDepense::Payee)->where('date_depense', '>=', $debutMois)->sum('montant');

        return [
            'jour' => (int) $valides()->where('encaisse_le', '>=', CarbonImmutable::today())->where('encaisse_le', '<', CarbonImmutable::tomorrow())->sum('montant'),
            'mois' => $mois,
            'taux' => $attendu > 0 ? bcdiv(bcmul((string) $classes->sum('encaisse'), '100', 2), (string) $attendu, 1) : null,
            'depenses' => $depenses,
            // Même calcul que le rapport « Recettes et dépenses » : frais des élèves et autres recettes, moins les dépenses payées.
            'recettes' => $recettes,
            'resultat' => $recettes - $depenses,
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
                'detail' => true,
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

        $mouvements = MouvementCaisse::query()->with(['modePaiement', 'encaissement.inscription.eleve', 'depense', 'recette'])
            ->where('session_caisse_id', $session->id)->orderBy('survenu_le')->orderBy('id')->get();
        $libelle = fn (MouvementCaisse $m) => match ($m->type) {
            TypeMouvementCaisse::Encaissement => 'Reçu '.$m->encaissement?->numero_recu.' — '.$m->encaissement?->inscription->eleve->nomComplet(),
            TypeMouvementCaisse::Annulation => 'Annulation du reçu '.$m->encaissement?->numero_recu,
            TypeMouvementCaisse::Depense => 'Dépense — '.$m->depense?->libelle,
            TypeMouvementCaisse::Recette => ($m->montant < 0 ? 'Annulation de la recette — ' : 'Recette — ').$m->recette?->libelle,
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

    /**
     * Élèves qui doivent (demande du responsable du 17/12/2026, pour les contrôles en classe) : un
     * récapitulatif par classe, puis une feuille par classe — élève, matricule, téléphone du
     * responsable, frais impayés, montant dû, depuis quand, colonne d'observation laissée vide.
     * Dû = échu à ce jour (par défaut) ou tout le reste de l'année ; arriérés des années
     * précédentes compris, comme dans les impayés. Totaux calculés dans la base (2 000 élèves).
     *
     * @return array{titre: string, sous_titre: string, tableaux: list<array<string, mixed>>}
     */
    private function debiteurs(?AnneeScolaire $annee, ?int $classeId, bool $toutLeReste, ?TypeFrais $frais = null): array
    {
        $titre = self::RAPPORTS['debiteurs'];
        if ($annee === null) {
            return ['titre' => $titre, 'sous_titre' => 'Aucune année active', 'tableaux' => []];
        }
        $aujourdhui = CarbonImmutable::today();
        $reste = '(echeances.montant - echeances.montant_regle - echeances.montant_annule)';
        $inscrits = fn () => Inscription::query()->actives()->where('annee_scolaire_id', $annee->id)
            ->when($classeId, fn ($requete) => $requete->where('classe_id', $classeId));
        $echeances = fn () => Echeance::query()
            ->join('obligations', 'obligations.id', '=', 'echeances.obligation_id')
            ->join('inscriptions', 'inscriptions.id', '=', 'obligations.inscription_id')
            ->where('echeances.etat', '!=', EtatEcheance::Annulee->value)
            ->where('obligations.etat', EtatObligation::Active->value)
            ->whereRaw("$reste >= 1")
            ->when($frais, fn ($requete) => $requete->where('obligations.type_frais_id', $frais?->id))
            ->when(! $toutLeReste, fn ($requete) => $requete->where('echeances.date_limite', '<=', $aujourdhui->toDateString()));

        // Année en cours : ce que doit chaque élève, frais par frais.
        $dus = $echeances()->whereIn('inscriptions.id', $inscrits()->select('id'))
            ->groupBy('inscriptions.id', 'obligations.id', 'obligations.libelle')
            ->selectRaw("inscriptions.id AS inscription_id, obligations.libelle, SUM($reste) AS du, MIN(echeances.date_limite) AS depuis")
            ->orderBy('obligations.id')
            ->toBase()->get()->groupBy('inscription_id');
        // Années précédentes : arriérés par élève.
        $arrieres = $echeances()->join('annees_scolaires', 'annees_scolaires.id', '=', 'inscriptions.annee_scolaire_id')
            ->where('annees_scolaires.date_debut', '<', $annee->date_debut->toDateString())
            ->whereIn('inscriptions.eleve_id', $inscrits()->select('eleve_id'))
            ->groupBy('inscriptions.eleve_id')
            ->selectRaw("inscriptions.eleve_id, SUM($reste) AS du")
            ->toBase()->pluck('du', 'eleve_id');

        $debiteurs = $inscrits()->where(fn ($requete) => $requete->whereIn('id', $dus->keys()->all())->orWhereIn('eleve_id', $arrieres->keys()->all()))
            ->with(['eleve.responsabilites.tuteur', 'classe.niveau'])->get()
            ->map(function (Inscription $inscription) use ($dus, $arrieres) {
                $frais = collect($dus->get($inscription->id, []));
                $arriere = (int) $arrieres->get($inscription->eleve_id, 0);
                $detail = $frais->map(fn (object $f) => $f->libelle.' '.Montant::formater((int) $f->du, false))->all();
                if ($arriere > 0) {
                    $detail[] = 'Arriérés '.Montant::formater($arriere, false);
                }
                // Pour l'argent, le responsable financier d'abord (comme les relances).
                $liens = $inscription->eleve->responsabilites;
                $responsable = ($liens->first(fn (Responsabilite $r) => $r->responsable_financier)
                    ?? $liens->first(fn (Responsabilite $r) => $r->contact_prioritaire) ?? $liens->first())?->tuteur;
                $depuis = $frais->min('depuis');

                return [
                    'inscription' => $inscription,
                    'telephone' => $responsable ? Telephone::formater($responsable->telephone) : null,
                    'detail' => implode(' · ', $detail),
                    'du' => (int) $frais->sum('du') + $arriere,
                    'depuis' => $depuis ? CarbonImmutable::parse($depuis)->format('d/m/Y') : 'Années précédentes',
                ];
            })
            ->sortBy(fn (array $l) => $l['inscription']->eleve->nom.' '.$l['inscription']->eleve->prenoms, SORT_NATURAL | SORT_FLAG_CASE)
            ->groupBy(fn (array $l) => $l['inscription']->classe_id)
            ->sortBy(fn ($lignes) => sprintf('%05d', $lignes->first()['inscription']->classe->niveau->ordre).' '.$lignes->first()['inscription']->classe->nom, SORT_NATURAL);

        $effectifs = $inscrits()->selectRaw('classe_id, COUNT(*) AS n')->groupBy('classe_id')->pluck('n', 'classe_id');
        $sousTitre = ($toutLeReste ? 'Tout ce qui reste à payer pour l’année '.$annee->libelle : 'En retard au '.$aujourdhui->format('d/m/Y').', année '.$annee->libelle)
            .', dettes des années passées comprises'.($frais ? '. Frais : '.$frais->libelle : '');
        if ($debiteurs->isEmpty()) {
            return ['titre' => $titre, 'sous_titre' => $sousTitre.'. Aucun élève ne doit.', 'tableaux' => []];
        }

        $tableaux = [[
            'titre' => 'Par classe',
            'colonnes' => [['libelle' => 'Classe'], ['libelle' => 'Élèves qui doivent'], ['libelle' => 'Inscrits'], ['libelle' => 'Montant dû', 'montant' => true]],
            'lignes' => $debiteurs->map(fn ($lignes) => [$lignes->first()['inscription']->classe->nom, $lignes->count(),
                (int) $effectifs->get($lignes->first()['inscription']->classe_id, 0), (int) $lignes->sum('du')])->values()->all(),
            'total' => ['Total', $debiteurs->sum(fn ($lignes) => $lignes->count()), (int) $effectifs->sum(), (int) $debiteurs->sum(fn ($lignes) => $lignes->sum('du'))],
        ]];
        foreach ($debiteurs as $lignes) {
            $tableaux[] = [
                'titre' => $lignes->first()['inscription']->classe->nom,
                // À l'impression, une page par classe pour le contrôle en salle.
                'saut_de_page' => $debiteurs->count() > 1,
                // À l'écran, chaque classe se déplie.
                'detail' => $debiteurs->count() > 1,
                'colonnes' => [['libelle' => 'N°'], ['libelle' => 'Élève'], ['libelle' => 'Matricule'], ['libelle' => 'Téléphone du responsable'],
                    ['libelle' => 'Frais impayés'], ['libelle' => 'Montant dû', 'montant' => true], ['libelle' => 'Depuis le'],
                    // Colonne vide, large à l'impression, pour noter pendant le contrôle (reçu montré, renvoyé…).
                    ['libelle' => 'Observation', 'large' => true]],
                'lignes' => $lignes->values()->map(fn (array $l, int $i) => [$i + 1, $l['inscription']->eleve->nomComplet(), $l['inscription']->eleve->matricule,
                    $l['telephone'], $l['detail'], $l['du'], $l['depuis'], null])->all(),
                'total' => [null, $lignes->count().' élève'.($lignes->count() > 1 ? 's' : ''), null, null, null, (int) $lignes->sum('du'), null, null],
            ];
        }

        return ['titre' => $titre, 'sous_titre' => $sousTitre, 'tableaux' => $tableaux];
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
                'detail' => true,
                'colonnes' => [['libelle' => 'Date'], ['libelle' => 'Catégorie'], ['libelle' => 'Objet'], ['libelle' => 'Bénéficiaire'], ['libelle' => 'Règlement'], ['libelle' => 'Montant', 'montant' => true]],
                'lignes' => $depenses->map(fn ($d) => [$d->date_depense->format('d/m/Y'), $d->categorie->libelle, $d->libelle, $d->beneficiaire, $d->mode_reglement->libelle(), $d->montant])->all(),
                'total' => ['Total', null, null, null, null, $total],
            ],
        ];
    }

    /**
     * Résultat de la période (30/12/2026) : argent reçu (frais des élèves et autres recettes) moins dépenses
     * payées, mois par mois puis par origine.
     *
     * @return list<array{titre: string, colonnes: list<array{libelle: string, montant?: bool}>, lignes: list<list<int|string|null>>, total: ?list<int|string|null>}>
     */
    private function resultat(CarbonImmutable $du, CarbonImmutable $au): array
    {
        $frais = Encaissement::query()->where('statut', StatutEncaissement::Valide)->whereBetween('encaisse_le', [$du->startOfDay(), $au->endOfDay()])->get(['encaisse_le', 'montant']);
        $recettes = Recette::query()->valides()->whereBetween('date_recette', [$du->toDateString(), $au->toDateString()])->get();
        $depenses = Depense::query()->with('categorie')->where('statut', StatutDepense::Payee)->whereBetween('date_depense', [$du->toDateString(), $au->toDateString()])->get();

        $mois = [];
        for ($jour = $du->startOfMonth(); $jour->lte($au); $jour = $jour->addMonth()) {
            $cle = $jour->format('Y-m');
            $recu = (int) $frais->filter(fn (Encaissement $e) => $e->encaisse_le->format('Y-m') === $cle)->sum('montant')
                + (int) $recettes->filter(fn (Recette $r) => $r->date_recette->format('Y-m') === $cle)->sum('montant');
            $paye = (int) $depenses->filter(fn (Depense $d) => $d->date_depense->format('Y-m') === $cle)->sum('montant');
            if ($recu !== 0 || $paye !== 0) {
                $mois[] = [ucfirst($jour->translatedFormat('F Y')), $recu, $paye, $recu - $paye];
            }
        }
        $origines = collect($frais->isEmpty() ? [] : [['Frais des élèves', (int) $frais->sum('montant')]])
            ->concat($recettes->groupBy(fn (Recette $r) => $r->categorie->libelle())->map(fn ($g, $libelle) => [$libelle, (int) $g->sum('montant')])->values())
            ->sortByDesc(1)->values()->all();
        $totalRecu = (int) $frais->sum('montant') + (int) $recettes->sum('montant');
        $totalPaye = (int) $depenses->sum('montant');
        $montant = fn (string $libelle) => ['libelle' => $libelle, 'montant' => true];

        return [
            ['titre' => 'Résultat par mois', 'colonnes' => [['libelle' => 'Mois'], $montant('Recettes'), $montant('Dépenses'), $montant('Résultat')],
                'lignes' => $mois, 'total' => ['Total', $totalRecu, $totalPaye, $totalRecu - $totalPaye]],
            ['titre' => 'Recettes', 'colonnes' => [['libelle' => 'Origine'], $montant('Montant')], 'lignes' => $origines, 'total' => ['Total', $totalRecu]],
            ['titre' => 'Dépenses payées', 'colonnes' => [['libelle' => 'Catégorie'], $montant('Montant')],
                'lignes' => $depenses->groupBy(fn (Depense $d) => $d->categorie->libelle)->map(fn ($g, $libelle) => [$libelle, (int) $g->sum('montant')])->sortByDesc(1)->values()->all(),
                'total' => ['Total', $totalPaye]],
        ];
    }

    /** @return list<array{titre: string, colonnes: list<array{libelle: string, montant?: bool}>, lignes: list<list<int|string|null>>, total: ?list<int|string|null>}> */
    private function duParLEtat(AnneeScolaire $annee): array
    {
        $bilan = $this->creances->bilan($annee);
        $versements = Recette::query()->valides()->where('categorie', CategorieRecette::Etat)->where('annee_scolaire_id', $annee->id)->orderBy('date_recette')->get();
        $montant = fn (string $libelle) => ['libelle' => $libelle, 'montant' => true];

        return [
            ['titre' => 'Élèves affectés', 'colonnes' => [['libelle' => 'Cycle'], ['libelle' => 'Élèves affectés'], $montant('Montant par élève'), $montant('Attendu')],
                'lignes' => array_map(fn (array $l) => [$l['cycle']->libelle, $l['eleves'], $l['montant'], $l['attendu']], $bilan['cycles']),
                'total' => ['Total', $bilan['eleves'], null, $bilan['attendu']]],
            ['titre' => 'Versements reçus', 'colonnes' => [['libelle' => 'Date'], ['libelle' => 'Référence'], $montant('Montant')],
                'lignes' => $versements->map(fn (Recette $r) => [$r->date_recette->format('d/m/Y'), $r->reference, $r->montant])->values()->all(),
                'total' => ['Total', null, $bilan['recu']]],
            ['titre' => 'Situation', 'colonnes' => [['libelle' => 'Poste'], $montant('Montant')],
                'lignes' => [['Attendu de l’État', $bilan['attendu']], ['Déjà reçu', $bilan['recu']], [$bilan['reste'] < 0 ? 'Reçu en plus' : 'Reste dû par l’État', abs($bilan['reste'])]], 'total' => null],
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
