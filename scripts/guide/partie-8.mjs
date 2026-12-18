// Partie 8 — Les modules complémentaires : captures des fiches 8-01 à 8-11.
// Les fiches créent des données (opération du COGES, réunion, club, mouvement de stock…) : la base
// de démonstration est copiée avant la première fiche et restaurée après chacune (voir aides.mjs).
// Le jeu de démonstration n'a ni trésorier du COGES ni bibliothécaire : des comptes provisoires sont
// créés pour ces fiches et effacés par la restauration.

import { attendre, capturer, ouvrir, tinker } from './outils.mjs';
import { HAUT, allerA, bouton, compteTemporaire, confirmation, executerFiches, id, lien, panneau, sansMessages, session } from './aides.mjs';

const P = 'partie-8';
const ECRAN = { x: 0, y: 0, width: 1366, height: 768 };

const FICHES = {
    '8-01': coges, '8-02': reunions, '8-03': clubs, '8-04': stock, '8-05': prets,
    '8-06': contrats, '8-07': paie, '8-08': bibliotheque, '8-09': groupe, '8-10': journal, '8-11': coursEnLigne,
};

export async function executer(navigateur, mdp) {
    await executerFiches(P, FICHES, navigateur, mdp);
}

/** Choisit la première vraie option d'une liste (après « Choisir… »). */
async function premiereOption(liste) {
    const valeurs = await liste.locator('option').evaluateAll((os) => os.map((o) => o.value).filter((v) => v !== ''));
    if (valeurs.length) await liste.selectOption(valeurs[0]);
}

async function confirmerSiDemande(page, nom) {
    const c = confirmation(page);
    if (await bouton(c, nom).isVisible().catch(() => false)) {
        await bouton(c, nom).click();
        await attendre(page, 1200);
    }
}

// 8-01 COGES ------------------------------------------------------------------------------------------------
async function coges(navigateur, mdp) {
    // Le directeur active le COGES (une fois), puis le trésorier saisit les opérations.
    const dir = await session(navigateur, 'directeur', mdp, '/coges');
    const activer = bouton(dir.locator('main'), 'Activer le COGES');
    if (await activer.isVisible().catch(() => false)) {
        await capturer(dir, `${P}/8-01-1.png`, { zone: HAUT(500), defiler: false, marques: [{ cible: activer, n: 1, pastille: 'haut' }] });
        await activer.click();
        await attendre(dir, 800);
        await confirmerSiDemande(dir, 'Activer le COGES');
        await confirmerSiDemande(dir, 'Activer');
        await sansMessages(dir);
    }
    await dir.context().close();

    const tel = compteTemporaire('tresorier_coges', '0707000801', 'YAO', 'Clémentine');
    const page = await session(navigateur, tel, mdp);
    const entree = await allerA(page, 'COGES');
    const main = page.locator('main');
    await capturer(page, `${P}/8-01-2.png`, { zone: ECRAN, defiler: false, marques: [
        { cible: entree, n: 2 },
        { cible: bouton(main, 'Nouvelle recette'), n: 3, pastille: 'haut' },
        { cible: bouton(main, 'Nouvelle dépense'), n: 4, pastille: 'haut' },
    ] });
    await bouton(main, 'Nouvelle recette').click();
    await attendre(page, 900);
    const p = panneau(page);
    await premiereOption(id(p, 'operation.categorie'));
    await id(p, 'operation.libelle').fill('Subvention de fonctionnement, 1er trimestre');
    await id(p, 'operation.montant').fill('150000');
    await capturer(page, `${P}/8-01-3.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: id(p, 'operation.categorie'), n: 5, pastille: 'haut' },
        { cible: id(p, 'operation.libelle'), n: 6, pastille: 'haut' },
        { cible: id(p, 'operation.montant'), n: 7, pastille: 'haut' },
        { cible: bouton(p, 'Enregistrer'), n: 8, pastille: 'haut' },
    ] });
    await bouton(p, 'Enregistrer').click();
    await attendre(page, 1500);
    await sansMessages(page);
    await capturer(page, `${P}/8-01-resultat.png`, { zone: HAUT(704), defiler: false });
    await page.context().close();
}

// 8-02 Réunions ---------------------------------------------------------------------------------------------
async function reunions(navigateur, mdp) {
    const page = await session(navigateur, 'censeur', mdp);
    const entree = await allerA(page, 'Réunions');
    const main = page.locator('main');
    await capturer(page, `${P}/8-02-1.png`, { zone: ECRAN, defiler: false, marques: [
        { cible: entree, n: 1 },
        { cible: bouton(main, 'Programmer une réunion'), n: 2, pastille: 'haut' },
    ] });
    await bouton(main, 'Programmer une réunion').click();
    await attendre(page, 900);
    const p = panneau(page);
    await premiereOption(id(p, 'saisie.type'));
    await id(p, 'saisie.titre').fill('Réunion des parents de 6e');
    await id(p, 'saisie.debut_le').fill('2026-12-19T09:00');
    await id(p, 'saisie.lieu').fill('Salle polyvalente');
    // Une réunion de parents exige au moins une classe convoquée.
    const classe = p.getByLabel('6e 1', { exact: true });
    await classe.check();
    await attendre(page, 400);
    await capturer(page, `${P}/8-02-2.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: id(p, 'saisie.type'), n: 3, pastille: 'haut' },
        { cible: id(p, 'saisie.titre'), n: 4, pastille: 'haut' },
        { cible: id(p, 'saisie.debut_le'), n: 5, pastille: 'haut' },
        { cible: id(p, 'saisie.lieu'), n: 6, pastille: 'haut' },
        { cible: classe, n: 7, pastille: 'gauche' },
        { cible: bouton(p, 'Programmer'), n: 8, pastille: 'haut' },
    ] });
    await bouton(p, 'Programmer').click();
    await p.waitFor({ state: 'hidden', timeout: 10000 }).catch(() => {});
    await attendre(page, 1200);
    await sansMessages(page);
    await capturer(page, `${P}/8-02-resultat.png`, { zone: HAUT(704), defiler: false });
    await page.context().close();
}

