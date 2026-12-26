// Échecs (jeux éducatifs, 25/12/2026), contre l'ordinateur ou un camarade. Les règles (roque, prise en
// passant, pat, répétition, 50 coups) sont celles de chess.js (licence BSD-2-Clause) ; la notation est
// donnée en français (R roi, D dame, T tour, F fou, C cavalier). Un pion qui arrive au bout devient une dame.
import { Chess } from 'chess.js'
import { bouton, choix, contreOrdinateur, el, melanger, pluriel } from './commun.js'

const COLONNES = 'abcdefgh'
const NOMS = { p: 'pion', n: 'cavalier', b: 'fou', r: 'tour', q: 'dame', k: 'roi' }
const VALEURS = { p: 100, n: 320, b: 330, r: 500, q: 900, k: 0 }
const LETTRES = { K: 'R', Q: 'D', R: 'T', B: 'F', N: 'C' }
const MAT = 100000

export const enFrancais = (san) => san.replace(/[KQRBN]/g, (lettre) => LETTRES[lettre])

// Pièces dessinées (dessin propre au logiciel, grille de 40) : les caractères ♟♞… s'affichent mal sur
// certains téléphones (le pion devient un émoji noir, même pour les blancs).
const SVG = 'http://www.w3.org/2000/svg'
const SOCLE = 'M9 36v-2.5a1.5 1.5 0 0 1 1.5-1.5h19a1.5 1.5 0 0 1 1.5 1.5V36z'
const FORMES = {
    p: { d: 'M20 6a5 5 0 1 1 0 10a5 5 0 1 1 0-10zM15.5 17.5h9L23 20c2 2.5 4 6 4.5 12h-15c.5-6 2.5-9.5 4.5-12z' },
    r: { d: 'M11 9h4v3h2.5V9h5v3H25V9h4v6l-3 2.5V28l2 4H12l2-4V17.5L11 15z', details: ['M14 17.5h12', 'M14 28h12'] },
    n: { d: 'M13 32c0-5 2.5-8 6-10.5-2 0-4.5 1-6.5 2.3L10 22c.5-4.5 3.5-8.5 7-10.5l1.2-4.2 2.6 3.4c5 1.5 8.5 6.3 9.4 12.6.4 3.2.1 6.1-.4 8.7z', oeil: [17.2, 14.6] },
    b: { d: 'M20 4.5a2 2 0 1 1 0 4a2 2 0 1 1 0-4zM20 9c-4.5 3-7 7-6.5 11 .3 2.5 2 4 2.5 4.5h8c.5-.5 2.2-2 2.5-4.5.5-4-2-8-6.5-11zM14.5 26h11l1 2.5h-13zM13 32l1-3.5h12l1 3.5z', details: ['M21.8 13.2l-3.3 4.3'] },
    q: { d: 'M10.5 30 8 13l5 7 1-10 4 9 2-11 2 11 4-9 1 10 5-7-2.5 17z', points: [[8, 12.5], [14, 9.5], [20, 7.5], [26, 9.5], [32, 12.5]], details: ['M11 26h18'] },
    k: { d: 'M19 3h2v3h3v2h-3v3.5h-2V8h-3V6h3zM11 30 9 18.5c3-2 6.5-1.5 8.5 1L20 13l2.5 6.5c2-2.5 5.5-3 8.5-1L29 30z', details: ['M11.5 26h17'] },
}
function dessinPiece(type, couleur, classes) {
    const blanc = couleur === 'w'
    const [fond, contour, detail] = blanc ? ['#ffffff', '#171c26', '#171c26'] : ['#171c26', '#171c26', '#ffffff']
    const forme = FORMES[type]
    const svg = document.createElementNS(SVG, 'svg')
    svg.setAttribute('viewBox', '0 0 40 40')
    svg.setAttribute('class', classes)
    svg.setAttribute('aria-hidden', 'true')
    const trace = (tag, attributs) => {
        const noeud = document.createElementNS(SVG, tag)
        for (const [nom, valeur] of Object.entries(attributs)) noeud.setAttribute(nom, valeur)
        svg.append(noeud)
    }
    trace('path', { d: `${forme.d}${SOCLE}`, fill: fond, stroke: contour, 'stroke-width': '1.4', 'stroke-linejoin': 'round' })
    for (const [cx, cy] of forme.points ?? []) trace('circle', { cx, cy, r: '1.7', fill: fond, stroke: contour, 'stroke-width': '1.2' })
    for (const d of forme.details ?? []) trace('path', { d, fill: 'none', stroke: detail, 'stroke-width': '1.2', 'stroke-linecap': 'round' })
    if (forme.oeil) trace('circle', { cx: forme.oeil[0], cy: forme.oeil[1], r: '1.2', fill: detail })
    return svg
}
const un = (type) => `${type === 'r' || type === 'q' ? 'une' : 'un'} ${NOMS[type]}`

