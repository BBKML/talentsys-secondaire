// Captures annotées du guide d'utilisation (docs/guide-utilisateur/images/<partie>/<fiche>-<étape>.png).
//
// PROCÉDURE (tout se refait d'une seule commande) :
//   1. Une fois : préparer la base de démonstration (environ 8 minutes) :
//        npm run guide:base          (= node scripts/guide/preparer-base.mjs)
//      Elle vide puis remplit la base « talensys_secondaire_captures_test » avec
//      « php artisan talensys:demo --eleves=300 » (collège fictif « Les Palmiers »).
//      Le mot de passe des comptes de démonstration est noté dans storage/guide-demo/ (non versionné).
//   2. Captures :
//        node scripts/captures-guide.mjs              (toutes les parties)
//        node scripts/captures-guide.mjs partie-0     (une seule partie)
//      Le script lance lui-même un serveur PHP sur http://127.0.0.1:8123, avec la base de
//      démonstration, un stockage séparé (storage/guide-demo) et l'envoi d'e-mails remplacé par le
//      journal : aucun message ne part. Il l'arrête à la fin.
//   3. PDF : npm run guide:pdf (ou « npm run guide » pour les captures puis les PDF).
//
// GARDE-FOUS : toute base dont le nom ne finit pas par _test est refusée. Les numéros de téléphone,
// mots de passe, clés et codes de double authentification sont masqués sur les images ; la photo
// d'élèves de la page d'accueil publique est floutée. Les cadres rouges, pastilles et bulles sont
// ajoutés dans le navigateur juste avant la capture, puis retirés : l'application n'est pas modifiée.
//
// Variables facultatives : GUIDE_BASE, GUIDE_PORT, GUIDE_CHROME (chemin du navigateur),
// GUIDE_MOT_DE_PASSE, GUIDE_STOCKAGE.

import { chromium } from 'playwright-core';
import { REGLAGES, demarrerServeur, motDePasseDemo, verifierBase } from './guide/outils.mjs';

const PARTIES = ['partie-0', 'partie-1', 'partie-2', 'partie-3', 'partie-4', 'partie-5', 'partie-6', 'partie-7', 'partie-8'];

verifierBase();
if (!REGLAGES.navigateur) throw new Error('Navigateur introuvable : indiquez son chemin dans GUIDE_CHROME.');
const demandees = process.argv.slice(2).filter((a) => !a.startsWith('-'));
const aFaire = demandees.length ? demandees : PARTIES;
for (const partie of aFaire) if (!PARTIES.includes(partie)) throw new Error(`Partie inconnue : ${partie} (connues : ${PARTIES.join(', ')}).`);

const motDePasse = motDePasseDemo();
const serveur = await demarrerServeur();
const navigateur = await chromium.launch({ executablePath: REGLAGES.navigateur, headless: true });
let echec = false;
try {
    for (const partie of aFaire) {
        console.log(`\n${partie}`);
        const module = await import(`./guide/${partie}.mjs`);
        await module.executer(navigateur, motDePasse);
    }
} catch (erreur) {
    echec = true;
    console.error(erreur);
} finally {
    await navigateur.close();
    serveur.arreter();
}
process.exit(echec ? 1 : 0);
