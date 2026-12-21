// Construit les PDF du guide d'utilisation à partir des fiches Markdown de docs/guide-utilisateur/.
//
//   node scripts/guide/construire.mjs      (ou npm run guide:pdf)
//
// Produit :
//   docs/guide-utilisateur/Guide-TalentSys-Secondaire-v1.3.pdf   (guide complet)
//   docs/guide-utilisateur/Guide-<Rôle>.pdf                       (fiches utiles à chaque rôle)
//
// Chaque fiche commence par un en-tête « --- titre / roles --- ». « roles: tous » la met dans tous les
// guides par rôle. Mise en page : A4, page de couverture, sommaire cliquable avec numéros de page,
// une fiche par page, en-tête (titre de la partie) et pied de page (numéro) ajoutés après coup.
// Les numéros du sommaire sont trouvés en deux passes : des repères invisibles placés au début de
// chaque fiche sont relus dans le PDF de la première passe.

import { existsSync, mkdirSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { basename, join } from 'node:path';
import { pathToFileURL } from 'node:url';
import { marked } from 'marked';
import { PDFDocument, StandardFonts, rgb } from 'pdf-lib';
import { chromium } from 'playwright-core';
import { RACINE, REGLAGES, ecrireImage } from './outils.mjs';

const GUIDE = join(RACINE, 'docs', 'guide-utilisateur');
const VERSION = '1.3';

export const PARTIES = [
    { id: 'partie-0', numero: '0', titre: 'Prise en main' },
    { id: 'partie-1', numero: '1', titre: 'Configurer l’établissement' },
    { id: 'partie-2', numero: '2', titre: 'La rentrée' },
    { id: 'partie-3', numero: '3', titre: 'La vie quotidienne' },
    { id: 'partie-4', numero: '4', titre: 'Les évaluations' },
    { id: 'partie-5', numero: '5', titre: 'La fin de période' },
    { id: 'partie-6', numero: '6', titre: 'La fin d’année' },
    { id: 'partie-7', numero: '7', titre: 'Le portail des familles' },
    { id: 'partie-8', numero: '8', titre: 'Les modules complémentaires' },
    { id: 'annexes', numero: 'A', titre: 'Annexes' },
];

export const ROLES = {
    secretaire: { libelle: 'Secrétaire', fichier: 'Guide-Secretaire.pdf' },
    caissier: { libelle: 'Caissier', fichier: 'Guide-Caissier.pdf' },
    comptable: { libelle: 'Comptable', fichier: 'Guide-Comptable.pdf' },
    enseignant: { libelle: 'Enseignant', fichier: 'Guide-Enseignant.pdf' },
    educateur: { libelle: 'Éducateur', fichier: 'Guide-Educateur.pdf' },
    censeur: { libelle: 'Censeur', fichier: 'Guide-Censeur.pdf' },
    directeur: { libelle: 'Directeur', fichier: 'Guide-Directeur.pdf' },
    administrateur: { libelle: 'Administrateur', fichier: 'Guide-Administrateur.pdf' },
    parent: { libelle: 'Parent', fichier: 'Guide-Parent.pdf' },
};

/** Lit toutes les fiches, partie par partie, dans l'ordre de leur numéro. */
export function lireFiches() {
    const parties = [];
    for (const partie of PARTIES) {
        const dossier = join(GUIDE, partie.id);
        if (!existsSync(dossier)) continue;
        const fiches = readdirSync(dossier).filter((f) => f.endsWith('.md')).sort().map((fichier) => {
            const brut = readFileSync(join(dossier, fichier), 'utf8').replace(/\r\n/g, '\n');
            const entete = brut.match(/^---\n([\s\S]*?)\n---\n/);
            const meta = Object.fromEntries((entete?.[1] ?? '').split('\n').filter(Boolean).map((l) => {
                const i = l.indexOf(':');
                return [l.slice(0, i).trim(), l.slice(i + 1).trim()];
            }));
            const numero = fichier.match(/^([0-9A]+-\d+)/)[1];
            return {
                numero,
                fichier,
                titre: meta.titre ?? fichier,
                roles: (meta.roles ?? 'tous').split(',').map((r) => r.trim()),
                corps: entete ? brut.slice(entete[0].length) : brut,
            };
        });
        if (fiches.length) parties.push({ ...partie, fiches });
    }
    return parties;
}

const echapper = (t) => t.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

/** Espaces insécables du français : un guillemet, un deux-points ou un point d'interrogation ne passe jamais seul à la ligne (« ![ » est une image). */
const insecables = (texte) => texte.replace(/« /g, '«\u00a0').replace(/ (?=[»;?]|!(?!\[)|:(?![-:]))/g, '\u00a0');

/** Markdown d'une fiche → HTML prêt pour l'impression. */
function ficheEnHtml(fiche, partie, numerosPresents) {
    let html = marked.parse(insecables(fiche.corps));
    // Images : chemins absolus ; une image seule dans son paragraphe devient une figure.
    html = html.replace(/src="\.\.\/images\/([^"]+)"/g, (_t, chemin) => `src="${pathToFileURL(join(GUIDE, 'images', chemin)).href}"`);
    html = html.replace(/<p>(<img [^>]+>)<\/p>/g, '<figure>$1</figure>');
    // Renvois vers une autre fiche : lien interne si elle est dans ce PDF, sinon simple texte.
    html = html.replace(/<a href="(?:\.\.\/[^/"]+\/)?([0-9A]+-\d+)[^"]*\.md">([\s\S]*?)<\/a>/g, (_t, numero, texte) =>
        numerosPresents.has(numero) ? `<a href="#fiche-${numero}">${texte}</a>` : texte);
    // Encadrés « Attention » et « Astuce ».
    html = html.replace(/<h2>⚠️ Attention<\/h2>([\s\S]*?)(?=<h2|$)/, '<section class="encadre attention"><h2><span class="pictogramme">!</span>Attention</h2>$1</section>');
    html = html.replace(/<h2>💡 Astuce<\/h2>([\s\S]*?)(?=<h2|$)/, '<section class="encadre astuce"><h2><span class="pictogramme">+</span>Astuce</h2>$1</section>');
    // Titre : ancre et repère invisible (relu pour numéroter le sommaire).
    html = html.replace(/<h1>([\s\S]*?)<\/h1>/, `<h1 id="fiche-${fiche.numero}"><span class="repere">§F${fiche.numero}§</span>$1</h1>`);
    return `<article class="fiche" data-partie="${partie.numero}">${html}</article>`;
}

