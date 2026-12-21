<?php

namespace App\Domaine\Pedagogie\Support;

use Illuminate\Support\Str;

/**
 * Vignette de chaque leçon d'une matière (demande du 21/12/2026), affichée par x-ui.vignette-lecon.
 * Le titre décide d'abord (« Comparer des fractions » → un disque partagé) ; un titre qui ne dit rien prend
 * un objet courant de la matière, à tour de rôle, pour que deux leçons voisines ne se ressemblent pas.
 */
final class VignetteLecon
{
    /**
     * Par dessin de matière (IllustrationMatiere) : « tour », les objets passe-partout, puis les vignettes
     * reconnues au titre, sans accent ni majuscule. La première qui correspond l'emporte. Un objet qui
     * affirme quelque chose (cœur, volcan…) reste hors du tour : il tromperait sur le sujet de la leçon.
     */
    private const VIGNETTES = [
        'francais' => ['tour' => ['cahier', 'loupe', 'abc', 'theatre', 'lettre'], 'titres' => [
            'theatre' => 'theatre|comedie|tragedie|poesie|poemes?',
            'lettre' => 'lettres?|courrier|correspondance',
            'bulles' => 'dialogues?|discours|expression orale|debat',
            'cahier' => 'redaction|expression ecrite|recit|resume|dissertation|production ecrite',
            'loupe' => 'grammaire|orthographe|conjugaison|vocabulaire|verbes?|accords?|lexique|lecture|textes?',
        ]],
        'anglais' => ['tour' => ['cabine', 'the', 'drapeau-uk', 'garde', 'abc'], 'titres' => [
            'bulles' => 'dialogues?|conversation|speaking|greetings?',
            'lettre' => 'letters?|e-?mails?',
            'cahier' => 'writing',
        ]],
        'espagnol' => ['tour' => ['guitare', 'moulin', 'cactus', 'maracas', 'abc'], 'titres' => [
            'bulles' => 'dialogues?|dialogos?|conversacion|conversation|saludos?|hablar',
            'lettre' => 'cartas?|lettres?',
        ]],
        'allemand' => ['tour' => ['chateau', 'bretzel', 'coucou', 'ours', 'abc'], 'titres' => [
            'bulles' => 'dialogues?|dialoge?|conversation|sprechen',
            'lettre' => 'briefe?|lettres?',
        ]],
        'histoire-geo' => ['tour' => ['boussole', 'carte', 'parchemin', 'montagne'], 'titres' => [
            'drapeau-ci' => 'cote d.ivoire|ivoirien(ne)?s?',
            'temple' => 'antiquite|antiques?|grece|grecs?|rome|romains?|athenes',
            'masque' => 'afrique|africaine?s?',
            'montagne' => 'reliefs?|climats?|milieux?|paysages?|montagnes?|vegetation',
            'ensemble' => 'populations?|demographie|demographique|migrations?|peuplement|peuples?',
            'boutique' => 'commerce|echanges|economie|economique',
            'carte' => 'cartes?|localisation|continents?|frontieres?|situation|croquis',
        ]],
        'edhc' => ['tour' => ['colombe', 'ensemble', 'drapeau-ci', 'urne'], 'titres' => [
            'feux' => 'route|routiere|code de la route',
            'urne' => 'votes?|elections?|electorale?|democratie',
            'coeur' => 'sante|sida|hygiene|maladies?',
            'plante' => 'environnement|nature|proprete',
            'drapeau-ci' => 'symboles?|nation|nationale?|republique|cote d.ivoire|hymne|drapeau',
            'colombe' => 'paix|conflits?|violences?|tolerance',
            'ensemble' => 'famille|solidarite|cohesion|enfants?|vivre ensemble|genre',
        ]],
        'philosophie' => ['tour' => ['ampoule', 'question', 'sablier', 'temple'], 'titres' => [
            'sablier' => 'temps|histoire|memoire',
            'ensemble' => 'autrui|societe|etat',
            'colombe' => 'liberte|paix',
            'question' => 'verite|conscience|inconscient|dissertation',
        ]],
        'mathematiques' => ['tour' => ['calculatrice', 'rapporteur', 'solides', 'courbe', 'des'], 'titres' => [
            'fraction' => 'fractions?|pourcentages?|rationnels?|proportions?|proportionnalite',
            'statistiques' => 'statistiques?|diagrammes?|moyennes?',
            'solides' => 'solides?|volumes?|espace|cubes?|pyramides?|cones?|spheres?|cylindres?|paves?',
            'courbe' => 'fonctions?|equations?|inequations?|droites?|derivees?|limites?|reperes?|polynomes?|vecteurs?',
            'rapporteur' => 'angles?|triangles?|cercles?|geometrie|thales|pythagore|trigonometrie|symetries?|quadrilateres?|perimetres?|aires?',
            'des' => 'nombres?|entiers?|decimaux|probabilites?|denombrement',
            'calculatrice' => 'calculs?|operations?|additions?|soustractions?|multiplications?|divisions?|puissances?|racines?',
        ]],
        'physique-chimie' => ['tour' => ['molecule', 'aimant', 'poids', 'thermometre', 'circuit'], 'titres' => [
            'circuit' => 'electricite|electriques?|circuits?|tension|courant|intensite|lampes?|piles?',
            'prisme' => 'lumiere|lumineuse?s?|optique|lentilles?|miroirs?|couleurs?',
            'aimant' => 'aimants?|magnetisme|magnetiques?|electroaimants?',
            'poids' => 'forces?|masses?|poids|mouvements?|vitesse|mecanique|pesanteur',
            'thermometre' => 'temperatures?|chaleur|fusion|ebullition|changements? d.etat',
            'molecule' => 'atomes?|molecules?|ions?|reactions?|combustions?|corps purs?|acides?|metaux|oxydation|organique',
        ]],
        'svt' => ['tour' => ['microscope', 'plante', 'papillon', 'cellule'], 'titres' => [
            'coeur' => 'coeur|sang|sanguine?|cardiaque',
            'volcan' => 'volcans?|volcanisme|seismes?|roches?|magma|tectonique',
            'adn' => 'adn|genes?|genetiques?|heredite|chromosomes?',
            'cellule' => 'cellules?|cellulaire|microbes?|bacteries?|virus|immunite|immunitaire',
            'plante' => 'plantes?|vegetaux|vegetale?s?|photosynthese|sols?|germination|agriculture',
            'papillon' => 'animaux|animale?s?|insectes?|biodiversite|especes?',
        ]],
        'eps' => ['tour' => ['chaussure', 'chrono', 'coupe', 'basket'], 'titres' => [
            'chrono' => 'courses?|vitesse|endurance|sprint|relais|athletisme',
            'basket' => 'basket(-?ball)?|hand(-?ball)?',
            'coupe' => 'competitions?|tournois?',
            'chaussure' => 'sauts?|gymnastique|echauffement',
        ]],
        'arts-plastiques' => ['tour' => ['pinceaux', 'cadre', 'couleurs', 'vase'], 'titres' => [
            'couleurs' => 'couleurs?|teintes?',
            'vase' => 'poterie|modelage|sculpture|motifs?',
            'cadre' => 'tableaux?|paysages?|perspective|portraits?|peinture',
            'pinceaux' => 'dessins?|crayons?',
        ]],
        'musique' => ['tour' => ['partition', 'balafon', 'micro', 'casque', 'guitare'], 'titres' => [
            'micro' => 'chants?|chansons?|hymne|voix|chorale',
            'balafon' => 'percussions?|balafon|instruments?',
            'casque' => 'ecoute|audition',
            'partition' => 'notes?|solfege|portee|rythmes?|gammes?|mesures?',
        ]],
        'informatique' => ['tour' => ['clavier', 'dossier', 'reseau', 'robot'], 'titres' => [
            'reseau' => 'reseaux?|internet|web',
            'robot' => 'algorithmes?|algorithmique|programmation|programmes?|robots?|robotique',
            'statistiques' => 'tableur|excel',
            'dossier' => 'fichiers?|dossiers?|windows',
            'clavier' => 'clavier|souris|ordinateurs?|materiel',
        ]],
        'economie' => ['tour' => ['tirelire', 'boutique', 'calculatrice', 'dossier'], 'titres' => [
            'tirelire' => 'epargne|budget|monnaie|banques?',
            'statistiques' => 'croissance|statistiques?',
            'calculatrice' => 'comptabilite|comptes?|bilan',
            'boutique' => 'marches?|commerce|entreprises?|ventes?|offre',
        ]],
    ];

