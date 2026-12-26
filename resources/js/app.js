// Livewire 4 et son Alpine.js sont intégrés au bundle : nos composants Alpine sont
// enregistrés avant le démarrage, sans dépendre de l'ordre de chargement des scripts.
import { Livewire, Alpine } from '../../vendor/livewire/livewire/dist/livewire.esm'
import { attacherMentions } from './forum-mentions'

window.Alpine = Alpine

{
    // Notifications : en bas à gauche, 6 secondes (design system, « Notifications »).
    window.Alpine.data('notifications', (initiales = []) => ({
        liste: [],
        init() {
            initiales.forEach((n) => this.ajouter(n))
        },
        ajouter(notification) {
            const id = Date.now() + Math.random()
            this.liste.push({ id, ton: 'succes', ...notification })
            // UX-07 : une action annulable reste affichée le temps de l'annulation (10 s).
            const duree = notification.annulation ? notification.annulation.secondes * 1000 : 6000
            setTimeout(() => this.retirer(id), duree)
        },
        annuler(n) {
            this.retirer(n.id)
            window.Livewire.find(n.annulation.composant)?.call('annuler', n.annulation.jeton)
        },
        retirer(id) {
            this.liste = this.liste.filter((n) => n.id !== id)
        },
    }))

    // Forum (lot 2) : suggestions « @ » de la zone d'écriture, membres du groupe lus une fois sur le serveur.
    window.Alpine.data('mentionsForum', () => ({
        init() {
            attacherMentions(this.$refs.texte, this.$refs.suggestions, this.$refs.suggestion, () => this.$wire.mentionnables())
        },
    }))

    // Grilles de saisie (programme, plus tard notes) : Entrée passe à la ligne suivante, même colonne.
    window.Alpine.data('grille', () => ({
        suivante(evenement) {
            const champ = evenement.target
            const suivant = this.$root.querySelector(
                `[data-ligne="${Number(champ.dataset.ligne) + 1}"][data-colonne="${champ.dataset.colonne}"]:not(:disabled)`,
            )
            if (suivant) {
                suivant.focus()
                suivant.select()
            } else {
                champ.blur()
            }
        },
    }))

    // Saisie des notes (P-ENS-1, CA-EVA-01) : chaque note part dès qu'on quitte la case, dans
    // l'ordre de saisie. Sans réseau, elle reste en file sur ce poste (localStorage) et repart
    // seule au retour de la connexion ; une colonne copiée depuis Excel se colle en une fois.
    // La source (écran, colonne collée, hors connexion) accompagne chaque envoi : elle entre
    // dans l'historique des notes (S1-02). « modifiees » : notes qui ont un historique visible.
    window.Alpine.data('grilleNotes', (evaluationId, modifiees = []) => ({
        cle: `talensys-notes-${evaluationId}`,
        modifiees: Object.fromEntries(modifiees.map((id) => [id, true])),
        etats: {},
        messages: {},
        attente: {},
        // S2-03 : contenu de chaque case (« a », « d », « 12 »…) et valeur d'avant un appui sur « Abs. » ou « Disp. ».
        codes: {},
        avant: {},
        file: Promise.resolve(),
        minuteur: null,
        init() {
            this.$root.querySelectorAll('[data-inscription]').forEach((champ) => {
                this.codes[champ.dataset.inscription] = champ.value
            })
            try {
                this.attente = JSON.parse(localStorage.getItem(this.cle) || '{}')
            } catch (e) {
                this.attente = {}
            }
            Object.entries(this.attente).forEach(([id, valeur]) => {
                this.etats[id] = 'attente'
                this.codes[id] = valeur
                const champ = this.champ(id)
                if (champ) champ.value = valeur
            })
            this.renvoyerSiReseau = () => this.renvoyer()
            window.addEventListener('online', this.renvoyerSiReseau)
            this.minuteur = setInterval(() => this.renvoyer(), 15000)
            this.renvoyer()
        },
        destroy() {
            clearInterval(this.minuteur)
            window.removeEventListener('online', this.renvoyerSiReseau)
        },
        get nbAttente() {
            return Object.keys(this.attente).length
        },
        champ(id) {
            return this.$root.querySelector(`[data-inscription="${id}"]`)
        },
        memoriser() {
            localStorage.setItem(this.cle, JSON.stringify(this.attente))
        },
        enregistrer(id, valeur, source = 'ecran') {
            this.etats[id] = 'envoi'
            this.codes[id] = valeur
            delete this.messages[id]
            this.file = this.file.then(() => this.$wire.enregistrerNote(Number(id), valeur, source).then((reponse) => {
                delete this.attente[id]
                this.memoriser()
                if (reponse && reponse.ok) {
                    this.etats[id] = 'ok'
                    if (reponse.modifiee) this.modifiees[id] = true
                    const champ = this.champ(id)
                    if (champ && document.activeElement !== champ) {
                        champ.value = reponse.affichage
                        champ.dataset.initiale = reponse.affichage
                    }
                    if (!champ || document.activeElement !== champ) this.codes[id] = reponse.affichage
                } else {
                    this.etats[id] = 'erreur'
                    this.messages[id] = reponse ? reponse.message : 'Note refusée.'
                }
            }).catch(() => {
                // Réseau coupé ou session expirée : la note attend sur ce poste.
                this.attente[id] = valeur
                this.memoriser()
                this.etats[id] = 'attente'
            }))
            return this.file
        },
        renvoyer() {
            if (!navigator.onLine) return
            Object.entries(this.attente).forEach(([id, valeur]) => {
                if (this.etats[id] !== 'envoi') this.enregistrer(id, valeur, 'hors_connexion')
            })
        },
        // « a » ou « d » d'un appui ; un second appui rend ce que la case contenait avant.
        basculer(id, code) {
            const champ = this.champ(id)
            if (!champ || champ.disabled) return
            let valeur
            if (this.estEtat(id, code)) {
                valeur = this.avant[id] ?? ''
                delete this.avant[id]
            } else {
                this.avant[id] = champ.value
                valeur = code
            }
            champ.value = valeur
            champ.dataset.initiale = valeur
            this.enregistrer(String(id), valeur)
        },
        estEtat(id, code) {
            const valeur = String(this.codes[id] ?? '').trim().toLowerCase()
            return code === 'a' ? ['a', 'abs', 'aj'].includes(valeur) : ['d', 'disp'].includes(valeur)
        },
        libelleEtat(id) {
            const valeur = String(this.codes[id] ?? '').trim().toLowerCase()
            return { a: 'Absent', abs: 'Absent', aj: 'Absent justifié', d: 'Dispensé', disp: 'Dispensé' }[valeur] ?? ''
        },
        quitter(evenement) {
            const champ = evenement.target
            if (champ.dataset.initiale !== champ.value) {
                champ.dataset.initiale = champ.value
                this.enregistrer(champ.dataset.inscription, champ.value)
            }
        },
        suivante(evenement) {
            this.quitter(evenement)
            const champ = evenement.target
            // Ligne suivante qui a une case (un élève dispensé de la matière n'en a pas).
            const suivant = [...this.$root.querySelectorAll('[data-ligne]:not(:disabled)')].find((c) => Number(c.dataset.ligne) > Number(champ.dataset.ligne))
            if (suivant) {
                suivant.focus()
                suivant.select()
            } else {
                champ.blur()
            }
        },
        coller(evenement) {
            const texte = (evenement.clipboardData || window.clipboardData).getData('text')
            const valeurs = texte.replace(/\r/g, '').split('\n').map((ligne) => ligne.split('\t')[0].trim())
            if (valeurs.length > 1 && valeurs[valeurs.length - 1] === '') valeurs.pop()
            if (valeurs.length <= 1) return
            evenement.preventDefault()
            const depart = Number(evenement.target.dataset.ligne)
            valeurs.forEach((valeur, i) => {
                const champ = this.$root.querySelector(`[data-ligne="${depart + i}"]`)
                if (!champ || champ.disabled) return
                champ.value = valeur
                champ.dataset.initiale = valeur
                this.enregistrer(champ.dataset.inscription, valeur, 'collage')
            })
        },
    }))

    // Photo d'élève (ELV-02) : fichier ou webcam, cadrage par glisser et zoom, envoi en 480 × 600.
    window.Alpine.data('photoEleve', () => ({
        image: null,
        echelle: 1,
        min: 1,
        x: 0,
        y: 0,
        glisse: null,
        flux: null,
        camera: false,
        erreur: '',
        charger(fichier) {
            if (!fichier) return
            if (fichier.size > 8 * 1024 * 1024) {
                this.erreur = 'Photo trop lourde : 8 Mo au plus.'
                return
            }
            this.ouvrir(URL.createObjectURL(fichier))
        },
        ouvrir(adresse) {
            const image = new Image()
            image.onload = () => {
                this.image = image
                this.erreur = ''
                this.$nextTick(() => {
                    const toile = this.$refs.toile
                    this.min = Math.max(toile.width / image.width, toile.height / image.height)
                    this.echelle = this.min
                    this.x = (toile.width - image.width * this.echelle) / 2
                    this.y = (toile.height - image.height * this.echelle) / 2
                    this.dessiner()
                })
            }
            image.onerror = () => (this.erreur = 'Cette image ne peut pas être lue : choisissez une photo JPEG, PNG ou WebP.')
            image.src = adresse
        },
        dessiner() {
            const toile = this.$refs.toile
            const contexte = toile.getContext('2d')
            contexte.fillStyle = '#ffffff'
            contexte.fillRect(0, 0, toile.width, toile.height)
            if (this.image) {
                contexte.drawImage(this.image, this.x, this.y, this.image.width * this.echelle, this.image.height * this.echelle)
            }
        },
        borner() {
            const toile = this.$refs.toile
            this.x = Math.min(0, Math.max(toile.width - this.image.width * this.echelle, this.x))
            this.y = Math.min(0, Math.max(toile.height - this.image.height * this.echelle, this.y))
        },
        zoomer(valeur) {
            if (!this.image) return
            const toile = this.$refs.toile
            const ratio = valeur / this.echelle
            this.x = toile.width / 2 - (toile.width / 2 - this.x) * ratio
            this.y = toile.height / 2 - (toile.height / 2 - this.y) * ratio
            this.echelle = valeur
            this.borner()
            this.dessiner()
        },
        debut(evenement) {
            if (!this.image) return
            evenement.target.setPointerCapture(evenement.pointerId)
            this.glisse = { x: evenement.clientX, y: evenement.clientY }
        },
        deplacer(evenement) {
            if (!this.glisse) return
            // La toile fait 480 px mais s'affiche sur 240 px : les déplacements sont mis à l'échelle.
            const facteur = this.$refs.toile.width / this.$refs.toile.getBoundingClientRect().width
            this.x += (evenement.clientX - this.glisse.x) * facteur
            this.y += (evenement.clientY - this.glisse.y) * facteur
            this.glisse = { x: evenement.clientX, y: evenement.clientY }
            this.borner()
            this.dessiner()
        },
        fin() {
            this.glisse = null
        },
        async demarrerCamera() {
            if (!navigator.mediaDevices?.getUserMedia) {
                this.erreur = "La webcam n'est utilisable qu'en HTTPS ou sur le poste serveur : choisissez un fichier."
                return
            }
            try {
                this.flux = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user' } })
                this.camera = true
                this.erreur = ''
                this.$nextTick(() => {
                    this.$refs.video.srcObject = this.flux
                    this.$refs.video.play()
                })
            } catch {
                this.erreur = "La webcam n'est pas accessible : autorisez-la dans le navigateur, ou choisissez un fichier."
            }
        },
        capturer() {
            const video = this.$refs.video
            const toile = document.createElement('canvas')
            toile.width = video.videoWidth
            toile.height = video.videoHeight
            toile.getContext('2d').drawImage(video, 0, 0)
            this.arreterCamera()
            this.ouvrir(toile.toDataURL('image/jpeg', 0.92))
        },
        arreterCamera() {
            this.flux?.getTracks().forEach((piste) => piste.stop())
            this.flux = null
            this.camera = false
        },
        async enregistrer() {
            if (!this.image) {
                this.erreur = "Choisissez d'abord une photo."
                return
            }
            await this.$wire.enregistrerPhoto(this.$refs.toile.toDataURL('image/jpeg', 0.9))
        },
        destroy() {
            this.arreterCamera()
        },
    }))

    // Appel (P-ENS-2) : tous présents par défaut ; un toucher fait passer à absent, puis en
    // retard, puis présent. Tout part en une seule requête à la validation (CA-VIE-01).
    window.Alpine.data('appel', (initial) => ({
        etats: initial.etats,
        minutes: initial.minutes,
        envoi: false,
        basculer(id) {
            const suivant = { present: 'absent', absent: 'retard', retard: 'present' }
            this.etats[id] = suivant[this.etats[id]] ?? 'absent'
            if (this.etats[id] === 'retard' && !this.minutes[id]) this.minutes[id] = 10
        },
        compte(etat) {
            return Object.values(this.etats).filter((e) => e === etat).length
        },
        async valider() {
            if (this.envoi) return
            this.envoi = true
            const saisies = {}
            for (const [id, statut] of Object.entries(this.etats)) saisies[id] = { statut, minutes: this.minutes[id] ?? null }
            try {
                await this.$wire.valider(saisies)
            } finally {
                this.envoi = false
            }
        },
    }))

    // Lecture du QR de la carte scolaire avec l'appareil photo (VIE-10), sans bibliothèque :
    // l'API BarcodeDetector du navigateur (Chrome sur Android). Sinon, on cherche par le nom.
    window.Alpine.data('lecteurQr', () => ({
        disponible: 'BarcodeDetector' in window && !!navigator.mediaDevices,
        actif: false,
        flux: null,
        minuterie: null,
        async demarrer() {
            if (!this.disponible) return
            try {
                this.flux = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } })
            } catch {
                this.$dispatch('notifier', { ton: 'erreur', message: 'La caméra n’est pas accessible : cherchez l’élève par son nom.' })
                return
            }
            this.actif = true
            await this.$nextTick()
            const video = this.$refs.video
            video.srcObject = this.flux
            await video.play()
            const detecteur = new window.BarcodeDetector({ formats: ['qr_code'] })
            const lire = async () => {
                if (!this.actif) return
                try {
                    const codes = await detecteur.detect(video)
                    if (codes.length > 0) {
                        const valeur = codes[0].rawValue
                        this.arreter()
                        this.$wire.scanner(valeur)
                        return
                    }
                } catch {
                    // Image illisible : on réessaie.
                }
                this.minuterie = setTimeout(lire, 250)
            }
            lire()
        },
        arreter() {
            this.actif = false
            clearTimeout(this.minuterie)
            this.flux?.getTracks().forEach((piste) => piste.stop())
            this.flux = null
        },
        destroy() {
            this.arreter()
        },
    }))

    // Copie d'un mot de passe temporaire, avec repli sur la sélection du texte.
    window.Alpine.data('copiable', () => ({
        copie: false,
        async copier(texte, element) {
            try {
                await navigator.clipboard.writeText(texte)
                this.copie = true
                setTimeout(() => (this.copie = false), 2000)
            } catch {
                const plage = document.createRange()
                plage.selectNodeContents(element)
                window.getSelection().removeAllRanges()
                window.getSelection().addRange(plage)
            }
        },
    }))
}

