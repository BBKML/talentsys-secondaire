<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-1">
        <h1 class="text-titre leading-9 font-semibold">{{ $impose ? 'Choisissez votre mot de passe' : 'Changer de mot de passe' }}</h1>
        <p class="text-texte-2">
            @if ($impose)
                Pour votre sécurité, remplacez le mot de passe temporaire par un mot de passe personnel.
            @else
                Au moins {{ $longueurMin }} caractères, avec des lettres et des chiffres.
            @endif
        </p>
    </div>

    <form wire:submit="enregistrer" class="flex flex-col gap-5 rounded-panneau border border-trait bg-white p-6">
        <x-ui.champ libelle="Mot de passe actuel" nom="actuel" type="password" wire:model="actuel" autocomplete="current-password" :aide="$impose ? 'Le mot de passe temporaire reçu.' : null" />
        <x-ui.champ libelle="Nouveau mot de passe" nom="nouveau" type="password" wire:model="nouveau" autocomplete="new-password" :aide="'Au moins '.$longueurMin.' caractères, avec des lettres et des chiffres.'" />
        <x-ui.champ libelle="Confirmez le nouveau mot de passe" nom="nouveau_confirmation" type="password" wire:model="nouveau_confirmation" autocomplete="new-password" />
        <x-ui.bouton type="submit" chargement="enregistrer" class="h-11">Enregistrer le mot de passe</x-ui.bouton>
    </form>

    @unless ($impose)
        <a href="{{ route('accueil') }}" class="text-courant font-semibold text-encre-700 no-underline" wire:navigate>Revenir à l'accueil</a>
    @endunless
</div>
