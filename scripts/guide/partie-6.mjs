// Partie 6 — La fin d'année : captures des fiches 6-01 à 6-06.
// Le jeu de démonstration n'a de notes qu'au 1er trimestre. Pour la fiche 6-01, le script recopie
// les évaluations de la 6e 1 aux 2e et 3e trimestres (notes légèrement décalées), dans la base de
// démonstration seulement. Elle est restaurée après chaque fiche (voir aides.mjs).

import { attendre, capturer, ouvrir, tinker } from './outils.mjs';
import { HAUT, allerA, bouton, capturerPdf, confirmation, executerFiches, id, lien, panneau, sansMessages, session } from './aides.mjs';

const P = 'partie-6';

const FICHES = {
    '6-01': decisionsAnnuelles, '6-02': examens, '6-03': ministere, '6-04': financiers,
    '6-05': cloture, '6-06': anneeSuivante,
};

export async function executer(navigateur, mdp) {
    await executerFiches(P, FICHES, navigateur, mdp);
}

/** Recopie les évaluations et les notes du 1er trimestre d'une classe aux deux trimestres suivants. */
function notesDeLAnnee(classe) {
    tinker(`
        $evals = DB::table('evaluations')->where('classe_id', ${classe})->where('periode_id', 13)->get();
        foreach ([14 => ['2027-02-10', 1.0], 15 => ['2027-05-12', -0.5]] as $periode => [$date, $decalage]) {
            foreach ($evals as $n => $e) {
                $copie = (array) $e; unset($copie['id']);
                $copie['periode_id'] = $periode; $copie['date_evaluation'] = $date;
                $nouvelle = DB::table('evaluations')->insertGetId($copie);
                foreach (DB::table('notes')->where('evaluation_id', $e->id)->get() as $i => $note) {
                    $ligne = (array) $note; unset($ligne['id']);
                    $ligne['evaluation_id'] = $nouvelle;
                    if ($ligne['valeur'] !== null) {
                        $v = (float) $ligne['valeur'] + $decalage + ((($i + $n) % 5) - 2) * 0.5;
                        $ligne['valeur'] = number_format(max(0, min(20, $v)), 2, '.', '');
                    }
                    DB::table('notes')->insert($ligne);
                }
            }
        }
        echo 'ok';`);
}

// 6-01 Moyennes annuelles et décisions de passage ------------------------------------------------------------
async function decisionsAnnuelles(navigateur, mdp) {
    notesDeLAnnee(29);
    const page = await session(navigateur, 'censeur', mdp, '/conseils/15/29');
    const main = page.locator('main');
    const titre = main.getByRole('heading', { name: 'Décisions de fin d’année' });
    await titre.scrollIntoViewIfNeeded();
    await attendre(page, 600);
    const ligne = titre.locator('xpath=ancestor::*[.//tbody][1]').locator('tbody tr').first();
    await capturer(page, `${P}/6-01-1.png`, { defiler: false, marques: [
        { cible: ligne.getByLabel('Décision', { exact: true }), n: 4, pastille: 'haut' },
    ] });
    // Une décision différente de la proposition demande un motif.
    const choix = ligne.getByLabel('Décision', { exact: true });
    const options = await choix.locator('option').allInnerTexts();
    const autre = options.find((o, i) => i > 0 && /Redouble/.test(o)) ?? options[options.length - 1];
    await choix.selectOption({ label: autre });
    await attendre(page, 1500);
    await sansMessages(page);
    const motif = ligne.getByLabel('Motif de la décision');
    if (await motif.isVisible().catch(() => false)) {
        await motif.fill('Décision du conseil après échange avec la famille.');
        await motif.press('Tab');
        await attendre(page, 1200);
        await sansMessages(page);
    }
    // La colonne du motif dépasse à droite : on fait défiler le tableau (son cadre défile de côté).
    await motif.evaluate((el) => el.scrollIntoView({ block: 'nearest', inline: 'end' }));
    await attendre(page, 500);
    await capturer(page, `${P}/6-01-resultat.png`, { defiler: false, marques: [
        { cible: ligne.getByLabel('Décision', { exact: true }), n: 5, pastille: 'gauche' },
        { cible: motif, n: 6, pastille: 'haut' },
    ] });
    await page.context().close();
}

