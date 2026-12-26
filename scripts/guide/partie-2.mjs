// Partie 2 — La rentrée : captures des fiches 2-01 à 2-14.
// Ces fiches créent de vraies données (classes, inscriptions, paiements, caisse). La base de
// démonstration est donc copiée au début et restaurée après chaque fiche, même en cas d'erreur : le script se
// relance autant de fois qu'il faut. Fiches choisies : GUIDE_FICHES=2-01,2-09 (toutes par défaut).

import { existsSync, rmSync } from 'node:fs';
import { join } from 'node:path';
import { REGLAGES, attendre, capturer, instantane, nouvellePage, ouvrir, restaurerInstantane, seConnecter, tinker } from './outils.mjs';
import { executerFiche } from './aides.mjs';

const P = 'partie-2';

const section = (page, titre) => page.locator('section', { has: page.getByRole('heading', { name: titre, exact: true }) }).first();
const panneau = (page) => page.getByRole('dialog').last();
const onglet = (page, nom) => page.locator('main').getByRole('link', { name: nom, exact: true }).first();
const bouton = (zone, nom) => zone.getByRole('button', { name: nom, exact: true }).first();
const message = (page) => page.locator('[aria-live=polite] > div').first();
/** Retire les messages flottants (ils cachent le bas de l'écran sur certaines captures). */
const sansMessages = async (page) => {
    const textes = await page.locator('[aria-live=polite] > div').allInnerTexts();
    for (const t of textes) console.log(`    message : ${t.replace(/\s+/g, ' ').trim()}`);
    await page.evaluate(() => document.querySelectorAll('[aria-live=polite] > div').forEach((e) => e.remove()));
};
const ENTETE = { x: 280, y: 64, width: 1086, height: 704 };

const FICHES = {
    '2-01': classes, '2-02': personnel, '2-03': programme, '2-04': inscription, '2-05': reinscription, '2-06': importer,
    '2-07': boursiers, '2-08': changerDeClasse, '2-09': encaisser, '2-10': caisse,
    '2-11': portail, '2-12': emploiDuTemps, '2-13': responsablesDeClasse, '2-14': calendrier,
};

const id = (zone, nom) => zone.locator(`[id="champ-${nom.replaceAll(".", "-")}"]`);

export async function executer(navigateur, mdp) {
    const choix = process.env.GUIDE_FICHES ? process.env.GUIDE_FICHES.split(',').filter((n) => FICHES[n]) : Object.keys(FICHES);
    if (choix.length === 0) return;
    // La copie n'est effacée qu'à la fin normale : si une capture précédente a été arrêtée de force,
    // la copie restante est la base d'origine, et on la remet d'abord.
    const copie = join(REGLAGES.stockage, `instantane-${P}.sql`);
    if (existsSync(copie)) restaurerInstantane(P);
    else instantane(P);
    // Chaque fiche part de la même base : on la restaure après chacune (environ 30 s).
    for (const numero of choix) {
        try {
            await executerFiche(numero, FICHES[numero], navigateur, mdp);
        } finally {
            restaurerInstantane(P);
        }
    }
    rmSync(copie, { force: true });
}

async function session(navigateur, role, mdp, chemin, format = 'bureau') {
    const page = await nouvellePage(navigateur, format);
    await seConnecter(page, role, mdp);
    if (chemin) await ouvrir(page, chemin);
    return page;
}

