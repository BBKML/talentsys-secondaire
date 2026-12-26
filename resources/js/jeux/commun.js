// Jeux éducatifs du portail élève (demande du 25/12/2026) : outils communs à tous les jeux.

export const CLASSES = {
    principal: 'inline-flex min-h-11 items-center justify-center gap-2 rounded-champ border border-encre-600 bg-encre-600 px-5 font-semibold text-white shadow-pose hover:bg-encre-700',
    secondaire: 'inline-flex min-h-11 items-center justify-center gap-2 rounded-champ border border-trait-fort bg-white px-4 font-semibold text-texte shadow-pose hover:bg-survol',
}

export const el = (tag, classes = '', texte = null) => {
    const noeud = document.createElement(tag)
    if (classes) noeud.className = classes
    if (texte !== null) noeud.textContent = texte
    return noeud
}

export const bouton = (texte, variante = 'principal') => {
    const b = el('button', CLASSES[variante], texte)
    b.type = 'button'
    return b
}

export const hasard = (min, max) => min + Math.floor(Math.random() * (max - min + 1))
export const choix = (liste) => liste[Math.floor(Math.random() * liste.length)]
export const melanger = (liste) => {
    const copie = [...liste]
    for (let i = copie.length - 1; i > 0; i--) {
        const j = Math.floor(Math.random() * (i + 1));
        [copie[i], copie[j]] = [copie[j], copie[i]]
    }
    return copie
}
export const pluriel = (n, [un, plusieurs]) => `${n} ${n > 1 ? plusieurs : un}`
export const secondesDepuis = (debut) => Math.max(0, Math.round((Date.now() - debut) / 1000))

// Demande au serveur, en JSON, avec le jeton de la session.
export async function demander(adresse, jeton, donnees = null) {
    const reponse = await fetch(adresse, {
        method: donnees === null ? 'GET' : 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': jeton, 'X-Requested-With': 'XMLHttpRequest' },
        body: donnees === null ? undefined : JSON.stringify(donnees),
    })
    const contenu = await reponse.json().catch(() => ({}))
    return { ok: reponse.ok, statut: reponse.status, contenu }
}

// Partie terminée : le serveur répond par le record et le texte des records de cette partie.
export async function envoyer(config, score, duree, resultat = null) {
    const echec = 'Le résultat n’a pas pu être gardé : vérifiez la connexion, puis rejouez.'
    try {
        const { ok, contenu } = await demander(config.enregistrer, config.jeton, { variante: config.variante, score, duree, ...(resultat ? { resultat } : {}) })
        if (!ok) return { erreur: contenu.message || echec }
        const records = document.querySelector('[data-records]')
        if (records && contenu.records) records.textContent = contenu.records
        return contenu
    } catch {
        return { erreur: echec }
    }
}

// Fin de partie : le résultat, ce que dit le serveur (record ou non) et « Rejouer ».
export function ecranFin(racine, { titre, detail, config, score, duree, resultat = null, rejouer, avant = null }) {
    racine.replaceChildren()
    if (avant) racine.append(avant)
    const bloc = el('div', 'flex w-full max-w-md flex-col items-center gap-3 text-center')
    const enTete = el('p', 'text-titre leading-8 font-semibold', titre)
    enTete.tabIndex = -1
    bloc.append(enTete)
    if (detail) bloc.append(el('p', 'text-courant text-texte-2', detail))
    const message = el('p', 'text-courant text-texte-2', 'Enregistrement du résultat…')
    message.setAttribute('role', 'status')
    bloc.append(message)
    const encore = bouton('Rejouer')
    encore.addEventListener('click', rejouer)
    bloc.append(encore)
    racine.append(bloc)
    // Pas sur « Rejouer » : une touche Entrée de la fin de partie relancerait aussitôt.
    enTete.focus({ preventScroll: true })
    envoyer(config, score, duree, resultat).then((reponse) => {
        if (reponse.erreur) {
            message.textContent = reponse.erreur
            message.className = 'text-courant font-semibold text-erreur'
        } else {
            message.textContent = reponse.message
            message.className = reponse.record ? 'text-courant font-semibold text-succes' : 'text-courant text-texte-2'
        }
    })
}

// Ligne d'état d'un jeu de plateau, lue par les lecteurs d'écran.
export function ligneStatut() {
    const statut = el('p', 'min-h-6 text-center text-courant font-semibold')
    statut.setAttribute('role', 'status')
    return statut
}

/*
 * Partie contre l'ordinateur, pour les jeux de plateau (awalé, dames, échecs). Le module du jeu fournit :
 * - moteur : initial(), trait(etat), jouer(etat, coup), fin(etat) → null | { gagnant: 0, 1 ou null (nul) },
 *   ordinateur(etat, force) ;
 * - vue({ moi, noms }) → { element, dessiner(etat, actif), surCoup } ;
 * - bilan(etat, final, moi) → { score, detail } ; annonce(avant, apres, coup, parMoi, noms) → texte ou null.
 * D'une partie à l'autre, l'élève et l'ordinateur commencent chacun leur tour.
 */
export function contreOrdinateur(racine, config, jeu) {
    let ordinateurCommence = false

    const partie = () => {
        racine.replaceChildren()
        const moi = ordinateurCommence ? 1 : 0
        const noms = { moi: 'Vous', adversaire: 'L’ordinateur', adversaireCourt: 'l’ordinateur' }
        let etat = jeu.moteur.initial()
        const debut = Date.now()
        const vue = jeu.vue({ moi, noms, unite: config.unite })
        const statut = ligneStatut()
        const zone = el('div', 'flex w-full flex-col items-center gap-3')
        zone.append(vue.element, statut)
        racine.append(zone)

        const terminer = (final) => {
            vue.dessiner(final.etat ?? etat, false)
            ordinateurCommence = !ordinateurCommence
            const resultat = final.gagnant === null ? 'nul' : final.gagnant === moi ? 'victoire' : 'defaite'
            const bilan = jeu.bilan(etat, final, moi)
            ecranFin(racine, {
                titre: resultat === 'victoire' ? 'Vous avez gagné !' : resultat === 'nul' ? 'Match nul' : 'L’ordinateur a gagné',
                detail: bilan.detail,
                config,
                score: bilan.score,
                resultat,
                duree: Math.max(20, secondesDepuis(debut)),
                rejouer: partie,
                avant: zone,
            })
        }

        const tour = (annonce = null) => {
            const final = jeu.moteur.fin(etat)
            if (final) return terminer(final)
            if (jeu.moteur.trait(etat) === moi) {
                statut.textContent = annonce ?? 'À vous de jouer.'
                vue.dessiner(etat, true)
                return
            }
            statut.textContent = `${annonce ? `${annonce} ` : ''}L’ordinateur réfléchit…`
            vue.dessiner(etat, false)
            setTimeout(() => {
                const avant = etat
                const coup = jeu.moteur.ordinateur(etat, config.variante)
                etat = jeu.moteur.jouer(etat, coup)
                tour(`${jeu.annonce(avant, etat, coup, false, noms) ?? 'L’ordinateur a joué.'} À vous.`)
            }, 450)
        }

        vue.surCoup = (coup) => {
            if (jeu.moteur.trait(etat) !== moi || jeu.moteur.fin(etat)) return
            const avant = etat
            etat = jeu.moteur.jouer(etat, coup)
            tour(jeu.annonce(avant, etat, coup, true, noms))
        }

        tour(moi === 0 ? 'Vous commencez.' : null)
    }

    partie()
}
