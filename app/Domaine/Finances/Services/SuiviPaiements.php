<?php

namespace App\Domaine\Finances\Services;

use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Eleves\Services\RechercheEleves;
use App\Domaine\Finances\Enums\EtatEcheance;
use App\Domaine\Finances\Enums\EtatObligation;
use App\Domaine\Finances\Modeles\Echeance;
use App\Domaine\Finances\Modeles\TypeFrais;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Suivi des paiements de tous les élèves (demande du responsable du 31/12/2026, d'après TalentSys Supérieur) :
 * - paiements d'une année : une ligne par élève, ses tranches au clic ;
 * - arriérés : dettes des années passées, et dettes des élèves partis en cours d'année (absents des impayés,
 *   qui ne montrent que les inscrits).
 * Lecture seule. Les filtres « frais » et « période » choisissent les tranches comptées, pas seulement les élèves.
 *
 * @phpstan-type FiltresEcheanciers array{recherche: string, niveau: ?int, classe: ?int, frais: ?int, situation: string, inscrit: string, retard: string, du: ?string, au: ?string}
 * @phpstan-type FiltresArrieres array{recherche: string, annee: ?int, inscrit: string, paiement: string, anciennete: string}
 * @phpstan-type LigneEcheancier array{inscription: Inscription, total: int, regle: int, reste: int, echu: int, prochaine: ?CarbonImmutable, situation: string}
 * @phpstan-type AnneeDue array{inscription_id: int, annee: string, total: int, regle: int, reste: int, depuis: CarbonImmutable}
 * @phpstan-type LigneArriere array{eleve_id: int, inscrit: bool, annees: list<AnneeDue>, total: int, regle: int, reste: int, depuis: CarbonImmutable}
 * @phpstan-type LigneArriereComplete array{eleve_id: int, inscrit: bool, annees: list<AnneeDue>, total: int, regle: int, reste: int, depuis: CarbonImmutable, eleve: Eleve, situation: string, telephone: ?string}
 */
final class SuiviPaiements
{
    public const SITUATIONS = ['en_retard' => 'En retard', 'a_jour' => 'À jour', 'solde' => 'Tout payé'];

    public const INSCRITS = ['inscrit' => 'Inscrits cette année', 'parti' => 'Partis ou non réinscrits'];

    public const PAIEMENTS = ['partiel' => 'Payé en partie', 'aucun' => 'Rien payé'];

    public const ANCIENNETES = ['0-6' => 'Moins de 6 mois', '6-12' => '6 à 12 mois', '12-24' => '1 à 2 ans', '24' => 'Plus de 2 ans'];

    /** Ancienneté du plus vieux retard de l'année, pour choisir qui relancer. */
    public const RETARDS = ['0-30' => '30 jours au plus', '31-60' => '31 à 60 jours', 'plus-60' => 'Plus de 60 jours'];

    /** Au-delà, le fichier Excel ne détaille plus les tranches : il deviendrait trop lourd. */
    private const ELEVES_DETAILLES = 500;

    private const RESTE = '(echeances.montant - echeances.montant_regle - echeances.montant_annule)';

    public function __construct(private readonly RechercheEleves $recherche) {}

    /**
     * Valeurs venues de l'écran ou de l'adresse d'un export : une valeur inconnue ne filtre pas.
     *
     * @param  array<string, mixed>  $valeurs
     * @return FiltresEcheanciers
     */
    public static function filtresEcheanciers(array $valeurs): array
    {
        return [
            'recherche' => self::texte($valeurs['q'] ?? ''),
            'niveau' => self::cle($valeurs['niveau'] ?? null),
            'classe' => self::cle($valeurs['classe'] ?? null),
            'frais' => self::cle($valeurs['frais'] ?? null),
            'situation' => self::choix($valeurs['situation'] ?? '', self::SITUATIONS),
            'inscrit' => self::choix($valeurs['inscrit'] ?? '', self::INSCRITS),
            'retard' => self::choix($valeurs['retard'] ?? '', self::RETARDS),
            'du' => self::date($valeurs['du'] ?? ''),
            'au' => self::date($valeurs['au'] ?? ''),
        ];
    }