// 2-01 Créer les classes ------------------------------------------------------------------------
async function classes(navigateur, mdp) {
    const page = await session(navigateur, 'censeur', mdp);
    const menu = page.locator('aside nav').getByRole('link', { name: 'Classes', exact: true });
    await menu.click();
    await page.waitForURL(/\/classes$/);
    await attendre(page, 600);
    const creer = bouton(page.locator('main'), 'Créer des classes');
    await capturer(page, `${P}/2-01-1.png`, { zone: { x: 0, y: 0, width: 1366, height: 620 }, defiler: false, marques: [
        { cible: menu, n: 1 }, { cible: creer, n: 2 },
    ] });
    await creer.click();
    await attendre(page, 500);
    const p = panneau(page);
    await p.getByLabel('Niveau').selectOption({ label: 'Sixième' }).catch(async () => p.getByLabel('Niveau').selectOption({ index: 1 }));
    await attendre(page, 400);
    await p.getByLabel('Nombre de classes').fill('1');
    await p.getByLabel('Élèves par classe').fill('55');
    await attendre(page, 600);
    const valider = p.locator('button[type=submit]').last();
    await capturer(page, `${P}/2-01-2.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: p.getByLabel('Niveau'), n: 3, pastille: 'haut' },
        { cible: p.getByLabel('Nombre de classes'), n: 4, pastille: 'haut' },
        { cible: p.getByLabel('Élèves par classe'), n: 5, pastille: 'haut' },
        { cible: valider, n: 6, pastille: 'haut' },
    ] });
    await valider.click();
    await attendre(page, 1000);
    await capturer(page, `${P}/2-01-resultat.png`, { zone: message(page), marge: 16, defiler: false });
    const ligne = page.locator('main tr').filter({ hasText: '6e 2' }).first();
    await capturer(page, `${P}/2-01-3.png`, { zone: page.locator('main table').first(), marques: [
        { cible: ligne, n: null },
        { cible: ligne.getByRole('button', { name: 'Modifier' }), n: 7, pastille: 'haut' },
    ] });
    await ligne.getByRole('button', { name: 'Modifier' }).click();
    await attendre(page, 500);
    const q = panneau(page);
    await capturer(page, `${P}/2-01-4.png`, { zone: q, marge: 0, defiler: false, marques: [
        { cible: q.getByLabel('Salle'), n: 8, pastille: 'haut' },
        { cible: q.getByLabel('Professeur principal'), n: 9, pastille: 'haut' },
        { cible: bouton(q, 'Enregistrer'), n: 10, pastille: 'haut' },
    ] });
    await page.context().close();
}

// 2-02 Personnel et affectations ------------------------------------------------------------------
async function personnel(navigateur, mdp) {
    const page = await session(navigateur, 'censeur', mdp, '/classes/personnel');
    await capturer(page, `${P}/2-02-1.png`, { zone: ENTETE, defiler: false, marques: [
        { cible: onglet(page, 'Personnel'), n: 1, pastille: 'haut' },
        { cible: page.locator('main').getByText('Ajouter une personne').first(), n: 2 },
    ] });
    await page.locator('main').getByText('Ajouter une personne').first().click();
    await attendre(page, 600);
    await capturer(page, `${P}/2-02-2.png`, { zone: panneau(page), marge: 0, defiler: false });
    await page.keyboard.press('Escape');
    // Classe sans enseignant : on en crée une (6e 2) pour montrer « À pourvoir ».
    await ouvrir(page, '/classes');
    await bouton(page.locator('main'), 'Créer des classes').click();
    await attendre(page, 500);
    const c = panneau(page);
    await c.getByLabel('Niveau').selectOption({ index: 1 });
    await c.getByLabel('Nombre de classes').fill('1');
    await attendre(page, 500);
    await c.locator('button[type=submit]').last().click();
    await attendre(page, 1000);
    await ouvrir(page, '/classes/affectations');
    const ligne = page.locator('main tr').filter({ hasText: '6e 2' }).first();
    const choix = ligne.locator('select').first();
    await capturer(page, `${P}/2-02-3.png`, { zone: ENTETE, defiler: false, marques: [
        { cible: onglet(page, 'Affectations'), n: 7, pastille: 'haut' },
        { cible: choix, n: 9, pastille: 'gauche' },
    ] });
    await choix.selectOption({ label: 'BAMBA A.' });
    await attendre(page, 1200);
    await capturer(page, `${P}/2-02-4.png`, { zone: page.locator('main table').first(), marques: [{ cible: choix, n: null }] });
    await page.context().close();
}

// 2-03 Programme (coefficients et heures) -------------------------------------------------------------
async function programme(navigateur, mdp) {
    const page = await session(navigateur, 'censeur', mdp, '/classes/programme');
    const main = page.locator('main');
    await capturer(page, `${P}/2-03-1.png`, { zone: ENTETE, defiler: false, marques: [
        { cible: onglet(page, 'Programme'), n: 1, pastille: 'haut' },
        { cible: main.getByRole('button', { name: 'Premier cycle', exact: true }), n: 2, pastille: 'haut' },
        { cible: main.getByRole('button', { name: 'Coefficients', exact: true }), n: 3, pastille: 'haut' },
        { cible: main.locator('table input').first(), n: 4, pastille: 'gauche' },
    ] });
    await main.getByRole('button', { name: 'Heures par semaine', exact: true }).click();
    await attendre(page, 700);
    const remplir = bouton(main, 'Remplir avec la grille officielle');
    await capturer(page, `${P}/2-03-2.png`, { zone: ENTETE, defiler: false, marques: [
        { cible: main.getByRole('button', { name: 'Heures par semaine', exact: true }), n: 5, pastille: 'haut' },
        { cible: remplir, n: 6, pastille: 'haut' },
    ] });
    await remplir.click();
    await attendre(page, 1500);
    await capturer(page, `${P}/2-03-resultat.png`, { zone: message(page), marge: 16, defiler: false });
    await capturer(page, `${P}/2-03-3.png`, { zone: { x: 280, y: 64, width: 1086, height: 560 }, defiler: false });
    await page.context().close();
}

// 2-04 Inscrire un nouvel élève -------------------------------------------------------------------
async function inscription(navigateur, mdp) {
    const page = await session(navigateur, 'secretaire', mdp, '/inscriptions');
    const inscrire = page.locator('main').getByText('Inscrire un élève', { exact: true }).first();
    await capturer(page, `${P}/2-04-1.png`, { zone: { x: 0, y: 0, width: 1366, height: 420 }, defiler: false, marques: [
        { cible: page.locator('aside nav').getByRole('link', { name: 'Inscriptions' }), n: 1 },
        { cible: inscrire, n: 2 },
    ] });
    await inscrire.click();
    await page.waitForURL(/inscriptions\/nouvelle/);
    await attendre(page, 800);
    const eleve = page.locator('[data-etape="etape-1"]');
    await id(eleve, 'nom').fill('YAO');
    await id(eleve, 'prenoms').fill('Grâce Emmanuella');
    await attendre(page, 700);
    await eleve.getByLabel('Fille').check();
    await id(eleve, 'dateNaissance').fill('2015-03-14');
    await attendre(page, 500);
    await capturer(page, `${P}/2-04-2.png`, { zone: eleve, marques: [
        { cible: id(eleve, 'nom'), n: 3, pastille: 'haut' },
        { cible: eleve.getByLabel('Fille').locator('xpath=ancestor::label[1]'), n: 4, pastille: 'droite' },
        { cible: id(eleve, 'dateNaissance'), n: 5, pastille: 'haut' },
    ] });
    const parents = page.locator('[data-etape="etape-2"]');
    await id(parents, 'responsables.0.telephone').fill('0707009991');
    await attendre(page, 800);
    await id(parents, 'responsables.0.lien').selectOption({ label: 'Père' });
    await id(parents, 'responsables.0.nom').fill('YAO');
    await id(parents, 'responsables.0.prenoms').fill('Konan Michel');
    await attendre(page, 700);
    await capturer(page, `${P}/2-04-3.png`, { zone: parents, marques: [
        { cible: id(parents, 'responsables.0.telephone'), n: 6, pastille: 'haut' },
        { cible: id(parents, 'responsables.0.lien'), n: 7, pastille: 'haut' },
    ] });
    const scolarite = page.locator('[data-etape="etape-3"]');
    await id(scolarite, 'niveauId').selectOption({ index: 1 });
    await attendre(page, 900);
    await scolarite.locator('input[wire\\:model\\.live="classeId"]').first().check();
    await scolarite.getByLabel('Non affecté').check();
    await attendre(page, 1200);
    await capturer(page, `${P}/2-04-4.png`, { zone: scolarite, marques: [
        { cible: id(scolarite, 'niveauId'), n: 8, pastille: 'haut' },
        { cible: scolarite.locator('input[wire\\:model\\.live="classeId"]').first().locator('xpath=ancestor::label[1]'), n: 9, pastille: 'droite' },
        { cible: scolarite.getByLabel('Non affecté').locator('xpath=ancestor::label[1]'), n: 10, pastille: 'droite' },
    ] });
    const resume = page.locator('aside[data-etape="etape-4"]');
    const valider = bouton(resume, 'Inscrire');
    await page.evaluate(() => window.scrollTo(0, 0));
    await attendre(page, 300);
    await capturer(page, `${P}/2-04-5.png`, { zone: resume, defiler: false, marques: [{ cible: valider, n: 11, pastille: 'haut' }] });
    await valider.click();
    await attendre(page, 2000);
    await capturer(page, `${P}/2-04-resultat.png`, { zone: { x: 280, y: 64, width: 1086, height: 560 }, defiler: false });
    await page.context().close();
}

// 2-05 Réinscrire les élèves de l'an passé ----------------------------------------------------------
async function reinscription(navigateur, mdp) {
    const page = await session(navigateur, 'secretaire', mdp, '/inscriptions');
    const main = page.locator('main');
    await capturer(page, `${P}/2-05-1.png`, { zone: { x: 280, y: 64, width: 1086, height: 300 }, defiler: false, marques: [
        { cible: onglet(page, 'Réinscriptions'), n: 1, pastille: 'haut' },
    ] });
    await onglet(page, 'Réinscriptions').click();
    await page.waitForURL(/reinscriptions/);
    await attendre(page, 800);
    await main.locator('#classe-source').selectOption({ label: '3e 1' });
    await attendre(page, 1500);
    // Les admis en 2nde vont au lycée : on prend un redoublant, qui reste en 3e au collège.
    const ligne = main.locator('tr', { has: page.locator('input[type=checkbox]') }).first();
    const decision = ligne.getByRole('button', { name: /^Admis en/ });
    await decision.click();
    await attendre(page, 1000);
    await ligne.locator('input[type=checkbox]').check();
    await attendre(page, 600);
    const classe = ligne.locator('select').first();
    await classe.selectOption({ index: 1 });
    await attendre(page, 800);
    const confirmer = bouton(ligne, 'Tous les numéros de cette famille sont confirmés');
    await capturer(page, `${P}/2-05-2.png`, { zone: { x: 280, y: 64, width: 1086, height: 520 }, defiler: false, marques: [
        { cible: main.locator('#classe-source'), n: 2, pastille: 'haut' },
        { cible: ligne.locator('input[type=checkbox]'), n: 3, pastille: 'gauche' },
        { cible: ligne.getByRole('button', { name: 'Redouble' }), n: 4, pastille: 'haut' },
        { cible: classe, n: 5, pastille: 'haut' },
        { cible: confirmer, n: 6, pastille: 'haut' },
    ] });
    await confirmer.click();
    await attendre(page, 1000);
    const valider = main.getByRole('button', { name: /^Réinscrire/ }).last();
    await valider.scrollIntoViewIfNeeded();
    await capturer(page, `${P}/2-05-3.png`, { zone: valider.locator('xpath=..'), marge: 20, marques: [{ cible: valider, n: 7, pastille: 'droite' }] });
    await valider.click();
    await attendre(page, 1500);
    await capturer(page, `${P}/2-05-resultat.png`, { zone: message(page), marge: 16, defiler: false });
    await page.context().close();
}

// 2-06 Importer une liste d'élèves --------------------------------------------------------------------
/** Fichier d'exemple : le vrai modèle de l'application, rempli de trois élèves fictifs (dont une erreur). */
function fichierImport() {
    const chemin = join(REGLAGES.stockage, 'import-exemple.xlsx').replaceAll('\\', '/');
    tinker(`
        $contenu = app(App\\Domaine\\Eleves\\Services\\ImportEleves::class)->modele();
        $tmp = tempnam(sys_get_temp_dir(), 'imp'); file_put_contents($tmp, $contenu);
        $classeur = PhpOffice\\PhpSpreadsheet\\IOFactory::load($tmp);
        $classeur->getSheet(0)->fromArray([
            ['N\\'GUESSAN', 'Ange Désiré', 'M', '02/02/2015', 'Yamoussoukro', '', '6e 1', 'Non affecté', 'Externe', 'Non', 'N\\'GUESSAN', 'Paul', 'Père', '0707009992'],
            ['KONÉ', 'Aminata', 'F', '19/09/2014', 'Korhogo', '', '6e 1', 'Affecté', 'Externe', 'Non', 'KONÉ', 'Mariam', 'Mère', '0707009993'],
            ['DIBY', 'Christ', 'M', '30/06/2015', 'Daloa', '', '6e 9', 'Non affecté', 'Externe', 'Non', 'DIBY', 'Rose', 'Mère', '0707009994'],
        ], null, 'A2', true);
        foreach (['F2:F4', 'N2:N4'] as $p) $classeur->getSheet(0)->getStyle($p)->getNumberFormat()->setFormatCode('@');
        (new PhpOffice\\PhpSpreadsheet\\Writer\\Xlsx($classeur))->save('${chemin}');
    `);
    return chemin;
}

async function importer(navigateur, mdp) {
    const fichier = fichierImport();
    const page = await session(navigateur, 'secretaire', mdp, '/inscriptions/import');
    const main = page.locator('main');
    const cadre = section(page, 'Importer une liste d\'élèves');
    await capturer(page, `${P}/2-06-1.png`, { zone: cadre, marques: [
        { cible: cadre.getByText('Téléchargez le modèle Excel'), n: 2, pastille: 'haut' },
        { cible: cadre.getByText('Choisir le fichier Excel'), n: 3, pastille: 'gauche' },
    ] });
    await cadre.locator('input[type=file]').setInputFiles(fichier);
    await attendre(page, 2000);
    const apercu = bouton(cadre, 'Afficher l\'aperçu');
    await capturer(page, `${P}/2-06-2.png`, { zone: cadre, marques: [{ cible: apercu, n: 4, pastille: 'haut' }] });
    await apercu.click();
    await attendre(page, 2500);
    await capturer(page, `${P}/2-06-3.png`, { zone: { x: 280, y: 64, width: 1086, height: 704 }, defiler: false, marques: [
        { cible: section(page, 'Lignes en erreur : elles ne seront pas importées'), n: 5, pastille: 'haut', cadre: false },
    ] });
    const importerBouton = main.getByRole('button', { name: /^Importer \d+ élève/ });
    await importerBouton.scrollIntoViewIfNeeded();
    await capturer(page, `${P}/2-06-4.png`, { zone: importerBouton.locator('xpath=..'), marge: 20, marques: [
        { cible: bouton(main, 'Annuler : ne rien importer'), n: null, pastille: 'haut' },
        { cible: importerBouton, n: 6, pastille: 'haut' },
    ] });
    await importerBouton.click();
    await attendre(page, 3000);
    await capturer(page, `${P}/2-06-resultat.png`, { zone: { x: 280, y: 64, width: 1086, height: 500 }, defiler: false });
    await page.context().close();
}

/** Ouvre la fiche du premier élève de la classe donnée, depuis la liste Élèves. */
async function ficheDuPremierEleve(page, classe) {
    await ouvrir(page, '/eleves');
    await page.locator('main').getByLabel('Classe').selectOption({ label: classe });
    await attendre(page, 1200);
    const lien = page.locator('main tbody tr').first().locator('a').first();
    await lien.click();
    await page.waitForURL(/\/eleves\/\d+/);
    await attendre(page, 800);
}

// 2-07 Élèves affectés par l'État et boursiers ----------------------------------------------------------
async function boursiers(navigateur, mdp) {
    const page = await session(navigateur, 'secretaire', mdp);
    await ficheDuPremierEleve(page, '6e 1');
    const main = page.locator('main');
    const corriger = bouton(main, 'Corriger');
    await capturer(page, `${P}/2-07-1.png`, { zone: ENTETE, defiler: false, marques: [
        { cible: main.getByText('Statut', { exact: true }).first().locator('xpath=..'), n: null, pastille: 'gauche' },
        { cible: corriger, n: 2, pastille: 'haut' },
    ] });
    await corriger.click();
    await attendre(page, 600);
    const p = panneau(page);
    await p.getByLabel('Affecté', { exact: true }).check();
    await attendre(page, 700);
    await id(p, 'correction.ref_decision_affectation').fill('DEMO-2026-0412');
    await attendre(page, 300);
    await capturer(page, `${P}/2-07-2.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: p.getByLabel('Affecté', { exact: true }).locator('xpath=ancestor::label[1]'), n: 3, pastille: 'gauche' },
        { cible: id(p, 'correction.ref_decision_affectation'), n: 4, pastille: 'haut' },
        { cible: bouton(p, 'Enregistrer'), n: 5, pastille: 'haut' },
    ] });
    await bouton(p, 'Enregistrer').click();
    await attendre(page, 1200);
    await sansMessages(page);
    await capturer(page, `${P}/2-07-3.png`, { zone: { x: 280, y: 64, width: 1086, height: 520 }, defiler: false, marques: [
        { cible: main.getByText('Statut', { exact: true }).first().locator('xpath=..'), n: null },
    ] });
    // Bourses (comptable ou secrétaire)
    await ouvrir(page, '/bourses');
    const enregistrer = bouton(main, 'Attribuer une bourse');
    await capturer(page, `${P}/2-07-4.png`, { zone: ENTETE, defiler: false, marques: [
        { cible: page.locator('aside nav').getByRole('link', { name: 'Bourses' }), n: null },
        { cible: enregistrer, n: 10, pastille: 'haut' },
    ] });
    await enregistrer.click();
    await attendre(page, 600);
    const b = panneau(page);
    await id(b, 'saisie.classe').selectOption({ label: '6e 1' });
    await attendre(page, 1000);
    await id(b, 'saisie.inscription').selectOption({ index: 1 });
    // Le secrétaire ne voit que les bourses versées aux familles : la première est « Bourse entière de l'État ».
    await id(b, 'saisie.choix').selectOption({ index: 0 });
    await attendre(page, 600);
    await id(b, 'saisie.montant').fill('36000');
    await id(b, 'saisie.versement_attendu_le').fill('2027-01-15');
    await attendre(page, 400);
    await capturer(page, `${P}/2-07-5.png`, { zone: b, marge: 0, defiler: false, marques: [
        { cible: id(b, 'saisie.classe'), n: 11, pastille: 'haut' },
        { cible: id(b, 'saisie.choix'), n: 12, pastille: 'haut' },
        { cible: id(b, 'saisie.montant'), n: null, pastille: 'haut' },
        { cible: bouton(b, 'Attribuer la bourse'), n: 13, pastille: 'haut' },
    ] });
    await bouton(b, 'Attribuer la bourse').click();
    await attendre(page, 1200);
    await sansMessages(page);
    await capturer(page, `${P}/2-07-resultat.png`, { zone: { x: 280, y: 64, width: 1086, height: 460 }, defiler: false });
    await page.context().close();
}

