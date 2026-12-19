// Forum du portail élève (demande du 18/12/2026). La page marche sans ce script (formulaire, « Actualiser ») ;
// il ajoute deux choses : la conversation se met à jour toute seule (une petite demande toutes les six
// secondes, seulement quand la page est visible, réponse vide si rien n'a changé) et le message part sans
// recharger la page. La conversation est une colonne inversée : défilement 0 = tout en bas.
// Lot 2 : suggestions « @ » des membres du groupe dans la zone d'écriture (conversation et page d'une question).

import { attacherMentions } from './forum-mentions';

const ecriture = document.querySelector('form[data-mentions]');
if (ecriture) {
    attacherMentions(
        ecriture.querySelector('textarea'),
        ecriture.querySelector('[data-forum-suggestions]'),
        ecriture.querySelector('template[data-forum-suggestion]'),
        () => fetch(ecriture.dataset.mentions, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then((reponse) => (reponse.ok ? reponse.json() : [])),
    );
}

const fil = document.querySelector('[data-forum-fil]');
const contenu = fil?.querySelector('[data-forum-contenu]');

if (fil && contenu) {
    let revision = fil.dataset.revision ?? '';
    const ecriture = fil.dataset.ecriture ?? '1';
    let enCours = false;
    const enBas = () => Math.abs(fil.scrollTop) < 120;
    const descendre = () => { fil.scrollTop = 0; };

    const actualiser = async (force = false) => {
        if (enCours || document.hidden) {
            return;
        }
        // Un signalement en cours de saisie ne disparaît pas sous les doigts de l'élève.
        if (!force && (contenu.querySelector('details[open]') || contenu.contains(document.activeElement))) {
            return;
        }
        enCours = true;
        try {
            const adresse = new URL(fil.dataset.adresse, window.location.href);
            adresse.searchParams.set('depuis', revision);
            const reponse = await fetch(adresse, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' }, credentials: 'same-origin', cache: 'no-store' });
            if (reponse.status === 200) {
                if ((reponse.headers.get('X-Forum-Ecriture') ?? ecriture) !== ecriture) {
                    window.location.reload();
                    return;
                }
                const etaitEnBas = enBas();
                contenu.innerHTML = await reponse.text();
                revision = reponse.headers.get('X-Forum-Revision') ?? revision;
                if (etaitEnBas || force) {
                    descendre();
                }
            } else if ([401, 403, 404, 419].includes(reponse.status)) {
                window.clearInterval(minuterie);
            }
        } catch {
            // Réseau coupé : on réessaiera au prochain tour.
        } finally {
            enCours = false;
        }
    };

    const minuterie = window.setInterval(actualiser, 6000);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            actualiser();
        }
    });

    const formulaire = document.querySelector('[data-forum-envoi]');
    const erreur = formulaire?.querySelector('[data-forum-erreur]');
    const bouton = formulaire?.querySelector('[type="submit"]');
    const texte = formulaire?.querySelector('textarea');

    formulaire?.addEventListener('submit', async (evenement) => {
        evenement.preventDefault();
        bouton.disabled = true;
        erreur.hidden = true;
        try {
            const reponse = await fetch(formulaire.action, {
                method: 'POST',
                body: new FormData(formulaire),
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                credentials: 'same-origin',
            });
            if (reponse.ok) {
                // Question partie d'un cours en ligne : la page revient à la conversation ordinaire.
                if (formulaire.querySelector('input[type="hidden"][name="question"]')) {
                    window.location.assign(window.location.pathname);
                    return;
                }
                formulaire.reset();
                formulaire.querySelector('[data-forum-reponse]')?.remove();
                if (window.location.search.includes('repondre=')) {
                    window.history.replaceState(null, '', window.location.pathname);
                }
                await actualiser(true);
                texte?.focus();
            } else if (reponse.status === 422) {
                erreur.textContent = (await reponse.json()).message;
                erreur.hidden = false;
            } else if (reponse.status === 429) {
                erreur.textContent = 'Vous écrivez très vite : attendez une minute avant d’envoyer un autre message.';
                erreur.hidden = false;
            } else {
                // Session expirée, fichier trop lourd pour le serveur… : envoi classique, la page dira quoi faire.
                formulaire.submit();
            }
        } catch {
            formulaire.submit();
        } finally {
            bouton.disabled = false;
        }
    });

    // Sur ordinateur, Entrée envoie et Maj + Entrée va à la ligne (sur téléphone, Entrée va à la ligne).
    texte?.addEventListener('keydown', (evenement) => {
        if (evenement.key === 'Enter' && !evenement.shiftKey && window.matchMedia('(min-width: 1024px)').matches) {
            evenement.preventDefault();
            formulaire.requestSubmit();
        }
    });
}