// Chaque état a sa propre position, recopiée par sa FEN (rejouer tout l'historique coûterait une seconde
// sur une longue partie). Les répétitions de position se comptent donc ici : la position (pièces, trait,
// roques, prise en passant) revenue trois fois fait match nul.
const cle = (chess) => chess.fen().split(' ').slice(0, 4).join(' ')

function initial() {
    const chess = new Chess()
    return { chess, dernier: null, prises: { w: [], b: [] }, positions: { [cle(chess)]: 1 } }
}

function jouer(etat, coup) {
    const chess = new Chess(etat.chess.fen())
    const fait = chess.move({ from: coup.from, to: coup.to, promotion: coup.promotion })
    const prises = { w: [...etat.prises.w], b: [...etat.prises.b] }
    if (fait.captured) prises[fait.color] = [...prises[fait.color], fait.captured].sort((a, b) => VALEURS[b] - VALEURS[a])
    const ici = cle(chess)
    return { chess, dernier: fait, prises, positions: { ...etat.positions, [ici]: (etat.positions[ici] ?? 0) + 1 } }
}

const repetee = (etat) => (etat.positions[cle(etat.chess)] ?? 0) >= 3

const coupsPermis = (etat) => etat.chess.moves({ verbose: true })
const trait = (etat) => (etat.chess.turn() === 'w' ? 0 : 1)

function raison(etat) {
    const { chess } = etat
    if (chess.isCheckmate()) return 'Échec et mat.'
    if (chess.isStalemate()) return 'Pat : le joueur au trait ne peut plus bouger sans mettre son roi en échec.'
    if (chess.isInsufficientMaterial()) return 'Il ne reste pas assez de pièces pour faire mat.'
    if (repetee(etat)) return 'La même position est revenue trois fois.'
    return '50 coups chacun sans prise ni pion avancé.'
}

function fin(etat) {
    const { chess } = etat
    if (chess.isCheckmate()) return { etat, gagnant: 1 - trait(etat) }
    if (chess.isStalemate() || chess.isInsufficientMaterial() || chess.isDrawByFiftyMoves() || repetee(etat)) return { etat, gagnant: null }
    return null
}

// Recherche de l'ordinateur. Les coups « publics » de chess.js calculent chacun deux FEN et leur notation :
// des centaines de fois trop lent pour voir plusieurs coups à l'avance (6 s par coup au niveau moyen). On
// cherche donc avec ses fonctions internes (_moves, _makeMove, _undoMove, _board), version de chess.js fixée
// dans package.json ; si elles venaient à manquer, l'ordinateur jouerait avec les fonctions publiques, moins loin.
const INTERNE = {
    coups: (chess) => chess._moves({ legal: true }),
    jouer: (chess, coup) => chess._makeMove(coup),
    defaire: (chess) => chess._undoMove(),
    enEchec: (chess) => chess._isKingAttacked(chess._turn),
    pieces(chess, faire) {
        for (let i = 0; i < 120; i++) {
            if (i & 0x88) {
                i += 7
                continue
            }
            if (chess._board[i]) faire(chess._board[i], i >> 4, i & 15)
        }
    },
}
const PUBLIQUE = {
    coups: (chess) => chess.moves({ verbose: true }),
    jouer: (chess, coup) => chess.move(coup),
    defaire: (chess) => chess.undo(),
    enEchec: (chess) => chess.inCheck(),
    pieces: (chess, faire) => chess.board().forEach((rangee, r) => rangee.forEach((p, c) => p && faire(p, r, c))),
}
let interneSure = null
function outils() {
    if (interneSure === null) {
        try {
            const essai = new Chess()
            const coups = INTERNE.coups(essai)
            INTERNE.jouer(essai, coups[0])
            INTERNE.defaire(essai)
            interneSure = coups.length === 20 && typeof coups[0].from === 'number' && essai.fen() === new Chess().fen() && Array.isArray(essai._board)
        } catch {
            interneSure = false
        }
    }
    return interneSure ? INTERNE : PUBLIQUE
}
const nomCase = (i) => (typeof i === 'number' ? `${COLONNES[i & 15]}${8 - (i >> 4)}` : i)