/** Crée la classe 6e 2 avec le compte du censeur (le secrétaire ne crée pas de classe). */
async function creerSixiemeDeux(navigateur, mdp) {
    const page = await session(navigateur, 'censeur', mdp, '/classes');
    await bouton(page.locator('main'), 'Créer des classes').click();
    await attendre(page, 500);
    const c = panneau(page);
    await c.getByLabel('Niveau').selectOption({ index: 1 });
    await c.getByLabel('Nombre de classes').fill('1');
    await attendre(page, 500);
    await c.locator('button[type=submit]').last().click();
    await attendre(page, 1000);
    await page.context().close();
}

// 2-08 Changer un élève de classe -------------------------------------------------------------------------
async function changerDeClasse(navigateur, mdp) {
    await creerSixiemeDeux(navigateur, mdp);
    const page = await session(navigateur, 'secretaire', mdp);
    await ficheDuPremierEleve(page, '6e 1');
    const main = page.locator('main');
    const changer = bouton(main, 'Changer de classe');
    await capturer(page, `${P}/2-08-1.png`, { zone: ENTETE, defiler: false, marques: [{ cible: changer, n: 2, pastille: 'haut' }] });
    await changer.click();
    await attendre(page, 700);
    const p = panneau(page);
    const choix = p.locator('input[wire\\:model="mouvement.classe"]').first();
    await choix.check();
    await id(p, 'mouvement.motif').fill('Rapprochement avec un frère');
    await attendre(page, 300);
    await capturer(page, `${P}/2-08-2.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: choix.locator('xpath=ancestor::label[1]'), n: 3, pastille: 'gauche' },
        { cible: id(p, 'mouvement.date'), n: 4, pastille: 'haut' },
        { cible: id(p, 'mouvement.motif'), n: 5, pastille: 'haut' },
        { cible: bouton(p, 'Valider'), n: 6, pastille: 'haut' },
    ] });
    await bouton(p, 'Valider').click();
    await attendre(page, 1500);
    await sansMessages(page);
    await capturer(page, `${P}/2-08-resultat.png`, { zone: { x: 280, y: 64, width: 1086, height: 560 }, defiler: false });
    await page.context().close();
}

/** Ouvre la caisse du comptable avec un fond donné (étape commune aux fiches 2-09 et 2-10). */
async function ouvrirLaCaisse(page, fond) {
    const cadre = section(page, 'Ouvrir votre caisse');
    await id(cadre, 'fondInitial').fill(fond);
    await bouton(cadre, 'Ouvrir la caisse').click();
    await attendre(page, 1200);
}

// 2-09 Encaisser un paiement et imprimer le reçu ------------------------------------------------------------
async function encaisser(navigateur, mdp) {
    const page = await session(navigateur, 'comptable', mdp, '/caisse');
    const main = page.locator('main');
    await ouvrirLaCaisse(page, '10000');
    const cadre = section(page, 'Encaisser un élève');
    await id(cadre, 'recherche').fill('BAMBA Ines');
    await attendre(page, 1500);
    const ligne = cadre.locator('tbody tr').first();
    await capturer(page, `${P}/2-09-1.png`, { zone: cadre, marques: [
        { cible: id(cadre, 'recherche'), n: 1, pastille: 'haut' },
        { cible: bouton(ligne, 'Encaisser'), n: 2, pastille: 'haut' },
    ] });
    await bouton(ligne, 'Encaisser').click();
    await attendre(page, 1000);
    const p = panneau(page);
    await id(p, 'montant').fill('50000');
    await attendre(page, 1200);
    await id(p, 'modePaiementId').selectOption({ label: 'Espèces' }).catch(() => {});
    await attendre(page, 800);
    const valider = bouton(p, 'Encaisser et imprimer');
    await capturer(page, `${P}/2-09-2.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: id(p, 'montant'), n: 4, pastille: 'haut' },
        { cible: id(p, 'modePaiementId'), n: 5, pastille: 'haut' },
        { cible: valider, n: 6, pastille: 'haut' },
    ] });
    const [recu] = await Promise.all([
        page.context().waitForEvent('page', { timeout: 8000 }).catch(() => null),
        valider.click(),
    ]);
    await attendre(page, 1500);
    if (recu) await recu.close();
    await capturer(page, `${P}/2-09-3.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: p.getByText('Encaissement enregistré').locator('xpath=ancestor::div[1]'), n: 7, pastille: 'gauche' },
    ] });
    await page.keyboard.press('Escape');
    await attendre(page, 600);
    const derniers = section(page, 'Derniers reçus');
    await capturer(page, `${P}/2-09-4.png`, { zone: derniers, marques: [
        { cible: derniers.getByText('Reçu A5').first(), n: null, pastille: 'gauche' },
    ] });
    // Le reçu lui-même
    const href = await derniers.getByText('Reçu A5').first().getAttribute('href');
    await page.goto(href);
    await attendre(page, 1200);
    const boite = await page.locator('main.receipt').boundingBox();
    await capturer(page, `${P}/2-09-resultat.png`, { zone: { x: boite.x - 24, y: 0, width: boite.width + 48, height: boite.y + boite.height + 24 }, defiler: false, marques: [
        { cible: page.getByRole('button', { name: 'Imprimer le reçu' }), n: null, pastille: 'gauche' },
    ] });
    await page.context().close();
}

// 2-10 Ouvrir et fermer la caisse du jour -----------------------------------------------------------------
async function caisse(navigateur, mdp) {
    const page = await session(navigateur, 'comptable', mdp);
    const menu = page.locator('aside nav').getByRole('link', { name: 'Caisse', exact: true });
    await menu.click();
    await page.waitForURL(/\/caisse/);
    await attendre(page, 800);
    const cadre = section(page, 'Ouvrir votre caisse');
    await id(cadre, 'fondInitial').fill('10000');
    await capturer(page, `${P}/2-10-1.png`, { zone: { x: 0, y: 0, width: 1366, height: 560 }, defiler: false, marques: [
        { cible: menu, n: 1 },
        { cible: id(cadre, 'fondInitial'), n: 2, pastille: 'haut' },
        { cible: bouton(cadre, 'Ouvrir la caisse'), n: 3, pastille: 'haut' },
    ] });
    await bouton(cadre, 'Ouvrir la caisse').click();
    await attendre(page, 1200);
    const cloturer = bouton(page.locator('main'), 'Clôturer la caisse');
    await capturer(page, `${P}/2-10-2.png`, { zone: cloturer.locator('xpath=..'), marge: 16, marques: [
        { cible: cloturer, n: 4, pastille: 'haut' },
    ] });
    await cloturer.click();
    await attendre(page, 700);
    const p = panneau(page);
    await id(p, 'especesComptees').fill('10000');
    await attendre(page, 300);
    await capturer(page, `${P}/2-10-3.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: id(p, 'especesComptees'), n: 5, pastille: 'haut' },
        { cible: id(p, 'commentaireEcart'), n: 6, pastille: 'haut' },
        { cible: bouton(p, 'Valider la clôture'), n: 7, pastille: 'haut' },
    ] });
    await bouton(p, 'Valider la clôture').click();
    await attendre(page, 1500);
    await sansMessages(page);
    await capturer(page, `${P}/2-10-resultat.png`, { zone: { x: 280, y: 64, width: 1086, height: 420 }, defiler: false });
    await page.context().close();
}

