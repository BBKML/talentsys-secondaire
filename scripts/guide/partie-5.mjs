// Partie 5 — La fin de période : captures des fiches 5-01 à 5-08.
// Le conseil de classe se déroule par étapes. Chaque fiche amène d'abord le conseil de la 6e 1
// (1er trimestre) à l'étape voulue par les services de l'application (« amener »), puis montre son
// étape à l'écran. La base de démonstration est restaurée après chaque fiche (voir aides.mjs).

import { artisan, attendre, capturer, ouvrir, tinker } from './outils.mjs';
import { HAUT, allerA, bouton, capturerPdf, confirmation, executerFiches, id, jourOuvre, lien, panneau, sansMessages, session } from './aides.mjs';

const P = 'partie-5';
const PERIODE = 13;
const CLASSE = 29;
// Un conseil ne se convoque pas à une date passée : le jeu garde toujours une date proche à venir.
const JOUR_CONSEIL = jourOuvre(1);

const FICHES = {
    '5-01': preparer, '5-02': appreciationsMatiere, '5-03': appreciationGenerale, '5-04': seance,
    '5-05': valider, '5-06': bulletins, '5-07': publier, '5-08': resultats,
};

export async function executer(navigateur, mdp) {
    await executerFiches(P, FICHES, navigateur, mdp);
}

/**
 * Étapes du conseil, chacune par les services de l'application :
 * 0 fiches du personnel de direction et professeur principal de la 6e 1 ; 1 conseil programmé,
 * convoqué, en préparation ; 2 appréciations générales proposées ; 3 séance ouverte, bilan écrit ;
 * 4 élèves examinés ; 5 séance close (bulletins générés) ; 6 procès-verbal validé ; 7 bulletins publiés.
 */
