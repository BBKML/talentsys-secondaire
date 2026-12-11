// Partie 3 — La vie quotidienne : captures des fiches 3-01 à 3-17.
// Les fiches enregistrent de vraies données (appels, sanctions, dépenses…) : la base de démonstration
// est copiée avant la première fiche et restaurée après chacune (voir aides.mjs).

import { attendre, capturer, ouvrir } from './outils.mjs';
import {
    ENTETE, HAUT, allerA, appelerAction, bouton, compteTemporaire, eleveId, executerFiches, ficheDuPremierEleve, id, panneau, sansMessages, section, session,
} from './aides.mjs';

const P = 'partie-3';
const aujourdhui = () => new Date().toISOString().slice(0, 10);
const hier = () => {
    const d = new Date();
    do d.setDate(d.getDate() - 1); while ([0, 6].includes(d.getDay()));
    return d.toISOString().slice(0, 10);
};

const FICHES = {
    '3-01': appel, '3-02': appelPapier, '3-03': absences, '3-04': carnet, '3-05': proposer, '3-06': prononcer,
    '3-07': cahier, '3-08': controleCahiers, '3-09': ficheEleve, '3-10': documents, '3-11': impayes, '3-12': depense,
    '3-13': validations, '3-14': absencesEnseignants, '3-15': annonce, '3-16': courriers, '3-17': infirmerie,
};

export async function executer(navigateur, mdp) {
    await executerFiches(P, FICHES, navigateur, mdp);
}

// 3-01 Faire l'appel en classe (téléphone) -----------------------------------------------------------
async function appel(navigateur, mdp) {
    const page = await session(navigateur, 'enseignant', mdp, '/appel', 'telephone');
    const main = page.locator('main');
    await id(main, 'classe').selectOption({ label: '6e 1' });
    await id(main, 'creneau').selectOption({ index: 0 }).catch(() => {});
    await attendre(page, 500);
    const commencer = bouton(main, 'Commencer l’appel');
    await capturer(page, `${P}/3-01-1.png`, { marques: [
        { cible: id(main, 'classe'), n: 1, pastille: 'haut' },
        { cible: id(main, 'date'), n: 2, pastille: 'haut' },
        { cible: commencer, n: 3, pastille: 'haut' },
    ] });
    await commencer.click();
    await attendre(page, 1500);
    const eleves = main.locator('ul li > button');
    await eleves.nth(1).click();
    await eleves.nth(3).click();
    await eleves.nth(3).click();
    await attendre(page, 300);
    const minutes = eleves.nth(3).locator('xpath=..').locator('input[type=number]');
    await capturer(page, `${P}/3-01-2.png`, { marques: [
        { cible: eleves.nth(1), n: 4, pastille: 'haut' },
        { cible: eleves.nth(3), n: 5, pastille: 'haut' },
        { cible: minutes, n: 6, pastille: 'gauche' },
    ] });
    const valider = bouton(main, 'Valider l’appel');
    await valider.scrollIntoViewIfNeeded();
    await capturer(page, `${P}/3-01-3.png`, { marques: [{ cible: valider, n: 7, pastille: 'haut' }] });
    await valider.click();
    await attendre(page, 2000);
    await sansMessages(page);
    await page.evaluate(() => window.scrollTo(0, 0));
    await capturer(page, `${P}/3-01-resultat.png`, { defiler: false });
    await page.context().close();
}

