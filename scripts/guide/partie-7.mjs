// Partie 7 — Le portail des familles (téléphone) : captures des fiches 7-01 à 7-08.
// Le jeu de démonstration n'a ni compte de parent, ni annonce, ni mot aux parents, ni cahier de
// textes. Chaque fiche ouvre l'accès du parent de BAMBA Ines (26-00005, 6e 1) par le service de
// l'application et crée ce qu'elle montre, dans la base de démonstration seulement (restaurée après
// chaque fiche, voir aides.mjs). Le code provisoire n'est jamais écrit : il reste en mémoire et le
// champ qui le reçoit est un champ de mot de passe. Le numéro du parent est masqué sur les captures.

import { attendre, capturer, motDePasseDemo, nouvellePage, ouvrir, seConnecter, tinker, ADRESSE } from './outils.mjs';
import { capturerPdf, executerFiches, sansMessages } from './aides.mjs';
import { amener } from './partie-5.mjs';

const P = 'partie-7';
const ELEVE = 379; // BAMBA Ines
const MASQUE_TEL = ['input[autocomplete="username"]', 'input[type="tel"]'];

const FICHES = {
    '7-01': premiereConnexion, '7-02': notesEtAbsences, '7-03': bulletin, '7-04': paiements,
    '7-05': annoncesEtCarnet, '7-06': coursEtDevoirs, '7-07': profilEtBibliotheque, '7-08': coursEnLigne,
};

export async function executer(navigateur, mdp) {
    await executerFiches(P, FICHES, navigateur, mdp);
}

/**
 * Ouvre l'accès au portail du premier responsable de l'élève (service AccesPortail, comme le
 * secrétariat). « definitif » : le mot de passe devient celui de la démonstration. Rend
 * [identifiant, code provisoire ou null].
 */
function ouvrirAcces(definitif) {
    // Le mot de passe passe par l'environnement : il n'apparaît pas dans le code ni dans un message d'erreur.
    process.env.GUIDE_MDP_PORTAIL = definitif ? motDePasseDemo() : '';
    const sortie = tinker(`
        app(App\\Domaine\\Socle\\Services\\EntiteCourante::class)->pour(1, function () {
            setPermissionsTeamId(1);
            $sec = App\\Domaine\\Comptes\\Modeles\\User::query()->find(4);
            Illuminate\\Support\\Facades\\Auth::setUser($sec);
            $r = App\\Domaine\\Eleves\\Modeles\\Responsabilite::query()->where('eleve_id', ${ELEVE})->orderBy('id')->firstOrFail();
            $acces = app(App\\Domaine\\Portail\\Services\\AccesPortail::class)->ouvrir($r, $sec);
            $compte = $acces['compte'];
            if (${definitif ? 'true' : 'false'}) {
                app(App\\Domaine\\Comptes\\Services\\Comptes::class)->changerMotDePasse($compte, getenv('GUIDE_MDP_PORTAIL'));
                $compte->forceFill(['doit_changer_mdp' => false])->save();
            }
            echo 'IDENT=', $compte->telephone ?? $compte->email, "\\n", 'CODE=', ${definitif ? "''" : "($acces['code'] ?? '')"}, "\\n";
        });`);
    delete process.env.GUIDE_MDP_PORTAIL;
    const ident = /IDENT=(.*)/.exec(sortie)?.[1]?.trim();
    const code = /CODE=(.*)/.exec(sortie)?.[1]?.trim() || null;
    if (!ident) throw new Error('Accès au portail non ouvert.');
    return [ident, code];
}