/** Fenêtre de confirmation (x-ui.confirmation) actuellement ouverte. */
const confirmation = (page) => page.getByRole('alertdialog').or(page.getByRole('dialog')).last();

// 2-11 Ouvrir le portail des familles (25/12/2026 : plus de page « Comptes du portail ») ---------------------
async function portail(navigateur, mdp) {
    // Après un import : classe par classe, sur l'écran d'import (coupons des élèves, liens des parents).
    const page = await session(navigateur, 'secretaire', mdp, '/inscriptions/import');
    const main = page.locator('main');
    const cadre = section(page, 'Portail à ouvrir');
    const ligne = cadre.locator('tr', { hasText: '6e 1' }).first();
    const ouvrirClasse = bouton(ligne, 'Ouvrir le portail');
    await capturer(page, `${P}/2-11-1.png`, { zone: cadre, marques: [
        { cible: ligne.locator('td').first(), n: 1, pastille: 'gauche' },
        { cible: ouvrirClasse, n: 2, pastille: 'haut' },
    ] });
    await ouvrirClasse.click();
    await attendre(page, 600);
    const c = confirmation(page);
    await capturer(page, `${P}/2-11-2.png`, { zone: c, marge: 16, defiler: false, marques: [
        { cible: bouton(c, 'Ouvrir et télécharger les coupons'), n: 3, pastille: 'haut' },
    ] });
    const [telechargement] = await Promise.all([
        page.waitForEvent('download', { timeout: 90000 }).catch(() => null),
        bouton(c, 'Ouvrir et télécharger les coupons').click(),
    ]);
    if (telechargement) await telechargement.cancel().catch(() => {});
    await attendre(page, 1500);
    await sansMessages(page);
    // Fiche de l'élève, onglet Responsables : son propre accès, puis le parent sans e-mail
    await ficheDuPremierEleve(page, '6e 1');
    await bouton(main, 'Responsables').click();
    await attendre(page, 800);
    const portailEleve = section(page, 'Portail de l’élève');
    await capturer(page, `${P}/2-11-3.png`, { zone: portailEleve, marques: [
        { cible: bouton(portailEleve, 'Nouveau code'), n: 4, pastille: 'haut' },
    ] });
    const responsables = section(page, 'Responsables');
    const ouvrirAcces = bouton(responsables, 'Ouvrir le portail');
    await capturer(page, `${P}/2-11-5.png`, { zone: responsables, marques: [
        { cible: ouvrirAcces, n: 6, pastille: 'haut' },
    ] });
    await ouvrirAcces.click();
    await attendre(page, 600);
    await bouton(confirmation(page), 'Ouvrir l’accès').click();
    await attendre(page, 1500);
    await sansMessages(page);
    await capturer(page, `${P}/2-11-resultat.png`, { zone: responsables, masques: ['main strong.font-mono'], marques: [
        { cible: main.getByText('Remettez à').first().locator('xpath=ancestor::div[1]'), n: null, pastille: 'gauche' },
    ] });
    // Familles non réinscrites : en bas de l'écran Réinscriptions
    await ouvrir(page, '/inscriptions/reinscriptions');
    const fermeture = section(page, 'Portail des familles non réinscrites');
    await fermeture.scrollIntoViewIfNeeded();
    await capturer(page, `${P}/2-11-4.png`, { zone: fermeture, marques: [
        { cible: id(fermeture, 'dateLimite'), n: 7, pastille: 'haut' },
    ] });
    await page.context().close();
}

