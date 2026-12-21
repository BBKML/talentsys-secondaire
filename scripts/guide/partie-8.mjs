// Partie 8 — Les modules complémentaires : captures des fiches 8-01 à 8-11.
// Les fiches créent des données (opération du COGES, réunion, club, mouvement de stock…) : la base
// de démonstration est copiée avant la première fiche et restaurée après chacune (voir aides.mjs).
// Le jeu de démonstration n'a ni trésorier du COGES ni bibliothécaire : des comptes provisoires sont
// créés pour ces fiches et effacés par la restauration.

import { COMPTES, artisan, attendre, capturer, ouvrir, tinker } from './outils.mjs';
import { HAUT, allerA, bouton, compteTemporaire, confirmation, discussionsDuForum, executerFiches, id, jourOuvre, leconsEnLigne, lien, panneau, prochainSamedi, sansMessages, session } from './aides.mjs';

const P = 'partie-8';
const ECRAN = { x: 0, y: 0, width: 1366, height: 768 };

const FICHES = {
    '8-01': coges, '8-02': reunions, '8-03': clubs, '8-04': stock, '8-05': prets,
    '8-06': contrats, '8-07': paie, '8-08': bibliotheque, '8-09': groupe, '8-10': journal, '8-11': coursEnLigne,
    '8-12': interrogation, '8-13': forum,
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
    await id(p, 'saisie.debut_le').fill(`${prochainSamedi()}T09:00`);
    await id(p, 'saisie.lieu').fill('Salle polyvalente');
    // Une réunion de parents exige au moins une classe convoquée.
    const classe = p.getByLabel('6e 1', { exact: true });
    await classe.check();
    await attendre(page, 400);
    // Écran plus haut le temps de l'image : les classes et le bouton sont sous le bord de la fenêtre.
    await page.setViewportSize({ width: 1366, height: 1050 });
    await capturer(page, `${P}/8-02-2.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: id(p, 'saisie.type'), n: 3, pastille: 'haut' },
        { cible: id(p, 'saisie.titre'), n: 4, pastille: 'haut' },
        { cible: id(p, 'saisie.debut_le'), n: 5, pastille: 'haut' },
        { cible: id(p, 'saisie.lieu'), n: 7, pastille: 'haut' },
        { cible: classe.locator('xpath=ancestor::label[1]'), n: 8, pastille: 'gauche' },
        { cible: bouton(p, 'Programmer'), n: 9, pastille: 'haut' },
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
    // Le directeur de la démonstration ne voit que son campus : le tableau comparatif demande un compte qui les voit tous.
    artisan(['talensys:super-administrateur', COMPTES.administrateur], { silencieux: true });
    const page = await session(navigateur, 'administrateur', mdp);
    await page.locator('main').getByText('Entrer').first().click();
    await attendre(page, 1000);
    const entree = await allerA(page, 'Groupe');
    const main = page.locator('main');
    await capturer(page, `${P}/8-09-1.png`, { zone: ECRAN, defiler: false, marques: [
        { cible: entree, n: 1 },
        { cible: main.getByText('Exporter en Excel', { exact: true }), n: 3, pastille: 'haut' },
    ] });
    const comparaison = main.getByText('Comparaison des campus', { exact: true }).first();
    await comparaison.evaluate((el) => el.scrollIntoView({ block: 'center' }));
    await attendre(page, 600);
    await capturer(page, `${P}/8-09-resultat.png`, { zone: HAUT(704), defiler: false });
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

/** Quatre élèves de la 6e 1 répondent au dernier exercice mis en ligne, comme depuis leur portail. */
function copiesDeLaClasse() {
    const sortie = tinker(`
        app(App\\Domaine\\Socle\\Services\\EntiteCourante::class)->pour(1, function () {
            setPermissionsTeamId(1);
            $service = app(App\\Domaine\\Elearning\\Services\\ExercicesEnLigne::class);
            $exercice = App\\Domaine\\Elearning\\Modeles\\Exercice::query()->latest('id')->firstOrFail();
            [$choix, $courte] = $exercice->questions()->with('choix')->get()->values()->all();
            $bon = $choix->choix->firstWhere('correct', true)->id;
            $mauvais = $choix->choix->firstWhere('correct', false)->id;
            $eleves = App\\Domaine\\Eleves\\Modeles\\Inscription::query()->where('classe_id', 29)->orderBy('id')->limit(4)->get();
            $compte = App\\Domaine\\Comptes\\Modeles\\User::query()->findOrFail(15);
            foreach ([[$bon, 'La morale'], [$bon, 'la fin'], [$mauvais, 'morale'], [$bon, 'la morale']] as $rang => [$coche, $mot]) {
                $service->repondre($exercice, $eleves[$rang], [$choix->id => [$coche], $courte->id => $mot], $compte);
            }
        });
        echo 'COPIES=ok';`);
    if (!sortie.includes('COPIES=ok')) throw new Error('Copies des élèves non créées.');
}

// 8-11 Cours en ligne et exercices (E-learning, 17/12/2026 ; cartes des matières, supports et types de questions le 18/12/2026 ; niveaux le 21/12/2026) ---
async function coursEnLigne(navigateur, mdp) {
    leconsEnLigne();
    const page = await session(navigateur, 'enseignant', mdp);
    const entree = await allerA(page, 'Cours en ligne');
    // La page change sans recharger : on attend son adresse et ses cartes avant de capturer.
    await page.waitForURL(/\/cours-en-ligne/);
    const main = page.locator('main');
    // Une carte par matière : l'enseignant voit aussi ses matières encore vides.
    const carte = main.locator('ul.grid a[href*="matiere="]').first();
    await carte.waitFor();
    await attendre(page, 1200);
    await capturer(page, `${P}/8-11-1.png`, { zone: ECRAN, defiler: false, marques: [
        { cible: entree, n: 1 },
        { cible: carte, n: 2, pastille: 'haut' },
    ] });

    // L'administrateur part des niveaux, puis des matières du niveau.
    const admin = await session(navigateur, 'administrateur', mdp, '/cours-en-ligne');
    const niveau = admin.locator('main ul[aria-label="Niveaux"] a').first();
    await capturer(admin, `${P}/8-11-2.png`, { zone: HAUT(704), defiler: false, marques: [{ cible: niveau, n: 1, pastille: 'haut' }] });
    await niveau.click();
    await admin.waitForURL(/niveau=/);
    await attendre(admin, 900);
    await capturer(admin, `${P}/8-11-3.png`, { zone: HAUT(704), defiler: false, marques: [
        { cible: admin.locator('main ul[aria-label="Matières"] a').first(), n: 2, pastille: 'haut' },
    ] });
    await admin.context().close();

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
    // Le formulaire dépasse l'écran : une capture pour le haut, une pour les supports.
    await id(p, 'fiche.groupe').scrollIntoViewIfNeeded();
    await attendre(page, 400);
    await capturer(page, `${P}/8-11-4.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: id(p, 'fiche.groupe'), n: 3, pastille: 'haut' },
        { cible: id(p, 'fiche.titre'), n: 4, pastille: 'haut' },
    ] });
    // Un lien parmi les supports (un fichier se choisit avec « Ajouter des fichiers ») : la première ligne est déjà là.
    if (!(await p.getByLabel('Adresse du lien 1').isVisible().catch(() => false))) {
        await bouton(p, 'Ajouter un lien').click();
        await attendre(page, 700);
    }
    await p.getByLabel('Adresse du lien 1').fill('https://fr.wikipedia.org/wiki/Conte');
    await p.getByLabel('Titre du lien 1').fill('Le conte, sur Wikipédia');
    const enregistrer = p.getByRole('button', { name: 'Enregistrer', exact: true }).last();
    await p.getByLabel('Titre du lien 1').blur();
    await capturer(page, `${P}/8-11-5.png`, { zone: p, marge: 0, defiler: false, marques: [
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
    await capturer(page, `${P}/8-11-6.png`, { zone: HAUT(704), defiler: false, marques: [
        { cible: main.getByText('Type de question', { exact: true }).nth(1), n: 9, pastille: 'droite' },
        { cible: main.locator('#points-1'), n: 9, pastille: 'haut' },
    ] });
    await valider.click();
    await attendre(page, 2000);
    await bouton(main, 'Mettre en ligne').click();
    await attendre(page, 1200);
    await sansMessages(page);
    copiesDeLaClasse();
    // Fenêtre plus haute : les copies, la réussite par question et la moyenne de la classe ensemble.
    await page.setViewportSize({ width: 1366, height: 1180 });
    await main.getByRole('button', { name: /^Résultats et copies/ }).first().click();
    await attendre(page, 1200);
    await capturer(page, `${P}/8-11-resultat.png`, { zone: HAUT(1116), defiler: false });
    await page.context().close();
}

// 8-12 Interrogations et devoirs en ligne (18/12/2026) ------------------------------------------------------
/** Une interrogation du dernier jour de classe, terminée : quatre élèves de la 6e 1 ont rendu leur copie. Rend son numéro. */
function interrogationTerminee() {
    const sortie = tinker(`
        app(App\\Domaine\\Socle\\Services\\EntiteCourante::class)->pour(1, function () {
            setPermissionsTeamId(1);
            $prof = App\\Domaine\\Comptes\\Modeles\\User::query()->findOrFail(15);
            Illuminate\\Support\\Facades\\Auth::setUser($prof);
            $service = app(App\\Domaine\\Elearning\\Services\\ExercicesEnLigne::class);
            $jour = Carbon\\CarbonImmutable::parse('${jourOuvre(-1)} 09:00');
            Carbon\\CarbonImmutable::setTestNow($jour);
            $exercice = $service->enregistrer(null, ['groupe' => '1-'.App\\Domaine\\Pedagogie\\Modeles\\Classe::query()->findOrFail(29)->niveau_id, 'classes' => [29],
                'nature' => 'interrogation', 'titre' => 'Interrogation n° 1 : le conte', 'ouvre_le' => $jour->format('Y-m-d').'T10:00', 'duree' => '30', 'questions' => [
                    ['type' => 'choix', 'points' => '4', 'enonce' => 'Comment commence souvent un conte ?', 'choix' => [
                        ['libelle' => '« Il était une fois… »', 'correct' => true], ['libelle' => '« Cher ami… »', 'correct' => false]]],
                    ['type' => 'courte', 'points' => '6', 'enonce' => 'Comment appelle-t-on la leçon de vie donnée à la fin d’un conte ?', 'acceptees' => ['la morale']],
                ]], $prof);
            $service->publier($exercice, $prof);
            Carbon\\CarbonImmutable::setTestNow($jour->setTime(10, 12));
            $exercice = $exercice->fresh();
            [$choix, $courte] = $exercice->questions()->with('choix')->get()->values()->all();
            $bon = $choix->choix->firstWhere('correct', true)->id;
            $mauvais = $choix->choix->firstWhere('correct', false)->id;
            $eleves = App\\Domaine\\Eleves\\Modeles\\Inscription::query()->where('classe_id', 29)->orderBy('id')->limit(4)->get();
            foreach ([[$bon, 'La morale'], [$bon, 'la fin'], [$mauvais, 'la morale'], [$bon, 'la morale']] as $rang => [$coche, $mot]) {
                $service->repondre($exercice, $eleves[$rang], [$choix->id => [$coche], $courte->id => $mot], $prof);
            }
            Carbon\\CarbonImmutable::setTestNow();
            echo 'EXERCICE=', $exercice->id, "\\n";
        });`);
    const numero = /EXERCICE=(\d+)/.exec(sortie)?.[1];
    if (!numero) throw new Error('Interrogation terminée non créée.');
    return numero;
}

async function interrogation(navigateur, mdp) {
    leconsEnLigne();
    const page = await session(navigateur, 'enseignant', mdp, '/cours-en-ligne');
    const main = page.locator('main');
    await main.locator('ul.grid a[href*="matiere="]').first().click();
    await page.waitForURL(/matiere=/);
    await attendre(page, 900);
    const exercices = main.getByRole('button', { name: /^Exercices/ }).first();
    await exercices.click();
    const nouvelle = lien(main, 'Nouvelle interrogation');
    await nouvelle.waitFor();
    await attendre(page, 700);
    await capturer(page, `${P}/8-12-1.png`, { zone: HAUT(560), defiler: false, marques: [
        { cible: exercices, n: null },
        { cible: nouvelle, n: 1, pastille: 'haut' },
    ] });
    await nouvelle.click();
    await page.waitForURL(/exercices\/nouveau/);
    await attendre(page, 1200);
    await id(main, 'fiche.titre').fill('Interrogation n° 2 : la lettre');
    const classe = main.getByLabel('6e 1', { exact: true });
    if (await classe.count() && !(await classe.first().isChecked())) await classe.first().check();
    await id(main, 'fiche.ouvre_le').fill(`${jourOuvre(1)}T10:00`);
    await id(main, 'fiche.duree').fill('30');
    await main.locator('#enonce-0').fill('Quelle formule finale convient à une lettre adressée à un ami ?');
    // Fenêtre haute : les réglages, la première question et « Enregistrer » ensemble.
    await page.setViewportSize({ width: 1366, height: 1500 });
    await attendre(page, 500);
    await capturer(page, `${P}/8-12-2.png`, { zone: HAUT(1436), defiler: false, marques: [
        { cible: id(main, 'fiche.ouvre_le'), n: 2, pastille: 'haut' },
        { cible: id(main, 'fiche.duree'), n: 2, pastille: 'haut' },
        { cible: main.locator('#enonce-0'), n: 3, pastille: 'haut' },
        { cible: bouton(main, 'Enregistrer'), n: 4, pastille: 'haut' },
    ] });

    // Après la fin : les copies, les notes à montrer, puis le cahier de notes.
    await ouvrir(page, `/cours-en-ligne/exercices/${interrogationTerminee()}`);
    await page.setViewportSize({ width: 1366, height: 900 });
    await main.getByRole('button', { name: /^Résultats et copies/ }).first().click();
    await attendre(page, 1200);
    const montrer = bouton(main, 'Montrer les notes aux élèves');
    await capturer(page, `${P}/8-12-3.png`, { zone: HAUT(836), defiler: false, marques: [{ cible: montrer, n: 6, pastille: 'haut' }] });
    await montrer.click();
    await attendre(page, 600);
    await bouton(confirmation(page), 'Montrer les notes').click();
    await attendre(page, 1500);
    await sansMessages(page);
    await bouton(main, 'Reporter dans le cahier de notes').click();
    await attendre(page, 900);
    const p = panneau(page);
    await id(p, 'report.type').selectOption({ index: 1 });
    await id(p, 'report.bareme').fill('20');
    await capturer(page, `${P}/8-12-4.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: id(p, 'report.type'), n: 7, pastille: 'haut' },
        { cible: bouton(p, 'Reporter les notes'), n: 7, pastille: 'haut' },
    ] });
    await bouton(p, 'Reporter les notes').click();
    await p.waitFor({ state: 'hidden', timeout: 30000 });
    // Le message flottant arrive après la fermeture du panneau : on l'attend pour le retirer.
    await page.locator('[aria-live=polite] > div').filter({ hasText: 'reportées' }).waitFor();
    await sansMessages(page);
    await capturer(page, `${P}/8-12-resultat.png`, { zone: HAUT(836), defiler: false });
    await page.context().close();
}

// 8-13 Le forum du personnel (18 et 19/12/2026) -------------------------------------------------------------
async function forum(navigateur, mdp) {
    discussionsDuForum();
    const page = await session(navigateur, 'enseignant', mdp);
    const entree = await allerA(page, 'Forum');
    await page.waitForURL(/\/forum/);
    const main = page.locator('main');
    const groupe = main.locator('section[aria-label="Vos groupes"] a').filter({ hasText: /^\s*6e 1/ }).first();
    await groupe.click();
    await main.locator('#forum-texte').waitFor();
    await attendre(page, 1200);
    await main.locator('#forum-texte').fill('Bravo à ceux qui ont déjà relu le conte !');
    await capturer(page, `${P}/8-13-1.png`, { zone: ECRAN, defiler: false, marques: [
        { cible: entree, n: 1, pastille: 'haut' },
        { cible: groupe, n: 2, pastille: 'haut' },
        { cible: bouton(main, 'Envoyer'), n: 3, pastille: 'haut' },
    ] });
    // Une question et sa réponse : l'enseignant met en avant la bonne.
    await main.getByRole('tab', { name: /^Questions/ }).click();
    await attendre(page, 900);
    await main.locator('button[wire\\:click^="ouvrirQuestion"]').first().click();
    await attendre(page, 900);
    let p = panneau(page);
    await capturer(page, `${P}/8-13-2.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: bouton(p, 'Bonne réponse'), n: null },
    ] });
    await bouton(p, 'Fermer').click();
    await attendre(page, 600);
    // Modération : le message à masquer, avec son motif.
    await main.getByRole('tab').first().click();
    await attendre(page, 900);
    await bouton(main, 'Masquer').click();
    await attendre(page, 900);
    p = panneau(page);
    await p.locator('#forum-motif').fill('Message sans rapport avec la classe');
    await capturer(page, `${P}/8-13-3.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: p.locator('#forum-motif'), n: null },
        { cible: bouton(p, 'Masquer le message'), n: null },
    ] });
    await page.context().close();
    // Groupe libre, créé par l'administrateur.
    const admin = await session(navigateur, 'administrateur', mdp, '/forum');
    await bouton(admin.locator('main'), 'Nouveau groupe').click();
    await attendre(admin, 900);
    p = panneau(admin);
    await id(p, 'fiche.nom').fill('Délégués de 3e');
    await capturer(admin, `${P}/8-13-4.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: id(p, 'fiche.nom'), n: 1, pastille: 'haut' },
        { cible: bouton(p, 'Créer le groupe'), n: 1, pastille: 'haut' },
    ] });
    await admin.context().close();
}
