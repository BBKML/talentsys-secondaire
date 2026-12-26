@props(['jeu', 'taille' => 'size-16'])
{{-- Dessin d'un jeu éducatif (demande du 25/12/2026) : aplats sans contour, grille de 96, comme les
     illustrations des matières. Décoratif : le nom du jeu est toujours écrit à côté. --}}
@php
    $fonds = ['calcul-mental' => 'bg-matiere-bleu', 'paires' => 'bg-matiere-turquoise', 'awale' => 'bg-matiere-corail',
        'defi-chrono' => 'bg-matiere-violet', 'carte-muette' => 'bg-matiere-vert', 'dames' => 'bg-matiere-rose', 'echecs' => 'bg-matiere-bleu'];
@endphp
<svg {{ $attributes->merge(['class' => $taille.' shrink-0 rounded-champ '.($fonds[$jeu] ?? 'bg-discret')]) }} viewBox="0 0 96 96" aria-hidden="true">
    @switch($jeu)
        {{-- Ardoise et calcul. --}}
        @case('calcul-mental')
            <path fill="#aecbf2" d="M0 78h96v18H0z"/>
            <rect x="12" y="18" width="72" height="50" rx="6" fill="#1d428a"/>
            <rect x="17" y="23" width="62" height="40" rx="3" fill="#2552a8"/>
            <text x="48" y="45" text-anchor="middle" font-size="18" font-weight="700" fill="#ffffff">7×8</text>
            <text x="48" y="58" text-anchor="middle" font-size="11" font-weight="600" fill="#f5e7c9">= ?</text>
            <path fill="#e8bd7e" d="M62 70h18v5H62z"/>
            @break
        {{-- Deux cartes : l'une retournée, l'autre montre un symbole chimique. --}}
        @case('paires')
            <path fill="#a9ded9" d="M0 80h96v16H0z"/>
            <rect x="14" y="22" width="34" height="46" rx="5" fill="#1f6f6a" transform="rotate(-8 31 45)"/>
            <path fill="#5fb3ab" d="M24 34h14v4H24zM22 42h18v4H22zM24 50h14v4H24z" transform="rotate(-8 31 45)"/>
            <rect x="46" y="20" width="34" height="46" rx="5" fill="#ffffff" transform="rotate(7 63 43)"/>
            <text x="63" y="49" text-anchor="middle" font-size="17" font-weight="700" fill="#1f6f6a" transform="rotate(7 63 43)">Fe</text>
            @break
        {{-- Plateau d'awalé : deux rangées de six trous, des graines. --}}
        @case('awale')
            <path fill="#f6c3a5" d="M0 80h96v16H0z"/>
            <rect x="6" y="28" width="84" height="42" rx="12" fill="#a8690f"/>
            @foreach ([18, 30, 42, 54, 66, 78] as $x)
                <circle cx="{{ $x }}" cy="40" r="5" fill="#87530b"/>
                <circle cx="{{ $x }}" cy="58" r="5" fill="#87530b"/>
            @endforeach
            @foreach ([[17, 39], [19.5, 41.5], [41, 57], [43.5, 59], [42, 55], [65, 39.5], [67.5, 41], [77, 57.5], [79.5, 59]] as [$x, $y])
                <circle cx="{{ $x }}" cy="{{ $y }}" r="1.7" fill="#fbf5e9"/>
            @endforeach
            @break
        {{-- Chronomètre et bulle de question. --}}
        @case('defi-chrono')
            <path fill="#cfc2f2" d="M0 80h96v16H0z"/>
            <rect x="38" y="12" width="16" height="7" rx="2" fill="#4b33a0"/>
            <path fill="#4b33a0" d="M66 20l6 6-4 4-6-6z"/>
            <circle cx="46" cy="50" r="28" fill="#4b33a0"/>
            <circle cx="46" cy="50" r="22" fill="#ffffff"/>
            <path fill="#cfc2f2" d="M46 28a22 22 0 0 1 22 22H46z"/>
            <path fill="none" stroke="#4b33a0" stroke-width="3.5" stroke-linecap="round" d="M46 50V35M46 50l9 6"/>
            <circle cx="46" cy="50" r="3" fill="#4b33a0"/>
            <rect x="64" y="56" width="26" height="22" rx="6" fill="#f0762b"/>
            <path fill="#f0762b" d="M70 76l-2 8 9-8z"/>
            <text x="77" y="73" text-anchor="middle" font-size="16" font-weight="700" fill="#ffffff">?</text>
            @break
        {{-- L'Afrique, Madagascar et une punaise. --}}
        @case('carte-muette')
            <path fill="#b9e2c3" d="M0 82h96v14H0z"/>
            <path fill="#3f8f55" d="M30 12l14-1 6 5 8-2 6 1 4 11 6 10 10-2-6 14-6 10v8l-6 10-8 10-6 2-4-8-4-14v-10l-2-4h-8l-8-2-6-4-6-8 2-10 6-8z"/>
            <ellipse cx="78" cy="68" rx="3.5" ry="8" fill="#3f8f55" transform="rotate(15 78 68)"/>
            <path fill="#d0342c" d="M21 36a6 6 0 1 1 12 0c0 5-6 11-6 11s-6-6-6-11z"/>
            <circle cx="27" cy="36" r="2.2" fill="#ffffff"/>
            @break
        {{-- Coin d'un damier, des pions blancs et noirs sur les cases foncées, une dame. --}}
        @case('dames')
            <path fill="#f4c3cf" d="M0 80h96v16H0z"/>
            <rect x="10" y="14" width="76" height="62" rx="4" fill="#f7dbe2"/>
            @foreach ([[10, 14], [48, 14], [29, 29.5], [67, 29.5], [10, 45], [48, 45], [29, 60.5], [67, 60.5]] as [$x, $y])
                <rect x="{{ $x }}" y="{{ $y }}" width="19" height="15.5" fill="#b04a64"/>
            @endforeach
            @foreach ([[19.5, 21.75], [38.5, 37.25], [76.5, 37.25]] as [$x, $y])
                <circle cx="{{ $x }}" cy="{{ $y }}" r="6" fill="#3b2230"/>
            @endforeach
            @foreach ([[19.5, 52.75], [38.5, 68.25], [76.5, 68.25]] as [$x, $y])
                <circle cx="{{ $x }}" cy="{{ $y }}" r="6" fill="#ffffff"/>
            @endforeach
            <circle cx="57.5" cy="21.75" r="6" fill="#3b2230"/>
            <path fill="#f0c04a" d="M53 24.5l1-5 2 3 1.5-3.5 1.5 3.5 2-3 1 5z"/>
            @break
        {{-- Cavalier sur l'échiquier. --}}
        @case('echecs')
            <path fill="#aecbf2" d="M0 78h96v18H0z"/>
            @foreach ([[8, 78], [32, 78], [56, 78], [80, 78]] as [$x, $y])
                <rect x="{{ $x }}" y="{{ $y }}" width="12" height="9" fill="#8fb4e8"/>
                <rect x="{{ $x + 12 }}" y="{{ $y + 9 }}" width="12" height="9" fill="#8fb4e8"/>
            @endforeach
            <path fill="#1d428a" d="M30 74h36v-6c0-4-3-6-5-7 1-8 2-15 0-22-3-10-10-17-19-19l-3-6-4 7c-6 3-10 9-12 15l-1 7 5 4 7-4 5-1c-3 6-8 11-9 18-1 4-1 6 0 8-3 1-5 3-5 6z"/>
            <circle cx="38" cy="30" r="2.4" fill="#dfeafb"/>
            <rect x="26" y="70" width="44" height="6" rx="2" fill="#2552a8"/>
            <path fill="#2552a8" d="M47 23c7 3 11 10 12 18 1 7 0 13-1 20h3c2-7 3-14 1-21-2-8-7-14-15-17z"/>
            @break
    @endswitch
</svg>