function etapes(de, a) {
    return `
        use App\\Domaine\\Comptes\\Modeles\\User;
        use App\\Domaine\\Evaluations\\Modeles\\ConseilClasse;
        use App\\Domaine\\Evaluations\\Services as S;
        $de = ${de}; $a = ${a};
        app(App\\Domaine\\Socle\\Services\\EntiteCourante::class)->pour(1, function () use ($de, $a) {
            setPermissionsTeamId(1);
            $u = fn ($id) => User::query()->find($id);
            $cen = $u(3); $dir = $u(2);
            Illuminate\\Support\\Facades\\Auth::setUser($cen);
            $classe = App\\Domaine\\Pedagogie\\Modeles\\Classe::query()->find(${CLASSE});
            $periode = App\\Domaine\\Socle\\Modeles\\Periode::query()->find(${PERIODE});
            $conseil = fn () => ConseilClasse::query()->where('periode_id', ${PERIODE})->where('classe_id', ${CLASSE})->first();
            $eleves = fn () => app(S\\Resultats::class)->classe($classe, $periode, $conseil())['eleves'];
            if ($de <= 0 && $a >= 0) {
                foreach ([[2, 'TOURÉ', 'Bintou', 'F', 'direction'], [3, 'BEUGRÉ', 'Kouadio', 'M', 'direction'], [4, 'GNAGNE', 'Nadège', 'F', 'administratif']] as [$id, $nom, $prenoms, $sexe, $fonction]) {
                    $c = $u($id);
                    if ($c->personnel_id) continue;
                    $p = App\\Domaine\\Pedagogie\\Modeles\\Personnel::query()->create(['matricule' => 'PD0000'.$id, 'nom' => $nom, 'prenoms' => $prenoms, 'sexe' => $sexe,
                        'telephone' => $c->telephone, 'fonction' => $fonction, 'statut_contrat' => 'permanent', 'actif' => true]);
                    $p->entites()->attach(1);
                    $c->forceFill(['personnel_id' => $p->id])->save();
                }
                $classe->update(['professeur_principal_id' => 1]);
                $u(15)->assignRole('professeur_principal');
                app(Spatie\\Permission\\PermissionRegistrar::class)->forgetCachedPermissions();
            }
            $prog = app(S\\ProgrammationConseils::class);
            if ($de <= 1 && $a >= 1) {
                ['conseil' => $c] = $prog->programmer($periode, $classe, ['date' => '${JOUR_CONSEIL}', 'heure' => '15:00', 'lieu' => 'Salle des professeurs'], $cen);
                $prog->composerParDefaut($c, $cen);
                $prog->ajouterMembre($c, ['qualite' => 'secretaire', 'personnel_id' => $u(4)->personnel_id], $cen);
                $prog->convoquer($c->fresh(), $cen);
                $prog->lancerPreparation($c->fresh(), $cen);
            }
            if ($de <= 2 && $a >= 2) {
                $app = app(S\\Appreciations::class);
                // Appréciations par matière : la phrase suggérée, saisie au nom de l'enseignant affecté.
                foreach (App\\Domaine\\Pedagogie\\Modeles\\Affectation::query()->with('matiere')->where('classe_id', ${CLASSE})->get() as $af) {
                    $prof = User::query()->where('personnel_id', $af->personnel_id)->first();
                    if ($prof === null) continue;
                    foreach (app(S\\RelevesNotes::class)->releve($classe, $af->matiere, $periode)['lignes'] as $l) {
                        $s = $app->suggestion('matiere', $l['moyenne']);
                        if ($s !== null) $app->saisir($periode, $classe, $l['inscription'], $af->matiere, $s, $prof);
                    }
                }
                foreach ($eleves() as $l) {
                    $s = $l['appreciation'] === null ? $app->suggestion('conseil', $l['moyenne']) : null;
                    if ($s !== null) app(S\\ConseilsClasse::class)->enregistrer($conseil(), $l['inscription'], 'appreciation', $s, $cen);
                }
            }
            $seances = app(S\\SeancesConseil::class);
            if ($de <= 3 && $a >= 3) {
                foreach ($conseil()->membres()->get() as $m) $seances->pointer($m, true, null, $cen);
                $seances->ouvrir($conseil(), $cen);
                $seances->rediger($conseil(), ['bilan_general' => 'Classe sérieuse dans l’ensemble. Le français et l’anglais progressent ; les mathématiques restent à renforcer.'], $cen);
            }
            if ($de <= 4 && $a >= 4) {
                $seances->retenirPropositions($conseil(), null, $cen);
                foreach ($eleves() as $l) $seances->examiner($conseil(), $l['inscription'], $cen);
            }
            if ($de <= 5 && $a >= 5) {
                $seances->cloturer($conseil(), $cen);
            }
            if ($de <= 6 && $a >= 6) {
                app(S\\ProcesVerbaux::class)->soumettre($conseil(), $cen);
                Illuminate\\Support\\Facades\\Auth::setUser($dir);
                app(S\\ProcesVerbaux::class)->valider($conseil(), $dir);
                Illuminate\\Support\\Facades\\Auth::setUser($cen);
            }
            if ($de <= 7 && $a >= 7) {
                app(S\\ConseilsClasse::class)->publier($conseil(), $cen);
            }
        });
        echo App\\Domaine\\Evaluations\\Modeles\\ConseilClasse::withoutGlobalScopes()->where('periode_id', ${PERIODE})->where('classe_id', ${CLASSE})->value('id');`;
}

/** Amène le conseil de la 6e 1 à l'étape « jusqua » ; rend son identifiant. */
export function amener(jusqua) {
    let sortie = tinker(etapes(0, Math.min(jusqua, 5)));
    if (jusqua >= 5) artisan(['queue:work', '--stop-when-empty', '--memory=2048'], { silencieux: true });
    if (jusqua >= 6) sortie = tinker(etapes(6, jusqua));
    return sortie.trim().split('\n').pop().trim();
}

const ligneClasse = (page) => page.locator('main tbody tr', { hasText: '6e 1' }).first();
const etape = (page, n) => page.locator('nav[aria-label="Étapes de la séance"] li').nth(n - 1).getByRole('button');

async function confirmer(page, nom) {
    await bouton(confirmation(page), nom).click();
    await attendre(page, 1500);
    await sansMessages(page);
}

