<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-1">
        <a href="{{ route('accueil') }}" class="mb-2 inline-flex items-center gap-1 self-start text-courant font-semibold text-encre-700 no-underline hover:underline"><x-ui.icone nom="chevron-droite" taille="size-4" class="rotate-180" /> Accueil</a>
        @if ($titreEspace = \App\Livewire\Comptes\Connexion::ESPACES[$espace] ?? null)
            <span class="text-sm font-semibold tracking-wide text-encre-700 uppercase">{{ $titreEspace }}</span>
        @endif
        <h1 class="text-titre leading-9 font-semibold">Connexion</h1>
        @if ($espace === 'eleve')
            {{-- POR-02 : l'élève se connecte avec son matricule et le code remis par l'établissement. --}}
            <p class="text-texte-2">Avec votre matricule et le code remis par l’établissement.</p>
        @else
            <p class="text-texte-2">Avec votre numéro de téléphone ou votre adresse e-mail.</p>
        @endif
    </div>

    @if (session('message_connexion'))
        <x-ui.alerte ton="erreur">{{ session('message_connexion') }}</x-ui.alerte>
    @endif

    @if (session('succes_connexion'))
        <x-ui.alerte ton="succes">{{ session('succes_connexion') }}</x-ui.alerte>
    @endif

    @error('connexion')
        <x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>
    @enderror

    <form wire:submit="seConnecter" class="flex flex-col gap-5 rounded-panneau border border-trait bg-white p-6">
        @if ($espace === 'eleve')
            <x-ui.champ libelle="Matricule" nom="identifiant" wire:model="identifiant" autocomplete="username" autofocus placeholder="26-00005" />
        @else
            <x-ui.champ libelle="Téléphone ou e-mail" nom="identifiant" wire:model="identifiant" autocomplete="username" autofocus placeholder="07 07 12 34 56" />
        @endif
        <x-ui.champ libelle="Mot de passe" nom="motDePasse" type="password" wire:model="motDePasse" autocomplete="current-password" />
        <x-ui.bouton type="submit" chargement="seConnecter" class="h-11">Se connecter</x-ui.bouton>
    </form>

    {{-- Aucune réinitialisation par e-mail (demande du responsable, 17/12/2026) : on se présente à l'administration. --}}
    <p class="text-courant text-texte-2">
        <span class="font-semibold text-encre-700">Mot de passe oublié ?</span>
        Présentez-vous à l’administration de l’établissement : elle vous remettra un mot de passe temporaire, à remplacer dès votre connexion.
    </p>
</div>
