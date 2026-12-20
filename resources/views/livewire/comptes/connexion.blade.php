{{-- Carte de connexion (maquette validée par le client le 20/12/2026) : bouclier entre deux filets, « Connexion »,
     l'espace, champs agrandis avec icône, « Afficher » dans le mot de passe, grand bouton, filet « TalentSys ».
     Gardés de la page précédente : le retour à l'accueil (changer d'espace) et la conduite à tenir en cas d'oubli. --}}
<div class="relative flex flex-col gap-6 rounded-fenetre bg-white px-5 pt-12 pb-8 shadow-flottant sm:px-11 sm:pt-10 sm:pb-8">
    <a href="{{ route('accueil') }}" class="absolute top-4 left-5 inline-flex items-center gap-1 text-sm font-semibold text-encre-700 no-underline hover:underline"><x-ui.icone nom="chevron-gauche" taille="size-4" /> Accueil</a>

    <div class="flex flex-col items-center gap-2 text-center">
        <div class="mb-2 flex w-full items-center gap-6" aria-hidden="true">
            <span class="h-px flex-1 bg-encre-100"></span>
            <x-ui.icone nom="bouclier-profil" taille="size-14" class="text-encre-600" />
            <span class="h-px flex-1 bg-encre-100"></span>
        </div>
        <h1 class="text-4xl leading-tight font-bold text-encre-900 sm:text-5xl">Connexion</h1>
        @if ($titreEspace = \App\Livewire\Comptes\Connexion::ESPACES[$espace] ?? null)
            <p class="text-intertitre text-texte-2 sm:text-valeur">{{ $titreEspace }}</p>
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

    <div class="flex items-center gap-5">
        <span class="h-px flex-1 bg-encre-100" aria-hidden="true"></span>
        <span class="text-intertitre font-semibold text-encre-600">TalentSys</span>
        <span class="h-px flex-1 bg-encre-100" aria-hidden="true"></span>
    </div>
</div>