// 6-02 Examens : résultats et candidats ----------------------------------------------------------------------
async function examens(navigateur, mdp) {
    const page = await session(navigateur, 'censeur', mdp, '/conseils');
    const main = page.locator('main');
    const entree = lien(main, 'Résultats d’examen');
    await capturer(page, `${P}/6-02-1.png`, { zone: HAUT(300), defiler: false, marques: [{ cible: entree, n: 1, pastille: 'gauche' }] });
    await entree.click();
    await page.waitForURL(/\/conseils\/examens/);
    await attendre(page, 1200);
    const lignes = main.locator('tbody tr');
    for (const [i, valeur] of [[0, 'admis'], [1, 'admis'], [2, 'ajourne']]) {
        await lignes.nth(i).locator('select').selectOption(valeur);
        await attendre(page, 1000);
    }
    const mention = lignes.first().getByLabel(/^Mention/);
    if (await mention.isVisible().catch(() => false)) {
        await mention.fill('Assez bien');
        await mention.press('Tab');
        await attendre(page, 1000);
    }
    await sansMessages(page);
    await capturer(page, `${P}/6-02-2.png`, { zone: HAUT(560), defiler: false, marques: [
        { cible: id(main, 'classe'), n: 2, pastille: 'haut' },
        { cible: lignes.first().locator('select'), n: 3, pastille: 'haut' },
        { cible: mention, n: 4, pastille: 'haut' },
    ] });
    await page.context().close();

    // Le secrétariat contrôle et exporte la liste des candidats.
    const sec = await session(navigateur, 'secretaire', mdp, '/examens/candidats');
    const s = sec.locator('main');
    await capturer(sec, `${P}/6-02-resultat.png`, { zone: HAUT(704), defiler: false, marques: [
        { cible: id(s, 'examen'), n: 5, pastille: 'haut' },
        { cible: bouton(s, 'Colonnes de l’export'), n: 6, pastille: 'haut' },
        { cible: bouton(s, 'PDF signé'), n: 7, pastille: 'haut' },
        { cible: bouton(s, 'Excel'), n: 8, pastille: 'haut' },
    ] });
    await sec.context().close();
}

// 6-03 Rapports au ministère ---------------------------------------------------------------------------------
async function ministere(navigateur, mdp) {
    const page = await session(navigateur, 'directeur', mdp);
    const entree = await allerA(page, 'Rapports au ministère');
    const main = page.locator('main');
    // La rubrique du menu se déplie en glissant : on attend qu'il soit en place avant de poser la marque.
    await entree.scrollIntoViewIfNeeded();
    await attendre(page, 1500);
    await capturer(page, `${P}/6-03-1.png`, { zone: { x: 0, y: 0, width: 1366, height: 768 }, defiler: false, marques: [
        { cible: entree, n: 1 },
        { cible: id(main, 'rapport'), n: 2, pastille: 'haut' },
        { cible: id(main, 'mois'), n: 3, pastille: 'haut' },
        { cible: id(main, 'classe'), n: 4, pastille: 'haut' },
        { cible: bouton(main, 'PDF'), n: 5, pastille: 'haut' },
    ] });
    await id(main, 'rapport').selectOption('statistiques');
    await attendre(page, 1500);
    await capturer(page, `${P}/6-03-resultat.png`, { zone: HAUT(704), defiler: false });
    await page.context().close();
}

