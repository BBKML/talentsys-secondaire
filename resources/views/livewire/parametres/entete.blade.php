<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Paramètres" :sous-titre="'En-tête officiel des documents de '.$entite->nom.' : bulletins, certificats, procès-verbaux et listes imprimées.'" />
    <x-parametres.cadre>

    <div class="grid grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)] gap-6 max-lg:grid-cols-1">
        <x-ui.panneau titre="En-tête des documents">
            <form wire:submit="enregistrer" class="flex flex-col gap-4 px-5 pt-1 pb-5">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.champ libelle="DRENA" nom="drena" wire:model.live.debounce.400ms="drena" facultatif aide="Par exemple « Abidjan 1 » : imprimé « DRENA d’Abidjan 1 »." />
                    <x-ui.champ libelle="IEPP" nom="iepp" wire:model.live.debounce.400ms="iepp" facultatif />
                    <x-ui.champ libelle="Code MENA" nom="codeMena" wire:model.live.debounce.400ms="codeMena" facultatif />
                    <x-ui.champ libelle="N° d’autorisation d’ouverture" nom="autorisation" wire:model.live.debounce.400ms="autorisation" facultatif />
                </div>

                <fieldset class="flex flex-col gap-2">
                    <legend class="mb-1 text-courant font-semibold">Lignes de l’en-tête (de 3 à 5)</legend>
                    <p class="text-sm text-texte-2">De haut en bas. La deuxième ligne s’imprime en petit, comme une devise. Une case vide ne s’imprime pas.</p>
                    @foreach ($lignes as $i => $ligne)
                        <input type="text" wire:model.live.debounce.400ms="lignes.{{ $i }}" aria-label="Ligne {{ $i + 1 }} de l’en-tête" maxlength="120"
                            class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                    @endforeach
                    @error('lignes')<p class="text-sm text-erreur">{{ $message }}</p>@enderror
                </fieldset>

                <div class="flex flex-wrap items-center gap-3">
                    <x-ui.bouton type="submit" chargement="enregistrer">Enregistrer</x-ui.bouton>
                    <x-ui.bouton variante="secondaire" icone="telecharger" wire:click="bulletinEssai" chargement="bulletinEssai">Bulletin d’essai (PDF)</x-ui.bouton>
                    <x-ui.bouton variante="discret" wire:click="parDefaut">Remettre l’en-tête officiel</x-ui.bouton>
                </div>
                <p class="text-sm text-texte-2">Les bulletins déjà validés gardent l’en-tête de leur validation. Chaque modification est inscrite au journal d’audit.</p>
            </form>
        </x-ui.panneau>

        <x-ui.panneau titre="Aperçu">
            <div class="px-5 pt-1 pb-5">
                <div class="grid grid-cols-[38%_24%_38%] items-start rounded-champ border border-trait bg-white p-4 text-sm leading-snug">
                    <div class="flex flex-col text-center">
                        @foreach ($apercu['lignes'] as $ligne)
                            <span @class(['text-texte-2' => $loop->index === 1, 'font-semibold uppercase' => $loop->index !== 1])>{{ $ligne }}</span>
                        @endforeach
                    </div>
                    <div class="flex justify-center">
                        @if ($entite->logo_chemin)
                            <img src="{{ route('apparence.logo', ['entite' => $entite->id, 'v' => substr(md5($entite->logo_chemin), 0, 8)]) }}" alt="Logo" class="max-h-16 max-w-24 object-contain">
                        @endif
                    </div>
                    <div class="flex flex-col text-center">
                        <strong class="text-courant">{{ $apercu['etablissement']['nom'] }}</strong>
                        @if ($apercu['etablissement']['adresse'])<span class="text-texte-2">{{ $apercu['etablissement']['adresse'] }}</span>@endif
                        @if ($apercu['etablissement']['telephone'])<span class="text-texte-2">Tél. {{ $apercu['etablissement']['telephone'] }}</span>@endif
                        @if ($apercu['etablissement']['iepp'])<span class="text-texte-2">IEPP de {{ $apercu['etablissement']['iepp'] }}</span>@endif
                        @if ($apercu['etablissement']['code_mena'])<span class="text-texte-2">Code MENA : {{ $apercu['etablissement']['code_mena'] }}</span>@endif
                        @if ($apercu['etablissement']['autorisation'])<span class="text-texte-2">Autorisation n° {{ $apercu['etablissement']['autorisation'] }}</span>@endif
                    </div>
                </div>
                <p class="mt-3 text-sm text-texte-2">L’aperçu suit votre saisie. Le bulletin d’essai montre le rendu exact à l’impression, avec un élève fictif.</p>
            </div>
        </x-ui.panneau>
    </div>
    </x-parametres.cadre>
</div>
