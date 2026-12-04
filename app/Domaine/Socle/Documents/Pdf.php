<?php

namespace App\Domaine\Socle\Documents;

use Barryvdh\DomPDF\Facade\Pdf as DomPdf;
use Illuminate\Support\Facades\File;

/**
 * Génération des PDF (architecture §6) : gabarits Blade de resources/views/pdf,
 * police Source Sans 3 embarquée, aucune ressource distante.
 */
final class Pdf
{
    /**
     * @param  array<string, mixed>  $donnees
     * @param  string|array<int, float>  $papier  « a4 », ou dimensions en points
     */
    public function depuisVue(string $vue, array $donnees, string $orientation = 'portrait', string|array $papier = 'a4', bool $numeroterPages = true): string
    {
        $polices = storage_path('fonts');
        File::ensureDirectoryExists($polices);

        $document = DomPdf::setOption([
            'fontDir' => $polices,
            'fontCache' => $polices,
            'chroot' => base_path(),
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            // Seuls les caractères utilisés sont embarqués : quelques dizaines de Ko au lieu de 400.
            'isFontSubsettingEnabled' => true,
            'defaultFont' => 'Source Sans 3',
            'dpi' => 96,
        ])
            ->loadView($vue, $donnees + ['police' => fn (string $fichier) => str_replace('\\', '/', resource_path('fonts/'.$fichier))])
            ->setPaper($papier, $orientation);

        // Le total des pages n'est connu qu'après le rendu : la numérotation est écrite ensuite.
        $dompdf = $document->getDomPDF();
        $dompdf->render();
        if (! $numeroterPages) {
            return (string) $dompdf->output();
        }
        $page = $dompdf->getCanvas();
        $police = $dompdf->getFontMetrics()->getFont('Source Sans 3');
        $largeur = $dompdf->getFontMetrics()->getTextWidth('Page 99 sur 99', $police, 8);
        $page->page_text($page->get_width() - 40 - $largeur, $page->get_height() - 30, 'Page {PAGE_NUM} sur {PAGE_COUNT}', $police, 8, [0.42, 0.46, 0.53]);

        return (string) $dompdf->output();
    }
}
