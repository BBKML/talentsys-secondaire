{{-- Carte de connexion (maquette approuvée le 30/12/2026) : l'espace, « ‹ Accueil » pour en changer, « Connexion »,
     champs avec icône, « Afficher » dans le mot de passe, grand bouton, conduite à tenir en cas d'oubli. --}}
<div class="flex flex-col gap-5 rounded-fenetre bg-white px-5 py-6 shadow-flottant sm:px-9 sm:py-8">
    <div class="flex flex-col gap-3">
        <div class="flex items-center justify-between gap-3">
            @if ($titreEspace = \App\Livewire\Comptes\Connexion::ESPACES[$espace] ?? null)
                <span class="inline-flex h-7 items-center rounded-full bg-encre-600 px-3.5 text-sm font-semibold text-white">{{ $titreEspace }}</span>
            @endif
            <a href="{{ route('accueil') }}" class="ml-auto inline-flex min-h-7 items-center gap-1 text-sm font-semibold text-encre-700 no-underline hover:underline"><x-ui.icone nom="chevron-gauche" taille="size-4" /> Accueil</a>
        </div>
        <h1 class="font-espace text-3xl leading-tight font-bold text-encre-900 sm:text-4xl">Connexion</h1>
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

    <form wire:submit="seConnecter" class="flex flex-col gap-5">
        @if ($espace === 'eleve')
            {{-- POR-02 : l'élève se connecte avec son matricule et le code remis par l'établissement. --}}
            <x-ui.champ grand icone="profil" libelle="Matricule" nom="identifiant" wire:model="identifiant" autocomplete="username" autofocus placeholder="Entrez votre matricule" />
            <x-ui.champ grand icone="cadenas" libelle="Mot de passe" nom="motDePasse" type="password" wire:model="motDePasse" autocomplete="current-password" placeholder="Entrez votre mot de passe" aide="La première fois : le code remis par l’établissement." />
        @else
            <x-ui.champ grand icone="telephone" libelle="Téléphone ou e-mail" nom="identifiant" wire:model="identifiant" autocomplete="username" autofocus placeholder="Entrez votre numéro de téléphone" />
            <x-ui.champ grand icone="cadenas" libelle="Mot de passe" nom="motDePasse" type="password" wire:model="motDePasse" autocomplete="current-password" placeholder="Entrez votre mot de passe" />
        @endif
        <button type="submit" wire:loading.attr="disabled" wire:target="seConnecter"
            class="flex h-14 w-full items-center justify-center gap-3 rounded-panneau bg-encre-600 text-intertitre sm:h-15 sm:text-valeur font-semibold text-white shadow-pose transition-colors duration-150 hover:bg-encre-700 focus-visible:ring-3 focus-visible:ring-encre-200 focus-visible:outline-none active:translate-y-px disabled:cursor-not-allowed disabled:opacity-60">
            <x-ui.icone nom="chargement" class="animate-spin" taille="size-5" wire:loading wire:target="seConnecter" />
            <x-ui.icone nom="entrer" taille="size-6" wire:loading.remove wire:target="seConnecter" />
            Se connecter
        </button>
    </form>

    {{-- Aucune réinitialisation par e-mail (demande du responsable, 17/12/2026) : on se présente à l'administration. --}}
    <p class="-mt-2 text-center text-sm text-texte-2">Mot de passe oublié ? Présentez-vous à l’administration de l’établissement.</p>

    <p class="border-t border-trait pt-4 text-center text-sm text-texte-2">© {{ now()->year }} TalentSys • Tous droits réservés</p>
</div>
