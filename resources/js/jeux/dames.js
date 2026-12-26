// Dames (jeux éducatifs, 25/12/2026) : règles internationales sur 100 cases, contre l'ordinateur ou un
// camarade. Prise obligatoire et majoritaire (la rafle qui prend le plus de pièces), le pion prend aussi
// en arrière, la dame se déplace et prend à distance, les pièces prises restent sur le plateau jusqu'à la
// fin de la rafle (on ne saute pas deux fois la même), un pion n'est promu que s'il finit son coup sur la
// dernière rangée. 25 coups chacun sans prise ni pion avancé : match nul.
// Cases : r * 10 + c ; les cases jouables sont les foncées ((r + c) impair). Pièces : 1 pion et 2 dame du
// premier joueur (blancs, en bas au départ), -1 et -2 du second (noirs, en haut).
import { bouton, contreOrdinateur, el, melanger, pluriel } from './commun.js'

const DIRECTIONS = [[-1, -1], [-1, 1], [1, -1], [1, 1]]
const SANS_PRISE_MAX = 50
const dans = (r, c) => r >= 0 && r < 10 && c >= 0 && c < 10
const aLui = (piece, joueur) => (joueur === 0 ? piece > 0 : piece < 0)
export const numero = (index) => Math.floor(index / 10) * 5 + Math.floor((index % 10) / 2) + 1

function initial() {
    const plateau = Array(100).fill(0)
    for (let i = 0; i < 100; i++) {
        const [r, c] = [Math.floor(i / 10), i % 10]
        if ((r + c) % 2 === 1) plateau[i] = r <= 3 ? -1 : r >= 6 ? 1 : 0
    }
    return { plateau, joueur: 0, sansPrise: 0, dernier: null }
}

// Rafles possibles depuis une case : chaque chemin [départ, arrêts…] et les pièces prises.
function rafles(plateau, depart, joueur) {
    const dame = Math.abs(plateau[depart]) === 2
    const vide = (i) => plateau[i] === 0 || i === depart
    const adverse = (i) => plateau[i] !== 0 && i !== depart && !aLui(plateau[i], joueur)
    const resultats = []
    const explorer = (pos, chemin, pris) => {
        let prolonge = false
        const [r0, c0] = [Math.floor(pos / 10), pos % 10]
        for (const [dr, dc] of DIRECTIONS) {
            let r = r0 + dr
            let c = c0 + dc
            if (dame) while (dans(r, c) && vide(r * 10 + c)) { r += dr; c += dc }
            if (!dans(r, c)) continue
            const cible = r * 10 + c
            if (!adverse(cible) || pris.includes(cible)) continue
            let r2 = r + dr
            let c2 = c + dc
            while (dans(r2, c2) && vide(r2 * 10 + c2)) {
                const arret = r2 * 10 + c2
                prolonge = true
                explorer(arret, [...chemin, arret], [...pris, cible])
                if (!dame) break
                r2 += dr
                c2 += dc
            }
        }
        if (!prolonge && pris.length > 0) resultats.push({ chemin, pris })
    }
    explorer(depart, [depart], [])
    return resultats
}

function coupsPermis(etat) {
    const { plateau, joueur } = etat
    const pieces = []
    for (let i = 0; i < 100; i++) if (aLui(plateau[i], joueur)) pieces.push(i)
    const prises = pieces.flatMap((i) => rafles(plateau, i, joueur))
    if (prises.length > 0) {
        const plus = Math.max(...prises.map((p) => p.pris.length))
        return prises.filter((p) => p.pris.length === plus)
    }
    const coups = []
    for (const i of pieces) {
        const [r0, c0] = [Math.floor(i / 10), i % 10]
        const dame = Math.abs(plateau[i]) === 2
        for (const [dr, dc] of DIRECTIONS) {
            if (!dame && dr !== (joueur === 0 ? -1 : 1)) continue
            let r = r0 + dr
            let c = c0 + dc
            while (dans(r, c) && plateau[r * 10 + c] === 0) {
                coups.push({ chemin: [i, r * 10 + c], pris: [] })
                if (!dame) break
                r += dr
                c += dc
            }
        }
    }
    return coups
}

