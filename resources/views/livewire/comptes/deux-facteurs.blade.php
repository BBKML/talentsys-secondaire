<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-1">
        <h1 class="text-titre leading-9 font-semibold">
            @if ($mode === 'verification')
                Vérifiez votre identité
            @elseif ($mode === 'configuration')
                Activez la double authentification
            @else
                Sécurité du compte
            @endif
        </h1>
        <p class="text-texte-2">Utilisez une application d’authentification hors ligne compatible TOTP.</p>
    </div>

    @if (session('message_securite'))
        <x-ui.alerte ton="attention">{{ session('message_securite') }}</x-ui.alerte>
    @endif

    @if ($codesSecours !== [])
        <x-ui.alerte ton="attention">
            <strong>Enregistrez ces codes maintenant.</strong> Chacun ne peut être utilisé qu’une seule fois et ils ne seront plus affichés.
            <ul class="mt-2 list-disc pl-5">
                @foreach ($codesSecours as $codeSecours)
                    <li class="font-mono">{{ $codeSecours }}</li>
                @endforeach
            </ul>
        </x-ui.alerte>
    @endif

    @if ($mode === 'verification')
        <form wire:submit="verifier" class="flex flex-col gap-5 rounded-panneau border border-trait bg-white p-6">
            @error('code')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
            <x-ui.champ libelle="Code de vérification ou code de secours" nom="code" wire:model="code" autocomplete="one-time-code" inputmode="numeric" autofocus />
            <x-ui.bouton type="submit" chargement="verifier">Vérifier</x-ui.bouton>
        </form>
    @elseif ($mode === 'configuration')
        @if ($secret)
            <x-ui.panneau titre="Associez votre application">
                <div class="flex flex-col gap-4 px-5 pb-5 text-courant">
                    <p>Ajoutez un compte dans votre application d’authentification, puis saisissez le code à 6 chiffres affiché. Vous pouvez aussi saisir cette clé manuellement :</p>
                    <code class="break-all rounded-champ bg-fond p-3 font-mono">{{ $secret }}</code>
                    <p class="text-sm text-texte-2">La clé est conservée chiffrée sur ce serveur. Aucun service externe ni accès Internet n’est nécessaire.</p>
                </div>
            </x-ui.panneau>
            <form wire:submit="activer" class="flex flex-col gap-5 rounded-panneau border border-trait bg-white p-6">
                @error('code')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.champ libelle="Code à 6 chiffres" nom="code" wire:model="code" autocomplete="one-time-code" inputmode="numeric" />
                <x-ui.bouton type="submit" chargement="activer">Confirmer et activer</x-ui.bouton>
            </form>
        @else
            <x-ui.panneau titre="Protection de connexion">
                <div class="flex flex-col gap-4 px-5 pb-5">
                    <p class="text-courant text-texte-2">La double authentification n’est pas activée. Elle est {{ $obligatoire ? 'obligatoire pour un de vos rôles' : 'disponible en option' }}.</p>
                    <x-ui.bouton wire:click="demarrer" chargement="demarrer">Configurer la double authentification</x-ui.bouton>
                </div>
            </x-ui.panneau>
        @endif
    @else
        <x-ui.panneau titre="Double authentification activée">
            <div class="flex flex-col gap-4 px-5 pb-5">
                <p class="text-courant text-texte-2">Un code TOTP est demandé à chaque nouvelle connexion. Dix codes de secours ont été créés lors de l’activation.</p>
                @if (! $obligatoire)
                    <form wire:submit="desactiver" class="flex flex-col gap-4">
                        @error('code')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                        <x-ui.champ libelle="Code TOTP pour désactiver" nom="code" wire:model="code" autocomplete="one-time-code" inputmode="numeric" />
                        <x-ui.bouton type="submit" variante="secondaire" chargement="desactiver">Désactiver</x-ui.bouton>
                    </form>
                @else
                    <p class="text-sm text-attention">Cette protection est obligatoire pour un de vos rôles; seul un administrateur peut modifier la politique des rôles.</p>
                @endif
            </div>
        </x-ui.panneau>
    @endif

    <form method="POST" action="{{ route('deconnexion') }}" class="self-start">
        @csrf
        <button type="submit" class="text-sm font-medium text-encre-700 hover:underline">Se déconnecter</button>
    </form>
</div>
