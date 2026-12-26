// Partie 1 — Configurer l'établissement : captures des fiches 1-01 à 1-20 (1-18 retirée).
// Ce qui est créé pour l'exemple (année 2027-2028, salle, compte, plan de paiement, signature) est supprimé
// avant et après, et les réglages enregistrés le sont avec des valeurs stables : le script se
// relance autant de fois qu'il faut. Fiches choisies : GUIDE_FICHES=1-05,1-11 (toutes par défaut).

import { COMPTES, artisan, attendre, capturer, nouvellePage, ouvrir, seConnecter, tinker } from './outils.mjs';
import { executerFiche, sansMessages } from './aides.mjs';

const P = 'partie-1';
const TEL_EXEMPLE = '+2250707009990';

const section = (page, titre) => page.locator('section', { has: page.getByRole('heading', { name: titre, exact: true }) }).first();
const panneau = (page) => page.getByRole('dialog').last();
/** « Entrer » du premier campus (page « Choisissez un campus » du super administrateur). */
const entrerDansLeCampus = (page) => page.locator('main').getByText('Entrer').first();
const onglet = (page, nom) => page.locator('main').getByRole('link', { name: nom, exact: true }).first();
const bouton = (zone, nom) => zone.getByRole('button', { name: nom, exact: true }).first();

/** Retire ce que les captures créent, pour repartir de l'état du jeu de démonstration. */
function nettoyer() {
    tinker(`
        foreach (DB::table('signatures')->where('nom', 'Bintou TOURÉ')->get() as $s) {
            DB::table('signatures_documents')->where('signature_id', $s->id)->delete();
            DB::table('signatures')->where('id', $s->id)->delete();
            Illuminate\\Support\\Facades\\Storage::disk('local')->delete($s->image_chemin);
        }
        $a = App\\Domaine\\Socle\\Modeles\\AnneeScolaire::query()->where('libelle', '2027-2028')->first();
        if ($a) { DB::table('periodes')->where('annee_scolaire_id', $a->id)->delete(); $a->delete(); }
        DB::table('salles')->where('nom', 'Salle 12')->delete();
        $u = App\\Domaine\\Comptes\\Modeles\\User::query()->where('telephone', '${TEL_EXEMPLE}')->first();
        if ($u) {
            foreach (['model_has_roles' => 'model_id', 'entite_user' => 'user_id', 'jetons_activation' => 'user_id', 'evenements_securite' => 'user_id'] as $table => $colonne) {
                if (Schema::hasTable($table)) DB::table($table)->where($colonne, $u->id)->delete();
            }
            $u->delete();
        }
        $active = App\\Domaine\\Socle\\Modeles\\AnneeScolaire::query()->where('active_unique', 1)->value('id');
        foreach (DB::table('plans_paiement')->where('annee_scolaire_id', $active)->whereNull('niveau_id')->pluck('id') as $id) {
            DB::table('tranches_plan')->where('plan_paiement_id', $id)->delete();
            DB::table('plans_paiement')->where('id', $id)->delete();
        }`);
}

const FICHES = {
    '1-01': etablissement, '1-02': entete, '1-03': annees, '1-04': matieres, '1-05': salles, '1-06': pieces,
    '1-07': evaluations, '1-08': vieScolaire, '1-09': finances, '1-10': frais, '1-11': plans, '1-12': communication,
    '1-13': apparence, '1-14': modules, '1-15': comptes, '1-16': roles, '1-17': securite, '1-19': signatures,
    '1-20': elearning, '1-21': forum,
};
// 1-18 Sauvegardes : fiche retirée le 17/12/2026 (TalentSys ne fait plus de sauvegarde, demande du client).

export async function executer(navigateur, mdp) {
    const choix = process.env.GUIDE_FICHES ? process.env.GUIDE_FICHES.split(',') : Object.keys(FICHES);
    nettoyer();
    try {
        for (const numero of choix) if (FICHES[numero]) await executerFiche(numero, FICHES[numero], navigateur, mdp);
    } finally {
        nettoyer();
    }
}

async function session(navigateur, role, mdp, chemin) {
    const page = await nouvellePage(navigateur, 'bureau');
    await seConnecter(page, role, mdp);
    if (chemin) await ouvrir(page, chemin);
    return page;
}

