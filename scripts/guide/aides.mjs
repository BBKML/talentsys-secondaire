// Aides communes aux scripts de captures des parties 3 à 8 : repères dans les écrans, copie et
// restauration de la base de démonstration autour des fiches, comptes temporaires.

import { existsSync, mkdirSync, rmSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { ADRESSE, IMAGES, RACINE, REGLAGES, attendre, ecrireImage, instantane, motDePasseDemo, nouvellePage, ouvrir, resterAuPremierTrimestre, restaurerInstantane, seConnecter, tinker } from './outils.mjs';

export const ENTETE = { x: 280, y: 64, width: 1086, height: 704 };
export const HAUT = (hauteur) => ({ x: 280, y: 64, width: 1086, height: hauteur });

export const section = (page, titre) => page.locator('section', { has: page.getByRole('heading', { name: titre, exact: true }) }).first();
export const panneau = (page) => page.getByRole('dialog').last();
export const confirmation = (page) => page.getByRole('alertdialog').or(page.getByRole('dialog')).last();
export const onglet = (page, nom) => page.locator('main').getByRole('link', { name: nom, exact: true }).first();
export const bouton = (zone, nom) => zone.getByRole('button', { name: nom, exact: true }).first();
export const lien = (zone, nom) => zone.getByRole('link', { name: nom, exact: true }).first();
export const message = (page) => page.locator('[aria-live=polite] > div').first();
export const id = (zone, nom) => zone.locator(`[id="champ-${nom.replaceAll('.', '-')}"]`);

/** Jour de semaine (AAAA-MM-JJ) à partir d'aujourd'hui : jourOuvre(2) = dans deux jours ou le lundi suivant ; jourOuvre(-1) = le dernier jour de classe passé. */
export function jourOuvre(decalage) {
    const jour = new Date();
    jour.setDate(jour.getDate() + decalage);
    while (jour.getDay() === 0 || jour.getDay() === 6) jour.setDate(jour.getDate() + (decalage < 0 ? -1 : 1));
    return isoLocal(jour);
}

/** Prochain samedi, une semaine plus tard au moins si « semaines » le demande (AAAA-MM-JJ). */
export function prochainSamedi(semaines = 0) {
    const jour = new Date();
    do jour.setDate(jour.getDate() + 1); while (jour.getDay() !== 6);
    jour.setDate(jour.getDate() + 7 * semaines);
    return isoLocal(jour);
}

const isoLocal = (d) => [d.getFullYear(), String(d.getMonth() + 1).padStart(2, '0'), String(d.getDate()).padStart(2, '0')].join('-');
export const enFrancais = (iso) => iso.split('-').reverse().join('/');
/** Nom d'une entrée du menu, avec ou sans son nombre de messages à lire (« Forum 1 à lire »). */
const nomDEntree = (nom) => new RegExp(`^\\s*${nom.replace(/[.*+?^$()|{}[\]\\]/g, '\\$&')}\\s*(\\d+\\+?\\s*à lire\\s*)?$`);
export const menu = (page, nom) => page.locator('aside nav').getByRole('link', { name: nomDEntree(nom) }).first();

/** Retire les messages flottants et note leur texte (cité tel quel dans les fiches). */
export async function sansMessages(page) {
    const textes = await page.locator('[aria-live=polite] > div').allInnerTexts().catch(() => []);
    for (const t of textes) console.log(`    message : ${t.replace(/\s+/g, ' ').trim()}`);
    await page.evaluate(() => document.querySelectorAll('[aria-live=polite] > div').forEach((e) => e.remove())).catch(() => {});
}

/** Entrée du menu, même rangée dans une rubrique repliée (elle n'a alors pas de nom accessible). */
const entreeCachee = (page, nom) => page.locator('aside nav a').filter({ hasText: nomDEntree(nom) }).first();

/** Déplie la rubrique du menu (« Élèves et familles », « Vie de l'établissement »…) qui contient une entrée, si elle est repliée. */
export async function deplier(page, nom) {
    if (await menu(page, nom).isVisible().catch(() => false)) return false;
    await entreeCachee(page, nom).locator('xpath=ancestor::ul[1]/preceding-sibling::button[1]').click();
    await attendre(page, 400);
    return true;
}

/** Ouvre une entrée du menu, qu'elle soit visible ou rangée dans une rubrique repliée. */
export async function allerA(page, nom) {
    const rangee = await deplier(page, nom);
    const entree = menu(page, nom);
    const adresse = new URL(await entree.getAttribute('href'), ADRESSE).pathname;
    await entree.click();
    // La page change sans recharger : son adresse dit qu'elle est arrivée.
    await page.waitForURL((url) => url.pathname === adresse).catch(() => {});
    await attendre(page, 800);
    if (rangee) {
        // La page rechargée rouvre la rubrique : on attend la fin du mouvement pour bien placer la marque.
        await entree.scrollIntoViewIfNeeded().catch(() => {});
        await attendre(page, 1200);
    }
    return entree;
}

export async function session(navigateur, compte, mdp, chemin, format = 'bureau') {
    const page = await nouvellePage(navigateur, format);
    await seConnecter(page, compte, mdp);
    if (chemin) await ouvrir(page, chemin);
    return page;
}

/** Une erreur PHP dit sa cause à la fin, après le code envoyé ; une erreur du navigateur, au début. */
const resume = (texte) => {
    const lignes = texte.replace(/\u001b\[[\d;]*m/g, '').split('\n').map((l) => l.trim()).filter(Boolean);
    const cause = lignes.findIndex((l) => /Exception|Error /.test(l));
    return (texte.startsWith('php artisan') && cause > 0 ? lignes.slice(cause, cause + 4) : lignes.slice(0, 3)).join(' | ');
};

/**
 * Exécute une fiche. GUIDE_CONTINUER=1 (mise au point des scripts) : note l'erreur, garde une photo des
 * écrans ouverts dans « echecs » du stockage du guide, puis laisse passer à la fiche suivante.
 */
export async function executerFiche(numero, fiche, navigateur, mdp) {
    try {
        await fiche(navigateur, mdp);
    } catch (erreur) {
        if (!process.env.GUIDE_CONTINUER) throw erreur;
        const lieu = /(partie-\d|aides|outils)\.mjs:(\d+)/g;
        console.error(`  ÉCHEC ${numero} : ${resume(erreur.message)} [${[...(erreur.stack ?? '').matchAll(lieu)].map((m) => `${m[1]}:${m[2]}`).join(' < ')}]`);
        const dossier = join(REGLAGES.stockage, 'echecs');
        mkdirSync(dossier, { recursive: true });
        let rang = 0;
        for (const page of navigateur.contexts().flatMap((c) => c.pages())) {
            rang += 1;
            await page.screenshot({ path: join(dossier, `${numero}-${rang}.png`), timeout: 10000 }).catch(() => {});
        }
    } finally {
        for (const contexte of navigateur.contexts()) await contexte.close().catch(() => {});
    }
}

/**
 * Exécute les fiches choisies (GUIDE_FICHES=3-01,3-04 ; toutes par défaut). La base de démonstration est
 * copiée avant la première fiche puis restaurée après chacune, même en cas d'erreur. La copie n'est
 * effacée qu'à la fin normale : après un arrêt forcé, elle est remise d'abord.
 */
export async function executerFiches(partie, fiches, navigateur, mdp) {
    const choix = process.env.GUIDE_FICHES ? process.env.GUIDE_FICHES.split(',').filter((n) => fiches[n]) : Object.keys(fiches);
    if (choix.length === 0) return;
    const copie = join(REGLAGES.stockage, `instantane-${partie}.sql`);
    if (existsSync(copie)) restaurerInstantane(partie);
    else instantane(partie);
    for (const numero of choix) {
        try {
            resterAuPremierTrimestre();
            await executerFiche(numero, fiches[numero], navigateur, mdp);
        } finally {
            restaurerInstantane(partie);
        }
    }
    rmSync(copie, { force: true });
}

/**
 * Compte de démonstration pour un rôle sans compte livré (infirmier, trésorier du COGES…), créé
 * dans la base de démonstration seulement (elle est restaurée après la fiche). Renvoie le téléphone
 * à utiliser pour se connecter.
 */
export function compteTemporaire(role, telephone, nom, prenoms) {
    const php = `
        $e = App\\Domaine\\Socle\\Modeles\\Entite::where('code', 'DEMO-C')->firstOrFail();
        $comptes = app(App\\Domaine\\Comptes\\Services\\Comptes::class);
        [$c] = app(App\\Domaine\\Socle\\Services\\EntiteCourante::class)->pour($e->id, fn () => $comptes->creer(
            ['nom' => '${nom}', 'prenoms' => '${prenoms}', 'telephone' => '${telephone}'], [$e->id => ['${role}']]));
        $comptes->changerMotDePasse($c, '${motDePasseDemo()}');
        echo $c->id;`;
    tinker(php);
    return `+225${telephone}`;
}

/**
 * E-learning activé (comme le ferait le super administrateur, fiche 1-20), puis des leçons mises en ligne
 * par les enseignants du collège : cinq matières en 6e, le français dans les autres niveaux. Les fiches
 * 7-08 et 8-11 montrent ainsi des cartes garnies, et d'autres encore vides.
 */
export function leconsEnLigne() {
    // [compte de l'enseignant, matière, classe, jours écoulés, titre, texte]
    const lecons = [
        [15, 1, 29, 30, 'Leçon 1 : Lire un texte', 'Avant de lire, je regarde le titre, l’auteur et l’image. Puis je cherche : qui ? où ? quand ? quoi ?'],
        [15, 1, 29, 12, 'Leçon 2 : Écrire une lettre à un ami', 'Une lettre porte le lieu et la date, une formule d’appel, le message, une formule finale et la signature.'],
        [19, 8, 29, 25, 'Leçon 1 : Les nombres décimaux', 'Un nombre décimal a une partie entière et une partie décimale, séparées par une virgule : 12,5.'],
        [19, 8, 29, 4, 'Leçon 2 : Le cercle', 'Tous les points d’un cercle sont à la même distance du centre : cette distance est le rayon.'],
        [17, 5, 29, 18, 'Leçon 1 : Lire une carte', 'Une carte a un titre, une légende, une échelle et une orientation.'],
        [16, 2, 29, 15, 'Lesson 1: Greetings', 'Good morning! How are you? — I am fine, thank you.'],
        [21, 10, 29, 3, 'Leçon 1 : Les plantes de notre milieu', 'Une plante a des racines, une tige et des feuilles. Elle a besoin d’eau et de lumière.'],
        [15, 1, 30, 20, 'Leçon 1 : Le dialogue dans le récit', 'Le dialogue rapporte les paroles des personnages. Un tiret annonce chaque changement de personne.'],
        [15, 1, 31, 16, 'Leçon 1 : La lettre officielle', 'La lettre officielle s’adresse à une administration : objet, formule d’appel, demande, formule de politesse.'],
        [15, 1, 32, 9, 'Leçon 1 : Le texte argumentatif', 'Le texte argumentatif défend une thèse à l’aide d’arguments et d’exemples.'],
    ];
    process.env.GUIDE_LECONS = JSON.stringify(lecons);
    const sortie = tinker(`
        app(App\\Domaine\\Socle\\Services\\Parametres::class)->definir('modules.actives', ['elearning'], 1);
        app(App\\Domaine\\Socle\\Services\\EntiteCourante::class)->pour(1, function () {
            setPermissionsTeamId(1);
            $service = app(App\\Domaine\\Elearning\\Services\\CoursEnLigne::class);
            foreach (json_decode(getenv('GUIDE_LECONS'), true) as [$compte, $matiere, $classe, $jours, $titre, $texte]) {
                $prof = App\\Domaine\\Comptes\\Modeles\\User::query()->findOrFail($compte);
                Illuminate\\Support\\Facades\\Auth::setUser($prof);
                $niveau = App\\Domaine\\Pedagogie\\Modeles\\Classe::query()->findOrFail($classe)->niveau_id;
                Carbon\\CarbonImmutable::setTestNow(Carbon\\CarbonImmutable::now()->subDays($jours));
                $service->publier($service->enregistrer(null, ['groupe' => $matiere.'-'.$niveau, 'classes' => [$classe], 'titre' => $titre, 'contenu' => $texte, 'liens' => []], [], [], $prof), $prof);
                Carbon\\CarbonImmutable::setTestNow();
            }
        });
        echo 'LECONS=ok';`);
    delete process.env.GUIDE_LECONS;
    if (!sortie.includes('LECONS=ok')) throw new Error('Leçons en ligne non créées.');
}

/**
 * Forum ouvert (comme le ferait le super administrateur, fiche 1-21), avec les groupes des parents et des
 * clubs. Trois élèves de la 6e 1 et leurs parents ont un compte ; hier après-midi, ils ont échangé avec le
 * professeur principal. BAMBA Ines et son parent n'ont pas encore accepté leur charte : les fiches 7-09 et
 * 7-10 la montrent. Rend leurs identifiants de connexion ; le mot de passe est celui de la démonstration.
 */
export function discussionsDuForum() {
    process.env.GUIDE_MDP_PORTAIL = motDePasseDemo();
    const sortie = tinker(`
        app(App\\Domaine\\Socle\\Services\\Parametres::class)->definir('modules.actives', ['elearning', 'forum'], 1);
        app(App\\Domaine\\Socle\\Services\\EntiteCourante::class)->pour(1, function () {
            setPermissionsTeamId(1);
            $charte = app(App\\Domaine\\Forum\\Services\\CharteForum::class);
            $charte->modifierGroupes(1, true, true);
            $sec = App\\Domaine\\Comptes\\Modeles\\User::query()->findOrFail(4);
            $prof = App\\Domaine\\Comptes\\Modeles\\User::query()->findOrFail(15);
            $classe = App\\Domaine\\Pedagogie\\Modeles\\Classe::query()->findOrFail(29);
            $classe->update(['professeur_principal_id' => $prof->personnel_id]);
            $prof->assignRole('professeur_principal');
            app(Spatie\\Permission\\PermissionRegistrar::class)->forgetCachedPermissions();
            Illuminate\\Support\\Facades\\Auth::setUser($sec);
            $pret = function ($compte) {
                app(App\\Domaine\\Comptes\\Services\\Comptes::class)->changerMotDePasse($compte, getenv('GUIDE_MDP_PORTAIL'));
                $compte->forceFill(['doit_changer_mdp' => false])->save();
                return $compte->fresh();
            };
            $eleves = $parents = [];
            foreach (App\\Domaine\\Eleves\\Modeles\\Inscription::query()->with('eleve')->where('classe_id', 29)->orderBy('id')->limit(3)->get() as $i) {
                app(App\\Domaine\\Portail\\Services\\AccesEleves::class)->nouveauCode($i->eleve, $sec);
                $eleves[] = $pret(app(App\\Domaine\\Portail\\Services\\AccesEleves::class)->compte($i->eleve));
                $r = App\\Domaine\\Eleves\\Modeles\\Responsabilite::query()->where('eleve_id', $i->eleve_id)->orderBy('id')->firstOrFail();
                $parents[] = $pret(app(App\\Domaine\\Portail\\Services\\AccesPortail::class)->ouvrir($r, $sec)['compte']);
            }
            foreach ([$eleves[1], $eleves[2], $parents[1], $parents[2]] as $compte) $charte->accepter($compte, 1);
            $groupes = app(App\\Domaine\\Forum\\Services\\GroupesForum::class);
            $groupes->synchroniser(1);
            $messages = app(App\\Domaine\\Forum\\Services\\MessagesForum::class);
            $dire = function ($groupe, $auteur, $heure, $texte, $reponse = null, $question = null) use ($messages) {
                Carbon\\CarbonImmutable::setTestNow(Carbon\\CarbonImmutable::yesterday()->setTimeFromTimeString($heure));
                Illuminate\\Support\\Facades\\Auth::setUser($auteur);
                $m = $messages->envoyer($groupe->fresh(), $auteur, $texte, [], $reponse?->id, $question);
                Carbon\\CarbonImmutable::setTestNow();
                return $m;
            };
            $g = $groupes->groupeDeClasse($classe);
            $dire($g, $prof, '16:40', 'Bonjour à tous. Pour le prochain cours, relisez le conte africain et préparez vos questions.');
            $m = $dire($g, $eleves[1], '17:05', 'Bonjour Monsieur, faut-il apporter le livre ?');
            $dire($g, $prof, '17:20', 'Oui, le livre et le cahier de leçons.', $m);
            $q = $dire($g, $eleves[2], '18:10', 'Comment comparer 12,5 et 12,45 ? Je ne comprends pas pourquoi 12,5 est plus grand.', null, ['matiere_id' => 8]);
            $dire($g, $eleves[1], '18:25', 'Ajoute un zéro : 12,50 et 12,45. Après la virgule, 50 est plus grand que 45.', $q);
            $p = $groupes->groupeDesParents($classe);
            $dire($p, $prof, '17:30', 'Bonsoir. La réunion des parents de la 6e 1 se tient samedi à 9 h, en salle polyvalente.');
            $m = $dire($p, $parents[1], '19:05', 'Bonsoir Monsieur. Combien de temps dure la réunion ?');
            $dire($p, $prof, '19:20', 'Une heure environ. Les bulletins seront remis à la fin.', $m);
            echo 'ELEVE=', $eleves[0]->eleve->matricule, "\\n", 'PARENT=', $parents[0]->telephone ?? $parents[0]->email, "\\n";
        });`);
    delete process.env.GUIDE_MDP_PORTAIL;
    const eleve = /ELEVE=(.*)/.exec(sortie)?.[1]?.trim();
    const parent = /PARENT=(.*)/.exec(sortie)?.[1]?.trim();
    if (!eleve || !parent) throw new Error('Discussions du forum non créées.');
    return { eleve, parent };
}

/** Identifiant d'un élève de démonstration d'après son matricule. */
export function eleveId(matricule) {
    return tinker(`echo App\\Domaine\\Eleves\\Modeles\\Eleve::where('matricule', '${matricule}')->value('id');`).trim().split('\n').pop();
}

/** Ouvre la fiche du premier élève d'une classe, depuis la liste Élèves. */
export async function ficheDuPremierEleve(page, classe) {
    await ouvrir(page, '/eleves');
    await page.locator('main').getByLabel('Classe').selectOption({ label: classe });
    await attendre(page, 1200);
    await page.locator('main tbody tr').first().locator('a').first().click();
    await page.waitForURL(/\/eleves\/\d+/);
    await attendre(page, 800);
}

/**
 * Capture la première page (ou la page « numero ») d'un PDF produit par l'application, avec la session
 * de « page ». Le PDF est rendu par pdfjs (node_modules/pdfjs-dist), servi sous l'adresse du serveur :
 * rien n'est installé ni modifié dans l'application. « hauteur » coupe l'image (en pixels CSS).
 */
export async function capturerPdf(page, url, chemin, { numero = 1, echelle = 1.4, hauteur = null } = {}) {
    const adresse = url.startsWith('http') ? url : `${ADRESSE}${url}`;
    const reponse = await page.request.get(adresse);
    if (!reponse.ok()) throw new Error(`PDF introuvable (${reponse.status()}) : ${adresse}`);
    const octets = (await reponse.body()).toString('base64');
    const vue = await page.context().newPage();
    await vue.setViewportSize({ width: 1100, height: 1500 });
    await vue.route('**/__pdfjs/**', (route) => {
        const nom = route.request().url().split('/__pdfjs/')[1];
        if (nom === 'vide.html') return route.fulfill({ contentType: 'text/html', body: '<!doctype html><html><body style="margin:0;background:#fff"></body></html>' });
        return route.fulfill({ contentType: 'text/javascript', path: join(RACINE, 'node_modules', 'pdfjs-dist', 'build', nom) });
    });
    await vue.goto(`${ADRESSE}/__pdfjs/vide.html`);
    await vue.evaluate(async ({ octets, numero, echelle }) => {
        const pdfjs = await import('/__pdfjs/pdf.mjs');
        pdfjs.GlobalWorkerOptions.workerSrc = '/__pdfjs/pdf.worker.mjs';
        const donnees = Uint8Array.from(atob(octets), (c) => c.charCodeAt(0));
        const doc = await pdfjs.getDocument({ data: donnees }).promise;
        const feuille = await doc.getPage(numero);
        const vp = feuille.getViewport({ scale: echelle });
        const toile = document.createElement('canvas');
        toile.width = vp.width; toile.height = vp.height;
        toile.style.display = 'block'; toile.style.border = '1px solid #d0d0d0';
        document.body.appendChild(toile);
        await feuille.render({ canvasContext: toile.getContext('2d'), viewport: vp }).promise;
    }, { octets, numero, echelle });
    const toile = vue.locator('canvas');
    const boite = await toile.boundingBox();
    const fichier = join(IMAGES, chemin);
    mkdirSync(dirname(fichier), { recursive: true });
    await vue.setViewportSize({ width: Math.ceil(boite.width) + 2, height: Math.ceil(boite.height) + 2 });
    await ecrireImage(fichier, await vue.screenshot({ clip: { x: 0, y: 0, width: Math.ceil(boite.width) + 2, height: Math.min(Math.ceil(boite.height) + 2, hauteur ?? 100000) } }));
    console.log(`  ${chemin}`);
    await vue.close();
}
