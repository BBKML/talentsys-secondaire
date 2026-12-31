<?php

namespace App\Domaine\Eleves\Services;

use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Finances\Services\ComptesEleves;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Documents\Pdf;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Support\Classeur;
use Illuminate\Database\Eloquent\Builder;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** Inscriptions d'une année, avec les filtres de l'écran « Inscriptions » : liste, Excel et PDF (30/12/2026). */
final class RegistreInscriptions
{
    public function __construct(
        private readonly Pdf $pdf,
        private readonly EntiteCourante $entiteCourante,
        private readonly RechercheEleves $recherche,
        private readonly Inscriptions $inscriptions,
        private readonly ComptesEleves $comptes,
    ) {}

    /**
     * @param  array{recherche: string, classe: ?int, incomplets: bool, nonConfirmees: bool}  $filtres
     * @return Builder<Inscription>
     */
    public function requete(?AnneeScolaire $annee, array $filtres): Builder
    {
        return Inscription::query()->where('annee_scolaire_id', $annee->id ?? 0)
            ->with(['eleve', 'classe'])
            ->when($filtres['classe'], fn (Builder $q) => $q->where('classe_id', $filtres['classe']))
            ->when($filtres['incomplets'], fn (Builder $q) => $q->where('dossier_complet', false))
            ->when($filtres['nonConfirmees'], fn ($q) => $q->nonConfirmees())
            ->when(trim($filtres['recherche']) !== '', fn (Builder $q) => $q->whereHas('eleve', fn (Builder $e) => $this->recherche->filtrer($e, $filtres['recherche'])));
    }

    /** @param  array{recherche: string, classe: ?int, incomplets: bool, nonConfirmees: bool}  $filtres */
    public function excel(?AnneeScolaire $annee, array $filtres): string
    {
        $classeur = new Spreadsheet;
        $feuille = $classeur->getActiveSheet();
        $feuille->setTitle('Inscriptions');
        $feuille->fromArray(['N° d’inscription', 'Matricule', 'Nom', 'Prénoms', 'Sexe', 'Date de naissance', 'Classe', 'Type', 'Statut', 'Inscrit le', 'Dossier', 'Frais d’inscription', 'Reste à payer (FCFA)'], null, 'A1');
        foreach ($this->lignes($annee, $filtres) as $rang => $ligne) {
            $i = $ligne['inscription'];
            $valeurs = [$i->numero, $i->eleve->matricule, $i->eleve->nom, $i->eleve->prenoms, $i->eleve->sexe, $i->eleve->date_naissance->format('d/m/Y'),
                $i->classe->nom, $i->type->libelle(), $ligne['statut'], $i->date_inscription->format('d/m/Y'), $ligne['dossier'], $ligne['frais'], $ligne['reste']];
            foreach ($valeurs as $colonne => $valeur) {
                // Valeurs écrites telles quelles (un matricule garde ses zéros) ; la mise en forme convertit dates et montants.
                $feuille->setCellValueExplicit([$colonne + 1, $rang + 2], (string) $valeur, DataType::TYPE_STRING);
            }
        }
        Classeur::presenter($feuille, formats: ['Date de naissance' => Classeur::DATE, 'Inscrit le' => Classeur::DATE, 'Reste à payer (FCFA)' => Classeur::MONTANT],
            titre: 'Inscriptions '.($annee->libelle ?? ''));

        ob_start();
        (new Xlsx($classeur))->save('php://output');

        return (string) ob_get_clean();
    }

    /** @param  array{recherche: string, classe: ?int, incomplets: bool, nonConfirmees: bool}  $filtres */
    public function pdf(?AnneeScolaire $annee, array $filtres): string
    {
        // Un grand établissement dépasse les 30 s habituelles : on ne fait qu'allonger une limite existante.
        $limite = (int) ini_get('max_execution_time');
        if ($limite > 0 && $limite < 300) {
            set_time_limit(300);
        }

        return $this->pdf->depuisVue('pdf.eleves.inscriptions', [
            'entite' => Entite::query()->findOrFail($this->entiteCourante->pourSaisie()),
            'annee' => $annee,
            'sousTitre' => $this->description($filtres),
            'lignes' => $this->lignes($annee, $filtres),
        ], 'landscape');
    }

    /**
     * Par classe, puis par nom : l'ordre d'une liste qu'on imprime.
     *
     * @param  array{recherche: string, classe: ?int, incomplets: bool, nonConfirmees: bool}  $filtres
     * @return list<array{inscription: Inscription, statut: string, dossier: string, frais: string, reste: ?int}>
     */
    private function lignes(?AnneeScolaire $annee, array $filtres): array
    {
        $liste = $this->requete($annee, $filtres)->get()
            ->sortBy(fn (Inscription $i) => mb_strtoupper($i->classe->nom.'|'.$i->eleve->nom.'|'.$i->eleve->prenoms), SORT_NATURAL)->values();
        $manquantes = $this->inscriptions->piecesManquantes($liste);
        $restes = $this->comptes->restesFraisInscription($liste->modelKeys());

        return $liste->map(function (Inscription $i) use ($manquantes, $restes) {
            $pieces = $manquantes[$i->id] ?? 0;
            $reste = $restes[$i->id] ?? null;

            return [
                'inscription' => $i,
                'statut' => $i->statut_affectation->libelle().($i->etat === EtatInscription::Partie ? ' (parti)' : ''),
                'dossier' => match (true) {
                    (bool) $i->dossier_complet => 'Complet',
                    $pieces > 0 => $pieces.' pièce'.($pieces > 1 ? 's manquantes' : ' manquante'),
                    default => 'Incomplet',
                },
                'frais' => match (true) {
                    $reste === null => 'Aucun',
                    $reste === 0 => 'Payé',
                    default => 'À payer',
                },
                'reste' => $reste,
            ];
        })->values()->all();
    }

    /** @param  array{recherche: string, classe: ?int, incomplets: bool, nonConfirmees: bool}  $filtres */
    private function description(array $filtres): string
    {
        return implode(' · ', array_filter([
            $filtres['classe'] ? 'classe '.Classe::query()->whereKey($filtres['classe'])->value('nom') : 'toutes les classes',
            $filtres['incomplets'] ? 'dossiers incomplets' : null,
            $filtres['nonConfirmees'] ? 'inscriptions non confirmées' : null,
            trim($filtres['recherche']) !== '' ? 'recherche « '.trim($filtres['recherche']).' »' : null,
        ]));
    }
}
