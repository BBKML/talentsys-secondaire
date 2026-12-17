<div class="flex flex-col gap-6">
    <x-ui.en-tete :titre="$roleId ? 'Modifier le rôle' : 'Composer un rôle'" sous-titre="Cochez les droits du rôle, module par module. Les droits sur les comptes, les rôles, la sécurité, les établissements et les sauvegardes restent réservés aux administrateurs.">
        <x-slot:actions>
            <x-ui.bouton variante="secondaire" :href="route('utilisateurs.roles')" wire:navigate>Annuler</x-ui.bouton>
            <x-ui.bouton type="submit" form="form-role" chargement="enregistrer">{{ $roleId ? 'Enregistrer' : 'Créer le rôle' }}</x-ui.bouton>
        </x-slot:actions>
    </x-ui.en-tete>

    <form id="form-role" wire:submit="enregistrer" class="flex flex-col gap-6">
        @error('role')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
        @if ($titulaires > 0)
            <x-ui.alerte ton="attention">{{ $titulaires }} compte{{ $titulaires > 1 ? 's ont' : ' a' }} ce rôle : leurs droits changeront dès l'enregistrement.</x-ui.alerte>
        @endif

        <x-ui.panneau>
            <div class="grid grid-cols-2 gap-4 p-5 max-md:grid-cols-1">
                <x-ui.champ libelle="Nom du rôle" nom="libelle" wire:model="libelle" placeholder="Secrétaire-comptable" />
                <x-ui.champ libelle="Description" nom="description" wire:model="description" facultatif placeholder="À quoi sert ce rôle" />
            </div>
        </x-ui.panneau>

        @include('livewire.utilisateurs.partiels.grille-droits')
    </form>
</div>
