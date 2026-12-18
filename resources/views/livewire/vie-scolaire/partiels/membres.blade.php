<fieldset class="flex flex-col gap-3">
    <legend class="mb-1 text-sm font-semibold">{{ $titreMembres ?? 'Membres du conseil (trois au moins)' }}</legend>
    <p class="text-sm text-texte-2">{{ $aideMembres ?? 'Noms repris de l’établissement et de la classe de l’élève. Pour remplacer un nom ou une qualité, tapez par-dessus ou choisissez dans la liste proposée ; une ligne sans nom est ignorée.' }}</p>
    <ol class="flex flex-col gap-2">
        @foreach ($membres as $i => $membre)
            <li wire:key="membre-{{ $i }}" class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-2 gap-y-2 rounded-champ border border-trait p-2.5">
                <input type="text" list="membres-noms" autocomplete="off" wire:model.live.change="membres.{{ $i }}.nom" placeholder="Nom" aria-label="Nom du membre {{ $i + 1 }}" class="h-10 min-w-0 rounded-champ border border-trait-fort px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none font-semibold">
                <x-ui.bouton variante="discret" class="row-span-2 h-10 px-2.5" wire:click="retirerMembre({{ $i }})" aria-label="Retirer le membre {{ $i + 1 }}{{ $membre['nom'] !== '' ? ' ('.$membre['nom'].')' : '' }}">Retirer</x-ui.bouton>
                <input type="text" list="membres-qualites" autocomplete="off" wire:model="membres.{{ $i }}.qualite" placeholder="Qualité (fonction)" aria-label="Qualité du membre {{ $i + 1 }}" class="h-10 min-w-0 rounded-champ border border-trait-fort px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
            </li>
        @endforeach
    </ol>
    <datalist id="membres-noms">
        @foreach ($suggestionsMembres['noms'] as $nomPropose => $qualitePropose)
            <option value="{{ $nomPropose }}">{{ $qualitePropose }}</option>
        @endforeach
    </datalist>
    <datalist id="membres-qualites">
        @foreach ($suggestionsMembres['qualites'] as $qualitePropose)
            <option value="{{ $qualitePropose }}"></option>
        @endforeach
    </datalist>
    <div><x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ajouterMembre">Ajouter un membre</x-ui.bouton></div>
</fieldset>
