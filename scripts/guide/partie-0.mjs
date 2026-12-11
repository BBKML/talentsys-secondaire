// Partie 0 — Prise en main : captures des fiches 0-01 à 0-11.
// Chaque fiche est refaite en vrai dans l'application de démonstration. Les comptes modifiés pour
// l'occasion (double authentification, mot de passe, adresse e-mail fictive) sont remis dans leur
// état d'origine avant et après, pour que le script puisse être relancé autant de fois qu'il faut.

import { ADRESSE, COMPTES, attendre, capturer, codeTemporel, nouvellePage, ouvrir, seConnecter, tinker } from './outils.mjs';

const P = 'partie-0';
const USER = 'App\\Domaine\\Comptes\\Modeles\\User';
const EMAIL_FICTIF = 'surveillance@exemple.ci';

/** Remet un compte de démonstration dans son état d'origine (mot de passe, double authentification…). */
function remettreCompte(telephone, motDePasse, email = null) {
    tinker(`$u = ${USER}::query()->where('telephone', '${telephone}')->firstOrFail();
        $u->forceFill(['password' => Illuminate\\Support\\Facades\\Hash::make('${motDePasse}'), 'email' => ${email ? `'${email}'` : 'null'},
            'deux_facteurs_secret' => null, 'deux_facteurs_codes' => null, 'deux_facteurs_active_le' => null,
            'echecs_connexion' => 0, 'verrouille_jusqu_au' => null, 'doit_changer_mdp' => false])->save();
        App\\Domaine\\Comptes\\Modeles\\JetonActivation::query()->where('user_id', $u->id)->delete();
        App\\Domaine\\Communication\\Modeles\\MessageSortant::query()->withoutGlobalScopes()->where('destinataire', '${EMAIL_FICTIF}')->delete();`);
}

/** Ouvre le menu du compte (bas du menu de gauche, sur ordinateur). */
async function menuCompte(page) {
    const bouton = page.locator('aside button[aria-haspopup="true"]');
    await bouton.click();
    await page.waitForTimeout(300);
    return bouton;
}

const section = (page, titre) => page.locator('section', { has: page.getByRole('heading', { name: titre, exact: true }) }).first();

export async function executer(navigateur, mdp) {
    tinker('Illuminate\\Support\\Facades\\Cache::flush();');
    remettreCompte(COMPTES.surveillant, mdp, EMAIL_FICTIF);
    remettreCompte(COMPTES.secretaire, mdp);
    try {
        await seConnecterFiche(navigateur, mdp);
        await doubleAuthentification(navigateur, mdp);
        await motDePasseOublie(navigateur, mdp);
        await changerMotDePasse(navigateur, mdp);
        await deconnexion(navigateur, mdp);
        await accueil(navigateur, mdp);
        await menu(navigateur, mdp);
        await recherche(navigateur, mdp);
        await aide(navigateur, mdp);
        await notifications(navigateur, mdp);
        await profil(navigateur, mdp);
    } finally {
        remettreCompte(COMPTES.surveillant, mdp);
        remettreCompte(COMPTES.secretaire, mdp);
        tinker('Illuminate\\Support\\Facades\\Cache::flush();');
    }
}

