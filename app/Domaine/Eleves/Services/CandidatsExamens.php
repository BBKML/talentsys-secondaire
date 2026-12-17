<?php

namespace App\Domaine\Eleves\Services;

use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Serie;
use App\Domaine\Socle\Documents\Pdf;
use App\Domaine\Socle\Enums\DocumentSigne;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EnteteDocuments;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Parametres;
use App\Domaine\Socle\Services\Signatures;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * S2-06 : listes des candidats au BEPC (niveau d'examen du premier cycle) et au BAC (second
 * cycle, par série), contrôle des anomalies avant l'export, exports Excel et PDF.
 *
 * Aucun modèle officiel n'est fourni (dossier docs/formats-officiels/ absent) : les colonnes
 * et leur ordre sont paramétrables par établissement. Les candidats libres ne sont pas gérés.
 */
final class CandidatsExamens
{
    public const EXAMENS = ['BEPC', 'BAC'];

    /** Colonnes possibles, dans l'ordre proposé par défaut. */
    public const COLONNES = [
        'matricule_national' => 'Matricule national',
        'nom' => 'Nom',
        'prenoms' => 'Prénoms',
        'date_naissance' => 'Date de naissance',
        'lieu_naissance' => 'Lieu de naissance',
        'sexe' => 'Sexe',
        'nationalite' => 'Nationalité',
        'serie' => 'Série',
        'lv2' => 'LV2',
        'statut' => 'Statut',
        'etablissement' => 'Établissement',
        'code_etablissement' => 'Code établissement',
        'classe' => 'Classe',
    ];

    /** Colonnes exportées sans réglage (toutes sauf la classe). */
    public const COLONNES_PAR_DEFAUT = [
        'matricule_national', 'nom', 'prenoms', 'date_naissance', 'lieu_naissance', 'sexe', 'nationalite',
        'serie', 'lv2', 'statut', 'etablissement', 'code_etablissement',
    ];

    public function __construct(
        private readonly Parametres $parametres,
        private readonly EntiteCourante $entiteCourante,
        private readonly EnteteDocuments $entetes,
        private readonly Pdf $pdf,
        private readonly Signatures $signatures,
    ) {}

    /**
     * Élèves inscrits (inscription active) dans les classes du niveau d'examen, année active.
     *
     * @return Collection<int, Inscription>
     */
    public function candidats(string $examen, ?int $serieId = null): Collection
    {
        $this->exigerExamen($examen);
        $classes = $this->classes($examen)->when($serieId !== null, fn (Collection $c) => $c->where('serie_id', $serieId));

        return Inscription::query()->with(['eleve', 'classe.serie', 'classe.niveau.series', 'options'])
            ->whereIn('classe_id', $classes->pluck('id')->all())->where('etat', EtatInscription::Active)->get()
            ->sortBy(fn (Inscription $i) => [mb_strtoupper($i->eleve->nom), mb_strtoupper($i->eleve->prenoms)])->values();
    }

    /**
     * Classes de l'examen pour l'année active.
     *
     * @return Collection<int, Classe>
     */
    public function classes(string $examen): Collection
    {
        $annee = AnneeScolaire::active();
        if ($annee === null) {
            return new Collection;
        }

        return Classe::query()->with(['niveau.cycle', 'serie'])->where('annee_scolaire_id', $annee->id)->get()
            ->filter(fn (Classe $c) => $c->niveau->est_niveau_examen && $c->niveau->cycle->examen === $examen)
            ->sortBy('nom')->values();
    }