// 1-01 Établissement ----------------------------------------------------------------------------
async function etablissement(navigateur, mdp) {
    const page = await session(navigateur, 'administrateur', mdp);
    const menu = page.locator('aside nav').getByRole('link', { name: 'Paramètres' });
    await capturer(page, `${P}/1-01-1.png`, { zone: page.locator('aside'), marge: 0, marques: [{ cible: menu, n: 1 }] });
    await menu.click();
    await page.waitForURL(/parametres/);
    await attendre(page, 500);
    // Depuis le 15/12/2026, la page ne montre que la fiche du campus ouvert, avec « Modifier » dans l'en-tête.
    const carte = page.locator('main article').filter({ hasText: 'DEMO-C' }).first();
    const modifier = bouton(page.locator('main'), 'Modifier');
    await capturer(page, `${P}/1-01-2.png`, { zone: { x: 280, y: 64, width: 1086, height: 600 }, defiler: false, marques: [
        { cible: onglet(page, 'Établissement'), n: 2, pastille: 'haut' },
        { cible: modifier, n: 3 },
    ] });
    await modifier.click();
    await attendre(page, 500);
    const p = panneau(page);
    await p.locator('#champ-form-signataire_nom').fill('Bintou TOURÉ');
    await p.locator('#champ-form-signataire_titre').fill('La Directrice');
    await capturer(page, `${P}/1-01-3.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: p.locator('#champ-form-signataire_nom'), n: 5, pastille: 'haut' },
        { cible: p.locator('#champ-form-signataire_titre'), n: 6, pastille: 'haut' },
    ] });
    await p.locator('#champ-form-signataire_nom').scrollIntoViewIfNeeded();
    const enregistrer = bouton(p, 'Enregistrer');
    await capturer(page, `${P}/1-01-4.png`, { zone: p, marge: 0, defiler: false, marques: [{ cible: enregistrer, n: 8, pastille: 'haut' }] });
    await enregistrer.click();
    await attendre(page, 900);
    await capturer(page, `${P}/1-01-resultat.png`, { zone: carte, defiler: true });
    await page.context().close();
}

// 1-02 En-tête des documents ---------------------------------------------------------------------
async function entete(navigateur, mdp) {
    const page = await session(navigateur, 'administrateur', mdp, '/parametres/entete');
    await capturer(page, `${P}/1-02-1.png`, { zone: { x: 280, y: 64, width: 1086, height: 130 }, defiler: false, marques: [{ cible: onglet(page, 'En-tête des documents'), n: 1, pastille: 'haut' }] });
    const drena = page.getByLabel('DRENA (facultatif)');
    await drena.fill('Abidjan 4');
    await page.getByLabel('Code MENA (facultatif)').fill('012345');
    await attendre(page, 600);
    const formulaire = page.locator('main form').first();
    await capturer(page, `${P}/1-02-2.png`, { zone: formulaire, marques: [
        { cible: drena, n: 2 },
        { cible: page.getByLabel('Code MENA (facultatif)'), n: 3 },
    ] });
    const apercu = section(page, 'Aperçu');
    const boite = page.getByText('Union – Discipline – Travail', { exact: true }).last().locator('xpath=ancestor::div[contains(@class,"border")][1]');
    await boite.scrollIntoViewIfNeeded();
    await page.mouse.wheel(0, -200);
    await attendre(page, 300);
    await capturer(page, `${P}/1-02-3.png`, { zone: boite, defiler: false, marques: [{ cible: boite, n: 4, pastille: 'haut' }] });
    const enregistrer = bouton(page.locator('main'), 'Enregistrer');
    await capturer(page, `${P}/1-02-4.png`, { zone: enregistrer.locator('xpath=..'), marge: 30, marques: [
        { cible: enregistrer, n: 5 },
        { cible: page.getByRole('link', { name: 'Bulletin d’essai (PDF)' }).or(page.getByRole('button', { name: 'Bulletin d’essai (PDF)' })).first(), n: 6, pastille: 'haut' },
    ] });
    await enregistrer.click();
    await attendre(page, 900);
    await capturer(page, `${P}/1-02-resultat.png`, { zone: page.locator('[aria-live=polite] > div').first(), marge: 16, defiler: false });
    await page.context().close();
}

// 1-03 Année scolaire et périodes ----------------------------------------------------------------
async function annees(navigateur, mdp) {
    const page = await session(navigateur, 'administrateur', mdp, '/parametres/annees');
    const nouvelle = bouton(page.locator('main'), 'Nouvelle année');
    await capturer(page, `${P}/1-03-1.png`, { zone: { x: 280, y: 64, width: 1086, height: 330 }, defiler: false, marques: [
        { cible: onglet(page, 'Années scolaires'), n: 1, pastille: 'haut' },
        { cible: nouvelle, n: 2 },
    ] });
    await nouvelle.click();
    await attendre(page, 500);
    const p = panneau(page);
    await p.getByLabel('Année').fill('2027-2028');
    await p.getByLabel('Début').fill('2027-09-06');
    await p.getByLabel('Fin').fill('2028-07-14');
    await capturer(page, `${P}/1-03-2.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: p.getByLabel('Année'), n: 3, pastille: 'haut' },
        { cible: p.getByLabel('Début'), n: 4, pastille: 'haut' },
        { cible: p.getByLabel('Fin'), n: 5, pastille: 'haut' },
        { cible: bouton(p, 'Créer l\'année'), n: 6, pastille: 'haut' },
    ] });
    await bouton(p, 'Créer l\'année').click();
    await attendre(page, 1200);
    const ligne = page.locator('tr').filter({ hasText: '2027-2028' });
    await capturer(page, `${P}/1-03-resultat.png`, { zone: page.locator('table').first(), marques: [{ cible: ligne, n: null }] });
    // Périodes de la nouvelle année : on vérifie puis on enregistre.
    await page.getByRole('button', { name: '2027-2028', exact: true }).click();
    const periodes = section(page, 'Périodes 2027-2028');
    await attendre(page, 600);
    if (await periodes.count()) {
        await capturer(page, `${P}/1-03-3.png`, { zone: periodes, marques: [
            { cible: periodes.getByLabel('Poids').first(), n: 8, pastille: 'droite' },
            { cible: bouton(periodes, 'Enregistrer les périodes'), n: 9, pastille: 'haut' },
        ] });
        await bouton(periodes, 'Enregistrer les périodes').click();
        await attendre(page, 800);
    }
    await page.context().close();
}

