// Lecteur PDF de la bibliothèque (décision du client du 06/12/2026 : tout se lit dans la plateforme).
// Un smartphone n'affiche pas un PDF dans une page : PDF.js le dessine, page par page, à la largeur
// de l'écran. Ce module n'est chargé qu'à l'ouverture d'un PDF (import dynamique), et seules les pages
// proches de l'écran sont dessinées puis libérées, pour qu'un manuel de 300 pages tienne en mémoire
// sur un petit téléphone. Le fichier arrive par morceaux (en-tête Range) : la première page s'affiche
// sans attendre la fin du téléchargement.
import { getDocument, GlobalWorkerOptions } from 'pdfjs-dist/legacy/build/pdf.min.mjs'
import urlTravailleur from 'pdfjs-dist/legacy/build/pdf.worker.min.mjs?url'

GlobalWorkerOptions.workerSrc = urlTravailleur

// Polices standard, décodeurs des scans (JBIG2, JPEG 2000) et profils de couleur : copiés dans
// public/build/pdfjs par vite.config.js, servis par le serveur de Vite en développement.
const dossierRessources = import.meta.env.DEV ? '/node_modules/pdfjs-dist/' : '../pdfjs/'
const ressources = new URL(dossierRessources, import.meta.url).href

const ZOOM_MINIMUM = 0.5
const ZOOM_MAXIMUM = 3
const PAS_ZOOM = 0.25

// Lecteurs en service. Pas d'attribut dans la page : au retour arrière, Livewire (wire:navigate)
// restaure une copie du HTML, pages dessinées comprises, que le lecteur doit pouvoir reprendre.
const montes = new WeakSet()