/** Contenus montrés sur le portail : annonce, mot du professeur, page du cahier de textes. */
function contenus() {
    tinker(`
        app(App\\Domaine\\Socle\\Services\\EntiteCourante::class)->pour(1, function () {
            setPermissionsTeamId(1);
            $u = fn ($id) => App\\Domaine\\Comptes\\Modeles\\User::query()->find($id);
            Illuminate\\Support\\Facades\\Auth::setUser($u(2));
            app(App\\Domaine\\Portail\\Services\\Annonces::class)->publier(['titre' => 'Réunion des parents d’élèves', 'cible' => 'etablissement',
                'contenu' => 'Les parents sont invités à la réunion de fin de trimestre le samedi 19/12/2026 à 9 h, dans la cour du collège.'], 1, $u(2));
            Illuminate\\Support\\Facades\\Auth::setUser($u(15));
            $inscription = App\\Domaine\\Eleves\\Modeles\\Inscription::query()->where('eleve_id', ${ELEVE})->where('classe_id', 29)->firstOrFail();
            app(App\\Domaine\\VieScolaire\\Services\\MotsParents::class)->ecrire($inscription, 'Cahier oublié',
                'Ines a oublié son cahier de français deux fois cette semaine. Merci de vérifier son cartable le soir.', $u(15));
            app(App\\Domaine\\CahierTextes\\Services\\CahierTextes::class)->enregistrer(['classe_id' => 29, 'matiere_id' => 1, 'date_seance' => '2026-12-10',
                'heure_debut' => '08:00', 'titre' => 'Le conte : lecture et compréhension', 'contenu' => 'Lecture du conte « La tortue et le lièvre ».',
                'travail' => 'Relire le conte et répondre aux questions 1 à 4.', 'travail_pour' => '2026-12-15'], $u(15));
        });
        echo 'ok';`);
}

/** Chaque enseignant de la 6e 1 termine la saisie de ses évaluations du 1er trimestre : les notes deviennent visibles. */
function terminerSaisies() {
    tinker(`
        app(App\\Domaine\\Socle\\Services\\EntiteCourante::class)->pour(1, function () {
            setPermissionsTeamId(1);
            $service = app(App\\Domaine\\Evaluations\\Services\\Evaluations::class);
            foreach (App\\Domaine\\Evaluations\\Modeles\\Evaluation::query()->where('classe_id', 29)->where('periode_id', 13)->get() as $e) {
                $prof = App\\Domaine\\Comptes\\Modeles\\User::query()->where('personnel_id', $e->personnel_id)->first();
                if ($prof) { Illuminate\\Support\\Facades\\Auth::setUser($prof); $service->terminer($e, $prof); }
            }
        });
        echo 'ok';`);
}

async function parent(navigateur, mdp, rubrique = null) {
    const [ident] = ouvrirAcces(true);
    const page = await nouvellePage(navigateur, 'telephone');
    await seConnecter(page, ident, mdp);
    if (rubrique !== undefined) await ouvrir(page, rubrique ? `/portail/enfants/${ELEVE}?rubrique=${rubrique}` : `/portail/enfants/${ELEVE}`);
    return page;
}

const section = (page, titre) => page.locator('section', { has: page.getByRole('heading', { name: titre, exact: true }) }).first();

