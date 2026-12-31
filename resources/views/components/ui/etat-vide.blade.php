@props(['titre', 'texte' => null])
{{-- Un état vide dit quoi faire, avec un seul bouton (UX-09). --}}
<div {{ $attributes->merge(['class' => 'flex flex-col items-center gap-3 px-6 py-10 text-center']) }}>
    <span class="dessin-sujet h-24 w-40" aria-hidden="true"></span>
    <p class="text-courant font-semibold">{{ $titre }}</p>
    @if ($texte)<p class="max-w-md text-sm text-texte-2">{{ $texte }}</p>@endif
    {{ $slot }}
</div>
