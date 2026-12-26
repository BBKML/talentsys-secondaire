// Partie entre camarades (jeux éducatifs, lot 2 du 25/12/2026) : awalé, dames ou échecs, chacun sur son
// téléphone. La page rejoue les coups gardés par le serveur, envoie ceux de l'élève à son tour et demande
// toutes les 4 secondes (page visible seulement) si l'adversaire a joué. Le jeu (moteur et plateau) est
// le même que contre l'ordinateur : resources/js/jeux/<jeu>.js.
import { demander, el, ligneStatut } from './commun.js'

const INTERVALLE = 4000

export default function defi(racine, config, jeu) {
    const d = config.defi
    const { moteur } = jeu
    const noms = { moi: 'Vous', adversaire: d.adversaire, adversaireCourt: d.adversaire }
    let etat = moteur.initial()
    let nombre = 0
    let envoi = false

    // Rejoue des coups codés ; faux si l'un d'eux ne se lit pas (la page est alors rechargée ou arrêtée).
    const rejouer = (coups) => {
        let message = null
        for (const texte of coups) {
            const coup = moteur.decoder(etat, texte)
            if (coup === null) return false
            const avant = etat
            etat = moteur.jouer(etat, coup)
            message = moteur.trait(avant) === d.moi ? null : jeu.annonce(avant, etat, coup, false, noms)
            nombre++
        }
        return { message }
    }

    racine.replaceChildren()
    if (!rejouer(d.coups)) {
        racine.append(el('p', 'text-center text-courant font-semibold text-erreur', 'Cette partie n’a pas pu être relue : rechargez la page.'))
        return
    }
    const vue = jeu.vue({ moi: d.moi, noms })
    const statut = ligneStatut()
    const zone = el('div', 'flex w-full flex-col items-center gap-3')
    zone.append(vue.element, statut)
    racine.append(zone)

    const afficher = (message = null) => {
        const final = moteur.fin(etat)
        if (d.statut === 'propose') {
            vue.dessiner(etat, false)
            statut.textContent = d.moi === 0 ? `En attente de la réponse de ${d.adversaire}.` : `${d.adversaire} vous défie : acceptez le défi pour commencer.`
        } else if (d.statut !== 'en_cours' || final) {
            vue.dessiner(final?.etat ?? etat, false)
            statut.textContent = 'Partie terminée.'
        } else if (moteur.trait(etat) === d.moi) {
            vue.dessiner(etat, true)
            statut.textContent = message ? `${message} À vous.` : 'À vous de jouer.'
        } else {
            vue.dessiner(etat, false)
            statut.textContent = `${message ? `${message} ` : ''}Au tour de ${d.adversaire}…`
        }
    }

    vue.surCoup = async (coup) => {
        if (envoi || d.statut !== 'en_cours' || moteur.trait(etat) !== d.moi || moteur.fin(etat)) return
        const avant = etat
        const apres = moteur.jouer(etat, coup)
        const final = moteur.fin(apres)
        const fin = final ? (final.gagnant === null ? 'nul' : final.gagnant === 0 ? 'premier' : 'second') : null
        envoi = true
        vue.dessiner(apres, false)
        statut.textContent = 'Envoi du coup…'
        try {
            const reponse = await demander(d.jouer, config.jeton, { numero: nombre + 1, coup: moteur.coder(coup), fin })
            if (!reponse.ok) {
                statut.textContent = reponse.contenu.message || 'Le coup n’a pas pu partir : rechargez la page.'
                statut.className = 'min-h-6 text-center text-courant font-semibold text-erreur'
                setTimeout(() => window.location.reload(), 2500)
                return
            }
            etat = apres
            nombre++
            if (fin || reponse.contenu.statut !== 'en_cours') return window.location.reload()
            afficher(jeu.annonce(avant, apres, coup, true, noms))
        } catch {
            vue.dessiner(etat, true)
            statut.textContent = 'Le coup n’a pas pu partir : vérifiez la connexion, puis rejouez-le.'
        } finally {
            envoi = false
        }
    }

    const interroger = async () => {
        if (document.hidden || envoi) return
        try {
            const reponse = await demander(`${d.etat}?depuis=${nombre}`, config.jeton)
            if (!reponse.ok) return
            const { statut: nouveau, coups } = reponse.contenu
            if (coups.length > 0) {
                const relu = rejouer(coups)
                if (!relu) return window.location.reload()
                if (nouveau === d.statut) afficher(relu.message)
            }
            if (nouveau !== d.statut) window.location.reload()
        } catch {
            // Réseau coupé : on redemandera au prochain tour.
        }
    }

    afficher()
    if (d.statut === 'propose' || d.statut === 'en_cours') {
        setInterval(interroger, INTERVALLE)
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) interroger()
        })
    }
}