// 8-03 Clubs et activités -----------------------------------------------------------------------------------
async function clubs(navigateur, mdp) {
    const page = await session(navigateur, 'surveillant', mdp);
    const entree = await allerA(page, 'Clubs et activités');
    const main = page.locator('main');
    await capturer(page, `${P}/8-03-1.png`, { zone: ECRAN, defiler: false, marques: [
        { cible: entree, n: 1 },
        { cible: bouton(main, 'Créer un club'), n: 2, pastille: 'haut' },
    ] });
    await bouton(main, 'Créer un club').click();
    await attendre(page, 900);
    const p = panneau(page);
    await id(p, 'saisie.nom').fill('Club de lecture');
    if (await id(p, 'saisie.encadreur_id').isVisible().catch(() => false)) await premiereOption(id(p, 'saisie.encadreur_id'));
    await capturer(page, `${P}/8-03-2.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: id(p, 'saisie.nom'), n: 3, pastille: 'haut' },
        { cible: id(p, 'saisie.encadreur_id'), n: 4, pastille: 'haut' },
        { cible: id(p, 'saisie.type_frais_id'), n: 5, pastille: 'haut' },
        { cible: bouton(p, 'Créer'), n: 6, pastille: 'haut' },
    ] });
    await bouton(p, 'Créer').click();
    await p.waitFor({ state: 'hidden', timeout: 10000 }).catch(() => {});
    await attendre(page, 1200);
    await sansMessages(page);
    await capturer(page, `${P}/8-03-resultat.png`, { zone: HAUT(704), defiler: false });
    await page.context().close();
}

// 8-04 Stock et inventaires ---------------------------------------------------------------------------------
async function stock(navigateur, mdp) {
    const page = await session(navigateur, '+2250707000006', mdp);
    const entree = await allerA(page, 'Stock');
    const main = page.locator('main');
    await capturer(page, `${P}/8-04-1.png`, { zone: ECRAN, defiler: false, marques: [
        { cible: entree, n: 1 },
        { cible: id(main, 'magasinId'), n: 2, pastille: 'haut' },
        { cible: bouton(main, 'Entrée en stock'), n: 3, pastille: 'haut' },
        { cible: bouton(main, 'Sortie'), n: 4, pastille: 'haut' },
    ] });
    await bouton(main, 'Entrée en stock').click();
    await attendre(page, 900);
    const p = panneau(page);
    await premiereOption(id(p, 'mouvement.article_id'));
    await id(p, 'mouvement.quantite').fill('20');
    if (await id(p, 'mouvement.prix_unitaire').isVisible().catch(() => false)) await id(p, 'mouvement.prix_unitaire').fill('2500');
    if (await id(p, 'mouvement.fournisseur').isVisible().catch(() => false)) await id(p, 'mouvement.fournisseur').fill('Librairie du Plateau');
    await capturer(page, `${P}/8-04-2.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: id(p, 'mouvement.article_id'), n: 5, pastille: 'haut' },
        { cible: id(p, 'mouvement.quantite'), n: 6, pastille: 'haut' },
        { cible: bouton(p, 'Enregistrer'), n: 7, pastille: 'haut' },
    ] });
    await bouton(p, 'Enregistrer').click();
    await attendre(page, 1800);
    await sansMessages(page);
    await capturer(page, `${P}/8-04-resultat.png`, { zone: HAUT(704), defiler: false });
    await page.context().close();
}