export function monterLecteurPdf(racine) {
    if (montes.has(racine)) return () => {}
    montes.add(racine)

    const element = (nom) => racine.querySelector(`[data-${nom}]`)
    const zonePages = element('pages')
    const barre = element('barre')
    const etat = element('etat')
    const compteur = element('compteur')
    const affichageZoom = element('valeur-zoom')
    const boutons = {
        moins: element('zoom-moins'),
        plus: element('zoom-plus'),
        largeur: element('ajuster'),
        pleinEcran: element('plein-ecran'),
    }

    let documentPdf = null
    let largeurPage1 = 1
    let hauteurPage1 = 1.414
    let zoom = 1
    let largeurConnue = 0
    let pages = []
    let observateur = null
    let arrete = false
    let image = 0

    // Repartir d'une page vierge (copie restaurée par le retour arrière).
    zonePages.querySelectorAll('[data-numero]').forEach((cadre) => cadre.remove())
    barre.hidden = true
    etat.hidden = false
    etat.textContent = 'Chargement du document…'
    delete etat.dataset.ton

    const signaler = (message, ton = 'erreur') => {
        etat.hidden = false
        etat.textContent = message
        etat.dataset.ton = ton
    }

    // Échelle « largeur de la page » × zoom choisi.
    const echelle = () => {
        const disponible = Math.max(240, zonePages.clientWidth - 24)

        return (disponible / largeurPage1) * zoom
    }

    const liberer = (page) => {
        page.tache?.cancel()
        page.tache = null
        page.toile.width = 0
        page.toile.height = 0
        page.etat = 'vide'
    }

    const dessiner = async (page) => {
        if (page.etat !== 'vide' || !documentPdf) return
        page.etat = 'en-cours'
        try {
            const pagePdf = await documentPdf.getPage(page.numero)
            const vue = pagePdf.getViewport({ scale: echelle() })
            // Taille réelle de la page (une page en paysage au milieu d'un document en portrait).
            page.cadre.style.width = `${Math.floor(vue.width)}px`
            page.cadre.style.height = `${Math.floor(vue.height)}px`
            const densite = Math.min(window.devicePixelRatio || 1, 2)
            page.toile.width = Math.floor(vue.width * densite)
            page.toile.height = Math.floor(vue.height * densite)
            page.tache = pagePdf.render({
                canvas: page.toile,
                viewport: vue,
                transform: densite !== 1 ? [densite, 0, 0, densite, 0, 0] : null,
            })
            await page.tache.promise
            page.tache = null
            page.etat = 'dessinee'
        } catch (erreur) {
            if (erreur?.name === 'RenderingCancelledException') return
            page.etat = 'vide'
        }
    }

    const mettreEnPage = () => {
        observateur?.disconnect()
        pages.forEach(liberer)
        const facteur = echelle()
        const largeur = Math.floor(largeurPage1 * facteur)
        const hauteur = Math.floor(hauteurPage1 * facteur)
        pages.forEach((page) => {
            page.cadre.style.width = `${largeur}px`
            page.cadre.style.height = `${hauteur}px`
        })
        affichageZoom.textContent = `${Math.round(zoom * 100)} %`
        boutons.moins.disabled = zoom <= ZOOM_MINIMUM
        boutons.plus.disabled = zoom >= ZOOM_MAXIMUM
        largeurConnue = zonePages.clientWidth
        // Pages dessinées à l'approche de l'écran, libérées loin de lui.
        observateur = new IntersectionObserver((entrees) => {
            entrees.forEach((entree) => {
                const page = pages[Number(entree.target.dataset.numero) - 1]
                if (entree.isIntersecting) dessiner(page)
                else liberer(page)
            })
        }, { root: zonePages, rootMargin: '1200px 0px' })
        pages.forEach((page) => observateur.observe(page.cadre))
    }

    const changerZoom = (nouveau) => {
        const avant = zonePages.scrollTop / Math.max(1, zonePages.scrollHeight)
        zoom = Math.min(ZOOM_MAXIMUM, Math.max(ZOOM_MINIMUM, nouveau))
        mettreEnPage()
        zonePages.scrollTop = avant * zonePages.scrollHeight
    }

    // Numéro de la page au milieu de la zone de lecture.
    const suivrePage = () => {
        if (image) return
        image = requestAnimationFrame(() => {
            image = 0
            const milieu = zonePages.getBoundingClientRect().top + zonePages.clientHeight / 2
            const courante = pages.find((page) => page.cadre.getBoundingClientRect().bottom >= milieu) ?? pages[pages.length - 1]
            if (courante) compteur.textContent = `Page ${courante.numero} sur ${pages.length}`
        })
    }

    const redimensionnement = new ResizeObserver(() => {
        if (documentPdf && Math.abs(zonePages.clientWidth - largeurConnue) > 40) mettreEnPage()
    })

    const ecouteurs = [
        [boutons.moins, 'click', () => changerZoom(zoom - PAS_ZOOM)],
        [boutons.plus, 'click', () => changerZoom(zoom + PAS_ZOOM)],
        [boutons.largeur, 'click', () => changerZoom(1)],
        [boutons.pleinEcran, 'click', () => (document.fullscreenElement ? document.exitFullscreen() : racine.requestFullscreen?.())],
        [zonePages, 'scroll', suivrePage],
    ]

    const chargement = getDocument({
        url: racine.dataset.lecteurPdf,
        isEvalSupported: false,
        // Morceaux de 512 ko : chaque morceau est une requête au serveur de l'établissement.
        rangeChunkSize: 512 * 1024,
        enableXfa: false,
        standardFontDataUrl: `${ressources}standard_fonts/`,
        cMapUrl: `${ressources}cmaps/`,
        cMapPacked: true,
        wasmUrl: `${ressources}wasm/`,
        iccUrl: `${ressources}iccs/`,
    })

    chargement.promise
        .then(async (pdf) => {
            if (arrete) return
            documentPdf = pdf
            const premiere = (await pdf.getPage(1)).getViewport({ scale: 1 })
            largeurPage1 = premiere.width
            hauteurPage1 = premiere.height
            for (let numero = 1; numero <= pdf.numPages; numero++) {
                const cadre = document.createElement('div')
                cadre.dataset.numero = String(numero)
                cadre.className = 'relative mx-auto bg-white shadow-[0_1px_3px_rgb(23_28_38/0.12)]'
                const toile = document.createElement('canvas')
                toile.className = 'block size-full'
                toile.setAttribute('role', 'img')
                toile.setAttribute('aria-label', `Page ${numero} sur ${pdf.numPages}`)
                cadre.append(toile)
                zonePages.append(cadre)
                pages.push({ numero, cadre, toile, etat: 'vide', tache: null })
            }
            etat.hidden = true
            barre.hidden = false
            boutons.pleinEcran.hidden = !document.fullscreenEnabled
            ecouteurs.forEach(([cible, evenement, action]) => cible.addEventListener(evenement, action, { passive: true }))
            redimensionnement.observe(zonePages)
            mettreEnPage()
            suivrePage()
        })
        .catch((erreur) => {
            if (arrete) return
            signaler(erreur?.name === 'PasswordException'
                ? 'Ce PDF est protégé par un mot de passe : il ne s’affiche pas ici. Téléchargez-le pour l’ouvrir.'
                : 'Ce document ne s’affiche pas ici. Téléchargez-le pour le lire, ou signalez-le à la bibliothèque.')
        })

    return () => {
        arrete = true
        montes.delete(racine)
        observateur?.disconnect()
        redimensionnement.disconnect()
        if (image) cancelAnimationFrame(image)
        ecouteurs.forEach(([cible, evenement, action]) => cible.removeEventListener(evenement, action))
        pages.forEach(liberer)
        chargement.destroy()
    }
}