// 1-04 Niveaux, séries et matières ---------------------------------------------------------------
async function matieres(navigateur, mdp) {
    const page = await session(navigateur, 'administrateur', mdp, '/parametres/niveaux');
    await capturer(page, `${P}/1-04-1.png`, { zone: { x: 280, y: 64, width: 1086, height: 600 }, defiler: false, marques: [
        { cible: onglet(page, 'Niveaux et séries'), n: 1, pastille: 'haut' },
        { cible: page.getByRole('heading', { name: 'Niveaux', exact: true }), n: null },
    ] });
    const series = section(page, 'Séries');
    await series.scrollIntoViewIfNeeded();
    await capturer(page, `${P}/1-04-2.png`, { zone: series.locator('tr').nth(5).locator('xpath=ancestor::section[1]'), marques: [
        { cible: series.getByRole('button', { name: 'Ne plus proposer' }).first(), n: 3 },
        { cible: series.getByRole('button', { name: 'Proposer', exact: true }).first(), n: 4 },
    ] }).catch(async () => capturer(page, `${P}/1-04-2.png`, { zone: series }));
    await ouvrir(page, '/parametres/matieres');
    const liste = section(page, 'Matières');
    await capturer(page, `${P}/1-04-3.png`, { zone: { x: 280, y: 64, width: 1086, height: 520 }, defiler: false, marques: [
        { cible: onglet(page, 'Matières'), n: 5, pastille: 'haut' },
        { cible: bouton(page.locator('main'), 'Ajouter une matière'), n: 6, pastille: 'haut' },
        { cible: liste.getByRole('button', { name: 'Modifier' }).first(), n: 7, pastille: 'haut' },
    ] });
    await liste.getByRole('button', { name: 'Modifier' }).first().click();
    await attendre(page, 500);
    await capturer(page, `${P}/1-04-4.png`, { zone: panneau(page), marge: 0, defiler: false });
    await page.context().close();
}