// Tout cocher / tout décocher (demande du 23/12/2026, composant x-ui.tout-cocher) : les cases actives de la zone
// [data-cases] la plus proche (ou celles du sélecteur donné), cliquées une à une comme par la personne : wire:model,
// wire:click et x-model suivent, et Livewire envoie le tout en une requête.
// La case d'en-tête d'un tableau dit l'état des lignes : toutes cochées, une partie (à moitié), aucune.
window.Alpine.data('toutCocher', (selecteur = 'input[type="checkbox"]') => ({
    tout: false,
    partiel: false,
    init() {
        this.zone = this.$el.closest('[data-cases]')
        this.zone?.addEventListener('change', () => this.recalculer())
        this.recalculer()
    },
    cases() {
        return this.zone ? [...this.zone.querySelectorAll(selecteur)].filter((c) => c.type === 'checkbox' && !c.disabled && !c.hasAttribute('data-tout-cocher')) : []
    },
    recalculer() {
        this.$nextTick(() => {
            const cases = this.cases()
            const cochees = cases.filter((c) => c.checked).length
            this.tout = cases.length > 0 && cochees === cases.length
            this.partiel = cochees > 0 && cochees < cases.length
        })
    },
    cocher(etat) {
        this.cases().forEach((c) => {
            if (c.checked !== etat) c.click()
        })
        this.recalculer()
    },
}))
// Après chaque mise à jour d'un écran Livewire, les cases d'en-tête relisent l'état des lignes.
Livewire.hook('morphed', () => setTimeout(() => window.dispatchEvent(new CustomEvent('cases-recalculer')), 0))

