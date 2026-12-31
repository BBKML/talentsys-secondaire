@props(['annee' => null])
{{-- Pages de réglage des frais (dates, corrections, modes de paiement) : retour à « Frais de scolarité ». --}}
@can('tarifs.modifier')
    <a href="{{ route('frais', $annee ? ['annee' => $annee] : []) }}" wire:navigate class="inline-flex min-h-11 items-center gap-1 self-start text-courant font-semibold text-encre-700 hover:underline">
        <x-ui.icone nom="chevron-gauche" taille="size-4" />Frais de scolarité
    </a>
@endcan