// 1-05 Salles ----------------------------------------------------------------------------------
async function salles(navigateur, mdp) {
    const page = await session(navigateur, 'administrateur', mdp, '/parametres/salles');
    const ajouter = bouton(page.locator('main'), 'Ajouter une salle');
    await capturer(page, `${P}/1-05-1.png`, { zone: { x: 280, y: 64, width: 1086, height: 420 }, defiler: false, marques: [
        { cible: onglet(page, 'Salles'), n: 1, pastille: 'haut' },
        { cible: ajouter, n: 2 },
    ] });
    await ajouter.click();
    await attendre(page, 500);
    const p = panneau(page);
    await p.locator('#champ-nom').fill('Salle 12');
    const type = p.locator('#champ-type');
    await type.fill('Salle de classe');
    await p.locator('#champ-capacite').fill('60');
    await capturer(page, `${P}/1-05-2.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: p.locator('#champ-nom'), n: 3, pastille: 'haut' },
        { cible: type, n: 4, pastille: 'haut' },
        { cible: p.locator('#champ-capacite'), n: 5, pastille: 'haut' },
        { cible: bouton(p, 'Enregistrer'), n: 6, pastille: 'haut' },
    ] });
    await bouton(p, 'Enregistrer').click();
    await attendre(page, 900);
    await capturer(page, `${P}/1-05-resultat.png`, { zone: { x: 280, y: 64, width: 1086, height: 360 }, defiler: false });
    await page.context().close();
}

// 1-06 Pièces du dossier -------------------------------------------------------------------------
async function pieces(navigateur, mdp) {
    const page = await session(navigateur, 'administrateur', mdp, '/parametres/pieces');
    const main = page.locator('main');
    await capturer(page, `${P}/1-06-1.png`, { zone: { x: 280, y: 64, width: 1086, height: 520 }, defiler: false, marques: [
        { cible: onglet(page, 'Pièces du dossier'), n: 1, pastille: 'haut' },
        { cible: bouton(main, 'Ajouter une pièce'), n: 2 },
        { cible: main.getByRole('button', { name: 'Modifier' }).first(), n: 3, pastille: 'haut' },
    ] });
    await main.getByRole('button', { name: 'Modifier' }).first().click();
    await attendre(page, 500);
    await capturer(page, `${P}/1-06-2.png`, { zone: panneau(page), marge: 0, defiler: false });
    await page.context().close();
}

// 1-07 Évaluations -----------------------------------------------------------------------------
async function evaluations(navigateur, mdp) {
    const page = await session(navigateur, 'administrateur', mdp, '/parametres/evaluations');
    const types = section(page, 'Types d’évaluation');
    await capturer(page, `${P}/1-07-1.png`, { zone: types, marques: [{ cible: types.getByRole('button', { name: 'Modifier' }).first(), n: 2, pastille: 'haut' }] });
    const calcul = section(page, 'Saisie et calcul des notes');
    await capturer(page, `${P}/1-07-2.png`, { zone: calcul, marques: [{ cible: calcul.getByRole('heading'), n: 3 }] });
    const conseil = section(page, 'Conseil de classe et bulletins');
    await capturer(page, `${P}/1-07-3.png`, { zone: conseil, marques: [{ cible: conseil.getByRole('heading'), n: 4 }] });
    // Écran plus haut le temps de l'image : le titre et le bouton tiennent ensemble.
    await page.setViewportSize({ width: 1366, height: 1100 });
    const fin = section(page, 'Fin d’année');
    const enregistrer = bouton(page.locator('main'), 'Enregistrer les réglages');
    await capturer(page, `${P}/1-07-4.png`, { zone: fin, marques: [{ cible: fin.getByRole('heading'), n: 5 }, { cible: enregistrer, n: 6 }] });
    await enregistrer.click();
    await attendre(page, 900);
    await page.context().close();
}

// 1-08 Vie scolaire ----------------------------------------------------------------------------
async function vieScolaire(navigateur, mdp) {
    const page = await session(navigateur, 'administrateur', mdp, '/parametres/vie-scolaire');
    const appel = section(page, 'L’appel');
    await capturer(page, `${P}/1-08-1.png`, { zone: appel, marques: [{ cible: appel.getByText('Mode d’appel').first(), n: 2 }] });
    const retards = section(page, 'Retards');
    const risque = section(page, 'Élèves à risque');
    await capturer(page, `${P}/1-08-2.png`, { zone: retards, marques: [{ cible: retards.getByRole('heading'), n: 3 }] });
    await capturer(page, `${P}/1-08-3.png`, { zone: risque, marques: [{ cible: risque.getByRole('heading'), n: 4 }] });
    const messages = section(page, 'Messages d’absence aux parents');
    const enregistrer = bouton(page.locator('main'), 'Enregistrer');
    await capturer(page, `${P}/1-08-4.png`, { zone: messages, marques: [{ cible: messages.getByRole('heading'), n: 5 }, { cible: enregistrer, n: 6 }] });
    await enregistrer.click();
    await attendre(page, 900);
    await page.context().close();
}

// 1-09 Finances --------------------------------------------------------------------------------
async function finances(navigateur, mdp) {
    const page = await session(navigateur, 'administrateur', mdp, '/parametres/finances');
    const main = page.locator('main');
    await capturer(page, `${P}/1-09-1.png`, { zone: section(page, 'Dépenses et caisse'), marques: [{ cible: section(page, 'Dépenses et caisse').getByRole('heading'), n: 2 }] });
    const enregistrer = bouton(main, 'Enregistrer');
    await capturer(page, `${P}/1-09-2.png`, { zone: section(page, 'Mensualités'), marques: [{ cible: section(page, 'Mensualités').getByRole('heading'), n: 4 }, { cible: enregistrer, n: 5 }] });
    await enregistrer.click();
    await attendre(page, 900);
    await page.context().close();
}

// 1-10 Frais scolaires ---------------------------------------------------------------------------
async function frais(navigateur, mdp) {
    const page = await session(navigateur, 'comptable', mdp);
    const menu = page.locator('aside nav').getByRole('link', { name: 'Frais scolaires' });
    await menu.click();
    await page.waitForURL(/frais/);
    await attendre(page, 700);
    await capturer(page, `${P}/1-10-1.png`, { zone: { x: 0, y: 0, width: 1366, height: 768 }, defiler: false, marques: [
        { cible: menu, n: 1 },
        { cible: onglet(page, 'Grilles tarifaires'), n: 2, pastille: 'haut' },
        { cible: bouton(page.locator('main'), 'Ajouter un tarif'), n: 3 },
    ] });
    // 1-10-2 : le formulaire d'un tarif (demande du responsable, 26/12/2026 : saisie sous forme de formulaire).
    await bouton(page.locator('main'), 'Ajouter un tarif').click();
    await attendre(page, 500);
    const p = panneau(page);
    await p.getByLabel('Frais').selectOption({ label: 'Scolarité' });
    await attendre(page, 300);
    await p.getByLabel('Montant (F CFA)').fill('60 000');
    await capturer(page, `${P}/1-10-2.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: p.getByText('Niveaux', { exact: true }), n: 4, bulle: 'Décochez les niveaux qui ne paient pas ce montant', cote: 'droite' },
    ] });
    await bouton(p, 'Annuler').click();
    await attendre(page, 300);
    await onglet(page, 'Types de frais et modes de paiement').click();
    await page.waitForURL(/types/);
    await attendre(page, 600);
    const types = section(page, 'Types de frais');
    await capturer(page, `${P}/1-10-3.png`, { zone: types, marques: [{ cible: bouton(types, 'Nouveau type'), n: 5 }] });
    const modes = section(page, 'Modes de paiement');
    await capturer(page, `${P}/1-10-4.png`, { zone: modes, marques: [{ cible: bouton(modes, 'Nouveau mode'), n: 6 }] });
    await page.context().close();
}

