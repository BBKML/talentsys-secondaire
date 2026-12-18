// Compte à rebours d'une interrogation en ligne (portail des familles, demande du 18/12/2026) : le
// temps restant vient du serveur (pas de l'horloge du téléphone) ; à zéro, la copie part d'elle-même
// avec ce qui est écrit. Sans JavaScript, la page donne l'heure de fin et l'élève rend sa copie avec
// le bouton ; le serveur refuse toute copie arrivée après la fin (et quelques minutes de grâce).
document.querySelectorAll('[data-chrono]').forEach((racine) => {
    const formulaire = document.getElementById(racine.dataset.formulaire)
    const affichage = racine.querySelector('[data-chrono-affichage]')
    const annonce = racine.querySelector('[data-chrono-annonce]')
    const fin = Date.now() + Number(racine.dataset.reste) * 1000
    let envoye = false
    const annoncees = new Set()

    formulaire?.addEventListener('submit', () => { envoye = true })

    const deuxChiffres = (n) => String(n).padStart(2, '0')
    const tic = () => {
        const reste = Math.max(0, Math.round((fin - Date.now()) / 1000))
        const heures = Math.floor(reste / 3600)
        const minutes = Math.floor((reste % 3600) / 60)
        const secondes = reste % 60
        affichage.textContent = heures > 0 ? `${heures}:${deuxChiffres(minutes)}:${deuxChiffres(secondes)}` : `${deuxChiffres(minutes)}:${deuxChiffres(secondes)}`
        racine.classList.toggle('text-erreur', reste <= 300)
        for (const seuil of [300, 60]) {
            if (reste <= seuil && reste > 0 && !annoncees.has(seuil)) {
                annoncees.add(seuil)
                if (annonce) annonce.textContent = seuil === 300 ? 'Il reste 5 minutes.' : 'Il reste 1 minute : votre copie partira d’elle-même à la fin.'
            }
        }
        if (reste === 0 && formulaire && !envoye) {
            envoye = true
            if (annonce) annonce.textContent = 'Temps écoulé : votre copie est envoyée.'
            formulaire.submit()
            return
        }
        if (reste > 0) setTimeout(tic, 1000)
    }
    tic()
})