    /**
     * @param  array<string, mixed>  $valeurs
     * @return FiltresArrieres
     */
    public static function filtresArrieres(array $valeurs): array
    {
        return [
            'recherche' => self::texte($valeurs['q'] ?? ''),
            'annee' => self::cle($valeurs['origine'] ?? null),
            'inscrit' => self::choix($valeurs['inscrit'] ?? '', self::INSCRITS),
            'paiement' => self::choix($valeurs['paiement'] ?? '', self::PAIEMENTS),
            'anciennete' => self::choix($valeurs['anciennete'] ?? '', self::ANCIENNETES),
        ];
    }

    /**
     * Élèves de l'année qui ont des frais, par classe puis par nom (partis compris : ce qu'ils ont payé compte).
     *
     * @param  FiltresEcheanciers  $filtres
     * @return Builder<Inscription>
     */
    public function echeanciers(?AnneeScolaire $annee, array $filtres): Builder
    {
        return $this->baseEcheanciers($annee, $filtres)
            ->select(['inscriptions.*', 'dus.du_total', 'dus.du_regle', 'dus.du_reste', 'dus.du_echu', 'dus.du_prochaine'])
            ->with(['eleve', 'classe'])
            ->orderBy(Classe::query()->select('nom')->whereColumn('classes.id', 'inscriptions.classe_id'))
            ->orderBy(Eleve::query()->select('nom')->whereColumn('eleves.id', 'inscriptions.eleve_id'))
            ->orderBy(Eleve::query()->select('prenoms')->whereColumn('eleves.id', 'inscriptions.eleve_id'))
            ->orderBy('inscriptions.id');
    }

    /** @return LigneEcheancier */
    public function ligne(Inscription $inscription): array
    {
        $prochaine = $inscription->getAttribute('du_prochaine');
        $reste = (int) $inscription->getAttribute('du_reste');
        $echu = (int) $inscription->getAttribute('du_echu');

        return [
            'inscription' => $inscription,
            'total' => (int) $inscription->getAttribute('du_total'),
            'regle' => (int) $inscription->getAttribute('du_regle'),
            'reste' => $reste,
            'echu' => $echu,
            'prochaine' => $prochaine ? CarbonImmutable::parse((string) $prochaine) : null,
            'situation' => match (true) {
                $reste < 1 => 'solde',
                $echu > 0 => 'en_retard',
                default => 'a_jour',
            },
        ];
    }

    /**
     * @param  FiltresEcheanciers  $filtres
     * @return array{eleves: int, total: int, regle: int, reste: int, echu: int}
     */
    public function totaux(?AnneeScolaire $annee, array $filtres): array
    {
        $somme = $this->baseEcheanciers($annee, $filtres)->toBase()
            ->selectRaw('COUNT(*) AS eleves, SUM(dus.du_total) AS total, SUM(dus.du_regle) AS regle, SUM(dus.du_reste) AS reste, SUM(dus.du_echu) AS echu')
            ->first();

        return [
            'eleves' => (int) ($somme->eleves ?? 0), 'total' => (int) ($somme->total ?? 0), 'regle' => (int) ($somme->regle ?? 0),
            'reste' => (int) ($somme->reste ?? 0), 'echu' => (int) ($somme->echu ?? 0),
        ];
    }

    /**
     * Nombre d'élèves de chaque situation, avec les autres filtres : les boutons « En retard », « À jour »…
     *
     * @param  FiltresEcheanciers  $filtres
     * @return array{en_retard: int, a_jour: int, solde: int, tous: int}
     */
    public function compteurs(?AnneeScolaire $annee, array $filtres): array
    {
        $compte = $this->baseEcheanciers($annee, ['situation' => ''] + $filtres)->toBase()
            ->selectRaw('COUNT(*) AS tous, SUM(dus.du_echu >= 1) AS en_retard, SUM(dus.du_reste < 1) AS solde')->first();
        $tous = (int) ($compte->tous ?? 0);
        $retard = (int) ($compte->en_retard ?? 0);
        $solde = (int) ($compte->solde ?? 0);

        return ['en_retard' => $retard, 'a_jour' => $tous - $retard - $solde, 'solde' => $solde, 'tous' => $tous];
    }

