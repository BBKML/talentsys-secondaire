<fieldset class="flex flex-col gap-3">
    <legend class="mb-1 text-sm font-semibold">{{ $titreMembres ?? 'Membres du conseil (trois au moins)' }}</legend>
    @foreach ($membres as $i => $membre)
        <div wire:key="membre-{{ $i }}" class="grid grid-cols-2 gap-3">
            <input type="text" wire:model="membres.{{ $i }}.nom" placeholder="Nom" aria-label="Nom du membre {{ $i + 1 }}" class="h-10 rounded-champ border border-trait-fort px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
            <input type="text" wire:model="membres.{{ $i }}.qualite" placeholder="Qualité" aria-label="Qualité du membre {{ $i + 1 }}" class="h-10 rounded-champ border border-trait-fort px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
        </div>
    @endforeach
    <div><x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ajouterMembre">Ajouter un membre</x-ui.bouton></div>
</fieldset>
