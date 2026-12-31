<?php

namespace App\Domaine\Pedagogie\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Pedagogie\Enums\FonctionPersonnel;
use App\Domaine\Pedagogie\Enums\StatutContrat;
use App\Domaine\Pedagogie\Modeles\Affectation;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Pedagogie\Modeles\PiecePersonnel;
use App\Domaine\Socle\Documents\Pdf;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Support\Classeur;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Annuaire du personnel de l'établissement actif (STR-06) : enseignants, administration,
 * éducateurs. Les fiches sont communes au groupe ; la liste se limite au personnel rattaché
 * à l'établissement actif.
 */
final class AnnuairePersonnel
{
    /** Regroupement proposé dans le filtre « Fonction » en plus des fonctions elles-mêmes. */
    public const ADMINISTRATION = 'administration';

    public const STATUTS = ['actifs' => 'En poste', 'partis' => 'Partis', 'tous' => 'Tous'];

    public const COMPTES = [
        'aucun' => 'Pas de compte',
        'attente' => 'Jamais connecté',
        'actif' => 'Compte actif',
        'desactive' => 'Compte désactivé',
    ];

    /** Filtre « Dossier » (30/12/2026) : enseignants à qui il manque une pièce en cours de validité. */
    public const DOSSIERS = ['autorisation_enseigner' => 'Sans autorisation d’enseigner', 'diplome' => 'Sans diplôme au dossier'];

    public function __construct(private readonly Pdf $pdf, private readonly EntiteCourante $entiteCourante) {}

    /** @return array<string, string> valeur du filtre => libellé */
    public static function fonctions(): array
    {
        $fonctions = [];
        foreach (FonctionPersonnel::cases() as $fonction) {
            $fonctions[$fonction->value] = $fonction->libelle();
        }

        return [self::ADMINISTRATION => 'Administration (direction et administratif)'] + $fonctions;
    }