    /**
     * Inscriptions de l'année en cours dont la famille peut être relancée (en retard, élève présent).
     *
     * @param  FiltresEcheanciers  $filtres
     * @return list<int>
     */
    public function aRelancer(?AnneeScolaire $annee, array $filtres): array
    {
        if ($annee === null || $annee->id !== AnneeScolaire::active()?->id) {
            return [];
        }

        return array_map('intval', array_values($this->baseEcheanciers($annee, ['situation' => 'en_retard'] + $filtres)
            ->where('inscriptions.etat', EtatInscription::Active->value)->orderBy('inscriptions.id')->pluck('inscriptions.id')->all()));
    }

    /** « 3 mois », « 12 jours », « 2 ans » : depuis quand l'argent est dû. */
    public static function duree(CarbonImmutable $depuis): string
    {
        $aujourdhui = CarbonImmutable::today();
        $mois = (int) $depuis->diffInMonths($aujourdhui, true);
        $jours = (int) $depuis->diffInDays($aujourdhui, true);

        return match (true) {
            $mois >= 24 => intdiv($mois, 12).' ans',
            $mois >= 1 => $mois.' mois',
            $jours === 0 => 'aujourd’hui',
            default => $jours.' jour'.($jours > 1 ? 's' : ''),
        };
    }

    /**
     * Tranches d'élèves, dans l'ordre des dates : celles que les filtres comptent, pour que leur somme soit la ligne.
     *
     * @param  list<int>  $inscriptionIds
     * @param  FiltresEcheanciers  $filtres
     * @return Collection<int, Echeance>
     */
    public function tranches(array $inscriptionIds, array $filtres): Collection
    {
        return $this->comptees($filtres)->whereIn('obligations.inscription_id', $inscriptionIds)
            ->select('echeances.*')->with('obligation')
            ->orderBy('echeances.date_limite')->orderBy('echeances.obligation_id')->orderBy('echeances.ordre')->get()->toBase();
    }

    /** « Soldée », « En retard », « Entamée » ou « À venir » : mêmes mots que la fiche de l'élève. */
    public static function etatTranche(Echeance $echeance): string
    {
        return match (true) {
            $echeance->reste() < 1 => 'Soldée',
            $echeance->estEchue() => 'En retard',
            $echeance->montant_regle > 0 => 'Entamée',
            default => 'À venir',
        };
    }