function css() {
    const police = (graisse, style) => pathToFileURL(join(RACINE, 'node_modules', '@fontsource', 'source-sans-3', 'files', `source-sans-3-latin-${graisse}-${style}.woff2`)).href;
    const faces = [[400, 'normal'], [400, 'italic'], [600, 'normal'], [700, 'normal']]
        .map(([g, s]) => `@font-face{font-family:"Source Sans 3";font-weight:${g};font-style:${s};src:url(${police(g, s)}) format("woff2")}`).join('\n');
    return `${faces}
    @page { size: A4; margin: 22mm 17mm 20mm 17mm; }
    * { box-sizing: border-box; }
    html { font-family: "Source Sans 3", Arial, sans-serif; font-size: 11.5pt; color: #111; line-height: 1.45; }
    body { margin: 0; }
    .repere { color: #fff; font-size: 1px; }
    h1 { font-size: 21pt; line-height: 1.15; margin: 0 0 4mm; color: #0f2b5c; border-bottom: 2.5pt solid #0f2b5c; padding-bottom: 2mm; }
    h2 { font-size: 14pt; margin: 6mm 0 2mm; color: #0f2b5c; break-after: avoid; }
    p, li { margin: 1.5mm 0; }
    ol, ul { padding-left: 7mm; margin: 2mm 0; }
    ol > li { margin: 2.5mm 0; }
    ol > li::marker { font-weight: 700; color: #0f2b5c; }
    strong { font-weight: 700; }
    a { color: #0f2b5c; }
    figure { margin: 2.5mm 0 3.5mm; break-inside: avoid; text-align: left; }
    img { max-width: 100%; height: auto; }
    figure img { max-width: 100%; height: auto; border: 0.75pt solid #777; border-radius: 2mm; }
    .fiche { break-before: page; }
    .encadre { border: 1.2pt solid #222; border-left-width: 5pt; border-radius: 2mm; padding: 1mm 4mm 2mm; margin: 5mm 0; break-inside: avoid; }
    .encadre h2 { margin-top: 2mm; display: flex; align-items: center; gap: 2.5mm; color: #111; }
    .encadre.attention { background: #fdf1ef; border-color: #9b1c1c; }
    .encadre.astuce { background: #eef3fb; border-color: #0f2b5c; border-style: solid dashed dashed solid; }
    .pictogramme { display: inline-flex; align-items: center; justify-content: center; width: 7mm; height: 7mm; border-radius: 50%; background: #111; color: #fff; font-size: 12pt; font-weight: 700; }
    .attention .pictogramme { background: #9b1c1c; }
    .avertissement-paie { border: 2pt solid #111; padding: 3mm 4mm; font-weight: 700; }
    /* Couverture */
    .couverture { height: 250mm; display: flex; flex-direction: column; justify-content: center; align-items: flex-start; gap: 6mm; padding: 0 6mm; }
    .couverture .logo { width: 45mm; height: 45mm; max-width: none; border-radius: 6mm; }
    .couverture .produit { font-size: 30pt; font-weight: 700; color: #0f2b5c; line-height: 1.1; }
    .couverture .produit span { font-weight: 400; color: #333; }
    .couverture .titre { font-size: 22pt; font-weight: 600; border-top: 3pt solid #0f2b5c; padding-top: 5mm; margin-top: 4mm; }
    .couverture .public { font-size: 15pt; }
    .couverture .version { font-size: 13pt; color: #333; }
    /* Sommaire */
    .sommaire { break-before: page; }
    .sommaire h1 { margin-bottom: 6mm; }
    .sommaire h2 { font-size: 12.5pt; margin: 5mm 0 1.5mm; }
    .sommaire a { display: flex; align-items: baseline; gap: 2mm; text-decoration: none; color: #111; padding: 0.8mm 0; }
    .sommaire .num { width: 12mm; font-weight: 700; color: #0f2b5c; }
    .sommaire .points { flex: 1; border-bottom: 1pt dotted #666; transform: translateY(-1mm); }
    .sommaire .page { width: 9mm; text-align: right; font-variant-numeric: tabular-nums; }
    /* Page de partie */
    .partie { break-before: page; padding-top: 60mm; }
    .partie .surtitre { font-size: 14pt; letter-spacing: 1pt; text-transform: uppercase; color: #333; }
    .partie h1 { font-size: 30pt; border: 0; }
    .partie ul { list-style: none; padding: 0; font-size: 12.5pt; }
    .partie li { padding: 1.2mm 0; border-bottom: 0.5pt solid #bbb; }
    `;
}