// 0-01 Se connecter -----------------------------------------------------------------------------
async function seConnecterFiche(navigateur, mdp) {
    const tel = await nouvellePage(navigateur, 'telephone');
    await ouvrir(tel, '/');
    await capturer(tel, `${P}/0-01-1-telephone.png`, { marques: [{ cible: tel.getByRole('link', { name: 'Administration' }), n: 1, bulle: 'Personnel de l’établissement', cote: 'dessus' }] });
    await tel.context().close();

    const page = await nouvellePage(navigateur, 'bureau');
    await ouvrir(page, '/');
    const cartes = page.getByRole('link', { name: 'Administration' }).locator('xpath=ancestor::*[.//*[contains(text(),"Enseignant")]][1]');
    await capturer(page, `${P}/0-01-1.png`, { zone: cartes, marques: [{ cible: page.getByRole('link', { name: 'Administration' }), n: 1, bulle: 'Secrétariat, caisse, direction…', cote: 'dessous' }] });
    await page.getByRole('link', { name: 'Administration' }).click();
    await page.waitForURL(/administration/);
    await attendre(page);
    const formulaire = page.locator('form').first();
    await page.getByLabel('Téléphone ou e-mail').fill(COMPTES.secretaire);
    await capturer(page, `${P}/0-01-2.png`, { zone: formulaire, marques: [{ cible: page.getByLabel('Téléphone ou e-mail'), n: 2, bulle: 'Votre numéro de téléphone' }] });
    await page.getByLabel('Mot de passe').fill('mauvais-mot-de-passe');
    await page.getByRole('button', { name: 'Se connecter' }).click();
    await attendre(page, 600);
    await capturer(page, `${P}/0-01-erreur.png`, { zone: formulaire, marques: [{ cible: page.getByText('Identifiant ou mot de passe incorrect.'), cadre: true }] });
    await page.getByLabel('Mot de passe').fill(mdp);
    await capturer(page, `${P}/0-01-3.png`, { zone: formulaire, marques: [{ cible: page.getByLabel('Mot de passe'), n: 3, bulle: 'Les points cachent ce que vous tapez' }] });
    await capturer(page, `${P}/0-01-4.png`, { zone: formulaire, marques: [{ cible: page.getByRole('button', { name: 'Se connecter' }), n: 4 }] });
    await Promise.all([page.waitForURL((u) => !u.pathname.startsWith('/administration')), page.getByRole('button', { name: 'Se connecter' }).click()]);
    await attendre(page, 600);
    await capturer(page, `${P}/0-01-resultat.png`, { zone: { x: 0, y: 0, width: 1366, height: 430 } });
    await page.context().close();
    remettreCompte(COMPTES.secretaire, mdp);
}

// 0-02 Double authentification ------------------------------------------------------------------
async function doubleAuthentification(navigateur, mdp) {
    const page = await nouvellePage(navigateur, 'bureau');
    await seConnecter(page, 'surveillant', mdp);
    await menuCompte(page);
    const lien = page.getByRole('link', { name: 'Double authentification' });
    await capturer(page, `${P}/0-02-1.png`, { zone: page.locator('aside'), marge: 0, marques: [{ cible: lien, n: 1 }] });
    await lien.click();
    await page.waitForURL(/deux-facteurs/);
    await attendre(page);
    const configurer = page.getByRole('button', { name: 'Configurer la double authentification' });
    await capturer(page, `${P}/0-02-2.png`, { zone: section(page, 'Protection de connexion'), marques: [{ cible: configurer, n: 2 }] });
    await configurer.click();
    await attendre(page, 600);
    const cle = (await page.locator('code').first().innerText()).trim();
    await capturer(page, `${P}/0-02-3.png`, { zone: section(page, 'Associez votre application'), masques: ['code'], marques: [{ cible: page.locator('code').first(), n: 3 }] });
    // Le code change toutes les 30 secondes : on attend le début d'une période pour ne pas le rater.
    const reste = 30000 - (Date.now() % 30000);
    if (reste < 8000) await page.waitForTimeout(reste + 500);
    await page.getByLabel('Code à 6 chiffres').fill(codeTemporel(cle));
    const formulaire = page.locator('form', { has: page.getByLabel('Code à 6 chiffres') });
    await capturer(page, `${P}/0-02-4.png`, { zone: formulaire, masques: ['input[autocomplete="one-time-code"]'], marques: [{ cible: page.getByLabel('Code à 6 chiffres'), n: 4, bulle: 'Le code affiché par l’application' }, { cible: page.getByRole('button', { name: 'Confirmer et activer' }), n: 5 }] });
    await page.getByRole('button', { name: 'Confirmer et activer' }).click();
    await attendre(page, 800);
    // Défaut relevé (DEFAUTS-RELEVES.md) : l'application revient tout de suite à l'accueil, sans
    // afficher les codes de secours. On constate l'état depuis la page de la double authentification.
    await page.waitForURL((u) => !u.pathname.includes('deux-facteurs'), { timeout: 60000 });
    await ouvrir(page, '/securite/deux-facteurs');
    await capturer(page, `${P}/0-02-resultat.png`, { zone: section(page, 'Double authentification activée') });
    await page.context().close();

    // Connexion suivante : le code est demandé.
    const suite = await nouvellePage(navigateur, 'bureau');
    await suite.goto(`${ADRESSE}/connexion`, { waitUntil: 'networkidle' });
    await suite.getByLabel('Téléphone ou e-mail').fill(COMPTES.surveillant);
    await suite.getByLabel('Mot de passe').fill(mdp);
    await suite.getByRole('button', { name: 'Se connecter' }).click();
    await suite.waitForURL(/deux-facteurs/);
    await attendre(suite);
    const champ = suite.getByLabel('Code de vérification ou code de secours');
    const formulaire2 = suite.locator('form', { has: champ });
    await champ.fill(codeTemporel(cle));
    await capturer(suite, `${P}/0-02-7.png`, { masques: ['input[autocomplete="one-time-code"]'], zone: { x: 450, y: 110, width: 470, height: 420 }, marques: [{ cible: champ, n: 7, bulle: 'Code de l’application', cote: 'droite' }, { cible: suite.getByRole('button', { name: 'Vérifier' }), n: 8 }] });
    await champ.fill('123456');
    await suite.getByRole('button', { name: 'Vérifier' }).click();
    await attendre(suite, 600);
    await capturer(suite, `${P}/0-02-erreur.png`, { zone: formulaire2, marques: [{ cible: formulaire2.locator('[role=alert], .text-erreur').first(), cadre: true }] });
    // Nouvelle période de 30 secondes : le code de l'activation ne peut pas resservir.
    await suite.waitForTimeout(30000 - (Date.now() % 30000) + 800);
    await champ.fill(codeTemporel(cle));
    await suite.getByRole('button', { name: 'Vérifier' }).click();
    await suite.waitForURL((u) => !u.pathname.includes('deux-facteurs'));
    await suite.context().close();
}

