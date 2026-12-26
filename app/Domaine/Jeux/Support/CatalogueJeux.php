<?php

namespace App\Domaine\Jeux\Support;

/**
 * Jeux éducatifs livrés avec le logiciel (demande du 25/12/2026) : personne n'a de contenu à créer, les
 * enseignants n'en ont pas le temps. Les calculs se fabriquent tout seuls, les paires viennent des listes
 * de BanquesPaires (paires, défi chrono), la carte de Natural Earth (domaine public) ; l'awalé, les dames et
 * les échecs se jouent contre l'ordinateur ou contre un camarade de la classe (défi). Chaque jeu tourne sur
 * le téléphone de l'élève (resources/js/jeux/) ; le serveur garde le résultat après des vérifications de
 * vraisemblance (bornes du score et de la durée ci-dessous). Une partie ne compte jamais dans les notes.
 *
 * Jeux connus (Scrabble, Monopoly…) : jamais copiés (nom, plateau, valeurs des lettres) ; les jeux
 * traditionnels (awalé, dames, échecs) sont libres.
 */
final class CatalogueJeux
{
    public const LECON = 'lecon';

    public const REFLEXION = 'reflexion';

    /** Familles, dans l'ordre de la page : clé => [titre, présentation]. */
    public const FAMILLES = [
        self::LECON => ['Jeux de la leçon', 'Pour réviser en s’amusant : calcul, géographie, vocabulaire, chimie, littérature.'],
        self::REFLEXION => ['Jeux de réflexion', 'Pour apprendre à compter, à prévoir et à garder son calme.'],
    ];

