@props(['cas', 'id', 'date' => null, 'compact' => false])
{{-- S2-08 : lien wa.me pré-rempli (aucun envoi automatique). Le clic ouvre WhatsApp et note le
     message « préparé » dans l'historique de communication (noterWhatsApp, trait EnvoieParWhatsApp). --}}
@php
    $bouton = app(\App\Domaine\Communication\Services\MessagesWhatsApp::class)->bouton($cas, (int) $id, $date);
    $appel = "noterWhatsApp('".$cas."', ".(int) $id.($date ? ", '".$date."'" : '').')';
    $classes = $compact
        ? 'inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-encre-700'
        : 'inline-flex h-10 items-center justify-center gap-2 rounded-champ border border-trait-fort bg-white px-4 text-courant font-semibold text-texte shadow-pose hover:border-texte-3 hover:bg-survol';
@endphp
@if ($bouton['lien'])
    <a href="{{ $bouton['lien'] }}" target="_blank" rel="noopener" wire:click="{{ $appel }}" {{ $attributes->merge(['class' => $classes]) }}>
        <x-ui.icone nom="message" :taille="$compact ? 'size-4' : 'size-5'" /> Envoyer par WhatsApp
    </a>
@else
    <span {{ $attributes->merge(['class' => 'inline-flex items-start gap-1.5 text-sm text-texte-2']) }}>
        <x-ui.icone nom="message" taille="size-4" class="mt-0.5" /> WhatsApp indisponible : {{ $bouton['erreur'] }}
    </span>
@endif