// Évaluation du point de vue du joueur au trait : le matériel, puis la place des pièces (centre pour les
// cavaliers et les fous, pions avancés, tour sur la septième rangée, roi à l'abri tant qu'il y a des dames).
function evaluer(outil, chess) {
    let dames = 0
    outil.pieces(chess, (p) => {
        if (p.type === 'q') dames++
    })
    let total = 0
    outil.pieces(chess, (p, r, c) => {
        const blanc = p.color === 'w'
        const centre = 3.5 - Math.max(Math.abs(r - 3.5), Math.abs(c - 3.5))
        const depuisChezLui = blanc ? 7 - r : r
        let v = VALEURS[p.type]
        if (p.type === 'p') v += (depuisChezLui - 1) * 8 + ((c === 3 || c === 4) && depuisChezLui > 1 ? 12 : 0)
        else if (p.type === 'n') v += centre * 12 - 15
        else if (p.type === 'b') v += centre * 6
        else if (p.type === 'r') v += depuisChezLui === 6 ? 15 : 0
        else if (p.type === 'q') v += centre * 3
        else if (p.type === 'k') v += dames > 0 ? (depuisChezLui === 0 ? (c <= 2 || c >= 6 ? 20 : 5) : -15 * depuisChezLui) : centre * 10
        total += blanc ? v : -v
    })
    return chess.turn() === 'w' ? total : -total
}

// Les prises d'abord (la plus grosse pièce prise par la plus petite), puis les promotions.
const interet = (coup) => (coup.captured ? 10 * VALEURS[coup.captured] - VALEURS[coup.piece] + 1000 : 0) + (coup.promotion ? 800 : 0)
const ordonner = (coups) => coups.sort((a, b) => interet(b) - interet(a))

// Temps de réflexion borné (téléphones lents) : la recherche s'arrête net au-delà, l'ordinateur joue alors
// le meilleur coup de la dernière profondeur explorée en entier.
const TEMPS_MAX = 1500
const TEMPS_ECOULE = Symbol('temps')
let limite = 0
let noeuds = 0
const surveiller = () => {
    if (++noeuds % 256 === 0 && Date.now() > limite) throw TEMPS_ECOULE
}

// Après la profondeur prévue, on regarde encore les prises : sinon l'ordinateur prendrait une pièce gardée.
function prisesSeules(outil, chess, alpha, beta, reste) {
    surveiller()
    const immobile = evaluer(outil, chess)
    if (immobile >= beta) return immobile
    if (immobile > alpha) alpha = immobile
    if (reste === 0) return alpha
    for (const coup of ordonner(outil.coups(chess).filter((m) => m.captured))) {
        outil.jouer(chess, coup)
        const v = -prisesSeules(outil, chess, -beta, -alpha, reste - 1)
        outil.defaire(chess)
        if (v >= beta) return v
        if (v > alpha) alpha = v
    }
    return alpha
}

function negamax(outil, chess, profondeur, alpha, beta, distance) {
    surveiller()
    const coups = outil.coups(chess)
    if (coups.length === 0) return outil.enEchec(chess) ? -MAT + distance : 0
    if (profondeur === 0) return prisesSeules(outil, chess, alpha, beta, 3)
    for (const coup of ordonner(coups)) {
        outil.jouer(chess, coup)
        const v = -negamax(outil, chess, profondeur - 1, -beta, -alpha, distance + 1)
        outil.defaire(chess)
        if (v >= beta) return v
        if (v > alpha) alpha = v
    }
    return alpha
}

