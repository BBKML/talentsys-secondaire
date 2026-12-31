<?php

namespace Tests\Architecture;

use App\Domaine\Portail\Support\MenuPortail;
use PHPUnit\Framework\TestCase;

/**
 * S3-10 : règles du design system « Encre & Craie » (docs/design.md) vérifiées sur les vues.
 */
class DesignTest extends TestCase
{
    private static function racine(): string
    {
        return dirname(__DIR__, 2);
    }

    /** @return array<string, string> chemin relatif => contenu */
    private static function vues(string ...$dossiers): array
    {
        $vues = [];
        foreach ($dossiers as $dossier) {
            $iterateur = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::racine().'/resources/views/'.$dossier, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterateur as $fichier) {
                if (str_ends_with($fichier->getFilename(), '.blade.php')) {
                    $vues[str_replace([self::racine().'/', '\\'], ['', '/'], $fichier->getPathname())] = (string) file_get_contents($fichier->getPathname());
                }
            }
        }

        return $vues;
    }

    private static function ligne(string $contenu, int $position): int
    {
        return substr_count(substr($contenu, 0, $position), "\n") + 1;
    }

    public function test_aucun_style_en_ligne_dans_les_ecrans(): void
    {
        $fautifs = [];
        foreach (self::vues('livewire') as $chemin => $contenu) {
            preg_match_all('/\sstyle=/', $contenu, $trouves, PREG_OFFSET_CAPTURE);
            foreach ($trouves[0] as [, $position]) {
                $fautifs[] = $chemin.':'.self::ligne($contenu, $position);
            }
        }

        $this->assertSame([], $fautifs, "Style en ligne interdit dans les écrans : utilitaires Tailwind ou composant x-ui.\n".implode("\n", $fautifs));
    }

    public function test_aucun_texte_d_ecran_sous_14_px(): void
    {
        $fautifs = [];
        foreach (self::vues('livewire', 'components', 'layouts') as $chemin => $contenu) {
            preg_match_all('/\btext-(xs|\[(?:[0-9]|1[0-3])(?:\.\d+)?px\])(?![\w-])/', $contenu, $trouves, PREG_OFFSET_CAPTURE);
            foreach ($trouves[0] as [$classe, $position]) {
                $fautifs[] = $chemin.':'.self::ligne($contenu, $position).' '.$classe;
            }
        }

        $this->assertSame([], $fautifs, "Texte de 14 px minimum (text-sm) :\n".implode("\n", $fautifs));
    }

    /** Écrans, composants et gabarits (les PDF et pages imprimables ont leur propre CSS). */
    private const DOSSIERS_ECRANS = ['livewire', 'components', 'layouts', 'portail', 'errors', 'bibliotheque', 'vitrine'];

    /** @return array<string, string> */
    private static function vuesEcrans(): array
    {
        return array_filter(self::vues(...self::DOSSIERS_ECRANS), fn (string $chemin) => ! str_contains($chemin, '/components/pdf/'), ARRAY_FILTER_USE_KEY)
            + ['resources/views/verification.blade.php' => (string) file_get_contents(self::racine().'/resources/views/verification.blade.php')];
    }

    /** Lot 2 du design : six crans de taille au-dessus de text-sm, déclarés dans le thème (docs/design.md). */
    public function test_les_tailles_de_texte_suivent_l_echelle(): void
    {
        // Page d'accueil publique et pages de connexion (maquette approuvée par le client le 30/12/2026) : nom de
        // l'établissement, accroche et « Connexion » en titres d'affiche, mise en page éditoriale assumée.
        $exceptions = [
            'resources/views/vitrine/bienvenue.blade.php' => ['text-[34px]', 'text-5xl', 'text-xl', 'text-2xl'],
            'resources/views/layouts/invite.blade.php' => ['text-5xl', 'text-4xl'],
            'resources/views/livewire/comptes/connexion.blade.php' => ['text-3xl', 'text-4xl'],
        ];
        $fautifs = [];
        foreach (self::vuesEcrans() as $chemin => $contenu) {
            preg_match_all('/(?<![\w-])text-(base|lg|[2-9]?xl|\[\d+(?:\.\d+)?(?:px|rem|em)\])(?![\w\]-])/', $contenu, $trouves, PREG_OFFSET_CAPTURE);
            foreach ($trouves[0] as [$classe, $position]) {
                if (! in_array($classe, $exceptions[$chemin] ?? [], true)) {
                    $fautifs[] = $chemin.':'.self::ligne($contenu, $position).' '.$classe;
                }
            }
        }

        $this->assertSame([], $fautifs, "Taille hors échelle : text-sm, text-courant, text-intertitre, text-fenetre, text-valeur, text-chiffre ou text-titre.\n".implode("\n", $fautifs));
    }

    /** Lot 2 du design : trois arrondis (champ, panneau, fenêtre) et le cercle ; « rounded-bouton » n'existait pas. */
    public function test_les_arrondis_suivent_les_trois_jetons(): void
    {
        $fautifs = [];
        foreach (self::vuesEcrans() as $chemin => $contenu) {
            preg_match_all('/(?<![\w-])rounded(?:-(?:[trblse]{1,2}|ss|se|ee|es))?(?:-([\w\[\].]+))?(?![\w\]-])/', $contenu, $trouves, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
            foreach ($trouves as $trouve) {
                if (! in_array($trouve[1][0] ?? '', ['champ', 'panneau', 'fenetre', 'full', 'none'], true)) {
                    $fautifs[] = $chemin.':'.self::ligne($contenu, $trouve[0][1]).' '.$trouve[0][0];
                }
            }
        }

        $this->assertSame([], $fautifs, "Arrondi hors jetons : rounded-champ (dans un bloc), rounded-panneau (bloc), rounded-fenetre, rounded-full.\n".implode("\n", $fautifs));
    }

    /**
     * Un bouton sans texte visible n'est admis que pour fermer, ouvrir un menu ou imprimer (icône de
     * l'imprimante, décision du client du 14/12/2026), avec un aria-label.
     */
    public function test_les_boutons_d_action_ont_un_libelle_visible(): void
    {
        $fautifs = [];
        foreach (self::vues('livewire', 'components', 'layouts', 'bibliotheque') as $chemin => $contenu) {
            preg_match_all('/<(button|x-ui\.bouton)\b((?:[^>"]|"[^"]*")*)>(.*?)<\/\1>/s', $contenu, $boutons, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            foreach ($boutons as $bouton) {
                $attributs = $bouton[2][0];
                $texte = preg_replace('/\s+/', '', strip_tags((string) preg_replace('/<x-ui\.icone[^>]*\/>|<svg.*?<\/svg>/s', '', $bouton[3][0])));
                if ($texte !== '' || str_contains($attributs, 'x-text') || str_contains($bouton[3][0], 'x-text')) {
                    continue;
                }
                if (! preg_match('/aria-label="[^"]*(Fermer|menu|Imprimer)[^"]*"/i', $attributs)) {
                    $fautifs[] = $chemin.':'.self::ligne($contenu, $bouton[0][1]);
                }
            }
        }

        $this->assertSame([], $fautifs, "Bouton à icône seule hors « Fermer », menus et « Imprimer » : ajoutez un libellé visible.\n".implode("\n", $fautifs));
    }

    /**
     * Demande du 23/12/2026 : partout où l'on coche plusieurs éléments (une case par tour de boucle), « Tout cocher »
     * et « Tout décocher » (composant x-ui.tout-cocher, dans une zone data-cases de la même vue). Ne sont pas des
     * listes : les interrupteurs des modules (chacun s'active à part, avec ses conséquences) et, à l'inscription,
     * la case propre à chaque responsable.
     */
    public function test_les_listes_de_cases_se_cochent_d_un_coup(): void
    {
        $exceptions = ['resources/views/livewire/parametres/modules.blade.php', 'resources/views/livewire/inscriptions/nouvelle.blade.php'];
        $fautifs = [];
        foreach (self::vues('livewire') as $chemin => $contenu) {
            if (str_contains($contenu, 'x-ui.tout-cocher')) {
                if (! str_contains($contenu, 'data-cases')) {
                    $fautifs[] = $chemin.' : x-ui.tout-cocher sans zone data-cases';
                }

                continue;
            }
            if (in_array($chemin, $exceptions, true)) {
                continue;
            }
            $profondeur = 0;
            foreach (explode("\n", $contenu) as $numero => $ligne) {
                $profondeur += preg_match_all('/@(foreach|forelse)\b/', $ligne);
                if ($profondeur > 0 && str_contains($ligne, 'type="checkbox"')) {
                    $fautifs[] = $chemin.':'.($numero + 1);
                    break;
                }
                $profondeur -= preg_match_all('/@(endforeach|endforelse)\b/', $ligne);
            }
        }

        $this->assertSame([], $fautifs, "Liste de cases sans « Tout cocher / Tout décocher » : ajoutez <x-ui.tout-cocher /> et data-cases.\n".implode("\n", $fautifs));
    }

    /** WCAG AA : 4,5:1 pour les couleurs de texte du thème sur les fonds où elles s'emploient. */
    public function test_les_couleurs_de_texte_respectent_le_contraste_aa(): void
    {
        $css = (string) file_get_contents(self::racine().'/resources/css/app.css');
        // Les jetons du thème seulement : le menu coloré redéfinit des teintes pour sa propre zone.
        preg_match('/@theme\s*\{(.*?)\n\}/s', $css, $theme);
        preg_match_all('/--color-([\w-]+):\s*(#[0-9a-f]{6});/i', $theme[1] ?? '', $jetons);
        $couleurs = array_combine($jetons[1], $jetons[2]) + ['blanc' => '#ffffff'];

        $paires = [
            ['texte', 'blanc'], ['texte', 'fond'], ['texte-2', 'blanc'], ['texte-2', 'fond'], ['texte-2', 'discret'], ['texte-2', 'survol'],
            ['texte-3', 'blanc'], ['texte-3', 'fond'], ['texte-3', 'discret'], ['texte-3', 'survol'],
            ['encre-700', 'blanc'], ['encre-700', 'encre-50'], ['encre-600', 'blanc'], ['blanc', 'encre-600'],
            ['succes', 'succes-fond'], ['succes', 'blanc'], ['attention', 'attention-fond'], ['attention', 'blanc'],
            ['erreur', 'erreur-fond'], ['erreur', 'blanc'], ['blanc', 'erreur'], ['ocre-700', 'ocre-50'],
        ];
        // Fonds des illustrations de matière : le nom de l'élève et le titre s'écrivent dessus ; leur
        // encre (« -fonce ») aussi, et sur le blanc (chiffres de la page Groupe).
        foreach (array_filter(array_keys($couleurs), fn (string $c) => preg_match('/^matiere-[a-z]+$/', $c) === 1) as $fond) {
            array_push($paires, ['texte', $fond], ['texte-2', $fond]);
            if (isset($couleurs[$fond.'-fonce'])) {
                array_push($paires, [$fond.'-fonce', $fond], [$fond.'-fonce', 'blanc'], [$fond.'-fonce', 'fond']);
            }
            // Tuiles colorées des accueils : un chiffre en attention ou en erreur, un lien en encre, s'y posent.
            array_push($paires, ['attention', $fond], ['erreur', $fond], ['encre-700', $fond]);
        }
        // Teintes pleines (28/12/2026) : tuiles et bandeaux de couleur, texte blanc dessus.
        $pleines = array_filter(array_keys($couleurs), fn (string $c) => str_ends_with($c, '-plein'));
        $this->assertCount(6, $pleines, 'Chaque fond de matière a sa teinte pleine.');
        foreach ($pleines as $pleine) {
            $paires[] = ['blanc', $pleine];
        }
        // Habillage des écrans intérieurs : ses textes, sur le blanc et sur les fonds scolaires des espaces.
        preg_match('/\.habillage\s*\{(.*?)\n\}/s', $css, $habillage);
        preg_match_all('/--color-([\w-]+):\s*(#[0-9a-f]{6});/i', explode('.menu-colore', $habillage[1] ?? '')[0], $jetonsInternes);
        foreach (array_combine($jetonsInternes[1], $jetonsInternes[2]) as $nom => $hex) {
            $couleurs['interieur-'.$nom] = $hex;
        }
        preg_match_all('/@utility fond-(\w+) \{\s*background: (#[0-9a-f]{6}) url/i', $css, $fonds);
        $this->assertCount(4, $fonds[1], 'Un fond de page par espace.');
        foreach (array_combine($fonds[1], $fonds[2]) as $nom => $hex) {
            $couleurs['page-'.$nom] = $hex;
        }
        foreach (['texte', 'texte-2', 'texte-3'] as $texte) {
            foreach (['blanc', 'interieur-discret', 'interieur-survol', ...array_map(fn (string $f) => 'page-'.$f, $fonds[1])] as $fond) {
                $paires[] = ['interieur-'.$texte, $fond];
            }
        }
        $this->assertCount(6, array_filter(array_keys($couleurs), fn (string $c) => str_ends_with($c, '-fonce')), 'Chaque fond de matière a son encre.');
        $faibles = [];
        foreach ($paires as [$texte, $fond]) {
            $rapport = self::contraste($couleurs[$texte], $couleurs[$fond]);
            if ($rapport < 4.5) {
                $faibles[] = sprintf('%s sur %s : %.2f', $texte, $fond, $rapport);
            }
        }

        $this->assertSame([], $faibles);
    }

    /** Initiales d'une seule couleur (encre) : aucune teinte n'est choisie selon le sexe de l'élève. */
    public function test_aucune_couleur_selon_le_sexe(): void
    {
        $fautifs = [];
        foreach (self::vuesEcrans() as $chemin => $contenu) {
            if (preg_match_all('/(?:sexe\s*===?\s*\'[FM]\'|\$feminin)\s*\?\s*\'[^\']*\b(?:bg|text|ring|border)-/', $contenu, $trouves, PREG_OFFSET_CAPTURE)) {
                foreach ($trouves[0] as [$texte, $position]) {
                    $fautifs[] = $chemin.':'.self::ligne($contenu, $position).'  '.$texte;
                }
            }
        }

        $this->assertSame([], $fautifs, "Couleur choisie selon le sexe : les initiales s'écrivent en encre pour tous.\n".implode("\n", $fautifs));
        $this->assertStringNotContainsString('couleurs', self::vues('components/ui')['resources/views/components/ui/photo-eleve.blade.php']);
    }

    /** Une icône par écran du menu, et une par rubrique du portail ; « livre » reste le logo de TalentSys. */
    public function test_chaque_ecran_du_menu_a_son_icone(): void
    {
        $ecrans = [];
        $premiereRoute = [];
        foreach (require self::racine().'/config/talensys/menus.php' as $entree) {
            // Deux entrées vers le même écran (deux permissions) ou du même nom (« Annonces » : publier,
            // lire) n'en font qu'une dans le menu.
            $premiereRoute[$entree['libelle']] ??= $entree['route'];
            $ecrans[$entree['icone']][$premiereRoute[$entree['libelle']]] = $entree['libelle'];
        }
        $partagees = array_map(fn (array $libelles) => implode(', ', $libelles), array_filter($ecrans, fn (array $libelles) => count($libelles) > 1));

        $this->assertSame([], $partagees, 'Icône partagée par plusieurs écrans du menu.');
        $this->assertArrayNotHasKey('livre', $ecrans, '« livre » est le logo de TalentSys.');

        // Une tuile de l'accueil qui reprend l'icône d'un écran du menu mène à cet écran.
        $routes = array_map(fn (array $libelles) => array_key_first($libelles), $ecrans);
        // Une entrée à deux onglets (« Notes des classes ») : la tuile peut ouvrir le second.
        $couvertes = array_column(require self::racine().'/config/talensys/menus.php', 'couvre', 'route');
        $fautives = [];
        foreach (self::tuiles() as $tuile) {
            $route = $routes[$tuile['icone']] ?? null;
            if ($route !== null && $tuile['route'] !== ($couvertes[$route] ?? null) && $tuile['route'] !== $route && ! str_starts_with($tuile['route'], $route.'.')) {
                $fautives[] = $tuile['libelle'].' : icône de l’écran « '.$ecrans[$tuile['icone']][$route].' »';
            }
        }
        $this->assertSame([], $fautives, 'Tuile de l’accueil avec l’icône d’un autre écran.');

        $portail = array_merge(['accueil', 'bibliotheque', 'discussion'], array_column(MenuPortail::RUBRIQUES, 1));
        $this->assertSame($portail, array_values(array_unique($portail)), 'Icône partagée par deux rubriques du portail.');
    }

    /**
     * « livre » est le logo de TalentSys (et celui d'un campus sans logo) et l'icône des livres de la
     * bibliothèque : nulle part ailleurs, partiels du portail compris (critique de design du 19/12/2026 :
     * les devoirs l'empruntaient).
     */
    public function test_l_icone_livre_reste_le_logo(): void
    {
        $permises = ['layouts/', 'errors/', 'vitrine/', 'verification.blade.php', 'components/bibliotheque/',
            'livewire/groupe/campus.blade.php', 'livewire/groupe/choix-etablissement.blade.php', 'livewire/parametres/etablissement.blade.php'];
        $fautives = [];
        foreach (self::vues('') as $chemin => $contenu) {
            $relatif = substr($chemin, strlen('resources/views/'));
            if (preg_match('/<x-ui\.icone\s[^>]*nom="livre"/', $contenu) !== 1 || str_starts_with($relatif, 'pdf/')) {
                continue;
            }
            if (! collect($permises)->contains(fn (string $permise) => str_starts_with($relatif, $permise))) {
                $fautives[] = $chemin;
            }
        }

        $this->assertSame([], $fautives, '« livre » est réservé au logo et aux livres de la bibliothèque.');
    }

    /** Toute icône nommée par un menu, une tâche de l'accueil ou le portail est dessinée dans x-ui.icone. */
    public function test_les_icones_des_menus_existent(): void
    {
        preg_match_all("/@case\('([a-z-]+)'\)/", (string) file_get_contents(self::racine().'/resources/views/components/ui/icone.blade.php'), $dessinees);
        $nommees = array_merge(array_column(require self::racine().'/config/talensys/menus.php', 'icone'), array_column(MenuPortail::RUBRIQUES, 1),
            array_column(self::tuiles(), 'icone'));

        $this->assertSame([], array_values(array_diff(array_unique($nommees), $dessinees[1])));
    }

    /**
     * Tuiles de l'accueil (config/talensys/taches.php), tous rôles confondus.
     *
     * @return list<array{libelle: string, route: string, icone: string}>
     */
    private static function tuiles(): array
    {
        $tuiles = [];
        $parcourir = function (array $noeud) use (&$parcourir, &$tuiles): void {
            if (isset($noeud['icone'], $noeud['route'])) {
                $tuiles[] = $noeud;

                return;
            }
            foreach ($noeud as $enfant) {
                if (is_array($enfant)) {
                    $parcourir($enfant);
                }
            }
        };
        $parcourir(require self::racine().'/config/talensys/taches.php');

        return $tuiles;
    }

    private static function contraste(string $a, string $b): float
    {
        $luminance = function (string $hex): float {
            $canaux = array_map(fn ($i) => hexdec(substr($hex, $i, 2)) / 255, [1, 3, 5]);
            $canaux = array_map(fn ($c) => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4, $canaux);

            return 0.2126 * $canaux[0] + 0.7152 * $canaux[1] + 0.0722 * $canaux[2];
        };
        [$clair, $sombre] = [max($luminance($a), $luminance($b)), min($luminance($a), $luminance($b))];

        return ($clair + 0.05) / ($sombre + 0.05);
    }
}