// 7-01 Première connexion au portail -------------------------------------------------------------------------
async function premiereConnexion(navigateur) {
    const [ident, code] = ouvrirAcces(false);
    if (!code) throw new Error('Pas de code provisoire : le parent a une adresse e-mail (lien d’activation).');
    const page = await nouvellePage(navigateur, 'telephone');
    await page.goto(`${ADRESSE}/`, { waitUntil: 'networkidle' });
    await attendre(page, 500);
    const espace = page.getByText('Élève / Parent', { exact: true }).first();
    await espace.click();
    await attendre(page, 500);
    await capturer(page, `${P}/7-01-1.png`, { defiler: false, marques: [
        { cible: page.getByRole('link', { name: 'Parent', exact: true }), n: 1, pastille: 'haut' },
    ] });
    // Sur téléphone, le pied de page recouvre le choix « Parent » (D-33) : clic direct sur le lien.
    await page.getByRole('link', { name: 'Parent', exact: true }).evaluate((el) => el.click());
    await page.waitForURL(/\/parent$/);
    await attendre(page, 500);
    await page.getByLabel('Téléphone ou e-mail').fill(ident);
    await page.getByLabel('Mot de passe').fill(code);
    await capturer(page, `${P}/7-01-2.png`, { defiler: false, masques: MASQUE_TEL, marques: [
        { cible: page.getByLabel('Téléphone ou e-mail'), n: 2, pastille: 'haut' },
        { cible: page.getByLabel('Mot de passe'), n: 3, pastille: 'haut' },
        { cible: page.getByRole('button', { name: 'Se connecter' }), n: 4, pastille: 'haut' },
    ] });
    await Promise.all([page.waitForURL((u) => !u.pathname.endsWith('/parent')), page.getByRole('button', { name: 'Se connecter' }).click()]);
    await attendre(page, 800);
    const mdp = motDePasseDemo();
    await page.getByLabel('Mot de passe actuel').fill(code);
    await page.locator('#champ-nouveau').fill(mdp);
    await page.locator('#champ-nouveau_confirmation').fill(mdp);
    await capturer(page, `${P}/7-01-3.png`, { defiler: false, marques: [
        { cible: page.getByLabel('Mot de passe actuel'), n: 5, pastille: 'haut' },
        { cible: page.locator('#champ-nouveau'), n: 6, pastille: 'haut' },
        { cible: page.locator('#champ-nouveau_confirmation'), n: 7, pastille: 'haut' },
        { cible: page.getByRole('button', { name: 'Enregistrer le mot de passe' }), n: 8, pastille: 'haut' },
    ] });
    await page.getByRole('button', { name: 'Enregistrer le mot de passe' }).click();
    await page.waitForURL(/\/portail/);
    await attendre(page, 1000);
    await sansMessages(page);
    await capturer(page, `${P}/7-01-resultat.png`, { defiler: false });
    await page.context().close();
}

// 7-02 Notes et absences --------------------------------------------------------------------------------------
async function notesEtAbsences(navigateur, mdp) {
    terminerSaisies();
    const page = await parent(navigateur, mdp, null);
    await ouvrir(page, '/portail');
    const carte = page.locator('main a[href*="/portail/enfants/"]').first();
    await capturer(page, `${P}/7-02-1.png`, { defiler: false, marques: [{ cible: carte, n: 1, pastille: 'haut' }] });
    await ouvrir(page, `/portail/enfants/${ELEVE}?rubrique=notes`);
    await capturer(page, `${P}/7-02-2.png`, { defiler: false });
    await ouvrir(page, `/portail/enfants/${ELEVE}?rubrique=vie-scolaire`);
    const assiduite = section(page, 'Assiduité');
    await assiduite.scrollIntoViewIfNeeded();
    await attendre(page, 400);
    await capturer(page, `${P}/7-02-resultat.png`, { defiler: false, marques: [{ cible: assiduite.getByRole('heading').first(), n: 2, pastille: 'droite' }] });
    await page.context().close();
}

// 7-03 Télécharger un bulletin -------------------------------------------------------------------------------
async function bulletin(navigateur, mdp) {
    amener(7);
    const page = await parent(navigateur, mdp, 'notes');
    const bulletins = section(page, 'Bulletins');
    await bulletins.scrollIntoViewIfNeeded();
    await attendre(page, 400);
    const lien = bulletins.locator('a').first();
    await capturer(page, `${P}/7-03-1.png`, { defiler: false, marques: [{ cible: lien, n: 1, pastille: 'haut' }] });
    await capturerPdf(page, await lien.getAttribute('href'), `${P}/7-03-resultat.png`, { hauteur: 1000 });
    await page.context().close();
}

