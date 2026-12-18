@props(['cas', 'id', 'date' => null, 'compact' => false, 'iconeSeule' => false, 'libelle' => 'Envoyer par WhatsApp'])
{{-- S2-08 : lien wa.me pré-rempli (aucun envoi automatique). Le clic ouvre WhatsApp et note le
     message « préparé » dans l'historique de communication (noterWhatsApp, trait EnvoieParWhatsApp).
     icone-seule : l'icône WhatsApp seule, pour les listes (demande du responsable, 17/12/2026) ; le
     libellé (« … à la famille de X ») reste lu par les lecteurs d'écran et s'affiche au survol. --}}
@php
    $bouton = app(\App\Domaine\Communication\Services\MessagesWhatsApp::class)->bouton($cas, (int) $id, $date);
    $appel = "noterWhatsApp('".$cas."', ".(int) $id.($date ? ", '".$date."'" : '').')';
    $classes = $compact
        ? 'inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-encre-700'
        : 'inline-flex h-10 items-center justify-center gap-2 rounded-champ border border-trait-fort bg-white px-4 text-courant font-semibold text-texte shadow-pose hover:border-texte-3 hover:bg-survol';
@endphp
@if ($iconeSeule && $bouton['lien'])
    <a href="{{ $bouton['lien'] }}" target="_blank" rel="noopener" wire:click="{{ $appel }}" aria-label="{{ $libelle }}" title="{{ $libelle }}"
        {{ $attributes->merge(['class' => 'inline-flex size-10 items-center justify-center rounded-full text-succes transition-colors duration-150 hover:bg-succes-fond focus-visible:ring-3 focus-visible:ring-encre-100 focus-visible:outline-none']) }}>
        <x-ui.icone nom="whatsapp" taille="size-[22px]" />
    </a>
@elseif ($iconeSeule)
    <span role="img" aria-label="WhatsApp indisponible : {{ $bouton['erreur'] }}" title="WhatsApp indisponible : {{ $bouton['erreur'] }}" {{ $attributes->merge(['class' => 'inline-flex size-10 items-center justify-center text-texte-3']) }}>
        <x-ui.icone nom="whatsapp" taille="size-[22px]" />
    </span>
@elseif ($bouton['lien'])
    <a href="{{ $bouton['lien'] }}" target="_blank" rel="noopener" wire:click="{{ $appel }}" {{ $attributes->merge(['class' => $classes]) }}>
        <x-ui.icone nom="message" :taille="$compact ? 'size-4' : 'size-5'" /> Envoyer par WhatsApp
    </a>
@else
    <span {{ $attributes->merge(['class' => 'inline-flex items-start gap-1.5 text-sm text-texte-2']) }}>
        <x-ui.icone nom="message" taille="size-4" class="mt-0.5" /> WhatsApp indisponible : {{ $bouton['erreur'] }}
    </span>
@endif