function jouer(etat, coup) {
    const plateau = [...etat.plateau]
    const depart = coup.chemin[0]
    const arrivee = coup.chemin[coup.chemin.length - 1]
    let piece = plateau[depart]
    const pion = Math.abs(piece) === 1
    plateau[depart] = 0
    for (const i of coup.pris) plateau[i] = 0
    const rangee = Math.floor(arrivee / 10)
    if (pion && ((piece > 0 && rangee === 0) || (piece < 0 && rangee === 9))) piece *= 2
    plateau[arrivee] = piece
    return {
        plateau,
        joueur: 1 - etat.joueur,
        sansPrise: coup.pris.length > 0 || pion ? 0 : etat.sansPrise + 1,
        dernier: coup,
    }
}

function fin(etat) {
    if (coupsPermis(etat).length === 0) return { etat, gagnant: 1 - etat.joueur }
    if (etat.sansPrise >= SANS_PRISE_MAX) return { etat, gagnant: null }
    return null
}

function evaluer(etat, pour) {
    let total = 0
    for (let i = 0; i < 100; i++) {
        const piece = etat.plateau[i]
        if (piece === 0) continue
        const r = Math.floor(i / 10)
        const c = i % 10
        let v = Math.abs(piece) === 2 ? 320 : 100 + (piece > 0 ? 9 - r : r) * 3
        if (c >= 3 && c <= 6) v += 4
        total += aLui(piece, pour) ? v : -v
    }
    return total
}

