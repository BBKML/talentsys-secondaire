<?php

namespace App\Domaine\Portail\Support;

use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Modeles\Inscription;

/**
 * Menu du portail des familles (refonte UX) : même coquille que les autres espaces, menu latéral sur
 * ordinateur et barre d'onglets en bas sur smartphone. Chaque rubrique est une page (sans JavaScript,
 * CA-POR-02) ; « Tableau de bord » est l'accueil du portail.
 */
final class MenuPortail
{
    /** Rubriques de la page d'un enfant, dans l'ordre du menu : clé => [libellé, icône]. */
    public const RUBRIQUES = [
        'notes' => ['Notes', 'crayon'],
        'cours' => ['Cours et devoirs', 'livre'],
        'vie-scolaire' => ['Vie scolaire', 'appel'],
        'paiements' => ['Paiements', 'caisse'],
        // Demande du client du 07/12/2026 : clubs rejoints depuis le portail, pièces du dossier envoyées en ligne.
        'clubs' => ['Clubs', 'etoile'],
        'dossier' => ['Dossier', 'document'],
        'calendrier' => ['Calendrier', 'calendrier'],
        'contacts' => ['Contacts', 'telephone'],
    ];

    public const PAR_DEFAUT = 'notes';

    /** Onglets de la barre du bas (smartphone), en plus de « Tableau de bord » et de « Plus ». */
    private const BARRE = ['notes', 'vie-scolaire', 'paiements', 'cours'];

    /** La rubrique demandée, ramenée à une rubrique existante et visible. */
    public static function rubrique(?string $demandee, bool $finances): string
    {
        $demandee = (string) $demandee;
        if (! isset(self::RUBRIQUES[$demandee]) || ($demandee === 'paiements' && ! $finances)) {
            return self::PAR_DEFAUT;
        }

        return $demandee;
    }

    /**
     * @param  list<array{eleve: Eleve, inscription: Inscription, financier: bool}>  $enfants
     * @return array{enfants: list<array{id: int, nom: string, initiales: string, classe: string, href: string, actif: bool}>, entrees: list<array{cle: string, libelle: string, icone: string, href: string, actif: bool}>, barre: list<array{cle: string, libelle: string, icone: string, href: string, actif: bool}>, plus: list<array{cle: string, libelle: string, icone: string, href: string, actif: bool}>}
     */
    public static function pour(array $enfants, ?int $courant, ?string $rubrique): array
    {
        $enfant = collect($enfants)->first(fn (array $e) => $e['eleve']->id === $courant) ?? ($enfants[0] ?? null);
        // Page hors rubrique d'un enfant (« Mon profil », « Bibliothèque ») : aucun enfant n'est sélectionné.
        $deLEnfant = $rubrique !== null && isset(self::RUBRIQUES[$rubrique]);
        $entrees = [['cle' => 'tableau', 'libelle' => 'Tableau de bord', 'icone' => 'accueil', 'href' => route('portail'), 'actif' => $rubrique === null]];
        if ($enfant !== null) {
            foreach (self::RUBRIQUES as $cle => [$libelle, $icone]) {
                if ($cle === 'paiements' && ! $enfant['financier']) {
                    continue;
                }
                $entrees[] = ['cle' => $cle, 'libelle' => $libelle, 'icone' => $icone,
                    'href' => route('portail.enfant', ['eleve' => $enfant['eleve']->id, 'rubrique' => $cle]), 'actif' => $rubrique === $cle];
            }
        }
        // Bibliothèque (décision du client du 06/12/2026) : commune à tous les enfants, dans « Plus » sur smartphone.
        $entrees[] = ['cle' => 'bibliotheque', 'libelle' => 'Bibliothèque', 'icone' => 'bibliotheque', 'href' => route('portail.bibliotheque'), 'actif' => $rubrique === 'bibliotheque'];
        $parCle = array_column($entrees, null, 'cle');
        $barre = array_slice(array_values(array_filter(array_map(fn (string $cle) => $parCle[$cle] ?? null, ['tableau', ...self::BARRE]))), 0, 4);
        $dansBarre = array_column($barre, 'cle');

        return [
            'enfants' => array_map(fn (array $e) => [
                'id' => $e['eleve']->id,
                'nom' => $e['eleve']->prenoms.' '.$e['eleve']->nom,
                'initiales' => mb_substr($e['eleve']->prenoms, 0, 1).mb_substr($e['eleve']->nom, 0, 1),
                'photo' => $e['eleve']->adressePhoto(portail: true),
                'classe' => $e['inscription']->classe->nom,
                'href' => route('portail.enfant', ['eleve' => $e['eleve']->id] + ($deLEnfant ? ['rubrique' => $rubrique] : [])),
                'actif' => $deLEnfant && $e['eleve']->id === $enfant['eleve']->id,
            ], $enfants),
            'entrees' => $entrees,
            'barre' => $barre,
            'plus' => array_values(array_filter($entrees, fn (array $e) => ! in_array($e['cle'], $dansBarre, true))),
        ];
    }
}
