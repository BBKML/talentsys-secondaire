// Carte muette de l'Afrique (jeux éducatifs, 25/12/2026) : 12 pays à retrouver sur la carte, par leur nom ou
// par leur capitale. Contours de Natural Earth (domaine public), dans afrique.js.
import { HAUTEUR, LARGEUR, PAYS } from './afrique.js'
import { bouton, ecranFin, el, melanger, pluriel, secondesDepuis } from './commun.js'

const NOMBRE = 12
// Un petit pays (Rwanda, Gambie…) fait quelques pixels sur un téléphone : un doigt posé à moins de 14 pixels
// de celui qu'on cherche compte comme juste.
const TOLERANCE = 14
const SVG = 'http://www.w3.org/2000/svg'

const dessin = (tag, attributs = {}) => {
    const noeud = document.createElementNS(SVG, tag)
    for (const [nom, valeur] of Object.entries(attributs)) noeud.setAttribute(nom, valeur)
    return noeud
}

const CLASSES = {
    neutre: 'fill-ocre-50 stroke-ocre-600',
    trouve: 'fill-succes-fond stroke-ocre-600',
    juste: 'fill-succes stroke-white',
    faux: 'fill-erreur stroke-white',
    horsJeu: 'fill-trait-doux stroke-ocre-600',
}

export default function carte(racine, config) {
    const capitales = config.donnees?.capitales ?? {}
    const parCapitale = config.variante === 'capitales'
    const eligibles = PAYS.filter((p) => p.question && (!parCapitale || capitales[p.nom]))

    const partie = () => {
        racine.replaceChildren()
        const questions = melanger(eligibles).slice(0, NOMBRE)
        let rang = 0
        let trouves = 0
        let attente = false
        const reussis = new Set()
        const debut = Date.now()

        const entete = el('div', 'flex w-full max-w-2xl items-center justify-between text-courant font-semibold')
        const avancement = el('span', 'tabular-nums')
        const compte = el('span', 'tabular-nums')
        entete.append(avancement, compte)
        const consigne = el('p', 'text-center text-intertitre font-semibold')
        consigne.setAttribute('aria-live', 'polite')
        const retour = el('p', 'min-h-6 text-center text-courant font-semibold')
        retour.setAttribute('role', 'status')
        const suite = bouton('Question suivante')
        suite.hidden = true

        const svg = dessin('svg', { viewBox: `0 0 ${LARGEUR} ${HAUTEUR}`, class: 'h-auto w-full max-w-2xl touch-manipulation rounded-fenetre bg-encre-50 select-none', role: 'img', 'aria-label': 'Carte muette de l’Afrique' })
        const formes = new Map()
        for (const pays of PAYS) {
            const forme = dessin('path', { d: pays.d, class: pays.nom ? CLASSES.neutre : CLASSES.horsJeu, 'stroke-width': '1', 'stroke-linejoin': 'round' })
            formes.set(pays, forme)
            svg.append(forme)
        }

        const peindre = (pays, cle) => formes.get(pays).setAttribute('class', CLASSES[cle])

        // Pays sous le doigt : d'abord celui touché exactement, sinon ceux à moins de TOLERANCE pixels.
        const sousLeDoigt = (evenement) => {
            const cadre = svg.getBoundingClientRect()
            const echelle = cadre.width / LARGEUR
            const x = (evenement.clientX - cadre.left) / echelle
            const y = (evenement.clientY - cadre.top) / echelle
            const rayon = TOLERANCE / echelle
            const points = [[0, 0]]
            for (const part of [0.5, 1]) for (let a = 0; a < 8; a++) points.push([Math.cos((a * Math.PI) / 4) * rayon * part, Math.sin((a * Math.PI) / 4) * rayon * part])
            const touches = []
            for (const [dx, dy] of points) {
                for (const [pays, forme] of formes) {
                    if (!pays.nom || touches.includes(pays)) continue
                    if (forme.isPointInFill(new DOMPoint(x + dx, y + dy))) touches.push(pays)
                }
            }
            return touches
        }

        const poser = () => {
            const pays = questions[rang]
            avancement.textContent = `Question ${rang + 1} sur ${questions.length}`
            compte.textContent = `Trouvés : ${trouves}`
            consigne.textContent = parCapitale ? `Touchez le pays dont la capitale est ${capitales[pays.nom]}` : `Touchez : ${pays.nom}`
            retour.textContent = ''
            suite.hidden = true
            attente = false
        }

        const suivante = () => {
            for (const [autre, forme] of formes) {
                const classe = forme.getAttribute('class')
                if (classe === CLASSES.juste || classe === CLASSES.faux) peindre(autre, reussis.has(autre) ? 'trouve' : 'neutre')
            }
            rang++
            if (rang < questions.length) return poser()
            ecranFin(racine, {
                titre: `${trouves} sur ${questions.length}`,
                detail: `${pluriel(trouves, config.unite)} du premier coup.`,
                config,
                score: trouves,
                duree: Math.max(5, secondesDepuis(debut)),
                rejouer: partie,
            })
        }

        svg.addEventListener('click', (evenement) => {
            if (attente) return
            const touches = sousLeDoigt(evenement)
            if (touches.length === 0) return
            const cherche = questions[rang]
            attente = true
            const precision = parCapitale ? ` (capitale : ${capitales[cherche.nom]})` : ''
            if (touches.includes(cherche)) {
                trouves++
                reussis.add(cherche)
                compte.textContent = `Trouvés : ${trouves}`
                peindre(cherche, 'juste')
                retour.textContent = `Bravo : ${cherche.nom}${precision}.`
                retour.className = 'min-h-6 text-center text-courant font-semibold text-succes'
                setTimeout(suivante, 900)
                return
            }
            peindre(touches[0], 'faux')
            peindre(cherche, 'juste')
            retour.textContent = `Vous avez touché : ${touches[0].nom}. ${cherche.nom}${precision} est en vert.`
            retour.className = 'min-h-6 text-center text-courant font-semibold text-erreur'
            suite.hidden = false
            suite.focus({ preventScroll: true })
        })
        suite.addEventListener('click', suivante)

        racine.append(entete, consigne, svg, retour, suite)
        poser()
    }

    partie()
}
