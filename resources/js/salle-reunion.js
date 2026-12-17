// Salle d'une réunion en ligne (SalleReunionController), sur le modèle de TalentSys Supérieur :
// Jitsi Meet intégré à la page (JaaS ou serveur de l'établissement), ou ouvert dans un nouvel
// onglet (meet.jit.si, autre plateforme). L'entrée dans la salle est signalée au serveur
// (présence), puis toutes les 10 minutes : la session reste ouverte pendant une longue réunion.

const jetonCsrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? ''

function signaler(url) {
    return fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        keepalive: true,
        headers: { 'X-CSRF-TOKEN': jetonCsrf(), Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    }).catch(() => {})
}

let minuterie = null

function suivrePresence(url) {
    if (minuterie !== null || !url) {
        return
    }
    signaler(url)
    minuterie = setInterval(() => signaler(url), 10 * 60 * 1000)
}

function afficherErreur(texte) {
    document.getElementById('salle-chargement')?.classList.add('hidden')
    const erreur = document.getElementById('salle-erreur')
    if (erreur) {
        erreur.querySelector('[data-texte]').textContent = texte
        erreur.classList.remove('hidden')
        erreur.classList.add('flex')
    }
}

function monter(zone) {
    const { domaine, salle, jeton, nom, sujet, connexion, retour } = zone.dataset
    const chargement = document.getElementById('salle-chargement')

    const demarrer = () => {
        if (typeof window.JitsiMeetExternalAPI === 'undefined') {
            afficherErreur('Le service de visioconférence ne s’est pas chargé. Rechargez la page.')
            return
        }
        try {
            const api = new window.JitsiMeetExternalAPI(domaine, {
                roomName: salle,
                jwt: jeton || undefined,
                parentNode: zone,
                width: '100%',
                height: '100%',
                lang: 'fr',
                userInfo: { displayName: nom },
                configOverwrite: { prejoinPageEnabled: true, defaultLanguage: 'fr', subject: sujet, disableDeepLinking: true },
            })
            api.addEventListener('videoConferenceJoined', () => {
                chargement?.classList.add('hidden')
                suivrePresence(connexion)
            })
            // Bouton « Raccrocher » de Jitsi : retour à l'espace d'où l'on vient.
            api.addEventListener('readyToClose', () => {
                window.location.href = retour
            })
            setTimeout(() => chargement?.classList.add('hidden'), 8000)
        } catch (erreur) {
            afficherErreur(erreur?.message || 'La salle de réunion n’a pas pu s’ouvrir. Rechargez la page.')
        }
    }

    const script = document.createElement('script')
    script.src = `https://${domaine}/external_api.js`
    script.async = true
    script.onload = demarrer
    script.onerror = () =>
        afficherErreur(
            `Impossible de joindre le service de visioconférence (${domaine}). Vérifiez la connexion à internet, ou désactivez un bloqueur de publicités pour ce site.`,
        )
    document.head.appendChild(script)
}

function demarrer() {
    const zone = document.getElementById('salle-reunion')
    if (zone) {
        monter(zone)
    }
    // Salle dans un nouvel onglet : la présence est notée au clic sur « Ouvrir la réunion ».
    document.querySelectorAll('[data-ouvrir-salle]').forEach((lien) => {
        lien.addEventListener('click', () => suivrePresence(lien.dataset.connexion))
    })
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', demarrer)
} else {
    demarrer()
}