    /**
     * @param  array<string, mixed>  $saisie
     * @return array{recherche: string, fonction: ?string, matiere: ?int, contrat: ?string, statut: string, compte: ?string, dossier: ?string}
     */
    public static function filtres(array $saisie): array
    {
        $fonction = (string) ($saisie['fonction'] ?? '');
        $contrat = (string) ($saisie['contrat'] ?? '');
        $statut = (string) ($saisie['statut'] ?? '');
        $compte = (string) ($saisie['compte'] ?? '');
        $dossier = (string) ($saisie['dossier'] ?? '');

        return [
            'recherche' => mb_substr(trim((string) ($saisie['recherche'] ?? '')), 0, 100),
            'fonction' => array_key_exists($fonction, self::fonctions()) ? $fonction : null,
            'matiere' => (int) ($saisie['matiere'] ?? 0) ?: null,
            'contrat' => StatutContrat::tryFrom($contrat)?->value,
            'statut' => array_key_exists($statut, self::STATUTS) ? $statut : 'actifs',
            'compte' => array_key_exists($compte, self::COMPTES) ? $compte : null,
            'dossier' => array_key_exists($dossier, self::DOSSIERS) ? $dossier : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $filtres
     * @return Builder<Personnel>
     */
    public function requete(array $filtres = []): Builder
    {
        $filtres = self::filtres($filtres);
        $requete = Personnel::query()->deLEntiteCourante();

        match ($filtres['statut']) {
            'partis' => $requete->where('actif', false),
            'tous' => null,
            default => $requete->where('actif', true),
        };
        match ($filtres['fonction']) {
            null => null,
            self::ADMINISTRATION => $requete->whereIn('fonction', [FonctionPersonnel::Direction, FonctionPersonnel::Administratif]),
            default => $requete->where('fonction', $filtres['fonction']),
        };
        if ($filtres['matiere'] !== null) {
            $requete->whereHas('matieres', fn (Builder $q) => $q->whereKey($filtres['matiere']));
        }
        if ($filtres['contrat'] !== null) {
            $requete->where('statut_contrat', $filtres['contrat']);
        }
        if ($filtres['dossier'] !== null && Auth::user()?->can('personnel.dossier')) {
            $requete->where('fonction', FonctionPersonnel::Enseignant)
                ->whereNotIn('personnels.id', PiecePersonnel::query()->enCours()->where('type', $filtres['dossier'])->select('personnel_id'));
        }
        match ($filtres['compte']) {
            'aucun' => $requete->whereDoesntHave('compte'),
            'desactive' => $requete->whereHas('compte', fn (Builder $q) => $q->where('actif', false)),
            'attente' => $requete->whereHas('compte', fn (Builder $q) => $q->where('actif', true)->whereNull('derniere_connexion_le')),
            'actif' => $requete->whereHas('compte', fn (Builder $q) => $q->where('actif', true)->whereNotNull('derniere_connexion_le')),
            default => null,
        };
        $this->rechercher($requete, $filtres['recherche']);

        return $requete->with(['matieres', 'compte', 'entites:id,code,nom'])->orderBy('nom')->orderBy('prenoms')->orderBy('id');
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
     * Enseignements en cours de l'année active, dans l'établissement actif : « 6e 1 · Maths ».
     *
     * @return Collection<int, Affectation>
     */
    public function enseignements(Personnel $personnel): Collection
    {
        $annee = AnneeScolaire::active();

        return Affectation::query()
            ->with(['classe:id,nom', 'matiere:id,libelle_court'])
            ->where('personnel_id', $personnel->id)
            ->where('annee_scolaire_id', $annee->id ?? 0)
            ->where(fn (Builder $q) => $q->whereNull('date_fin')->orWhere('date_fin', '>=', today()))
            ->get()
            ->sortBy(fn (Affectation $a) => $a->classe->nom.' '.$a->matiere->libelle_court)
            ->values();
    }

    /**
     * @param  array<string, mixed>  $filtres
     */
    public function excel(array $filtres = []): string
    {
        $classeur = new Spreadsheet;
        $feuille = $classeur->getActiveSheet();
        $feuille->setTitle('Personnel');
        $entetes = ['Matricule', 'Civilité', 'Nom', 'Prénoms', 'Sexe', 'Fonction', 'Contrat', 'Matières', 'Téléphone', 'E-mail', 'Établissements', 'Date d’entrée', 'Statut', 'Compte'];
        $feuille->fromArray($entetes, null, 'A1');

        $rang = 2;
        $this->requete($filtres)->chunk(200, function (Collection $personnes) use ($feuille, &$rang) {
            foreach ($personnes as $personne) {
                foreach ($this->ligne($personne) as $colonne => $valeur) {
                    // Texte explicite : un téléphone ou un matricule garde ses 0 initiaux.
                    $feuille->setCellValueExplicit([$colonne + 1, $rang], (string) $valeur, DataType::TYPE_STRING);
                }
                $rang++;
            }
        });
        Classeur::presenter($feuille, formats: ['Date d’entrée' => Classeur::DATE], titre: 'Annuaire du personnel');

        ob_start();
        (new Xlsx($classeur))->save('php://output');

        return (string) ob_get_clean();
    }

    /**
     * @param  array<string, mixed>  $filtres
     */
    public function pdf(array $filtres = []): string
    {
        $filtres = self::filtres($filtres);

        return $this->pdf->depuisVue('pdf.listes.personnel', [
            'entite' => Entite::query()->findOrFail($this->entiteCourante->pourSaisie()),
            'annee' => AnneeScolaire::active(),
            'sousTitre' => $this->description($filtres),
            'personnes' => $this->requete($filtres)->get(),
        ], 'landscape');
    }

    /** @return list<string|null> */
    private function ligne(Personnel $personne): array
    {
        return [
            $personne->matricule, $personne->civilite, $personne->nom, $personne->prenoms, $personne->sexe,
            $personne->fonction->libelle(), $personne->statut_contrat->libelle(),
            $personne->matieres->pluck('libelle_court')->implode(', '),
            Telephone::formater($personne->telephone), $personne->email,
            $personne->entites->pluck('code')->implode(', '),
            $personne->date_entree?->format('d/m/Y'),
            $personne->actif ? 'En poste' : 'Parti',
            self::COMPTES[self::etatCompte($personne->compte)].($personne->compte ? ' ('.$personne->compte->identifiantAffiche().')' : ''),
        ];
    }

    /** @param  array{recherche: string, fonction: ?string, matiere: ?int, contrat: ?string, statut: string, compte: ?string, dossier: ?string}  $filtres */
    private function description(array $filtres): string
    {
        $morceaux = [self::STATUTS[$filtres['statut']]];
        if ($filtres['fonction'] !== null) {
            $morceaux[] = self::fonctions()[$filtres['fonction']];
        }
        if ($filtres['matiere'] !== null) {
            $morceaux[] = (string) Matiere::query()->whereKey($filtres['matiere'])->value('libelle');
        }
        if ($filtres['contrat'] !== null) {
            $morceaux[] = mb_strtolower(StatutContrat::from($filtres['contrat'])->libelle());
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
     * Nom et prénoms dans n'importe quel ordre, matricule, téléphone ou e-mail.
     *
     * @param  Builder<Personnel>  $requete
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
            })
                ->orWhere('matricule', 'like', "%$terme%")
                ->orWhere('email', 'like', '%'.mb_strtolower($terme).'%');
            if ($telephone !== null) {
                $q->orWhere('telephone', $telephone);
            }
        });
    }
}
