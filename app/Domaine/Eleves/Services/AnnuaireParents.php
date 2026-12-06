<?php

namespace App\Domaine\Eleves\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Eleves\Modeles\Tuteur;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Documents\Pdf;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use LogicException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Annuaire des parents (responsables) : une seule fiche par responsable, quel que soit le
 * nombre de ses enfants (ELV-03). L'annuaire ne montre que les responsables d'un élève inscrit
 * dans l'établissement actif (cloisonnement des inscriptions) ; les enfants inscrits ailleurs
 * dans le groupe sont seulement comptés, par établissement.
 */
final class AnnuaireParents
{
    public const ENFANTS = [
        'inscrits' => 'Enfant inscrit cette année',
        'anciens' => 'Anciens élèves seulement',
        'tous' => 'Tous les parents',
    ];

    public const COMPTES = [
        'aucun' => 'Pas de compte',
        'attente' => 'En attente d’activation',
        'actif' => 'Compte actif',
        'desactive' => 'Compte désactivé',
    ];

    private ?int $anneeId = null;

    public function __construct(private readonly Pdf $pdf, private readonly EntiteCourante $entiteCourante) {}

    /**
     * Filtres reconnus, nettoyés : toute valeur inconnue revient au choix par défaut.
     *
     * @param  array<string, mixed>  $saisie
     * @return array{recherche: string, classe: ?int, enfants: string, compte: ?string}
     */
    public static function filtres(array $saisie): array
    {
        $enfants = (string) ($saisie['enfants'] ?? '');
        $compte = (string) ($saisie['compte'] ?? '');

        return [
            'recherche' => mb_substr(trim((string) ($saisie['recherche'] ?? '')), 0, 100),
            'classe' => (int) ($saisie['classe'] ?? 0) ?: null,
            'enfants' => array_key_exists($enfants, self::ENFANTS) ? $enfants : 'inscrits',
            'compte' => array_key_exists($compte, self::COMPTES) ? $compte : null,
        ];
    }

    /**
     * Responsables visibles depuis l'établissement actif, filtrés et triés.
     *
     * @param  array<string, mixed>  $filtres
     * @return Builder<Tuteur>
     */
    public function requete(array $filtres = []): Builder
    {
        $filtres = self::filtres($filtres);
        $anneeId = AnneeScolaire::active()->id ?? 0;
        $enCours = fn (Builder $q) => $q->where('annee_scolaire_id', $anneeId)->where('etat', EtatInscription::Active);

        // Inscription est cloisonnée : « a une inscription » = « est élève de l'établissement actif ».
        $requete = Tuteur::query()->whereHas('eleves.inscriptions');

        match ($filtres['enfants']) {
            'anciens' => $requete->whereDoesntHave('eleves.inscriptions', $enCours),
            'tous' => null,
            default => $requete->whereHas('eleves.inscriptions', $enCours),
        };

        if ($filtres['classe'] !== null) {
            $requete->whereHas('eleves.inscriptions', fn (Builder $q) => $q->where('classe_id', $filtres['classe'])->where('etat', EtatInscription::Active));
        }

        match ($filtres['compte']) {
            'aucun' => $requete->whereDoesntHave('compte'),
            'desactive' => $requete->whereHas('compte', fn (Builder $q) => $q->where('actif', false)),
            'attente' => $requete->whereHas('compte', fn (Builder $q) => $q->where('actif', true)->whereNull('derniere_connexion_le')),
            'actif' => $requete->whereHas('compte', fn (Builder $q) => $q->where('actif', true)->whereNotNull('derniere_connexion_le')),
            default => null,
        };

        $this->rechercher($requete, $filtres['recherche']);

        return $requete->orderBy('nom')->orderBy('prenoms')->orderBy('id');
    }

    /**
     * Responsable visible depuis l'établissement actif (introuvable sinon, même par son numéro).
     */
    public function trouver(int $id): Tuteur
    {
        return Tuteur::query()->whereHas('eleves.inscriptions')->with('compte')->findOrFail($id);
    }