/** Logo de TalentSys (docs/guide-utilisateur/logo-talensys.jpg), intégré à la couverture. */
function logo() {
    const image = readFileSync(join(GUIDE, 'logo-talensys.jpg')).toString('base64');
    return `<img class="logo" src="data:image/jpeg;base64,${image}" alt="TalentSys">`;
}

/** Document HTML complet ; `pages` : numéro de page de chaque fiche (null à la première passe). */
function documentHtml(parties, { titre, public: lecteurs }, pages) {
    const presents = new Set(parties.flatMap((p) => p.fiches.map((f) => f.numero)));
    const page = (numero) => (pages?.get(numero) ?? '00');
    const sommaire = parties.map((p) => `<h2>${p.numero === 'A' ? '' : `Partie ${p.numero} — `}${echapper(p.titre)}</h2>`
        + p.fiches.map((f) => `<a href="#fiche-${f.numero}"><span class="num">${f.numero}</span><span>${echapper(f.titre)}</span><span class="points"></span><span class="page">${page(f.numero)}</span></a>`).join('')).join('');
    const corps = parties.map((p) => `<section class="partie"><div class="surtitre">${p.numero === 'A' ? 'Annexes' : `Partie ${p.numero}`}</div><h1><span class="repere">§P${p.numero}§</span>${echapper(p.titre)}</h1>`
        + `<ul>${p.fiches.map((f) => `<li>${f.numero} · ${echapper(f.titre)}</li>`).join('')}</ul></section>`
        + p.fiches.map((f) => ficheEnHtml(f, p, presents)).join('')).join('');
    const date = new Intl.DateTimeFormat('fr-FR', { month: 'long', year: 'numeric' }).format(new Date());
    return `<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><title>${echapper(titre)}</title><style>${css()}</style></head><body>
    <section class="couverture">${logo()}<div class="produit">TalentSys <span>Secondaire</span></div>
    <div class="titre">${echapper(titre)}</div><div class="public">${echapper(lecteurs)}</div>
    <div class="version">Version ${VERSION} · ${date}</div></section>
    <section class="sommaire"><h1><span class="repere">§S§</span>Sommaire</h1>${sommaire}</section>
    ${corps}</body></html>`;
}