    /**
     * Élèves qui doivent encore de l'argent sur une année passée, ou sur l'année en cours s'ils sont partis :
     * la plus grosse dette d'abord.
     *
     * @param  FiltresArrieres  $filtres
     * @return Collection<int, LigneArriere>
     */
    public function arrieres(array $filtres): Collection
    {
        $active = AnneeScolaire::active();
        if ($active === null) {
            return collect();
        }
        $reste = self::RESTE;
        $inscrits = Inscription::query()->actives()->where('annee_scolaire_id', $active->id)->pluck('eleve_id')->flip();

        $lignes = Echeance::query()
            ->join('obligations', 'obligations.id', '=', 'echeances.obligation_id')
            ->join('inscriptions', 'inscriptions.id', '=', 'obligations.inscription_id')
            ->join('annees_scolaires', 'annees_scolaires.id', '=', 'inscriptions.annee_scolaire_id')
            ->where('echeances.etat', '!=', EtatEcheance::Annulee->value)
            ->where('obligations.etat', EtatObligation::Active->value)
            ->where(fn ($q) => $q->where('annees_scolaires.date_debut', '<', $active->date_debut->toDateString())
                ->orWhere(fn ($partis) => $partis->where('annees_scolaires.id', $active->id)->where('inscriptions.etat', EtatInscription::Partie->value)))
            ->when($filtres['annee'], fn ($q) => $q->where('annees_scolaires.id', $filtres['annee']))
            ->when($filtres['recherche'] !== '', fn ($q) => $q->whereIn('inscriptions.eleve_id',
                Eleve::query()->where(fn (Builder $e) => $this->recherche->filtrer($e, $filtres['recherche']))->select('eleves.id')))
            ->groupBy('inscriptions.id', 'inscriptions.eleve_id', 'annees_scolaires.libelle', 'annees_scolaires.date_debut')
            ->havingRaw("SUM($reste) >= 1")
            ->orderBy('annees_scolaires.date_debut')->orderBy('inscriptions.id')
            ->selectRaw("inscriptions.id AS inscription_id, inscriptions.eleve_id, annees_scolaires.libelle AS annee,
                SUM(echeances.montant - echeances.montant_annule) AS total, SUM(echeances.montant_regle) AS regle, SUM($reste) AS reste,
                MIN(CASE WHEN $reste >= 1 THEN echeances.date_limite END) AS depuis")
            ->toBase()->get();

        $aujourdhui = CarbonImmutable::today();

        return $lignes->groupBy('eleve_id')->map(function (Collection $annees, int|string $eleveId) use ($inscrits) {
            $detail = array_values($annees->map(fn (object $a) => [
                'inscription_id' => (int) $a->inscription_id, 'annee' => (string) $a->annee, 'total' => (int) $a->total,
                'regle' => (int) $a->regle, 'reste' => (int) $a->reste, 'depuis' => CarbonImmutable::parse((string) $a->depuis),
            ])->all());

            return [
                'eleve_id' => (int) $eleveId,
                'inscrit' => $inscrits->has((int) $eleveId),
                'annees' => $detail,
                'total' => array_sum(array_column($detail, 'total')),
                'regle' => array_sum(array_column($detail, 'regle')),
                'reste' => array_sum(array_column($detail, 'reste')),
                'depuis' => CarbonImmutable::parse((string) $annees->min('depuis')),
            ];
        })->filter(fn (array $l) => ($filtres['inscrit'] === '' || $l['inscrit'] === ($filtres['inscrit'] === 'inscrit'))
            && ($filtres['paiement'] === '' || ($l['regle'] > 0) === ($filtres['paiement'] === 'partiel'))
            && ($filtres['anciennete'] === '' || self::anciennete($l['depuis'], $aujourdhui) === $filtres['anciennete']))
            ->sortByDesc('reste')->values();
    }

    /**
     * Nom, situation et téléphone, chargés pour les seules lignes montrées.
     *
     * @param  Collection<int, LigneArriere>  $lignes
     * @return Collection<int, LigneArriereComplete>
     */
    public function completer(Collection $lignes): Collection
    {
        $eleves = Eleve::query()->whereKey($lignes->pluck('eleve_id')->all())->with('responsabilites.tuteur')->get()->keyBy('id');
        // La dernière inscription dit où est l'élève : dans une classe cette année, parti, ou pas réinscrit.
        $dernieres = Inscription::query()->whereIn('eleve_id', $eleves->modelKeys())->with(['classe', 'anneeScolaire'])->get()
            ->sortBy(fn (Inscription $i) => $i->anneeScolaire->date_debut->toDateString().($i->etat === EtatInscription::Active ? '1' : '0').sprintf('%012d', $i->id))
            ->keyBy('eleve_id');

        return $lignes->flatMap(function (array $l) use ($eleves, $dernieres) {
            $eleve = $eleves->get($l['eleve_id']);
            if ($eleve === null) {
                return [];
            }
            $derniere = $dernieres->get($l['eleve_id']);
            // Pour l'argent, le responsable financier d'abord (comme les relances).
            $liens = $eleve->responsabilites;
            $responsable = ($liens->first(fn (Responsabilite $r) => $r->responsable_financier)
                ?? $liens->first(fn (Responsabilite $r) => $r->contact_prioritaire) ?? $liens->first())?->tuteur;

            return [[
                'eleve_id' => $l['eleve_id'], 'inscrit' => $l['inscrit'], 'annees' => $l['annees'],
                'total' => $l['total'], 'regle' => $l['regle'], 'reste' => $l['reste'], 'depuis' => $l['depuis'],
                'eleve' => $eleve,
                'situation' => match (true) {
                    $derniere === null => 'Non réinscrit',
                    $l['inscrit'] => 'Inscrit en '.$derniere->classe->nom,
                    $derniere->etat === EtatInscription::Partie => 'Parti'.($derniere->date_depart ? ' le '.$derniere->date_depart->format('d/m/Y') : '').' ('.$derniere->classe->nom.')',
                    default => 'Non réinscrit ('.$derniere->classe->nom.' en '.$derniere->anneeScolaire->libelle.')',
                },
                'telephone' => $responsable ? Telephone::formater($responsable->telephone) : null,
            ]];
        })->values();
    }

    /**
     * Même forme que les rapports financiers (ExportsFinanciers, pdf.finances.suivi).
     *
     * @param  FiltresEcheanciers  $filtres
     * @return array{titre: string, sous_titre: string, tableaux: list<array{titre: string, colonnes: list<array{libelle: string, montant?: bool}>, lignes: list<list<int|string|null>>, total: ?list<int|string|null>}>}
     */
    public function rapportEcheanciers(?AnneeScolaire $annee, array $filtres, bool $detaille): array
    {
        $lignes = $this->echeanciers($annee, $filtres)->get()->toBase()->map(fn (Inscription $i) => $this->ligne($i))
            ->sortBy(fn (array $l) => mb_strtoupper($l['inscription']->classe->nom.'|'.$l['inscription']->eleve->nom.'|'.$l['inscription']->eleve->prenoms), SORT_NATURAL)->values();
        $tableaux = [[
            'titre' => 'Paiements',
            'colonnes' => [['libelle' => 'Élève'], ['libelle' => 'Matricule'], ['libelle' => 'Classe'], ['libelle' => 'À payer', 'montant' => true], ['libelle' => 'Payé', 'montant' => true],
                ['libelle' => 'Reste', 'montant' => true], ['libelle' => 'En retard', 'montant' => true], ['libelle' => 'Date à payer'], ['libelle' => 'Situation']],
            'lignes' => $lignes->map(fn (array $l) => [
                $l['inscription']->eleve->nomComplet(), $l['inscription']->eleve->matricule, $l['inscription']->classe->nom.($l['inscription']->etat === EtatInscription::Partie ? ' (parti)' : ''),
                $l['total'], $l['regle'], $l['reste'], $l['echu'], $l['prochaine']?->format('d/m/Y'), self::SITUATIONS[$l['situation']],
            ])->all(),
            'total' => ['Total', null, null, (int) $lignes->sum('total'), (int) $lignes->sum('regle'), (int) $lignes->sum('reste'), (int) $lignes->sum('echu'), null, null],
        ]];
        $sansDetail = $detaille && $lignes->count() > self::ELEVES_DETAILLES;
        if ($detaille && ! $sansDetail && $lignes->isNotEmpty()) {
            $tranches = $this->tranches($lignes->map(fn (array $l) => $l['inscription']->id)->all(), $filtres)->groupBy(fn (Echeance $e) => $e->obligation->inscription_id);
            $tableaux[] = [
                'titre' => 'Tranches',
                'colonnes' => [['libelle' => 'Élève'], ['libelle' => 'Matricule'], ['libelle' => 'Classe'], ['libelle' => 'Frais'], ['libelle' => 'Tranche'], ['libelle' => 'Date limite'],
                    ['libelle' => 'À payer', 'montant' => true], ['libelle' => 'Payé', 'montant' => true], ['libelle' => 'Reste', 'montant' => true], ['libelle' => 'État']],
                'lignes' => $lignes->flatMap(fn (array $l) => $tranches->get($l['inscription']->id, collect())->map(fn (Echeance $e) => [
                    $l['inscription']->eleve->nomComplet(), $l['inscription']->eleve->matricule, $l['inscription']->classe->nom, $e->obligation->libelle, $e->libelle,
                    $e->date_limite->format('d/m/Y'), $e->montant - $e->montant_annule, $e->montant_regle, $e->reste(), self::etatTranche($e),
                ]))->values()->all(),
                'total' => null,
            ];
        }

        return [
            'titre' => 'Paiements des élèves',
            'sous_titre' => implode(' · ', array_filter([
                $annee ? 'Année '.$annee->libelle : 'Aucune année',
                $filtres['classe'] ? 'classe '.Classe::query()->whereKey($filtres['classe'])->value('nom') : ($filtres['niveau']
                    ? 'niveau '.Niveau::query()->whereKey($filtres['niveau'])->value('libelle') : 'toutes les classes'),
                $filtres['frais'] ? 'frais : '.TypeFrais::query()->whereKey($filtres['frais'])->value('libelle') : null,
                $filtres['situation'] !== '' ? mb_strtolower(self::SITUATIONS[$filtres['situation']]) : null,
                $filtres['inscrit'] !== '' ? mb_strtolower(self::INSCRITS[$filtres['inscrit']]) : null,
                $filtres['retard'] !== '' ? 'en retard depuis : '.mb_strtolower(self::RETARDS[$filtres['retard']]) : null,
                $filtres['du'] ? 'tranches à partir du '.CarbonImmutable::parse($filtres['du'])->format('d/m/Y') : null,
                $filtres['au'] ? 'tranches jusqu’au '.CarbonImmutable::parse($filtres['au'])->format('d/m/Y') : null,
                $filtres['recherche'] !== '' ? 'recherche « '.$filtres['recherche'].' »' : null,
                $sansDetail ? 'choisissez une classe pour avoir aussi le détail des tranches' : null,
            ])),
            'tableaux' => $tableaux,
        ];
    }

    /**
     * @param  FiltresArrieres  $filtres
     * @return array{titre: string, sous_titre: string, tableaux: list<array{titre: string, colonnes: list<array{libelle: string, montant?: bool}>, lignes: list<list<int|string|null>>, total: ?list<int|string|null>}>}
     */
    public function rapportArrieres(array $filtres): array
    {
        $lignes = $this->completer($this->arrieres($filtres));

        return [
            'titre' => 'Dettes des années passées',
            'sous_titre' => implode(' · ', array_filter([
                'Situation au '.CarbonImmutable::today()->format('d/m/Y'),
                $filtres['annee'] ? 'année '.AnneeScolaire::query()->whereKey($filtres['annee'])->value('libelle') : 'toutes les années',
                $filtres['inscrit'] !== '' ? mb_strtolower(self::INSCRITS[$filtres['inscrit']]) : null,
                $filtres['paiement'] !== '' ? mb_strtolower(self::PAIEMENTS[$filtres['paiement']]) : null,
                $filtres['anciennete'] !== '' ? mb_strtolower(self::ANCIENNETES[$filtres['anciennete']]) : null,
                $filtres['recherche'] !== '' ? 'recherche « '.$filtres['recherche'].' »' : null,
            ])),
            'tableaux' => [[
                'titre' => 'Dettes',
                'colonnes' => [['libelle' => 'Élève'], ['libelle' => 'Matricule'], ['libelle' => 'Situation'], ['libelle' => 'Téléphone du responsable'], ['libelle' => 'Année'],
                    ['libelle' => 'Devait', 'montant' => true], ['libelle' => 'A payé', 'montant' => true], ['libelle' => 'Reste', 'montant' => true], ['libelle' => 'Depuis le']],
                // Une ligne par année due : le fichier se filtre et se totalise par année.
                'lignes' => $lignes->flatMap(fn (array $l) => array_map(fn (array $a) => [
                    $l['eleve']->nomComplet(), $l['eleve']->matricule, $l['situation'], $l['telephone'], $a['annee'], $a['total'], $a['regle'], $a['reste'], $a['depuis']->format('d/m/Y'),
                ], $l['annees']))->values()->all(),
                'total' => ['Total', null, null, null, null, (int) $lignes->sum('total'), (int) $lignes->sum('regle'), (int) $lignes->sum('reste'), null],
            ]],
        ];
    }

    /**
     * @param  FiltresEcheanciers  $filtres
     * @return Builder<Inscription>
     */
    private function baseEcheanciers(?AnneeScolaire $annee, array $filtres): Builder
    {
        $reste = self::RESTE;
        $dus = $this->comptees($filtres)->groupBy('obligations.inscription_id')
            ->selectRaw("obligations.inscription_id, SUM(echeances.montant - echeances.montant_annule) AS du_total, SUM(echeances.montant_regle) AS du_regle, SUM($reste) AS du_reste,
                SUM(CASE WHEN echeances.date_limite <= ? THEN $reste ELSE 0 END) AS du_echu,
                MIN(CASE WHEN $reste >= 1 THEN echeances.date_limite END) AS du_prochaine", [CarbonImmutable::today()->toDateString()]);

        return Inscription::query()->joinSub($dus, 'dus', 'dus.inscription_id', '=', 'inscriptions.id')
            ->where('inscriptions.annee_scolaire_id', $annee->id ?? 0)
            ->when($filtres['classe'], fn (Builder $q) => $q->where('inscriptions.classe_id', $filtres['classe']))
            ->when($filtres['niveau'], fn (Builder $q) => $q->whereHas('classe', fn (Builder $c) => $c->where('niveau_id', $filtres['niveau'])))
            ->when($filtres['recherche'] !== '', fn (Builder $q) => $q->whereHas('eleve', fn (Builder $e) => $this->recherche->filtrer($e, $filtres['recherche'])))
            ->when($filtres['inscrit'] !== '', fn (Builder $q) => $q->where('inscriptions.etat', $filtres['inscrit'] === 'inscrit' ? '=' : '!=', EtatInscription::Active->value))
            ->when($filtres['retard'] !== '', function (Builder $q) use ($filtres) {
                $jour = fn (int $jours) => CarbonImmutable::today()->subDays($jours)->toDateString();
                $q->where('dus.du_echu', '>=', 1);
                match ($filtres['retard']) {
                    '0-30' => $q->where('dus.du_prochaine', '>=', $jour(30)),
                    '31-60' => $q->where('dus.du_prochaine', '<', $jour(30))->where('dus.du_prochaine', '>=', $jour(60)),
                    default => $q->where('dus.du_prochaine', '<', $jour(60)),
                };
            })
            ->when($filtres['situation'] === 'solde', fn (Builder $q) => $q->where('dus.du_reste', '<', 1))
            ->when($filtres['situation'] === 'en_retard', fn (Builder $q) => $q->where('dus.du_echu', '>=', 1))
            ->when($filtres['situation'] === 'a_jour', fn (Builder $q) => $q->where('dus.du_reste', '>=', 1)->where('dus.du_echu', '<', 1));
    }

    /**
     * Tranches en vigueur (ni frais ni échéance annulés, ni remise totale) retenues par les filtres.
     *
     * @param  FiltresEcheanciers  $filtres
     * @return Builder<Echeance>
     */
    private function comptees(array $filtres): Builder
    {
        return Echeance::query()->join('obligations', 'obligations.id', '=', 'echeances.obligation_id')
            ->where('echeances.etat', '!=', EtatEcheance::Annulee->value)
            ->where('obligations.etat', EtatObligation::Active->value)
            ->whereRaw('echeances.montant > echeances.montant_annule')
            ->when($filtres['frais'], fn (Builder $q) => $q->where('obligations.type_frais_id', $filtres['frais']))
            ->when($filtres['du'], fn (Builder $q) => $q->where('echeances.date_limite', '>=', $filtres['du']))
            ->when($filtres['au'], fn (Builder $q) => $q->where('echeances.date_limite', '<=', $filtres['au']));
    }

    private static function anciennete(CarbonImmutable $depuis, CarbonImmutable $aujourdhui): string
    {
        return match (true) {
            $depuis->gt($aujourdhui->subMonthsNoOverflow(6)) => '0-6',
            $depuis->gt($aujourdhui->subYearNoOverflow()) => '6-12',
            $depuis->gt($aujourdhui->subYearsNoOverflow(2)) => '12-24',
            default => '24',
        };
    }

    private static function texte(mixed $valeur): string
    {
        return is_string($valeur) ? mb_substr(trim($valeur), 0, 100) : '';
    }

    private static function cle(mixed $valeur): ?int
    {
        return is_numeric($valeur) && (int) $valeur > 0 ? (int) $valeur : null;
    }

    /** @param  array<int|string, string>  $choix */
    private static function choix(mixed $valeur, array $choix): string
    {
        return is_string($valeur) && isset($choix[$valeur]) ? $valeur : '';
    }

    private static function date(mixed $valeur): ?string
    {
        return is_string($valeur) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $valeur, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $valeur : null;
    }
}