// 5-01 Préparer le conseil de classe -------------------------------------------------------------------------
async function preparer(navigateur, mdp) {
    amener(0);
    const page = await session(navigateur, 'censeur', mdp);
    const entree = await allerA(page, 'Conseils de classe');
    const main = page.locator('main');
    let ligne = ligneClasse(page);
    await capturer(page, `${P}/5-01-1.png`, { zone: { x: 0, y: 0, width: 1366, height: 768 }, defiler: false, marques: [
        { cible: entree, n: 1 },
        { cible: id(main, 'periode'), n: 2, pastille: 'haut' },
        { cible: bouton(ligne, 'Programmer'), n: 3, pastille: 'gauche' },
    ] });
    await bouton(ligne, 'Programmer').click();
    await attendre(page, 900);
    let p = panneau(page);
    await id(p, 'programme.date').fill(JOUR_CONSEIL);
    await id(p, 'programme.heure').fill('15:00');
    await id(p, 'programme.lieu').fill('Salle des professeurs');
    await capturer(page, `${P}/5-01-2.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: id(p, 'programme.date'), n: 4, pastille: 'haut' },
        { cible: id(p, 'programme.heure'), n: 5, pastille: 'haut' },
        { cible: id(p, 'programme.lieu'), n: 6, pastille: 'haut' },
        { cible: p.locator('#champ-programme-ordre'), n: 7, pastille: 'haut' },
        { cible: bouton(p, 'Enregistrer'), n: 8, pastille: 'haut' },
    ] });
    await bouton(p, 'Enregistrer').click();
    await attendre(page, 1500);
    await sansMessages(page);

    // Membres : la composition habituelle est déjà proposée ; on ajoute le secrétaire de séance.
    if (await panneau(page).isVisible().catch(() => false)) {
        await page.keyboard.press('Escape');
        await attendre(page, 600);
    }
    ligne = ligneClasse(page);
    await ligne.getByRole('button', { name: /^Membres/ }).click();
    await attendre(page, 900);
    p = panneau(page);
    await id(p, 'membre.qualite').selectOption('secretaire');
    await attendre(page, 900);
    const option = await id(p, 'membre.personne').locator('option', { hasText: 'GNAGNE' }).first().getAttribute('value');
    await id(p, 'membre.personne').selectOption(option);
    await bouton(p, 'Ajouter').click();
    await attendre(page, 1500);
    await sansMessages(page);
    p = panneau(page);
    await bouton(p, 'Ajouter').evaluate((el) => el.scrollIntoView({ block: 'center' }));
    await attendre(page, 300);
    await capturer(page, `${P}/5-01-3.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: id(p, 'membre.qualite'), n: 9, pastille: 'haut' },
        { cible: bouton(p, 'Ajouter'), n: 10, pastille: 'haut' },
        { cible: bouton(p, 'Convoquer les membres'), n: 11, pastille: 'haut' },
    ] });
    await bouton(p, 'Convoquer les membres').click();
    await attendre(page, 1500);
    await sansMessages(page);
    p = panneau(page);
    if (!(await bouton(p, 'Lancer la préparation').isVisible().catch(() => false))) {
        await ligneClasse(page).getByRole('button', { name: /^Membres/ }).click();
        await attendre(page, 900);
        p = panneau(page);
    }
    await capturer(page, `${P}/5-01-4.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: bouton(p, 'Lancer la préparation'), n: 12, pastille: 'haut' },
    ] });
    await bouton(p, 'Lancer la préparation').click();
    await attendre(page, 1500);
    await sansMessages(page);
    if (await panneau(page).isVisible().catch(() => false)) {
        await page.keyboard.press('Escape');
        await attendre(page, 600);
    }

    // Préparation : statistiques de la classe.
    await lien(ligneClasse(page), 'Préparation').click();
    await page.waitForURL(/\/preparation$/);
    await attendre(page, 1500);
    await capturer(page, `${P}/5-01-5.png`, { zone: { x: 0, y: 0, width: 1366, height: 768 }, defiler: false, marques: [
        { cible: page.locator('nav[aria-label="Préparation"]').getByRole('button', { name: /^Contributions/ }), n: 13, pastille: 'haut' },
        { cible: lien(main, 'Grille du conseil'), n: 14, pastille: 'gauche' },
    ] });

    // Résultat : contrôles avant la validation, sur la grille du conseil.
    await lien(main, 'Grille du conseil').click();
    await page.waitForURL(/\/conseils\/\d+\/\d+$/);
    await attendre(page, 1500);
    await capturer(page, `${P}/5-01-resultat.png`, { zone: HAUT(704), defiler: false });
    await page.context().close();
}

// 5-02 Appréciations par matière et observations de l'enseignant ---------------------------------------------
async function appreciationsMatiere(navigateur, mdp) {
    amener(1);
    const page = await session(navigateur, 'enseignant', mdp);
    await allerA(page, 'Notes');
    const main = page.locator('main');
    const appreciations = lien(main, 'Appréciations');
    await capturer(page, `${P}/5-02-1.png`, { zone: { x: 0, y: 0, width: 1366, height: 600 }, defiler: false, marques: [
        { cible: page.locator('aside nav').getByRole('link', { name: 'Notes', exact: true }).first(), n: 1 },
        { cible: id(main, 'cours'), n: 2, pastille: 'haut' },
        { cible: appreciations, n: 3, pastille: 'haut' },
    ] });
    await appreciations.click();
    await page.waitForURL(/appreciations/);
    await attendre(page, 1200);
    await bouton(main, 'Proposer les appréciations manquantes').click();
    await attendre(page, 2000);
    await sansMessages(page);
    await capturer(page, `${P}/5-02-2.png`, { zone: HAUT(704), defiler: false, marques: [
        { cible: bouton(main, 'Proposer les appréciations manquantes'), n: 4, pastille: 'gauche' },
        { cible: main.locator('tbody input').first(), n: 5, pastille: 'gauche' },
    ] });
    await page.context().close();

    // Mes conseils, sur téléphone : observation sur la classe et signalement d'un élève.
    const tel = await session(navigateur, 'enseignant', mdp, '/mes-conseils', 'telephone');
    const t = tel.locator('main');
    await t.locator('textarea').first().fill('Classe attentive. Les rédactions progressent ; la lecture à voix haute reste timide.');
    await capturer(tel, `${P}/5-02-3.png`, { defiler: false, marques: [
        { cible: t.locator('textarea').first(), n: 6, pastille: 'haut' },
        { cible: t.getByRole('button', { name: 'Enregistrer l’observation' }), n: 7, pastille: 'haut' },
    ] });
    await t.getByRole('button', { name: 'Enregistrer l’observation' }).click();
    await attendre(tel, 1500);
    await sansMessages(tel);
    await t.getByRole('button', { name: 'Signaler', exact: true }).first().click();
    await attendre(tel, 900);
    const p = panneau(tel);
    await id(p, 'signalement.rubrique').selectOption('progres');
    await p.locator('#champ-signalement-texte').fill('Beaucoup de progrès à l’écrit depuis la rentrée : à encourager.');
    await capturer(tel, `${P}/5-02-resultat.png`, { defiler: false, marques: [
        { cible: id(p, 'signalement.rubrique'), n: 8, pastille: 'haut' },
        { cible: p.locator('#champ-signalement-texte'), n: 9, pastille: 'haut' },
    ] });
    // Sur téléphone, la barre du bas couvre le pied du panneau (D-23) : clic direct sur le bouton.
    await bouton(p, 'Enregistrer').evaluate((el) => el.click());
    await attendre(tel, 1200);
    await sansMessages(tel);
    await tel.context().close();
}

// 5-03 Appréciation générale du professeur principal ---------------------------------------------------------
async function appreciationGenerale(navigateur, mdp) {
    amener(1);
    const page = await session(navigateur, 'enseignant', mdp);
    const entree = await allerA(page, 'Ma classe');
    const main = page.locator('main');
    const champ = main.locator('tbody input').first();
    await champ.fill('Bon trimestre. Élève appliquée et régulière : continuez ainsi au 2e trimestre.');
    await champ.press('Tab');
    await champ.evaluate(() => document.activeElement.blur());
    await attendre(page, 1500);
    await sansMessages(page);
    await capturer(page, `${P}/5-03-1.png`, { zone: { x: 0, y: 0, width: 1366, height: 768 }, defiler: false, marques: [
        { cible: entree, n: 1 },
        { cible: id(main, 'periode'), n: 2, pastille: 'haut' },
        { cible: champ, n: 3, pastille: 'haut' },
        { cible: main.locator('[data-compteur-max]').first(), n: 4, pastille: 'droite', cadre: false },
    ] });
    await page.context().close();
}

// 5-04 Tenir la séance du conseil ----------------------------------------------------------------------------
async function seance(navigateur, mdp) {
    const conseil = amener(2);
    const page = await session(navigateur, 'censeur', mdp, `/conseils/${conseil}/seance`);
    const main = page.locator('main');
    const presents = main.getByRole('button', { name: 'Présent', exact: true });
    const nombre = await presents.count();
    for (let i = 0; i < nombre; i++) {
        await presents.nth(i).click();
        await attendre(page, 500);
    }
    await sansMessages(page);
    await page.evaluate(() => window.scrollTo(0, 0));
    await attendre(page, 300);
    await capturer(page, `${P}/5-04-1.png`, { zone: HAUT(704), defiler: false, marques: [
        { cible: etape(page, 1), n: 1, pastille: 'haut' },
        { cible: presents.first(), n: 2, pastille: 'gauche' },
        { cible: bouton(main, 'Ouvrir la séance'), n: 3, pastille: 'haut' },
    ] });
    await bouton(main, 'Ouvrir la séance').click();
    await attendre(page, 600);
    await confirmer(page, 'Ouvrir la séance');
    await main.getByLabel('Analyse des résultats').fill('Classe sérieuse dans l’ensemble. Le français et l’anglais progressent ; les mathématiques restent à renforcer.');
    await page.evaluate(() => window.scrollTo(0, 0));
    await attendre(page, 300);
    await capturer(page, `${P}/5-04-2.png`, { zone: HAUT(704), defiler: false, marques: [
        { cible: etape(page, 2), n: 4, pastille: 'haut' },
    ] });
    await main.getByLabel('Analyse des résultats').scrollIntoViewIfNeeded();
    await attendre(page, 300);
    await capturer(page, `${P}/5-04-2b.png`, { defiler: false, marques: [
        { cible: main.getByLabel('Analyse des résultats'), n: 5, pastille: 'haut' },
    ] });
    await bouton(main, 'Enregistrer').click();
    await attendre(page, 1200);
    await sansMessages(page);

    await etape(page, 3).click();
    await attendre(page, 1500);
    await bouton(main, 'Retenir toutes les propositions').click();
    await attendre(page, 600);
    await confirmer(page, 'Retenir pour la classe');
    await capturer(page, `${P}/5-04-3.png`, { zone: HAUT(704), defiler: false, marques: [
        { cible: etape(page, 3), n: 6, pastille: 'haut' },
        { cible: bouton(main, 'Retenir toutes les propositions'), n: 7, pastille: 'gauche' },
        { cible: main.locator('tbody tr').first().getByRole('button').first(), n: 8, pastille: 'droite' },
    ] });
    await main.locator('tbody tr').first().getByRole('button').first().click();
    await attendre(page, 1200);
    const p = panneau(page);
    await capturer(page, `${P}/5-04-4.png`, { zone: p, marge: 0, defiler: false, marques: [
        { cible: id(p, 'decision-distinction'), n: 9, pastille: 'haut' },
        { cible: id(p, 'decision-travail'), n: 10, pastille: 'haut' },
        { cible: bouton(p, 'Examiné · élève suivant'), n: 11, pastille: 'haut' },
    ] });
    // Jusqu'à la fermeture du panneau, après le dernier élève : jamais un clic de plus (D-31). Un clic perdu
    // sur un poste chargé est refait ; deux élèves de suite peuvent porter le même nom.
    const nbEleves = await main.locator('tbody tr').count();
    const contenu = () => page.evaluate(() => [...document.querySelectorAll('[role=dialog]')].find((d) => d.offsetParent !== null || d.getClientRects().length)?.innerText ?? '');
    for (let clic = 0; clic < nbEleves * 2; clic += 1) {
        const avant = await contenu();
        if (avant === '') break;
        await bouton(panneau(page), 'Examiné · élève suivant').click();
        for (let essai = 0; essai < 60 && await contenu() === avant; essai += 1) await page.waitForTimeout(150);
        await attendre(page, 150);
    }
    await attendre(page, 800);
    await sansMessages(page);
    await page.evaluate(() => window.scrollTo(0, 0));
    await attendre(page, 300);
    await capturer(page, `${P}/5-04-resultat.png`, { zone: HAUT(704), defiler: false });
    await etape(page, 4).click();
    await attendre(page, 1200);
    await main.locator('#texte-bilan_pedagogique').fill('Programme du trimestre achevé dans toutes les matières. Travail régulier de la majorité des élèves.');
    await page.evaluate(() => window.scrollTo(0, 0));
    await attendre(page, 300);
    await capturer(page, `${P}/5-04-5.png`, { zone: HAUT(704), defiler: false, marques: [
        { cible: etape(page, 4), n: 12, pastille: 'haut' },
        { cible: main.locator('#texte-bilan_pedagogique'), n: 13, pastille: 'haut' },
    ] });
    await page.context().close();
}

// 5-05 Clore la séance et valider le procès-verbal -----------------------------------------------------------
async function valider(navigateur, mdp) {
    const conseil = amener(4);
    const page = await session(navigateur, 'censeur', mdp, `/conseils/${conseil}/seance`);
    const main = page.locator('main');
    await etape(page, 5).click();
    await attendre(page, 1500);
    await capturer(page, `${P}/5-05-1.png`, { zone: HAUT(704), defiler: false, marques: [
        { cible: etape(page, 5), n: 1, pastille: 'haut' },
        { cible: bouton(main, 'Clore la séance'), n: 2, pastille: 'haut' },
    ] });
    await bouton(main, 'Clore la séance').click();
    await attendre(page, 600);
    await capturer(page, `${P}/5-05-2.png`, { zone: confirmation(page), marge: 0, defiler: false });
    await confirmer(page, 'Clore la séance');
    artisan(['queue:work', '--stop-when-empty', '--memory=2048'], { silencieux: true });
    await ouvrir(page, `/conseils/${conseil}/seance`);
    await etape(page, 5).click().catch(() => {});
    await attendre(page, 1200);
    const soumettre = bouton(main, 'Soumettre au président');
    await soumettre.scrollIntoViewIfNeeded();
    await capturer(page, `${P}/5-05-3.png`, { defiler: false, marques: [
        { cible: soumettre, n: 4, pastille: 'haut' },
    ] });
    await soumettre.click();
    await attendre(page, 600);
    await confirmer(page, 'Soumettre');
    await page.context().close();

    // Le président (chef d'établissement) relit et valide le procès-verbal.
    const dir = await session(navigateur, 'directeur', mdp, `/conseils/${conseil}/seance`);
    const d = dir.locator('main');
    await etape(dir, 5).click().catch(() => {});
    await attendre(dir, 1200);
    const valider = bouton(d, 'Valider le procès-verbal');
    await valider.scrollIntoViewIfNeeded();
    await capturer(dir, `${P}/5-05-4.png`, { defiler: false, marques: [
        { cible: lien(d, 'Procès-verbal (PDF)'), n: 5, pastille: 'haut' },
        { cible: valider, n: 6, pastille: 'haut' },
    ] });
    await valider.click();
    await attendre(dir, 600);
    await confirmer(dir, 'Valider');
    await valider.waitFor({ state: 'hidden', timeout: 60000 });
    await attendre(dir, 600);
    await sansMessages(dir);
    const titre = d.getByRole('heading', { name: 'Rédaction du procès-verbal' });
    await titre.scrollIntoViewIfNeeded();
    await capturer(dir, `${P}/5-05-resultat.png`, { defiler: false });
    await dir.context().close();
}

// 5-06 Produire et imprimer les bulletins --------------------------------------------------------------------
async function bulletins(navigateur, mdp) {
    amener(6);
    const page = await session(navigateur, 'censeur', mdp, `/conseils/${PERIODE}/${CLASSE}`);
    const main = page.locator('main');
    const premier = main.locator('tbody tr').first().getByRole('link', { name: 'Bulletin', exact: true });
    await capturer(page, `${P}/5-06-1.png`, { zone: HAUT(704), defiler: false, marques: [
        { cible: lien(main, 'Procès-verbal (PDF)'), n: 3, pastille: 'haut' },
        { cible: lien(main, 'Bulletins de la classe'), n: 4, pastille: 'haut' },
        { cible: premier, n: 5, pastille: 'gauche' },
    ] });
    await capturerPdf(page, await premier.getAttribute('href'), `${P}/5-06-resultat.png`, { hauteur: 1100 });
    await page.context().close();

    // Le secrétariat imprime le bulletin d'un élève depuis sa fiche (Documents).
    const sec = await session(navigateur, 'secretaire', mdp, '/eleves');
    const s = sec.locator('main');
    await s.getByLabel('Classe').selectOption({ label: '6e 1' });
    await attendre(sec, 1200);
    await s.locator('tbody tr').first().locator('a').first().click();
    await sec.waitForURL(/\/eleves\/\d+/);
    await attendre(sec, 900);
    await s.getByRole('button', { name: 'Documents', exact: true }).click();
    await attendre(sec, 1200);
    const titre = s.getByRole('heading', { name: 'Bulletins', exact: true });
    await titre.scrollIntoViewIfNeeded();
    const ligne = titre.locator('xpath=ancestor::*[.//tbody][1]').locator('tbody tr').first();
    await capturer(sec, `${P}/5-06-2.png`, { defiler: false, marques: [
        { cible: s.getByRole('button', { name: 'Documents', exact: true }), n: 6, pastille: 'haut' },
        { cible: ligne.getByRole('link', { name: 'Ouvrir' }), n: 7, pastille: 'gauche' },
    ] });
    await sec.context().close();
}

// 5-07 Publier les bulletins ---------------------------------------------------------------------------------
async function publier(navigateur, mdp) {
    amener(6);
    const page = await session(navigateur, 'censeur', mdp, `/conseils/${PERIODE}/${CLASSE}`);
    const main = page.locator('main');
    await capturer(page, `${P}/5-07-1.png`, { zone: HAUT(500), defiler: false, marques: [
        { cible: bouton(main, 'Publier'), n: 2, pastille: 'haut' },
    ] });
    await bouton(main, 'Publier').click();
    await attendre(page, 600);
    await capturer(page, `${P}/5-07-2.png`, { zone: confirmation(page), marge: 0, defiler: false });
    await confirmer(page, 'Publier');
    await capturer(page, `${P}/5-07-resultat.png`, { zone: HAUT(500), defiler: false });
    await page.context().close();
}

// 5-08 Résultats de la période -------------------------------------------------------------------------------
async function resultats(navigateur, mdp) {
    amener(7);
    const page = await session(navigateur, 'directeur', mdp);
    const entree = await allerA(page, 'Résultats');
    const main = page.locator('main');
    await capturer(page, `${P}/5-08-1.png`, { zone: { x: 0, y: 0, width: 1366, height: 768 }, defiler: false, marques: [
        { cible: entree, n: 1 },
        { cible: id(main, 'periode'), n: 2, pastille: 'haut' },
        { cible: id(main, 'niveau'), n: 3, pastille: 'haut' },
        { cible: lien(main, 'Tableau d’honneur'), n: 4, pastille: 'haut' },
        { cible: lien(main, 'Palmarès'), n: 5, pastille: 'haut' },
    ] });
    await capturerPdf(page, await lien(main, 'Tableau d’honneur').getAttribute('href'), `${P}/5-08-resultat.png`, { hauteur: 900 });
    await page.context().close();
}

