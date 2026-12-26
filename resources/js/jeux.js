// Jeux éducatifs du portail élève (demande du 25/12/2026). Le jeu tourne ici, dans le navigateur ; la
// partie terminée part au serveur (score et durée), qui la garde pour les records après des contrôles de
// vraisemblance. Aucun contenu n'est préparé par l'établissement : les calculs se fabriquent ici, les
// questions viennent des listes livrées (data-config), l'awalé, les dames et les échecs se jouent contre
// l'ordinateur ou contre un camarade de la classe (défi).
//
// Chaque jeu est un fichier de resources/js/jeux/, chargé seulement sur sa page : les échecs (chess.js) ne
// pèsent rien sur celle du calcul mental.
const JEUX = {
    'calcul-mental': () => import('./jeux/calcul.js'),
    paires: () => import('./jeux/paires.js'),
    'defi-chrono': () => import('./jeux/chrono.js'),
    'carte-muette': () => import('./jeux/carte.js'),
    awale: () => import('./jeux/awale.js'),
    dames: () => import('./jeux/dames.js'),
    echecs: () => import('./jeux/echecs.js'),
}

const echec = (racine) => {
    const message = document.createElement('p')
    message.className = 'text-center text-courant font-semibold text-erreur'
    message.textContent = 'Le jeu n’a pas pu se charger : vérifiez la connexion, puis rechargez la page.'
    racine.replaceChildren(message)
}

document.querySelectorAll('[data-jeu]').forEach(async (racine) => {
    const charger = JEUX[racine.dataset.jeu]
    if (!charger) return
    const config = JSON.parse(racine.dataset.config)
    try {
        const jeu = await charger()
        if (config.defi) {
            const { default: defi } = await import('./jeux/defi.js')
            defi(racine, config, jeu)
        } else {
            jeu.default(racine, config)
        }
    } catch (erreur) {
        echec(racine)
        throw erreur
    }
})

// Formulaires à confirmer (refuser un défi, abandonner une partie) : la page interdit le JavaScript écrit
// dans le HTML, la question est donc posée d'ici.
document.querySelectorAll('form[data-confirmer]').forEach((formulaire) => {
    formulaire.addEventListener('submit', (evenement) => {
        if (!window.confirm(formulaire.dataset.confirmer)) evenement.preventDefault()
    })
})
