@props(['nom', 'taille' => 'size-5'])
{{-- Jeu d'icônes interne (trait 1,6 px, grille 20 px) : navigation et actions uniquement. --}}
<svg {{ $attributes->merge(['class' => $taille.' shrink-0']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($nom)
        @case('accueil')<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/>@break
        @case('reglages')<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>@break
        @case('utilisateurs')<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.6 3.4-5.5 6.5-5.5s5.7 1.9 6.5 5.5"/><path d="M16 4.8a3.5 3.5 0 0 1 0 6.4"/><path d="M18.5 14.8c1.6.8 2.6 2.6 3 5.2"/>@break
        @case('sauvegarde')<path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M4 17v3h16v-3"/>@break
        @case('journal')<path d="M7 3h7l5 5v13H7z"/><path d="M14 3v5h5"/><path d="M10 13h6M10 17h6"/>@break
        @case('recherche')<circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/>@break
        @case('fermer')<path d="M6 6l12 12M18 6 6 18"/>@break
        @case('plus')<path d="M12 5v14M5 12h14"/>@break
        @case('valider')<path d="m5 12.5 4.5 4.5L19 7.5"/>@break
        @case('alerte')<path d="M12 4 2.8 19.5h18.4z"/><path d="M12 10v4.5"/><path d="M12 17.2v.3"/>@break
        @case('chevron-bas')<path d="m6 9 6 6 6-6"/>@break
        @case('chevron-haut')<path d="m6 15 6-6 6 6"/>@break
        @case('eleves')<circle cx="12" cy="7.5" r="3.5"/><path d="M5 20c1-3.8 3.7-6 7-6s6 2.2 7 6"/>@break
        @case('inscription')<path d="M7 3h7l5 5v13H7z"/><path d="M14 3v5h5"/><path d="M13 12v6M10 15h6"/>@break
        @case('classes')<rect x="3" y="4" width="18" height="12" rx="1.5"/><path d="M7 9h6M7 12h4"/><path d="M8 20h8M12 16v4"/>@break
        @case('frais')<rect x="2.5" y="6" width="19" height="12" rx="1.5"/><circle cx="12" cy="12" r="2.5"/><path d="M6 9.5v5M18 9.5v5"/>@break
        @case('depenses')<path d="M12 3v18"/><path d="M16.5 7H10a3 3 0 0 0 0 6h4a3 3 0 0 1 0 6H7"/>@break
        @case('rapports')<path d="M4 20V11M10 20V5M16 20v-6M2.5 20h19"/>@break
        @case('chevron-droite')<path d="m9 6 6 6-6 6"/>@break
        @case('deconnexion')<path d="M15 4h4v16h-4"/><path d="M10 8l-4 4 4 4"/><path d="M6 12h10"/>@break
        @case('cle')<circle cx="8" cy="15" r="4"/><path d="m11 12 9-9M17 6l3 3M14 9l2 2"/>@break
        @case('copier')<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V5a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h3"/>@break
        @case('chargement')<path d="M20 12a8 8 0 1 1-8-8"/>@break
        @case('livre')<path d="M12 7c-2-1.5-4.5-2-7-2v12c2.5 0 5 .5 7 2 2-1.5 4.5-2 7-2V5c-2.5 0-5 .5-7 2z"/><path d="M12 7v12"/>@break
        @case('calendrier')<rect x="3" y="5" width="18" height="16" rx="1.5"/><path d="M3 10h18M8 3v4M16 3v4"/><path d="M7 14h3M14 14h3M7 17.5h3"/>@break
    @endswitch
</svg>