// 1-11 Plans de paiement -------------------------------------------------------------------------
async function plans(navigateur, mdp) {
    const page = await session(navigateur, 'comptable', mdp, '/frais/plans');
    const ligne = page.locator('tr').filter({ hasText: 'Tous niveaux' }).first();
    const creer = ligne.getByRole('button', { name: 'Créer' });
    await capturer(page, `${P}/1-11-1.png`, { zone: { x: 280, y: 64, width: 1086, height: 600 }, defiler: false, marques: [
        { cible: onglet(page, 'Plans de paiement'), n: 1, pastille: 'haut' },
        { cible: creer, n: 2 },
    ] });
    await creer.click();
    await attendre(page, 600);
    const p = panneau(page);
    await p.getByText('En montant').click();
    await attendre(page, 400);
    while ((await p.locator('fieldset').count()) < 3) {
        await bouton(p, 'Ajouter une tranche').click();
        await attendre(page, 400);
    }
    const tranches = [['1re tranche', '2026-10-15', '50000'], ['2e tranche', '2027-01-15', '40000'], ['3e tranche', '2027-03-15', '30000']];
    for (const [i, [libelle, date, montant]] of tranches.entries()) {
        const t = p.locator('fieldset').nth(i);
        await t.getByLabel('Libellé').fill(libelle);
        await t.getByLabel('Date limite').fill(date);
        await t.getByLabel('Montant').fill(montant);
    }
    await p.evaluate((d) => d.querySelectorAll('*').forEach((e) => { if (e.scrollTop) e.scrollTop = 0; }));
    await attendre(page, 300);
    await capturer(page, `${P}/1-11-2.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: p.getByText('En montant'), n: 3, pastille: 'droite' },
        { cible: p.locator('fieldset').first(), n: 4, pastille: 'gauche' },
    ] });
    const ajouter = bouton(p, 'Ajouter une tranche');
    await ajouter.scrollIntoViewIfNeeded();
    await capturer(page, `${P}/1-11-3.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: ajouter, n: 5, pastille: 'haut' },
        { cible: bouton(p, 'Enregistrer le plan'), n: 6, pastille: 'haut' },
    ] });
    await bouton(p, 'Enregistrer le plan').click();
    await attendre(page, 1000);
    await capturer(page, `${P}/1-11-resultat.png`, { zone: page.locator('main table').first(), marques: [{ cible: page.locator('tr').filter({ hasText: 'Tous niveaux' }).first(), n: null }] });
    await page.context().close();
}