// 8-05 Prêts de matériel ------------------------------------------------------------------------------------
async function prets(navigateur, mdp) {
    const page = await session(navigateur, '+2250707000006', mdp);
    const entree = await allerA(page, 'Prêts');
    const main = page.locator('main');
    const retour = main.getByRole('button', { name: 'Retour', exact: true }).first();
    await capturer(page, `${P}/8-05-1.png`, { zone: ECRAN, defiler: false, marques: [
        { cible: entree, n: 1 },
        { cible: bouton(main, 'Nouveau prêt'), n: 2, pastille: 'haut' },
        { cible: retour, n: 5, pastille: 'gauche' },
    ] });
    await bouton(main, 'Nouveau prêt').click();
    await attendre(page, 900);
    await capturer(page, `${P}/8-05-2.png`, { zone: panneau(page), marge: 0, defiler: false });
    await page.keyboard.press('Escape');
    await attendre(page, 600);
    if (await retour.isVisible().catch(() => false)) {
        await retour.click();
        await attendre(page, 900);
        await capturer(page, `${P}/8-05-resultat.png`, { zone: panneau(page), marge: 0, defiler: false });
    }
    await page.context().close();
}

// 8-06 Contrats du personnel --------------------------------------------------------------------------------
async function contrats(navigateur, mdp) {
    const page = await session(navigateur, 'comptable', mdp);
    const entree = await allerA(page, 'Personnel et paie');
    const main = page.locator('main');
    await capturer(page, `${P}/8-06-1.png`, { zone: ECRAN, defiler: false, marques: [
        { cible: entree, n: 1 },
        { cible: page.locator('nav[aria-label="Sections du personnel et de la paie"]').getByRole('button', { name: 'Contrats' }), n: 2, pastille: 'haut' },
        { cible: bouton(main, 'Nouveau contrat'), n: 3, pastille: 'haut' },
    ] });
    await bouton(main, 'Nouveau contrat').click();
    await attendre(page, 900);
    const p = panneau(page);
    await capturer(page, `${P}/8-06-2.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: id(p, 'contrat.personnel_id'), n: 4, pastille: 'haut' },
        { cible: id(p, 'contrat.type'), n: 5, pastille: 'haut' },
        { cible: id(p, 'contrat.date_debut'), n: 6, pastille: 'haut' },
        { cible: bouton(p, 'Enregistrer le contrat'), n: 7, pastille: 'haut' },
    ] });
    await page.keyboard.press('Escape');
    await attendre(page, 600);
    const echeances = page.locator('nav[aria-label="Sections du personnel et de la paie"]').getByRole('button', { name: /^Fins de contrat/ });
    await echeances.click();
    await attendre(page, 1200);
    await capturer(page, `${P}/8-06-resultat.png`, { zone: HAUT(704), defiler: false });
    await page.context().close();
}

// 8-07 Préparer la paie -------------------------------------------------------------------------------------
async function paie(navigateur, mdp) {
    const page = await session(navigateur, 'comptable', mdp, '/personnel-paie?onglet=taux');
    await attendre(page, 800);
    await capturer(page, `${P}/8-07-1.png`, { zone: HAUT(704), defiler: false });
    await ouvrir(page, '/personnel-paie?onglet=salaires');
    const main = page.locator('main');
    const preparer = bouton(main, 'Préparer les bulletins du mois');
    await capturer(page, `${P}/8-07-2.png`, { zone: HAUT(560), defiler: false, marques: [
        { cible: id(main, 'mois'), n: 3, pastille: 'haut' },
        { cible: preparer, n: 4, pastille: 'haut' },
    ] });
    await preparer.click();
    await attendre(page, 2500);
    await confirmerSiDemande(page, 'Préparer');
    await sansMessages(page);
    await capturer(page, `${P}/8-07-resultat.png`, { zone: HAUT(704), defiler: false });
    await page.context().close();
}

// 8-08 Bibliothèque -----------------------------------------------------------------------------------------
async function bibliotheque(navigateur, mdp) {
    const tel = compteTemporaire('bibliothecaire', '0707000802', 'KOUASSI', 'Estelle');
    const page = await session(navigateur, tel, mdp);
    const entree = await allerA(page, 'Bibliothèque');
    const main = page.locator('main');
    // Le bouton de l'en-tête dépend de l'onglet : « Ajouter un livre » est sur l'onglet « Livres du CDI ».
    const onglet = main.getByRole('button', { name: 'Livres du CDI', exact: true });
    await onglet.click();
    await attendre(page, 1000);
    const ajouter = bouton(main, 'Ajouter un livre');
    await capturer(page, `${P}/8-08-1.png`, { zone: ECRAN, defiler: false, marques: [
        { cible: entree, n: 1 },
        { cible: onglet, n: 2, pastille: 'haut' },
        { cible: ajouter, n: 3, pastille: 'haut' },
    ] });
    await ajouter.click();
    await attendre(page, 900);
    const p = panneau(page);
    await id(p, 'fiche.titre').fill('Le vieux nègre et la médaille');
    await id(p, 'fiche.auteurs').fill('Ferdinand Oyono');
    if (await id(p, 'fiche.cote').isVisible().catch(() => false)) await id(p, 'fiche.cote').fill('R OYO');
    // La liste « Catégorie » affiche une valeur sans l'avoir choisie (D-36) : on la choisit pour de bon.
    const categorie = id(p, 'fiche.categorie');
    const valeurs = await categorie.locator('option').evaluateAll((os) => os.map((o) => o.value));
    await categorie.selectOption(valeurs[1] ?? valeurs[0]);
    await categorie.selectOption(valeurs[0]);
    await attendre(page, 300);
    const valider = p.getByRole('button', { name: /^(Ajouter au catalogue|Ajouter)$/ }).last();
    await capturer(page, `${P}/8-08-2.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: id(p, 'fiche.titre'), n: 4, pastille: 'haut' },
        { cible: id(p, 'fiche.auteurs'), n: 5, pastille: 'haut' },
        { cible: categorie, n: 6, pastille: 'haut' },
        { cible: valider, n: 8, pastille: 'haut' },
    ] });
    await valider.click();
    await attendre(page, 1800);
    await sansMessages(page);
    await capturer(page, `${P}/8-08-resultat.png`, { zone: HAUT(704), defiler: false });
    await page.context().close();
}

