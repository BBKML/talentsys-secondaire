@props(['dessin', 'fond' => 'bg-encre-50', 'taille' => 'size-16'])
{{--
    Vignette d'une leçon en ligne (demande du 21/12/2026) : un objet par leçon, dans l'univers de sa matière,
    choisi par VignetteLecon. Mêmes règles que x-ui.illustration-matiere : dessins maison, aplats, grille de
    96, décor seulement (le titre du cours est toujours écrit à côté).
--}}
<svg {{ $attributes->merge(['class' => $taille.' shrink-0 rounded-champ '.$fond]) }} viewBox="0 0 96 96" aria-hidden="true" data-vignette="{{ $dessin }}">
    <ellipse cx="48" cy="87" rx="30" ry="3.5" fill="#22304f" fill-opacity=".1"/>
    @switch($dessin)
        {{-- Langues et lettres. --}}
        @case('bulles')
            <path fill="#2f6bd0" d="M14 14h44a7 7 0 0 1 7 7v22a7 7 0 0 1-7 7H34L22 61V50h-8a7 7 0 0 1-7-7V21a7 7 0 0 1 7-7z"/><path fill="none" stroke="#fff" stroke-width="3.6" stroke-linecap="round" d="M18 27h36M18 37h18"/>
            <path fill="#f8c84e" d="M46 42h36a7 7 0 0 1 7 7v17a7 7 0 0 1-7 7h-4v10L66 73H46a7 7 0 0 1-7-7V49a7 7 0 0 1 7-7z"/><circle cx="54" cy="57.5" r="3" fill="#22304f"/><circle cx="64" cy="57.5" r="3" fill="#22304f"/><circle cx="74" cy="57.5" r="3" fill="#22304f"/>
            @break
        @case('abc')
            <rect x="19" y="58" width="28" height="28" rx="4" fill="#d0342c"/><rect x="49" y="58" width="28" height="28" rx="4" fill="#2f6bd0"/><rect x="34" y="28" width="28" height="28" rx="4" fill="#f3b63a"/>
            <path fill="none" stroke="#fff" stroke-width="3.6" stroke-linecap="round" stroke-linejoin="round" d="m26 80 7-16 7 16M28.5 75h9M58 64v16h6.5a4.5 4.5 0 0 0 0-9H58h5.5a3.5 3.5 0 0 0 0-7zM53.5 37.5a7.5 7.5 0 1 0 0 9"/>
            @break
        @case('cahier')
            <rect x="16" y="14" width="52" height="70" rx="5" fill="#2f6bd0"/><path fill="#fff" d="M25 18h39v62H25z"/><path fill="none" stroke="#c9d6ee" stroke-width="2.4" stroke-linecap="round" d="M32 30h26M32 39h26M32 48h26M32 57h16M32 66h12"/>
            <path fill="none" stroke="#22304f" stroke-width="3" stroke-linecap="round" d="M12 26h8M12 38h8M12 50h8M12 62h8M12 74h8"/>
            <g transform="rotate(38 68 56)"><path fill="#f8c84e" d="M62 28h12v42H62z"/><path fill="#f3b63a" d="M70 28h4v42h-4z"/><path fill="#fbeed8" d="M62 70h12l-6 13z"/><path fill="#22304f" d="M65.7 78h4.6L68 83z"/><path fill="#e2566b" d="M62 21h12v7H62z"/></g>
            @break
        @case('loupe')
            <rect x="14" y="12" width="50" height="68" rx="4" fill="#fff"/><path fill="none" stroke="#c9d6ee" stroke-width="3" stroke-linecap="round" d="M22 24h34M22 34h34M22 44h12M22 54h10M22 64h14"/>
            <path stroke="#a9713f" stroke-width="8" stroke-linecap="round" d="m72 68 12 14"/><circle cx="58" cy="52" r="19" fill="#dff0fb" stroke="#22304f" stroke-width="5"/><path fill="none" stroke="#2f6bd0" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" d="m50 61 8-18 8 18M53 55h10"/>
            @break
        @case('theatre')
            <path fill="#5f89d2" d="M46 12c13 5 28 5 41 0 2 28-5 46-20.5 51C51 58 44 40 46 12z"/><path fill="none" stroke="#fff" stroke-width="3.6" stroke-linecap="round" d="M55 33c3-3 6-3 8 0M70 33c3-3 6-3 8 0M59 53c4-6 11-6 15 0"/>
            <path fill="#f8c84e" d="M9 28c13 5 28 5 41 0 2 28-5 48-20.5 54C14 76 7 56 9 28z"/><path fill="#22304f" d="M17 55c8 5 17 5 25 0-1 10-6 15-12.5 15S18 65 17 55z"/><path fill="none" stroke="#22304f" stroke-width="3.6" stroke-linecap="round" d="M17 46c2-4 6-4 8 0M34 46c2-4 6-4 8 0"/>
            @break
        @case('lettre')
            <path fill="#b8405a" d="m12 42 36-26 36 26v42H12z"/><path fill="#fff" d="M22 12h52v52H22z"/><path fill="none" stroke="#c9d6ee" stroke-width="3" stroke-linecap="round" d="M30 23h36M30 32h36M30 41h22"/>
            <path fill="#e2566b" d="m12 42 36 25 36-25v40a4 4 0 0 1-4 4H16a4 4 0 0 1-4-4z"/><path fill="#ee7f90" d="m12 82 28-20.5 8 5.5 8-5.5L84 82a4 4 0 0 1-4 4H16a4 4 0 0 1-4-4z"/>
            @break
        {{-- Anglais. --}}
        @case('cabine')
            <path fill="#d0342c" d="M29 22h38v60H29z"/><path fill="#b3261f" d="M27 15c7-8 35-8 42 0v8H27zM25 80h46v7H25z"/><rect x="34" y="25" width="28" height="6" rx="1" fill="#fff"/>
            <path fill="#d9ecfc" d="M34 35h8v9h-8zM44 35h8v9h-8zM54 35h8v9h-8zM34 46h8v9h-8zM44 46h8v9h-8zM54 46h8v9h-8zM34 57h8v9h-8zM44 57h8v9h-8zM54 57h8v9h-8zM34 68h8v9h-8zM44 68h8v9h-8zM54 68h8v9h-8z"/>
            @break
        @case('the')
            <ellipse cx="46" cy="81" rx="36" ry="6" fill="#fff"/><ellipse cx="46" cy="80" rx="22" ry="3.5" fill="#c9d6ee"/>
            <path fill="none" stroke="#2f6bd0" stroke-width="6" d="M68 48c17-4 18 19-5 20"/><path fill="#2f6bd0" d="M18 41h56c0 23-9 39-21 39H39c-12 0-21-16-21-39z"/><ellipse cx="46" cy="41" rx="28" ry="7" fill="#7ea3e3"/><ellipse cx="46" cy="42" rx="23" ry="4.5" fill="#a85a2a"/>
            <path fill="none" stroke="#fff" stroke-width="4" stroke-linecap="round" d="M38 29c-6-6 6-10 0-18M54 29c-6-6 6-10 0-18"/><path stroke="#fff" stroke-width="1.8" d="M30 45v13"/><path fill="#f8c84e" d="M24 57h12v13H24z"/>
            @break
        @case('drapeau-uk')
            <path fill="#a9713f" d="M14 12h5v75h-5z"/><circle cx="16.5" cy="11" r="4" fill="#f3b63a"/><path fill="#1d428a" d="M19 17h66v44H19z"/>
            <path fill="#fff" d="M19 17h8l58 39v5h-8L19 22zM85 17h-8L19 56v5h8l58-39z"/><path fill="#d0342c" d="M19 17h4l62 42v2h-4L19 19zM85 17h-4L19 59v2h4l62-42z"/><path fill="#fff" d="M45 17h14v44H45zM19 32h66v14H19z"/><path fill="#d0342c" d="M48 17h8v44h-8zM19 35h66v8H19z"/>
            @break
        @case('garde')
            <path fill="#d0342c" d="M20 87c0-17 9-26 28-26s28 9 28 26z"/><path fill="#1d428a" d="M38 60h20v8H38z"/><circle cx="48" cy="74" r="2.2" fill="#f8c84e"/><circle cx="48" cy="82" r="2.2" fill="#f8c84e"/><path fill="#f3b63a" d="M21 80c1-7 4-12 9-15l4 5c-4 2-6 6-7 11zM75 80c-1-7-4-12-9-15l-4 5c4 2 6 6 7 11z"/>
            <path fill="#c98a5e" d="M35 36h26v15c0 8-6 13-13 13s-13-5-13-13z"/><path fill="#22304f" d="M31 43C25 20 34 6 48 6s23 14 17 37c-10-4-24-4-34 0z"/><circle cx="42.5" cy="48" r="2" fill="#22304f"/><circle cx="53.5" cy="48" r="2" fill="#22304f"/><path fill="none" stroke="#f3b63a" stroke-width="2.4" d="M35.5 42c1 12 6 16.5 12.5 16.5S59.5 54 60.5 42"/>
            @break
        {{-- Espagnol. --}}
        @case('guitare')
            <g transform="rotate(38 48 48)"><path fill="#4a2218" d="M42-3h12v13H42z"/><path fill="#7a3b22" d="M44.5 8h7v44h-7z"/><circle cx="48" cy="55" r="14" fill="#d9813a"/><circle cx="48" cy="74" r="19" fill="#d9813a"/><circle cx="48" cy="74" r="15.5" fill="#e89b52"/><circle cx="48" cy="55" r="10.5" fill="#e89b52"/><circle cx="48" cy="62" r="6" fill="#4a2218"/><path fill="#4a2218" d="M41 79h14v3.5H41z"/><path stroke="#fbeed8" stroke-width="1" d="M46.2 2v78M49.8 2v78"/></g>
            @break
        @case('moulin')
            <path fill="#fff" d="M35 44h26l7 43H28z"/><path fill="#dfe3ec" d="M53 44h8l7 43H56z"/><path fill="#2f5fb3" d="m31 46 17-22 17 22z"/><path fill="#8a5a34" d="M42 87V74a6 6 0 0 1 12 0v13z"/>
            <g transform="rotate(24 48 42)" fill="#f8c84e" stroke="#a9713f" stroke-width="2.2" stroke-linejoin="round"><path d="M48 36V6h10v26zM54 42h30v10H58zM48 48v30H38V52zM42 42H12V32h26z"/></g><circle cx="48" cy="42" r="5" fill="#22304f"/>
            @break
        @case('cactus')
            <path fill="none" stroke="#2f9e5e" stroke-width="18" stroke-linecap="round" d="M48 78V38"/><path fill="none" stroke="#2f9e5e" stroke-width="10" stroke-linecap="round" stroke-linejoin="round" d="M48 68H26V52M48 62h22V46"/><path fill="none" stroke="#64c06d" stroke-width="2.2" stroke-linecap="round" d="M44 80V62M52 80V68M26 60v-8M70 54v-8"/>
            <circle cx="44" cy="46" r="2" fill="#22304f"/><circle cx="53" cy="46" r="2" fill="#22304f"/><path fill="none" stroke="#22304f" stroke-width="2" stroke-linecap="round" d="M45 51.5c2 2 5 2 7 0"/>
            <ellipse cx="48" cy="33" rx="29" ry="6.5" fill="#d8901c"/><ellipse cx="48" cy="31.5" rx="29" ry="6" fill="#f8c84e"/><path fill="#f3b63a" d="M35 31c0-16 4-23 13-23s13 7 13 23c-7 3-19 3-26 0z"/><path fill="#d0342c" d="M35 25.5c8 3 18 3 26 0V31c-7 3-19 3-26 0z"/>
            @break
        @case('maracas')
            <g transform="rotate(-27 48 86)"><path fill="#a9713f" d="M45 46h6v40h-6z"/><ellipse cx="48" cy="33" rx="15" ry="19" fill="#1e9e6a"/><path fill="#f8c84e" d="M33.3 29h29.4v7H33.3z"/></g>
            <g transform="rotate(27 48 86)"><path fill="#8a5a34" d="M45 46h6v40h-6z"/><ellipse cx="48" cy="33" rx="15" ry="19" fill="#d0342c"/><path fill="#fbeed8" d="M33.3 29h29.4v7H33.3z"/></g>
            @break
        {{-- Allemand. --}}
        @case('bretzel')
            <g fill="none" stroke-linecap="round"><path stroke="#8f4d1e" stroke-width="13" d="M48 78C18 78 10 54 18 36c7-15 26-13 30 6 3 14 9 24 22 30M48 78c30 0 38-24 30-42-7-15-26-13-30 6-3 14-9 24-22 30"/><path stroke="#c67b37" stroke-width="8" d="M48 77C18 77 11 54 19 36c7-14 24-12 28 6 3 14 9 24 22 30M48 77c30 0 37-23 29-41-7-14-24-12-28 6-3 14-9 24-22 30"/></g>
            <path fill="none" stroke="#fff" stroke-width="3.2" stroke-linecap="round" d="M18 42v.1M23 31v.1M36 32v.1M60 32v.1M73 31v.1M78 42v.1M76 58v.1M20 58v.1M31 72v.1M48 77v.1M65 72v.1M41 57v.1M55 57v.1"/>
            @break
        @case('chateau')
            <path fill="#dfe3ec" d="M32 58h32v29H32z"/><path fill="#fff" d="M16 48h16v39H16zM64 48h16v39H64zM40 34h16v30H40z"/><path fill="#2f5fb3" d="m13 48 11-22 11 22zM61 48l11-22 11 22zM37 34 48 10l11 24z"/>
            <path fill="#8a5a34" d="M42 87V74a6 6 0 0 1 12 0v13z"/><path fill="#22304f" d="M21.5 56h5v8h-5zM69.5 56h5v8h-5zM45.5 42h5v8h-5z"/><path fill="#d0342c" d="m48 3 10 3.5L48 10zM24 19l9 3-9 3.5zM72 19l9 3-9 3.5z"/>
            @break
        @case('coucou')
            <path stroke="#8793ab" stroke-width="2" d="M36 68v11M60 68v8"/><ellipse cx="36" cy="81" rx="4" ry="6" fill="#8a5a34"/><ellipse cx="60" cy="78" rx="4" ry="6" fill="#8a5a34"/>
            <path fill="#a9713f" d="m48 18 26 20v34H22V38z"/><path fill="#5b3f20" d="m10 42 38-32 38 32-5 6-33-27-33 27z"/><path fill="#22304f" d="M41 40v-5a7 7 0 0 1 14 0v5z"/><circle cx="48" cy="36" r="4.5" fill="#f8c84e"/><path fill="#d0342c" d="m52 35 5 1.5-5 1.5z"/>
            <circle cx="48" cy="56" r="13" fill="#fbeed8"/><path fill="none" stroke="#22304f" stroke-width="2.6" stroke-linecap="round" d="M48 48v8l5 3"/><path fill="#2f9e5e" d="M24 72c0-7 3-10 8-11 1 6-2 10-8 11zM72 72c0-7-3-10-8-11-1 6 2 10 8 11z"/>
            @break
        @case('ours')
            <circle cx="24" cy="36" r="11" fill="#7d5230"/><circle cx="72" cy="36" r="11" fill="#7d5230"/><circle cx="24" cy="36" r="5.5" fill="#e3c39a"/><circle cx="72" cy="36" r="5.5" fill="#e3c39a"/><ellipse cx="48" cy="56" rx="32" ry="30" fill="#9c6b43"/>
            <ellipse cx="48" cy="67" rx="16" ry="12" fill="#e9cfa9"/><ellipse cx="48" cy="61" rx="6" ry="4" fill="#22304f"/><path fill="none" stroke="#22304f" stroke-width="2.4" stroke-linecap="round" d="M48 65v4M42 71c3 3 9 3 12 0"/><circle cx="35" cy="50" r="3.6" fill="#22304f"/><circle cx="61" cy="50" r="3.6" fill="#22304f"/>
            <path fill="#2f7d4a" d="M22 31c4 4 48 4 52 0-2-4-8-5-10-6C63 13 57 8 48 8S33 13 32 25c-2 1-8 2-10 6z"/><path fill="#1d5a33" d="M32 21h32l.3 6H31.7z"/><path fill="#d0342c" d="M62 24C62 13 66 6 74 3c1 9-3 17-9 21z"/>
            @break
        {{-- Histoire-Géographie. --}}
        @case('boussole')
            <circle cx="48" cy="10" r="6" fill="none" stroke="#d8901c" stroke-width="3.6"/><circle cx="48" cy="50" r="36" fill="#d8901c"/><circle cx="48" cy="50" r="33" fill="#f3b63a"/><circle cx="48" cy="50" r="26" fill="#fff"/><path fill="none" stroke="#8793ab" stroke-width="2.6" stroke-linecap="round" d="M48 28v4M48 68v4M26 50h4M66 50h4"/>
            <g transform="rotate(35 48 50)"><path fill="#d0342c" d="m48 29 6.5 21h-13z"/><path fill="#22304f" d="m48 71 6.5-21h-13z"/></g><circle cx="48" cy="50" r="3.2" fill="#fff"/>
            @break
        @case('carte')
            <path fill="#a5d6a0" d="m8 34 27-8v50L8 84zM61 34l27-8v50l-27 8z"/><path fill="#7cc48f" d="m35 26 26 8v50l-26-8z"/><path fill="none" stroke="#4a9fd8" stroke-width="5" d="M8 58c10-6 18 2 27-3s16 9 26 6 16-9 27-6"/><path fill="none" stroke="#fff" stroke-width="3" stroke-dasharray="4 4" d="M18 74c10-2 20-6 36-18"/>
            <path fill="#d0342c" d="M60 8a15 15 0 0 1 15 15c0 11-15 27-15 27S45 34 45 23A15 15 0 0 1 60 8z"/><circle cx="60" cy="23" r="6" fill="#fff"/>
            @break
        @case('temple')
            <path fill="#efd2a2" d="m10 36 38-24 38 24v6H10z"/><path fill="#d3a05e" d="m24 35 24-15 24 15z"/><path fill="#fbeed8" d="M17 42h10v36H17zM34 42h10v36H34zM52 42h10v36H52zM69 42h10v36H69z"/><path fill="#d3a05e" d="M24 42h3v36h-3zM41 42h3v36h-3zM59 42h3v36h-3zM76 42h3v36h-3z"/><path fill="#efd2a2" d="M12 76h72v5H12z"/><path fill="#d3a05e" d="M7 81h82v6H7z"/>
            @break
        @case('masque')
            <path fill="#4a2c18" d="M27 30C18 18 22 7 32 12c3-6 9-9 16-9s13 3 16 9c10-5 14 6 5 18z"/><path fill="#8a5234" d="M48 14c17 0 25 13 23 33-2 23-13 40-23 40S27 70 25 47c-2-20 6-33 23-33z"/><path fill="#6e3f26" d="M48 14c17 0 25 13 23 33-2 23-13 40-23 40z"/>
            <path fill="#f3b63a" d="M29 27c10-5 28-5 38 0l1.5 5c-12-5-29-5-41 0z"/><path fill="#fbeed8" d="M31 45c4-6 10-6 13 0-3 4-10 4-13 0zM52 45c3-6 9-6 13 0-3 4-10 4-13 0z"/><path fill="#22304f" d="M33 44h9v2.5h-9zM54 44h9v2.5h-9z"/><path fill="#4a2c18" d="M45.5 40h5l2 20h-9z"/><ellipse cx="48" cy="70" rx="7" ry="4.5" fill="#4a2c18"/><path fill="none" stroke="#fbeed8" stroke-width="2.6" stroke-linecap="round" d="M34 56v.1M38 60v.1M34 64v.1M62 56v.1M58 60v.1M62 64v.1"/>
            @break
        @case('montagne')
            <circle cx="72" cy="22" r="11" fill="#f8c84e"/><path fill="#7ea3b8" d="m34 84 30-46 30 46z"/><path fill="#4f7a94" d="m2 84 34-60 34 60z"/><path fill="#fff" d="m36 24 11.5 20-6 5-5.5-5-6 6-5.5-6z"/><path fill="#5ba65e" d="M2 78c20-6 34-2 48-1s28-4 44 0v10H2z"/><path fill="#2f7d4a" d="m74 60 8 20H66zM86 66l6 14H80z"/>
            @break
        @case('parchemin')
            <path fill="#fbeed8" d="M24 16h48v64H24z"/><path fill="none" stroke="#c9a877" stroke-width="3" stroke-linecap="round" d="M33 30h30M33 39h30M33 48h30M33 57h16"/><rect x="16" y="9" width="64" height="12" rx="6" fill="#dcb577"/><rect x="16" y="75" width="64" height="12" rx="6" fill="#dcb577"/><circle cx="18" cy="15" r="6" fill="#a9713f"/><circle cx="78" cy="15" r="6" fill="#a9713f"/><circle cx="18" cy="81" r="6" fill="#a9713f"/><circle cx="78" cy="81" r="6" fill="#a9713f"/>
            <path fill="#8f1f1a" d="m55 62-3 14 6-3 5 4-1-14z"/><circle cx="59" cy="60" r="7.5" fill="#d0342c"/><circle cx="59" cy="60" r="3.5" fill="#e97068"/>
            @break
        {{-- Éducation civique. --}}
        @case('urne')
            <g transform="rotate(-8 48 28)"><path fill="#fff" d="M33 8h30v40H33z"/><path fill="none" stroke="#1e9e6a" stroke-width="4.5" stroke-linecap="round" stroke-linejoin="round" d="m41 25 5 5 9-10"/></g><path fill="#2f6bd0" d="M16 50h64v37H16z"/><path fill="#1d428a" d="M11 42h74v10H11z"/><path fill="#0f2547" d="M29 45h38v3.5H29z"/><circle cx="48" cy="69" r="10" fill="#fff"/><path fill="#f0762b" d="M44.7 59.6a10 10 0 0 0 0 18.8z"/><path fill="#1e9e6a" d="M51.3 59.6a10 10 0 0 1 0 18.8z"/>
            @break
        @case('colombe')
            <path fill="#fff" d="M10 66c10 0 17-3 22-10C22 44 22 26 34 10c4 12 12 20 24 24 3-9 12-14 21-10 3 1 5 3 6 6l7 3-7 3c0 22-15 38-35 38-8 0-14-2-19-6z"/><path fill="#c9d6ee" d="M34 10c4 12 12 20 24 24-2 10-8 17-18 20C28 44 26 26 34 10z"/><circle cx="78" cy="31" r="2" fill="#22304f"/><path fill="#f0762b" d="m85 30 8 3-8 3z"/>
            <path fill="none" stroke="#2f7d4a" stroke-width="2.4" stroke-linecap="round" d="M88 35c0 8-3 14-8 18"/><path fill="#3fa24e" d="M88 42c4-1 7 0 8 4-4 1-7 0-8-4zM85 47c-4-2-8-1-9 3 4 2 8 1 9-3zM82 52c3 0 6 2 6 6-4 0-6-2-6-6z"/><path fill="none" stroke="#f0762b" stroke-width="2.6" stroke-linecap="round" d="M48 74v8M55 73v8"/>
            @break
        @case('drapeau-ci')
            <path fill="#a9713f" d="M14 10h5v77h-5z"/><circle cx="16.5" cy="9" r="4" fill="#f3b63a"/><path fill="#f0762b" d="M19 17c8-4 15-4 22 0v42c-7-4-14-4-22 0z"/><path fill="#fff" d="M41 17c7 4 14 4 22 0v42c-8 4-15 4-22 0z"/><path fill="#1e9e6a" d="M63 17c8-4 15-4 22 0v42c-7-4-14-4-22 0z"/>
            @break
        @case('feux')
            <path fill="#8793ab" d="M44 64h8v23h-8z"/><path fill="#22304f" d="M21 18h14v9c-8 0-13-3-14-9zM21 36h14v9c-8 0-13-3-14-9zM21 54h14v9c-8 0-13-3-14-9zM75 18H61v9c8 0 13-3 14-9zM75 36H61v9c8 0 13-3 14-9zM75 54H61v9c8 0 13-3 14-9z"/><rect x="31" y="8" width="34" height="62" rx="8" fill="#37476b"/><circle cx="48" cy="20" r="8" fill="#e2443b"/><circle cx="48" cy="39" r="8" fill="#f8c84e"/><circle cx="48" cy="58" r="8" fill="#2fb872"/>
            @break
        @case('ensemble')
            <path fill="#f0762b" d="M6 87c0-20 7-29 18-29s18 9 18 29z"/><path fill="#1e9e6a" d="M54 87c0-20 7-29 18-29s18 9 18 29z"/><circle cx="24" cy="47" r="11" fill="#8a5234"/><circle cx="72" cy="47" r="11" fill="#c98a5e"/><path fill="#22304f" d="M13 47c0-8 4-13 11-13s11 5 11 13c-6-1-10-3-13-6-2 3-5 5-9 6zM61 48c-1-9 4-14 11-14s12 5 11 14l-3-6H64z"/>
            <path fill="#2f6bd0" d="M27 87c0-23 8-33 21-33s21 10 21 33z"/><circle cx="48" cy="41" r="13" fill="#6e3f26"/><path fill="#22304f" d="M35 40c-1-10 5-15 13-15s14 5 13 15c-3-5-7-7-13-7s-10 2-13 7z"/><path fill="none" stroke="#fff" stroke-width="2.4" stroke-linecap="round" d="M43 46c3 3 7 3 10 0"/><path fill="#fff" d="M48 78c-5-4-8-7-7-10 1-3 5-3 7 0 2-3 6-3 7 0 1 3-2 6-7 10z"/>
            @break
        {{-- Philosophie. --}}
        @case('ampoule')
            <path fill="none" stroke="#f3b63a" stroke-width="4" stroke-linecap="round" d="M48 5v5M16 38h-6M86 38h-6M23 14l4 4M73 14l-4 4"/><path fill="#f8c84e" d="M48 14a25 25 0 0 1 14 46c-2 2-3 4-3 7H37c0-3-1-5-3-7a25 25 0 0 1 14-46z"/><path fill="#fde39a" d="M34 32c2-6 7-10 13-11 1 3-1 5-4 6-4 1-6 4-7 8-2 1-3-1-2-3z"/><path fill="none" stroke="#d8901c" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" d="M43 66V50l-5-5M53 66V50l5-5M43 50h10"/><rect x="37" y="67" width="22" height="6" rx="3" fill="#8793ab"/><rect x="38" y="74" width="20" height="6" rx="3" fill="#b9c2d3"/><path fill="#22304f" d="M42 81h12c-1 4-3 6-6 6s-5-2-6-6z"/>
            @break
        @case('sablier')
            <path fill="#fff" d="M28 16h40c0 17-6 23-14 32 8 9 14 15 14 32H28c0-17 6-23 14-32-8-9-14-15-14-32z"/><path fill="#f3b63a" d="M33 30h30c-2 7-8 12-13 17h-4c-5-5-11-10-13-17zM31 80c1-10 9-14 17-20 8 6 16 10 17 20z"/><path stroke="#f3b63a" stroke-width="2.6" d="M48 46v20"/><rect x="21" y="8" width="54" height="9" rx="3" fill="#8a5a34"/><rect x="21" y="79" width="54" height="9" rx="3" fill="#8a5a34"/><path fill="#a9713f" d="M24 17h4v62h-4zM68 17h4v62h-4z"/>
            @break
        @case('question')
            <path fill="#7b5ec4" d="M48 8a36 33 0 1 1-13 64L20 83l3-17A33 33 0 0 1 12 41 36 33 0 0 1 48 8z"/><path fill="none" stroke="#fff" stroke-width="7" stroke-linecap="round" d="M37 32c1-7 6-10 12-10 7 0 12 4 12 10 0 8-12 9-12 18"/><circle cx="49" cy="61" r="4.5" fill="#f8c84e"/>
            @break
        {{-- Mathématiques. --}}
        @case('fraction')
            <path fill="#2f6bd0" d="M44 50V17a34 34 0 1 0 34 34H45z"/><path fill="none" stroke="#fff" stroke-width="2.6" d="M44 50H10M44 50v34M44 50 20 74M44 50 20 26M44 50l24 24"/><path fill="#f0762b" d="M52 43V9a34 34 0 0 1 34 34z"/><path stroke="#fff" stroke-width="2.6" d="m52 43 24-24"/>
            @break
        @case('courbe')
            <rect x="9" y="9" width="78" height="78" rx="6" fill="#fff"/><path fill="none" stroke="#dbe6f7" stroke-width="1.8" d="M9 24h78M9 39h78M9 54h78M9 69h78M24 9v78M39 9v78M54 9v78M69 9v78"/><path fill="none" stroke="#22304f" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" d="M24 80V16l-4 5M24 16l4 5M16 69h64l-5-4M80 69l-5 4"/><path fill="none" stroke="#e2566b" stroke-width="4.5" stroke-linecap="round" d="M29 24c8 46 28 46 38 0"/><path stroke="#2f6bd0" stroke-width="3.6" stroke-linecap="round" d="m30 62 46-34"/><circle cx="48" cy="58" r="4" fill="#f3b63a"/>
            @break
        @case('calculatrice')
            <rect x="22" y="8" width="52" height="79" rx="7" fill="#22304f"/><rect x="29" y="15" width="38" height="17" rx="3" fill="#cdeedb"/><path stroke="#22304f" stroke-width="3" stroke-linecap="round" d="M61 20v7M55 20v7M49 20v7"/><path fill="#fff" d="M29 39h8v8h-8zM39 39h8v8h-8zM49 39h8v8h-8zM29 50h8v8h-8zM39 50h8v8h-8zM49 50h8v8h-8zM29 61h8v8h-8zM39 61h8v8h-8zM49 61h8v8h-8zM29 72h18v8H29zM49 72h8v8h-8z"/><path fill="#7ea3e3" d="M59 39h8v8h-8zM59 50h8v8h-8z"/><path fill="#f0762b" d="M59 61h8v19h-8z"/>
            @break
        @case('solides')
            <circle cx="30" cy="25" r="14" fill="#1e9e6a"/><path fill="#5cc894" d="M22 24a9 9 0 0 1 9-8c1 3-1 4-3 4.5-2 .5-3 2-3.5 4-.5 1.5-2.5 1-2.5-.5z"/><path fill="#f0762b" d="m70 14 19 62c0 6-38 6-38 0z"/><path fill="#d45f1b" d="m70 14 19 62c0 3-9 4.5-17 4.5z"/><path fill="#7ea3e3" d="m30 42 22 10-22 11L8 52z"/><path fill="#2f6bd0" d="m8 52 22 11v24L8 76z"/><path fill="#1d428a" d="M52 52 30 63v24l22-11z"/>
            @break
        @case('rapporteur')
            <path fill="#2bb3a8" fill-rule="evenodd" d="M6 70a42 42 0 0 1 84 0v5H6zm24-3h36a18 18 0 0 0-36 0z"/><path fill="none" stroke="#fff" stroke-width="2.4" stroke-linecap="round" d="M48 31v7M28.5 36.2l3.5 6M67.5 36.2l-3.5 6M14.2 50.5l6 3.5M81.8 50.5l-6 3.5"/><path fill="none" stroke="#22304f" stroke-width="3.6" stroke-linecap="round" d="M84 72H48l24-55"/><path fill="none" stroke="#f0762b" stroke-width="3.6" stroke-linecap="round" d="M62 71a14 14 0 0 0-8.5-12.5"/><circle cx="48" cy="72" r="4" fill="#e2566b"/>
            @break
        @case('statistiques')
            <path fill="#e2566b" d="M20 52h14v30H20z"/><path fill="#f8c84e" d="M41 34h14v48H41z"/><path fill="#1e9e6a" d="M62 18h14v64H62z"/><path fill="none" stroke="#22304f" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" d="M12 10v74h74"/>
            @break
        @case('des')
            <g transform="rotate(-12 34 56)"><rect x="12" y="34" width="44" height="44" rx="8" fill="#d0342c"/><g fill="#fff"><circle cx="23" cy="45" r="4"/><circle cx="45" cy="45" r="4"/><circle cx="34" cy="56" r="4"/><circle cx="23" cy="67" r="4"/><circle cx="45" cy="67" r="4"/></g></g>
            <g transform="rotate(14 68 32)"><rect x="50" y="14" width="36" height="36" rx="7" fill="#fff"/><g fill="#22304f"><circle cx="59" cy="23" r="3.5"/><circle cx="68" cy="32" r="3.5"/><circle cx="77" cy="41" r="3.5"/></g></g>
            @break
        {{-- Physique-Chimie. --}}
        @case('circuit')
            <path fill="none" stroke="#22304f" stroke-width="3.6" stroke-linejoin="round" d="M28 72H12V48h26M68 72h16V48H58"/><rect x="28" y="60" width="36" height="24" rx="3" fill="#22304f"/><path fill="#f0762b" d="M28 60h14v24H31a3 3 0 0 1-3-3z"/><rect x="64" y="66" width="5" height="12" rx="1.5" fill="#8793ab"/><path fill="none" stroke="#fff" stroke-width="2.8" stroke-linecap="round" d="M50 72h8M54 68v8M32 72h6"/>
            <path fill="none" stroke="#f3b63a" stroke-width="3.2" stroke-linecap="round" d="M48 3v4M27 11l3 3M69 11l-3 3M21 27h4M75 27h-4"/><path fill="#f8c84e" d="M48 11a16 16 0 0 1 8 30v4H40v-4a16 16 0 0 1 8-30z"/><path fill="#8793ab" d="M39 44h18v8H39z"/>
            @break
        @case('molecule')
            <path fill="none" stroke="#8793ab" stroke-width="6" stroke-linecap="round" d="M46 46 22 26M46 46l28-20M46 46l-14 30M46 46l30 22"/><circle cx="46" cy="46" r="17" fill="#7b5ec4"/><circle cx="21" cy="25" r="11" fill="#e2566b"/><circle cx="75" cy="25" r="12" fill="#2bb3a8"/><circle cx="31" cy="76" r="10" fill="#f3b63a"/><circle cx="77" cy="69" r="11" fill="#e2566b"/><g fill="#fff" fill-opacity=".45"><circle cx="40" cy="40" r="4.5"/><circle cx="17" cy="21" r="3"/><circle cx="71" cy="21" r="3.2"/><circle cx="28" cy="73" r="2.7"/><circle cx="73" cy="65" r="3"/></g>
            @break
        @case('prisme')
            <path stroke="#fff" stroke-width="5" d="m0 62 36-14"/><path fill="#e2443b" d="m58 38 38-4v8z"/><path fill="#f3a712" d="m59 40 37 2v8z"/><path fill="#f8e04e" d="m60 42 36 8v8z"/><path fill="#2fb872" d="m61 44 35 14v8z"/><path fill="#2f6bd0" d="m62 46 34 20v8z"/><path fill="#7b5ec4" d="m63 48 33 26v8z"/><path fill="#cfe6fb" fill-opacity=".9" stroke="#5f89d2" stroke-width="3" stroke-linejoin="round" d="m46 16 32 58H14z"/><path fill="#fff" fill-opacity=".7" d="m46 24 4 7-22 38h-6z"/>
            @break
        @case('aimant')
            <path fill="none" stroke="#d0342c" stroke-width="19" d="M24 32v22a24 24 0 0 0 48 0V32"/><path fill="none" stroke="#e97068" stroke-width="4" stroke-linecap="round" d="M20 38v17a28 28 0 0 0 5 16"/><path fill="#8793ab" d="M14.5 18h19v15h-19zM62.5 18h19v15h-19z"/><path fill="none" stroke="#f3b63a" stroke-width="3.6" stroke-linecap="round" stroke-linejoin="round" d="m24 12-3-7M24 12l4-7M72 12l-3-7M72 12l4-7M48 14l-5 9h9l-5 9"/>
            @break
        @case('poids')
            <path fill="none" stroke="#8793ab" stroke-width="6" d="M40 32a10 10 0 1 1 16 0"/><path fill="#37476b" d="M32 32h32a5 5 0 0 1 5 4l10 44a6 6 0 0 1-6 7H23a6 6 0 0 1-6-7l10-44a5 5 0 0 1 5-4z"/><path fill="none" stroke="#fff" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" d="M36 48v20M46 55l-9 7 9 7M62 58a5.5 5.5 0 1 0 0 6M62 54v16c0 8-9 8-11 4"/>
            @break
        @case('thermometre')
            <path fill="none" stroke="#fff" stroke-width="21" stroke-linecap="round" d="M44 20v44"/><circle cx="44" cy="70" r="17" fill="#fff"/><path fill="none" stroke="#e2443b" stroke-width="8" stroke-linecap="round" d="M44 36v34"/><circle cx="44" cy="70" r="11" fill="#e2443b"/><path fill="none" stroke="#22304f" stroke-width="3" stroke-linecap="round" d="M61 18h9M61 28h6M61 38h9M61 48h6M61 58h9"/>
            @break
        {{-- Sciences de la vie et de la Terre. --}}
        @case('microscope')
            <path fill="#22304f" d="M18 80h58v7H18z"/><path fill="none" stroke="#37476b" stroke-width="9" d="M54 28c24 4 26 40 4 53"/><path fill="#8793ab" d="M22 62h32v6H22z"/><path fill="#22304f" d="M34 68h7v12h-7z"/><path fill="#64c06d" d="M28 59h14v3H28z"/><g transform="rotate(-24 46 34)"><rect x="37" y="14" width="18" height="30" rx="3" fill="#2f6bd0"/><rect x="40" y="5" width="12" height="10" rx="2" fill="#22304f"/><rect x="41" y="44" width="10" height="9" rx="1.5" fill="#b9c2d3"/><path fill="#7ea3e3" d="M40 18h4v22h-4z"/></g><circle cx="67" cy="56" r="5" fill="#f3b63a"/>
            @break
        @case('cellule')
            <path fill="#a5dba9" stroke="#3fa24e" stroke-width="4" d="M50 10c22 0 38 14 37 34-1 24-18 40-41 39C22 82 8 68 9 46c1-22 18-36 41-36z"/><circle cx="54" cy="43" r="16" fill="#cbb8f0"/><circle cx="54" cy="43" r="16" fill="none" stroke="#7b5ec4" stroke-width="3"/><circle cx="57" cy="41" r="6" fill="#7b5ec4"/><g fill="#f0762b"><ellipse cx="27" cy="38" rx="9" ry="5" transform="rotate(-35 27 38)"/><ellipse cx="34" cy="67" rx="9" ry="5" transform="rotate(20 34 67)"/><ellipse cx="68" cy="69" rx="8" ry="4.5" transform="rotate(-25 68 69)"/></g><g fill="#2f7d4a"><circle cx="40" cy="22" r="2.6"/><circle cx="22" cy="54" r="2.6"/><circle cx="51" cy="68" r="2.6"/><circle cx="77" cy="52" r="2.6"/><circle cx="68" cy="22" r="2.6"/></g>
            @break
        @case('coeur')
            <path fill="#d0342c" d="M48 85C20 66 8 50 11 33 14 14 37 10 48 28 59 10 82 14 85 33c3 17-9 33-37 52z"/><path fill="#e97068" d="M20 36c1-9 8-14 15-13 2 3-1 5-4 6-3 1-5 4-6 8-1 3-5 2-5-1z"/><path fill="none" stroke="#fff" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" d="M12 50h19l6-13 10 27 8-18 4 4h25"/>
            @break
        @case('volcan')
            <circle cx="40" cy="16" r="9" fill="#b9c2d3"/><circle cx="53" cy="12" r="10" fill="#cdd4e0"/><circle cx="64" cy="19" r="7" fill="#b9c2d3"/><path fill="#8a5a34" d="m6 87 28-51h28l28 51z"/><path fill="#6e4528" d="m62 36 28 51H62l-8-30z"/><path fill="#f0762b" d="M48 24c5 4 8 7 8 12H40c0-5 3-8 8-12z"/><path fill="#e2443b" d="M34 36h28l6 12c-4 5-7 1-9 5-2 5 0 16-5 16s-3-12-7-13-3 6-7 5-1-8-5-9-6 1-6-4z"/><circle cx="30" cy="27" r="2.6" fill="#e2443b"/><circle cx="67" cy="30" r="2.6" fill="#e2443b"/>
            @break
        @case('adn')
            <path fill="none" stroke="#8793ab" stroke-width="4" stroke-linecap="round" d="M34 16h28M41 24h14M41 40h14M33 48h30M41 56h14M41 72h14M34 80h28"/><path fill="none" stroke="#2f6bd0" stroke-width="7" stroke-linecap="round" d="M31 9c0 20 34 19 34 39S31 67 31 87"/><path fill="none" stroke="#e2566b" stroke-width="7" stroke-linecap="round" d="M65 9c0 20-34 19-34 39s34 19 34 39"/>
            @break
        @case('papillon')
            <path fill="#f0762b" d="M46 42C38 14 8 8 8 28c0 16 20 22 38 20zM50 42c8-28 38-34 38-14 0 16-20 22-38 20z"/><path fill="#f8c84e" d="M46 48C28 46 16 54 18 66c3 16 25 10 28-12zM50 48c18-2 30 6 28 18-3 16-25 10-28-12z"/><g fill="#fff"><circle cx="23" cy="28" r="5"/><circle cx="73" cy="28" r="5"/></g><g fill="#d45f1b"><circle cx="30" cy="62" r="4"/><circle cx="66" cy="62" r="4"/></g><rect x="45" y="32" width="6" height="40" rx="3" fill="#22304f"/><path fill="none" stroke="#22304f" stroke-width="2.4" stroke-linecap="round" d="M47 33c-1-8-5-13-10-15M49 33c1-8 5-13 10-15"/>
            @break
        @case('plante')
            <path fill="none" stroke="#2f7d3a" stroke-width="4" stroke-linecap="round" d="M48 58V24"/><path fill="#3fa24e" d="M48 50C30 52 18 44 14 28c18-2 31 6 34 22zM48 42c2-18 14-28 34-28 0 20-14 31-34 28z"/><path fill="#64c06d" d="M48 50C42 40 30 32 14 28c18-2 31 6 34 22zM48 42c6-14 18-24 34-28 0 20-14 31-34 28z"/><path fill="#c8652f" d="M26 62h44l-6 25H32z"/><path fill="#e07f45" d="M22 54h52v10H22z"/><path fill="#4a9fd8" d="M82 46c5 7 7 10 7 13a7 7 0 0 1-14 0c0-3 2-6 7-13z"/>
            @break
        {{-- Éducation physique. --}}
        @case('chrono')
            <path fill="#8793ab" d="M42 5h12v12H42zM71 17l7 7-6 6-7-7z"/><circle cx="48" cy="52" r="35" fill="#22304f"/><circle cx="48" cy="52" r="27" fill="#fff"/><path fill="none" stroke="#8793ab" stroke-width="3" stroke-linecap="round" d="M48 30v4M48 70v4M26 52h4M66 52h4"/><path fill="#fbd67c" d="M48 52V31a21 21 0 0 1 18 11z"/><path fill="none" stroke="#e2443b" stroke-width="4" stroke-linecap="round" d="m48 52 15-9"/><circle cx="48" cy="52" r="4" fill="#22304f"/>
            @break
        @case('basket')
            <path fill="#8793ab" d="M45 54h6v33h-6z"/><rect x="12" y="8" width="72" height="46" rx="4" fill="#fff"/><path fill="none" stroke="#d0342c" stroke-width="3.6" d="M35 24h26v20H35z"/><path fill="none" stroke="#c9d6ee" stroke-width="3" d="M14 10h68v42H14z"/><path fill="none" stroke="#5f89d2" stroke-width="2.2" d="m32 52 5 18h22l5-18M40 52l12 18M56 52 44 70"/><path stroke="#f0762b" stroke-width="5" stroke-linecap="round" d="M30 51h36"/><circle cx="76" cy="72" r="14" fill="#f0762b"/><path fill="none" stroke="#7a3412" stroke-width="2.2" d="M62 72h28M76 58v28M66 62c6 6 6 14 0 20M86 62c-6 6-6 14 0 20"/>
            @break
        @case('chaussure')
            <path fill="#2f6bd0" d="M9 72V36c8 5 16 3 20-5l10-3 15 20c9 6 20 7 27 11 5 3 7 7 7 13z"/><path fill="#1d428a" d="M9 72V52c12 0 20 8 24 20z"/><path fill="none" stroke="#fff" stroke-width="3.6" stroke-linecap="round" d="m36 43 9-6M42 50l9-6M48 56l8-6"/><path fill="none" stroke="#f8c84e" stroke-width="4" stroke-linecap="round" d="M40 68c8-2 14-5 18-9"/><path fill="#fff" d="M7 71h82v7a6 6 0 0 1-6 6H13a6 6 0 0 1-6-6z"/><path fill="#c9d6ee" d="M7 78h82a6 6 0 0 1-6 6H13a6 6 0 0 1-6-6z"/>
            @break
        @case('coupe')
            <path fill="none" stroke="#d8901c" stroke-width="5" d="M28 20H14c0 16 6 24 18 26M68 20h14c0 16-6 24-18 26"/><path fill="#f3b63a" d="M25 9h46c0 28-6 44-23 48-17-4-23-20-23-48z"/><path fill="#fbd67c" d="M31 14h7c0 14 2 24 7 34-10-5-14-17-14-34z"/><path fill="#d8901c" d="M43 56h10v14H43z"/><path fill="#22304f" d="M30 70h36v17H30z"/><path fill="#f8c84e" d="M38 75h20v7H38z"/><path fill="#fff" d="m52 21 2.6 5.3 5.9.8-4.3 4.1 1 5.8-5.2-2.7-5.2 2.7 1-5.8-4.3-4.1 5.9-.8z"/>
            @break
        {{-- Arts plastiques. --}}
        @case('pinceaux')
            <g transform="rotate(-14 38 50)"><path fill="#a9713f" d="M35 24h6v36h-6z"/><path fill="#8793ab" d="M34 18h8v8h-8z"/><path fill="#d0342c" d="M34 18c-2-6 2-9 4-14 2 5 6 8 4 14z"/></g><path fill="#f8c84e" d="M45 18h9v42h-9z"/><path fill="#fbeed8" d="M45 18h9l-4.5-10z"/><path fill="#22304f" d="M48 11.5h3L49.5 8z"/><g transform="rotate(16 62 50)"><path fill="#22304f" d="M59 26h6v36h-6z"/><path fill="#8793ab" d="M58 20h8v8h-8z"/><path fill="#2f6bd0" d="M58 20c-2-6 2-9 4-14 2 5 6 8 4 14z"/></g><path fill="#2bb3a8" d="M26 46h46l-4 41H30z"/><path fill="#5fd0c6" d="M26 46h46l-1 9H27z"/><circle cx="49" cy="70" r="8" fill="#f8c84e"/><circle cx="38" cy="64" r="3.5" fill="#fff"/><circle cx="60" cy="77" r="3" fill="#fff"/>
            @break
        @case('cadre')
            <path fill="none" stroke="#8793ab" stroke-width="2.4" d="M28 18 48 5l20 13"/><rect x="8" y="17" width="80" height="66" rx="3" fill="#d8901c"/><rect x="12" y="21" width="72" height="58" fill="#f3b63a"/><path fill="#bfe3f5" d="M18 27h60v46H18z"/><circle cx="64" cy="38" r="6" fill="#f0762b"/><path fill="#2f8a57" d="M18 62c12-14 22-16 34-4 8-6 16-8 26-2v17H18z"/><path fill="#4a9fd8" d="M18 68c10-4 20 2 30 0s20-4 30 0v5H18z"/>
            @break
        @case('couleurs')
            <path fill="#e2443b" d="M48 48V11a37 37 0 0 1 32 18.5z"/><path fill="#f0762b" d="m48 48 32-18.5a37 37 0 0 1 0 37z"/><path fill="#f8c84e" d="m48 48 32 18.5A37 37 0 0 1 48 85z"/><path fill="#1e9e6a" d="M48 48v37a37 37 0 0 1-32-18.5z"/><path fill="#2f6bd0" d="M48 48 16 66.5a37 37 0 0 1 0-37z"/><path fill="#7b5ec4" d="M48 48 16 29.5A37 37 0 0 1 48 11z"/><circle cx="48" cy="48" r="13" fill="#fff"/>
            @break
        @case('vase')
            <path fill="#c8652f" d="M33 10h30c0 9-6 10-6 18 14 5 21 16 19 29-3 19-14 30-28 30S23 76 20 57c-2-13 5-24 19-29 0-8-6-9-6-18z"/><path fill="#a94d1f" d="M31 8h34v6H31z"/><path fill="#22304f" d="M20.5 46h55c1 4 1 7 .5 11H20c-.5-4-.5-7 .5-11z"/><path fill="none" stroke="#fbeed8" stroke-width="3" stroke-linejoin="round" d="m21 55 7-7 7 7 7-7 6.5 7 6.5-7 7 7 7-7 6 6"/><path fill="none" stroke="#fbeed8" stroke-width="3" stroke-linecap="round" d="M34 68v.1M41 71v.1M48 72v.1M55 71v.1M62 68v.1M37 37h22"/>
            @break
        {{-- Musique. --}}
        @case('partition')
            <path fill="#fff" d="M14 10h68v76H14z"/><path fill="none" stroke="#b9c2d3" stroke-width="1.8" d="M20 24h56M20 31h56M20 38h56M20 45h56M20 58h56M20 65h56M20 72h56M20 79h56"/><path fill="none" stroke="#22304f" stroke-width="3" stroke-linejoin="round" d="M34 42V20l16-3v22M66 38V18"/><ellipse cx="30" cy="42" rx="5" ry="3.8" fill="#22304f"/><ellipse cx="46" cy="39" rx="5" ry="3.8" fill="#22304f"/><ellipse cx="62" cy="38" rx="5" ry="3.8" fill="#e2566b"/><path stroke="#22304f" stroke-width="3" d="M36 72V54M54 65V50M72 76V58"/><ellipse cx="32" cy="72" rx="5" ry="3.8" fill="#2f6bd0"/><ellipse cx="50" cy="65" rx="5" ry="3.8" fill="#22304f"/><ellipse cx="68" cy="76" rx="5" ry="3.8" fill="#22304f"/>
            @break
        @case('balafon')
            <g fill="#d8901c"><circle cx="20" cy="72" r="10"/><circle cx="40" cy="72" r="9"/><circle cx="58" cy="70" r="8"/><circle cx="75" cy="67" r="7"/></g><path fill="#8a5a34" d="M6 42h84v5H6zM8 60h80v4H8z"/><g fill="#a9583a"><rect x="9" y="30" width="10" height="44" rx="2"/><rect x="21" y="32" width="10" height="40" rx="2"/><rect x="33" y="34" width="10" height="36" rx="2"/><rect x="45" y="36" width="10" height="32" rx="2"/><rect x="57" y="38" width="10" height="28" rx="2"/><rect x="69" y="40" width="9" height="24" rx="2"/><rect x="80" y="42" width="8" height="20" rx="2"/></g><path stroke="#5b3f20" stroke-width="3.6" stroke-linecap="round" d="M40 38 66 10M58 42l28-24"/><circle cx="39" cy="39" r="5.5" fill="#e2443b"/><circle cx="57" cy="43" r="5.5" fill="#e2443b"/>
            @break
        @case('micro')
            <g transform="rotate(38 48 48)"><path fill="#22304f" d="M39 40h18l-4 48H43z"/><path fill="#37476b" d="M39 40h7l1 48h-4z"/><rect x="35" y="34" width="26" height="8" rx="2" fill="#f3b63a"/><circle cx="48" cy="20" r="17" fill="#b9c2d3"/><path fill="none" stroke="#8793ab" stroke-width="2.2" d="M32 16h32M32 24h32M42 5v30M54 5v30"/></g><path fill="none" stroke="#e2566b" stroke-width="4" stroke-linecap="round" d="M34 12c-5 4-8 9-9 15M24 6C17 11 13 18 12 26"/>
            @break
        @case('casque')
            <path fill="none" stroke="#22304f" stroke-width="8" d="M17 58V48a31 31 0 0 1 62 0v10"/><rect x="9" y="50" width="19" height="33" rx="7" fill="#e2566b"/><rect x="68" y="50" width="19" height="33" rx="7" fill="#e2566b"/><path fill="#b8405a" d="M21 50h1a6 6 0 0 1 6 6v21a6 6 0 0 1-6 6h-1zM75 50h-1a6 6 0 0 0-6 6v21a6 6 0 0 0 6 6h1z"/><path fill="none" stroke="#2f6bd0" stroke-width="3.6" stroke-linejoin="round" d="M43 70V44l14-3v25"/><ellipse cx="39" cy="70" rx="5.5" ry="4.2" fill="#2f6bd0"/><ellipse cx="53" cy="66" rx="5.5" ry="4.2" fill="#2f6bd0"/>
            @break
        {{-- Informatique et économie. --}}
        @case('clavier')
            <path fill="none" stroke="#8793ab" stroke-width="3" d="M77 46c0-16-15-12-15-26"/><rect x="5" y="46" width="56" height="36" rx="5" fill="#22304f"/><path fill="#fff" d="M11 52h7v7h-7zM21 52h7v7h-7zM31 52h7v7h-7zM41 52h14v7H41zM11 62h12v7H11zM26 62h7v7h-7zM36 62h7v7h-7zM46 62h9v7h-9zM11 72h7v5h-7z"/><path fill="#7ea3e3" d="M21 72h24v5H21z"/><path fill="#fff" d="M48 72h7v5h-7z"/><rect x="65" y="46" width="24" height="37" rx="12" fill="#2f6bd0"/><path stroke="#fff" stroke-width="3.6" stroke-linecap="round" d="M77 53v7"/>
            @break
        @case('robot')
            <path stroke="#8793ab" stroke-width="4" d="M48 8v12"/><circle cx="48" cy="8" r="5" fill="#e2443b"/><path fill="none" stroke="#2f6bd0" stroke-width="6" stroke-linecap="round" d="m30 68-13 10M66 68l13 10"/><rect x="22" y="18" width="52" height="38" rx="9" fill="#2f6bd0"/><rect x="29" y="26" width="38" height="20" rx="8" fill="#0f2547"/><circle cx="39" cy="36" r="4.5" fill="#5fd0c6"/><circle cx="57" cy="36" r="4.5" fill="#5fd0c6"/><path fill="#8793ab" d="M14 30h8v14h-8zM74 30h8v14h-8zM42 56h12v6H42z"/><rect x="28" y="61" width="40" height="26" rx="6" fill="#7ea3e3"/><circle cx="42" cy="73" r="3.5" fill="#f8c84e"/><circle cx="54" cy="73" r="3.5" fill="#e2566b"/>
            @break
        @case('reseau')
            <path fill="none" stroke="#8793ab" stroke-width="3.6" d="M48 50v24M22 76V64h52v12"/><path fill="#fff" d="M24 52a14 14 0 0 1-1-28 21 21 0 0 1 40-3 16 16 0 0 1 9 31z"/><path fill="none" stroke="#2f6bd0" stroke-width="4" stroke-linecap="round" d="M37 33a16 16 0 0 1 22 0M42 39a9 9 0 0 1 12 0"/><circle cx="48" cy="45" r="2.8" fill="#2f6bd0"/><rect x="11" y="71" width="22" height="16" rx="3" fill="#22304f"/><rect x="37" y="71" width="22" height="16" rx="3" fill="#2f6bd0"/><rect x="63" y="71" width="22" height="16" rx="3" fill="#1e9e6a"/>
            @break
        @case('dossier')
            <path fill="#d8901c" d="M8 26a5 5 0 0 1 5-5h22l7 8h41a5 5 0 0 1 5 5v48H8z"/><path fill="#fff" d="M20 14h44v50H20z"/><path fill="none" stroke="#b9c2d3" stroke-width="3" stroke-linecap="round" d="M27 23h30M27 31h30"/><path fill="#f8c84e" d="M4 42h88l-5 40a5 5 0 0 1-5 5H14a5 5 0 0 1-5-5z"/>
            @break
        @case('tirelire')
            <path fill="#d9738a" d="M28 74h11v13H28zM58 74h11v13H58z"/><path fill="#f093a8" d="M44 34c22 0 36 10 38 26 1 14-14 22-34 22S12 74 12 58c0-3 1-6 2-8l-6-3v-8h9c6-4 15-5 27-5z"/><path fill="#d9738a" d="M22 40c-2-8 1-13 4-15 3 3 8 6 9 11z"/><circle cx="26" cy="49" r="2.8" fill="#22304f"/><path fill="none" stroke="#d9738a" stroke-width="4" stroke-linecap="round" d="M82 56c6 1 8-4 5-8"/><path fill="#22304f" d="M44 40h20v3.6H44z"/><circle cx="54" cy="21" r="12" fill="#d8901c"/><circle cx="54" cy="21" r="9" fill="#f8c84e"/><path stroke="#d8901c" stroke-width="3.2" stroke-linecap="round" d="M54 16v10"/>
            @break
        @case('boutique')
            <path fill="#8a5a34" d="M13 40h5v47h-5zM78 40h5v47h-5z"/><g fill="#f0762b"><circle cx="24" cy="57" r="6"/><circle cx="35" cy="57" r="6"/><circle cx="29.5" cy="49" r="6"/></g><g fill="#3fa24e"><circle cx="50" cy="56" r="7"/><circle cx="63" cy="56" r="7"/></g><circle cx="75" cy="57" r="5" fill="#e2443b"/><path fill="#a9713f" d="M9 62h78v25H9z"/><path fill="#8a5a34" d="M9 62h78v6H9z"/><path fill="#fff" d="M12 14h72l6 22H6z"/><path fill="#e2443b" d="M12 14h12l-3 22H6zM36 14h12v22H35zM60 14h12l4 22H61z"/><path fill="#b3261f" d="M6 36h15c0 10-15 10-15 0zM35 36h13c0 10-13 10-13 0zM61 36h15c0 10-15 10-15 0z"/><path fill="#dfe3ec" d="M21 36h14c0 10-14 10-14 0zM48 36h13c0 10-13 10-13 0zM76 36h14c0 10-14 10-14 0z"/>
            @break
    @endswitch
</svg>
