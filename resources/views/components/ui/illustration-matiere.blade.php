@props(['matiere', 'taille' => 'size-16', 'texte' => 'text-valeur', 'vide' => false])
{{--
    Illustration d'une matière (demande du 21/12/2026) : dessins maison, aplats sans contour, grille de 96.
    Décorative : le nom de la matière est toujours écrit à côté. Choisie d'après le libellé
    (IllustrationMatiere) ; une matière propre à l'établissement, sans dessin, garde ses deux lettres.
--}}
@php $dessin = \App\Domaine\Pedagogie\Support\IllustrationMatiere::pour($matiere); @endphp
@if ($dessin === null)
    <span {{ $attributes->merge(['class' => $taille.' flex shrink-0 items-center justify-center rounded-champ '.$texte.' font-bold '.($vide ? 'bg-discret text-texte-2' : 'bg-encre-50 text-encre-700')]) }} aria-hidden="true">{{ \App\Domaine\Pedagogie\Support\IllustrationMatiere::sigle($matiere) }}</span>
@else
<svg {{ $attributes->merge(['class' => $taille.' shrink-0 rounded-champ '.\App\Domaine\Pedagogie\Support\IllustrationMatiere::fond($dessin).($vide ? ' opacity-60 grayscale' : '')]) }} viewBox="0 0 96 96" aria-hidden="true" data-illustration="{{ $dessin }}">
    @switch($dessin)
        {{-- Livre ouvert et plume. --}}
        @case('francais')
            <path fill="#f3bcc8" d="M0 78h96v18H0z"/>
            <path fill="#9c2f45" d="M10 40c13-4 27-3 38 4 11-7 25-8 38-4v42c-13-4-27-3-38 4-11-7-25-8-38-4z"/>
            <path fill="#fff" d="M14 36c12-4 24-3 34 4v41c-10-7-22-8-34-4z"/>
            <path fill="#fdeef1" d="M82 36c-12-4-24-3-34 4v41c10-7 22-8 34-4z"/>
            <path fill="none" stroke="#d9a3ae" stroke-width="2.4" stroke-linecap="round" d="M20 46c7-1.6 14-1 21 2M20 54c7-1.6 14-1 21 2M20 62c7-1.6 14-1 21 2M20 70c5-1.2 9-1 13 .4"/>
            <path fill="#3f6fc4" d="M88 6C73 7 62 17 58 32l-3 15c9-1 19-6 25-15l-6 .5 8-5C86 21 88 14 88 6z"/>
            <path fill="#7ea3e3" d="M88 6C76 13 66 24 58.5 40L55 47c9-1 19-6 25-15l-6 .5 8-5C86 21 88 14 88 6z"/>
            <path fill="none" stroke="#22304f" stroke-width="2.4" stroke-linecap="round" d="M76 20C66 30 58 43 53 58"/>
            @break
        {{-- Tour à horloge et autobus rouge. --}}
        @case('anglais')
            <path fill="#fff" d="M6 34a6 6 0 0 1 6-6 8 8 0 0 1 15 1 5 5 0 0 1 0 10H12a6 6 0 0 1-6-5zM70 21a4.5 4.5 0 0 1 4.5-4.5 6 6 0 0 1 11 1 4 4 0 0 1 0 8H74.5A4.5 4.5 0 0 1 70 21z"/>
            <path fill="#aecbf2" d="M0 62h10v-8h10v8h8V50h8v46H0zM60 62h9v-9h9v9h10v-6h8v40H60z"/>
            <path fill="#8fb4e8" d="M0 82h96v14H0z"/>
            <path fill="#e8bd7e" d="M38 44h20v40H38z"/>
            <path fill="#d3a05e" d="M52 44h6v40h-6z"/>
            <path fill="#c08a48" d="M42 50h2.5v30H42zM47 50h2.5v30H47z"/>
            <path fill="#d9a865" d="M35 24h26v21H35z"/>
            <path fill="#c08a48" d="M34 22h28v3.5H34zM34 43.5h28V47H34z"/>
            <path fill="#2f4f8f" d="M37 22 46 7V3h4v4l9 15z"/>
            <circle cx="48" cy="34.5" r="7.5" fill="#fff"/>
            <path fill="none" stroke="#22304f" stroke-width="1.8" stroke-linecap="round" d="M48 30v4.5l3.2 2"/>
            <rect x="61" y="60" width="30" height="25" rx="3" fill="#d0342c"/>
            <path fill="#ffe9d6" d="M64.5 63.5h6v6h-6zM73 63.5h6v6h-6zM81.5 63.5h6v6h-6zM64.5 73.5h6v5h-6zM73 73.5h6v5h-6z"/>
            <path fill="#8f1f1a" d="M81.5 73.5h6V85h-6z"/>
            <circle cx="69" cy="86" r="4" fill="#22304f"/><circle cx="83" cy="86" r="4" fill="#22304f"/>
            <circle cx="69" cy="86" r="1.5" fill="#dfeafb"/><circle cx="83" cy="86" r="1.5" fill="#dfeafb"/>
            @break
        {{-- Éventail. --}}
        @case('espagnol')
            <circle cx="76" cy="20" r="10" fill="#f8c84e"/>
            <path fill="#f6c3a6" d="M0 80h96v16H0z"/>
            <path fill="#c5302b" d="M48 80 6.4 56A48 48 0 0 1 89.6 56z"/>
            <path fill="#f3bd3c" d="M48 80 14.2 60.5A39 39 0 0 1 81.8 60.5z"/>
            <path fill="#da453c" d="M48 80 19.4 63.5A33 33 0 0 1 76.6 63.5z"/>
            <path fill="none" stroke="#7d1b1b" stroke-width="1.8" stroke-linecap="round" d="M48 80 6.4 56M48 80 17 43.4M48 80 32 35M48 80V32M48 80 64 35M48 80l31-36.6M48 80l41.6-24"/>
            <circle cx="48" cy="80" r="4" fill="#5b1414"/><circle cx="48" cy="80" r="1.5" fill="#f8c84e"/>
            @break
        {{-- Porte de Brandebourg. --}}
        @case('allemand')
            <path fill="#fff" d="M8 26a5 5 0 0 1 5-5 7 7 0 0 1 13 1 4.5 4.5 0 0 1 0 9H13a5 5 0 0 1-5-5z"/>
            <path fill="#cfc3f0" d="M0 80h96v16H0z"/>
            <path fill="#b8894e" d="M12 46h72v34H12z"/>
            <path fill="#7d5a30" d="M20 50h7v30h-7zM34 50h7v30h-7zM55 50h7v30h-7zM69 50h7v30h-7z"/>
            <path fill="#5b3f20" d="M44 50h8v30h-8z"/>
            <path fill="#efd2a2" d="M12 48h8v32h-8zM27 48h7v32h-7zM41 48h4v32h-4zM51 48h4v32h-4zM62 48h7v32h-7zM76 48h8v32h-8z"/>
            <path fill="#dcb577" d="M8 40h80v8H8zM10 78h76v5H10z"/>
            <path fill="#efd2a2" d="M20 30h56v10H20z"/>
            <path fill="#c99d5d" d="M18 28h60v3.5H18zM26 34h8v3.5h-8zM40 34h16v3.5H40zM62 34h8v3.5h-8z"/>
            <path fill="#2f7d6b" d="M38 28v-4c0-3 2-5 5-5l1-4 3 3 1-6 1 6 3-3 1 4c3 0 5 2 5 5v4z"/>
            <path fill="#22304f" d="M87 10h2.5v70H87zM66 12h21v5H66z"/><path fill="#d0342c" d="M66 17h21v5H66z"/><path fill="#f8c84e" d="M66 22h21v5H66z"/>
            @break
        {{-- Globe terrestre, l'Afrique au centre et la Côte d'Ivoire marquée. --}}
        @case('histoire-geo')
            <path fill="#a9dedb" d="M0 80h96v16H0z"/>
            <path fill="#8a5a34" d="M30 84c0-4 6-7 18-7s18 3 18 7z"/>
            <path fill="#a9713f" d="M45 70h6v10h-6z"/>
            <path fill="none" stroke="#a9713f" stroke-width="4" stroke-linecap="round" d="M29 13a35 35 0 1 0 45 50"/>
            <circle cx="50" cy="40" r="28" fill="#4a9fd8"/>
            <path fill="#6fb8e8" d="M50 12a28 28 0 0 0-22 45c-3-19 6-37 30-44a28 28 0 0 0-8-1z"/>
            <path fill="#66b25f" stroke="#66b25f" stroke-width="2" stroke-linejoin="round" d="m42 22 8-1.5 2.5 3L60 23l2.5 6 2.5 6 5 1-1.5 4-5 5.5-.5 6-3.5 4.5-3 4-3.5-.5-2-7 .5-5-2.5-4.5-3.5-1.5-5.5 1-4-5 .5-5 3.5-5z"/>
            <path fill="#66b25f" d="M67 50c1.5-1 3-2 3-3 1.5 2 .5 6-1.5 9-1.5.5-2.5-3-1.5-6zM45.5 12.4A28 28 0 0 1 73 24l-4.5 3-7-3.5-4-4-6 .5-4-1.5-3.5-.5zM22.5 36c2-1 5 0 5.5 3s-1 6-3 8a28 28 0 0 1-2.5-11z"/>
            <circle cx="43" cy="39.5" r="3.2" fill="#fff"/><circle cx="43" cy="39.5" r="2" fill="#f0762b"/>
            @break
        {{-- Balance de la justice et lauriers. --}}
        @case('edhc')
            <path fill="#bcd3f5" d="M0 80h96v16H0z"/>
            <path fill="#2f8a57" d="M20 78c-10-8-15-19-14-32 2 1 4 3 5 6 0-5 1-9 4-12 2 4 2 8 0 12 3-2 6-3 9-2-1 5-4 8-8 9 4 0 7 1 9 4-4 3-8 3-12 1 4 3 8 7 11 12zM76 78c10-8 15-19 14-32-2 1-4 3-5 6 0-5-1-9-4-12-2 4-2 8 0 12-3-2-6-3-9-2 1 5 4 8 8 9-4 0-7 1-9 4 4 3 8 3 12 1-4 3-8 7-11 12z"/>
            <path fill="#1d428a" d="M46 20h4v56h-4z"/>
            <path fill="#2f5fb3" d="M32 84c0-5 6-9 16-9s16 4 16 9z"/>
            <path fill="none" stroke="#1d428a" stroke-width="3.6" stroke-linecap="round" d="M24 30c8-4 16-6 24-6s16 2 24 6"/>
            <circle cx="48" cy="18" r="5" fill="#f3b63a"/>
            <path fill="none" stroke="#5f89d2" stroke-width="1.8" stroke-linejoin="round" d="m24 30-9 24M24 30l9 24M72 30l-9 24M72 30l9 24"/>
            <path fill="#f3b63a" d="M12 54h24a12 9 0 0 1-24 0zM60 54h24a12 9 0 0 1-24 0z"/>
            <path fill="#fbd67c" d="M12 54h24v2.5H12zM60 54h24v2.5H60z"/>
            <path fill="#e2566b" d="M24 53c-5-3-7-6-6-9 1-2.5 4.5-2.5 6 0 1.5-2.5 5-2.5 6 0 1 3-1 6-6 9z"/>
            <circle cx="69" cy="47" r="2.8" fill="#7a4a2b"/><circle cx="76" cy="47" r="2.8" fill="#c98a5e"/>
            <path fill="#1e9e6a" d="M65 54c0-3 1.6-4.5 4-4.5s3 1 3.5 2c.5-1 1.6-2 3.5-2 2.4 0 4 1.5 4 4.5z"/>
            @break
        {{-- Chouette de la sagesse, sur deux livres. --}}
        @case('philosophie')
            <circle cx="76" cy="20" r="11" fill="#fff"/><circle cx="71.5" cy="17.5" r="9.5" fill="#eae4fa"/>
            <path fill="#fff" d="m16 16 1.3 3.2 3.2 1.3-3.2 1.3L16 25l-1.3-3.2-3.2-1.3 3.2-1.3zM24 38l1 2.4 2.4 1-2.4 1-1 2.4-1-2.4-2.4-1 2.4-1z"/>
            <path fill="#cdc0f0" d="M0 84h96v12H0z"/>
            <rect x="16" y="78" width="64" height="9" rx="2" fill="#2f7d9e"/><path fill="#fff" d="M22 80.5h58v4H22z"/>
            <rect x="22" y="69" width="54" height="9" rx="2" fill="#d2566b"/><path fill="#fff" d="M22 71.5h48v4H22z"/>
            <path fill="#6a4fa3" d="M26 22c5 1 9 3 12 5 6-2 14-2 20 0 3-2 7-4 12-5-1 5-1 9-1 13v14c0 13-9 21-21 21s-21-8-21-21V35c0-4 0-8-1-13z"/>
            <path fill="#54408a" d="M27 42c-4 7-4 17 3 23 4-5 5-14-3-23zM69 42c4 7 4 17-3 23-4-5-5-14 3-23z"/>
            <path fill="#cbb8f0" d="M48 48c8 0 13 5 13 11 0 7-6 11-13 11s-13-4-13-11c0-6 5-11 13-11z"/>
            <path fill="none" stroke="#9a80cf" stroke-width="2" stroke-linecap="round" d="m41 56 3 2 3-2M49 56l3 2 3-2M45 63l3 2 3-2"/>
            <circle cx="38.5" cy="39" r="9.5" fill="#fff"/><circle cx="57.5" cy="39" r="9.5" fill="#fff"/>
            <circle cx="40" cy="39.5" r="5" fill="#22304f"/><circle cx="56" cy="39.5" r="5" fill="#22304f"/>
            <circle cx="41.8" cy="37.5" r="1.7" fill="#fff"/><circle cx="57.8" cy="37.5" r="1.7" fill="#fff"/>
            <path fill="#f3b63a" d="m44.5 45 3.5-3 3.5 3-3.5 6zM39 68.5h6v3.5h-6zM51 68.5h6v3.5h-6z"/>
            @break
        {{-- Équerre, compas et signes. --}}
        @case('mathematiques')
            <path fill="#c9dcf7" d="M0 80h96v16H0z"/>
            <path fill="none" stroke="#fff" stroke-width="1.6" d="M0 24h96M0 44h96M0 64h96M16 0v80M36 0v80M56 0v80M76 0v80"/>
            <path fill="#2f6bd0" fill-rule="evenodd" d="M12 24v60h60zm11 27v22h22z"/>
            <path fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" d="M12 34h4M12 44h6M12 54h4M12 64h6M12 74h4M22 84v-4M32 84v-6M42 84v-4M52 84v-6"/>
            <path fill="none" stroke="#e2566b" stroke-width="3" stroke-linecap="round" d="M46 63a27 27 0 0 1 42 2"/>
            <path fill="#22304f" d="m65.5 20 4 1.5L52 66l-3 3 .3-4.5zM70.5 20l-4 1.5L82 66l3 3-.3-4.5z"/>
            <circle cx="68" cy="20" r="6" fill="#f3b63a"/><path fill="#22304f" d="M66 7h4v8h-4z"/><circle cx="68" cy="20" r="2" fill="#fff"/>
            <path fill="none" stroke="#1e9e6a" stroke-width="4" stroke-linecap="round" d="M34 13v12M28 19h12"/>
            <path fill="none" stroke="#7b5ec4" stroke-width="4" stroke-linecap="round" d="m82 30 8 8M90 30l-8 8"/>
            @break
        {{-- Fiole, tube à essai et atome. --}}
        @case('physique-chimie')
            <path fill="#d5c9f3" d="M0 80h96v16H0z"/>
            <g fill="none" stroke="#7b5ec4" stroke-width="2.2"><ellipse cx="73" cy="24" rx="17" ry="6.5"/><ellipse cx="73" cy="24" rx="17" ry="6.5" transform="rotate(60 73 24)"/><ellipse cx="73" cy="24" rx="17" ry="6.5" transform="rotate(120 73 24)"/></g>
            <circle cx="73" cy="24" r="4.5" fill="#e2566b"/><circle cx="90" cy="24" r="2.5" fill="#f3b63a"/><circle cx="64.5" cy="9.3" r="2.5" fill="#1e9e6a"/>
            <path fill="#fff" d="M30 22h18v22l19 34c2.5 4.5 0 8-5 8H16c-5 0-7.5-3.5-5-8l19-34z"/>
            <path fill="#2bb3a8" d="M23.3 56h31.4L67 78c2.5 4.5 0 8-5 8H16c-5 0-7.5-3.5-5-8z"/>
            <path fill="#5fd0c6" d="M23.3 56h31.4l2.8 5c-7 4-13-2-20-1-6 1-11 3-17 1z"/>
            <rect x="27" y="17" width="24" height="6" rx="3" fill="#a9a3c9"/>
            <circle cx="32" cy="72" r="3.5" fill="#d8f6f2"/><circle cx="44" cy="68" r="2.5" fill="#d8f6f2"/><circle cx="50" cy="77" r="3" fill="#d8f6f2"/><circle cx="38" cy="48" r="2.5" fill="#2bb3a8"/><circle cx="41" cy="38" r="1.8" fill="#2bb3a8"/>
            <path fill="#fff" d="M74 50h12v30a6 6 0 0 1-12 0z"/><path fill="#f0763c" d="M74 62h12v18a6 6 0 0 1-12 0z"/><rect x="72" y="47" width="16" height="4.5" rx="2.2" fill="#a9a3c9"/>
            @break
        {{-- Jeune plant, ses racines dans la terre, soleil et coccinelle. --}}
        @case('svt')
            <circle cx="20" cy="20" r="10" fill="#f8c84e"/>
            <path fill="none" stroke="#f8c84e" stroke-width="2.6" stroke-linecap="round" d="M20 4.5V2M20 38v-2.5M4.5 20H2M38 20h-2.5M9 9 7.3 7.3M32.7 32.7 31 31M9 31l-1.7 1.7M32.7 7.3 31 9"/>
            <path fill="#8a5a34" d="M0 66c16-5 32-5 48-2s32 3 48-1v33H0z"/>
            <path fill="#6fb35a" d="M0 66c16-5 32-5 48-2s32 3 48-1v5c-16 4-32 4-48 1s-32-3-48 2z"/>
            <path fill="none" stroke="#e8cfae" stroke-width="2.4" stroke-linecap="round" d="M50 68v20M50 74c-6 2-10 5-13 10M50 74c6 2 10 5 13 10M50 82c-3 1-5 3-6 6M50 82c3 1 5 3 6 6"/>
            <path fill="none" stroke="#2f7d3a" stroke-width="4" stroke-linecap="round" d="M50 68c0-14 0-26-1-38"/>
            <path fill="#3fa24e" d="M49 48C35 50 25 43 23 28c15-1 25 6 26 20z"/>
            <path fill="#64c06d" d="M49 48C45 38 36 31 23 28c15-1 25 6 26 20z"/>
            <path fill="#3fa24e" d="M50 40c1-17 12-26 31-26 0 18-12 28-31 26z"/>
            <path fill="#64c06d" d="M50 40C56 28 66 19 81 14c0 18-12 28-31 26z"/>
            <path fill="#64c06d" d="M49 31c-5-6-5-13 0-20 5 7 5 14 0 20z"/>
            <ellipse cx="75" cy="59" rx="7" ry="5.5" fill="#d0342c"/><path fill="#22304f" d="M81 55a4 4 0 0 1 0 8z"/><circle cx="73" cy="57" r="1.3" fill="#22304f"/><circle cx="77" cy="61" r="1.3" fill="#22304f"/><circle cx="72" cy="61.5" r="1.2" fill="#22304f"/>
            @break
        {{-- Ballon sur la piste d'athlétisme, et médaille. --}}
        @case('eps')
            <path fill="#d9603f" d="M0 56h96v40H0z"/>
            <path fill="none" stroke="#fff" stroke-width="2.4" d="M0 66h96M0 78h96M0 92h96"/>
            <path fill="#6fb35a" d="M0 50h96v7H0z"/>
            <path fill="#2f6bd0" d="M71 4h9l-4 22h-6z"/><path fill="#e2566b" d="M87 4h-9l3 22h6z"/>
            <circle cx="78" cy="33" r="10" fill="#f3b63a"/><circle cx="78" cy="33" r="7" fill="#fbd67c"/><path fill="#d8901c" d="m78 27.5 1.7 3.4 3.8.6-2.7 2.7.6 3.8-3.4-1.8-3.4 1.8.6-3.8-2.7-2.7 3.8-.6z"/>
            <ellipse cx="38" cy="86" rx="24" ry="4" fill="#b4482c"/>
            <circle cx="38" cy="60" r="25" fill="#fff"/><path fill="#22304f" d="M38 51L46.6 57.2L43.3 67.3L32.7 67.3L29.4 57.2zM30.7 36.1A25 25 0 0 1 45.3 36.1L43 41.2L38 43.5L33 41.2zM58.5 45.7A25 25 0 0 1 63 59.6L57.5 59L53.7 54.9L54.4 49.4zM58 75A25 25 0 0 1 46.1 83.6L45 78.2L47.7 73.3L53.2 72.3zM29.9 83.6A25 25 0 0 1 18 75L22.8 72.3L28.3 73.3L31 78.2zM13 59.6A25 25 0 0 1 17.5 45.7L21.6 49.4L22.3 54.9L18.5 59z"/><path fill="none" stroke="#22304f" stroke-width="1.6" d="M38 51L38 43.5M43 41.2L54.4 49.4M46.6 57.2L53.7 54.9M57.5 59L53.2 72.3M43.3 67.3L47.7 73.3M45 78.2L31 78.2M32.7 67.3L28.3 73.3M22.8 72.3L18.5 59M29.4 57.2L22.3 54.9M21.6 49.4L33 41.2"/>
            @break
        {{-- Palette et pinceau. --}}
        @case('arts-plastiques')
            <path fill="#f3bcc8" d="M0 82h96v14H0z"/>
            <path fill="#d9a05b" d="M46 20C23 20 7 34 7 53s15 33 36 33c7 0 10-4 9-9-1-6 2-10 9-10h8c10 0 16-6 16-16 0-19-16-31-39-31z"/>
            <path fill="#efc78c" d="M46 17C23 17 7 31 7 50s15 33 36 33c7 0 10-4 9-9-1-6 2-10 9-10h8c10 0 16-6 16-16 0-19-16-31-39-31z"/>
            <circle cx="24" cy="45" r="7" fill="#d0342c"/><circle cx="38" cy="31" r="7" fill="#f3a712"/><circle cx="57" cy="29" r="7" fill="#2f9e5e"/><circle cx="71" cy="42" r="7" fill="#2f6bd0"/><circle cx="24" cy="63" r="6" fill="#7b5ec4"/>
            <circle cx="22" cy="43" r="2" fill="#f09a94"/><circle cx="36" cy="29" r="2" fill="#fbd98f"/><circle cx="55" cy="27" r="2" fill="#93d8ae"/><circle cx="69" cy="40" r="2" fill="#9cbcf0"/>
            <circle cx="41" cy="67" r="5.5" fill="#fbe3e8"/>
            <path fill="#22304f" d="m91 83-4 4-28-25 5-6z"/><path fill="#c3c8d4" d="m64 56-5 6-7-6 5-6z"/><path fill="#e2566b" d="m57 50-5 6c-6 0-11-4-14-13 9 0 15 2 19 7z"/>
            @break
        {{-- Djembé et notes de musique. --}}
        @case('musique')
            <path fill="#f6c3a6" d="M0 80h96v16H0z"/>
            <path fill="#8c4526" d="M16 30h48c0 18-6 28-14 33l5 25H25l5-25c-8-5-14-15-14-33z"/>
            <path fill="#a9583a" d="M16 30h20c0 18-2 28-3 33l-3 25h-5l5-25c-8-5-14-15-14-33z"/>
            <path fill="none" stroke="#f8e3c4" stroke-width="2.2" stroke-linejoin="round" d="m17 34 7 20 7-18 9 21 9-21 7 18 7-20"/>
            <path fill="#f3b63a" d="M29 62h22v4.5H29zM25.5 84h29l.8 4H24.7z"/>
            <ellipse cx="40" cy="30" rx="25" ry="8" fill="#d0342c"/><ellipse cx="40" cy="28" rx="25" ry="8" fill="#fbeed8"/><ellipse cx="40" cy="28" rx="14" ry="4" fill="#ecd3ab"/>
            <path fill="none" stroke="#2f4f8f" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" d="M75 32V12l13-3v19"/><ellipse cx="71.5" cy="33" rx="4.5" ry="3.5" fill="#2f4f8f"/><ellipse cx="84.5" cy="29" rx="4.5" ry="3.5" fill="#2f4f8f"/>
            <path fill="none" stroke="#1e9e6a" stroke-width="3" stroke-linecap="round" d="M78 66V48c1 4 6 4 7 9"/><ellipse cx="74.5" cy="67" rx="4.5" ry="3.5" fill="#1e9e6a"/>
            @break
        {{-- Ordinateur portable. --}}
        @case('informatique')
            <path fill="#a9dedb" d="M0 78h96v18H0z"/>
            <rect x="15" y="20" width="66" height="48" rx="5" fill="#22304f"/><rect x="20" y="25" width="56" height="38" rx="2" fill="#2f5fb3"/>
            <path fill="none" stroke="#fff" stroke-width="3.6" stroke-linecap="round" stroke-linejoin="round" d="m37 36-8 8 8 8M59 36l8 8-8 8"/><path fill="none" stroke="#f8c84e" stroke-width="3.6" stroke-linecap="round" d="m51 33-6 22"/>
            <path fill="#8793ab" d="M6 72h84v3c0 5-3 8-8 8H14c-5 0-8-3-8-8z"/><path fill="#b9c2d3" d="M6 70h84v5H6z"/><path fill="#8793ab" d="M39 70h18v3H39z"/>
            <circle cx="80" cy="20" r="11" fill="#1e9e6a"/><path fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" d="m75 20.5 3.5 3.5 6.5-7"/>
            @break
        {{-- Barres qui montent et pièces. --}}
        @case('economie')
            <path fill="#bfe3c7" d="M0 80h96v16H0z"/>
            <path fill="#7cc48f" d="M14 58h14v26H14z"/><path fill="#3fa24e" d="M34 46h14v38H34z"/><path fill="#1e7a4c" d="M54 32h14v52H54z"/>
            <path fill="none" stroke="#e2566b" stroke-width="3.6" stroke-linecap="round" stroke-linejoin="round" d="m14 44 20-14 12 5 24-22M58 12h13v13"/>
            <path fill="#d8901c" d="M66 76h24v8c0 3-5 5-12 5s-12-2-12-5z"/><ellipse cx="78" cy="76" rx="12" ry="5" fill="#f3b63a"/>
            <path fill="#d8901c" d="M66 66h24v6c0 3-5 5-12 5s-12-2-12-5z"/><ellipse cx="78" cy="66" rx="12" ry="5" fill="#f8c84e"/><ellipse cx="78" cy="66" rx="7" ry="2.6" fill="#f3b63a"/>
            @break
    @endswitch
</svg>
@endif
