<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Double authentification" sous-titre="Choisissez les rôles pour lesquels un code TOTP est obligatoire." />

    <x-ui.panneau titre="Rôles concernés">
        <form wire:submit="enregistrer" class="flex flex-col gap-4 px-5 pb-5">
            <p class="text-sm text-texte-2">Par défaut, cette protection est obligatoire pour les comptables et les caissiers. Les autres rôles peuvent l’activer depuis leur compte. La politique est commune au groupe scolaire.</p>
            <fieldset class="flex flex-col gap-3">
                <legend class="sr-only">Rôles soumis à la double authentification obligatoire</legend>
                @foreach ($roles as $cle => $role)
                    <label class="flex items-start gap-3 text-courant">
                        <input type="checkbox" value="{{ $cle }}" wire:model="rolesObligatoires" class="mt-1 size-[18px] accent-encre-600">
                        <span><span class="font-semibold">{{ $role['libelle'] }}</span><span class="block text-sm text-texte-2">Code demandé à chaque nouvelle connexion</span></span>
                    </label>
                @endforeach
            </fieldset>
            @error('rolesObligatoires')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
            <x-ui.bouton type="submit" class="self-start" chargement="enregistrer">Enregistrer la politique</x-ui.bouton>
        </form>
    </x-ui.panneau>
</div>