const PROFONDEURS = { facile: 1, moyen: 2, fort: 3 }

function ordinateur(etat, force) {
    const permis = coupsPermis(etat)
    if (force === 'facile' && Math.random() < 0.35) return choix(permis)
    const outil = outils()
    const profondeur = outil === INTERNE ? (PROFONDEURS[force] ?? 2) : 1
    const chess = new Chess(etat.chess.fen())
    const coups = ordonner(melanger(outil.coups(chess)))
    let meilleur = coups[0]
    limite = Date.now() + TEMPS_MAX
    try {
        // Profondeur 1, puis 2… : le meilleur coup trouvé est regardé en premier à la profondeur suivante.
        for (let p = 1; p <= profondeur; p++) {
            let trouve = meilleur
            let meilleure = -Infinity
            for (const coup of [meilleur, ...coups.filter((c) => c !== meilleur)]) {
                outil.jouer(chess, coup)
                const v = -negamax(outil, chess, p - 1, -Infinity, -meilleure, 1)
                outil.defaire(chess)
                if (v > meilleure) {
                    meilleure = v
                    trouve = coup
                }
            }
            meilleur = trouve
        }
    } catch (erreur) {
        if (erreur !== TEMPS_ECOULE) throw erreur
    }
    const [de, vers] = [nomCase(meilleur.from), nomCase(meilleur.to)]
    return permis.find((coup) => coup.from === de && coup.to === vers && (coup.promotion ?? null) === (meilleur.promotion ?? null)) ?? permis[0]
}

export const moteur = {
    initial,
    trait,
    coupsPermis,
    jouer,
    fin,
    ordinateur,
    coder: (coup) => `${coup.from}${coup.to}${coup.promotion ?? ''}`,
    // Seuls les coups de la case de départ sont cherchés : relire une longue partie reste rapide.
    decoder: (etat, texte) => {
        if (!/^[a-h][1-8][a-h][1-8][qrbn]?$/.test(texte)) return null
        return etat.chess.moves({ square: texte.slice(0, 2), verbose: true }).find((coup) => coup.lan === texte) ?? null
    },
}

const couleur = (joueur) => (joueur === 0 ? 'w' : 'b')
const piecesRestantes = (chess, joueur) => chess.board().flat().filter((p) => p && p.color === couleur(joueur) && p.type !== 'k').length