// 0-03 Mot de passe oublié ----------------------------------------------------------------------
async function motDePasseOublie(navigateur, mdp) {
    remettreCompte(COMPTES.surveillant, mdp, EMAIL_FICTIF);
    const page = await nouvellePage(navigateur, 'bureau');
    await ouvrir(page, '/connexion');
    const lien = page.getByRole('link', { name: 'Mot de passe oublié ?' });
    await capturer(page, `${P}/0-03-1.png`, { zone: { x: 380, y: 160, width: 606, height: 520 }, marques: [{ cible: lien, n: 1 }] });
    await lien.click();
    await page.waitForURL(/mot-de-passe-oublie/);
    await attendre(page);
    const champ = page.getByRole('textbox').first();
    await champ.fill(COMPTES.surveillant);
    const formulaire = page.locator('form').first();
    await capturer(page, `${P}/0-03-2.png`, { zone: formulaire, marques: [{ cible: champ, n: 2, bulle: 'Le même identifiant qu’à la connexion' }, { cible: page.getByRole('button', { name: 'Recevoir un lien' }), n: 3 }] });
    await page.getByRole('button', { name: 'Recevoir un lien' }).click();
    await attendre(page, 800);
    await capturer(page, `${P}/0-03-resultat-demande.png`, { zone: page.getByText('Si un compte correspond', { exact: false }).first().locator('xpath=..'), marge: 16 });

    // Le serveur de démonstration n'envoie aucun e-mail : le lien est lu dans le message préparé.
    const message = tinker(`echo App\\Domaine\\Communication\\Modeles\\MessageSortant::query()->withoutGlobalScopes()
        ->where('destinataire', '${EMAIL_FICTIF}')->latest('id')->value('contenu');`);
    const trouve = message.match(/https?:\/\/\S+\/mot-de-passe\/[A-Za-z0-9]+/);
    if (!trouve) throw new Error('Lien de réinitialisation introuvable dans le message préparé.');
    const adresse = trouve[0].replace(/^https?:\/\/[^/]+/, ADRESSE);
    await page.goto(adresse, { waitUntil: 'networkidle' });
    await attendre(page);
    await page.getByLabel('Nouveau mot de passe').fill('Nouveau-2026');
    await page.getByLabel('Confirmez le mot de passe').fill('Nouveau-2026');
    const form2 = page.locator('form').first();
    await capturer(page, `${P}/0-03-4.png`, { zone: form2, marques: [{ cible: page.getByLabel('Nouveau mot de passe'), n: 4 }, { cible: page.getByLabel('Confirmez le mot de passe'), n: 5 }, { cible: page.getByRole('button', { name: 'Enregistrer' }), n: 6 }] });
    await page.getByRole('button', { name: 'Enregistrer' }).click();
    await attendre(page, 900);
    await capturer(page, `${P}/0-03-resultat.png`, { zone: { x: 400, y: 40, width: 566, height: 300 } });
    // Le même lien ne sert qu'une fois.
    await page.goto(adresse, { waitUntil: 'networkidle' });
    await attendre(page);
    await capturer(page, `${P}/0-03-erreur.png`, { zone: page.getByText('n’est plus valable', { exact: false }).first().locator('xpath=ancestor::*[self::form or self::section or self::div][2]'), marques: [{ cible: page.getByRole('link', { name: 'Demander un nouveau lien' }), n: null, cadre: true }] });
    await page.context().close();
    remettreCompte(COMPTES.surveillant, mdp);
}

