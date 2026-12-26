<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Paramètres" sous-titre="Double authentification : cochez les rôles qui doivent donner un code en plus du mot de passe." />
    {{-- Titre et sous-menu des paramètres, comme les autres sections (défaut D-13 : « Sécurité » les faisait perdre). --}}
    <x-parametres.cadre>

    <x-ui.panneau titre="Rôles concernés">
        <form wire:submit="enregistrer" class="flex flex-col gap-4 px-5 pb-5">
            <div class="flex max-w-2xl flex-col gap-2 text-courant text-texte-2">
                <p><strong class="text-texte">Rôle coché :</strong> à chaque connexion, la personne tape un code à 6 chiffres affiché par une application de son téléphone. La première fois, TalentSys la guide pour associer ce téléphone.</p>
                <p><strong class="text-texte">Rôle décoché :</strong> le mot de passe suffit, même si la personne avait déjà associé son téléphone.</p>
                <p>Une personne qui a plusieurs rôles donne le code dès que l’un d’eux est coché. Ce choix vaut pour tous les campus.</p>
            </div>
            <fieldset class="flex flex-col gap-3" data-cases>
                <legend class="sr-only">Rôles soumis à la double authentification obligatoire</legend>
                <x-ui.tout-cocher :nombre="count($roles)" class="-ml-1.5 self-start" />
                @foreach ($roles as $cle => $role)
                    <label class="group flex items-start gap-3 text-courant">
                        <input type="checkbox" value="{{ $cle }}" wire:model="rolesObligatoires" class="mt-1 size-[18px] accent-encre-600">
                        <span><span class="font-semibold">{{ $role['libelle'] }}</span><span class="hidden text-sm text-texte-2 group-has-checked:block">Code demandé à chaque connexion</span><span class="block text-sm text-texte-2 group-has-checked:hidden">Mot de passe seulement</span></span>
                    </label>
                @endforeach
            </fieldset>
            @error('rolesObligatoires')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
            <x-ui.bouton type="submit" class="self-start" chargement="enregistrer">Enregistrer la politique</x-ui.bouton>
        </form>
    </x-ui.panneau>
    </x-parametres.cadre>
</div>