// 8-09 Vue d'ensemble du groupe -----------------------------------------------------------------------------
async function groupe(navigateur, mdp) {
    const page = await session(navigateur, 'directeur', mdp);
    const entree = await allerA(page, 'Groupe');
    const main = page.locator('main');
    await capturer(page, `${P}/8-09-1.png`, { zone: ECRAN, defiler: false, marques: [
        { cible: entree, n: 1 },
        { cible: main.getByText('Exporter en Excel', { exact: true }), n: 3, pastille: 'haut' },
    ] });
    const comparaison = main.getByText('Comparaison des campus', { exact: true }).first();
    if (await comparaison.isVisible().catch(() => false)) {
        await comparaison.evaluate((el) => el.scrollIntoView({ block: 'start' }));
        await attendre(page, 600);
        await capturer(page, `${P}/8-09-resultat.png`, { zone: HAUT(704), defiler: false });
    }
    await page.context().close();
}

// 8-10 Journal d'audit --------------------------------------------------------------------------------------
async function journal(navigateur, mdp) {
    const page = await session(navigateur, 'administrateur', mdp);
    const entree = await allerA(page, "Journal d'audit");
    const main = page.locator('main');
    await capturer(page, `${P}/8-10-1.png`, { zone: ECRAN, defiler: false, marques: [
        { cible: entree, n: 1 },
        { cible: id(main, 'objet'), n: 2, pastille: 'haut' },
        { cible: id(main, 'utilisateur'), n: 3, pastille: 'haut' },
        { cible: id(main, 'du'), n: 4, pastille: 'haut' },
    ] });
    // Pas de panneau de détail : chaque ligne du tableau donne la date, l'auteur, l'action, l'objet et le détail.
    const tableau = main.locator('table').first();
    await tableau.scrollIntoViewIfNeeded();
    await attendre(page, 400);
    await capturer(page, `${P}/8-10-resultat.png`, { zone: HAUT(704), defiler: false });
    await page.context().close();
}