// 3-02 Recopier un appel fait sur papier ----------------------------------------------------------------
async function appelPapier(navigateur, mdp) {
    const page = await session(navigateur, 'censeur', mdp);
    const entree = await allerA(page, 'Appels passés').catch(async () => { await ouvrir(page, '/appel/rattrapage'); return null; });
    const main = page.locator('main');
    await id(main, 'classe').selectOption({ label: '5e 1' });
    await id(main, 'date').fill(hier());
    await attendre(page, 800);
    await id(main, 'creneau').selectOption({ index: 0 }).catch(() => {});
    const commencer = bouton(main, 'Commencer l’appel');
    await capturer(page, `${P}/3-02-1.png`, { zone: { x: 0, y: 0, width: 1366, height: 560 }, defiler: false, marques: [
        ...(entree ? [{ cible: entree, n: 1 }] : []),
        { cible: id(main, 'date'), n: 2, pastille: 'haut' },
        { cible: commencer, n: 3, pastille: 'haut' },
    ] });
    await commencer.click();
    await attendre(page, 1500);
    const eleves = main.locator('ul li > button');
    await eleves.nth(2).click();
    await attendre(page, 300);
    await capturer(page, `${P}/3-02-2.png`, { zone: ENTETE, defiler: false, marques: [{ cible: eleves.nth(2), n: 4, pastille: 'haut' }] });
    await bouton(main, 'Valider l’appel').click();
    await attendre(page, 2000);
    await sansMessages(page);
    await capturer(page, `${P}/3-02-resultat.png`, { zone: HAUT(300), defiler: false });
    await page.context().close();
}

// 3-03 Suivre les absences et les retards ; justifier ------------------------------------------------------
async function absences(navigateur, mdp) {
    const page = await session(navigateur, 'surveillant', mdp);
    const entree = await allerA(page, 'Vie scolaire');
    const main = page.locator('main');
    await capturer(page, `${P}/3-03-1.png`, { zone: { x: 0, y: 0, width: 1366, height: 680 }, defiler: false, marques: [
        { cible: entree, n: 1 },
        { cible: main.getByRole('heading', { name: 'Absents et retards du jour' }), n: 2, pastille: 'droite' },
    ] });
    const attente = section(page, 'Justificatifs en attente (30 derniers jours)');
    const justifier = attente.getByRole('button', { name: 'Justifier' }).first();
    await capturer(page, `${P}/3-03-2.png`, { zone: attente, marques: [{ cible: justifier, n: 3, pastille: 'gauche' }] });
    await justifier.click();
    await attendre(page, 700);
    const p = panneau(page);
    await id(p, 'justification.motif').selectOption({ index: 1 }).catch(() => {});
    await attendre(page, 300);
    await capturer(page, `${P}/3-03-3.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: id(p, 'justification.motif'), n: 4, pastille: 'haut' },
        { cible: bouton(p, 'Justifier'), n: 5, pastille: 'haut' },
    ] });
    await bouton(p, 'Justifier').click();
    await attendre(page, 1500);
    await sansMessages(page);
    // Retard à l'entrée : billet
    const retard = section(page, 'Retard à l’entrée');
    await id(retard, 'recherche').fill('BAMBA').catch(() => main.getByLabel('Nom ou matricule de l’élève').fill('BAMBA'));
    await attendre(page, 1200);
    const enRetard = bouton(retard, 'En retard maintenant').first();
    await capturer(page, `${P}/3-03-4.png`, { zone: retard, marques: [
        { cible: main.getByLabel('Nom ou matricule de l’élève'), n: 6, pastille: 'haut' },
        { cible: enRetard, n: 7, pastille: 'gauche' },
    ] });
    await enRetard.click();
    await attendre(page, 1500);
    await sansMessages(page);
    await capturer(page, `${P}/3-03-resultat.png`, { zone: retard, marques: [
        { cible: retard.getByText('Imprimer le billet d’entrée'), n: 8, pastille: 'droite' },
    ] });
    await page.context().close();
}

// 3-04 Écrire aux parents (carnet de correspondance) ---------------------------------------------------------
async function carnet(navigateur, mdp) {
    const eleve = eleveId('26-00005');
    const page = await session(navigateur, 'surveillant', mdp, `/eleves/${eleve}/carnet`);
    const main = page.locator('main');
    const cadre = section(page, 'Écrire aux responsables');
    await id(cadre, 'objet').fill('Tenue scolaire');
    await cadre.locator('#contenu').fill('Bonjour, votre enfant est venu sans tenue scolaire ce matin. Merci de veiller à ce qu’il la porte demain.');
    await capturer(page, `${P}/3-04-1.png`, { zone: ENTETE, defiler: false, marques: [
        { cible: id(cadre, 'objet'), n: 1, pastille: 'haut' },
        { cible: cadre.locator('#contenu'), n: 2, pastille: 'haut' },
        { cible: bouton(cadre, 'Publier le mot'), n: 3, pastille: 'haut' },
    ] });
    await bouton(cadre, 'Publier le mot').click();
    await attendre(page, 1500);
    await sansMessages(page);
    await capturer(page, `${P}/3-04-resultat.png`, { zone: section(page, 'Historique des mots') });
    await page.context().close();
}

/** Remplit le panneau de sanction (proposition ou prononcé). */
async function remplirSanction(page, p, nom) {
    await id(p, 'recherche').fill(nom);
    await attendre(page, 1200);
    await p.locator('button[wire\\:click^="choisirEleve"]').first().click();
    await attendre(page, 800);
    await id(p, 'sanction.type_sanction_id').selectOption({ index: 1 });
    await attendre(page, 600);
    await id(p, 'sanction.motif_disciplinaire_id').selectOption({ index: 1 });
    await p.locator('#sanction-description').fill('Table de classe abîmée au feutre pendant le cours.').catch(() => {});
    await attendre(page, 300);
}

// 3-05 Proposer une sanction ---------------------------------------------------------------------------------
// Sur téléphone, la barre du bas cache les boutons du panneau (défaut D-23) : capture sur ordinateur.
async function proposer(navigateur, mdp) {
    const page = await session(navigateur, 'enseignant', mdp, '/discipline');
    const main = page.locator('main');
    const proposerBouton = bouton(main, 'Proposer une sanction');
    await capturer(page, `${P}/3-05-1.png`, { zone: { x: 0, y: 0, width: 1366, height: 460 }, defiler: false, marques: [
        { cible: page.locator('aside nav').getByRole('link', { name: 'Discipline' }).first(), n: 1 },
        { cible: proposerBouton, n: 2, pastille: 'haut' },
    ] });
    await proposerBouton.click();
    await attendre(page, 800);
    const p = panneau(page);
    await remplirSanction(page, p, 'BAMBA');
    const valider = bouton(p, 'Proposer');
    await capturer(page, `${P}/3-05-2.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: id(p, 'recherche').or(p.getByRole('button', { name: 'Changer' })).first(), n: 3, pastille: 'haut' },
        { cible: id(p, 'sanction.type_sanction_id'), n: 4, pastille: 'haut' },
        { cible: id(p, 'sanction.motif_disciplinaire_id'), n: 5, pastille: 'haut' },
        { cible: valider, n: 6, pastille: 'haut' },
    ] });
    await valider.click();
    await attendre(page, 1500);
    await sansMessages(page);
    await capturer(page, `${P}/3-05-resultat.png`, { zone: HAUT(460), defiler: false });
    await page.context().close();
}

