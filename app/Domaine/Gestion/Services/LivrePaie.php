<?php

namespace App\Domaine\Gestion\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Gestion\Modeles\BulletinPaie;
use App\Domaine\Socle\Documents\Pdf;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Support\Classeur;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Livre de paie du mois et états de déclaration CNPS et impôt sur salaire (GES-08). Seuls les
 * bulletins validés y figurent ; ceux encore à valider sont signalés.
 */
final class LivrePaie
{
    public const ETATS = ['livre' => 'Livre de paie', 'cnps' => 'État des cotisations CNPS', 'impot' => 'État de l’impôt sur salaire'];

    public function __construct(
        private readonly Paie $paie,
        private readonly EntiteCourante $entite,
        private readonly Pdf $pdf,
    ) {}

    /**
     * @return array{bulletins: Collection<int, BulletinPaie>, a_valider: int, totaux: array<string, int>, taux_valides: bool}
     */
    public function donnees(string $mois, User $utilisateur): array
    {
        $this->exigerExport($utilisateur);
        $tous = $this->paie->fichesDuMois($mois, $utilisateur, false);
        $bulletins = $tous->filter(fn (BulletinPaie $b) => in_array($b->statut, [BulletinPaie::VALIDE, BulletinPaie::PAYE], true))->values();
        $somme = fn (string $cle) => (int) $bulletins->sum(fn (BulletinPaie $b) => (int) data_get($b->elements, $cle, 0));
        $totaux = [];
        foreach (['base_due', 'brut', 'transport_exonere', 'brut_imposable', 'assiette_retraite', 'assiette_pf_at', 'cnps_salarie', 'its_brut', 'ricf', 'its', 'net', 'charges_employeur', 'cout_total',
            'employeur.cnps_retraite', 'employeur.prestations_familiales', 'employeur.accident_travail', 'employeur.its_employeur', 'employeur.taxe_apprentissage', 'employeur.formation_continue'] as $cle) {
            $totaux[$cle] = $somme($cle);
        }
        $totaux['retenues'] = (int) $bulletins->sum(fn (BulletinPaie $b) => array_sum(array_column($b->retenues(), 'montant')));
        $totaux['primes'] = $totaux['brut'] - $totaux['base_due'];

        return [
            'bulletins' => $bulletins,
            'a_valider' => $tous->count() - $bulletins->count(),
            'totaux' => $totaux,
            // Un seul bulletin calculé avec des taux non confirmés suffit à signaler l'état.
            'taux_valides' => $bulletins->every(fn (BulletinPaie $b) => (bool) ($b->elements['taux_valides'] ?? false)),
        ];
    }

    public function pdf(string $mois, string $etat, User $utilisateur): string
    {
        if (! array_key_exists($etat, self::ETATS)) {
            throw new RegleMetierException('État inconnu.');
        }

        return $this->pdf->depuisVue('pdf.gestion.livre-paie', $this->donnees($mois, $utilisateur) + [
            'etat' => $etat, 'titre' => self::ETATS[$etat], 'mois' => $this->paie->moisEnTexte($mois),
            'entite' => Entite::query()->findOrFail($this->entite->pourSaisie()),
        ], 'landscape');
    }