    /**
     * Contrôle avant l'export, en phrases simples, chacune avec le lien vers la fiche à corriger.
     *
     * @return list<array{eleve_id: int, message: string, lien: string}>
     */
    public function anomalies(string $examen, ?int $serieId = null): array
    {
        $candidats = $this->candidats($examen, $serieId);
        $anomalies = [];
        $signaler = function (Inscription $inscription, string $quoi) use (&$anomalies) {
            $anomalies[] = [
                'eleve_id' => $inscription->eleve_id,
                'message' => $inscription->eleve->nomComplet().' : '.$quoi.'.',
                'lien' => route('eleves.fiche', $inscription->eleve_id),
            ];
        };

        foreach ($candidats as $inscription) {
            $eleve = $inscription->eleve;
            if (trim((string) $eleve->matricule_national) === '') {
                $signaler($inscription, 'matricule national manquant');
            }
            if (trim((string) $eleve->lieu_naissance) === '') {
                $signaler($inscription, 'lieu de naissance manquant');
            }
            if (! $this->nomCorrect($eleve->nom) || ! $this->nomCorrect($eleve->prenoms)) {
                $signaler($inscription, 'nom ou prénoms avec des caractères inhabituels (chiffre, symbole ou double espace) : vérifiez l’orthographe de l’acte de naissance');
            }
            if ($eleve->photo_chemin === null || ! Storage::disk('local')->exists($eleve->photo_chemin)) {
                $signaler($inscription, 'photo manquante');
            }
            $serie = $inscription->classe->serie;
            $avecSerie = $inscription->classe->niveau->avec_serie;
            if ($avecSerie && $serie === null) {
                $signaler($inscription, 'série absente : la classe '.$inscription->classe->nom.' n’a pas de série');
            } elseif ($serie !== null && (! $avecSerie || ! $serie->actif || ! $inscription->classe->niveau->series->contains('id', $serie->id))) {
                $signaler($inscription, 'série '.$serie->code.' incohérente avec le niveau ou retirée du référentiel');
            }
        }

        // Doublon possible : mêmes nom, prénoms et date de naissance (sans tenir compte des majuscules).
        $groupes = $candidats->groupBy(fn (Inscription $i) => mb_strtolower(preg_replace('/\s+/u', ' ', trim($i->eleve->nom.' '.$i->eleve->prenoms))).'|'.$i->eleve->date_naissance->toDateString());
        foreach ($groupes as $groupe) {
            if ($groupe->count() < 2) {
                continue;
            }
            foreach ($groupe as $inscription) {
                $autres = $groupe->reject(fn (Inscription $i) => $i->id === $inscription->id)->map(fn (Inscription $i) => $i->eleve->nomComplet().' ('.$i->classe->nom.')')->implode(', ');
                $signaler($inscription, 'doublon possible avec '.$autres);
            }
        }

        return $anomalies;
    }

    /** @return list<string> colonnes exportées, dans l'ordre choisi par l'établissement */
    public function colonnes(?int $entiteId = null): array
    {
        $entiteId ??= $this->entiteCourante->principale();
        $choisies = (array) $this->parametres->valeur('examens.candidats.colonnes', $entiteId);
        $colonnes = array_values(array_filter($choisies, fn ($c) => is_string($c) && array_key_exists($c, self::COLONNES)));

        return $colonnes !== [] ? $colonnes : self::COLONNES_PAR_DEFAUT;
    }

    /** @param  list<string>  $colonnes */
    public function definirColonnes(array $colonnes, int $entiteId): void
    {
        $colonnes = array_values(array_unique(array_filter($colonnes, fn ($c) => array_key_exists($c, self::COLONNES))));
        if ($colonnes === []) {
            throw new RegleMetierException('Gardez au moins une colonne dans l’export.');
        }
        $this->parametres->definir('examens.candidats.colonnes', $colonnes, $entiteId);
    }