// Grille de correction d'une rédaction (lot 3 du 23/12/2026) : cocher un critère met dans « Points » la
// somme des critères cochés (en centièmes, sans erreur d'arrondi), que l'enseignant peut ensuite changer.
window.Alpine.data('grilleDeCorrection', (question) => ({
    additionner() {
        let centiemes = 0
        this.$el.querySelectorAll('input[data-points]:checked').forEach((c) => {
            centiemes += Math.round(parseFloat(c.dataset.points) * 100)
        })
        this.$wire.set('pointsDonnes.' + question, String(centiemes / 100).replace('.', ','), false)
    },
}))

// Commentaires en un clic : le commentaire choisi s'ajoute à la suite de ce qui est déjà écrit.
window.Alpine.data('commentairesProposes', (question) => ({
    ajouter(texte) {
        const actuel = String(this.$wire.get('commentaires.' + question) ?? '').trim()
        this.$wire.set('commentaires.' + question, actuel === '' ? texte : actuel + ' ' + texte, false)
    },
}))

// Lecteur PDF de la bibliothèque : PDF.js n'est téléchargé qu'à l'ouverture d'un PDF.
window.Alpine.data('lecteurPdf', () => ({
    arreter: null,
    init() {
        import('./lecteur-pdf.js').then(({ monterLecteurPdf }) => {
            this.arreter = monterLecteurPdf(this.$el)
        })
    },
    destroy() {
        this.arreter?.()
    },
}))

// Session expirée (419) : message en français à la place du message anglais de Livewire.
{
    let dejaSignale = false
    Livewire.interceptRequest(({ onError }) => {
        onError(({ response, preventDefault }) => {
            if (response.status !== 419) return
            preventDefault()
            if (dejaSignale) return
            dejaSignale = true
            if (window.confirm('Votre session a expiré après une longue inactivité.\nRecharger la page pour continuer ?')) {
                window.location.reload()
            }
        })
    })
}

Livewire.start()