/** Repères (§F0-01§, §P0§, §S§) → numéro de page (1 = couverture). */
async function lireReperes(pdf) {
    const pdfjs = await import('pdfjs-dist/legacy/build/pdf.mjs');
    const document = await pdfjs.getDocument({ data: new Uint8Array(pdf), useSystemFonts: false, isEvalSupported: false }).promise;
    const reperes = new Map();
    for (let i = 1; i <= document.numPages; i++) {
        const texte = (await (await document.getPage(i)).getTextContent()).items.map((e) => e.str).join('');
        for (const [, cle] of texte.matchAll(/§([^§]+)§/g)) if (!reperes.has(cle)) reperes.set(cle, i);
    }
    return { reperes, total: document.numPages };
}

async function imprimer(navigateur, html, nom) {
    // Un fichier de travail par guide : deux guides se construisent en même temps.
    const fichier = join(REGLAGES.stockage, `construction-${nom}.html`);
    mkdirSync(REGLAGES.stockage, { recursive: true });
    writeFileSync(fichier, html);
    const page = await navigateur.newPage();
    await page.goto(pathToFileURL(fichier).href, { waitUntil: 'load' });
    await page.evaluate(() => document.fonts.ready);
    // Captures à l'échelle : 1 px d'écran = 0,22 mm sur le papier (texte de 15 px ≈ 9 pt, lisible imprimé),
    // dans la limite de la largeur utile (176 mm) et d'une hauteur de 130 mm, sans déformer l'image.
    // Les captures de téléphone (nom en « -telephone ») sont prises en densité 2, les autres en 1,5.
    await page.evaluate(() => {
        for (const image of document.querySelectorAll('figure img')) {
            const densite = /-telephone\.png$/.test(image.src) ? 2 : 1.5;
            const largeur = Math.min((image.naturalWidth / densite) * 0.22, 176, 130 * image.naturalWidth / image.naturalHeight);
            image.style.width = `${largeur}mm`;
        }
    });
    const pdf = await page.pdf({ format: 'A4', printBackground: true, preferCSSPageSize: true });
    await page.close();
    rmSync(fichier, { force: true });
    return pdf;
}