    /**
     * Une ligne par candidat, dans l'ordre des colonnes.
     *
     * @param  Collection<int, Inscription>  $candidats
     * @param  list<string>  $colonnes
     * @return list<list<string>>
     */
    public function lignes(Collection $candidats, array $colonnes): array
    {
        $entite = Entite::query()->findOrFail($this->entiteCourante->principale());

        return $candidats->map(function (Inscription $inscription) use ($colonnes, $entite) {
            $eleve = $inscription->eleve;
            $valeurs = [
                'matricule_national' => (string) $eleve->matricule_national,
                'nom' => $eleve->nom,
                'prenoms' => $eleve->prenoms,
                'date_naissance' => $eleve->date_naissance->format('d/m/Y'),
                'lieu_naissance' => (string) $eleve->lieu_naissance,
                'sexe' => $eleve->sexe,
                'nationalite' => $eleve->nationalite,
                'serie' => (string) $inscription->classe->serie?->code,
                'lv2' => (string) $inscription->options->first(fn ($o) => str_starts_with((string) $o->code, 'LV2'))?->libelle,
                'statut' => $inscription->statut_affectation->libelle(),
                'etablissement' => $entite->nom,
                'code_etablissement' => (string) ($entite->code_mena ?? $entite->code),
                'classe' => $inscription->classe->nom,
            ];

            return array_map(fn (string $c) => $valeurs[$c], $colonnes);
        })->values()->all();
    }

    public function excel(string $examen, ?int $serieId): string
    {
        $colonnes = $this->colonnes();
        $classeur = new Spreadsheet;
        $feuille = $classeur->getActiveSheet();
        $feuille->setTitle('Candidats '.$examen);
        $feuille->fromArray(array_map(fn (string $c) => self::COLONNES[$c], $colonnes), null, 'A1');
        $derniere = Coordinate::stringFromColumnIndex(count($colonnes));
        $feuille->getStyle("A1:{$derniere}1")->getFont()->setBold(true);
        foreach ($this->lignes($this->candidats($examen, $serieId), $colonnes) as $rang => $ligne) {
            // Texte partout : un matricule ou une date ne sont pas convertis par Excel.
            foreach ($ligne as $i => $valeur) {
                $feuille->setCellValueExplicit(Coordinate::stringFromColumnIndex($i + 1).($rang + 2), $valeur, DataType::TYPE_STRING);
            }
        }
        for ($i = 1; $i <= count($colonnes); $i++) {
            $feuille->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setAutoSize(true);
        }
        $feuille->freezePane('A2');

        ob_start();
        (new Xlsx($classeur))->save('php://output');

        return (string) ob_get_clean();
    }

    /** PDF imprimable, en-tête officiel (S2-04), signé par le chef d'établissement. */
    public function pdf(string $examen, ?int $serieId): string
    {
        $entite = Entite::query()->findOrFail($this->entiteCourante->principale());
        $colonnes = $this->colonnes($entite->id);
        $image = fn (?string $chemin) => $chemin && Storage::disk('local')->exists($chemin)
            ? 'data:image/png;base64,'.base64_encode((string) Storage::disk('local')->get($chemin)) : null;

        return $this->pdf->depuisVue('pdf.examens.candidats', [
            'examen' => $examen,
            'serie' => $serieId ? Serie::query()->find($serieId)?->code : null,
            'annee' => AnneeScolaire::active(),
            'entite' => $entite,
            'entete' => $this->entetes->pour($entite),
            'logo' => $image($entite->logo_chemin),
            'cachet' => $image($entite->cachet_chemin),
            'signature' => $this->signatures->pour(DocumentSigne::ListeCandidats, $entite->id),
            'titres' => array_map(fn (string $c) => self::COLONNES[$c], $colonnes),
            'lignes' => $this->lignes($this->candidats($examen, $serieId), $colonnes),
        ], 'landscape');
    }

    private function nomCorrect(string $texte): bool
    {
        return preg_match("/^[\\p{L}][\\p{L}'’ \\-]*$/u", $texte) === 1 && ! str_contains($texte, '  ');
    }

    private function exigerExamen(string $examen): void
    {
        if (! in_array($examen, self::EXAMENS, true)) {
            throw new RegleMetierException('Choisissez l’examen : BEPC ou BAC.');
        }
    }
}
