<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Paramètres" :sous-titre="'Logo et couleur de '.$entite->nom.'. Pour un autre campus, changez d’établissement en haut du menu.'" />
    <x-parametres.onglets />

    <div class="grid grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)] gap-6 max-lg:grid-cols-1">
        <x-ui.panneau titre="Logo">
            <div class="flex flex-col gap-4 px-5 pt-1 pb-5">
                <p class="text-[15px] text-texte-2">Il apparaît en haut du menu, dans l’onglet du navigateur, sur les listes imprimées et sur les documents officiels. Celui du siège figure aussi sur la page de connexion. PNG ou JPEG, 4 Mo au plus.</p>
                <div class="flex items-center gap-4">
                    <div class="flex size-24 items-center justify-center rounded-[10px] border border-dashed border-trait-fort bg-fond">
                        @if ($entite->logo_chemin)
                            <img src="{{ route('apparence.logo', ['entite' => $entite->id, 'v' => substr(md5($entite->logo_chemin), 0, 8)]) }}" alt="Logo actuel" class="max-h-20 max-w-20 object-contain">
                        @else
                            <span class="text-sm text-texte-2">Aucun logo</span>
                        @endif
                    </div>
                    <div class="flex flex-col items-start gap-2">
                        <label class="inline-flex h-9 cursor-pointer items-center rounded-[6px] border border-trait-fort bg-white px-3 text-sm font-semibold transition-colors hover:bg-fond">
                            {{ $entite->logo_chemin ? 'Remplacer le logo' : 'Choisir un logo' }}
                            <input type="file" wire:model="logo" accept="image/png,image/jpeg" class="sr-only">
                        </label>
                        <span wire:loading wire:target="logo" class="text-sm text-texte-2">Envoi en cours…</span>
                        @if ($entite->logo_chemin)
                            <x-ui.confirmation titre="Retirer le logo ?" confirmer="Retirer" action="retirerLogo">
                                <x-slot:declencheur><button type="button" class="text-sm font-semibold text-encre-700">Retirer</button></x-slot:declencheur>
                                Les documents déjà imprimés ne changent pas. Les prochains sortiront sans logo.
                            </x-ui.confirmation>
                        @endif
                    </div>
                </div>
                @error('logo')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
            </div>
        </x-ui.panneau>

        <x-ui.panneau titre="Couleur principale">
            <form wire:submit="enregistrer" class="flex flex-col gap-5 px-5 pt-1 pb-5">
                <p class="text-[15px] text-texte-2">Boutons, menu, liens et en-têtes des listes imprimées. Le texte blanc doit rester lisible : une couleur trop claire est refusée.</p>

                <fieldset class="flex flex-col gap-2">
                    <legend class="mb-1 text-sm font-semibold">Teintes proposées</legend>
                    <div class="flex flex-wrap gap-2.5">
                        @foreach ($proposees as $hex => $nom)
                            <button type="button" wire:click="choisir('{{ $hex }}')" title="{{ $nom }}" aria-label="{{ $nom }}" aria-pressed="{{ $apercu === $hex ? 'true' : 'false' }}"
                                @class(['size-10 rounded-full border-2 transition-transform duration-150 hover:scale-110 focus-visible:scale-110', 'border-texte ring-2 ring-offset-2 ring-texte/30' => $apercu === $hex, 'border-white shadow-[0_0_0_1px_rgba(0,0,0,0.12)]' => $apercu !== $hex])
                                style="background-color: {{ $hex }}"></button>
                        @endforeach
                    </div>
                </fieldset>

                <div class="flex flex-wrap items-end gap-3">
                    <div class="flex flex-col gap-1.5">
                        <label for="couleur-libre" class="text-sm font-semibold">Ou votre couleur</label>
                        <div class="flex items-center gap-2">
                            <input type="color" aria-label="Choisir dans la palette" wire:model.live="couleur" value="{{ $apercu ?? '#2552a8' }}" class="h-10 w-12 cursor-pointer rounded-champ border border-trait-fort bg-white p-1 focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                            <input id="couleur-libre" type="text" wire:model.live.debounce.400ms="couleur" maxlength="7" placeholder="#2552a8" class="h-10 w-32 rounded-champ border border-trait-fort bg-white px-3 font-mono text-[15px] uppercase focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                        </div>
                    </div>
                    @if ($contraste !== null)
                        <x-ui.etiquette :ton="$contraste >= 4.5 ? 'succes' : 'attention'">Contraste {{ number_format($contraste, 1, ',', '') }}:1 {{ $contraste >= 4.5 ? '· lisible' : '· trop clair' }}</x-ui.etiquette>
                    @elseif (trim($couleur) !== '')
                        <x-ui.etiquette ton="attention">Format attendu : #RRVVBB</x-ui.etiquette>
                    @endif
                </div>
                @error('couleur')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror

                @if ($teintes)
                    <div class="flex flex-col gap-3 rounded-[10px] border border-trait bg-fond p-4" aria-label="Aperçu">
                        <span class="text-sm font-semibold text-texte-2">Aperçu</span>
                        <div class="flex flex-wrap items-center gap-3">
                            <span class="inline-flex h-10 items-center rounded-[6px] px-4 text-[15px] font-semibold text-white transition-colors duration-200" style="background-color: {{ $teintes[600] }}">Bouton principal</span>
                            <span class="inline-flex h-10 items-center rounded-[6px] px-3 text-[15px] font-semibold transition-colors duration-200" style="background-color: {{ $teintes[50] }}; color: {{ $teintes[700] }}">Entrée du menu active</span>
                            <span class="text-[15px] font-semibold underline transition-colors duration-200" style="color: {{ $teintes[700] }}">Un lien</span>
                        </div>
                        <div class="flex overflow-hidden rounded-md">
                            @foreach ($teintes as $teinte => $hex)
                                <span class="h-5 flex-1" style="background-color: {{ $hex }}" title="{{ $teinte }}"></span>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="flex flex-wrap items-center gap-3 border-t border-trait pt-4">
                    <x-ui.bouton type="submit" chargement="enregistrer">Enregistrer la couleur</x-ui.bouton>
                    <x-ui.bouton variante="discret" wire:click="retablir">Rétablir la couleur d’origine</x-ui.bouton>
                </div>
            </form>
        </x-ui.panneau>
    </div>
</div>
