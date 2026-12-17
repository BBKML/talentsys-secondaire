// Outils communs au guide d'utilisation : serveur de démonstration isolé, connexion, masquage des
// données sensibles, surcouche d'annotations (cadres rouges, pastilles numérotées, bulles) et
// captures recadrées. Rien de ce qui est ajouté dans la page n'existe dans l'application : la
// surcouche est injectée dans le navigateur juste avant la capture, puis retirée.

import { spawn, spawnSync } from 'node:child_process';
import { createHmac } from 'node:crypto';
import { cpSync, existsSync, mkdirSync, readdirSync, readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

export const RACINE = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
export const IMAGES = join(RACINE, 'docs', 'guide-utilisateur', 'images');

/** Réglages, modifiables par variables d'environnement. Jamais la base de travail. */
export const REGLAGES = {
    base: process.env.GUIDE_BASE ?? 'talensys_secondaire_captures_test',
    stockage: process.env.GUIDE_STOCKAGE ?? join(RACINE, 'storage', 'guide-demo'),
    port: Number(process.env.GUIDE_PORT ?? 8123),
    navigateur: process.env.GUIDE_CHROME
        ?? ['C:/Program Files/Google/Chrome/Application/chrome.exe', 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', '/usr/bin/google-chrome', '/usr/bin/chromium']
            .find((chemin) => existsSync(chemin)),
};
export const ADRESSE = `http://127.0.0.1:${REGLAGES.port}`;

/** Refuse toute base dont le nom ne finit pas par _test (même règle que l'application). */
export function verifierBase(nom = REGLAGES.base) {
    if (!/_test(_\d+)?$/.test(nom)) {
        throw new Error(`Base « ${nom} » refusée : le guide ne s'écrit que sur une base dont le nom finit par _test.`);
    }
}

/** Variables passées à PHP : base de démonstration, stockage séparé, aucun e-mail réellement envoyé. */
export function environnement() {
    verifierBase();
    for (const dossier of ['app/private', 'app/public', 'framework/cache/data', 'framework/sessions', 'framework/views', 'logs', 'fonts']) {
        mkdirSync(join(REGLAGES.stockage, dossier), { recursive: true });
    }
    // Polices des PDF (dompdf) : reprises du stockage de l'application la première fois.
    const polices = join(REGLAGES.stockage, 'fonts');
    if (readdirSync(polices).length === 0 && existsSync(join(RACINE, 'storage', 'fonts'))) {
        cpSync(join(RACINE, 'storage', 'fonts'), polices, { recursive: true });
    }
    return {
        ...process.env,
        DB_DATABASE: REGLAGES.base,
        LARAVEL_STORAGE_PATH: REGLAGES.stockage,
        MAIL_MAILER: 'log',
        QUEUE_CONNECTION: 'database',
        APP_URL: ADRESSE,
        // mysqldump et mysql (copie de la base de démonstration) : ceux de Laragon s'ils ne sont pas déjà dans le PATH.
        PATH: [process.env.PATH, process.env.TALENSYS_MYSQL_BIN ?? 'C:/laragon/bin/mysql/mysql-8.4.3-winx64/bin'].filter(Boolean).join(process.platform === 'win32' ? ';' : ':'),
    };
}

/**
 * Copie de la base de démonstration (mysqldump) dans le stockage du guide, puis restauration :
 * une partie qui inscrit des élèves ou encaisse des paiements repart ainsi de l'état exact du jeu
 * de démonstration. Refusé sur toute base dont le nom ne finit pas par _test.
 */
function connexionMysql() {
    const c = JSON.parse(tinker("echo json_encode(config('database.connections.mysql'));").trim().split('\n').pop());
    const options = [`--host=${c.host}`, `--port=${c.port}`, `--user=${c.username}`];
    if (c.password) options.push(`--password=${c.password}`);
    return options;
}

export function instantane(nom) {
    verifierBase();
    const fichier = join(REGLAGES.stockage, `instantane-${nom}.sql`);
    const r = spawnSync('mysqldump', [...connexionMysql(), '--single-transaction', '--routines', `--result-file=${fichier}`, REGLAGES.base], { env: environnement(), encoding: 'utf8' });
    if (r.status !== 0) throw new Error(`mysqldump a échoué : ${r.stderr}`);
    return fichier;
}

export function restaurerInstantane(nom) {
    verifierBase();
    const fichier = join(REGLAGES.stockage, `instantane-${nom}.sql`);
    if (!existsSync(fichier)) return;
    const r = spawnSync('mysql', [...connexionMysql(), REGLAGES.base], { env: environnement(), input: readFileSync(fichier), maxBuffer: 1 << 30 });
    if (r.status !== 0) throw new Error(`Restauration de la base de démonstration échouée : ${r.stderr}`);
}

/** Commande artisan sur la base de démonstration (jamais une autre). */
export function artisan(arguments_, { silencieux = false } = {}) {
    const resultat = spawnSync('php', ['artisan', ...arguments_], { cwd: RACINE, env: environnement(), encoding: 'utf8' });
    if (resultat.status !== 0) {
        throw new Error(`php artisan ${arguments_.join(' ')} a échoué :\n${resultat.stdout}\n${resultat.stderr}`);
    }
    if (!silencieux) process.stdout.write(resultat.stdout);
    return resultat.stdout;
}

/** Code PHP exécuté dans l'application (préparation des données de démonstration). */
export function tinker(code) {
    return artisan(['tinker', '--execute', code], { silencieux: true });
}

/** Mot de passe des comptes de démonstration, noté par preparer-base.mjs. */
export function motDePasseDemo() {
    if (process.env.GUIDE_MOT_DE_PASSE) return process.env.GUIDE_MOT_DE_PASSE;
    const fichier = join(REGLAGES.stockage, 'mot-de-passe-demo.txt');
    if (existsSync(fichier)) return readFileSync(fichier, 'utf8').trim();
    throw new Error('Mot de passe de démonstration inconnu : lancez « npm run guide:base » ou indiquez GUIDE_MOT_DE_PASSE.');
}

/** Serveur PHP intégré, lancé depuis public/ avec l'environnement de démonstration. */
export async function demarrerServeur() {
    const routeur = join(RACINE, 'vendor', 'laravel', 'framework', 'src', 'Illuminate', 'Foundation', 'resources', 'server.php');
    const serveur = spawn('php', ['-S', `127.0.0.1:${REGLAGES.port}`, routeur], { cwd: join(RACINE, 'public'), env: environnement(), stdio: 'ignore' });
    for (let essai = 0; essai < 60; essai++) {
        try {
            const reponse = await fetch(`${ADRESSE}/connexion`);
            if (reponse.ok) return { arreter: () => serveur.kill() };
        } catch { /* pas encore prêt */ }
        await new Promise((r) => setTimeout(r, 500));
    }
    serveur.kill();
    throw new Error(`Le serveur de démonstration ne répond pas sur ${ADRESSE}.`);
}

/** Comptes du jeu de démonstration (collège « Les Palmiers »). */
export const COMPTES = {
    administrateur: '+2250707000000',
    directeur: '+2250707000001',
    censeur: '+2250707000002',
    secretaire: '+2250707000003',
    comptable: '+2250707000004',
    surveillant: '+2250707000005',
    enseignant: '+2250707000456',
};

export const FORMATS = {
    bureau: { viewport: { width: 1366, height: 768 }, deviceScaleFactor: 1.5 },
    telephone: { viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true },
};

export async function nouvellePage(navigateur, format = 'bureau') {
    const contexte = await navigateur.newContext({ ...FORMATS[format], locale: 'fr-FR', timezoneId: 'Africa/Abidjan' });
    const page = await contexte.newPage();
    page.setDefaultTimeout(20000);
    return page;
}

export async function seConnecter(page, role, motDePasse = motDePasseDemo()) {
    await page.goto(`${ADRESSE}/connexion`, { waitUntil: 'networkidle' });
    await page.getByLabel('Téléphone ou e-mail').fill(COMPTES[role] ?? role);
    await page.getByLabel('Mot de passe').fill(motDePasse);
    await Promise.all([page.waitForURL((url) => !url.pathname.startsWith('/connexion')), page.getByRole('button', { name: 'Se connecter' }).click()]);
    await page.waitForLoadState('networkidle');
}

export async function ouvrir(page, chemin) {
    await page.goto(`${ADRESSE}${chemin}`, { waitUntil: 'networkidle' });
    await attendre(page);
}

export async function attendre(page, ms = 350) {
    await page.waitForLoadState('networkidle').catch(() => {});
    await page.waitForTimeout(ms);
}

/** Code à 6 chiffres d'une application d'authentification (RFC 6238), à partir de la clé affichée. */
export function codeTemporel(cle, decalage = 0) {
    const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    let bits = '';
    for (const lettre of cle.replace(/[\s=]/g, '').toUpperCase()) bits += alphabet.indexOf(lettre).toString(2).padStart(5, '0');
    const octets = Buffer.from(bits.match(/.{8}/g).map((b) => parseInt(b, 2)));
    const compteur = Buffer.alloc(8);
    compteur.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30000) + decalage));
    const empreinte = createHmac('sha1', octets).update(compteur).digest();
    const debut = empreinte[empreinte.length - 1] & 0xf;
    return String((empreinte.readUInt32BE(debut) & 0x7fffffff) % 1000000).padStart(6, '0');
}

