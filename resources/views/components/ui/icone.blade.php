@props(['nom', 'taille' => 'size-5'])
{{-- Jeu d'icônes interne (trait 1,6 px, grille 20 px) : navigation et actions uniquement. --}}
<svg {{ $attributes->merge(['class' => $taille.' shrink-0']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($nom)
        @case('accueil')<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/>@break
        @case('reglages')<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>@break
        @case('utilisateurs')<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.6 3.4-5.5 6.5-5.5s5.7 1.9 6.5 5.5"/><path d="M16 4.8a3.5 3.5 0 0 1 0 6.4"/><path d="M18.5 14.8c1.6.8 2.6 2.6 3 5.2"/>@break
        @case('journal')<path d="M7 3h7l5 5v13H7z"/><path d="M14 3v5h5"/><path d="M10 13h6M10 17h6"/>@break
        @case('recherche')<circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/>@break
        @case('agrandir')<path d="M14 4h6v6M20 4l-7 7M10 20H4v-6M4 20l7-7"/>@break
        @case('reduire')<path d="M13 5v6h6M20 4l-7 7M11 19v-6H5M4 20l7-7"/>@break
        @case('fermer')<path d="M6 6l12 12M18 6 6 18"/>@break
        @case('plus')<path d="M12 5v14M5 12h14"/>@break
        @case('valider')<path d="m5 12.5 4.5 4.5L19 7.5"/>@break
        @case('echeancier')<path d="m3.5 6.5 1.5 1.5 2.5-3M3.5 13l1.5 1.5 2.5-3"/><circle cx="5.5" cy="19" r="1.3"/><path d="M11 6.5h9.5M11 13h9.5M11 19h9.5"/>@break
        @case('alerte')<path d="M12 4 2.8 19.5h18.4z"/><path d="M12 10v4.5"/><path d="M12 17.2v.3"/>@break
        @case('chevron-bas')<path d="m6 9 6 6 6-6"/>@break
        @case('chevron-haut')<path d="m6 15 6-6 6 6"/>@break
        @case('eleves')<circle cx="12" cy="7.5" r="3.5"/><path d="M5 20c1-3.8 3.7-6 7-6s6 2.2 7 6"/>@break
        @case('inscription')<path d="M7 3h7l5 5v13H7z"/><path d="M14 3v5h5"/><path d="M13 12v6M10 15h6"/>@break
        @case('preinscription')<path d="M3 13v6h18v-6h-5l-1.5 2.5h-5L8 13z"/><path d="M6 13V4h12v9"/><path d="M9.5 8h5"/>@break
        @case('classes')<rect x="3" y="4" width="18" height="12" rx="1.5"/><path d="M7 9h6M7 12h4"/><path d="M8 20h8M12 16v4"/>@break
        @case('frais')<rect x="2.5" y="6" width="19" height="12" rx="1.5"/><circle cx="12" cy="12" r="2.5"/><path d="M6 9.5v5M18 9.5v5"/>@break
        @case('recettes')<path d="M12 3v11"/><path d="m7.5 9.5 4.5 4.5 4.5-4.5"/><path d="M3.5 14v5.5h17V14"/>@break
        @case('depenses')<path d="M12 3v18"/><path d="M16.5 7H10a3 3 0 0 0 0 6h4a3 3 0 0 1 0 6H7"/>@break
        @case('rapports')<path d="M4 20V11M10 20V5M16 20v-6M2.5 20h19"/>@break
        @case('chevron-gauche')<path d="m15 6-6 6 6 6"/>@break
        @case('video')<rect x="2.5" y="6" width="13" height="12" rx="1.5"/><path d="m15.5 10.5 6-3.5v10l-6-3.5"/>@break
        @case('son')<path d="M4 9.5h3.5L12 5.5v13l-4.5-4H4z"/><path d="M15.5 9a4 4 0 0 1 0 6M18 6.5a7.5 7.5 0 0 1 0 11"/>@break
        @case('image')<rect x="3" y="4.5" width="18" height="15" rx="1.5"/><circle cx="9" cy="10" r="1.8"/><path d="m21 16-5-5-8.5 8.5"/>@break
        @case('lien')<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>@break
        @case('chevron-droite')<path d="m9 6 6 6-6 6"/>@break
        @case('deconnexion')<path d="M15 4h4v16h-4"/><path d="M10 8l-4 4 4 4"/><path d="M6 12h10"/>@break
        @case('cle')<circle cx="8" cy="15" r="4"/><path d="m11 12 9-9M17 6l3 3M14 9l2 2"/>@break
        @case('copier')<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V5a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h3"/>@break
        @case('chargement')<path d="M20 12a8 8 0 1 1-8-8"/>@break
        @case('livre')<path d="M12 7c-2-1.5-4.5-2-7-2v12c2.5 0 5 .5 7 2 2-1.5 4.5-2 7-2V5c-2.5 0-5 .5-7 2z"/><path d="M12 7v12"/>@break
        @case('calendrier')<rect x="3" y="5" width="18" height="16" rx="1.5"/><path d="M3 10h18M8 3v4M16 3v4"/><path d="M7 14h3M14 14h3M7 17.5h3"/>@break
        @case('message')<path d="M4 19.5 5.3 15A8 8 0 1 1 8.8 18.6z"/><path d="M9 10.5h6M9 13.5h4"/>@break
        @case('appel')<path d="M9 3.5h6v3H9z"/><path d="M9 5H6v16h12V5h-3"/><path d="m9 13.5 2 2 4-4"/>@break
        @case('soleil')<circle cx="12" cy="12" r="4"/><path d="M12 2.5v2M12 19.5v2M2.5 12h2M19.5 12h2M5.3 5.3l1.4 1.4M17.3 17.3l1.4 1.4M5.3 18.7l1.4-1.4M17.3 6.7l1.4-1.4"/>@break
        @case('sante')<path d="M12 20s-7.5-4.4-7.5-10A4.3 4.3 0 0 1 12 7.4 4.3 4.3 0 0 1 19.5 10c0 5.6-7.5 10-7.5 10z"/><path d="M12 10.5v4.5M9.75 12.75h4.5"/>@break
        @case('conseil')<circle cx="12" cy="7.5" r="3"/><circle cx="5" cy="10" r="2.2"/><circle cx="19" cy="10" r="2.2"/><path d="M7 20c.5-3 2.5-5 5-5s4.5 2 5 5"/><path d="M2.5 18.5c.3-2 1.3-3.3 2.8-3.6M21.5 18.5c-.3-2-1.3-3.3-2.8-3.6"/>@break
        @case('groupe')<path d="M3 21h18"/><path d="M5 21V8l6-4v17"/><path d="M11 21V10l8 3v8"/><path d="M8 10v.01M8 14v.01M15 15.5v.01M15 18.5v.01"/>@break
        @case('boite')<path d="M3.5 7.5 12 3l8.5 4.5v9L12 21l-8.5-4.5z"/><path d="M3.5 7.5 12 12l8.5-4.5M12 12v9"/>@break
        @case('crayon')<path d="M4 20h4L19 9a2.8 2.8 0 0 0-4-4L4 16z"/><path d="m13.5 6.5 4 4"/>@break
        @case('menu')<rect x="4" y="4" width="6.5" height="6.5" rx="1.5"/><rect x="13.5" y="4" width="6.5" height="6.5" rx="1.5"/><rect x="4" y="13.5" width="6.5" height="6.5" rx="1.5"/><rect x="13.5" y="13.5" width="6.5" height="6.5" rx="1.5"/>@break
        @case('aide')<circle cx="12" cy="12" r="8.5"/><path d="M9.7 9.5a2.4 2.4 0 1 1 3.3 2.2c-.6.3-1 .8-1 1.5v.6"/><path d="M12 16.8v.01"/>@break
        {{-- Page de connexion (maquette du 20/12/2026). --}}
        @case('bouclier-profil')<path d="M12 3 5 6v5.5c0 4.3 2.9 8 7 9.5 4.1-1.5 7-5.2 7-9.5V6z"/><circle cx="12" cy="10" r="2.2"/><path d="M8.6 16a3.6 3.6 0 0 1 6.8 0"/>@break
        @case('entrer')<path d="M14 4h4a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1h-4"/><path d="M10 8l4 4-4 4"/><path d="M4 12h10"/>@break
        @case('oeil')<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="2.8"/>@break
        @case('oeil-barre')<path d="M4 4l16 16"/><path d="M9.9 5.8A9.6 9.6 0 0 1 12 5.5c6 0 9.5 6.5 9.5 6.5a16.5 16.5 0 0 1-2.6 3.4M6.4 7.4C3.9 9.2 2.5 12 2.5 12S6 18.5 12 18.5c1.6 0 3-.4 4.2-1"/><path d="M10 10a2.8 2.8 0 0 0 4 4"/>@break
        @case('info')<circle cx="12" cy="12" r="9"/><path d="M12 11v5.5"/><path d="M12 7.6v.4"/>@break
        @case('toque')<path d="M2.5 9 12 4.5 21.5 9 12 13.5z"/><path d="M6.5 11v4.2c0 1.6 2.5 2.8 5.5 2.8s5.5-1.2 5.5-2.8V11"/><path d="M21.5 9v5.5"/>@break
        @case('bouclier')<path d="M12 3 5 6v5.5c0 4.3 2.9 8 7 9.5 4.1-1.5 7-5.2 7-9.5V6z"/><path d="m9 12 2 2 4-4"/>@break
        {{-- Icônes propres à chaque module (refonte UX : une icône par écran du menu). --}}
        @case('caisse')<rect x="3" y="6.5" width="18" height="11" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6.5 9.5v5M17.5 9.5v5"/>@break
        @case('document')<path d="M7 3h7l5 5v13H7z"/><path d="M14 3v5h5"/><path d="M10 13.5l1.8 1.8 3.4-3.6"/>@break
        {{-- Certificat : une page et son sceau (rubrique « Documents » du portail, lot 4 du 24/12/2026). --}}
        @case('certificat')<path d="M14 3H6v18h7"/><path d="M14 3l5 5v4"/><path d="M9 9h5M9 12.5h3"/><circle cx="17.5" cy="16" r="2.5"/><path d="m16.2 18.2-.7 3.3 2-1 2 1-.7-3.3"/>@break
        @case('annonce')<path d="M4 10v4h3l7 4V6L7 10z"/><path d="M17.5 9.5a3.5 3.5 0 0 1 0 5"/>@break
        @case('courrier')<rect x="3" y="5.5" width="18" height="13" rx="2"/><path d="m3.5 7 8.5 6 8.5-6"/>@break
        @case('horloge')<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>@break
        {{-- Réunions en ligne (« Mes réunions », « Rejoindre la réunion ») : une caméra. --}}
        @case('visio')<rect x="2.5" y="6.5" width="13" height="11" rx="2"/><path d="m15.5 10.5 6-3.5v10l-6-3.5"/>@break
        @case('reunion')<circle cx="7" cy="9" r="2.5"/><circle cx="17" cy="9" r="2.5"/><path d="M2.5 18c.5-2.6 2.2-4 4.5-4s4 1.4 4.5 4M12.5 18c.5-2.6 2.2-4 4.5-4s4 1.4 4.5 4"/>@break
        @case('bourse')<path d="M2.5 9.5 12 5l9.5 4.5L12 14z"/><path d="M6.5 11.5V16c1.5 1.5 3.3 2.2 5.5 2.2s4-.7 5.5-2.2v-4.5"/>@break
        @case('balance')<path d="M12 4v16M7 20h10M5 7h14"/><path d="m5 7-2.5 6a2.5 2.5 0 0 0 5 0zM19 7l-2.5 6a2.5 2.5 0 0 0 5 0z"/>@break
        @case('echange')<path d="M4 8h13l-3.5-3.5M20 16H7l3.5 3.5"/>@break
        @case('etoile')<path d="m12 3.5 2.6 5.4 5.9.8-4.3 4.1 1 5.8L12 16.9l-5.2 2.7 1-5.8-4.3-4.1 5.9-.8z"/>@break
        @case('cle-acces')<circle cx="8" cy="15" r="4"/><path d="m11 12 8.5-8.5M16.5 6.5l2.5 2.5M14 9l2 2"/>@break
        @case('badge')<circle cx="12" cy="9" r="5"/><path d="m8.5 13 -1.5 7.5 5-2.5 5 2.5-1.5-7.5"/>@break
        @case('liste')<path d="M9 6.5h11M9 12h11M9 17.5h11"/><path d="m3.5 6.5 1 1 2-2M3.5 12l1 1 2-2M3.5 17.5l1 1 2-2"/>@break
        @case('tarif')<path d="M3.5 12.5V4.5a1 1 0 0 1 1-1h8l8 8-9 9z"/><circle cx="8.5" cy="8.5" r="1.5"/>@break
        @case('telecharger')<path d="M12 4v11"/><path d="m7.5 10.5 4.5 4.5 4.5-4.5"/><path d="M4.5 19.5h15"/>@break
        @case('imprimer')<path d="M7 9V3.5h10V9"/><rect x="3.5" y="9" width="17" height="8" rx="2"/><path d="M7 14h10v6.5H7z"/>@break
        @case('telephone')<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2"/>@break
        @case('hausse')<path d="m4 17 6-6 4 4 6-7"/><path d="M15 8h5v5"/>@break
        @case('baisse')<path d="m4 7 6 6 4-4 6 7"/><path d="M15 16h5v-5"/>@break
        @case('filtre')<path d="M4 6h16M7 12h10M10 18h4"/>@break
        @case('profil')<circle cx="12" cy="8" r="4"/><path d="M4 21c.9-4 4-6.5 8-6.5s7.1 2.5 8 6.5"/>@break
        @case('appareil-photo')<path d="M4 8h3l2-3h6l2 3h3v12H4z"/><circle cx="12" cy="13.5" r="3.5"/>@break
        @case('bibliotheque')<path d="M4 4h4v16H4zM10 4h4v16h-4z"/><path d="m16 5.2 3.6-1 3 15.5-3.6 1z"/>@break
        @case('lecture')<path d="M8 5.5v13l10.5-6.5z"/>@break
        @case('drapeau')<path d="M5.5 21V3.5"/><path d="M5.5 4.5h12l-2.5 4.5 2.5 4.5h-12"/>@break
        @case('historique')<path d="M4 12a8 8 0 1 0 2.3-5.6"/><path d="M4 4.5v4h4"/><path d="M12 8v4.2l2.8 1.8"/>@break
        @case('grille')<rect x="3.5" y="4.5" width="17" height="15" rx="1.5"/><path d="M3.5 9.5h17M3.5 14.5h17M9 9.5v10M14.5 9.5v10"/>@break
        @case('ma-classe')<rect x="3" y="4" width="18" height="12" rx="1.5"/><circle cx="12" cy="8.3" r="1.8"/><path d="M8.8 13c.6-1.4 1.8-2.2 3.2-2.2s2.6.8 3.2 2.2"/><path d="M8 20h8M12 16v4"/>@break
        @case('parents')<circle cx="8" cy="7.5" r="3.2"/><circle cx="16.5" cy="8.5" r="2.6"/><path d="M2.5 20c.5-4 2.6-6 5.5-6s5 2 5.5 6"/><path d="M15 14.2c3.4-.5 5.9 1.5 6.5 5.8"/>@break
        @case('personnel')<rect x="4" y="5" width="16" height="15.5" rx="1.5"/><path d="M9.5 5V3h5v2"/><circle cx="12" cy="11" r="2.3"/><path d="M8 17.5c.6-2.2 2-3.2 4-3.2s3.4 1 4 3.2"/>@break
        @case('affectation')<circle cx="7" cy="7" r="3"/><path d="M2.5 16c.4-3 2-4.5 4.5-4.5"/><path d="M11 17h9.5M17 13.5l3.5 3.5-3.5 3.5"/><path d="M13.5 6h7"/>@break
        @case('programme')<path d="M4 4.5h16v15H4z"/><path d="M4 9.5h16M10 4.5v15"/><path d="M13 13h4M13 16h4"/>@break
        @case('contrat')<path d="M6 3h8l4 4v5M6 3v18h5"/><path d="M14 3v4h4M9 11h5M9 14.5h3"/><path d="m14 20.5.6-2.6 4.6-4.6 2 2-4.6 4.6z"/>@break
        @case('grade')<path d="m5 9.5 7-4 7 4M5 14l7-4 7 4M5 18.5l7-4 7 4"/>@break
        @case('conge')<path d="M3 20.5h18M12 20.5V9"/><path d="M4 11.5a8.2 8.2 0 0 1 16 0z"/><path d="M12 3.2V5"/>@break
        @case('portefeuille')<path d="M17 6.5V4.8a1 1 0 0 0-1.3-1L5 6.5"/><rect x="3.5" y="6.5" width="17" height="13" rx="1.5"/><path d="M20.5 11H17a2 2 0 0 0 0 4h3.5"/>@break
        @case('cahier')<rect x="6" y="3.5" width="13.5" height="17" rx="1.5"/><path d="M4 7.5h4M4 12h4M4 16.5h4"/><path d="M11 8.5h5.5M11 12h5.5"/>@break
        @case('cahier-vise')<rect x="6" y="3.5" width="13.5" height="17" rx="1.5"/><path d="M4 7.5h4M4 12h4M4 16.5h4"/><path d="m10.5 12 2.2 2.2 4-4.2"/>@break
        @case('progression')<circle cx="12" cy="12" r="8.5"/><path d="M12 3.5V12h8.5"/>@break
        @case('podium')<path d="M9 20V5.5h6V20"/><path d="M9 11H3.5v9M15 14h5.5v6"/><path d="M2.5 20h19"/>@break
        @case('ministere')<path d="M3 9 12 4l9 5z"/><path d="M5.5 9v8M10 9v8M14 9v8M18.5 9v8"/><path d="M3.5 17h17M2.5 20.5h19"/>@break
        @case('role')<rect x="3" y="5" width="18" height="14" rx="1.5"/><circle cx="8.5" cy="10.5" r="2"/><path d="M5.5 15.5c.5-1.4 1.6-2.2 3-2.2s2.5.8 3 2.2"/><path d="M14 10h4M14 13.5h4"/>@break
        @case('renouveler')<path d="M19.5 10.5A7.8 7.8 0 0 0 5.6 7.2L4 9"/><path d="M4 4.5V9h4.5"/><path d="M4.5 13.5a7.8 7.8 0 0 0 13.9 3.3L20 15"/><path d="M20 19.5V15h-4.5"/>@break
        @case('cadenas')<rect x="5" y="10.5" width="14" height="10" rx="1.5"/><path d="M8 10.5V7.5a4 4 0 0 1 8 0v3"/><path d="M12 14.5v2"/>@break
        @case('moins')<path d="M5 12h14"/>@break
        {{-- Forum (demande du 18/12/2026) : deux bulles de conversation, distinctes de « message » (une bulle). --}}
        @case('envoyer')<path d="M20.5 3.5 10 14"/><path d="M20.5 3.5 14 20.5l-4-6.5-6.5-4z"/>@break
        @case('discussion')<path d="M3.5 14.5 4.5 11A6.5 6.5 0 1 1 7.8 13.9z"/><path d="M10.5 17.2a6.5 6.5 0 0 0 6 2.6l3.7 1.2-1-3.5a6.5 6.5 0 0 0-3.4-9.2"/>@break
        {{-- Bulle et combiné de WhatsApp (tracé des icônes Tabler, licence MIT), pour les liens wa.me. --}}
        @case('whatsapp')<path d="M3 21l1.65-3.8a9 9 0 1 1 3.4 2.9L3 21"/><path d="M9 10a.5.5 0 0 0 1 0V9a.5.5 0 0 0-1 0v1a5 5 0 0 0 5 5h1a.5.5 0 0 0 0-1h-1a.5.5 0 0 0 0 1"/>@break
        @case('jeu')<path d="M7 7.5h10a4.5 4.5 0 0 1 4.5 4.5v1.5a3 3 0 0 1-5.3 1.9L15 13.5H9l-1.2 1.9a3 3 0 0 1-5.3-1.9V12A4.5 4.5 0 0 1 7 7.5z"/><path d="M8 10v3M6.5 11.5h3"/><path d="M15.5 11h.01M17.5 12.5h.01"/>@break
    @endswitch
</svg>
