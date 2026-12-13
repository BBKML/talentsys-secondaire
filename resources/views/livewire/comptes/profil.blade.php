<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Mon profil" sous-titre="Votre photo et vos coordonnées. Votre nom est tenu par l'établissement : pour le corriger, adressez-vous à l'administrateur." />

    <div class="grid gap-6 lg:grid-cols-[320px_minmax(0,1fr)]">
        <x-ui.panneau titre="Photo">
            <div class="flex flex-col items-center gap-4 p-5 text-center">
                <x-ui.avatar :utilisateur="$compte" taille="size-32" texte="text-titre" wire:key="avatar-{{ $compte->photo_chemin ?? 'aucune' }}" />
                <div class="flex flex-col gap-0.5">
                    <span class="text-intertitre font-semibold">{{ $compte->nomComplet() }}</span>
                    <span class="text-sm text-texte-2">{{ $roles }}</span>
                </div>
                <label for="photo-profil" class="inline-flex h-10 cursor-pointer items-center gap-2 rounded-champ border border-trait-fort bg-white px-4 text-courant font-semibold shadow-pose hover:border-texte-3 hover:bg-survol focus-within:ring-3 focus-within:ring-encre-100">
                    <x-ui.icone nom="appareil-photo" />{{ $compte->photo_chemin ? 'Changer la photo' : 'Ajouter une photo' }}
                    <input id="photo-profil" type="file" accept="image/jpeg,image/png,image/webp" wire:model="photo" class="sr-only">
                </label>
                <p wire:loading wire:target="photo" class="text-sm text-texte-2">Envoi de la photo…</p>
                @error('photo')<p class="flex items-center gap-1.5 text-sm text-erreur"><x-ui.icone nom="alerte" taille="size-4" />{{ $message }}</p>@enderror
                <p class="text-sm text-texte-2">JPEG, PNG ou WebP, 8 Mo au plus. Recadrée en carré, elle apparaît partout où vous figurez : comptes, annuaire et fiches du personnel et, pour les familles, contacts de la classe.</p>
                @if ($compte->photo_chemin)
                    <x-ui.confirmation titre="Retirer votre photo de profil ?" confirmer="Retirer" action="retirerPhoto">
                        <x-slot:declencheur><x-ui.bouton variante="discret">Retirer la photo</x-ui.bouton></x-slot:declencheur>
                        Vos initiales s'afficheront à la place.
                    </x-ui.confirmation>
                @endif
            </div>
        </x-ui.panneau>

        <x-ui.panneau titre="Coordonnées">
            <form wire:submit="enregistrer" class="flex flex-col gap-4 p-5">
                @error('coordonnees')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <div class="grid gap-4 md:grid-cols-2">
                    <x-ui.champ libelle="Téléphone" nom="telephone" type="tel" inputmode="tel" autocomplete="tel" wire:model="telephone" placeholder="07 07 12 34 56"
                        :facultatif="$compte->eleve_id !== null" aide="Il sert à vous connecter." />
                    <x-ui.champ libelle="Adresse e-mail" nom="email" type="email" autocomplete="email" wire:model="email" placeholder="nom@exemple.ci"
                        facultatif aide="Pour vous connecter et recevoir le lien « mot de passe oublié »." />
                </div>
                <div class="md:max-w-[calc(50%-0.5rem)]">
                    <x-ui.champ libelle="Mot de passe actuel" nom="motDePasse" type="password" autocomplete="current-password" wire:model="motDePasse"
                        aide="Demandé pour protéger votre compte." />
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <x-ui.bouton type="submit" chargement="enregistrer">Enregistrer</x-ui.bouton>
                </div>
            </form>
        </x-ui.panneau>
    </div>

    <x-ui.panneau titre="Compte">
        <dl class="grid gap-x-6 gap-y-3 p-5 text-courant md:grid-cols-2">
            <div><dt class="text-sm text-texte-2">Nom et prénoms</dt><dd class="font-medium">{{ $compte->nomComplet() }}</dd></div>
            <div><dt class="text-sm text-texte-2">Établissement{{ str_contains($etablissements, ',') ? 's' : '' }}</dt><dd class="font-medium">{{ $etablissements ?: '—' }}</dd></div>
            <div><dt class="text-sm text-texte-2">Dernière connexion</dt><dd class="font-medium">{{ $compte->derniere_connexion_le?->translatedFormat('d F Y à H:i') ?? '—' }}</dd></div>
        </dl>
        <div class="flex flex-wrap gap-2 border-t border-trait-doux px-5 py-4">
            <x-ui.bouton variante="secondaire" icone="cle" :href="route('mot-de-passe')" wire:navigate>Changer le mot de passe</x-ui.bouton>
            <x-ui.bouton variante="secondaire" icone="bouclier" :href="route('securite.deux-facteurs')" wire:navigate>Double authentification</x-ui.bouton>
        </div>
    </x-ui.panneau>
</div>