    /**
     * Charge, pour une page de responsables, leurs enfants visibles avec leur dernière inscription.
     *
     * @param  iterable<Tuteur>  $tuteurs
     */
    public function charger(iterable $tuteurs): void
    {
        $collection = new EloquentCollection(is_array($tuteurs) ? $tuteurs : iterator_to_array($tuteurs, false));
        $collection->load([
            'compte',
            'eleves' => fn ($q) => $q->whereHas('inscriptions')->orderBy('date_naissance')
                ->with(['inscriptions' => fn ($i) => $i->with('classe:id,nom')->orderByDesc('annee_scolaire_id')->orderByDesc('id')]),
        ]);
    }

    /**
     * Enfants d'un responsable vus de l'établissement actif, avec leur situation.
     *
     * @return Collection<int, array{eleve: Eleve, inscription: ?Inscription, en_cours: bool, lien: string, prioritaire: bool, financier: bool, portail: bool}>
     */
    public function enfants(Tuteur $tuteur): Collection
    {
        if (! $tuteur->relationLoaded('eleves')) {
            $this->charger([$tuteur]);
        }
        $anneeId = $this->anneeId ??= (AnneeScolaire::active()->id ?? 0);

        return $tuteur->eleves->map(function (Eleve $eleve) use ($anneeId) {
            /** @var Inscription|null $derniere */
            $derniere = $eleve->inscriptions->first();
            $pivot = $eleve->getRelation('pivot');
            if (! $pivot instanceof Responsabilite) {
                throw new LogicException('Enfant chargé sans son lien avec le responsable.');
            }

            return [
                'eleve' => $eleve,
                'inscription' => $derniere,
                'en_cours' => $derniere !== null && $derniere->annee_scolaire_id === $anneeId && $derniere->etat === EtatInscription::Active,
                'lien' => $pivot->lien->libelle(),
                'prioritaire' => (bool) $pivot->contact_prioritaire,
                'financier' => (bool) $pivot->responsable_financier,
                'portail' => (bool) $pivot->acces_portail,
            ];
        })->values();
    }

    /**
     * Enfants inscrits dans les autres établissements du groupe : nombre par établissement,
     * sans leur identité (elle relève de ces établissements).
     *
     * @return array<string, int> nom de l'établissement => nombre d'enfants
     */
    public function enfantsAilleurs(Tuteur $tuteur): array
    {
        $ici = $this->entiteCourante->ids();
        $eleves = $tuteur->eleves()->pluck('eleves.id');

        return $this->entiteCourante->sansCloisonnement(fn () => Inscription::query()
            ->whereIn('eleve_id', $eleves)
            ->whereNotIn('entite_id', $ici)
            ->get(['eleve_id', 'entite_id'])
            ->groupBy('entite_id')
            ->mapWithKeys(fn (Collection $lignes, $entiteId) => [
                (string) Entite::query()->whereKey($entiteId)->value('nom') => $lignes->pluck('eleve_id')->unique()->count(),
            ])
            ->all());
    }

    public static function etatCompte(?User $compte): string
    {
        return match (true) {
            $compte === null => 'aucun',
            ! $compte->actif => 'desactive',
            $compte->derniere_connexion_le === null => 'attente',
            default => 'actif',
        };
    }

    /**
     * Une ligne d'export : coordonnées, enfants et état du compte.
     *
     * @return list<string|null>
     */
    private function ligne(Tuteur $tuteur): array
    {
        $enfants = $this->enfants($tuteur)->map(fn (array $e) => $e['eleve']->nom.' '.$e['eleve']->prenoms
            .' ('.($e['inscription']?->classe->nom ?? '—').($e['en_cours'] ? '' : ', ancien élève').')')->implode(' ; ');

        return [
            $tuteur->civilite, $tuteur->nom, $tuteur->prenoms, Telephone::formater($tuteur->telephone),
            $tuteur->telephone_2 ? Telephone::formater($tuteur->telephone_2) : null, $tuteur->email,
            $tuteur->profession, $tuteur->adresse, $enfants, self::COMPTES[self::etatCompte($tuteur->compte)],
        ];
    }