    /**
     * Vignette de chaque leçon de la liste. Le tour suit l'ordre de création : une nouvelle leçon ne change
     * pas la vignette des anciennes, que l'élève a déjà repérées.
     *
     * @param  array<int, string>  $titres  identifiant de la leçon => titre
     * @return array<int, string> identifiant => vignette ; vide pour une matière sans dessin
     */
    public static function pour(string $matiere, array $titres): array
    {
        $jeu = self::VIGNETTES[IllustrationMatiere::pour($matiere) ?? ''] ?? null;
        if ($jeu === null) {
            return [];
        }
        ksort($titres);
        $vignettes = [];
        $rang = 0;
        foreach ($titres as $id => $titre) {
            $vignettes[$id] = self::duTitre($jeu['titres'], $titre) ?? $jeu['tour'][$rang++ % count($jeu['tour'])];
        }

        return $vignettes;
    }

    /** @return array<string, list<string>> dessin de matière => toutes ses vignettes */
    public static function parMatiere(): array
    {
        return array_map(fn (array $jeu) => array_values(array_unique([...$jeu['tour'], ...array_keys($jeu['titres'])])), self::VIGNETTES);
    }

    /** @param  array<string, string>  $motifs */
    private static function duTitre(array $motifs, string $titre): ?string
    {
        $texte = Str::lower(Str::ascii($titre));
        foreach ($motifs as $vignette => $motif) {
            if (preg_match('/\b('.$motif.')\b/', $texte) === 1) {
                return $vignette;
            }
        }

        return null;
    }
}
