// Paires (jeux éducatifs, 25/12/2026) : 8 paires tirées de la liste du thème, livrée avec le logiciel.
import { bouton, ecranFin, el, melanger, pluriel, secondesDepuis } from './commun.js'

export default function paires(racine, config) {
    const { cotes, paires: liste } = config.donnees
    const NOMBRE = 8

    const partie = () => {
        racine.replaceChildren()
        const cartes = melanger(melanger(liste).slice(0, NOMBRE).flatMap(([a, b], paire) => [
            { paire, cote: 0, texte: a },
            { paire, cote: 1, texte: b },
        ]))
        let coups = 0
        let trouvees = 0
        let debut = null
        let retournees = []
        let attente = false

        const legende = el('div', 'flex flex-wrap items-center justify-center gap-2 text-sm font-semibold')
        legende.append(el('span', 'rounded-champ border border-trait-fort bg-white px-2.5 py-1', cotes[0]), el('span', 'text-texte-2', 'avec'),
            el('span', 'rounded-champ border border-encre-200 bg-encre-50 px-2.5 py-1 text-encre-800', cotes[1]))
        const etat = el('p', 'text-courant font-semibold tabular-nums', `Coups : 0 · paires trouvées : 0 sur ${NOMBRE}`)
        etat.setAttribute('role', 'status')
        const grille = el('div', 'grid w-full max-w-xl grid-cols-4 gap-2 sm:gap-3')

        const dessiner = (carte) => {
            const { bouton: b } = carte
            if (carte.trouvee) {
                b.className = 'flex min-h-20 items-center justify-center rounded-champ border-2 border-succes bg-succes-fond p-1.5 text-center text-sm font-semibold break-words text-succes sm:min-h-24 sm:text-courant'
                b.textContent = carte.texte
                b.setAttribute('aria-label', `${carte.texte}, paire trouvée`)
            } else if (carte.visible) {
                b.className = `flex min-h-20 items-center justify-center rounded-champ border-2 p-1.5 text-center text-sm font-semibold break-words sm:min-h-24 sm:text-courant ${carte.cote === 0 ? 'border-trait-fort bg-white text-texte' : 'border-encre-200 bg-encre-50 text-encre-800'}`
                b.textContent = carte.texte
                b.setAttribute('aria-label', carte.texte)
            } else {
                b.className = 'flex min-h-20 items-center justify-center rounded-champ border-2 border-encre-700 bg-encre-600 p-1.5 text-chiffre font-bold text-white hover:bg-encre-700 sm:min-h-24'
                b.textContent = '?'
                b.setAttribute('aria-label', 'Carte cachée')
            }
        }

        const retourner = (carte) => {
            if (attente || carte.visible || carte.trouvee) return
            debut ??= Date.now()
            carte.visible = true
            dessiner(carte)
            retournees.push(carte)
            if (retournees.length < 2) return
            coups++
            const [a, b] = retournees
            if (a.paire === b.paire) {
                a.trouvee = b.trouvee = true
                dessiner(a)
                dessiner(b)
                retournees = []
                trouvees++
            } else {
                attente = true
                setTimeout(() => {
                    a.visible = b.visible = false
                    dessiner(a)
                    dessiner(b)
                    retournees = []
                    attente = false
                }, 1100)
            }
            etat.textContent = `Coups : ${coups} · paires trouvées : ${trouvees} sur ${NOMBRE}`
            if (trouvees === NOMBRE) {
                const duree = secondesDepuis(debut)
                setTimeout(() => ecranFin(racine, {
                    titre: `Bravo : ${pluriel(coups, config.unite)}`,
                    detail: `Les ${NOMBRE} paires trouvées en ${duree < 60 ? `${duree} s` : `${Math.floor(duree / 60)} min ${String(duree % 60).padStart(2, '0')}`}.${config.meilleur !== null ? ` Votre record était de ${pluriel(config.meilleur, config.unite)}.` : ''}`,
                    config,
                    score: coups,
                    duree,
                    rejouer: partie,
                }), 600)
            }
        }

        for (const carte of cartes) {
            carte.bouton = bouton('')
            carte.bouton.addEventListener('click', () => retourner(carte))
            dessiner(carte)
            grille.append(carte.bouton)
        }
        racine.append(legende, etat, grille)
    }

    partie()
}
