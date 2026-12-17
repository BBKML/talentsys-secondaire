<div class="flex flex-col gap-6">
    <x-ui.en-tete :titre="'Droits du rôle « '.$libelleRole.' »'" sous-titre="Cochez les actions que ce rôle peut faire dans votre établissement. Vos changements restent après chaque mise à jour du logiciel.">
        <x-slot:actions>
            <x-ui.bouton variante="secondaire" :href="route('utilisateurs.roles')" wire:navigate>Annuler</x-ui.bouton>
            <x-ui.bouton type="submit" form="form-role-livre" chargement="enregistrer">Enregistrer</x-ui.bouton>
        </x-slot:actions>
    </x-ui.en-tete>

    <form id="form-role-livre" wire:submit="enregistrer" class="flex flex-col gap-6">
        @error('role')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
        @if ($titulaires > 0)
            <x-ui.alerte ton="attention">{{ $titulaires }} compte{{ $titulaires > 1 ? 's ont' : ' a' }} ce rôle : leurs droits changeront dès l'enregistrement.</x-ui.alerte>
        @endif

        @if ($ecart['ajout'] !== [] || $ecart['retrait'] !== [])
            <x-ui.panneau>
                <div class="flex flex-wrap items-center justify-between gap-3 p-5">
                    <p class="text-courant">
                        Ce rôle a été adapté :
                        <strong class="tabular-nums">{{ count($ecart['ajout']) }}</strong> droit{{ count($ecart['ajout']) > 1 ? 's' : '' }} ajouté{{ count($ecart['ajout']) > 1 ? 's' : '' }},
                        <strong class="tabular-nums">{{ count($ecart['retrait']) }}</strong> retiré{{ count($ecart['retrait']) > 1 ? 's' : '' }} par rapport à la version livrée.
                    </p>
                    <x-ui.confirmation titre="Revenir aux droits d'origine du rôle « {{ $libelleRole }} » ?" confirmer="Rétablir" action="retablir">
                        <x-slot:declencheur><x-ui.bouton variante="secondaire">Rétablir les droits d'origine</x-ui.bouton></x-slot:declencheur>
                        Les droits ajoutés sont retirés et les droits retirés reviennent, pour tous les comptes qui ont ce rôle. Le changement est noté au journal d'audit.
                    </x-ui.confirmation>
                </div>
            </x-ui.panneau>
        @endif

        @include('livewire.utilisateurs.partiels.grille-droits')

        @if ($reserves !== [])
            <p class="text-sm text-texte-2">
                Droits réservés de ce rôle, gardés tels quels (comptes, rôles, sécurité, établissements, sauvegardes) :
                {{ implode(' · ', $reserves) }}.
            </p>
        @endif
    </form>
</div>