// 6-04 Rapports financiers -----------------------------------------------------------------------------------
async function financiers(navigateur, mdp) {
    const page = await session(navigateur, 'comptable', mdp);
    const entree = await allerA(page, 'Rapports');
    const main = page.locator('main');
    await main.getByRole('button', { name: 'Recouvrement par classe', exact: true }).click();
    await attendre(page, 1500);
    await capturer(page, `${P}/6-04-1.png`, { zone: { x: 0, y: 0, width: 1366, height: 768 }, defiler: false, marques: [
        { cible: entree, n: 1 },
        { cible: main.getByRole('button', { name: 'Recouvrement par classe', exact: true }), n: 2, pastille: 'haut' },
        { cible: lien(main, 'Imprimer'), n: 4, pastille: 'haut' },
        { cible: lien(main, 'Exporter (Excel)'), n: 5, pastille: 'haut' },
    ] });
    // « Imprimer » ouvre une page HTML prête à imprimer (pas un PDF) : on la capture telle quelle.
    const impression = await page.context().newPage();
    await impression.goto(await lien(main, 'Imprimer').getAttribute('href'));
    await attendre(impression, 1500);
    await capturer(impression, `${P}/6-04-resultat.png`, { zone: { x: 0, y: 0, width: 1366, height: 900 }, defiler: false });
    await impression.close();
    await page.context().close();
}

// 6-05 Clôturer l'année --------------------------------------------------------------------------------------
async function cloture(navigateur, mdp) {
    const page = await session(navigateur, 'administrateur', mdp, '/parametres/annees');
    const main = page.locator('main');
    const cloturer = lien(main, 'Clôturer');
    await capturer(page, `${P}/6-05-1.png`, { zone: HAUT(500), defiler: false, marques: [{ cible: cloturer, n: 1, pastille: 'gauche' }] });
    await cloturer.click();
    await page.waitForURL(/\/cloture$/);
    await attendre(page, 2000);
    await capturer(page, `${P}/6-05-2.png`, { zone: HAUT(704), defiler: false });
    const formulaire = main.getByRole('heading', { name: 'Clôturer', exact: true });
    await formulaire.scrollIntoViewIfNeeded();
    await attendre(page, 500);
    await capturer(page, `${P}/6-05-resultat.png`, { defiler: false, marques: [
        { cible: main.locator('#motif'), n: 4, pastille: 'haut' },
        { cible: main.getByRole('button', { name: /^Clôturer l’année/ }), n: 5, pastille: 'haut' },
    ] });
    await page.context().close();
}

// 6-06 Préparer l'année suivante -----------------------------------------------------------------------------
async function anneeSuivante(navigateur, mdp) {
    const page = await session(navigateur, 'administrateur', mdp, '/parametres/annees');
    const main = page.locator('main');
    await bouton(main, 'Nouvelle année').click();
    await attendre(page, 900);
    const p = panneau(page);
    await capturer(page, `${P}/6-06-1.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: id(p, 'libelle'), n: 2, pastille: 'haut' },
        { cible: id(p, 'dateDebut'), n: 3, pastille: 'haut' },
        { cible: p.locator('fieldset'), n: 4, pastille: 'haut' },
        { cible: bouton(p, 'Créer l\'année'), n: 5, pastille: 'haut' },
    ] });
    await bouton(p, 'Créer l\'année').click();
    await attendre(page, 2000);
    await sansMessages(page);
    await capturer(page, `${P}/6-06-2.png`, { zone: HAUT(560), defiler: false });

    const annee = tinker(`echo App\\Domaine\\Socle\\Modeles\\AnneeScolaire::query()->where('libelle', '2027-2028')->value('id');`).trim().split('\n').pop().trim();
    await ouvrir(page, `/classes?annee=${annee}`);
    await attendre(page, 1200);
    const reprendre = main.getByRole('button', { name: /^Reprendre la structure/ });
    await capturer(page, `${P}/6-06-3.png`, { zone: HAUT(560), defiler: false, marques: [
        { cible: page.locator('#annee-classes'), n: 7, pastille: 'haut' },
        { cible: reprendre, n: 8, pastille: 'haut' },
    ] });
    await reprendre.click();
    await attendre(page, 2500);
    await sansMessages(page);
    await capturer(page, `${P}/6-06-resultat.png`, { zone: HAUT(704), defiler: false });
    await page.context().close();
}