/** En-tête (titre de la partie) et pied de page (numéro) sur toutes les pages sauf la couverture. */
async function tamponner(pdf, reperes, parties) {
    const document = await PDFDocument.load(pdf);
    const police = await document.embedFont(StandardFonts.Helvetica);
    const gras = await document.embedFont(StandardFonts.HelveticaBold);
    const debutsParties = parties.map((p) => ({ page: reperes.get(`P${p.numero}`), titre: p.numero === 'A' ? 'Annexes' : `Partie ${p.numero} - ${p.titre}` }))
        .filter((p) => p.page).sort((a, b) => a.page - b.page);
    const pages = document.getPages();
    const gris = rgb(0.25, 0.25, 0.25);
    pages.forEach((page, index) => {
        const numero = index + 1;
        if (numero === 1) return;
        const { width, height } = page.getSize();
        const partie = [...debutsParties].reverse().find((p) => p.page <= numero);
        const enTete = partie ? partie.titre : 'Sommaire';
        page.drawText(`TalentSys Secondaire ${VERSION} - Guide d'utilisation`, { x: 48, y: height - 38, size: 8.5, font: police, color: gris });
        const largeur = gras.widthOfTextAtSize(enTete, 8.5);
        page.drawText(enTete, { x: width - 48 - largeur, y: height - 38, size: 8.5, font: gras, color: gris });
        page.drawLine({ start: { x: 48, y: height - 44 }, end: { x: width - 48, y: height - 44 }, thickness: 0.5, color: gris });
        const pied = `Page ${numero} / ${pages.length}`;
        page.drawText(pied, { x: (width - police.widthOfTextAtSize(pied, 9)) / 2, y: 28, size: 9, font: police, color: gris });
    });
    return Buffer.from(await document.save());
}

/** Construit un PDF : deux passes pour le sommaire, puis en-têtes et pieds de page. */
export async function construire(navigateur, parties, options, sortie) {
    let pages = null;
    let pdf;
    let reperes;
    for (let passe = 0; passe < 3; passe++) {
        pdf = await imprimer(navigateur, documentHtml(parties, options, pages), basename(sortie, '.pdf'));
        ({ reperes } = await lireReperes(pdf));
        const nouvelles = new Map(parties.flatMap((p) => p.fiches.map((f) => [f.numero, reperes.get(`F${f.numero}`)])));
        const stable = pages && [...nouvelles].every(([k, v]) => pages.get(k) === v);
        pages = nouvelles;
        if (stable) break;
    }
    const manquantes = [...pages].filter(([, v]) => !v).map(([k]) => k);
    if (manquantes.length) throw new Error(`Repères introuvables dans le PDF pour : ${manquantes.join(', ')}`);
    // Un PDF ouvert dans un lecteur est verrouillé par Windows : on réessaie avant d'abandonner.
    const octets = await tamponner(pdf, reperes, parties);
    await ecrireImage(sortie, octets);
    return { pages: (await PDFDocument.load(octets)).getPageCount() };
}

/** GUIDE_PDF=secretaire,parent : seulement ces guides (« complet » pour le guide complet). */
export async function construireTout() {
    const parties = lireFiches();
    const navigateur = await chromium.launch({ executablePath: REGLAGES.navigateur, headless: true });
    // Le guide complet d'abord (le plus long), puis un guide par rôle.
    const voulus = process.env.GUIDE_PDF?.split(',') ?? ['complet', ...Object.keys(ROLES)];
    const aFaire = voulus.includes('complet') ? [{ fichier: `Guide-TalentSys-Secondaire-v${VERSION}.pdf`, public: 'Tous les utilisateurs', parties }] : [];
    for (const [cle, role] of Object.entries(ROLES).filter(([c]) => voulus.includes(c))) {
        const choisies = parties.map((p) => ({ ...p, fiches: p.fiches.filter((f) => f.roles.includes('tous') || f.roles.includes(cle)) }))
            .filter((p) => p.fiches.length);
        if (choisies.length) aFaire.push({ fichier: role.fichier, public: `Guide du rôle : ${role.libelle}`, parties: choisies });
    }
    // Deux guides à la fois : l'impression attend surtout le navigateur.
    const suite = async () => {
        for (let guide = aFaire.shift(); guide; guide = aFaire.shift()) {
            const { pages } = await construire(navigateur, guide.parties, { titre: 'Guide d’utilisation', public: guide.public }, join(GUIDE, guide.fichier));
            console.log(`  ${guide.fichier} (${pages} pages)`);
        }
    };
    try {
        await Promise.all([suite(), suite()]);
    } finally {
        await navigateur.close();
    }
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
    await construireTout();
}
