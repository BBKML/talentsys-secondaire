// Awalé (jeux éducatifs, 25/12/2026), contre l'ordinateur ou contre un camarade de classe.
// Trous 0 à 5 : le premier joueur ; 6 à 11 : le second. On sème dans l'ordre des trous (sens inverse des
// aiguilles d'une montre) : chacun voit ses trous en bas, semés vers la droite puis en haut.
import { bouton, contreOrdinateur, el, melanger, pluriel } from './commun.js'

const CAMPS = [[0, 1, 2, 3, 4, 5], [6, 7, 8, 9, 10, 11]]
const SANS_PRISE_MAX = 100

const chezAdversaire = (trou, joueur) => (joueur === 0 ? trou >= 6 : trou < 6)

function initial() {
    return { plateau: Array(12).fill(4), reserves: [0, 0], joueur: 0, sansPrise: 0, dernier: null, pris: 0, prisDans: [] }
}

function jouer(etat, trou) {
    const plateau = [...etat.plateau]
    let graines = plateau[trou]
    plateau[trou] = 0
    let i = trou
    while (graines > 0) {
        i = (i + 1) % 12
        if (i === trou) continue // un trou de 12 graines ou plus ne se remplit pas lui-même
        plateau[i]++
        graines--
    }
    const apresPrise = [...plateau]
    let pris = 0
    const prisDans = []
    let j = i
    while (chezAdversaire(j, etat.joueur) && (apresPrise[j] === 2 || apresPrise[j] === 3)) {
        pris += apresPrise[j]
        apresPrise[j] = 0
        prisDans.push(j)
        j = (j + 11) % 12
    }
    // Une prise qui viderait tout le camp adverse est annulée : on sème sans rien prendre.
    const vide = CAMPS[1 - etat.joueur].every((t) => apresPrise[t] === 0)
    const garde = pris > 0 && !vide
    const reserves = [...etat.reserves]
    if (garde) reserves[etat.joueur] += pris
    return {
        plateau: garde ? apresPrise : plateau,
        reserves,
        joueur: 1 - etat.joueur,
        sansPrise: garde ? 0 : etat.sansPrise + 1,
        dernier: trou,
        pris: garde ? pris : 0,
        prisDans: garde ? prisDans : [],
    }
}

function coupsPermis(etat) {
    const miens = CAMPS[etat.joueur].filter((t) => etat.plateau[t] > 0)
    const adversaireVide = CAMPS[1 - etat.joueur].every((t) => etat.plateau[t] === 0)
    if (!adversaireVide) return miens
    // Il faut donner de quoi jouer à l'adversaire.
    return miens.filter((t) => CAMPS[1 - etat.joueur].some((u) => jouer(etat, t).plateau[u] > 0))
}

// Partie finie ? Alors l'état final (chacun prend les graines de son côté quand plus rien ne se joue).
function etatFinal(etat) {
    if (etat.reserves[0] > 24 || etat.reserves[1] > 24 || (etat.reserves[0] === 24 && etat.reserves[1] === 24)) return etat
    if (coupsPermis(etat).length === 0 || etat.sansPrise >= SANS_PRISE_MAX) {
        const reserves = [0, 1].map((joueur) => etat.reserves[joueur] + CAMPS[joueur].reduce((s, t) => s + etat.plateau[t], 0))
        return { ...etat, plateau: Array(12).fill(0), reserves, rendues: true }
    }
    return null
}

function fin(etat) {
    const final = etatFinal(etat)
    if (!final) return null
    const [a, b] = final.reserves
    return { etat: final, gagnant: a > b ? 0 : b > a ? 1 : null }
}

// Valeur d'une position pour le joueur « pour » (minimax, élagage alpha-bêta).
function valeur(etat, profondeur, alpha, beta, pour) {
    const final = etatFinal(etat)
    if (final) {
        const ecart = final.reserves[pour] - final.reserves[1 - pour]
        return ecart > 0 ? 1000 + ecart : ecart < 0 ? -1000 + ecart : 0
    }
    if (profondeur === 0) return etat.reserves[pour] - etat.reserves[1 - pour]
    const maximise = etat.joueur === pour
    let meilleur = maximise ? -Infinity : Infinity
    for (const coup of coupsPermis(etat)) {
        const v = valeur(jouer(etat, coup), profondeur - 1, alpha, beta, pour)
        if (maximise) {
            meilleur = Math.max(meilleur, v)
            alpha = Math.max(alpha, v)
        } else {
            meilleur = Math.min(meilleur, v)
            beta = Math.min(beta, v)
        }
        if (alpha >= beta) break
    }
    return meilleur
}

const PROFONDEURS = { facile: 1, moyen: 3, fort: 6 }

