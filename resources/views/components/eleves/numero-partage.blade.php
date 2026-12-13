{{-- S2-11 : numéro déjà porté par d'autres responsables. Avec un choix (inscription, ajout d'un responsable) :
     « même personne » ou « autre parent avec le même numéro ». Sans choix (correction d'une fiche) : avertissement.
     Props : connus (list<array{tuteur: Tuteur, enfants: string}>), modele (préfixe wire:model, avec choix),
     choix (valeur actuelle), nomDifferent (bool), plusieurs (bool). --}}
@props(['connus' => [], 'modele' => null, 'choix' => '', 'nomDifferent' => false])
<div class="flex flex-col gap-3 rounded-champ border border-encre-100 bg-encre-50 px-4 py-3 text-courant">
    <p class="font-semibold">Ce numéro est déjà celui de :</p>
    <ul class="flex flex-col gap-1">
        @foreach ($connus as $connu)
            <li wire:key="numero-connu-{{ $connu['tuteur']->id }}">
                <span class="font-semibold">{{ $connu['tuteur']->nom }} {{ $connu['tuteur']->prenoms }}</span>
                <span class="text-texte-2">· {{ $connu['enfants'] }}</span>
            </li>
        @endforeach
    </ul>
    @if ($modele)
        <fieldset class="flex flex-col gap-2">
            <legend class="sr-only">Ce responsable est-il la même personne ?</legend>
            <label class="flex items-center gap-2.5">
                <input type="radio" value="meme" wire:model.live="{{ $modele }}.choix_numero" class="size-4 accent-encre-600">
                C’est la même personne
            </label>
            @if ($choix === 'meme' && count($connus) > 1)
                <select wire:model.live="{{ $modele }}.tuteur_existant" aria-label="Personne déjà connue" class="ml-6 h-10 w-fit rounded-champ border border-trait-fort bg-white px-3 focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                    <option value="">Choisir la personne</option>
                    @foreach ($connus as $connu)
                        <option value="{{ $connu['tuteur']->id }}">{{ $connu['tuteur']->nom }} {{ $connu['tuteur']->prenoms }}</option>
                    @endforeach
                </select>
            @endif
            <label class="flex items-center gap-2.5">
                <input type="radio" value="autre" wire:model.live="{{ $modele }}.choix_numero" class="size-4 accent-encre-600">
                Un autre parent avec le même numéro
            </label>
        </fieldset>
        @if ($choix === '' && $nomDifferent)
            <p class="text-sm font-semibold text-attention">Le nom saisi diffère de celui déjà connu : choisissez l’une des deux réponses.</p>
        @endif
    @endif
    <p class="text-sm text-texte-2">Le compte du portail lié à ce numéro verra les enfants de toutes ces fiches.</p>
</div>
