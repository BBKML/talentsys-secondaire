// Partie 4 — Les évaluations : captures des fiches 4-01 à 4-07.
// Les fiches créent des évaluations et des notes : la base de démonstration est copiée avant la
// première fiche et restaurée après chacune (voir aides.mjs).

import { attendre, capturer } from './outils.mjs';
import { HAUT, allerA, bouton, capturerPdf, executerFiches, id, panneau, sansMessages, session } from './aides.mjs';

const P = 'partie-4';

const FICHES = {
    '4-01': creerEvaluation, '4-02': saisirNotes, '4-03': absentDispense, '4-04': corrigerNote,
    '4-05': releve, '4-06': suivi, '4-07': consulter,
};

export async function executer(navigateur, mdp) {
    await executerFiches(P, FICHES, navigateur, mdp);
}

const cases = (page) => page.locator('main input[data-inscription]');

/** Crée une évaluation depuis « Notes » (ordinateur) et rend l'adresse de sa page de saisie. */
async function nouvelleEvaluation(page, titre, captures = false) {
    const main = page.locator('main');
    const nouvelle = bouton(main, 'Nouvelle évaluation');
    if (captures) {
        await capturer(page, `${P}/4-01-1.png`, { zone: { x: 0, y: 0, width: 1366, height: 600 }, defiler: false, marques: [
            { cible: page.locator('aside nav').getByRole('link', { name: 'Notes', exact: true }).first(), n: 1 },
            { cible: id(main, 'cours'), n: 2, pastille: 'haut' },
            { cible: id(main, 'periode'), n: 3, pastille: 'haut' },
            { cible: nouvelle, n: 4, pastille: 'haut' },
        ] });
    }
    await nouvelle.click();
    await attendre(page, 800);
    const p = panneau(page);
    await id(p, 'evaluation.titre').fill(titre);
    if (captures) {
        await capturer(page, `${P}/4-01-2.png`, { zone: p, marge: 0, defiler: false, marques: [
            { cible: id(p, 'evaluation.type_evaluation_id'), n: 5, pastille: 'haut' },
            { cible: id(p, 'evaluation.date_evaluation'), n: 6, pastille: 'haut' },
            { cible: id(p, 'evaluation.bareme'), n: 7, pastille: 'haut' },
            { cible: id(p, 'evaluation.titre'), n: 8, pastille: 'haut' },
            { cible: bouton(p, 'Créer et saisir les notes'), n: 9, pastille: 'haut' },
        ] });
    }
    await bouton(p, 'Créer et saisir les notes').click();
    await page.waitForURL(/\/notes\/evaluations\/\d+/);
    await attendre(page, 1000);
    await sansMessages(page);
    return new URL(page.url()).pathname;
}

async function noter(page, valeurs) {
    for (const [i, v] of valeurs.entries()) {
        const c = cases(page).nth(i);
        await c.fill(v);
        await c.press('Enter');
        await attendre(page, 500);
    }
    await attendre(page, 1200);
}

// 4-01 Créer une évaluation ------------------------------------------------------------------------------
async function creerEvaluation(navigateur, mdp) {
    const page = await session(navigateur, 'enseignant', mdp);
    await allerA(page, 'Notes');
    await nouvelleEvaluation(page, 'Le conte', true);
    await capturer(page, `${P}/4-01-resultat.png`, { zone: HAUT(560), defiler: false });
    await page.context().close();
}

// 4-02 Saisir les notes (téléphone) ---------------------------------------------------------------------
async function saisirNotes(navigateur, mdp) {
    const bureau = await session(navigateur, 'enseignant', mdp, '/notes');
    const chemin = await nouvelleEvaluation(bureau, 'Le conte');
    await bureau.context().close();
    const page = await session(navigateur, 'enseignant', mdp, chemin, 'telephone');
    await capturer(page, `${P}/4-02-1.png`, { defiler: false, marques: [
        { cible: cases(page).first(), n: 1, pastille: 'gauche' },
    ] });
    await noter(page, ['12', '15,5', '9']);
    await cases(page).nth(3).scrollIntoViewIfNeeded();
    await capturer(page, `${P}/4-02-2.png`, { defiler: false, marques: [
        { cible: cases(page).nth(1), n: 2, pastille: 'gauche' },
    ] });
    const terminer = bouton(page.locator('main'), 'Terminer');
    await terminer.scrollIntoViewIfNeeded();
    await attendre(page, 400);
    await capturer(page, `${P}/4-02-3.png`, { defiler: false, marques: [{ cible: terminer, n: 3, pastille: 'haut' }] });
    await terminer.click();
    await attendre(page, 1500);
    await sansMessages(page);
    await page.locator('main aside').scrollIntoViewIfNeeded();
    await capturer(page, `${P}/4-02-resultat.png`, { defiler: false });
    await page.context().close();
}

// 4-03 Élève absent ou dispensé (téléphone) --------------------------------------------------------------
async function absentDispense(navigateur, mdp) {
    const bureau = await session(navigateur, 'enseignant', mdp, '/notes');
    const chemin = await nouvelleEvaluation(bureau, 'Le conte');
    await bureau.context().close();
    const page = await session(navigateur, 'enseignant', mdp, chemin, 'telephone');
    await noter(page, ['a', 'aj']);
    const ligne3 = page.locator('main tbody tr').nth(2);
    await ligne3.getByRole('button', { name: /^Dispensé/ }).click();
    await attendre(page, 1500);
    await page.locator('main tbody tr').first().scrollIntoViewIfNeeded();
    await capturer(page, `${P}/4-03-1.png`, { defiler: false, marques: [
        { cible: cases(page).nth(0), n: 1, pastille: 'gauche' },
        { cible: cases(page).nth(1), n: 2, pastille: 'gauche' },
        { cible: ligne3.getByRole('button', { name: /^Dispensé/ }), n: 3, pastille: 'gauche' },
    ] });
    await page.context().close();
    const ordi = await session(navigateur, 'enseignant', mdp, chemin);
    await capturer(ordi, `${P}/4-03-resultat.png`, { zone: HAUT(700), defiler: false });
    await ordi.context().close();
}