function valeur(etat, profondeur, alpha, beta, pour) {
    const coups = coupsPermis(etat)
    if (coups.length === 0) return etat.joueur === pour ? -100000 - profondeur : 100000 + profondeur
    if (etat.sansPrise >= SANS_PRISE_MAX) return 0
    // Une prise se regarde jusqu'au bout : sinon l'ordinateur croirait gagner une pièce qu'il va reperdre.
    if (profondeur <= 0 && coups[0].pris.length === 0) return evaluer(etat, pour)
    const maximise = etat.joueur === pour
    let meilleur = maximise ? -Infinity : Infinity
    for (const coup of coups) {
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

const PROFONDEURS = { facile: 1, moyen: 3, fort: 5 }

function ordinateur(etat, force) {
    const coups = melanger(coupsPermis(etat))
    if (force === 'facile' && Math.random() < 0.4) return coups[0]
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

const coder = (coup) => coup.chemin.join('-')

export const moteur = {
    initial,
    trait: (etat) => etat.joueur,
    coupsPermis,
    jouer,
    fin,
    ordinateur,
    coder,
    decoder: (etat, texte) => coupsPermis(etat).find((coup) => coder(coup) === texte) ?? null,
}

const notation = (coup) => coup.chemin.map(numero).join(coup.pris.length > 0 ? '×' : '-')
const piecesDe = (etat, joueur) => etat.plateau.filter((p) => aLui(p, joueur)).length

// Plateau de 10 × 10, retourné pour le second joueur. On touche une pièce, puis chaque case d'arrivée
// (une rafle se joue arrêt par arrêt).
export function vue({ moi, noms }) {
    const element = el('div', 'flex w-full flex-col items-center gap-3')
    const comptes = el('p', 'text-courant font-semibold tabular-nums text-center')
    const plateau = el('div', 'grid aspect-square w-full max-w-lg grid-cols-10 grid-rows-10 overflow-hidden rounded-champ border-4 border-ocre-700')
    const cases = []
    const objet = { element, surCoup: null }
    let etatCourant = null
    let actifCourant = false
    let selection = []

    const ordre = [...Array(100).keys()]
    if (moi === 1) ordre.reverse()
    for (const i of ordre) {
        const [r, c] = [Math.floor(i / 10), i % 10]
        if ((r + c) % 2 === 0) {
            plateau.append(el('div', 'bg-ocre-50'))
            continue
        }
        const b = bouton('')
        b.addEventListener('click', () => toucher(i))
        cases[i] = b
        plateau.append(b)
    }
    element.append(comptes, plateau)

    const candidats = () => (actifCourant ? coupsPermis(etatCourant) : []).filter((coup) => selection.every((s, k) => coup.chemin[k] === s))

    // Toutes les rafles permises ont la même longueur (prise majoritaire) : le coup est joué dès que la
    // dernière case touchée le termine.
    function toucher(i) {
        if (!actifCourant) return
        const suite = selection.length > 0 ? candidats().filter((coup) => coup.chemin[selection.length] === i) : []
        if (suite.length > 0) {
            selection = [...selection, i]
            if (suite.every((coup) => coup.chemin.length === selection.length)) {
                selection = []
                objet.surCoup?.(suite[0])
                return
            }
        } else {
            const depart = coupsPermis(etatCourant).some((coup) => coup.chemin[0] === i)
            selection = depart && selection[0] !== i ? [i] : []
        }
        dessinerCases()
    }

    function dessinerCases() {
        const etat = etatCourant
        const tous = actifCourant ? coupsPermis(etat) : []
        const departs = new Set(tous.map((coup) => coup.chemin[0]))
        const suivants = new Set(candidats().map((coup) => coup.chemin[selection.length]).filter((x) => x !== undefined))
        const dernier = etat.dernier
        for (let i = 0; i < 100; i++) {
            const b = cases[i]
            if (!b) continue
            const piece = etat.plateau[i]
            const choisie = selection.includes(i)
            const marque = dernier && (dernier.chemin[0] === i || dernier.chemin[dernier.chemin.length - 1] === i) ? 'bg-ocre-500' : 'bg-ocre-700'
            b.className = `relative flex min-h-0 min-w-0 items-center justify-center ${marque} ${choisie ? 'ring-3 ring-inset ring-white' : ''}`
            b.disabled = !actifCourant || !(departs.has(i) || suivants.has(i) || choisie)
            b.replaceChildren()
            if (piece !== 0) {
                const blanc = piece > 0
                const jeton = el('span', `flex size-[78%] items-center justify-center rounded-full border-2 text-sm font-bold ${blanc ? 'border-ocre-100 bg-white text-ocre-700' : 'border-texte-2 bg-texte text-white'} ${departs.has(i) && selection.length === 0 ? 'outline-2 outline-offset-1 outline-white' : ''}`)
                if (Math.abs(piece) === 2) jeton.textContent = '♛\uFE0E'
                b.append(jeton)
            }
            if (suivants.has(i)) b.append(el('span', 'absolute size-[30%] rounded-full bg-white/80'))
            const quoi = piece === 0 ? 'vide' : `${Math.abs(piece) === 2 ? 'dame' : 'pion'} ${piece > 0 ? 'blanc' : 'noir'}`
            b.setAttribute('aria-label', `Case ${numero(i)} : ${quoi}${suivants.has(i) ? ', arrivée possible' : ''}`)
        }
        const mesPieces = piecesDe(etat, moi)
        const siennes = piecesDe(etat, 1 - moi)
        comptes.textContent = `${noms.moi} (${moi === 0 ? 'blancs' : 'noirs'}) : ${pluriel(mesPieces, ['pièce', 'pièces'])} · ${noms.adversaire} : ${pluriel(siennes, ['pièce', 'pièces'])}`
    }

    objet.dessiner = (etat, actif) => {
        etatCourant = etat
        actifCourant = actif
        selection = []
        dessinerCases()
    }
    return objet
}

export function bilan(etat, final, moi) {
    const prises = 20 - piecesDe(final.etat, 1 - moi)
    return { score: prises, detail: `Vous avez pris ${pluriel(prises, ['pièce', 'pièces'])}${final.gagnant === null ? ' ; 25 coups chacun sans prise : match nul' : ''}.` }
}

export function annonce(avant, apres, coup, parMoi, noms) {
    const prises = coup.pris.length
    if (parMoi) return prises > 0 ? `Vous prenez ${pluriel(prises, ['pièce', 'pièces'])} !` : null
    return `${noms.adversaire} a joué ${notation(coup)}${prises > 0 ? ` et pris ${pluriel(prises, ['pièce', 'pièces'])}` : ''}.`
}

export default function dames(racine, config) {
    contreOrdinateur(racine, config, { moteur, vue, bilan, annonce })
}
