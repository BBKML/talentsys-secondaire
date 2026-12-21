<?php

namespace Tests\Unit;

use App\Domaine\Pedagogie\Support\IllustrationMatiere;
use App\Domaine\Pedagogie\Support\VignetteLecon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class VignetteLeconTest extends TestCase
{
    /** Toute matière dessinée a ses vignettes, toutes tracées dans le composant, et aucune ne reste sans emploi. */
    public function test_chaque_vignette_est_tracee_et_employee(): void
    {
        $vue = (string) file_get_contents(dirname(__DIR__, 2).'/resources/views/components/ui/vignette-lecon.blade.php');
        preg_match_all("/@case\('([\w-]+)'\)/", $vue, $tracees);
        $parMatiere = VignetteLecon::parMatiere();

        $this->assertEqualsCanonicalizing(IllustrationMatiere::dessins(), array_keys($parMatiere));
        $this->assertEqualsCanonicalizing(array_values(array_unique(array_merge(...array_values($parMatiere)))), $tracees[1]);
    }

    #[DataProvider('titres')]
    public function test_le_titre_choisit_la_vignette(string $matiere, string $titre, string $vignette): void
    {
        $this->assertSame([7 => $vignette], VignetteLecon::pour($matiere, [7 => $titre]));
    }

    /** @return array<string, array{string, string, string}> */
    public static function titres(): array
    {
        return [
            'fractions' => ['Mathématiques', 'Comparer des FRACTIONS', 'fraction'],
            'ligature' => ['SVT', 'Le cœur et le sang', 'coeur'],
            'accent' => ['Physique-Chimie', 'Circuit électrique', 'circuit'],
            'Côte d’Ivoire avant le relief' => ['Histoire-Géographie', 'Le relief de la Côte d’Ivoire', 'drapeau-ci'],
            'mot entier seulement' => ['SVT', 'Le sanglier', 'microscope'],
        ];
    }

    /** Titres muets : des objets différents à la suite, et une nouvelle leçon ne change pas les anciennes. */
    public function test_les_lecons_voisines_ont_des_vignettes_differentes(): void
    {
        $titres = [12 => 'Lesson 1: AN, A et THE', 15 => 'Lesson 1: Temps verbaux', 21 => 'Lesson 2'];
        $avant = VignetteLecon::pour('Anglais', $titres);
        $this->assertCount(3, array_unique($avant));
        $this->assertSame($avant, array_intersect_key(VignetteLecon::pour('Anglais', [30 => 'Lesson 3'] + $titres), $titres));
    }

    public function test_matiere_sans_dessin(): void
    {
        $this->assertSame([], VignetteLecon::pour('Agriculture pratique', [1 => 'Les outils']));
    }
}
