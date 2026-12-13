<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-1">
        <h1 class="text-titre leading-9 font-semibold">Activer votre compte</h1>
        @if ($compte)
            <p class="text-texte-2">Bonjour {{ $compte->prenoms }} {{ $compte->nom }}, choisissez votre mot de passe.</p>
        @endif
    </div>

    @error('activation')
        <x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>
    @enderror

    @if ($compte)
        <form wire:submit="activer" class="flex flex-col gap-5 rounded-panneau border border-trait bg-white p-6">
            <p class="text-courant">Identifiant de connexion : <span class="font-semibold">{{ $compte->email ?? $compte->identifiantAffiche() }}</span>@if ($compte->email && $compte->telephone) (ou {{ \App\Domaine\Comptes\Support\Telephone::formater($compte->telephone) }})@endif</p>
            <x-ui.champ libelle="Mot de passe" nom="nouveau" type="password" wire:model="nouveau" autocomplete="new-password" :aide="'Au moins '.$longueurMin.' caractères, avec des lettres et des chiffres.'" />
            <x-ui.champ libelle="Confirmez le mot de passe" nom="nouveau_confirmation" type="password" wire:model="nouveau_confirmation" autocomplete="new-password" />
            <x-ui.bouton type="submit" chargement="activer" class="h-11">Enregistrer et continuer</x-ui.bouton>
        </form>
    @else
        <x-ui.alerte ton="erreur">{{ \App\Domaine\Comptes\Services\Activations::LIEN_INVALIDE }}</x-ui.alerte>
        <a href="{{ route('connexion') }}" class="text-courant font-semibold text-encre-700 no-underline">Aller à la connexion</a>
    @endif
</div>