    /**
     * Les jeux, dans l'ordre de la page. « record » : plus (le plus grand score est le meilleur) ou moins
     * (le plus petit, en coups). « unite » : [singulier, pluriel]. « contre_ordinateur » : une partie se
     * gagne, se perd ou finit à égalité ; « resultat » dit d'où vient ce résultat : graines (déduit du score,
     * awalé) ou transmis (envoyé par le jeu, dames et échecs). « defi » : jouable contre un camarade.
     *
     * @var array<string, array{libelle: string, famille: string, matiere: ?string, couleur: string, resume: string, consigne: string, variantes: array<string, string>, record: string, unite: array{0: string, 1: string}, score_min: int, score_max: int, duree_min: int, duree_max: int, contre_ordinateur?: bool, resultat?: string, defi?: bool}>
     */
    public const JEUX = [
        'calcul-mental' => [
            'libelle' => 'Calcul mental',
            'famille' => self::LECON,
            'matiere' => 'Mathématiques',
            'couleur' => 'bleu',
            'resume' => 'Le plus de calculs justes en une minute.',
            'consigne' => 'Une minute pour trouver le plus de résultats justes. Tapez le résultat sur le pavé ou au clavier, puis « Valider » (ou Entrée). Une erreur ne retire aucun point : elle fait seulement perdre du temps.',
            'variantes' => [
                'niveau-1' => 'Niveau 1 · tables et opérations',
                'niveau-2' => 'Niveau 2 · relatifs, priorités, carrés',
                'niveau-3' => 'Niveau 3 · puissances, pourcentages, équations',
            ],
            'record' => 'plus',
            'unite' => ['calcul juste', 'calculs justes'],
            // Une minute de jeu : au plus un calcul juste par demi-seconde, durée de 55 à 75 s (lenteur du réseau).
            'score_min' => 0, 'score_max' => 120, 'duree_min' => 55, 'duree_max' => 75,
        ],
        'defi-chrono' => [
            'libelle' => 'Défi chrono',
            'famille' => self::LECON,
            'matiere' => 'Plusieurs matières',
            'couleur' => 'violet',
            'resume' => 'Une minute de questions à quatre choix : capitales, éléments, anglais, auteurs.',
            'consigne' => 'Une minute pour répondre au plus de questions. Touchez la bonne réponse parmi les quatre (ou tapez 1, 2, 3 ou 4 au clavier). Une erreur ne retire aucun point : la bonne réponse s’affiche et la question suivante arrive.',
            'variantes' => [
                'melange' => 'Tout mélangé',
                'capitales' => 'Capitales d’Afrique',
                'elements' => 'Éléments chimiques',
                'anglais' => 'Vocabulaire anglais',
                'auteurs' => 'Auteurs et œuvres',
            ],
            'record' => 'plus',
            'unite' => ['bonne réponse', 'bonnes réponses'],
            // Une minute de jeu, comme le calcul mental.
            'score_min' => 0, 'score_max' => 120, 'duree_min' => 55, 'duree_max' => 75,
        ],
        'carte-muette' => [
            'libelle' => 'Carte muette',
            'famille' => self::LECON,
            'matiere' => 'Géographie',
            'couleur' => 'vert',
            'resume' => 'Retrouver les pays d’Afrique sur la carte, par leur nom ou par leur capitale.',
            'consigne' => 'Un nom de pays (ou de capitale) s’affiche : touchez ce pays sur la carte. Juste, il se colore en vert ; faux, la carte montre où il était. 12 pays par partie : trouvez-en le plus du premier coup.',
            'variantes' => [
                'pays' => 'Les pays',
                'capitales' => 'Par la capitale',
            ],
            'record' => 'plus',
            'unite' => ['pays trouvé', 'pays trouvés'],
            'score_min' => 0, 'score_max' => 12, 'duree_min' => 5, 'duree_max' => 3600,
        ],
        'paires' => [
            'libelle' => 'Paires',
            'famille' => self::LECON,
            'matiere' => 'Plusieurs matières',
            'couleur' => 'turquoise',
            'resume' => 'Chaque pays avec sa capitale, chaque élément avec son symbole, chaque mot avec sa traduction.',
            'consigne' => 'Retournez deux cartes. Si elles vont ensemble (un pays et sa capitale, un mot anglais et sa traduction…), elles restent visibles ; sinon elles se retournent. Trouvez les 8 paires en un minimum de coups.',
            'variantes' => [
                'capitales' => 'Capitales d’Afrique',
                'elements' => 'Éléments chimiques',
                'anglais' => 'Vocabulaire anglais',
                'auteurs' => 'Auteurs et œuvres',
            ],
            'record' => 'moins',
            'unite' => ['coup', 'coups'],
            // 8 paires : au moins 8 coups.
            'score_min' => 8, 'score_max' => 500, 'duree_min' => 4, 'duree_max' => 3600,
        ],
        'awale' => [
            'libelle' => 'Awalé',
            'famille' => self::REFLEXION,
            'matiere' => null,
            'couleur' => 'corail',
            'resume' => 'Le jeu de semailles d’Afrique de l’Ouest, contre l’ordinateur.',
            'consigne' => 'Vos 6 trous sont en bas, ceux de l’ordinateur en haut. À votre tour, touchez un de vos trous : ses graines se sèment une à une dans les trous suivants, vers la droite puis en haut. Si la dernière graine tombe chez l’ordinateur et y fait 2 ou 3 graines, vous les prenez, avec celles des trous précédents de son côté qui ont aussi 2 ou 3 graines. Laissez toujours de quoi jouer à l’adversaire. Le premier à 25 graines gagne.',
            'variantes' => [
                'facile' => 'Ordinateur débutant',
                'moyen' => 'Ordinateur moyen',
                'fort' => 'Ordinateur fort',
            ],
            'record' => 'plus',
            'unite' => ['graine', 'graines'],
            'score_min' => 0, 'score_max' => 48, 'duree_min' => 10, 'duree_max' => 14400,
            'contre_ordinateur' => true, 'resultat' => 'graines', 'defi' => true,
        ],
        'dames' => [
            'libelle' => 'Dames',
            'famille' => self::REFLEXION,
            'matiere' => null,
            'couleur' => 'rose',
            'resume' => 'Le jeu de dames sur 100 cases, contre l’ordinateur ou un camarade.',
            'consigne' => 'Touchez un de vos pions, puis la case où il va. Les pions avancent en diagonale, d’une case ; ils prennent en sautant une pièce adverse, en avant comme en arrière. La prise est obligatoire, et il faut prendre le plus de pièces possible : une rafle se joue case après case. Un pion qui finit son coup sur la dernière rangée devient une dame, qui se déplace et prend de loin. Celui qui ne peut plus jouer a perdu.',
            'variantes' => [
                'facile' => 'Ordinateur débutant',
                'moyen' => 'Ordinateur moyen',
                'fort' => 'Ordinateur fort',
            ],
            'record' => 'plus',
            'unite' => ['pièce prise', 'pièces prises'],
            'score_min' => 0, 'score_max' => 20, 'duree_min' => 20, 'duree_max' => 14400,
            'contre_ordinateur' => true, 'resultat' => 'transmis', 'defi' => true,
        ],
        'echecs' => [
            'libelle' => 'Échecs',
            'famille' => self::REFLEXION,
            'matiere' => null,
            'couleur' => 'bleu',
            'resume' => 'Les échecs, contre l’ordinateur ou un camarade, avec la notation en français.',
            'consigne' => 'Touchez une de vos pièces : les cases où elle peut aller sont marquées ; touchez-en une. Le roque, la prise en passant et la promotion (le pion devient une dame) sont permis. Mettez le roi adverse en échec et mat pour gagner. Après chaque coup de l’adversaire, sa notation s’affiche en français : R roi, D dame, T tour, F fou, C cavalier.',
            'variantes' => [
                'facile' => 'Ordinateur débutant',
                'moyen' => 'Ordinateur moyen',
                'fort' => 'Ordinateur fort',
            ],
            'record' => 'plus',
            'unite' => ['pièce prise', 'pièces prises'],
            'score_min' => 0, 'score_max' => 15, 'duree_min' => 20, 'duree_max' => 14400,
            'contre_ordinateur' => true, 'resultat' => 'transmis', 'defi' => true,
        ],
    ];

    /** @return array{libelle: string, famille: string, matiere: ?string, couleur: string, resume: string, consigne: string, variantes: array<string, string>, record: string, unite: array{0: string, 1: string}, score_min: int, score_max: int, duree_min: int, duree_max: int, contre_ordinateur?: bool, resultat?: string, defi?: bool}|null */
    public static function jeu(string $cle): ?array
    {
        return self::JEUX[$cle] ?? null;
    }

    /** « 1 calcul juste », « 12 coups ». */
    public static function score(string $jeu, int $score): string
    {
        [$un, $plusieurs] = self::JEUX[$jeu]['unite'];

        return $score.' '.($score > 1 ? $plusieurs : $un);
    }

    /** @return list<string> jeux qui se jouent aussi contre un camarade */
    public static function jeuxDeDefi(): array
    {
        return array_keys(array_filter(self::JEUX, fn (array $jeu) => $jeu['defi'] ?? false));
    }
}