// 8-11 Cours en ligne et exercices (E-learning, 17/12/2026 ; cartes des matières, supports et types de questions le 18/12/2026) ---
async function coursEnLigne(navigateur, mdp) {
    // E-learning « sur demande » (18/12/2026) : activé comme le ferait le super administrateur (fiche 1-20).
    tinker(`app(App\\Domaine\\Socle\\Services\\Parametres::class)->definir('modules.actives', ['elearning'], 1); echo 'ok';`);
    const page = await session(navigateur, 'enseignant', mdp);
    const entree = await allerA(page, 'Cours en ligne');
    const main = page.locator('main');
    // Une carte par matière : l'enseignant voit aussi ses matières encore vides.
    const carte = main.locator('ul.grid a').first();
    await capturer(page, `${P}/8-11-1.png`, { zone: ECRAN, defiler: false, marques: [
        { cible: entree, n: 1 },
        { cible: carte, n: 2, pastille: 'haut' },
    ] });
    await carte.click();
    await attendre(page, 1200);
    await bouton(main, 'Nouveau cours').click();
    await attendre(page, 900);
    const p = panneau(page);
    // Une seule classe dans la matière : elle est déjà cochée ; sinon, la première.
    const classes = p.getByRole('checkbox');
    if (await classes.count() && !(await classes.first().isChecked())) await classes.first().check();
    await id(p, 'fiche.titre').fill('Leçon 3 : le conte africain');
    await p.locator('#champ-contenu').fill('Le conte commence souvent par « Il était une fois ». Un personnage principal affronte une épreuve, '
        + 'aidé ou trompé par d’autres personnages ; la fin donne une leçon de vie : la morale.');
    // Un lien parmi les supports (un fichier se choisit avec « Ajouter des fichiers »).
    await bouton(p, 'Ajouter un lien').click();
    await attendre(page, 700);
    await p.getByLabel('Adresse du lien 1').fill('https://fr.wikipedia.org/wiki/Conte');
    await p.getByLabel('Titre du lien 1').fill('Le conte, sur Wikipédia');
    const enregistrer = p.getByRole('button', { name: 'Enregistrer', exact: true }).last();
    await capturer(page, `${P}/8-11-2.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: id(p, 'fiche.groupe'), n: 3, pastille: 'haut' },
        { cible: id(p, 'fiche.titre'), n: 4, pastille: 'haut' },
        { cible: p.getByText('Ajouter des fichiers', { exact: true }), n: 4, pastille: 'gauche' },
        { cible: enregistrer, n: 5, pastille: 'haut' },
    ] });
    await enregistrer.click();
    await attendre(page, 1500);
    await bouton(main, 'Mettre en ligne').click();
    await attendre(page, 1200);
    await sansMessages(page);

    // L'onglet porte le nombre d'exercices : « Exercices 0 ».
    await main.getByRole('button', { name: /^Exercices\b/ }).first().click();
    await attendre(page, 900);
    await lien(main, 'Nouvel exercice').click();
    await attendre(page, 1500);
    await id(main, 'fiche.titre').fill('Le conte : vérifiez vos acquis');
    const cases = main.locator('fieldset').first().getByRole('checkbox');
    if (await cases.count() && !(await cases.first().isChecked())) await cases.first().check();
    // Question 1 : choix multiple (type proposé d'abord).
    await main.locator('#enonce-0').fill('Comment commence souvent un conte ?');
    const reponses = ['« Il était une fois… »', '« Cher ami… »', '« Hier soir, au marché… »'];
    for (const [rang, texte] of reponses.entries()) {
        await main.getByLabel(`Réponse ${rang + 1} de la question 1`).fill(texte);
    }
    await main.getByRole('checkbox', { name: 'Réponse 1 : Bonne' }).first().check();
    await main.locator('#explication-0').fill('« Il était une fois » place l’histoire dans un temps lointain, hors du temps réel.');
    // Question 2 : réponse courte, sur 2 points.
    await bouton(main, 'Réponse courte').click();
    await attendre(page, 900);
    await main.locator('#enonce-1').fill('Comment appelle-t-on la leçon de vie donnée à la fin d’un conte ?');
    await main.getByLabel('Réponse attendue de la question 2').fill('la morale');
    await main.locator('#points-1').fill('2');
    await main.locator('#points-1').blur();
    await attendre(page, 700);
    await main.locator('#enonce-1').scrollIntoViewIfNeeded();
    await attendre(page, 400);
    const valider = bouton(main, 'Enregistrer');
    await capturer(page, `${P}/8-11-3.png`, { zone: HAUT(704), defiler: false, marques: [
        { cible: main.getByText('Type de question', { exact: true }).nth(1), n: 9, pastille: 'haut' },
        { cible: main.locator('#points-1'), n: 9, pastille: 'haut' },
    ] });
    await valider.click();
    await attendre(page, 2000);
    await bouton(main, 'Mettre en ligne').click();
    await attendre(page, 1200);
    await sansMessages(page);
    await main.getByRole('button', { name: /^Résultats et copies/ }).first().click();
    await attendre(page, 900);
    await capturer(page, `${P}/8-11-resultat.png`, { zone: HAUT(704), defiler: false });
    await page.context().close();
}