/** Prononce une sanction pour un élève (fiches 3-06 et 3-16). */
async function prononcerSanction(page, nom) {
    await bouton(page.locator('main'), 'Prononcer une sanction').click();
    await attendre(page, 800);
    const p = panneau(page);
    await remplirSanction(page, p, nom);
    return p;
}

// 3-06 Prononcer une sanction --------------------------------------------------------------------------
async function prononcer(navigateur, mdp) {
    const page = await session(navigateur, 'surveillant', mdp);
    const entree = await allerA(page, 'Discipline');
    const main = page.locator('main');
    await capturer(page, `${P}/3-06-1.png`, { zone: { x: 0, y: 0, width: 1366, height: 520 }, defiler: false, marques: [
        { cible: entree, n: 1 },
        { cible: bouton(main, 'Prononcer une sanction'), n: 2, pastille: 'haut' },
        { cible: bouton(main, 'Propositions'), n: 3, pastille: 'haut' },
    ] });
    const p = await prononcerSanction(page, 'BAMBA');
    await capturer(page, `${P}/3-06-2.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: id(p, 'sanction.type_sanction_id'), n: 4, pastille: 'haut' },
        { cible: id(p, 'sanction.motif_disciplinaire_id'), n: 5, pastille: 'haut' },
        { cible: id(p, 'sanction.date_faits'), n: 6, pastille: 'haut' },
        { cible: bouton(p, 'Prononcer'), n: 7, pastille: 'haut' },
    ] });
    await bouton(p, 'Prononcer').click();
    await attendre(page, 1500);
    await sansMessages(page);
    await capturer(page, `${P}/3-06-resultat.png`, { zone: HAUT(520), defiler: false });
    await page.context().close();
}

/** Écrit une page du cahier de textes par « Autre séance » (fiches 3-07 et 3-08). */
async function ecrirePage(page, avecCaptures) {
    const main = page.locator('main');
    const autre = bouton(main, 'Autre séance');
    if (avecCaptures) await capturer(page, `${P}/3-07-1.png`, { zone: ENTETE, defiler: false, marques: [{ cible: autre, n: 1, pastille: 'haut' }] });
    await autre.click();
    await attendre(page, 800);
    const p = panneau(page);
    // Défaut D-24 : au premier choix, la classe n'est pas prise en compte. On choisit une autre
    // classe, puis la bonne, comme le dit la fiche.
    await p.locator('#champ-page-affectation').selectOption({ index: 2 });
    await attendre(page, 800);
    await p.locator('#champ-page-affectation').selectOption({ index: 1 });
    await attendre(page, 800);
    await id(p, 'page.heure_debut').fill('07:30');
    await id(p, 'page.titre').fill('Le conte : lecture et compréhension');
    await p.locator('#champ-page-contenu').fill('Lecture à voix haute du conte page 42. Questions de compréhension faites en classe.');
    await p.locator('#champ-page-travail').fill('Relire le conte et répondre aux questions 4 et 5 page 43.');
    await attendre(page, 400);
    if (avecCaptures) {
        await capturer(page, `${P}/3-07-2.png`, { zone: p, marge: 0, defiler: false, marques: [
            { cible: p.locator('#champ-page-affectation'), n: 2, pastille: 'haut' },
            { cible: id(p, 'page.titre'), n: 3, pastille: 'haut' },
            { cible: p.locator('#champ-page-travail'), n: 4, pastille: 'haut' },
        ] });
    }
    await bouton(p, 'Enregistrer').click();
    await attendre(page, 1500);
    await sansMessages(page);
}

// 3-07 Remplir le cahier de textes -----------------------------------------------------------------------
async function cahier(navigateur, mdp) {
    const page = await session(navigateur, 'enseignant', mdp, '/cahier-textes');
    await ecrirePage(page, true);
    await capturer(page, `${P}/3-07-resultat.png`, { zone: HAUT(560), defiler: false });
    await bouton(page.locator('main'), 'Ma progression').click();
    await attendre(page, 800);
    await capturer(page, `${P}/3-07-3.png`, { zone: HAUT(460), defiler: false, marques: [
        { cible: bouton(page.locator('main'), 'Ma progression'), n: 5, pastille: 'haut' },
    ] });
    await page.context().close();
}

// 3-08 Contrôler les cahiers de textes ----------------------------------------------------------------------
async function controleCahiers(navigateur, mdp) {
    const prof = await session(navigateur, 'enseignant', mdp, '/cahier-textes');
    await ecrirePage(prof, false);
    await prof.context().close();
    const page = await session(navigateur, 'censeur', mdp);
    const entree = await allerA(page, 'Cahiers de textes');
    const main = page.locator('main');
    const viser = main.getByRole('button', { name: /viser/i }).first();
    await capturer(page, `${P}/3-08-1.png`, { zone: { x: 0, y: 0, width: 1366, height: 700 }, defiler: false, marques: [
        { cible: entree, n: 1 },
        { cible: main.locator('#choix-classe'), n: 2, pastille: 'haut' },
        { cible: viser, n: 3, pastille: 'haut' },
    ] });
    await viser.click().catch(() => {});
    await attendre(page, 1200);
    await sansMessages(page);
    await capturer(page, `${P}/3-08-resultat.png`, { zone: HAUT(560), defiler: false });
    await bouton(main, 'Séances sans cahier').click();
    await attendre(page, 800);
    await capturer(page, `${P}/3-08-2.png`, { zone: HAUT(420), defiler: false, marques: [{ cible: bouton(main, 'Séances sans cahier'), n: 4, pastille: 'haut' }] });
    await bouton(main, 'Avancement').click();
    await attendre(page, 800);
    await capturer(page, `${P}/3-08-3.png`, { zone: HAUT(420), defiler: false, marques: [{ cible: bouton(main, 'Avancement'), n: 5, pastille: 'haut' }] });
    await page.context().close();
}

// 3-09 Consulter la fiche d'un élève -------------------------------------------------------------------------
async function ficheEleve(navigateur, mdp) {
    const page = await session(navigateur, 'secretaire', mdp, '/eleves');
    const main = page.locator('main');
    await main.getByLabel('Rechercher').fill('BAMBA');
    await attendre(page, 1200);
    const ligne = main.locator('tbody tr').first();
    await capturer(page, `${P}/3-09-1.png`, { zone: HAUT(560), defiler: false, marques: [
        { cible: main.getByLabel('Rechercher'), n: 1, pastille: 'haut' },
        { cible: main.getByLabel('Classe'), n: 2, pastille: 'haut' },
        { cible: ligne.locator('a').first(), n: 3, pastille: 'gauche' },
    ] });
    await ligne.locator('a').first().click();
    await page.waitForURL(/\/eleves\/\d+/);
    await attendre(page, 800);
    const onglets = main.locator('nav').filter({ hasText: 'Responsables' }).first();
    await capturer(page, `${P}/3-09-2.png`, { zone: ENTETE, defiler: false, marques: [
        { cible: onglets, n: 4, pastille: 'gauche' },
        { cible: bouton(main, 'Plus'), n: 5, pastille: 'haut' },
    ] });
    await bouton(main, 'Finances').click();
    await attendre(page, 1200);
    await capturer(page, `${P}/3-09-3.png`, { zone: HAUT(600), defiler: false, marques: [{ cible: bouton(main, 'Finances'), n: 6, pastille: 'haut' }] });
    const url = page.url();
    await page.context().close();
    const tel = await session(navigateur, 'secretaire', mdp, new URL(url).pathname, 'telephone');
    await capturer(tel, `${P}/3-09-resultat.png`, { defiler: false });
    await tel.context().close();
}

// 3-10 Délivrer un certificat de scolarité ou une attestation ------------------------------------------------------
async function documents(navigateur, mdp) {
    const page = await session(navigateur, 'secretaire', mdp);
    await ficheDuPremierEleve(page, '6e 1');
    const main = page.locator('main');
    await bouton(main, 'Documents').click();
    await attendre(page, 800);
    const certificat = bouton(main, 'Certificat de scolarité');
    await capturer(page, `${P}/3-10-1.png`, { zone: HAUT(600), defiler: false, marques: [
        { cible: bouton(main, 'Documents'), n: 1, pastille: 'haut' },
        { cible: certificat, n: 2, pastille: 'haut' },
    ] });
    const [pdf] = await Promise.all([
        page.context().waitForEvent('page', { timeout: 8000 }).catch(() => null),
        page.waitForEvent('download', { timeout: 8000 }).catch(() => null),
        certificat.click(),
    ]);
    if (pdf && pdf.close) await pdf.close().catch(() => {});
    await attendre(page, 1500);
    await sansMessages(page);
    await capturer(page, `${P}/3-10-2.png`, { zone: HAUT(600), defiler: false });
    await page.context().close();
    const registre = await session(navigateur, 'secretaire', mdp, '/documents');
    const lienDocuments = registre.locator('aside nav').getByRole('link', { name: 'Documents' }).first();
    if (!(await lienDocuments.isVisible().catch(() => false))) {
        await registre.locator('aside nav').getByText(/^Aussi/).first().click().catch(() => {});
        await attendre(registre, 400);
    }
    await capturer(registre, `${P}/3-10-resultat.png`, { zone: { x: 0, y: 0, width: 1366, height: 460 }, defiler: false, marques: [
        { cible: lienDocuments, n: 3 },
    ] });
    await registre.context().close();
    return;
    await page.context().close();
}

// 3-11 Suivre les impayés et relancer les familles -------------------------------------------------------------
async function impayes(navigateur, mdp) {
    const page = await session(navigateur, 'comptable', mdp);
    const entree = await allerA(page, 'Impayés');
    const main = page.locator('main');
    const cases = main.locator('tbody input[type=checkbox]');
    await cases.nth(0).check();
    await cases.nth(1).check();
    await attendre(page, 500);
    await capturer(page, `${P}/3-11-1.png`, { zone: { x: 0, y: 0, width: 1366, height: 700 }, defiler: false, marques: [
        { cible: entree, n: 1 },
        { cible: id(main, 'classeId'), n: 2, pastille: 'haut' },
        { cible: cases.nth(0), n: 3, pastille: 'gauche' },
    ] });
    const relancer = bouton(main, 'Relancer par e-mail');
    await relancer.scrollIntoViewIfNeeded();
    await capturer(page, `${P}/3-11-2.png`, { zone: relancer.locator('xpath=ancestor::div[2]'), marques: [
        { cible: bouton(main, 'Lettres PDF'), n: 4, pastille: 'haut' },
        { cible: relancer, n: 5, pastille: 'haut' },
    ] });
    await relancer.click();
    await attendre(page, 1500);
    await sansMessages(page);
    const apercu = section(page, 'Aperçu des relances');
    if (await apercu.count()) await capturer(page, `${P}/3-11-resultat.png`, { zone: apercu });
    else await capturer(page, `${P}/3-11-resultat.png`, { zone: HAUT(700) });
    await page.context().close();
}

/** Saisit une dépense (fiches 3-12 et 3-13). */
async function saisirDepense(page, montant, avecCaptures) {
    const main = page.locator('main');
    // Défaut D-25 : le bouton « Nouvelle dépense » n'apparaît pas. On ouvre le vrai panneau par son action.
    if (avecCaptures) {
        await capturer(page, `${P}/3-12-1.png`, { zone: { x: 0, y: 0, width: 1366, height: 520 }, defiler: false, marques: [
            { cible: page.locator('aside nav').getByRole('link', { name: 'Dépenses' }).first(), n: 1 },
            { cible: main.locator('h1').first(), n: 2, pastille: 'droite', cadre: false },
        ] });
    }
    await appelerAction(page, 'ouvrirCreation');
    const p = panneau(page);
    if ((await id(p, 'categorieId').locator('option').count()) < 2) {
        await id(p, 'nouvelleCategorie').fill('Fournitures de bureau');
        if (avecCaptures) {
            await capturer(page, `${P}/3-12-3.png`, { zone: p, marge: 0, defiler: false, marques: [
                { cible: id(p, 'nouvelleCategorie'), n: 3, pastille: 'haut' },
                { cible: bouton(p, 'Ajouter'), n: 4, pastille: 'haut' },
            ] });
        }
        await bouton(p, 'Ajouter').click();
        await attendre(page, 1200);
        await sansMessages(page);
    }
    await id(p, 'categorieId').selectOption({ index: 1 });
    await id(p, 'libelle').fill('Achat de craies et de marqueurs');
    await id(p, 'beneficiaire').fill('Librairie du Plateau');
    await id(p, 'montant').fill(montant);
    await id(p, 'mode').selectOption({ index: 0 }).catch(() => {});
    await id(p, 'categorieId').evaluate((e) => e.scrollIntoView({ block: 'center' }));
    await attendre(page, 300);
    if (avecCaptures) {
        await capturer(page, `${P}/3-12-2.png`, { zone: p, marge: 0, defiler: false, marques: [
            { cible: id(p, 'categorieId'), n: 5, pastille: 'haut' },
            { cible: id(p, 'libelle'), n: 6, pastille: 'haut' },
            { cible: id(p, 'montant'), n: 7, pastille: 'haut' },
            { cible: bouton(p, 'Enregistrer la dépense'), n: 8, pastille: 'haut' },
        ] });
    }
    await bouton(p, 'Enregistrer la dépense').click();
    await attendre(page, 1500);
    await sansMessages(page);
}

// 3-12 Saisir une dépense --------------------------------------------------------------------------------
async function depense(navigateur, mdp) {
    const page = await session(navigateur, 'comptable', mdp);
    await allerA(page, 'Dépenses');
    await saisirDepense(page, '45000', true);
    await capturer(page, `${P}/3-12-resultat.png`, { zone: HAUT(460), defiler: false });
    await page.context().close();
}

// 3-13 Valider les dépenses et les remises -------------------------------------------------------------------
async function validations(navigateur, mdp) {
    const compta = await session(navigateur, 'comptable', mdp);
    await allerA(compta, 'Dépenses');
    await saisirDepense(compta, '450000', false);
    await compta.context().close();
    const page = await session(navigateur, 'directeur', mdp);
    const entree = await allerA(page, 'À valider');
    const main = page.locator('main');
    const valider = main.getByRole('button', { name: 'Valider', exact: true }).first();
    await capturer(page, `${P}/3-13-1.png`, { zone: { x: 0, y: 0, width: 1366, height: 560 }, defiler: false, marques: [
        { cible: entree, n: 1 },
        { cible: valider, n: 2, pastille: 'haut' },
        { cible: main.getByRole('button', { name: 'Refuser', exact: true }).first(), n: 3, pastille: 'haut' },
    ] });
    await valider.click();
    await attendre(page, 1500);
    await sansMessages(page);
    await capturer(page, `${P}/3-13-resultat.png`, { zone: HAUT(400), defiler: false });
    await page.context().close();
}

// 3-14 Absences et heures des enseignants --------------------------------------------------------------------
async function absencesEnseignants(navigateur, mdp) {
    const page = await session(navigateur, 'surveillant', mdp);
    const entree = await allerA(page, 'Absences des enseignants');
    const main = page.locator('main');
    const saisir = bouton(main, 'Saisir une absence ou un retard');
    await capturer(page, `${P}/3-14-1.png`, { zone: { x: 0, y: 0, width: 1366, height: 520 }, defiler: false, marques: [
        { cible: entree, n: 1 },
        { cible: saisir, n: 2, pastille: 'haut' },
    ] });
    await saisir.click();
    await attendre(page, 800);
    const p = panneau(page);
    await p.locator('select').first().selectOption({ index: 1 });
    await attendre(page, 600);
    await capturer(page, `${P}/3-14-2.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: p.locator('select').first(), n: 3, pastille: 'haut' },
        { cible: bouton(p, 'Enregistrer'), n: 4, pastille: 'haut' },
    ] });
    await bouton(p, 'Enregistrer').click();
    await attendre(page, 1500);
    await sansMessages(page);
    await capturer(page, `${P}/3-14-3.png`, { zone: HAUT(460), defiler: false });
    await page.context().close();
    const dir = await session(navigateur, 'directeur', mdp);
    const heures = await allerA(dir, 'Heures des enseignants');
    await capturer(dir, `${P}/3-14-resultat.png`, { zone: { x: 0, y: 0, width: 1366, height: 560 }, defiler: false, marques: [
        { cible: heures, n: 5 },
        { cible: dir.locator('main').getByText('Exporter pour la paie').first(), n: 6, pastille: 'haut' },
    ] });
    await dir.context().close();
}

