{{-- Cases des rôles d'un compte dans un campus (panneau de la page Utilisateurs). --}}
<div wire:key="roles-{{ $entite->id }}" data-cases class="flex flex-col gap-2 @if ($plusieursEntites) rounded-champ border border-trait p-3 @endif">
    <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
        @if ($plusieursEntites)<span class="text-sm font-semibold">{{ $entite->nom }}</span>@endif
        <x-ui.tout-cocher :nombre="count($rolesDisponibles)" class="-ml-1.5" />
    </div>
    <div class="grid grid-cols-2 gap-x-4 gap-y-2 max-sm:grid-cols-1">
        @foreach ($rolesDisponibles as $role => $definition)
            <label class="flex items-center gap-2.5 text-courant">
                <input type="checkbox" wire:model="roles.{{ $entite->id }}.{{ $role }}" class="size-[18px] accent-encre-600">
                {{ $definition['libelle'] }}
            </label>
        @endforeach
    </div>
</div>