// 7-04 Paiements et reçus ------------------------------------------------------------------------------------
async function paiements(navigateur, mdp) {
    const page = await parent(navigateur, mdp, 'paiements');
    await capturer(page, `${P}/7-04-1.png`, { defiler: false });
    const recu = page.locator('main a[href*="/portail/recus/"]').first();
    await recu.scrollIntoViewIfNeeded();
    await attendre(page, 400);
    await capturer(page, `${P}/7-04-2.png`, { defiler: false, marques: [{ cible: recu, n: 1, pastille: 'haut' }] });
    // Le reçu s'ouvre en page HTML prête à imprimer (pas un PDF) : on la capture sur le téléphone.
    // Sur téléphone, la page du reçu dépasse l'écran (D-34) : on la montre en entier, à la largeur d'un ordinateur.
    const feuille = await page.context().newPage();
    await feuille.setViewportSize({ width: 1000, height: 1100 });
    await feuille.goto(await recu.getAttribute('href'));
    await attendre(feuille, 1500);
    await capturer(feuille, `${P}/7-04-resultat.png`, { defiler: false });
    await feuille.close();
    await page.context().close();
}

// 7-05 Annonces et carnet de correspondance ------------------------------------------------------------------
async function annoncesEtCarnet(navigateur, mdp) {
    contenus();
    const page = await parent(navigateur, mdp, null);
    await ouvrir(page, '/portail');
    const annonces = page.getByRole('heading', { name: /Annonces/ }).first();
    await annonces.scrollIntoViewIfNeeded().catch(() => {});
    await attendre(page, 400);
    await capturer(page, `${P}/7-05-1.png`, { defiler: false });
    await ouvrir(page, `/portail/enfants/${ELEVE}?rubrique=vie-scolaire`);
    const carnet = section(page, 'Carnet de correspondance');
    await carnet.scrollIntoViewIfNeeded();
    await attendre(page, 400);
    const lu = carnet.getByRole('button').first();
    await capturer(page, `${P}/7-05-2.png`, { defiler: false, marques: [{ cible: lu, n: 1, pastille: 'haut' }] });
    await lu.click();
    await attendre(page, 1200);
    await sansMessages(page);
    await section(page, 'Carnet de correspondance').scrollIntoViewIfNeeded();
    await capturer(page, `${P}/7-05-resultat.png`, { defiler: false });
    await page.context().close();
}

// 7-06 Emploi du temps et cahier de textes -------------------------------------------------------------------
async function coursEtDevoirs(navigateur, mdp) {
    contenus();
    const page = await parent(navigateur, mdp, 'cours');
    await capturer(page, `${P}/7-06-1.png`, { defiler: false });
    const edt = page.getByRole('heading', { name: 'Emploi du temps', exact: true });
    if (await edt.isVisible().catch(() => false)) {
        await edt.scrollIntoViewIfNeeded();
        await attendre(page, 400);
        await capturer(page, `${P}/7-06-resultat.png`, { defiler: false });
    }
    await page.context().close();
}

// 7-07 Profil, mot de passe et bibliothèque ------------------------------------------------------------------
async function profilEtBibliotheque(navigateur, mdp) {
    const page = await parent(navigateur, mdp, null);
    await ouvrir(page, '/portail/profil');
    await capturer(page, `${P}/7-07-1.png`, { defiler: false, masques: MASQUE_TEL });
    const securite = page.getByRole('link', { name: 'Changer le mot de passe' });
    await securite.scrollIntoViewIfNeeded();
    await attendre(page, 400);
    await capturer(page, `${P}/7-07-2.png`, { defiler: false, masques: MASQUE_TEL, marques: [
        { cible: page.getByRole('button', { name: /^Enregistrer/ }).last(), n: 1, pastille: 'haut' },
        { cible: securite, n: 2, pastille: 'haut' },
    ] });
    await ouvrir(page, '/portail/bibliotheque');
    await capturer(page, `${P}/7-07-resultat.png`, { defiler: false });
    await page.context().close();
}

