<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Paramètres" :sous-titre="'Logo et couleur de '.$entite->nom.'. Pour un autre campus, changez d’établissement en haut du menu.'" />
    <x-parametres.cadre>

    <div class="grid grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)] gap-6 max-lg:grid-cols-1">
        <x-ui.panneau titre="Logo">
            <div class="flex flex-col gap-4 px-5 pt-1 pb-5">
                <p class="text-courant text-texte-2">Il apparaît en haut du menu, dans l’onglet du navigateur, sur les listes imprimées et sur les documents officiels. Celui du siège figure aussi sur la page de connexion. PNG ou JPEG, 4 Mo au plus.</p>
                <div class="flex items-center gap-4">
                    <div class="flex size-24 items-center justify-center rounded-panneau border border-dashed border-trait-fort bg-fond">
                        @if ($entite->logo_chemin)
                            <img src="{{ route('apparence.logo', ['entite' => $entite->id, 'v' => substr(md5($entite->logo_chemin), 0, 8)]) }}" alt="Logo actuel" class="max-h-20 max-w-20 object-contain">
                        @else
                            <span class="text-sm text-texte-2">Aucun logo</span>
                        @endif
                    </div>
                    <div class="flex flex-col items-start gap-2">
                        <label class="inline-flex h-9 cursor-pointer items-center rounded-champ border border-trait-fort bg-white px-3 text-sm font-semibold transition-colors hover:bg-fond">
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

        <x-ui.panneau titre="Couleurs">
            <form wire:submit="enregistrer" class="flex flex-col gap-5 px-5 pt-1 pb-5">
                <nav class="flex flex-wrap gap-1.5" aria-label="Espace">
                    @foreach ($espaces as $cle => $libelle)
                        <button type="button" wire:click="choisirEspace('{{ $cle }}')" aria-pressed="{{ $espace === $cle ? 'true' : 'false' }}"
                            @class(['rounded-champ px-3 py-1.5 text-sm', 'bg-encre-50 font-semibold text-encre-700' => $espace === $cle, 'text-texte-2 hover:bg-discret hover:text-texte' => $espace !== $cle])>{{ $libelle }}</button>
                    @endforeach
                </nav>
                @if ($espace === 'administration')
                    <p class="text-courant text-texte-2"><span class="font-semibold text-texte">Couleur principale</span> : boutons, menu, liens de l’administration, page de connexion générale et en-têtes des listes imprimées. L’espace enseignant (vert), le portail des parents (orange) et celui des élèves (turquoise) ont chacun leur couleur ; si vous leur en choisissez une autre, elle s’applique aussi à leur page de connexion. Le texte blanc doit rester lisible : une couleur trop claire est refusée.</p>
                @else
                    <p class="text-courant text-texte-2">
                        Couleur de « {{ $espaces[$espace] }} », jusque sur sa page de connexion.
                        @if ($suitPrincipale)
                            <x-ui.etiquette ton="neutre">Couleur d’origine de l’espace</x-ui.etiquette>
                        @else
                            <x-ui.etiquette ton="info">Couleur propre</x-ui.etiquette>
                        @endif
                        Le texte blanc doit rester lisible : une couleur trop claire est refusée.
                    </p>
                @endif

                <fieldset class="flex flex-col gap-2">
                    <legend class="mb-1 text-sm font-semibold">Nuancier</legend>
                    <p class="text-sm text-texte-2">Une colonne par couleur, de la nuance la plus claire (en haut) à la plus foncée. Toutes gardent le texte blanc lisible.</p>
                    {{-- Demande du client du 17/12/2026 : tout le panel des couleurs (16 couleurs, 5 nuances).
                         Pastilles fluides (jamais plus de 36 px) : la grille tient dans la largeur du panneau ;
                         deux blocs de 8 couleurs côte à côte dès que la place le permet, l'un sous l'autre sinon. --}}
                    <div class="@container">
                    <div class="grid max-w-[41.625rem] gap-x-1.5 gap-y-3 @lg:grid-cols-2">
                        @foreach (array_chunk($nuancier, 8, true) as $moitie)
                            <div class="grid w-full max-w-[20.625rem] grid-flow-col grid-cols-8 grid-rows-5 gap-1.5">
                                @foreach ($moitie as $nuances)
                                    @foreach ($nuances as $hex => $nom)
                                        <button type="button" wire:click="choisir('{{ $hex }}')" title="{{ $nom }}" aria-label="{{ $nom }}" aria-pressed="{{ $apercu === $hex ? 'true' : 'false' }}"
                                            @class(['aspect-square w-full rounded-full border-2 transition-transform duration-150 hover:scale-110 focus-visible:scale-110', 'border-texte ring-2 ring-offset-1 ring-texte/30' => $apercu === $hex, 'border-white shadow-[0_0_0_1px_rgba(0,0,0,0.12)]' => $apercu !== $hex])
                                            ><svg viewBox="0 0 40 40" class="size-full rounded-full" aria-hidden="true"><circle cx="20" cy="20" r="20" fill="{{ $hex }}" /></svg></button>
                                    @endforeach
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                    </div>
                    @if ($nomChoisi)
                        <p class="text-sm text-texte-2">Nuance choisie : <span class="font-semibold text-texte">{{ $nomChoisi }}</span></p>
                    @endif
                </fieldset>

                <div class="flex flex-wrap items-end gap-3">
                    <div class="flex flex-col gap-1.5">
                        <label for="couleur-libre" class="text-sm font-semibold">Ou votre couleur</label>
                        <div class="flex items-center gap-2">
                            <input type="color" aria-label="Choisir dans la palette" wire:model.live="couleur" value="{{ $apercu ?? '#2552a8' }}" class="h-10 w-12 cursor-pointer rounded-champ border border-trait-fort bg-white p-1 focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                            <input id="couleur-libre" type="text" wire:model.live.debounce.400ms="couleur" maxlength="7" placeholder="#2552a8" class="h-10 w-32 rounded-champ border border-trait-fort bg-white px-3 font-mono text-courant uppercase focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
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
                    <div class="flex flex-col gap-3 rounded-panneau border border-trait bg-fond p-4" aria-label="Aperçu">
                        <span class="text-sm font-semibold text-texte-2">Aperçu</span>
                        <div class="flex flex-wrap items-center gap-3">
                            {{-- Couleurs de l'aperçu en attributs SVG (fill), sans style en ligne (S3-10). --}}
                            <svg width="150" height="40" class="text-courant font-semibold" role="img" aria-label="Bouton principal"><rect width="150" height="40" rx="6" fill="{{ $teintes[600] }}" /><text x="16" y="25" fill="#ffffff">Bouton principal</text></svg>
                            <svg width="190" height="40" class="text-courant font-semibold" role="img" aria-label="Entrée du menu active"><rect width="190" height="40" rx="6" fill="{{ $teintes[50] }}" /><text x="12" y="25" fill="{{ $teintes[700] }}">Entrée du menu active</text></svg>
                            <svg width="70" height="40" class="text-courant font-semibold" role="img" aria-label="Un lien"><text x="0" y="25" fill="{{ $teintes[700] }}" text-decoration="underline">Un lien</text></svg>
                        </div>
                        <svg viewBox="0 0 {{ count($teintes) }} 1" preserveAspectRatio="none" class="h-5 w-full overflow-hidden rounded-champ" aria-hidden="true">
                            @foreach ($teintes as $teinte => $hex)
                                <rect x="{{ $loop->index }}" y="0" width="1.02" height="1" fill="{{ $hex }}"><title>{{ $teinte }}</title></rect>
                            @endforeach
                        </svg>
                    </div>
                @endif

                <div class="flex flex-wrap items-center gap-3 border-t border-trait pt-4">
                    <x-ui.bouton type="submit" chargement="enregistrer">Enregistrer la couleur</x-ui.bouton>
                    @if ($espace === 'administration')
                        <x-ui.bouton variante="discret" wire:click="retablir">Rétablir la couleur d’origine</x-ui.bouton>
                    @elseif (! $suitPrincipale)
                        <x-ui.bouton variante="discret" wire:click="retablir">Reprendre la couleur d’origine</x-ui.bouton>
                    @endif
                </div>
            </form>
        </x-ui.panneau>
    </div>

    <x-ui.panneau titre="Page d’accueil">
        <div class="grid grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)] gap-6 px-5 pt-1 pb-5 max-lg:grid-cols-1">
            <div class="flex flex-col gap-3">
                <p class="text-courant text-texte-2">Première page que voit un visiteur, avant de se connecter. Elle est commune à tous les campus. Une photo large (1920 px environ), JPEG ou PNG, 8 Mo au plus.</p>
                <div class="relative aspect-[16/9] overflow-hidden rounded-panneau border border-trait bg-texte">
                    <img src="{{ $photoAccueilUrl }}" alt="Photo de la page d’accueil" class="size-full object-cover opacity-80">
                    <div class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/80 to-transparent p-3 text-white">
                        <p class="text-courant font-bold leading-tight">{{ $accueil['titre'] }}</p>
                        <p class="text-sm">{{ $accueil['accroche'] }}</p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <label class="inline-flex h-9 cursor-pointer items-center rounded-champ border border-trait-fort bg-white px-3 text-sm font-semibold transition-colors hover:bg-fond">
                        Changer la photo
                        <input type="file" wire:model="photoAccueil" accept="image/png,image/jpeg" class="sr-only">
                    </label>
                    <span wire:loading wire:target="photoAccueil" class="text-sm text-texte-2">Envoi en cours…</span>
                    @if ($photoAccueilPerso)
                        <x-ui.confirmation titre="Remettre la photo d’origine ?" confirmer="Remettre" action="retirerPhotoAccueil">
                            <x-slot:declencheur><button type="button" class="text-sm font-semibold text-encre-700">Remettre la photo d’origine</button></x-slot:declencheur>
                            La photo livrée avec le logiciel reprend sa place sur la page d’accueil.
                        </x-ui.confirmation>
                    @endif
                    <a href="{{ route('accueil') }}" target="_blank" class="text-sm font-semibold text-encre-700">Voir la page</a>
                </div>
                @error('photoAccueil')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
            </div>

            <form wire:submit="enregistrerAccueil" class="flex flex-col gap-4">
                <x-ui.champ libelle="Titre" nom="accueil.titre" wire:model="accueil.titre" maxlength="80" />
                <x-ui.champ libelle="Accroche" facultatif nom="accueil.accroche" wire:model="accueil.accroche" maxlength="80" aide="Affichée en couleur sous le titre." />
                <div class="flex flex-col gap-1.5">
                    <label for="accueil-phrase" class="text-sm font-semibold">Phrase de présentation</label>
                    <textarea id="accueil-phrase" wire:model="accueil.phrase" rows="3" maxlength="240" class="rounded-champ border border-trait-fort px-3 py-2 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                </div>
                @error('accueil')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <div class="border-t border-trait pt-4">
                    <x-ui.bouton variante="secondaire" type="submit" chargement="enregistrerAccueil">Enregistrer les textes</x-ui.bouton>
                </div>
            </form>
        </div>
    </x-ui.panneau>
    </x-parametres.cadre>
</div>
