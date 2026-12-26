<?php

namespace App\Domaine\Portail\Support;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Elearning\Services\CoursEnLigne;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Services\DemandesDocuments;
use App\Domaine\Forum\Services\ParentsEtClubsForum;
use App\Domaine\Forum\Support\CompteurForum;
use App\Domaine\Jeux\Services\DefisJeux;
use App\Domaine\Jeux\Services\JeuxEducatifs;
use App\Domaine\Portail\Services\Portail;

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
        // Demande du 26/12/2026 : « Cours et devoirs » devient « Emploi du temps » (même adresse, clé « cours ») ;
        // la page montre l'emploi du temps de la classe, puis le travail à faire.
        'cours' => ['Emploi du temps', 'grille'],
        // E-learning (demande du 17/12/2026) : cours en ligne et exercices de la classe.
        'en-ligne' => ['Cours en ligne', 'lecture'],
        'vie-scolaire' => ['Vie scolaire', 'appel'],
        'paiements' => ['Paiements', 'caisse'],
        // Demande du client du 07/12/2026 : clubs rejoints depuis le portail, pièces du dossier envoyées en ligne.
        'clubs' => ['Clubs', 'etoile'],
        'dossier' => ['Dossier', 'document'],
        // Lot 4 du 24/12/2026 : certificats, attestations et autres documents demandés au secrétariat.
        'documents' => ['Documents', 'certificat'],
        'calendrier' => ['Calendrier', 'calendrier'],
        'contacts' => ['Contacts', 'telephone'],
    ];

    public const PAR_DEFAUT = 'notes';

    /**
     * Sprint 2.1 : modules dont dépend chaque rubrique. Elle est masquée quand aucun d'eux n'est actif
     * dans l'établissement de l'enfant ; une rubrique absente d'ici est toujours visible.
     */
    public const MODULES = [
        'notes' => ['notes'],
        'cours' => ['cahier-textes', 'emplois-du-temps'],
        'en-ligne' => ['elearning'],
        'paiements' => ['frais'],
        'clubs' => ['clubs'],
    ];

    /**
     * Onglets de la barre du bas (smartphone), en plus de « Tableau de bord » et de « Plus ». « forum »
     * y passe en tête pour un compte élève, c'est la page qu'il ouvre le plus ; pour un parent (lot 3), il
     * reste dans « Plus » : ses notes et ses paiements gardent leur place.
     */
    private const BARRE = ['forum', 'notes', 'vie-scolaire', 'paiements', 'cours'];

    /**
     * La rubrique demandée, ramenée à une rubrique existante et visible.
     *
     * @param  array<string, bool>  $modules  modules actifs (Portail::modules) ; absent = tous actifs
     */
    public static function rubrique(?string $demandee, bool $finances, array $modules = []): string
    {
        $demandee = (string) $demandee;
        if (isset(self::RUBRIQUES[$demandee]) && self::visible($demandee, $finances, $modules)) {
            return $demandee;
        }

        foreach (array_keys(self::RUBRIQUES) as $cle) {
            if (self::visible($cle, $finances, $modules)) {
                return $cle;
            }
        }

        return self::PAR_DEFAUT;
    }

    /** @param  array<string, bool>  $modules */
    public static function visible(string $rubrique, bool $finances, array $modules = []): bool
    {
        if ($rubrique === 'paiements' && ! $finances) {
            return false;
        }
        $requis = self::MODULES[$rubrique] ?? [];

        return $requis === [] || array_filter($requis, fn (string $module) => $modules[$module] ?? true) !== [];
    }

    /**
     * @param  list<array{eleve: Eleve, inscription: Inscription, financier: bool}>  $enfants
     * @return array{enfants: list<array{id: int, nom: string, initiales: string, classe: string, href: string, actif: bool}>, entrees: list<array{cle: string, libelle: string, icone: string, href: string, actif: bool, pastille?: int, pastille_texte?: string}>, barre: list<array{cle: string, libelle: string, icone: string, href: string, actif: bool, pastille?: int, pastille_texte?: string}>, plus: list<array{cle: string, libelle: string, icone: string, href: string, actif: bool, pastille?: int, pastille_texte?: string}>}
     */
    public static function pour(array $enfants, ?int $courant, ?string $rubrique): array
    {
        $enfant = collect($enfants)->first(fn (array $e) => $e['eleve']->id === $courant) ?? ($enfants[0] ?? null);
        // Page hors rubrique d'un enfant (« Mon profil », « Bibliothèque ») : aucun enfant n'est sélectionné.
        $deLEnfant = $rubrique !== null && isset(self::RUBRIQUES[$rubrique]);
        $entrees = [['cle' => 'tableau', 'libelle' => 'Tableau de bord', 'icone' => 'accueil', 'href' => route('portail'), 'actif' => $rubrique === null]];
        $portail = app(Portail::class);
        $compte = auth()->user();
        if ($enfant !== null) {
            $modules = $portail->modules($enfant['inscription']);
            foreach (self::RUBRIQUES as $cle => [$libelle, $icone]) {
                if (! self::visible($cle, $enfant['financier'], $modules)) {
                    continue;
                }
                // Rubrique « Cours en ligne » : seulement quand un enseignant a mis quelque chose en ligne pour la classe.
                if ($cle === 'en-ligne' && ! app(CoursEnLigne::class)->aDuContenu($enfant['inscription'])) {
                    continue;
                }
                // Rubrique « Documents » : quand l'établissement en propose à ce compte, ou qu'une demande existe.
                if ($cle === 'documents' && (! $compte instanceof User || ! app(DemandesDocuments::class)->rubriqueVisible($enfant['inscription'], $compte))) {
                    continue;
                }
                $entrees[] = ['cle' => $cle, 'libelle' => $libelle, 'icone' => $icone,
                    'href' => route('portail.enfant', ['eleve' => $enfant['eleve']->id, 'rubrique' => $cle]), 'actif' => $rubrique === $cle];
            }
        }
        // Bibliothèque (décision du client du 06/12/2026) : commune à tous les enfants, dans « Plus » sur smartphone.
        // Sprint 2.1 : visible si le module est actif dans l'établissement d'au moins un enfant.
        if (collect($enfants)->contains(fn (array $e) => $portail->modules($e['inscription'])['bibliotheque'])) {
            $entrees[] = ['cle' => 'bibliotheque', 'libelle' => 'Bibliothèque', 'icone' => 'bibliotheque', 'href' => route('portail.bibliotheque'), 'actif' => $rubrique === 'bibliotheque'];
        }
        // Jeux éducatifs (demande du 25/12/2026) : dans le compte de l'élève seulement (jamais les parents ni
        // l'aperçu du super administrateur), quand l'établissement propose au moins un jeu ; lot 2 : le
        // nombre de défis qui l'attendent (à accepter, ou à son tour de jouer).
        if ($enfant !== null && $compte instanceof User && $compte->exists && $portail->estEleve($compte)
            && app(JeuxEducatifs::class)->ouverts((int) $enfant['inscription']->entite_id) !== []) {
            $entrees[] = ['cle' => 'jeux', 'libelle' => 'Jeux', 'icone' => 'jeu', 'href' => route('portail.jeux'), 'actif' => $rubrique === 'jeux',
                'pastille' => app(DefisJeux::class)->aTraiter($enfant['inscription']), 'pastille_texte' => 'défis en attente'];
        }
        // Forum (demande du 18/12/2026) : les groupes de l'élève, dans son propre compte seulement (jamais
        // les parents), quand l'établissement a ouvert le forum ; lot 2 : le nombre de groupes à lire.
        if ($enfant !== null && $compte instanceof User && $portail->estEleve($compte) && $portail->modules($enfant['inscription'])['forum']) {
            array_splice($entrees, 1, 0, [['cle' => 'forum', 'libelle' => 'Forum', 'icone' => 'discussion', 'href' => route('portail.forum'), 'actif' => $rubrique === 'forum',
                'pastille' => CompteurForum::pour($compte, $enfant['inscription']->entite_id)]]);
        }
        // Forum, lot 3 : le groupe des parents de la classe de chaque enfant, quand l'établissement l'a ouvert,
        // depuis le compte du parent seulement (jamais l'aperçu du super administrateur).
        $parentForum = false;
        if ($compte instanceof User && $compte->exists && ! $portail->estEleve($compte) && $compte->tuteur_id !== null
            && ($entites = app(ParentsEtClubsForum::class)->entitesDuParent($enfants)) !== []) {
            $parentForum = true;
            $entrees[] = ['cle' => 'forum', 'libelle' => 'Forum', 'icone' => 'discussion', 'href' => route('portail.forum'), 'actif' => $rubrique === 'forum',
                'pastille' => CompteurForum::pour($compte, $entites)];
        }
        $parCle = array_column($entrees, null, 'cle');
        $ordre = $parentForum ? array_values(array_diff(self::BARRE, ['forum'])) : self::BARRE;
        $barre = array_slice(array_values(array_filter(array_map(fn (string $cle) => $parCle[$cle] ?? null, ['tableau', ...$ordre]))), 0, 4);
        $dansBarre = array_column($barre, 'cle');

        return [
            'enfants' => array_map(fn (array $e) => [
                'id' => $e['eleve']->id,
                'nom' => $e['eleve']->prenoms.' '.$e['eleve']->nom,
                'initiales' => $e['eleve']->initiales(),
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
