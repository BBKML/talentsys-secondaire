@props(['libelle', 'nom', 'type' => 'text', 'facultatif' => false, 'aide' => null, 'icone' => null, 'grand' => false])
{{-- « icone » : une icône dans le champ, à gauche ; « grand » : champ et libellé agrandis dès 640 px (page de connexion). --}}
@php
    $erreur = $errors->first($nom);
    $id = 'champ-'.str_replace('.', '-', $nom);
    $motDePasse = $type === 'password';
    $marges = ($icone ? ($grand ? 'pl-10 sm:pl-12' : 'pl-10') : 'pl-3').' '.($motDePasse ? ($grand ? 'pr-[6.5rem] sm:pr-32' : 'pr-28') : 'pr-3');
    $tailleIcone = $grand ? 'size-4 sm:size-5' : 'size-4';
@endphp
<div class="champ-saisie flex min-w-0 flex-col {{ $grand ? 'gap-2' : 'gap-1.5' }}">
    <label for="{{ $id }}" class="{{ $grand ? 'text-courant font-semibold text-encre-900 sm:text-intertitre' : 'text-sm font-semibold text-texte' }}">
        {{ $libelle }} @if ($facultatif)<span class="font-normal text-texte-2">(facultatif)</span>@endif
    </label>
    {{-- Mot de passe : « Afficher » vérifie ce qu'on a tapé, surtout sur téléphone (20/12/2026). --}}
    <div class="relative" @if ($motDePasse) x-data="{ visible: false }" @endif>
        @if ($icone)
            <x-ui.icone :nom="$icone" :taille="$tailleIcone" class="pointer-events-none absolute top-1/2 -translate-y-1/2 text-texte-2 {{ $grand ? 'left-3 sm:left-4' : 'left-3' }}" />
        @endif
        <input id="{{ $id }}" type="{{ $type }}" @if ($motDePasse) x-bind:type="visible ? 'text' : 'password'" @endif
            @if ($erreur) aria-invalid="true" aria-describedby="{{ $id }}-erreur" @elseif ($aide) aria-describedby="{{ $id }}-aide" @endif
            {{ $attributes->merge(['class' => ($grand ? 'h-12 text-courant sm:h-14 sm:text-intertitre' : 'h-10 text-courant').' '.$marges.' w-full rounded-champ border bg-white text-texte transition-[border-color,box-shadow] duration-150 hover:border-texte-3 placeholder:text-texte-3 focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none '.($erreur ? 'border-erreur' : 'border-trait-fort')]) }}>
        @if ($motDePasse)
            <button type="button" x-on:click="visible = ! visible" x-bind:aria-pressed="visible.toString()" aria-controls="{{ $id }}"
                class="absolute inset-y-1 right-1 flex items-center gap-1.5 rounded-champ font-semibold text-encre-600 hover:bg-encre-50 focus-visible:ring-3 focus-visible:ring-encre-100 focus-visible:outline-none {{ $grand ? 'px-2.5 text-sm sm:px-3 sm:text-intertitre' : 'px-2.5 text-sm' }}">
                <span x-show="! visible" class="flex items-center gap-1.5"><x-ui.icone nom="oeil" :taille="$tailleIcone" />Afficher</span>
                <span x-show="visible" x-cloak class="flex items-center gap-1.5"><x-ui.icone nom="oeil-barre" :taille="$tailleIcone" />Masquer</span>
            </button>
        @endif
    </div>
    @if ($erreur)
        <p id="{{ $id }}-erreur" class="flex items-center gap-1.5 text-sm text-erreur"><x-ui.icone nom="alerte" taille="size-4" />{{ $erreur }}</p>
    @elseif ($aide)
        <p id="{{ $id }}-aide" class="text-sm text-texte-2">{{ $aide }}</p>
    @endif
</div>