/**
 * Masque ce qui ne doit pas être lisible : numéros de téléphone (milieu remplacé par ••),
 * valeurs des champs de téléphone, et tout élément marqué par `selecteurs` (codes, clés).
 * La photo d'élèves de la page d'accueil publique est floutée.
 */
export async function masquer(page, selecteurs = []) {
    await page.evaluate((selecteurs) => {
        const motif = /(?<!\d)(?:\+?225[\s.]?)?([02]\d)[\s.]?(\d{2})[\s.]?(\d{2})[\s.]?(\d{2})[\s.]?(\d{2})(?!\d)/g;
        const remplacer = (texte) => texte.replace(motif, (_t, a, b, _c, _d, e) => `${a} ${b} •• •• ${e}`);
        const parcours = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
        const noeuds = [];
        while (parcours.nextNode()) noeuds.push(parcours.currentNode);
        for (const noeud of noeuds) {
            const nouveau = remplacer(noeud.nodeValue);
            if (nouveau !== noeud.nodeValue) noeud.nodeValue = nouveau;
        }
        for (const champ of document.querySelectorAll('input:not([type=password]):not([type=hidden]), textarea')) {
            const nouveau = remplacer(champ.value);
            if (nouveau !== champ.value) champ.value = nouveau;
            if (champ.placeholder) champ.placeholder = remplacer(champ.placeholder);
        }
        for (const selecteur of selecteurs) {
            for (const element of document.querySelectorAll(selecteur)) {
                if ('value' in element && element.tagName !== 'BUTTON') element.value = element.value.replace(/[A-Za-z0-9]/g, '•');
                else element.textContent = element.textContent.replace(/[A-Za-z0-9]/g, '•');
            }
        }
        // Photos de l'établissement (page d'accueil publique) : on y voit des élèves, floutées.
        const aire = window.innerWidth * window.innerHeight;
        for (const image of document.querySelectorAll('img')) {
            const r = image.getBoundingClientRect();
            if (r.width * r.height > aire * 0.4 || /accueil|apparence/.test(image.src)) image.style.filter = 'blur(24px)';
        }
        for (const element of document.querySelectorAll('*')) {
            if (/accueil|apparence/.test(getComputedStyle(element).backgroundImage)) element.style.filter = 'blur(24px)';
        }
    }, selecteurs);
}

