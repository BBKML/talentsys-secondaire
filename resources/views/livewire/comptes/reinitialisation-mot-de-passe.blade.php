<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-1">
        <h1 class="text-titre leading-9 font-semibold">Nouveau mot de passe</h1>
        @if ($compte)
            <p class="text-texte-2">Bonjour {{ $compte->prenoms }} {{ $compte->nom }}, choisissez votre nouveau mot de passe.</p>
        @endif
    </div>

    @error('lien')
        <x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>
    @enderror

    @if ($compte)
        <form wire:submit="enregistrer" class="flex flex-col gap-5 rounded-panneau border border-trait bg-white p-6">
            <x-ui.champ libelle="Nouveau mot de passe" nom="nouveau" type="password" wire:model="nouveau" autocomplete="new-password" :aide="'Au moins '.$longueurMin.' caractères, avec des lettres et des chiffres.'" />
            <x-ui.champ libelle="Confirmez le mot de passe" nom="nouveau_confirmation" type="password" wire:model="nouveau_confirmation" autocomplete="new-password" />
            <x-ui.bouton type="submit" chargement="enregistrer" class="h-11">Enregistrer</x-ui.bouton>
        </form>
    @else
        <x-ui.alerte ton="erreur">Ce lien n’est plus valable (déjà utilisé, remplacé ou trop ancien). Vous pouvez en demander un nouveau.</x-ui.alerte>
        <a href="{{ route('mot-de-passe.oublie') }}" class="text-courant font-semibold text-encre-700 no-underline">Demander un nouveau lien</a>
    @endif
</div>