// Échiquier de 8 × 8, les blancs en bas pour le premier joueur, les noirs en bas pour le second.
// On touche une de ses pièces, puis la case d'arrivée.
export function vue({ moi, noms }) {
    const element = el('div', 'flex w-full flex-col items-center gap-3')
    const prisesAdversaire = el('p', 'min-h-6 text-courant font-semibold text-center')
    const plateau = el('div', 'grid aspect-square w-full max-w-lg grid-cols-8 grid-rows-8 overflow-hidden rounded-champ border-4 border-ocre-700')
    const prisesMoi = el('p', 'min-h-6 text-courant font-semibold text-center')
    const cases = new Map()
    const objet = { element, surCoup: null }
    let etatCourant = null
    let actifCourant = false
    let selection = null

    for (let ligne = 0; ligne < 8; ligne++) {
        for (let colonne = 0; colonne < 8; colonne++) {
            const r = moi === 0 ? ligne : 7 - ligne
            const c = moi === 0 ? colonne : 7 - colonne
            const nom = `${COLONNES[c]}${8 - r}`
            const b = bouton('')
            b.dataset.claire = (r + c) % 2 === 0 ? '1' : ''
            b.addEventListener('click', () => toucher(nom))
            cases.set(nom, b)
            plateau.append(b)
        }
    }
    element.append(prisesAdversaire, plateau, prisesMoi)

    function toucher(nom) {
        if (!actifCourant) return
        const coups = coupsPermis(etatCourant)
        if (selection) {
            const vers = coups.filter((coup) => coup.from === selection && coup.to === nom)
            if (vers.length > 0) {
                selection = null
                objet.surCoup?.(vers.find((coup) => !coup.promotion || coup.promotion === 'q') ?? vers[0])
                return
            }
        }
        selection = selection !== nom && coups.some((coup) => coup.from === nom) ? nom : null
        dessinerCases()
    }

    function dessinerCases() {
        const chess = etatCourant.chess
        const coups = actifCourant ? coupsPermis(etatCourant) : []
        const departs = new Set(coups.map((coup) => coup.from))
        const arrivees = new Set(coups.filter((coup) => coup.from === selection).map((coup) => coup.to))
        const dernier = etatCourant.dernier
        const enEchec = chess.inCheck() ? chess.findPiece({ type: 'k', color: chess.turn() })[0] : null
        for (const [nom, b] of cases) {
            const piece = chess.get(nom)
            const claire = b.dataset.claire === '1'
            let fond = claire ? 'bg-ocre-50' : 'bg-ocre-500'
            if (nom === enEchec) fond = 'bg-erreur-fond'
            else if (nom === selection) fond = 'bg-encre-200'
            else if (dernier && (dernier.from === nom || dernier.to === nom)) fond = claire ? 'bg-encre-100' : 'bg-encre-300'
            b.className = `relative flex min-h-0 min-w-0 items-center justify-center ${fond}`
            b.disabled = !actifCourant || !(departs.has(nom) || arrivees.has(nom))
            b.replaceChildren()
            if (piece) {
                const blanc = piece.color === 'w'
                b.append(dessinPiece(piece.type, piece.color, 'size-[86%] pointer-events-none'))
            }
            if (arrivees.has(nom)) b.append(el('span', piece ? 'absolute inset-1 rounded-full border-4 border-texte/40' : 'absolute size-[28%] rounded-full bg-texte/35'))
            const quoi = piece ? `${NOMS[piece.type]} ${piece.color === 'w' ? 'blanc' : 'noir'}` : 'vide'
            b.setAttribute('aria-label', `${nom} : ${quoi}${arrivees.has(nom) ? ', arrivée possible' : ''}`)
        }
        // Pièces prises par chacun, dessinées en petit à côté de son nom (lues : « a pris 2 pions… »).
        const ligne = (noeud, nom, joueur) => {
            const prises = etatCourant.prises[couleur(joueur)]
            const adverse = couleur(1 - joueur)
            const dessins = el('span', 'inline-flex flex-wrap items-center align-middle')
            dessins.setAttribute('aria-hidden', 'true')
            for (const type of prises) dessins.append(dessinPiece(type, adverse, 'size-5'))
            const lu = el('span', 'sr-only', prises.length ? `, a pris : ${prises.map((t) => NOMS[t]).join(', ')}` : '')
            noeud.replaceChildren(`${nom} (${joueur === 0 ? 'blancs' : 'noirs'})${prises.length ? ' ' : ''}`, dessins, lu)
        }
        ligne(prisesAdversaire, noms.adversaire, 1 - moi)
        ligne(prisesMoi, noms.moi, moi)
    }

    objet.dessiner = (etat, actif) => {
        etatCourant = etat
        actifCourant = actif
        selection = null
        dessinerCases()
    }
    return objet
}

export function bilan(etat, final, moi) {
    const prises = 15 - piecesRestantes(final.etat.chess, 1 - moi)
    return { score: prises, detail: `${raison(final.etat)} Vous avez pris ${pluriel(prises, ['pièce', 'pièces'])}.` }
}

export function annonce(avant, apres, coup, parMoi, noms) {
    const echec = apres.chess.inCheck() && !apres.chess.isCheckmate() ? ' Échec au roi !' : ''
    if (parMoi) return coup.captured || echec ? `${coup.captured ? `Vous prenez ${un(coup.captured)}.` : ''}${echec}`.trim() : null
    return `${noms.adversaire} a joué ${enFrancais(coup.san)}${coup.captured ? ` et pris votre ${NOMS[coup.captured]}` : ''}.${echec}`
}

export default function echecs(racine, config) {
    contreOrdinateur(racine, config, { moteur, vue, bilan, annonce })
}
