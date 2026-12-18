<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-1">
        <h1 class="text-titre leading-9 font-semibold">
            @if ($mode === 'verification')
                Vérifiez votre identité
            @elseif ($mode === 'codes')
                Notez vos codes de secours
            @elseif ($mode === 'configuration')
            Activez la double authentification
        @else
            Sécurité du compte
        @endif
    </h1>
    <p class="text-texte-2">
        @if ($mode === 'codes')
            La protection est activée. Il reste une étape importante.
        @elseif ($mode === 'libre')
                Un code affiché par une application de votre téléphone peut être demandé en plus du mot de passe.
            @else
                En plus du mot de passe, un code à 6 chiffres affiché par une application de votre téléphone protège votre compte.
            @endif
        </p>
    </div>

    @if (session('message_securite'))
        <x-ui.alerte ton="attention">{{ session('message_securite') }}</x-ui.alerte>
    @endif

    @if ($mode === 'codes')
        <x-ui.panneau titre="Vos 10 codes de secours">
            <div class="flex flex-col gap-4 px-5 pb-5 text-courant">
                <p>Si vous perdez votre téléphone, un de ces codes remplacera celui de l’application. Chaque code ne sert qu’une fois.</p>
                <ul class="grid grid-cols-2 gap-x-6 gap-y-2 rounded-champ bg-fond p-4 font-mono text-intertitre tabular-nums">
                    @foreach ($codesSecours as $codeSecours)
                        <li>{{ implode(' ', str_split($codeSecours, 5)) }}</li>
                    @endforeach
                </ul>
                <x-ui.alerte ton="attention"><strong>Recopiez-les sur papier ou imprimez cette page,</strong> et gardez-les loin de votre téléphone. Ils ne seront plus affichés.</x-ui.alerte>
                <x-ui.bouton wire:click="codesNotes" chargement="codesNotes">J’ai noté mes codes</x-ui.bouton>
            </div>
        </x-ui.panneau>
    @elseif ($mode === 'verification')
        <form wire:submit="verifier" class="flex flex-col gap-5 rounded-panneau border border-trait bg-white p-6">
            <x-ui.champ libelle="Code de vérification ou code de secours" nom="code" wire:model="code" autocomplete="one-time-code" inputmode="numeric" autofocus aide="Le code à 6 chiffres affiché en ce moment par l’application, ou un de vos codes de secours." />
            <x-ui.bouton type="submit" chargement="verifier">Vérifier</x-ui.bouton>
        </form>
    @elseif ($mode === 'configuration')
            <x-ui.panneau titre="Associez votre téléphone">
                <ol class="flex list-decimal flex-col gap-4 pr-5 pb-5 pl-10 text-courant">
                    <li>Sur votre téléphone, installez <strong>Google Authenticator</strong> ou <strong>Microsoft Authenticator</strong> (gratuit).</li>
                    <li>
                        Dans l’application, ajoutez un compte et scannez ce QR code :
                        <img src="{{ $qr }}" alt="QR code à scanner avec l’application de votre téléphone" width="200" height="200" class="my-4 size-50">
                        <p class="text-sm text-texte-2">Vous ne pouvez pas le scanner ? Choisissez « Saisir une clé de configuration », « Basé sur l’heure », et tapez cette clé :</p>
                        <code class="mt-2 block rounded-champ bg-fond p-3 font-mono">@foreach (str_split($secret, 4) as $groupe)<span class="mr-2 inline-block">{{ $groupe }}</span>@endforeach</code>
                    </li>
                    <li>Tapez ci-dessous le code à 6 chiffres que l’application affiche.</li>
                </ol>
            </x-ui.panneau>
            <form wire:submit="activer" class="flex flex-col gap-5 rounded-panneau border border-trait bg-white p-6">
                <x-ui.champ libelle="Code à 6 chiffres" nom="code" wire:model="code" autocomplete="one-time-code" inputmode="numeric" aide="Il change toutes les 30 secondes : tapez celui qui est affiché maintenant." />
                <x-ui.bouton type="submit" chargement="activer">Confirmer et activer</x-ui.bouton>
            </form>
            <div class="flex flex-col items-start gap-2 text-sm text-texte-2">
                <p>Cette clé est secrète, comme un mot de passe. Si quelqu’un d’autre l’a vue, créez-en une nouvelle avant d’activer.</p>
                <x-ui.bouton variante="secondaire" wire:click="nouvelleCle" chargement="nouvelleCle">Créer une nouvelle clé</x-ui.bouton>
            </div>
    @elseif ($mode === 'libre')
        <x-ui.panneau titre="Le code n’est pas demandé">
            <div class="flex flex-col gap-4 px-5 pb-5 text-courant text-texte-2">
                <p>Votre mot de passe suffit pour vous connecter. L’administrateur choisit les rôles qui doivent donner un code dans Paramètres › Sécurité.</p>
                @if ($telephoneAssocie)
                    <p>Un téléphone reste associé à votre compte : il servira de nouveau si votre rôle est coché. Vous l’avez perdu ou changé ? Retirez-le.</p>
                    <form wire:submit="retirerTelephone" class="flex flex-col gap-4">
                        <x-ui.champ libelle="Votre mot de passe" nom="motDePasse" type="password" wire:model="motDePasse" autocomplete="current-password" />
                        <x-ui.bouton type="submit" variante="secondaire" chargement="retirerTelephone">Retirer ce téléphone</x-ui.bouton>
                    </form>
                @endif
            </div>
        </x-ui.panneau>
    @else
        <x-ui.panneau titre="Double authentification activée">
            <div class="flex flex-col gap-4 px-5 pb-5">
                <p class="text-courant text-texte-2">Le code de votre application est demandé à chaque nouvelle connexion. Sans votre téléphone, utilisez un des codes de secours notés lors de l’activation.</p>
                <p class="text-courant text-texte-2">Elle est obligatoire pour un de vos rôles. Pour la lever, l’administrateur décoche ce rôle dans Paramètres › Sécurité.</p>
            </div>
        </x-ui.panneau>
    @endif

    <div class="flex flex-wrap items-center gap-x-6 gap-y-2">
        @if (in_array($mode, ['gestion', 'libre'], true))
            <a href="{{ route('accueil') }}" class="text-sm font-medium text-encre-700 hover:underline">Revenir à l’accueil</a>
        @endif
        <form method="POST" action="{{ route('deconnexion') }}">
            @csrf
            <button type="submit" class="text-sm font-medium text-encre-700 hover:underline">Se déconnecter</button>
        </form>
    </div>
</div>