// 4-04 Corriger une note déjà enregistrée -----------------------------------------------------------------
async function corrigerNote(navigateur, mdp) {
    const page = await session(navigateur, 'enseignant', mdp, '/notes');
    await nouvelleEvaluation(page, 'Le conte');
    await noter(page, ['12', '15,5', '9']);
    await bouton(page.locator('main'), 'Terminer').click();
    await attendre(page, 1500);
    await sansMessages(page);
    const c = cases(page).nth(2);
    await c.fill('11');
    await c.press('Enter');
    await attendre(page, 2000);
    const modifiee = page.locator('main tbody tr').nth(2).getByRole('button', { name: /Modifiée/ });
    await capturer(page, `${P}/4-04-1.png`, { zone: HAUT(600), defiler: false, marques: [
        { cible: c, n: 1, pastille: 'gauche' },
        { cible: modifiee, n: 2, pastille: 'droite' },
    ] });
    await modifiee.click();
    await attendre(page, 900);
    await capturer(page, `${P}/4-04-resultat.png`, { zone: panneau(page), marge: 0, defiler: false });
    await page.context().close();
}

// 4-05 Imprimer le relevé de notes ------------------------------------------------------------------------
async function releve(navigateur, mdp) {
    const page = await session(navigateur, 'enseignant', mdp, '/notes');
    const main = page.locator('main');
    const lienReleve = main.getByRole('link', { name: 'Relevé de notes', exact: true }).first();
    const imprimer = bouton(main, 'Imprimer la classe');
    await capturer(page, `${P}/4-05-1.png`, { zone: HAUT(560), defiler: false, marques: [
        { cible: id(main, 'cours'), n: 1, pastille: 'haut' },
        { cible: id(main, 'periode'), n: 2, pastille: 'haut' },
        { cible: lienReleve, n: 3, pastille: 'haut' },
        { cible: imprimer, n: 4, pastille: 'haut' },
    ] });
    const adresse = await lienReleve.getAttribute('href');
    await capturerPdf(page, adresse, `${P}/4-05-resultat.png`, { hauteur: 900 });
    await imprimer.click();
    await attendre(page, 500);
    await capturer(page, `${P}/4-05-2.png`, { zone: HAUT(560), defiler: false });
    await page.context().close();
}

// 4-06 Suivre la saisie des notes et relancer -----------------------------------------------------------------
async function suivi(navigateur, mdp) {
    // Une évaluation sans note : la saisie du français en 6e 1 n'est plus complète, « Relancer » apparaît.
    const ens = await session(navigateur, 'enseignant', mdp, '/notes');
    await nouvelleEvaluation(ens, 'Le conte');
    await ens.context().close();
    const page = await session(navigateur, 'censeur', mdp);
    const entree = await allerA(page, 'Suivi des notes');
    const main = page.locator('main');
    const ligne = main.locator('tbody tr', { hasText: 'Français' }).first();
    const voir = ligne.getByRole('button', { name: 'Voir', exact: true });
    const relancer = ligne.getByRole('button', { name: 'Relancer', exact: true });
    await capturer(page, `${P}/4-06-1.png`, { zone: { x: 0, y: 0, width: 1366, height: 768 }, defiler: false, marques: [
        { cible: entree, n: 1 },
        { cible: id(main, 'periode'), n: 2, pastille: 'haut' },
        { cible: voir, n: 3, pastille: 'gauche' },
        { cible: relancer, n: 4, pastille: 'haut' },
    ] });
    if (await relancer.isVisible().catch(() => false)) {
        await relancer.click();
        await attendre(page, 1200);
        await sansMessages(page);
    }
    await voir.click();
    await attendre(page, 900);
    const p = panneau(page);
    await capturer(page, `${P}/4-06-resultat.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: p.getByRole('link', { name: 'Ouvrir', exact: true }).first(), n: 5, pastille: 'gauche' },
        { cible: p.getByRole('link', { name: 'Relevé de notes', exact: true }), n: 6, pastille: 'haut' },
    ] });
    await page.context().close();
}

// 4-07 Consulter les notes d'une classe ---------------------------------------------------------------------
async function consulter(navigateur, mdp) {
    const page = await session(navigateur, 'directeur', mdp);
    const entree = await allerA(page, 'Consulter les notes');
    const main = page.locator('main');
    await id(main, 'classe').selectOption({ label: '6e 1' }).catch(() => id(main, 'classe').selectOption({ index: 1 }));
    await attendre(page, 1200);
    await id(main, 'evaluation').selectOption({ index: 1 }).catch(() => {});
    await attendre(page, 1500);
    await capturer(page, `${P}/4-07-1.png`, { zone: { x: 0, y: 0, width: 1366, height: 768 }, defiler: false, marques: [
        { cible: entree, n: 1 },
        { cible: id(main, 'periode'), n: 2, pastille: 'haut' },
        { cible: id(main, 'classe'), n: 3, pastille: 'haut' },
        { cible: id(main, 'evaluation'), n: 4, pastille: 'haut' },
    ] });
    await page.context().close();
}
