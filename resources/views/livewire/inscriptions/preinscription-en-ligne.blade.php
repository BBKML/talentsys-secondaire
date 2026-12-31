<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-1">
        <h1 class="text-titre leading-9 font-semibold">Préinscrire un enfant</h1>
        @unless ($envoyee)<p class="text-texte-2">Remplissez cette demande. L’école vous appelle ensuite pour terminer l’inscription.</p>@endunless
    </div>

    @if ($envoyee)
        <div class="flex flex-col gap-4 rounded-panneau border border-trait bg-white p-6">
            <x-ui.alerte ton="succes">Votre demande est envoyée.</x-ui.alerte>
            <p class="text-courant">L’enfant n’est pas encore inscrit : l’école vérifie la demande et vous appelle. Gardez votre téléphone joignable.</p>
            <x-ui.bouton variante="secondaire" wire:click="autreEnfant">Préinscrire un autre enfant</x-ui.bouton>
        </div>
    @else
        <form wire:submit="envoyer" class="flex flex-col gap-5 rounded-panneau border border-trait bg-white p-6">
            @if ($etablissements->count() > 1)
                <x-ui.selecteur libelle="Établissement" nom="entiteId" wire:model.live="entiteId">
                    <option value="">Choisir</option>
                    @foreach ($etablissements as $etablissement)<option value="{{ $etablissement->id }}">{{ $etablissement->nom }}</option>@endforeach
                </x-ui.selecteur>
            @endif

            <h2 class="text-intertitre font-semibold">L’enfant</h2>
            <x-ui.champ libelle="Nom" nom="demande.nom" wire:model="demande.nom" maxlength="80" />
            <x-ui.champ libelle="Prénoms" nom="demande.prenoms" wire:model="demande.prenoms" maxlength="120" />
            <x-ui.selecteur libelle="Fille ou garçon" nom="demande.sexe" wire:model="demande.sexe">
                <option value="">Choisir</option><option value="F">Fille</option><option value="M">Garçon</option>
            </x-ui.selecteur>
            <x-ui.champ libelle="Date de naissance" nom="demande.date_naissance" type="date" wire:model="demande.date_naissance" />
            <x-ui.champ libelle="Lieu de naissance" nom="demande.lieu_naissance" wire:model="demande.lieu_naissance" maxlength="80" facultatif />
            <x-ui.selecteur libelle="Classe demandée" nom="demande.niveau_id" wire:model="demande.niveau_id">
                <option value="">Choisir</option>
                @foreach ($niveaux as $niveau)<option value="{{ $niveau->id }}">{{ $niveau->libelle }}</option>@endforeach
            </x-ui.selecteur>
            <x-ui.champ libelle="École actuelle" nom="demande.etablissement_origine" wire:model="demande.etablissement_origine" maxlength="150" facultatif />
            <x-ui.champ libelle="Matricule national" nom="demande.matricule_national" wire:model="demande.matricule_national" maxlength="30" facultatif />

            <h2 class="border-t border-trait pt-5 text-intertitre font-semibold">Vous</h2>
            <x-ui.champ libelle="Votre nom" nom="demande.responsable_nom" wire:model="demande.responsable_nom" maxlength="80" autocomplete="family-name" />
            <x-ui.champ libelle="Vos prénoms" nom="demande.responsable_prenoms" wire:model="demande.responsable_prenoms" maxlength="120" autocomplete="given-name" />
            <x-ui.selecteur libelle="Votre lien avec l’enfant" nom="demande.responsable_lien" wire:model="demande.responsable_lien">
                <option value="">Choisir</option>
                @foreach ($liens as $lien)<option value="{{ $lien->value }}">{{ $lien->libelle() }}</option>@endforeach
            </x-ui.selecteur>
            <x-ui.champ libelle="Téléphone" nom="demande.responsable_telephone" type="tel" inputmode="tel" wire:model="demande.responsable_telephone" autocomplete="tel" aide="Par exemple 07 07 12 34 56." />
            <x-ui.champ libelle="Adresse e-mail" nom="demande.responsable_email" type="email" wire:model="demande.responsable_email" autocomplete="email" facultatif />
            <x-ui.champ libelle="Message pour l’école" nom="demande.message" wire:model="demande.message" maxlength="500" facultatif />
            <div class="hidden" aria-hidden="true"><label for="site">Ne pas remplir</label><input id="site" type="text" wire:model="site" tabindex="-1" autocomplete="off"></div>

            @error('demande')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
            <x-ui.bouton type="submit" chargement="envoyer" class="h-11">Envoyer la demande</x-ui.bouton>
            <p class="text-sm text-texte-2">Ces informations servent seulement à l’inscription et restent à l’école.</p>
        </form>
    @endif
    <a href="{{ route('accueil') }}" class="text-courant font-semibold text-encre-700 no-underline">Retour à l’accueil</a>
</div>