    /**
     * Export Excel de la liste filtrée.
     *
     * @param  array<string, mixed>  $filtres
     */
    public function excel(array $filtres = []): string
    {
        $classeur = new Spreadsheet;
        $feuille = $classeur->getActiveSheet();
        $feuille->setTitle('Parents');
        $feuille->fromArray(['Civilité', 'Nom', 'Prénoms', 'Téléphone', 'Second téléphone', 'E-mail', 'Profession', 'Adresse', 'Enfants (classe)', 'Compte du portail'], null, 'A1');
        $feuille->getStyle('A1:J1')->getFont()->setBold(true);

        $rang = 2;
        $this->requete($filtres)->chunk(200, function ($tuteurs) use ($feuille, &$rang) {
            $this->charger($tuteurs);
            foreach ($tuteurs as $tuteur) {
                // Valeurs écrites telles quelles : un téléphone garde son 0 initial.
                foreach ($this->ligne($tuteur) as $colonne => $valeur) {
                    $feuille->setCellValueExplicit([$colonne + 1, $rang], (string) $valeur, DataType::TYPE_STRING);
                }
                $rang++;
            }
        });

        foreach (range('A', 'J') as $colonne) {
            $feuille->getColumnDimension($colonne)->setAutoSize(true);
        }
        $feuille->freezePane('A2');

        ob_start();
        (new Xlsx($classeur))->save('php://output');

        return (string) ob_get_clean();
    }

    /**
     * Liste imprimable (PDF) de la liste filtrée.
     *
     * @param  array<string, mixed>  $filtres
     */
    public function pdf(array $filtres = []): string
    {
        $filtres = self::filtres($filtres);
        // Environ 2,5 s pour 100 parents sur un poste de bureau : la liste d'un grand établissement
        // dépasse les 30 s habituelles. On ne fait qu'allonger une limite existante (0 = sans limite).
        $limite = (int) ini_get('max_execution_time');
        if ($limite > 0 && $limite < 300) {
            set_time_limit(300);
        }
        $tuteurs = $this->requete($filtres)->get();
        $this->charger($tuteurs);

        return $this->pdf->depuisVue('pdf.eleves.parents', [
            'entite' => Entite::query()->findOrFail($this->entiteCourante->pourSaisie()),
            'annee' => AnneeScolaire::active(),
            'sousTitre' => $this->description($filtres),
            'lignes' => $tuteurs->map(fn (Tuteur $t) => ['tuteur' => $t, 'enfants' => $this->enfants($t), 'compte' => self::COMPTES[self::etatCompte($t->compte)]]),
        ], 'landscape');
    }

    /** @param  array{recherche: string, classe: ?int, enfants: string, compte: ?string}  $filtres */
    private function description(array $filtres): string
    {
        $morceaux = [self::ENFANTS[$filtres['enfants']]];
        if ($filtres['classe'] !== null) {
            $morceaux[] = 'classe '.Classe::query()->whereKey($filtres['classe'])->value('nom');
        }
        if ($filtres['compte'] !== null) {
            $morceaux[] = mb_strtolower(self::COMPTES[$filtres['compte']]);
        }
        if ($filtres['recherche'] !== '') {
            $morceaux[] = 'recherche « '.$filtres['recherche'].' »';
        }

        return implode(' · ', $morceaux);
    }

    /**
     * Nom et prénoms dans n'importe quel ordre, adresse e-mail, ou téléphone (8 chiffres au moins).
     *
     * @param  Builder<Tuteur>  $requete
     */
    private function rechercher(Builder $requete, string $terme): void
    {
        if ($terme === '') {
            return;
        }
        $chiffres = (string) preg_replace('/\D+/', '', $terme);
        $telephone = strlen($chiffres) >= 8 ? Telephone::normaliser($terme) : null;

        $requete->where(function (Builder $q) use ($terme, $telephone) {
            $q->where(function (Builder $mots) use ($terme) {
                foreach (preg_split('/\s+/', $terme) ?: [] as $mot) {
                    $mots->where(fn (Builder $m) => $m->where('nom', 'like', "%$mot%")->orWhere('prenoms', 'like', "%$mot%"));
                }
            })->orWhere('email', 'like', '%'.mb_strtolower($terme).'%');

            if ($telephone !== null) {
                $q->orWhere('telephone', $telephone)->orWhere('telephone_2', $telephone);
            }
        });
    }
}
