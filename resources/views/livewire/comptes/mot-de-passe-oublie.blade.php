<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-1">
        <h1 class="text-titre leading-9 font-semibold">Mot de passe oublié</h1>
        <p class="text-texte-2">Indiquez l'identifiant avec lequel vous vous connectez : un lien vous sera envoyé par e-mail.</p>
    </div>

    @if ($envoye)
        <x-ui.alerte ton="succes">{{ $reponse }}</x-ui.alerte>
        <a href="{{ route('connexion') }}" class="text-courant font-semibold text-encre-700 no-underline">Retour à la connexion</a>
    @else
        <form wire:submit="demander" class="flex flex-col gap-5 rounded-panneau border border-trait bg-white p-6">
            <x-ui.champ libelle="Téléphone ou e-mail" nom="identifiant" wire:model="identifiant" autocomplete="username" autofocus placeholder="07 07 12 34 56" />
            <x-ui.bouton type="submit" chargement="demander" class="h-11">Recevoir un lien</x-ui.bouton>
        </form>
        <a href="{{ route('connexion') }}" class="text-courant font-semibold text-encre-700 no-underline">Retour à la connexion</a>
    @endif
</div>