// 1-12 Communication ---------------------------------------------------------------------------
async function communication(navigateur, mdp) {
    const page = await session(navigateur, 'administrateur', mdp, '/parametres/communication');
    const modeles = section(page, 'Modèles de messages');
    const modifier = modeles.getByRole('button', { name: 'Modifier' }).nth(1);
    // Alerte propre au poste de démonstration (envoi dans le journal) : un établissement configuré ne la voit pas.
    await page.getByText('MAIL_MAILER=log').first().locator('xpath=ancestor::*[contains(@class,"rounded")][1]').evaluate((e) => { e.style.display = 'none'; }).catch(() => {});
    await capturer(page, `${P}/1-12-1.png`, { zone: { x: 280, y: 64, width: 1086, height: 704 }, defiler: false, masques: ['main dl dd'], marques: [
        { cible: onglet(page, 'Communication'), n: 1, pastille: 'haut' },
        { cible: modifier, n: 3, pastille: 'haut' },
    ] });
    await modifier.click();
    await attendre(page, 500);
    const p = panneau(page);
    await capturer(page, `${P}/1-12-2.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: p.locator('textarea').first(), n: 4, pastille: 'haut' },
        { cible: bouton(p, 'Enregistrer'), n: 6, pastille: 'haut' },
    ] });
    await bouton(p, 'Enregistrer').click();
    await attendre(page, 900);
    await capturer(page, `${P}/1-12-resultat.png`, { zone: page.locator('[aria-live=polite] > div').first(), marge: 16, defiler: false });
    await page.context().close();
}

// 1-13 Apparence -------------------------------------------------------------------------------
async function apparence(navigateur, mdp) {
    const page = await session(navigateur, 'administrateur', mdp, '/parametres/apparence');
    const logo = section(page, 'Logo');
    // Fenêtre haute et page tout en haut : rien ne passe sous la barre du haut.
    await page.setViewportSize({ width: 1366, height: 1700 });
    await attendre(page, 500);
    const cadre = await logo.boundingBox();
    await capturer(page, `${P}/1-13-1.png`, { zone: { x: cadre.x - 24, y: cadre.y - 24, width: cadre.width + 48, height: 420 }, defiler: false, marques: [{ cible: logo.getByText('Choisir un logo').first(), n: 2, pastille: 'haut' }] });
    const couleur = section(page, 'Couleurs');
    await capturer(page, `${P}/1-13-2.png`, { zone: couleur, defiler: false, marques: [
        { cible: couleur.getByRole('navigation', { name: 'Espace' }), n: 3, pastille: 'haut' },
        { cible: couleur.getByText('Nuancier').first(), n: 4, pastille: 'droite' },
        { cible: bouton(couleur, 'Enregistrer la couleur'), n: 5, pastille: 'haut' },
    ] });
    await page.setViewportSize({ width: 1366, height: 768 });
    await attendre(page, 500);
    const accueil = section(page, 'Page d’accueil');
    await capturer(page, `${P}/1-13-3.png`, { zone: accueil, marques: [
        { cible: accueil.getByText('Changer la photo').first(), n: 6, pastille: 'haut' },
        { cible: bouton(accueil, 'Enregistrer les textes'), n: 7, pastille: 'droite' },
    ] });
    await page.context().close();
}

// 1-14 Modules complémentaires (directeur) ------------------------------------------------------
async function modules(navigateur, mdp) {
    const page = await session(navigateur, 'directeur', mdp, '/parametres/modules');
    await capturer(page, `${P}/1-14-1.png`, { zone: { x: 280, y: 64, width: 1086, height: 704 }, defiler: false, marques: [{ cible: onglet(page, 'Modules'), n: 1, pastille: 'haut' }] });
    // On bascule la Bibliothèque puis on la remet dans son état de départ.
    const ligne = page.locator('main li').filter({ hasText: 'Bibliothèque' }).first();
    const interrupteur = ligne.locator('label').last();
    await ligne.scrollIntoViewIfNeeded();
    await capturer(page, `${P}/1-14-2.png`, { zone: ligne, marques: [{ cible: interrupteur, n: 2, pastille: 'haut' }] });
    await interrupteur.click();
    await attendre(page, 900);
    await capturer(page, `${P}/1-14-resultat.png`, { zone: page.locator('[aria-live=polite] > div').first(), marge: 16, defiler: false });
    await ligne.locator('label').last().click();
    await attendre(page, 900);
    await page.context().close();
}

// 1-15 Comptes du personnel ----------------------------------------------------------------------
async function comptes(navigateur, mdp) {
    const page = await session(navigateur, 'administrateur', mdp);
    const menu = page.locator('aside nav').getByRole('link', { name: 'Utilisateurs' });
    await menu.click();
    await page.waitForURL(/utilisateurs/);
    await attendre(page, 600);
    const creer = bouton(page.locator('main'), 'Créer un compte');
    await capturer(page, `${P}/1-15-1.png`, { zone: { x: 0, y: 0, width: 1366, height: 560 }, defiler: false, marques: [{ cible: menu, n: 1 }, { cible: creer, n: 2 }] });
    await creer.click();
    await attendre(page, 500);
    const p = panneau(page);
    await p.locator('#champ-nom').fill('KOFFI');
    await p.locator('#champ-prenoms').fill('Adjoua Estelle');
    await p.getByLabel('Téléphone').fill(TEL_EXEMPLE);
    const secretaire = p.getByLabel('Secrétaire').first();
    await secretaire.check();
    await capturer(page, `${P}/1-15-2.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: p.locator('#champ-nom'), n: 3, pastille: 'haut' },
        { cible: p.getByLabel('Téléphone'), n: 4, pastille: 'haut' },
        { cible: secretaire.locator('xpath=..'), n: 5, pastille: 'droite' },
        { cible: bouton(p, 'Créer le compte'), n: 6, pastille: 'haut' },
    ] });
    await bouton(p, 'Créer le compte').click();
    await attendre(page, 1200);
    const fenetre = page.locator('main [x-data=copiable]').first();
    await capturer(page, `${P}/1-15-3.png`, { zone: fenetre, marge: 20, masques: ['main code'],
        marques: [{ cible: page.getByRole('button', { name: 'J\'ai noté le mot de passe' }), n: 7, pastille: 'haut' }] });
    await page.getByRole('button', { name: 'J\'ai noté le mot de passe' }).click();
    await attendre(page, 600);
    await page.getByPlaceholder('Nom, téléphone ou e-mail').fill('KOFFI');
    await attendre(page, 1000);
    const ligne = page.locator('tr').filter({ hasText: 'KOFFI' });
    await capturer(page, `${P}/1-15-resultat.png`, { zone: page.locator('main table').first(), marques: [{ cible: ligne, n: null }] });
    await page.context().close();
}

