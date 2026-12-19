// Suggestions « @ » du forum (lot 2), communes à l'écran du personnel et au portail élève : dès qu'on
// tape « @ » puis le début d'un nom, la liste propose les membres du groupe ; Entrée, Tab ou un clic
// insère « @Prénom Nom ». Flèches haut et bas pour choisir, Échap pour fermer. Sans ce script, on tape
// le nom à la main : le serveur retrouve les personnes citées.
//
// champ : la zone de texte ; liste : le <ul> des suggestions ; modele : <template> d'une suggestion
// (éléments [data-nom] et [data-role]) ; charger : fonction qui rend la liste des membres
// [{ id, nom, role }] (appelée une fois, au premier « @ »).

const sansAccents = (texte) => texte.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()

const MAXIMUM = 6

export function attacherMentions(champ, liste, modele, charger) {
    if (!champ || !liste || !modele) {
        return
    }
    let membres = null
    let chargement = null
    let choix = []
    let actif = 0
    let debut = -1

    const fermer = () => {
        liste.hidden = true
        liste.replaceChildren()
        choix = []
        debut = -1
        champ.setAttribute('aria-expanded', 'false')
        champ.removeAttribute('aria-activedescendant')
    }

    const inserer = (membre) => {
        const fin = champ.selectionStart
        const texte = `@${membre.nom} `
        champ.value = champ.value.slice(0, debut) + texte + champ.value.slice(fin)
        const position = debut + texte.length
        champ.setSelectionRange(position, position)
        // wire:model (écran du personnel) lit la valeur à l'événement « input ».
        champ.dispatchEvent(new Event('input', { bubbles: true }))
        fermer()
        champ.focus()
    }

    const afficher = () => {
        liste.replaceChildren(...choix.map((membre, rang) => {
            const element = modele.content.firstElementChild.cloneNode(true)
            element.id = `${liste.id}-${rang}`
            element.setAttribute('aria-selected', rang === actif ? 'true' : 'false')
            element.querySelector('[data-nom]').textContent = membre.nom
            element.querySelector('[data-role]').textContent = membre.role
            element.addEventListener('mousedown', (evenement) => {
                evenement.preventDefault()
                inserer(membre)
            })
            return element
        }))
        liste.hidden = choix.length === 0
        champ.setAttribute('aria-expanded', choix.length > 0 ? 'true' : 'false')
        if (choix.length > 0) {
            champ.setAttribute('aria-activedescendant', `${liste.id}-${actif}`)
        } else {
            champ.removeAttribute('aria-activedescendant')
        }
    }

    const chercher = async () => {
        const avant = champ.value.slice(0, champ.selectionStart ?? 0)
        const trouve = /(^|\s)@([\p{L}' -]{0,30})$/u.exec(avant)
        if (!trouve) {
            fermer()
            return
        }
        debut = avant.length - trouve[2].length - 1
        if (membres === null) {
            chargement ??= Promise.resolve(charger()).then((reponse) => { membres = Array.isArray(reponse) ? reponse : [] }).catch(() => { membres = [] })
            await chargement
        }
        const cherche = sansAccents(trouve[2].trim())
        choix = membres.filter((membre) => {
            const nom = sansAccents(membre.nom)
            return cherche === '' || nom.startsWith(cherche) || nom.split(/[\s'-]+/).some((mot) => mot.startsWith(cherche))
        }).slice(0, MAXIMUM)
        actif = 0
        afficher()
    }

    champ.setAttribute('aria-autocomplete', 'list')
    champ.setAttribute('aria-controls', liste.id)
    champ.setAttribute('aria-expanded', 'false')
    champ.addEventListener('input', (evenement) => {
        if (evenement.isTrusted) {
            chercher()
        }
    })
    champ.addEventListener('blur', () => window.setTimeout(fermer, 150))

    // Phase de capture : quand la liste est ouverte, Entrée choisit un nom au lieu d'envoyer le message.
    const conteneur = champ.form ?? champ.parentElement
    conteneur.addEventListener('keydown', (evenement) => {
        if (evenement.target !== champ || liste.hidden || choix.length === 0) {
            return
        }
        if (evenement.key === 'ArrowDown' || evenement.key === 'ArrowUp') {
            actif = (actif + (evenement.key === 'ArrowDown' ? 1 : choix.length - 1)) % choix.length
            afficher()
        } else if (evenement.key === 'Enter' || evenement.key === 'Tab') {
            inserer(choix[actif])
        } else if (evenement.key === 'Escape') {
            fermer()
        } else {
            return
        }
        evenement.preventDefault()
        evenement.stopPropagation()
    }, true)
}