// 3-15 Publier une annonce -------------------------------------------------------------------------------------
async function annonce(navigateur, mdp) {
    const page = await session(navigateur, 'secretaire', mdp);
    const entree = await allerA(page, 'Annonces');
    const main = page.locator('main');
    const publier = bouton(main, 'Publier une annonce');
    await capturer(page, `${P}/3-15-1.png`, { zone: { x: 0, y: 0, width: 1366, height: 520 }, defiler: false, marques: [
        { cible: entree, n: 1 },
        { cible: publier, n: 2, pastille: 'haut' },
    ] });
    await publier.click();
    await attendre(page, 800);
    const p = panneau(page);
    await id(p, 'annonce.titre').fill('Réunion des parents de 3e');
    await p.locator('#champ-annonce-contenu').fill('Les parents des élèves de 3e sont invités à une réunion le samedi 9 janvier 2027 à 9 h, dans la salle polyvalente.');
    await p.getByLabel('Un niveau').check();
    await attendre(page, 700);
    await p.locator('#champ-annonce-niveau').selectOption({ index: 4 }).catch(() => p.locator('#champ-annonce-niveau').selectOption({ index: 1 }));
    await attendre(page, 500);
    await capturer(page, `${P}/3-15-2.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: id(p, 'annonce.titre'), n: 3, pastille: 'haut' },
        { cible: p.locator('#champ-annonce-contenu'), n: 4, pastille: 'haut' },
        { cible: p.getByLabel('Un niveau').locator('xpath=ancestor::label[1]'), n: 5, pastille: 'gauche' },
        { cible: bouton(p, 'Publier'), n: 6, pastille: 'haut' },
    ] });
    await bouton(p, 'Publier').click();
    await attendre(page, 1500);
    await sansMessages(page);
    await capturer(page, `${P}/3-15-resultat.png`, { zone: HAUT(460), defiler: false });
    await page.context().close();
}

// 3-16 Imprimer les courriers des familles sans e-mail ------------------------------------------------------------
async function courriers(navigateur, mdp) {
    const surv = await session(navigateur, 'surveillant', mdp, '/discipline');
    const p = await prononcerSanction(surv, 'BAMBA');
    await bouton(p, 'Prononcer').click();
    await attendre(surv, 1500);
    await surv.context().close();
    const page = await session(navigateur, 'secretaire', mdp);
    const entree = await allerA(page, 'Courriers aux familles');
    const main = page.locator('main');
    const imprimer = main.getByRole('button', { name: /^Imprimer/ }).first();
    await capturer(page, `${P}/3-16-1.png`, { zone: { x: 0, y: 0, width: 1366, height: 600 }, defiler: false, marques: [
        { cible: entree, n: 1 },
        { cible: imprimer, n: 2, pastille: 'haut' },
    ] });
    await Promise.all([page.waitForEvent('download', { timeout: 10000 }).catch(() => null), imprimer.click().catch(() => {})]);
    await attendre(page, 1500);
    await sansMessages(page);
    await capturer(page, `${P}/3-16-resultat.png`, { zone: HAUT(600), defiler: false });
    await page.context().close();
}

// 3-17 L'infirmerie : passage d'un élève --------------------------------------------------------------------
async function infirmerie(navigateur, mdp) {
    const compte = compteTemporaire('infirmier', '0707009970', 'KOFFI', 'Adjoua');
    const page = await session(navigateur, compte, mdp);
    const entree = await allerA(page, 'Infirmerie');
    const main = page.locator('main');
    // Défaut D-25 : les boutons « Nouveau passage » et « Nouvelle visite médicale » n'apparaissent pas.
    await capturer(page, `${P}/3-17-1.png`, { zone: { x: 0, y: 0, width: 1366, height: 520 }, defiler: false, marques: [
        { cible: entree, n: 1 },
        { cible: main.locator('h1').first(), n: 2, pastille: 'droite', cadre: false },
    ] });
    await appelerAction(page, 'ouvrirPassage');
    const p = panneau(page);
    await id(p, 'recherche').fill('BAMBA');
    await attendre(page, 1200);
    await id(p, 'inscriptionId').selectOption({ index: 1 });
    await id(p, 'motif').fill('Maux de tête');
    await p.locator('#soins').fill('Repos de 20 minutes, un verre d’eau.');
    await id(p, 'suite').selectOption({ index: 0 }).catch(() => {});
    await attendre(page, 300);
    await capturer(page, `${P}/3-17-2.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: id(p, 'recherche'), n: 3, pastille: 'haut' },
        { cible: id(p, 'motif'), n: 4, pastille: 'haut' },
        { cible: id(p, 'suite'), n: 5, pastille: 'haut' },
        { cible: p.locator('button[type=submit]').last(), n: 6, pastille: 'haut' },
    ] });
    await p.locator('button[type=submit]').last().click();
    await attendre(page, 1500);
    await sansMessages(page);
    await capturer(page, `${P}/3-17-resultat.png`, { zone: HAUT(460), defiler: false });
    await page.context().close();
}