// 7-08 Cours en ligne et exercices (E-learning, 17/12/2026) -------------------------------------------------
/** Le professeur de français de la 6e 1 (compte 15) met en ligne un cours (texte + lien) et un exercice de trois questions (choix, réponse courte, nombre). */
function contenusEnLigne() {
    const sortie = tinker(`
        // E-learning « sur demande » (18/12/2026) : activé comme le ferait le super administrateur (fiche 1-20).
        app(App\\Domaine\\Socle\\Services\\Parametres::class)->definir('modules.actives', ['elearning'], 1);
        app(App\\Domaine\\Socle\\Services\\EntiteCourante::class)->pour(1, function () {
            setPermissionsTeamId(1);
            $prof = App\\Domaine\\Comptes\\Modeles\\User::query()->find(15);
            Illuminate\\Support\\Facades\\Auth::setUser($prof);
            $groupe = '1-'.App\\Domaine\\Pedagogie\\Modeles\\Classe::query()->findOrFail(29)->niveau_id;
            $coursEnLigne = app(App\\Domaine\\Elearning\\Services\\CoursEnLigne::class);
            $cours = $coursEnLigne->enregistrer(null, ['groupe' => $groupe, 'classes' => [29], 'titre' => 'Leçon 3 : le conte africain',
                'contenu' => 'Le conte commence souvent par « Il était une fois ». Un personnage principal affronte une épreuve ; la fin donne une leçon de vie : la morale.',
                'liens' => [['lien' => 'https://fr.wikipedia.org/wiki/Conte', 'titre' => 'Le conte, sur Wikipédia']]],
                [], [], $prof);
            $coursEnLigne->publier($cours, $prof);
            $exercices = app(App\\Domaine\\Elearning\\Services\\ExercicesEnLigne::class);
            $exercice = $exercices->enregistrer(null, ['groupe' => $groupe, 'classes' => [29], 'cours_id' => $cours->id, 'titre' => 'Le conte : vérifiez vos acquis',
                'essais' => '2', 'questions' => [
                    ['type' => 'choix', 'points' => '1', 'enonce' => 'Comment commence souvent un conte ?', 'explication' => 'Cette formule place l’histoire hors du temps réel.', 'choix' => [
                        ['libelle' => '« Il était une fois… »', 'correct' => true], ['libelle' => '« Cher ami… »', 'correct' => false], ['libelle' => '« Hier soir, au marché… »', 'correct' => false]]],
                    ['type' => 'courte', 'points' => '2', 'enonce' => 'Comment appelle-t-on la leçon de vie donnée à la fin d’un conte ?', 'explication' => 'La morale tire la leçon de l’histoire.',
                        'acceptees' => ['la morale', 'morale']],
                    ['type' => 'nombre', 'points' => '1', 'enonce' => 'Le conte compte 3 épreuves de 4 pages chacune. Combien de pages en tout ?', 'explication' => '3 × 4 = 12.',
                        'valeur' => '12'],
                ]], $prof);
            $exercices->publier($exercice, $prof);
        });
        echo 'ok';`);
    if (!sortie.includes('ok')) throw new Error('Cours en ligne non créés.');
}

async function coursEnLigne(navigateur, mdp) {
    contenusEnLigne();
    const page = await parent(navigateur, mdp, 'en-ligne');
    await capturer(page, `${P}/7-08-1.png`, { defiler: false });
    await page.getByRole('link', { name: 'Faire l’exercice' }).first().click();
    await page.waitForLoadState('networkidle');
    await page.getByLabel('« Il était une fois… »').check();
    // Réponse courte et nombre (18/12/2026) : les deux champs écrits, dans l'ordre des questions.
    const ecrits = page.locator('form input[type="text"]');
    await ecrits.nth(0).fill('La Morale');
    await ecrits.nth(1).fill('15');
    const envoyer = page.getByRole('button', { name: 'Envoyer mes réponses' });
    await envoyer.scrollIntoViewIfNeeded();
    await attendre(page, 400);
    await capturer(page, `${P}/7-08-2.png`, { defiler: false, marques: [{ cible: envoyer, n: 5, pastille: 'haut' }] });
    await Promise.all([page.waitForLoadState('networkidle'), envoyer.click()]);
    await attendre(page, 800);
    await page.evaluate(() => window.scrollTo(0, 0));
    await capturer(page, `${P}/7-08-resultat.png`, { defiler: false });
    await page.context().close();
}
