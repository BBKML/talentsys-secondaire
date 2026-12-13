@props(['libelle', 'nom', 'type' => 'text', 'facultatif' => false, 'aide' => null])
@php
    $erreur = $errors->first($nom);
    $id = 'champ-'.str_replace('.', '-', $nom);
@endphp
<div class="flex min-w-0 flex-col gap-1.5">
    <label for="{{ $id }}" class="text-sm font-semibold text-texte">
        {{ $libelle }} @if ($facultatif)<span class="font-normal text-texte-2">(facultatif)</span>@endif
    </label>
    <input id="{{ $id }}" type="{{ $type }}"
        @if ($erreur) aria-invalid="true" aria-describedby="{{ $id }}-erreur" @elseif ($aide) aria-describedby="{{ $id }}-aide" @endif
        {{ $attributes->merge(['class' => 'h-10 w-full rounded-champ border bg-white px-3 text-courant text-texte transition-[border-color,box-shadow] duration-150 hover:border-texte-3 placeholder:text-texte-3 focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none '.($erreur ? 'border-erreur' : 'border-trait-fort')]) }}>
    @if ($erreur)
        <p id="{{ $id }}-erreur" class="flex items-center gap-1.5 text-sm text-erreur"><x-ui.icone nom="alerte" taille="size-4" />{{ $erreur }}</p>
    @elseif ($aide)
        <p id="{{ $id }}-aide" class="text-sm text-texte-2">{{ $aide }}</p>
    @endif
</div>