// 2-12 Préparer l'emploi du temps -------------------------------------------------------------------------
async function emploiDuTemps(navigateur, mdp) {
    const page = await session(navigateur, 'censeur', mdp, '/emplois-du-temps');
    const main = page.locator('main');
    await bouton(main, 'Créneaux').click();
    await attendre(page, 800);
    const habituels = bouton(main, 'Créer les créneaux habituels');
    await capturer(page, `${P}/2-12-1.png`, { zone: ENTETE, defiler: false, marques: [
        { cible: bouton(main, 'Créneaux'), n: 1, pastille: 'haut' },
        { cible: habituels, n: 2, pastille: 'haut' },
    ] });
    await habituels.click();
    await attendre(page, 1500);
    await sansMessages(page);
    const preparer = bouton(main, 'Préparer l’emploi du temps');
    await capturer(page, `${P}/2-12-2.png`, { zone: ENTETE, defiler: false, marques: [{ cible: preparer, n: 3, pastille: 'haut' }] });
    await preparer.click();
    await attendre(page, 700);
    const p = panneau(page);
    await capturer(page, `${P}/2-12-3.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: id(p, 'emploi.libelle'), n: 4, pastille: 'haut' },
        { cible: id(p, 'emploi.valide_du'), n: 5, pastille: 'haut' },
        { cible: bouton(p, 'Enregistrer'), n: 6, pastille: 'haut' },
    ] });
    await bouton(p, 'Enregistrer').click();
    await attendre(page, 1500);
    await sansMessages(page);
    await bouton(main, 'Par classe').click();
    await attendre(page, 1500);
    await id(main, 'classe').first().selectOption({ label: '6e 1' }).catch(() => {});
    await attendre(page, 800);
    const caseVide = main.getByRole('button', { name: 'Placer un cours le lundi à 07:30' });
    await capturer(page, `${P}/2-12-4.png`, { zone: ENTETE, defiler: false, marques: [
        { cible: bouton(main, 'Par classe'), n: 7, pastille: 'haut' },
        { cible: caseVide, n: 8, pastille: 'droite' },
    ] });
    await caseVide.click();
    await attendre(page, 800);
    const q = panneau(page);
    await q.locator('#champ-cours-matiere').selectOption({ index: 1 });
    await attendre(page, 800);
    await q.locator('#champ-cours-fin').selectOption({ index: 1 }).catch(() => {});
    await attendre(page, 800);
    await capturer(page, `${P}/2-12-5.png`, { zone: q, marge: 0, defiler: false, marques: [
        { cible: q.locator('#champ-cours-matiere'), n: 9, pastille: 'haut' },
        { cible: q.locator('#champ-cours-fin'), n: 10, pastille: 'haut' },
        { cible: bouton(q, 'Placer le cours'), n: 11, pastille: 'haut' },
    ] });
    await bouton(q, 'Placer le cours').click();
    await attendre(page, 1500);
    await sansMessages(page);
    const publier = bouton(main, 'Publier');
    await capturer(page, `${P}/2-12-6.png`, { zone: ENTETE, defiler: false, marques: [{ cible: publier, n: 12, pastille: 'haut' }] });
    await publier.click();
    await attendre(page, 600);
    const c = confirmation(page);
    await capturer(page, `${P}/2-12-7.png`, { zone: c, marge: 16, defiler: false, marques: [{ cible: bouton(c, 'Publier'), n: 13, pastille: 'haut' }] });
    await bouton(c, 'Publier').click();
    await attendre(page, 1500);
    await sansMessages(page);
    await capturer(page, `${P}/2-12-resultat.png`, { zone: { x: 280, y: 64, width: 1086, height: 360 }, defiler: false });
    await page.context().close();
}

// 2-13 Nommer le chef de classe et le sous-chef ------------------------------------------------------------
async function responsablesDeClasse(navigateur, mdp) {
    const page = await session(navigateur, 'censeur', mdp, '/responsables-de-classe');
    const main = page.locator('main');
    await id(main, 'classeId').selectOption({ label: '6e 1' });
    await attendre(page, 800);
    const designer = bouton(main, 'Désigner un élève');
    await capturer(page, `${P}/2-13-1.png`, { zone: ENTETE, defiler: false, marques: [
        { cible: id(main, 'classeId'), n: 2, pastille: 'haut' },
        { cible: designer, n: 3, pastille: 'haut' },
    ] });
    await designer.click();
    await attendre(page, 700);
    const p = panneau(page);
    await id(p, 'designation.role').selectOption({ index: 1 });
    await id(p, 'designation.inscription').selectOption({ index: 1 });
    await attendre(page, 400);
    await capturer(page, `${P}/2-13-2.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: id(p, 'designation.role'), n: 4, pastille: 'haut' },
        { cible: id(p, 'designation.inscription'), n: 5, pastille: 'haut' },
        { cible: id(p, 'designation.date'), n: 6, pastille: 'haut' },
        { cible: bouton(p, 'Désigner'), n: 7, pastille: 'haut' },
    ] });
    await bouton(p, 'Désigner').click();
    await attendre(page, 1500);
    await sansMessages(page);
    await capturer(page, `${P}/2-13-resultat.png`, { zone: { x: 280, y: 64, width: 1086, height: 460 }, defiler: false });
    await page.context().close();
}

