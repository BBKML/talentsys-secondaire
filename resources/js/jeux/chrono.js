// Défi chrono (jeux éducatifs, 25/12/2026) : une minute de questions à quatre choix, fabriquées à partir des
// listes des paires (BanquesPaires), dans les deux sens : « capitale de ce pays ? » et « pays de cette capitale ? ».
import { bouton, choix, ecranFin, el, melanger, pluriel, secondesDepuis } from './commun.js'

// Pour chaque thème : la question quand on montre le premier côté, puis quand on montre le second.
const QUESTIONS = {
    capitales: ['Quelle est la capitale de ce pays ?', 'De quel pays est-ce la capitale ?'],
    elements: ['Quel élément a ce symbole ?', 'Quel est le symbole de cet élément ?'],
    anglais: ['Que veut dire ce mot anglais ?', 'Comment le dit-on en anglais ?'],
    auteurs: ['Quelle œuvre cet auteur a-t-il écrite ?', 'Qui a écrit cette œuvre ?'],
}

// Une question : le texte montré, la bonne réponse et trois autres choix pris dans le même thème, jamais
// une autre bonne réponse (un auteur peut avoir plusieurs œuvres, un mot plusieurs traductions).
export function fabriquer(themes, recentes = []) {
    const cle = choix(Object.keys(themes))
    const { cotes, paires } = themes[cle]
    const sens = Math.random() < 0.5 ? 0 : 1
    const autre = 1 - sens
    let paire = choix(paires)
    for (let essai = 0; essai < 6 && recentes.includes(paire[sens]); essai++) paire = choix(paires)
    const montre = paire[sens]
    const bonnes = new Set(paires.filter((p) => p[sens] === montre).map((p) => p[autre]))
    const autres = melanger([...new Set(paires.map((p) => p[autre]).filter((r) => !bonnes.has(r)))]).slice(0, 3)
    return {
        consigne: QUESTIONS[cle]?.[sens] ?? `${cotes[autre]} ?`,
        montre,
        reponse: paire[autre],
        choix: melanger([paire[autre], ...autres]),
    }
}

export default function chrono(racine, config) {
    const DUREE = 60
    const { themes } = config.donnees

    const accueil = () => {
        racine.replaceChildren()
        const bloc = el('div', 'flex flex-col items-center gap-3 text-center')
        bloc.append(el('p', 'text-intertitre font-semibold', 'Prêt ? Une minute pour un maximum de bonnes réponses.'))
        if (config.meilleur !== null) bloc.append(el('p', 'text-courant text-texte-2', `Votre record : ${pluriel(config.meilleur, config.unite)}.`))
        const commencer = bouton('Commencer')
        commencer.addEventListener('click', partie)
        bloc.append(commencer)
        racine.append(bloc)
    }

    const partie = () => {
        racine.replaceChildren()
        let bonnes = 0
        let donnees = 0
        let question = null
        const recentes = []
        const debut = Date.now()

        const entete = el('div', 'flex w-full max-w-md items-center justify-between text-courant font-semibold')
        const temps = el('span', 'tabular-nums', '1:00')
        const compte = el('span', 'tabular-nums', 'Bonnes réponses : 0')
        entete.append(temps, compte)
        const consigne = el('p', 'text-courant font-semibold text-texte-2 text-center')
        const montre = el('p', 'text-titre leading-9 font-bold text-center break-words')
        montre.setAttribute('aria-live', 'polite')
        const retour = el('p', 'min-h-6 text-courant font-semibold text-center')
        retour.setAttribute('role', 'status')
        const grille = el('div', 'grid w-full max-w-md grid-cols-1 gap-2 sm:grid-cols-2')
        const boutons = [0, 1, 2, 3].map((n) => {
            const b = bouton('', 'secondaire')
            b.classList.add('min-h-14', 'text-left', 'justify-start')
            b.addEventListener('click', () => repondre(n))
            grille.append(b)
            return b
        })

        const suivante = () => {
            question = fabriquer(themes, recentes)
            recentes.push(question.montre)
            if (recentes.length > 8) recentes.shift()
            consigne.textContent = question.consigne
            montre.textContent = question.montre
            boutons.forEach((b, n) => {
                b.replaceChildren(el('span', 'flex size-7 shrink-0 items-center justify-center rounded-full bg-encre-50 text-sm font-bold text-encre-800', String(n + 1)), el('span', 'break-words', question.choix[n] ?? ''))
                b.hidden = question.choix[n] === undefined
            })
        }
        const repondre = (n) => {
            const donnee = question.choix[n]
            if (donnee === undefined) return
            donnees++
            if (donnee === question.reponse) {
                bonnes++
                compte.textContent = `Bonnes réponses : ${bonnes}`
                retour.textContent = 'Bonne réponse !'
                retour.className = 'min-h-6 text-courant font-semibold text-center text-succes'
            } else {
                retour.textContent = `Non : ${question.montre} → ${question.reponse}`
                retour.className = 'min-h-6 text-courant font-semibold text-center text-erreur'
            }
            suivante()
        }
        const clavier = (evenement) => {
            if (!/^[1-4]$/.test(evenement.key)) return
            evenement.preventDefault()
            repondre(Number(evenement.key) - 1)
        }
        document.addEventListener('keydown', clavier)

        const minuteur = setInterval(() => {
            const reste = Math.max(0, DUREE - (Date.now() - debut) / 1000)
            const secondes = Math.ceil(reste)
            temps.textContent = `${Math.floor(secondes / 60)}:${String(secondes % 60).padStart(2, '0')}`
            temps.classList.toggle('text-erreur', secondes <= 10)
            if (reste <= 0) {
                clearInterval(minuteur)
                document.removeEventListener('keydown', clavier)
                ecranFin(racine, {
                    titre: pluriel(bonnes, config.unite),
                    detail: `${pluriel(donnees, ['réponse donnée', 'réponses données'])} en une minute.`,
                    config,
                    score: bonnes,
                    duree: secondesDepuis(debut),
                    rejouer: partie,
                })
            }
        }, 200)

        racine.append(entete, consigne, montre, retour, grille)
        suivante()
    }

    accueil()
}
