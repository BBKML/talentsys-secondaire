// S3-12 : captures d'écran à 390 px (téléphone) et 1366 px (ordinateur), dans
// docs/captures/ecrans/<largeur>/<numéro>-<nom>.png, avec l'index docs/captures/INDEX.md.
// docs/captures/ n'est pas versionné : les fichiers restent sur le poste.
//
// Préparation (jamais sur la base de travail : uniquement une base dont le nom finit par _test) :
//   1. base vide : CREATE DATABASE talensys_secondaire_captures_test ;
//   2. stockage séparé : LARAVEL_STORAGE_PATH vers un dossier hors du projet (framework/, logs/, app/) ;
//   3. DB_DATABASE=talensys_secondaire_captures_test php artisan talensys:demo --eleves=300 ;
//   4. serveur avec les mêmes variables :
//      cd public && php -S 127.0.0.1:8123 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
//   5. CAPTURES_MOT_DE_PASSE=<mot de passe affiché à l'étape 3> node scripts/captures-ecrans.mjs   (CAPTURES_URL, CAPTURES_CHROME, CAPTURES_ELEVE, CAPTURES_ENSEIGNANT…)
//
// Le navigateur est le Chrome (ou Edge) installé : playwright-core ne télécharge rien.

import { chromium } from 'playwright-core';
import { existsSync, mkdirSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const racine = join(dirname(fileURLToPath(import.meta.url)), '..');
const base = process.env.CAPTURES_URL ?? 'http://127.0.0.1:8123';
// Mot de passe affiché une seule fois par talensys:demo.
const motDePasse = process.env.CAPTURES_MOT_DE_PASSE;
const navigateur = process.env.CAPTURES_CHROME
    ?? ['C:/Program Files/Google/Chrome/Application/chrome.exe', 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', '/usr/bin/google-chrome']
        .find((chemin) => existsSync(chemin));

// Comptes du jeu de démonstration (collège).
const comptes = {
    secretaire: process.env.CAPTURES_SECRETAIRE ?? '+2250707000003',
    comptable: process.env.CAPTURES_COMPTABLE ?? '+2250707000004',
    surveillant: process.env.CAPTURES_SURVEILLANT ?? '+2250707000005',
    censeur: process.env.CAPTURES_CENSEUR ?? '+2250707000002',
    directeur: process.env.CAPTURES_DIRECTEUR ?? '+2250707000001',
    enseignant: process.env.CAPTURES_ENSEIGNANT ?? '+2250707000456',
};
const eleve = process.env.CAPTURES_ELEVE ?? '98';

const ecrans = [
    ['01', 'connexion', null, '/connexion', 'Connexion'],
    ['02', 'accueil-secretariat', 'secretaire', '/', 'Accueil du secrétariat (« Que voulez-vous faire ? »)'],
    ['03', 'eleves', 'secretaire', '/eleves', 'Élèves de l’année'],
    ['04', 'recherche-approchee', 'secretaire', '/eleves?q=Kwame', 'Recherche « Kwame » : « Vous cherchiez peut-être : »'],
    ['05', 'fiche-eleve', 'secretaire', `/eleves/${eleve}`, 'Fiche élève'],
    ['06', 'nouvelle-inscription', 'secretaire', '/inscriptions/nouvelle', 'Nouvelle inscription (étapes sur téléphone)'],
    ['07', 'caisse', 'comptable', '/caisse', 'Caisse'],
    ['08', 'impayes', 'comptable', '/impayes', 'Impayés'],
    ['09', 'accueil-enseignant', 'enseignant', '/', 'Accueil de l’enseignant'],
    ['10', 'mes-notes', 'enseignant', '/notes', 'Notes de l’enseignant'],
    ['11', 'appel', 'surveillant', '/appel', 'Appel'],
    ['12', 'conseils', 'censeur', '/conseils', 'Conseils de classe'],
    ['13', 'tableau-de-bord', 'directeur', '/groupe', 'Tableau de bord du directeur'],
    ['14', 'rapports', 'directeur', '/rapports', 'Rapports financiers'],
];
const largeurs = [[390, 844], [1366, 768]];

if (!motDePasse) {
    console.error('Indiquez dans CAPTURES_MOT_DE_PASSE le mot de passe affiché par talensys:demo.');
    process.exit(1);
}
if (!navigateur) {
    console.error('Aucun Chrome ni Edge trouvé : indiquez son chemin dans CAPTURES_CHROME.');
    process.exit(1);
}

const browser = await chromium.launch({ executablePath: navigateur, headless: true });
const lignes = [];
try {
    for (const [largeur, hauteur] of largeurs) {
        const dossier = join(racine, 'docs/captures/ecrans', String(largeur));
        mkdirSync(dossier, { recursive: true });
        const sessions = {};

        for (const [numero, nom, role, chemin, titre] of ecrans) {
            if (role && !sessions[role]) {
                const contexte = await browser.newContext({ viewport: { width: largeur, height: hauteur }, locale: 'fr-FR' });
                const page = await contexte.newPage();
                await page.goto(`${base}/connexion`, { waitUntil: 'networkidle' });
                await page.getByLabel('Téléphone ou e-mail').fill(comptes[role]);
                await page.getByLabel('Mot de passe').fill(motDePasse);
                await Promise.all([page.waitForURL((url) => !url.pathname.startsWith('/connexion'), { timeout: 30000 }), page.click('button[type=submit]')]);
                sessions[role] = page;
            }
            const page = sessions[role] ?? await (await browser.newContext({ viewport: { width: largeur, height: hauteur }, locale: 'fr-FR' })).newPage();
            const reponse = await page.goto(`${base}${chemin}`, { waitUntil: 'networkidle' });
            await page.waitForTimeout(400);
            const fichier = `${numero}-${nom}.png`;
            await page.screenshot({ path: join(dossier, fichier), fullPage: true });
            const statut = reponse?.status() ?? 0;
            lignes.push({ largeur, numero, nom, titre, role, chemin, statut, fichier });
            console.log(`${largeur} px · ${fichier} · ${statut}`);
        }
    }
} finally {
    await browser.close();
}

const date = new Date().toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' });
let index = `# Captures d'écran (S3-12)\n\nProduites le ${date} depuis le jeu de démonstration (base \`*_test\`), par \`node scripts/captures-ecrans.mjs\`.\n\nCaptures en page entière : les éléments fixes (barre de navigation du téléphone, menu latéral) apparaissent à la position qu’ils occupent dans la première hauteur d’écran.\n`;
for (const [largeur] of largeurs) {
    index += `\n## ${largeur} px${largeur < 768 ? ' (téléphone)' : ' (ordinateur)'}\n\n| N° | Écran | Rôle | Adresse | Réponse | Fichier |\n| --- | --- | --- | --- | --- | --- |\n`;
    for (const l of lignes.filter((x) => x.largeur === largeur)) {
        index += `| ${l.numero} | ${l.titre} | ${l.role ?? '—'} | \`${l.chemin}\` | ${l.statut === 200 ? '200' : `**${l.statut}**`} | [${l.fichier}](ecrans/${largeur}/${l.fichier}) |\n`;
    }
}
writeFileSync(join(racine, 'docs/captures/INDEX.md'), index);
console.log(`Index : docs/captures/INDEX.md (${lignes.length} captures)`);