// 0-04 Changer son mot de passe -----------------------------------------------------------------
async function changerMotDePasse(navigateur, mdp) {
    const page = await nouvellePage(navigateur, 'bureau');
    await seConnecter(page, 'surveillant', mdp);
    await menuCompte(page);
    const lien = page.getByRole('link', { name: 'Mot de passe', exact: true });
    await capturer(page, `${P}/0-04-1.png`, { zone: page.locator('aside'), marge: 0, marques: [{ cible: lien, n: 1 }] });
    await lien.click();
    await page.waitForURL(/mot-de-passe/);
    await attendre(page);
    const formulaire = page.locator('form').first();
    const remplir = async (actuel) => {
        await page.getByLabel('Mot de passe actuel').fill(actuel);
        await page.getByLabel('Nouveau mot de passe', { exact: true }).fill('Nouveau-2026');
        await page.getByLabel('Confirmez le nouveau mot de passe').fill('Nouveau-2026');
    };
    await remplir(mdp);
    await capturer(page, `${P}/0-04-2.png`, { zone: formulaire, marques: [
        { cible: page.getByLabel('Mot de passe actuel'), n: 2 },
        { cible: page.getByLabel('Nouveau mot de passe', { exact: true }), n: 3 },
        { cible: page.getByLabel('Confirmez le nouveau mot de passe'), n: 4 },
        { cible: page.getByRole('button', { name: 'Enregistrer le mot de passe' }), n: 5 },
    ] });
    await remplir('pas-le-bon-1');
    await page.getByRole('button', { name: 'Enregistrer le mot de passe' }).click();
    await attendre(page, 700);
    await capturer(page, `${P}/0-04-erreur.png`, { zone: formulaire, marques: [{ cible: formulaire.locator('.text-erreur, [role=alert]').first(), cadre: true }] });
    await remplir(mdp);
    await Promise.all([page.waitForURL((u) => !u.pathname.startsWith('/mot-de-passe')), page.getByRole('button', { name: 'Enregistrer le mot de passe' }).click()]);
    await attendre(page, 900);
    // Message bref en bas à gauche de l'écran (6 secondes).
    await capturer(page, `${P}/0-04-resultat.png`, { zone: page.locator('[aria-live=polite] > div').first(), marge: 16, defiler: false });
    await page.context().close();
    remettreCompte(COMPTES.surveillant, mdp);
}