function ordinateur(etat, force) {
    const coups = melanger(coupsPermis(etat))
    // Débutant : un coup sur deux au hasard.
    if (force === 'facile' && Math.random() < 0.5) return coups[0]
    const profondeur = PROFONDEURS[force] ?? 3
    let meilleur = coups[0]
    let meilleure = -Infinity
    for (const coup of coups) {
        const v = valeur(jouer(etat, coup), profondeur - 1, meilleure, Infinity, etat.joueur)
        if (v > meilleure) {
            meilleure = v
            meilleur = coup
        }
    }
    return meilleur
}

export const moteur = {
    initial,
    trait: (etat) => etat.joueur,
    coupsPermis,
    jouer,
    fin,
    ordinateur,
    coder: (trou) => String(trou),
    decoder: (etat, texte) => (/^\d{1,2}$/.test(texte) && coupsPermis(etat).includes(Number(texte)) ? Number(texte) : null),
}

// Plateau : les trous du joueur en bas, ceux de l'adversaire en haut, réserves au-dessus et en dessous.
export function vue({ moi, noms }) {
    const element = el('div', 'flex w-full flex-col items-center gap-3')
    const reserveAdversaire = el('p', 'text-courant font-semibold tabular-nums')
    const reserveMoi = el('p', 'text-courant font-semibold tabular-nums')
    const plateau = el('div', 'grid w-full max-w-lg grid-cols-6 gap-1.5 rounded-fenetre bg-ocre-600 p-2 sm:gap-2.5 sm:p-3')
    const haut = moi === 0 ? [11, 10, 9, 8, 7, 6] : [5, 4, 3, 2, 1, 0]
    const bas = CAMPS[moi]
    const trous = []
    const objet = { element, surCoup: null }
    for (const t of [...haut, ...bas]) {
        const b = bouton('')
        b.addEventListener('click', () => objet.surCoup?.(t))
        trous[t] = b
        plateau.append(b)
    }
    element.append(reserveAdversaire, plateau, reserveMoi)

    objet.dessiner = (etat, actif) => {
        const permis = actif ? coupsPermis(etat) : []
        for (let t = 0; t < 12; t++) {
            const b = trous[t]
            const graines = etat.plateau[t]
            const jouable = permis.includes(t)
            const marque = t === etat.dernier ? ' ring-2 ring-white' : etat.prisDans.includes(t) ? ' ring-2 ring-ocre-100' : ''
            b.className = `flex aspect-square flex-col items-center justify-center gap-0.5 rounded-full border-2 text-intertitre font-bold text-white tabular-nums ${jouable ? 'border-ocre-100 bg-ocre-700 hover:bg-ocre-500' : 'border-transparent bg-ocre-700 cursor-default'}${marque}`
            b.disabled = !jouable
            b.replaceChildren(el('span', '', String(graines)))
            if (graines > 0 && graines <= 8) {
                const points = el('span', 'flex max-w-8 flex-wrap justify-center gap-0.5')
                for (let g = 0; g < graines; g++) points.append(el('span', 'size-1.5 rounded-full bg-ocre-50'))
                b.append(points)
            }
            const rang = bas.includes(t) ? bas.indexOf(t) + 1 : haut.indexOf(t) + 1
            b.setAttribute('aria-label', `${bas.includes(t) ? `Votre trou ${rang}` : `Trou ${rang} de ${noms.adversaireCourt}`} : ${pluriel(graines, ['graine', 'graines'])}`)
        }
        reserveAdversaire.textContent = `${noms.adversaire} : ${pluriel(etat.reserves[1 - moi], ['graine', 'graines'])}`
        reserveMoi.textContent = `${noms.moi} : ${pluriel(etat.reserves[moi], ['graine', 'graines'])}`
    }
    return objet
}

export function bilan(etat, final, moi) {
    const [mien, sien] = [final.etat.reserves[moi], final.etat.reserves[1 - moi]]
    return {
        score: mien,
        detail: `${final.etat.rendues ? 'Plus rien ne se jouait : chacun a pris les graines de son côté. ' : ''}Vous : ${pluriel(mien, ['graine', 'graines'])} · adversaire : ${pluriel(sien, ['graine', 'graines'])}.`,
    }
}

export function annonce(avant, apres, coup, parMoi, noms) {
    if (apres.pris === 0) return null
    return parMoi ? `Vous prenez ${pluriel(apres.pris, ['graine', 'graines'])} !` : `${noms.adversaire} prend ${pluriel(apres.pris, ['graine', 'graines'])}.`
}

export default function awale(racine, config) {
    contreOrdinateur(racine, config, { moteur, vue, bilan, annonce })
}