/**
 * Surcouche d'annotations. `marques` : [{ cible: Locator, n: 1, bulle: 'texte', cote: 'droite' }]
 * Cadre rouge arrondi, pastille ronde numérotée (lisible en noir et blanc), bulle facultative.
 */
export async function annoter(page, marques) {
    const boites = [];
    for (const marque of marques) {
        const boite = await marque.cible.boundingBox();
        if (!boite) throw new Error(`Annotation ${marque.n ?? ''} : élément introuvable ou caché.`);
        boites.push({ ...boite, n: marque.n ?? null, bulle: marque.bulle ?? null, cote: marque.cote ?? 'droite', cadre: marque.cadre !== false, pastille: marque.pastille ?? 'gauche' });
    }
    await page.evaluate((boites) => {
        const calque = document.createElement('div');
        calque.id = 'guide-annotations';
        calque.style.cssText = 'position:fixed;inset:0;pointer-events:none;z-index:2147483647;font-family:"Source Sans 3",Arial,sans-serif';
        for (const b of boites) {
            if (b.cadre) {
                const cadre = document.createElement('div');
                cadre.style.cssText = `position:absolute;left:${b.x - 6}px;top:${b.y - 6}px;width:${b.width + 12}px;height:${b.height + 12}px;`
                    + 'border:3px solid #c81e1e;border-radius:12px;box-shadow:0 0 0 2px #fff,0 0 0 4px rgba(0,0,0,.55)';
                calque.appendChild(cadre);
            }
            if (b.n !== null) {
                const pastille = document.createElement('div');
                // À gauche du cadre, centrée en hauteur ; à défaut de place, au-dessus à gauche.
                // À défaut de place, sur le coin haut droit du cadre (zone en général vide).
                // pastille : « gauche » (par défaut), « droite » ou « haut » (coin haut droit du cadre).
                const place = b.pastille === 'gauche' && b.x - 50 >= 2;
                let gauche; let haut;
                if (place) { gauche = b.x - 50; haut = b.y + b.height / 2 - 16; }
                else if (b.pastille === 'droite') { gauche = b.x + b.width + 14; haut = b.y + b.height / 2 - 16; }
                else { gauche = Math.min(window.innerWidth - 36, b.x + b.width - 20); haut = Math.max(2, b.y - 20); }
                pastille.textContent = String(b.n);
                pastille.style.cssText = `position:absolute;left:${gauche}px;top:${haut}px;width:32px;height:32px;border-radius:50%;`
                    + 'background:#a51616;color:#fff;font-weight:800;font-size:19px;line-height:32px;text-align:center;'
                    + 'border:2.5px solid #fff;box-shadow:0 0 0 2px #111,0 2px 6px rgba(0,0,0,.35)';
                calque.appendChild(pastille);
            }
            if (b.bulle) {
                const bulle = document.createElement('div');
                bulle.textContent = b.bulle;
                const largeur = Math.min(260, Math.max(120, b.bulle.length * 8.5));
                const aDroite = b.cote === 'droite' && b.x + b.width + 24 + largeur < window.innerWidth;
                const enDessous = b.cote === 'dessous' || (!aDroite && b.cote !== 'gauche' && b.cote !== 'dessus');
                let gauche; let haut;
                if (b.cote === 'dessus') { gauche = Math.min(Math.max(8, b.x) + (b.n !== null ? 34 : 0), window.innerWidth - largeur - 8); haut = Math.max(4, b.y - 52); }
                else if (enDessous) { gauche = Math.min(Math.max(8, b.x), window.innerWidth - largeur - 8); haut = b.y + b.height + 16; }
                else if (aDroite) { gauche = b.x + b.width + 20; haut = b.y + b.height / 2 - 18; }
                else { gauche = null; haut = b.y + b.height / 2 - 18; }
                bulle.style.cssText = `position:absolute;left:${gauche ?? 0}px;top:${haut}px;max-width:${largeur}px;padding:7px 11px;border-radius:10px;`
                    + 'background:#1b1f27;color:#fff;font-size:15px;font-weight:600;line-height:1.3;box-shadow:0 0 0 2px #fff,0 3px 10px rgba(0,0,0,.3)';
                calque.appendChild(bulle);
                // À gauche : placée d'après sa largeur réelle, pastille comprise.
                if (gauche === null) bulle.style.left = `${Math.max(8, b.x - (b.n !== null && b.pastille === 'gauche' ? 54 : 14) - bulle.offsetWidth - 10)}px`;
            }
        }
        document.body.appendChild(calque);
    }, boites);
}