// 0-05 Se déconnecter et déconnexion automatique ------------------------------------------------
async function deconnexion(navigateur, mdp) {
    const page = await nouvellePage(navigateur, 'bureau');
    await seConnecter(page, 'secretaire', mdp);
    const bouton = page.locator('aside button[aria-haspopup="true"]');
    await capturer(page, `${P}/0-05-1.png`, { zone: page.locator('aside'), marge: 0, marques: [{ cible: bouton, n: 1, bulle: 'Votre nom', cote: 'dessus' }] });
    await menuCompte(page);
    const sortir = page.locator('aside').getByRole('button', { name: 'Se déconnecter' });
    await capturer(page, `${P}/0-05-2.png`, { zone: page.locator('aside'), marge: 0, marques: [{ cible: sortir, n: 2 }] });
    await sortir.click();
    await attendre(page, 700);
    await capturer(page, `${P}/0-05-resultat.png`, { zone: { x: 0, y: 0, width: 1366, height: 560 } });
    await page.context().close();

    // Déconnexion automatique d'un poste de caisse : la dernière activité est reculée de 31 minutes.
    const caisse = await nouvellePage(navigateur, 'bureau');
    await seConnecter(caisse, 'comptable', mdp);
    await caisse.goto(`${ADRESSE}/connexion`, { waitUntil: 'domcontentloaded' }).catch(() => {});
    tinker(`$u = ${USER}::query()->where('telephone', '${COMPTES.comptable}')->firstOrFail();
        foreach (DB::table('sessions')->where('user_id', $u->id)->get() as $s) {
            try { $d = json_decode(Illuminate\\Support\\Facades\\Crypt::decrypt(base64_decode($s->payload)), true); } catch (Throwable) { continue; }
            $d['derniere_activite'] = now()->getTimestamp() - 31 * 60;
            DB::table('sessions')->where('id', $s->id)->update(['payload' => base64_encode(Illuminate\\Support\\Facades\\Crypt::encrypt(json_encode($d)))]);
        }`);
    await ouvrir(caisse, '/caisse');
    const message = caisse.getByText('Par sécurité, votre session', { exact: false });
    await capturer(caisse, `${P}/0-05-3.png`, { zone: caisse.locator('form').first(), marge: 40, marques: [{ cible: message, cadre: true }] });
    await caisse.context().close();
}

// 0-06 Accueil --------------------------------------------------------------------------------
async function accueil(navigateur, mdp) {
    const page = await nouvellePage(navigateur, 'bureau');
    await seConnecter(page, 'secretaire', mdp);
    await page.evaluate(() => window.scrollTo(0, 0));
    await capturer(page, `${P}/0-06-1.png`, { marques: [
        { cible: page.getByRole('heading', { level: 1 }).first(), n: 1, cote: 'droite' },
        { cible: section(page, 'Que voulez-vous faire ?'), n: 2 },
    ], defiler: false });
    await page.locator('section[aria-labelledby="titre-a-traiter"]').scrollIntoViewIfNeeded().catch(() => {});
    const aTraiter = page.locator('section[aria-labelledby="titre-a-traiter"]');
    if (await aTraiter.count()) await capturer(page, `${P}/0-06-2.png`, { zone: aTraiter, marques: [{ cible: aTraiter.getByRole('heading'), n: 3 }] });
    const acces = page.locator('section[aria-labelledby="titre-acces"]');
    if (await acces.count()) await capturer(page, `${P}/0-06-3.png`, { zone: acces, marques: [{ cible: acces.getByRole('heading'), n: 4 }] });
    await page.context().close();

    const tel = await nouvellePage(navigateur, 'telephone');
    await seConnecter(tel, 'enseignant', mdp);
    await capturer(tel, `${P}/0-06-telephone.png`, { marques: [{ cible: section(tel, 'Que voulez-vous faire ?'), n: 2 }], defiler: false });
    await tel.context().close();
}

// 0-07 Menu -----------------------------------------------------------------------------------
async function menu(navigateur, mdp) {
    const page = await nouvellePage(navigateur, 'bureau');
    await seConnecter(page, 'secretaire', mdp);
    const nav = page.locator('aside nav[aria-label="Menu principal"]');
    const aussi = nav.getByRole('button', { name: /Aussi/ });
    await aussi.click();
    await page.waitForTimeout(300);
    await capturer(page, `${P}/0-07-1.png`, { zone: page.locator('aside'), marge: 0, marques: [
        { cible: nav.getByRole('link', { name: 'Élèves' }).first(), n: 1, bulle: 'Vos écrans de travail' },
        { cible: aussi, n: 2, bulle: 'Les autres écrans' },
    ] });
    await page.context().close();

    const tel = await nouvellePage(navigateur, 'telephone');
    await seConnecter(tel, 'enseignant', mdp);
    const barre = tel.locator('nav[aria-label="Menu principal"]').last();
    const plus = barre.getByRole('button', { name: 'Plus' });
    await capturer(tel, `${P}/0-07-2-telephone.png`, { zone: { x: 0, y: 844 - 150, width: 390, height: 150 }, marques: [{ cible: barre.getByRole('link', { name: 'Accueil' }), n: 3, pastille: 'haut' }, { cible: plus, n: 4, pastille: 'haut' }], defiler: false });
    await plus.click();
    await tel.waitForTimeout(500);
    await capturer(tel, `${P}/0-07-3-telephone.png`, { defiler: false });
    await tel.context().close();
}

