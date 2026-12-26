import { cpSync } from 'node:fs';
import { resolve } from 'node:path';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

// Lecteur PDF de la bibliothèque : polices standard, décodeurs des scans (JBIG2, JPEG 2000) et profils
// de couleur de PDF.js, copiés à côté du bundle (public/build/pdfjs) et lus par resources/js/lecteur-pdf.js.
const ressourcesPdfJs = {
    name: 'talensys-ressources-pdfjs',
    apply: 'build',
    writeBundle(options) {
        for (const dossier of ['standard_fonts', 'cmaps', 'wasm', 'iccs']) {
            cpSync(resolve('node_modules/pdfjs-dist', dossier), resolve(options.dir, 'pdfjs', dossier), { recursive: true });
        }
    },
};

// Polices et icônes livrées avec l'application : aucune ressource externe (architecture §6).
export default defineConfig({
    plugins: [
        laravel({
            // lecteur.js : lecteur PDF du portail des familles, qui n'a pas le bundle de l'application ;
            // chrono.js : compte à rebours d'une interrogation en ligne, sur le portail aussi ;
            // forum.js : mise à jour de la conversation du forum, sur le portail élève ;
            // jeux.js : les jeux éducatifs, sur la page d'un jeu du portail élève.
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/lecteur.js', 'resources/js/chrono.js', 'resources/js/salle-reunion.js', 'resources/js/forum.js', 'resources/js/jeux.js'],
            refresh: true,
        }),
        tailwindcss(),
        ressourcesPdfJs,
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