export async function retirerAnnotations(page) {
    await page.evaluate(() => document.getElementById('guide-annotations')?.remove());
}

/**
 * Capture d'une étape : masque, annote, recadre, enregistre, nettoie.
 * options.zone : Locator à recadrer (avec `marge` px), « ecran » (vue entière, par défaut) ou
 * { x, y, width, height } ; options.masques : sélecteurs supplémentaires à masquer.
 */
export async function capturer(page, chemin, { marques = [], zone = 'ecran', marge = 24, masques = [], defiler = true } = {}) {
    const fichier = join(IMAGES, chemin);
    mkdirSync(dirname(fichier), { recursive: true });
    const viewport = page.viewportSize();
    if (defiler && marques[0]) await marques[0].cible.scrollIntoViewIfNeeded().catch(() => {});
    if (defiler && zone !== 'ecran' && typeof zone === 'object' && zone.boundingBox) await zone.scrollIntoViewIfNeeded().catch(() => {});
    await page.waitForTimeout(150);
    await masquer(page, masques);
    await annoter(page, marques);
    let clip;
    if (zone && typeof zone === 'object') {
        // Zone demandée, agrandie pour contenir toute la surcouche (cadres, pastilles, bulles).
        const rect = !zone.boundingBox;
        const b = rect ? zone : await zone.boundingBox();
        if (rect) marge = 0;
        const surcouche = await page.evaluate(() => [...document.querySelectorAll('#guide-annotations > *')].map((e) => e.getBoundingClientRect().toJSON()));
        let x1 = b.x - marge; let y1 = b.y - marge; let x2 = b.x + b.width + marge; let y2 = b.y + b.height + marge;
        for (const r of surcouche) { x1 = Math.min(x1, r.left - 8); y1 = Math.min(y1, r.top - 8); x2 = Math.max(x2, r.right + 8); y2 = Math.max(y2, r.bottom + 8); }
        x1 = Math.max(0, x1); y1 = Math.max(0, y1); x2 = Math.min(viewport.width, x2); y2 = Math.min(viewport.height, y2);
        clip = { x: x1, y: y1, width: x2 - x1, height: y2 - y1 };
    }
    await page.screenshot({ path: fichier, clip, animations: 'disabled', caret: 'hide' });
    await retirerAnnotations(page);
    console.log(`  ${chemin}`);
    return fichier;
}