// 1-16 Rôles et droits (super administrateur) ----------------------------------------------------
async function roles(navigateur, mdp) {
    artisan(['talensys:super-administrateur', COMPTES.administrateur], { silencieux: true });
    try {
        const page = await session(navigateur, 'administrateur', mdp);
        const entrer = entrerDansLeCampus(page);
        await capturer(page, `${P}/1-16-1.png`, { zone: 'ecran', marques: [{ cible: entrer, n: 1, pastille: 'haut' }] });
        await entrer.click();
        await attendre(page, 1000);
        await ouvrir(page, '/utilisateurs/roles');
        const main = page.locator('main');
        const ligneSecretaire = main.locator('tr').filter({ hasText: 'Secrétaire' }).first();
        const droits = ligneSecretaire.getByRole('button', { name: 'Droits' }).or(ligneSecretaire.getByRole('link', { name: 'Droits' })).first();
        await capturer(page, `${P}/1-16-2.png`, { zone: 'ecran', marques: [
            { cible: page.locator('aside nav').getByRole('link', { name: 'Rôles' }), n: 2 },
            { cible: main.getByText('Composer un rôle').first(), n: 3 },
            { cible: droits, n: 4, pastille: 'haut' },
        ] });
        await droits.click();
        await attendre(page, 800);
        const pd = panneau(page);
        await capturer(page, `${P}/1-16-3.png`, { zone: pd, marge: 0, defiler: false, marques: [{ cible: pd.getByText('Modifier les droits').first(), n: 5, pastille: 'haut' }] });
        await page.context().close();
    } finally {
        artisan(['talensys:super-administrateur', COMPTES.administrateur, '--retirer'], { silencieux: true });
    }
    // Donner un rôle à un compte existant : Utilisateurs › Modifier.
    const page = await session(navigateur, 'administrateur', mdp, '/utilisateurs');
    const ligne = page.locator('tr').filter({ hasText: 'GBAGBO' });
    await capturer(page, `${P}/1-16-4.png`, { zone: ligne, marge: 12, marques: [{ cible: ligne.getByRole('button', { name: 'Modifier' }), n: 6, pastille: 'haut' }] });
    await ligne.getByRole('button', { name: 'Modifier' }).click();
    await attendre(page, 500);
    const p = panneau(page);
    await capturer(page, `${P}/1-16-5.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: p.getByText('Rôles', { exact: true }).first(), n: 7, pastille: 'droite' },
        { cible: bouton(p, 'Enregistrer'), n: 8, pastille: 'haut' },
    ] });
    await page.context().close();
}

// 1-17 Double authentification obligatoire --------------------------------------------------------
async function securite(navigateur, mdp) {
    const page = await session(navigateur, 'administrateur', mdp, '/parametres/entete');
    await capturer(page, `${P}/1-17-1.png`, { zone: { x: 280, y: 64, width: 1086, height: 260 }, defiler: false, marques: [
        { cible: onglet(page, 'Sécurité'), n: 1, pastille: 'haut' },
    ] });
    await onglet(page, 'Sécurité').click();
    await page.waitForURL(/parametres\/securite/);
    await attendre(page, 600);
    const main = page.locator('main');
    const cases = ['Comptable', 'Caissier'].map((r) => main.getByRole('checkbox', { name: new RegExp('^' + r) }));
    for (const c of cases) await c.check();
    await capturer(page, `${P}/1-17-2.png`, { zone: { x: 280, y: 64, width: 1086, height: 600 }, defiler: false, marques: [
        { cible: cases[0].locator('xpath=ancestor::label[1]'), n: 2, pastille: 'droite' },
        { cible: cases[1].locator('xpath=ancestor::label[1]'), n: 3, pastille: 'droite' },
    ] });
    const enregistrer = bouton(main, 'Enregistrer la politique');
    await enregistrer.scrollIntoViewIfNeeded();
    await capturer(page, `${P}/1-17-3.png`, { zone: enregistrer, marge: 30, marques: [{ cible: enregistrer, n: 4 }] });
    await enregistrer.click();
    await attendre(page, 900);
    await capturer(page, `${P}/1-17-resultat.png`, { zone: page.locator('[aria-live=polite] > div').first(), marge: 16, defiler: false });
    // Retour à la politique du jeu de démonstration (aucun rôle), pour les captures suivantes.
    for (const c of cases) await c.uncheck();
    await enregistrer.click();
    await attendre(page, 900);
    await page.context().close();
}

// 1-19 Signatures des documents -------------------------------------------------------------------
async function signatures(navigateur, mdp) {
    const page = await session(navigateur, 'administrateur', mdp, '/parametres/entete');
    await capturer(page, `${P}/1-19-1.png`, { zone: { x: 280, y: 64, width: 1086, height: 260 }, defiler: false, marques: [
        { cible: onglet(page, 'Signatures'), n: 1, pastille: 'haut' },
    ] });
    await onglet(page, 'Signatures').click();
    await page.waitForURL(/parametres\/signatures/);
    await attendre(page, 600);
    const main = page.locator('main');
    const ajouter = bouton(main, 'Ajouter une signature');
    await capturer(page, `${P}/1-19-2.png`, { zone: { x: 280, y: 64, width: 1086, height: 600 }, defiler: false, marques: [{ cible: ajouter, n: 2 }] });
    await ajouter.click();
    await attendre(page, 500);
    const p = panneau(page);
    await p.getByLabel('Nom du signataire').fill('Bintou TOURÉ');
    await p.getByLabel('Fonction').fill('La Directrice');
    // Une signature tracée dans le navigateur, déposée comme un fichier PNG.
    const image = await page.evaluate(() => {
        const toile = document.createElement('canvas');
        toile.width = 600; toile.height = 200;
        const c = toile.getContext('2d');
        c.strokeStyle = '#1b2c6e'; c.lineWidth = 6; c.lineCap = 'round';
        c.beginPath(); c.moveTo(40, 130);
        for (let x = 40; x <= 520; x += 8) c.lineTo(x, 110 + 50 * Math.sin(x / 38) * Math.cos(x / 140));
        c.moveTo(70, 170); c.lineTo(540, 150); c.stroke();
        return toile.toDataURL('image/png').split(',')[1];
    });
    await p.locator('input[type=file]').setInputFiles({ name: 'signature.png', mimeType: 'image/png', buffer: Buffer.from(image, 'base64') });
    await attendre(page, 1200);
    const certificat = p.getByRole('checkbox', { name: /^Certificat de scolarité/ });
    const bulletin = p.getByRole('checkbox', { name: /^Bulletin de notes/ });
    await certificat.check();
    await bulletin.check();
    await p.getByLabel('Nom du signataire').scrollIntoViewIfNeeded();
    await capturer(page, `${P}/1-19-3.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: p.getByLabel('Nom du signataire'), n: 3, pastille: 'haut' },
        { cible: p.getByLabel('Fonction'), n: 4, pastille: 'haut' },
        { cible: p.getByText('Remplacer l’image').first(), n: 5, pastille: 'droite' },
        { cible: certificat.locator('xpath=ancestor::label[1]'), n: 6, pastille: 'droite' },
    ] });
    const enregistrer = bouton(p, 'Enregistrer');
    await capturer(page, `${P}/1-19-4.png`, { zone: p, marge: 0, defiler: false, marques: [{ cible: enregistrer, n: 7, pastille: 'haut' }] });
    await enregistrer.click();
    await attendre(page, 1200);
    await sansMessages(page);
    await capturer(page, `${P}/1-19-resultat.png`, { zone: { x: 280, y: 64, width: 1086, height: 700 }, defiler: false });
    await page.context().close();
}