// 0-08 Recherche ------------------------------------------------------------------------------
async function recherche(navigateur, mdp) {
    const page = await nouvellePage(navigateur, 'bureau');
    await seConnecter(page, 'secretaire', mdp);
    const champ = page.getByPlaceholder('Rechercher un élève');
    const haut = { x: 280, y: 0, width: 700, height: 500 };
    await capturer(page, `${P}/0-08-1.png`, { zone: { x: 280, y: 0, width: 700, height: 70 }, marques: [{ cible: champ, n: 1, bulle: 'ou Ctrl K', cote: 'dessous' }], defiler: false });
    await page.keyboard.press('Control+k');
    await page.keyboard.type('coulibaly', { delay: 40 });
    await attendre(page, 900);
    await capturer(page, `${P}/0-08-2.png`, { zone: haut, marques: [{ cible: champ, n: 2 }], defiler: false });
    await champ.fill('');
    await page.keyboard.type('Kwame', { delay: 40 });
    await attendre(page, 900);
    const suggestion = page.getByText('Vous cherchiez peut-être', { exact: false }).first();
    await capturer(page, `${P}/0-08-3.png`, { zone: haut, marques: [{ cible: suggestion, n: 3, bulle: 'Noms proches', cote: 'droite' }], defiler: false });
    await champ.fill('');
    await page.keyboard.type('coulibaly', { delay: 40 });
    await attendre(page, 900);
    await page.keyboard.press('ArrowDown');
    await Promise.all([page.waitForURL(/eleves\/\d+/), page.keyboard.press('Enter')]).catch(async () => {
        await page.locator('[role=option], [role=listbox] a, ul a').filter({ hasText: /COULIBALY/i }).first().click();
        await page.waitForURL(/eleves\/\d+/);
    });
    await attendre(page, 700);
    await capturer(page, `${P}/0-08-resultat.png`, { zone: { x: 0, y: 0, width: 1366, height: 560 }, defiler: false });
    await page.context().close();
}

// 0-09 Aide -----------------------------------------------------------------------------------
async function aide(navigateur, mdp) {
    const page = await nouvellePage(navigateur, 'bureau');
    await seConnecter(page, 'secretaire', mdp);
    await ouvrir(page, '/inscriptions/nouvelle');
    const lien = page.getByRole('button', { name: 'Comment faire ?' });
    await capturer(page, `${P}/0-09-1.png`, { zone: { x: 280, y: 64, width: 700, height: 150 }, marques: [{ cible: lien, n: 1 }], defiler: false });
    await lien.click();
    await page.waitForTimeout(500);
    const panneau = await page.getByRole('dialog').boundingBox();
    await capturer(page, `${P}/0-09-2.png`, { zone: { x: panneau.x, y: 0, width: panneau.width, height: 400 }, defiler: false });
    await page.keyboard.press('Escape');
    const aideHaut = page.locator('header').getByRole('link', { name: 'Aide' });
    await capturer(page, `${P}/0-09-3.png`, { zone: { x: 260, y: 0, width: 1106, height: 70 }, marques: [{ cible: aideHaut, n: 3, cote: 'dessous', bulle: 'Le guide de votre rôle' }], defiler: false });
    await aideHaut.click();
    await page.waitForURL(/aide/);
    await attendre(page, 500);
    await capturer(page, `${P}/0-09-4.png`, { zone: { x: 0, y: 0, width: 1366, height: 600 }, marques: [{ cible: page.getByRole('navigation', { name: 'Guides' }), n: 4 }], defiler: false });
    await page.context().close();
}

