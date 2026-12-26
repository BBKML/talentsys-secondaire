// Calcul mental (jeux éducatifs, 25/12/2026) : une minute, des calculs fabriqués selon le niveau.
import { bouton, choix, ecranFin, el, hasard, pluriel, secondesDepuis } from './commun.js'

const MOINS = '−'
const relatif = (max) => {
    const n = hasard(1, max)
    return Math.random() < 0.5 ? -n : n
}
const nombre = (n) => (n < 0 ? `(${MOINS}${-n})` : `${n}`)
const signe = (n) => (n < 0 ? `${MOINS}${-n}` : `${n}`)
const EXPOSANTS = '⁰¹²³⁴⁵⁶⁷⁸⁹'
const exposant = (n) => String(n).split('').map((c) => EXPOSANTS[Number(c)]).join('')

export const CALCULS = {
    'niveau-1': [
        () => { const a = hasard(11, 89), b = hasard(2, 39); return [`${a} + ${b}`, a + b] },
        () => { const a = hasard(20, 99), b = hasard(2, a - 1); return [`${a} ${MOINS} ${b}`, a - b] },
        () => { const a = hasard(2, 10), b = hasard(2, 10); return [`${a} × ${b}`, a * b] },
        () => { const a = hasard(2, 10), b = hasard(2, 10); return [`${a * b} ÷ ${a}`, b] },
    ],
    'niveau-2': [
        () => { const a = relatif(20), b = relatif(20); return [`${nombre(a)} + ${nombre(b)}`, a + b] },
        () => { const a = relatif(20), b = relatif(20); return [`${nombre(a)} ${MOINS} ${nombre(b)}`, a - b] },
        () => { const a = relatif(10), b = relatif(10); return [`${nombre(a)} × ${nombre(b)}`, a * b] },
        () => { const a = hasard(1, 20), b = hasard(2, 9), c = hasard(2, 9); return [`${a} + ${b} × ${c}`, a + b * c] },
        () => { const a = hasard(2, 9), b = hasard(2, 9), c = hasard(1, 20); return [`${a} × ${b} ${MOINS} ${c}`, a * b - c] },
        () => { const a = hasard(2, 15); return [`${a}²`, a * a] },
    ],
    'niveau-3': [
        () => { const p = choix([10, 20, 25, 50, 75]), base = hasard(1, 20) * 20; return [`${p} % de ${base}`, (base * p) / 100] },
        () => {
            const a = choix([2, 3, 5, 10])
            const e = a === 2 ? hasard(2, 10) : a === 10 ? hasard(2, 6) : hasard(2, 4)
            return [`${a}${exposant(e)}`, a ** e]
        },
        () => { const r = hasard(2, 20); return [`√${r * r}`, r] },
        () => {
            const x = relatif(10), a = hasard(2, 9), b = relatif(20)
            return [`${a}x ${b < 0 ? MOINS : '+'} ${Math.abs(b)} = ${signe(a * x + b)}`, x, 'x = ']
        },
        () => { const a = relatif(12), b = relatif(12); return [`${nombre(a)} × ${nombre(b)}`, a * b] },
    ],
}

export default function calculMental(racine, config) {
    const DUREE = 60
    const generateurs = CALCULS[config.variante] ?? CALCULS['niveau-1']

    const accueil = () => {
        racine.replaceChildren()
        const bloc = el('div', 'flex flex-col items-center gap-3 text-center')
        bloc.append(el('p', 'text-intertitre font-semibold', 'Prêt ? Une minute pour un maximum de calculs justes.'))
        if (config.meilleur !== null) bloc.append(el('p', 'text-courant text-texte-2', `Votre record : ${pluriel(config.meilleur, config.unite)}.`))
        const commencer = bouton('Commencer')
        commencer.addEventListener('click', partie)
        bloc.append(commencer)
        racine.append(bloc)
    }

    const partie = () => {
        racine.replaceChildren()
        let justes = 0
        let proposes = 0
        let saisie = ''
        let attendu = 0
        const debut = Date.now()

        const entete = el('div', 'flex w-full max-w-sm items-center justify-between text-courant font-semibold')
        const temps = el('span', 'tabular-nums', '1:00')
        const compte = el('span', 'tabular-nums', 'Justes : 0')
        entete.append(temps, compte)
        const question = el('p', 'text-titre leading-9 font-bold tabular-nums text-center')
        question.setAttribute('aria-live', 'polite')
        const reponse = el('p', 'flex min-h-14 w-full max-w-sm items-center justify-center rounded-champ border border-trait-fort bg-fond px-3 text-chiffre font-semibold tabular-nums')
        const retour = el('p', 'min-h-6 text-courant font-semibold')
        retour.setAttribute('role', 'status')

        const pave = el('div', 'grid w-full max-w-sm grid-cols-3 gap-2')
        const touche = (texte, action, variante = 'secondaire') => {
            const b = bouton(texte, variante)
            b.classList.add('min-h-14', 'text-intertitre')
            b.addEventListener('click', action)
            return b
        }
        for (const chiffre of ['1', '2', '3', '4', '5', '6', '7', '8', '9']) pave.append(touche(chiffre, () => taper(chiffre)))
        pave.append(touche(MOINS, () => taper('-')), touche('0', () => taper('0')), touche('Effacer', () => effacer()))
        const valider = touche('Valider', () => verifier(), 'principal')
        valider.classList.add('col-span-3')
        pave.append(valider)

        let prefixe = ''
        const afficher = () => { reponse.textContent = `${prefixe}${saisie.replace('-', MOINS)}` || '\u00a0' }
        const suivant = () => {
            const [texte, resultat, avant = ''] = choix(generateurs)()
            question.textContent = `${texte}${avant ? '' : ' = ?'}`
            attendu = resultat
            prefixe = avant
            saisie = ''
            proposes++
            afficher()
        }
        const taper = (caractere) => {
            if (caractere === '-') saisie = saisie.startsWith('-') ? saisie.slice(1) : `-${saisie}`
            else if (saisie.replace('-', '').length < 8) saisie += caractere
            afficher()
        }
        const effacer = () => { saisie = saisie.slice(0, -1); afficher() }
        const verifier = () => {
            if (saisie === '' || saisie === '-') return
            if (Number(saisie) === attendu) {
                justes++
                compte.textContent = `Justes : ${justes}`
                retour.textContent = 'Juste !'
                retour.className = 'min-h-6 text-courant font-semibold text-succes'
            } else {
                retour.textContent = `Non : ${question.textContent.replace(' = ?', '')}${prefixe ? ', ' : ' = '}${prefixe}${String(attendu).replace('-', MOINS)}`
                retour.className = 'min-h-6 text-courant font-semibold text-erreur'
            }
            suivant()
        }
        const clavier = (evenement) => {
            if (/^[0-9]$/.test(evenement.key)) taper(evenement.key)
            else if (evenement.key === '-' || evenement.key === MOINS) taper('-')
            else if (evenement.key === 'Backspace') effacer()
            else if (evenement.key === 'Enter') verifier()
            else return
            evenement.preventDefault()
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
                    titre: pluriel(justes, config.unite),
                    detail: `${pluriel(proposes - 1, ['réponse donnée', 'réponses données'])} en une minute.`,
                    config,
                    score: justes,
                    duree: secondesDepuis(debut),
                    rejouer: partie,
                })
            }
        }, 200)

        racine.append(entete, question, reponse, retour, pave)
        suivant()
    }

    accueil()
}