// 1-20 E-learning (super administrateur, demande du 18/12/2026) ----------------------------------------
async function elearning(navigateur, mdp) {
    // Départ : E-learning désactivé (module « sur demande »), pour montrer le bouton d'activation.
    // Il reste activé ensuite, comme le veulent les fiches 7-08 et 8-11.
    tinker(`app(App\\Domaine\\Socle\\Services\\Parametres::class)->definir('modules.actives', [], 1); echo 'ok';`);
    artisan(['talensys:super-administrateur', COMPTES.administrateur], { silencieux: true });
    try {
        const page = await session(navigateur, 'administrateur', mdp);
        await entrerDansLeCampus(page).click();
        await attendre(page, 1000);
        await ouvrir(page, '/parametres/elearning');
        const activer = bouton(page.locator('main'), 'Activer l’E-learning');
        await capturer(page, `${P}/1-20-1.png`, { zone: { x: 280, y: 64, width: 1086, height: 704 }, defiler: false, marques: [
            { cible: onglet(page, 'E-learning'), n: 1, pastille: 'haut' },
            { cible: activer, n: 2, pastille: 'haut' },
        ] });
        await activer.click();
        await attendre(page, 900);
        await capturer(page, `${P}/1-20-resultat.png`, { zone: page.locator('[aria-live=polite] > div').first(), marge: 16, defiler: false });
        await page.context().close();
    } finally {
        artisan(['talensys:super-administrateur', COMPTES.administrateur, '--retirer'], { silencieux: true });
    }
}

// 1-21 Forum (super administrateur, demande du 18/12/2026 ; groupes des parents et des clubs, 19/12/2026) -----
async function forum(navigateur, mdp) {
    // Départ : forum fermé, pour montrer le bouton d'ouverture.
    tinker(`app(App\\Domaine\\Socle\\Services\\Parametres::class)->definir('modules.actives', ['elearning'], 1); echo 'ok';`);
    artisan(['talensys:super-administrateur', COMPTES.administrateur], { silencieux: true });
    try {
        const page = await session(navigateur, 'administrateur', mdp);
        await entrerDansLeCampus(page).click();
        await attendre(page, 1000);
        await ouvrir(page, '/parametres/forum');
        const main = page.locator('main');
        const ouvrirForum = bouton(main, 'Ouvrir le forum');
        // Écran plus haut le temps de l'image : « Forum » est en bas du sous-menu des paramètres.
        await page.setViewportSize({ width: 1366, height: 1100 });
        await capturer(page, `${P}/1-21-1.png`, { zone: { x: 280, y: 64, width: 1086, height: 1036 }, defiler: false, marques: [
            { cible: onglet(page, 'Forum'), n: 1, pastille: 'haut' },
            { cible: ouvrirForum, n: 2, pastille: 'haut' },
        ] });
        await page.setViewportSize({ width: 1366, height: 768 });
        await ouvrirForum.click();
        await attendre(page, 900);
        await capturer(page, `${P}/1-21-resultat.png`, { zone: page.locator('[aria-live=polite] > div').first(), marge: 16, defiler: false });
        // Les réglages se suivent dans la page : fenêtre haute, pour les voir ensemble.
        await page.setViewportSize({ width: 1366, height: 2600 });
        await ouvrir(page, '/parametres/forum');
        const haut = await section(page, 'Groupes des parents et des clubs').boundingBox();
        const bas = await section(page, 'Charte des parents').boundingBox();
        await capturer(page, `${P}/1-21-2.png`, { zone: { x: haut.x - 24, y: haut.y - 24, width: haut.width + 48, height: bas.y + bas.height - haut.y + 48 }, defiler: false, marques: [
            { cible: bouton(main, 'Enregistrer les heures'), n: 3, pastille: 'droite' },
            { cible: bouton(main, 'Enregistrer la charte'), n: 4, pastille: 'droite' },
            { cible: bouton(main, 'Enregistrer les groupes'), n: 5, pastille: 'droite' },
            { cible: bouton(main, 'Enregistrer la charte des parents'), n: 6, pastille: 'droite' },
        ] });
        await page.context().close();
    } finally {
        artisan(['talensys:super-administrateur', COMPTES.administrateur, '--retirer'], { silencieux: true });
    }
}