// 0-10 Notifications --------------------------------------------------------------------------
async function notifications(navigateur, mdp) {
    tinker("DB::table('notifications')->where('data', 'like', '%Notes %saisir%')->delete();");
    const censeur = await nouvellePage(navigateur, 'bureau');
    await seConnecter(censeur, 'censeur', mdp);
    await ouvrir(censeur, '/suivi-notes');
    // On cherche une période où une saisie n'est pas terminée.
    const relancer = censeur.getByRole('button', { name: 'Relancer', exact: true }).first();
    const periodes = await censeur.getByLabel('Période').locator('option').evaluateAll((o) => o.map((e) => e.value));
    for (const valeur of periodes) {
        if (await relancer.count()) break;
        await censeur.getByLabel('Période').selectOption(valeur);
        await attendre(censeur, 800);
    }
    await relancer.scrollIntoViewIfNeeded();
    await relancer.click();
    await attendre(censeur, 900);
    await censeur.context().close();
    const telephone = tinker(`$n = DB::table('notifications')->where('data', 'like', '%Notes %saisir%')->latest()->first();
        echo ${USER}::query()->findOrFail($n->notifiable_id)->telephone;`).trim().split('\n').at(-1).trim();

    const page = await nouvellePage(navigateur, 'bureau');
    await seConnecter(page, telephone, mdp);
    const cloche = page.getByRole('button', { name: /^Notifications/ });
    await capturer(page, `${P}/0-10-1.png`, { zone: { x: 760, y: 0, width: 606, height: 80 }, marques: [{ cible: cloche, n: 1, bulle: 'Le chiffre : notifications non lues', cote: 'gauche' }], defiler: false });
    await cloche.click();
    await attendre(page, 600);
    const liste = page.locator('header div.absolute').filter({ hasText: 'Notifications' }).first();
    await capturer(page, `${P}/0-10-2.png`, { zone: liste, marques: [{ cible: liste.locator('button[wire\\:click^="ouvrir"]').first(), n: 2, bulle: 'Cliquez pour ouvrir l’écran concerné', cote: 'gauche' }], defiler: false });
    await Promise.all([page.waitForURL(/notes/), liste.locator('button[wire\\:click^="ouvrir"]').first().click()]);
    await attendre(page, 600);
    await capturer(page, `${P}/0-10-resultat.png`, { zone: { x: 0, y: 0, width: 1366, height: 520 }, defiler: false });
    await page.context().close();
}

// 0-11 Mon profil -----------------------------------------------------------------------------
async function profil(navigateur, mdp) {
    const page = await nouvellePage(navigateur, 'bureau');
    await seConnecter(page, 'secretaire', mdp);
    await menuCompte(page);
    const lien = page.getByRole('link', { name: 'Mon profil' });
    await capturer(page, `${P}/0-11-1.png`, { zone: page.locator('aside'), marge: 0, marques: [{ cible: lien, n: 1 }] });
    await lien.click();
    await page.waitForURL(/profil/);
    await attendre(page, 500);
    await capturer(page, `${P}/0-11-2.png`, { zone: section(page, 'Photo'), marques: [{ cible: section(page, 'Photo').getByText('Ajouter une photo').first(), n: 2 }] });
    const coord = section(page, 'Coordonnées');
    await capturer(page, `${P}/0-11-3.png`, { zone: coord, marques: [
        { cible: coord.getByLabel('Téléphone'), n: 3 },
        { cible: coord.getByLabel('Adresse e-mail'), n: 4, pastille: 'droite' },
        { cible: coord.getByLabel('Mot de passe actuel'), n: 5, bulle: 'Obligatoire pour enregistrer' },
        { cible: coord.getByRole('button', { name: 'Enregistrer' }), n: 6 },
    ] });
    await coord.getByLabel('Adresse e-mail').fill('secretariat@exemple.ci');
    await coord.getByLabel('Mot de passe actuel').fill('pas-le-bon-1');
    await coord.getByRole('button', { name: 'Enregistrer' }).click();
    await attendre(page, 700);
    await capturer(page, `${P}/0-11-erreur.png`, { zone: coord, marques: [{ cible: coord.getByText('Le mot de passe actuel est incorrect', { exact: false }), cadre: true }] });
    const compte = section(page, 'Compte');
    await capturer(page, `${P}/0-11-4.png`, { zone: compte, marques: [{ cible: compte.getByRole('link', { name: 'Changer le mot de passe' }), n: 7 }, { cible: compte.getByRole('link', { name: 'Double authentification' }) }] });
    await page.context().close();
}
