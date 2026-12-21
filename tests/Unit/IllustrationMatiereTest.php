<?php

namespace Tests\Unit;

use App\Domaine\Pedagogie\Support\IllustrationMatiere;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class IllustrationMatiereTest extends TestCase
{
    /** Toute matière enseignée du référentiel livré a son dessin ; la conduite, notée mais sans cours, n'en a pas. */
    public function test_chaque_matiere_livree_a_son_dessin(): void
    {
        /** @var array{matieres: list<array{libelle: string, nature: string}>} $referentiel */
        $referentiel = require dirname(__DIR__, 2).'/database/referentiels/cote-d-ivoire.php';
        $dessins = [];
        foreach ($referentiel['matieres'] as $matiere) {
            $dessin = IllustrationMatiere::pour($matiere['libelle']);
            if ($matiere['nature'] === 'conduite') {
                $this->assertNull($dessin);

                continue;
            }
            $this->assertNotNull($dessin, $matiere['libelle'].' : aucun dessin.');
            $dessins[] = $dessin;
        }
        $this->assertSame($dessins, array_unique($dessins), 'Deux matières livrées partagent le même dessin.');
    }

    /** Chaque dessin annoncé est tracé dans le composant, sur un fond déclaré dans le thème. */
    public function test_chaque_dessin_est_trace(): void
    {
        $vue = (string) file_get_contents(dirname(__DIR__, 2).'/resources/views/components/ui/illustration-matiere.blade.php');
        $css = (string) file_get_contents(dirname(__DIR__, 2).'/resources/css/app.css');
        preg_match_all("/@case\('([\w-]+)'\)/", $vue, $traces);
        $this->assertEqualsCanonicalizing(IllustrationMatiere::dessins(), $traces[1]);
        foreach (IllustrationMatiere::dessins() as $dessin) {
            $this->assertStringContainsString('--color-'.substr(IllustrationMatiere::fond($dessin), 3).':', $css);
        }
    }

    #[DataProvider('libelles')]
    public function test_le_dessin_suit_le_libelle(string $libelle, ?string $dessin): void
    {
        $this->assertSame($dessin, IllustrationMatiere::pour($libelle));
    }

    /** @return array<string, array{string, ?string}> */
    public static function libelles(): array
    {
        return [
            'matière ajoutée par l’établissement' => ['Anglais renforcé', 'anglais'],
            'sans accent, en majuscules' => ['MATHEMATIQUES', 'mathematiques'],
            'éducation physique avant physique' => ['Éducation physique', 'eps'],
            'sciences physiques' => ['Sciences physiques', 'physique-chimie'],
            'apostrophe droite' => ["Droits de l'homme", 'edhc'],
            'informatique' => ['TICE', 'informatique'],
            'dessin technique, pas un art' => ['Dessin technique', null],
            'inconnue' => ['Agriculture pratique', null],
        ];
    }

    public function test_sigle_d_une_matiere_sans_dessin(): void
    {
        $this->assertSame(['TM', 'BA', '·'], array_map(IllustrationMatiere::sigle(...), ['Travaux manuels', 'Baoulé', '']));
        $this->assertSame('bg-encre-50', IllustrationMatiere::fond(null));
    }
}