// 2-14 Le calendrier de l'année -------------------------------------------------------------------------
async function calendrier(navigateur, mdp) {
    const page = await session(navigateur, 'censeur', mdp, '/calendrier');
    const main = page.locator('main');
    const conge = bouton(main, 'Ajouter un congé');
    await capturer(page, `${P}/2-14-1.png`, { zone: ENTETE, defiler: false, marques: [
        { cible: conge, n: 1, pastille: 'haut' },
        { cible: bouton(main, 'Déclarer un jour férié'), n: 2, pastille: 'haut' },
    ] });
    await conge.click();
    await attendre(page, 700);
    const p = panneau(page);
    await id(p, 'jour.libelle').fill('Congés de Noël');
    await id(p, 'jour.date_debut').fill('2026-12-19');
    await id(p, 'jour.date_fin').fill('2027-01-04');
    await attendre(page, 400);
    await capturer(page, `${P}/2-14-2.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: id(p, 'jour.libelle'), n: 3, pastille: 'haut' },
        { cible: id(p, 'jour.date_debut'), n: 4, pastille: 'haut' },
        { cible: id(p, 'jour.date_fin'), n: 5, pastille: 'haut' },
        { cible: bouton(p, 'Enregistrer'), n: 6, pastille: 'haut' },
    ] });
    await bouton(p, 'Enregistrer').click();
    await attendre(page, 1500);
    await sansMessages(page);
    const ligne = main.locator('tr').filter({ hasText: 'Congés de Noël' }).first();
    await capturer(page, `${P}/2-14-resultat.png`, { zone: ENTETE, defiler: false, marques: [{ cible: ligne, n: null }] });
    await page.context().close();
}
