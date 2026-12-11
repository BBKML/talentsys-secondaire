// Aides communes aux scripts de captures des parties 3 à 8 : repères dans les écrans, copie et
// restauration de la base de démonstration autour des fiches, comptes temporaires.

import { existsSync, mkdirSync, rmSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { ADRESSE, IMAGES, RACINE, REGLAGES, attendre, instantane, motDePasseDemo, nouvellePage, ouvrir, restaurerInstantane, seConnecter, tinker } from './outils.mjs';

export const ENTETE = { x: 280, y: 64, width: 1086, height: 704 };
export const HAUT = (hauteur) => ({ x: 280, y: 64, width: 1086, height: hauteur });

export const section = (page, titre) => page.locator('section', { has: page.getByRole('heading', { name: titre, exact: true }) }).first();
export const panneau = (page) => page.getByRole('dialog').last();
export const confirmation = (page) => page.getByRole('alertdialog').or(page.getByRole('dialog')).last();
export const onglet = (page, nom) => page.locator('main').getByRole('link', { name: nom, exact: true }).first();
export const bouton = (zone, nom) => zone.getByRole('button', { name: nom, exact: true }).first();
export const lien = (zone, nom) => zone.getByRole('link', { name: nom, exact: true }).first();
export const message = (page) => page.locator('[aria-live=polite] > div').first();
export const id = (zone, nom) => zone.locator(`[id="champ-${nom.replaceAll('.', '-')}"]`);
export const menu = (page, nom) => page.locator('aside nav').getByRole('link', { name: nom, exact: true }).first();

/** Retire les messages flottants et note leur texte (cité tel quel dans les fiches). */
export async function sansMessages(page) {
    const textes = await page.locator('[aria-live=polite] > div').allInnerTexts().catch(() => []);
    for (const t of textes) console.log(`    message : ${t.replace(/\s+/g, ' ').trim()}`);
    await page.evaluate(() => document.querySelectorAll('[aria-live=polite] > div').forEach((e) => e.remove())).catch(() => {});
}

/** Ouvre une entrée du menu, qu'elle soit visible ou rangée sous « Aussi ». */
export async function allerA(page, nom) {
    let entree = menu(page, nom);
    let sousAussi = false;
    if (!(await entree.isVisible().catch(() => false))) {
        await page.locator('aside nav').getByText(/^Aussi/).first().click().catch(() => {});
        await attendre(page, 300);
        entree = menu(page, nom);
        sousAussi = true;
    }
    await entree.click();
    await attendre(page, 800);
    if (sousAussi) {
        // La page rechargée rouvre « Aussi » en glissant : on attend la fin pour bien placer la marque.
        await entree.scrollIntoViewIfNeeded().catch(() => {});
        await attendre(page, 1200);
    }
    return entree;
}

export async function session(navigateur, compte, mdp, chemin, format = 'bureau') {
    const page = await nouvellePage(navigateur, format);
    await seConnecter(page, compte, mdp);
    if (chemin) await ouvrir(page, chemin);
    return page;
}

/**
 * Exécute les fiches choisies (GUIDE_FICHES=3-01,3-04 ; toutes par défaut). La base de démonstration est
 * copiée avant la première fiche puis restaurée après chacune, même en cas d'erreur. La copie n'est
 * effacée qu'à la fin normale : après un arrêt forcé, elle est remise d'abord.
 */
export async function executerFiches(partie, fiches, navigateur, mdp) {
    const choix = process.env.GUIDE_FICHES ? process.env.GUIDE_FICHES.split(',').filter((n) => fiches[n]) : Object.keys(fiches);
    if (choix.length === 0) return;
    const copie = join(REGLAGES.stockage, `instantane-${partie}.sql`);
    if (existsSync(copie)) restaurerInstantane(partie);
    else instantane(partie);
    for (const numero of choix) {
        try {
            await fiches[numero](navigateur, mdp);
        } catch (erreur) {
            // GUIDE_CONTINUER=1 : note l'erreur et passe à la fiche suivante (mise au point des scripts).
            if (!process.env.GUIDE_CONTINUER) throw erreur;
            console.error(`  ÉCHEC ${numero} : ${erreur.message.split('\n')[0]}`);
        } finally {
            restaurerInstantane(partie);
        }
    }
    rmSync(copie, { force: true });
}

/**
 * Compte de démonstration pour un rôle sans compte livré (infirmier, trésorier du COGES…), créé
 * dans la base de démonstration seulement (elle est restaurée après la fiche). Renvoie le téléphone
 * à utiliser pour se connecter.
 */
export function compteTemporaire(role, telephone, nom, prenoms) {
    const php = `
        $e = App\\Domaine\\Socle\\Modeles\\Entite::where('code', 'DEMO-C')->firstOrFail();
        $comptes = app(App\\Domaine\\Comptes\\Services\\Comptes::class);
        [$c] = app(App\\Domaine\\Socle\\Services\\EntiteCourante::class)->pour($e->id, fn () => $comptes->creer(
            ['nom' => '${nom}', 'prenoms' => '${prenoms}', 'telephone' => '${telephone}'], [$e->id => ['${role}']]));
        $comptes->changerMotDePasse($c, '${motDePasseDemo()}');
        echo $c->id;`;
    tinker(php);
    return `+225${telephone}`;
}

/** Identifiant d'un élève de démonstration d'après son matricule. */
export function eleveId(matricule) {
    return tinker(`echo App\\Domaine\\Eleves\\Modeles\\Eleve::where('matricule', '${matricule}')->value('id');`).trim().split('\n').pop();
}

/** Ouvre la fiche du premier élève d'une classe, depuis la liste Élèves. */
export async function ficheDuPremierEleve(page, classe) {
    await ouvrir(page, '/eleves');
    await page.locator('main').getByLabel('Classe').selectOption({ label: classe });
    await attendre(page, 1200);
    await page.locator('main tbody tr').first().locator('a').first().click();
    await page.waitForURL(/\/eleves\/\d+/);
    await attendre(page, 800);
}

/**
 * Appelle une action Livewire du composant principal de la page, comme le ferait son bouton. Sert
 * seulement quand le bouton manque à l'écran (défaut D-25) : le panneau montré est le vrai.
 */
export async function appelerAction(page, methode) {
    await page.waitForFunction(() => {
        const el = document.querySelector('main [wire\\:id]');
        return el && window.Livewire && window.Livewire.find(el.getAttribute('wire:id'));
    }, null, { timeout: 15000 });
    await page.evaluate(async (m) => {
        const el = document.querySelector('main [wire\\:id]');
        await window.Livewire.find(el.getAttribute('wire:id')).call(m);
        return true;
    }, methode);
    await attendre(page, 1500);
}

/**
 * Capture la première page (ou la page « numero ») d'un PDF produit par l'application, avec la session
 * de « page ». Le PDF est rendu par pdfjs (node_modules/pdfjs-dist), servi sous l'adresse du serveur :
 * rien n'est installé ni modifié dans l'application. « hauteur » coupe l'image (en pixels CSS).
 */
export async function capturerPdf(page, url, chemin, { numero = 1, echelle = 1.4, hauteur = null } = {}) {
    const adresse = url.startsWith('http') ? url : `${ADRESSE}${url}`;
    const reponse = await page.request.get(adresse);
    if (!reponse.ok()) throw new Error(`PDF introuvable (${reponse.status()}) : ${adresse}`);
    const octets = (await reponse.body()).toString('base64');
    const vue = await page.context().newPage();
    await vue.setViewportSize({ width: 1100, height: 1500 });
    await vue.route('**/__pdfjs/**', (route) => {
        const nom = route.request().url().split('/__pdfjs/')[1];
        if (nom === 'vide.html') return route.fulfill({ contentType: 'text/html', body: '<!doctype html><html><body style="margin:0;background:#fff"></body></html>' });
        return route.fulfill({ contentType: 'text/javascript', path: join(RACINE, 'node_modules', 'pdfjs-dist', 'build', nom) });
    });
    await vue.goto(`${ADRESSE}/__pdfjs/vide.html`);
    await vue.evaluate(async ({ octets, numero, echelle }) => {
        const pdfjs = await import('/__pdfjs/pdf.mjs');
        pdfjs.GlobalWorkerOptions.workerSrc = '/__pdfjs/pdf.worker.mjs';
        const donnees = Uint8Array.from(atob(octets), (c) => c.charCodeAt(0));
        const doc = await pdfjs.getDocument({ data: donnees }).promise;
        const feuille = await doc.getPage(numero);
        const vp = feuille.getViewport({ scale: echelle });
        const toile = document.createElement('canvas');
        toile.width = vp.width; toile.height = vp.height;
        toile.style.display = 'block'; toile.style.border = '1px solid #d0d0d0';
        document.body.appendChild(toile);
        await feuille.render({ canvasContext: toile.getContext('2d'), viewport: vp }).promise;
    }, { octets, numero, echelle });
    const toile = vue.locator('canvas');
    const boite = await toile.boundingBox();
    const fichier = join(IMAGES, chemin);
    mkdirSync(dirname(fichier), { recursive: true });
    await vue.setViewportSize({ width: Math.ceil(boite.width) + 2, height: Math.ceil(boite.height) + 2 });
    await vue.screenshot({ path: fichier, clip: { x: 0, y: 0, width: Math.ceil(boite.width) + 2, height: Math.min(Math.ceil(boite.height) + 2, hauteur ?? 100000) } });
    console.log(`  ${chemin}`);
    await vue.close();
}