    public function excel(string $mois, User $utilisateur): string
    {
        $donnees = $this->donnees($mois, $utilisateur);
        $classeur = new Spreadsheet;
        $mention = $donnees['taux_valides'] ? [] : ['Taux à valider par un expert-comptable (D22)'];
        $libelleMois = $this->paie->moisEnTexte($mois);

        $livre = $classeur->getActiveSheet();
        $livre->setTitle('Livre de paie');
        $this->feuille($livre, $mention, ['Matricule', 'Nom et prénoms', 'Jours', 'Salaire de base', 'Primes', 'Brut', 'Brut imposable', 'CNPS salarié', 'Impôt sur salaire', 'Retenues', 'Net à payer', 'Charges patronales', 'Coût total'],
            $donnees['bulletins']->map(fn (BulletinPaie $b) => [$b->personnel->matricule, $b->personnel->nomComplet(), $b->elements['jours'], $b->elements['base_due'], $b->brut - $b->elements['base_due'], $b->brut,
                $b->elements['brut_imposable'], $b->elements['cnps_salarie'], $b->elements['its'], array_sum(array_column($b->retenues(), 'montant')), $b->net, $b->elements['charges_employeur'], $b->elements['cout_total']])->all(), $libelleMois);

        $cnps = $classeur->createSheet();
        $cnps->setTitle('CNPS');
        $this->feuille($cnps, $mention, ['Matricule', 'Nom et prénoms', 'N° CNPS', 'Brut imposable', 'Assiette retraite', 'Retraite salarié', 'Retraite employeur', 'Assiette PF et AT', 'Prestations familiales', 'Accidents du travail', 'Total CNPS'],
            $donnees['bulletins']->map(fn (BulletinPaie $b) => [$b->personnel->matricule, $b->personnel->nomComplet(), $b->contrat->numero_cnps, $b->elements['brut_imposable'], $b->elements['assiette_retraite'],
                $b->elements['cnps_salarie'], $b->elements['employeur']['cnps_retraite'], $b->elements['assiette_pf_at'], $b->elements['employeur']['prestations_familiales'], $b->elements['employeur']['accident_travail'],
                $b->elements['cnps_salarie'] + $b->elements['employeur']['cnps_retraite'] + $b->elements['employeur']['prestations_familiales'] + $b->elements['employeur']['accident_travail']])->all(), $libelleMois);

        $impot = $classeur->createSheet();
        $impot->setTitle('Impôt sur salaire');
        $this->feuille($impot, $mention, ['Matricule', 'Nom et prénoms', 'Brut imposable', 'Parts', 'Impôt brut', 'Réduction charges de famille', 'Impôt retenu', 'Part patronale', 'Taxe d’apprentissage', 'Formation continue'],
            $donnees['bulletins']->map(fn (BulletinPaie $b) => [$b->personnel->matricule, $b->personnel->nomComplet(), $b->elements['brut_imposable'], $b->elements['parts'], $b->elements['its_brut'], $b->elements['ricf'],
                $b->elements['its'], $b->elements['employeur']['its_employeur'], $b->elements['employeur']['taxe_apprentissage'], $b->elements['employeur']['formation_continue']])->all(), $libelleMois);
        $classeur->setActiveSheetIndex(0);

        ob_start();
        (new Xlsx($classeur))->save('php://output');

        return (string) ob_get_clean();
    }

    /**
     * @param  list<string>  $mention
     * @param  list<string>  $entetes
     * @param  array<int, array<int, mixed>>  $lignes
     */
    private function feuille(Worksheet $feuille, array $mention, array $entetes, array $lignes, string $mois): void
    {
        $ligne = 1;
        if ($mention !== []) {
            $feuille->fromArray($mention, null, 'A1');
            $feuille->getStyle('A1')->getFont()->setBold(true);
            $ligne = 3;
        }
        $entete = $ligne;
        $feuille->fromArray($entetes, null, 'A'.$ligne);
        foreach ($lignes as $valeurs) {
            $feuille->fromArray($valeurs, null, 'A'.++$ligne, true);
        }
        // Montants en francs CFA avec séparateur des milliers ; jours et parts en nombres.
        $formats = array_fill_keys(array_diff($entetes, ['Matricule', 'Nom et prénoms', 'N° CNPS', 'Jours', 'Parts']), Classeur::MONTANT)
            + ['Jours' => Classeur::ENTIER, 'Parts' => Classeur::DECIMAL];
        Classeur::presenter($feuille, entete: $entete, formats: $formats, titre: $feuille->getTitle().' · '.$mois);
    }

    private function exigerExport(User $utilisateur): void
    {
        if (! $utilisateur->can('paie.exporter')) {
            throw new RegleMetierException('Le livre de paie est réservé au comptable et au directeur.');
        }
    }
}
