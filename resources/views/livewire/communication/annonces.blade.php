<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Annonces" :sous-titre="'Informations publiées sur le portail des familles ou pour les enseignants, et au choix envoyées aux parents par '.$canal.'.'">
        <x-slot:actions>
            <x-ui.bouton wire:click="ouvrir">Publier une annonce</x-ui.bouton>
        </x-slot:actions>
    </x-ui.en-tete>

    {{-- Demande du client du 14/12/2026 : les annonces se présentent ici comme sur le portail des élèves et
         des parents (même carte, la plus récente à la une) ; le pied de chaque carte garde ce que seul
         l'établissement voit : la cible, l'auteur, les messages envoyés, et les actions Modifier, Désactiver
         (l'annonce disparaît du portail) et Activer (elle y revient). --}}
    @if ($enLigne->isEmpty() && $retirees->isEmpty())
        <x-ui.panneau>
            <x-ui.etat-vide titre="Aucune annonce cette année" texte="Réunion de parents, fermeture exceptionnelle, rappel de paiement : publiez-la ici, les parents la lisent sur le portail." />
        </x-ui.panneau>
    @endif

    @if ($enLigne->isNotEmpty())
        <section class="flex flex-col gap-3" aria-labelledby="titre-annonces-en-ligne">
            <h2 id="titre-annonces-en-ligne" class="text-intertitre font-semibold">En ligne <span class="font-normal text-texte-2 tabular-nums">({{ $enLigne->count() }})</span></h2>
            <div class="grid gap-4 sm:grid-cols-2">
                @foreach ($enLigne as $ligne)
                    <x-ui.carte-annonce :annonce="$ligne" :une="$loop->first" route-fichier="annonces.fichier" wire:key="annonce-{{ $ligne->id }}">
                        <x-slot:pied>
                            <div class="flex min-w-0 flex-col gap-1">
                                <span class="flex flex-wrap items-center gap-2 text-sm"><x-ui.etiquette ton="succes">En ligne</x-ui.etiquette><span class="font-medium">Pour : {{ $ligne->libelleCible() }}</span></span>
                                <span class="text-sm text-texte-2">Publiée à <span class="tabular-nums">{{ $ligne->publiee_le->format('H:i') }}</span> par {{ $ligne->auteur->nomComplet() }}@if ($ligne->par_email) · <span class="tabular-nums">{{ $ligne->emails_envoyes }}</span> message(s) envoyé(s)@endif</span>
                            </div>
                            {{-- Le texte des boutons s’aligne sur celui de la carte (marge négative = leur marge intérieure). --}}
                            <div class="-ml-4 flex flex-wrap items-center">
                                <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ouvrirModification({{ $ligne->id }})">Modifier</x-ui.bouton>
                                <x-ui.confirmation titre="Désactiver cette annonce ?" confirmer="Désactiver" action="retirer({{ $ligne->id }})">
                                    <x-slot:declencheur><x-ui.bouton variante="discret" class="h-8 px-2.5">Désactiver</x-ui.bouton></x-slot:declencheur>
                                    « {{ $ligne->titre }} » n’est plus visible, ni sur le portail des familles ni dans les annonces des enseignants. Vous pourrez l’activer de nouveau. Les messages déjà partis ne sont pas rappelés.
                                </x-ui.confirmation>
                            </div>
                        </x-slot:pied>
                    </x-ui.carte-annonce>
                @endforeach
            </div>
        </section>
    @endif

    @if ($retirees->isNotEmpty())
        <section class="flex flex-col gap-3" aria-labelledby="titre-annonces-retirees">
            <h2 id="titre-annonces-retirees" class="text-intertitre font-semibold">Désactivées, plus visibles par personne <span class="font-normal text-texte-2 tabular-nums">({{ $retirees->count() }})</span></h2>
            <div class="grid gap-4 sm:grid-cols-2">
                @foreach ($retirees as $ligne)
                    <x-ui.carte-annonce :annonce="$ligne" route-fichier="annonces.fichier" wire:key="annonce-{{ $ligne->id }}">
                        <x-slot:pied>
                            <div class="flex min-w-0 flex-col gap-1">
                                <span class="flex flex-wrap items-center gap-2 text-sm"><x-ui.etiquette>Désactivée</x-ui.etiquette><span class="font-medium">Pour : {{ $ligne->libelleCible() }}</span></span>
                                <span class="text-sm text-texte-2">Publiée par {{ $ligne->auteur->nomComplet() }}, désactivée le <span class="tabular-nums">{{ $ligne->retiree_le->format('d/m/Y') }}</span>@if ($ligne->par_email) · <span class="tabular-nums">{{ $ligne->emails_envoyes }}</span> message(s) envoyé(s)@endif</span>
                            </div>
                            <div class="-ml-4 flex flex-wrap items-center">
                                <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ouvrirModification({{ $ligne->id }})">Modifier</x-ui.bouton>
                                <x-ui.confirmation titre="Activer cette annonce ?" confirmer="Activer" action="reactiver({{ $ligne->id }})">
                                    <x-slot:declencheur><x-ui.bouton variante="discret" class="h-8 px-2.5">Activer</x-ui.bouton></x-slot:declencheur>
                                    « {{ $ligne->titre }} » redevient visible pour ceux à qui elle s’adresse, à sa date de publication. Aucun message n’est renvoyé.
                                </x-ui.confirmation>
                            </div>
                        </x-slot:pied>
                    </x-ui.carte-annonce>
                @endforeach
            </div>
        </section>
    @endif

    @if ($panneau === 'publier' || ($panneau === 'modifier' && $modifiee))
        <x-ui.panneau-lateral :titre="$panneau === 'modifier' ? 'Modifier l’annonce' : 'Publier une annonce'">
            <form id="form-annonce" wire:submit="{{ $panneau === 'modifier' ? 'modifier' : 'publier' }}" class="flex flex-col gap-5">
                @error('annonce')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                @if ($panneau === 'modifier')
                    <x-ui.alerte ton="info">
                        La nouvelle version remplace l’ancienne pour tous ceux qui la lisent{{ $modifiee->retiree_le ? ', dès que vous activerez l’annonce' : '' }}.
                        @if ($modifiee->par_email) Les messages déjà envoyés aux familles ne changent pas et ne sont pas renvoyés.@endif
                    </x-ui.alerte>
                @endif
                <x-ui.champ libelle="Titre" nom="annonce.titre" wire:model.live.debounce.400ms="annonce.titre" maxlength="120" placeholder="Réunion des parents de 3e" />
                <div class="flex flex-col gap-1.5">
                    <label for="champ-annonce-contenu" class="text-sm font-semibold">Texte</label>
                    <textarea id="champ-annonce-contenu" wire:model.live.debounce.400ms="annonce.contenu" rows="5" class="w-full rounded-champ border border-trait-fort bg-white px-3 py-2 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                </div>
                <fieldset class="flex flex-col gap-2">
                    <legend class="mb-1.5 text-sm font-semibold">Pour qui</legend>
                    <label class="flex items-center gap-2 text-courant"><input type="radio" wire:model.live="annonce.cible" value="etablissement" class="size-[18px] accent-encre-600"> Tout l’établissement</label>
                    <label class="flex items-center gap-2 text-courant"><input type="radio" wire:model.live="annonce.cible" value="niveau" class="size-[18px] accent-encre-600"> Un niveau</label>
                    <label class="flex items-center gap-2 text-courant"><input type="radio" wire:model.live="annonce.cible" value="classe" class="size-[18px] accent-encre-600"> Une classe</label>
                    <label class="flex items-start gap-2 text-courant"><input type="radio" wire:model.live="annonce.cible" value="enseignants" class="mt-0.5 size-[18px] shrink-0 accent-encre-600"> <span>Les enseignants seulement <span class="block text-sm text-texte-2">Dans leur onglet « Annonces » ; ni sur le portail des familles, ni envoyée aux parents.</span></span></label>
                </fieldset>
                <p class="text-sm text-texte-2">Les annonces pour tout l’établissement se lisent aussi dans l’onglet « Annonces » des enseignants.</p>
                @if (($annonce['cible'] ?? '') === 'niveau')
                    <div class="flex flex-col gap-1.5">
                        <label for="champ-annonce-niveau" class="text-sm font-semibold">Niveau</label>
                        <select id="champ-annonce-niveau" wire:model.live="annonce.niveau_id" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                            <option value="">Choisir…</option>
                            @foreach ($niveaux as $niveau)<option value="{{ $niveau->id }}">{{ $niveau->libelle }}</option>@endforeach
                        </select>
                    </div>
                @elseif (($annonce['cible'] ?? '') === 'classe')
                    <div class="flex flex-col gap-1.5">
                        <label for="champ-annonce-classe" class="text-sm font-semibold">Classe</label>
                        <select id="champ-annonce-classe" wire:model.live="annonce.classe_id" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                            <option value="">Choisir…</option>
                            @foreach ($classes as $classe)<option value="{{ $classe->id }}">{{ $classe->nom }}</option>@endforeach
                        </select>
                    </div>
                @endif
                <div class="flex flex-col gap-2">
                    <span class="text-sm font-semibold">Pièces jointes <span class="font-normal text-texte-2">(facultatif)</span></span>
                    @if ($piecesGardees->isNotEmpty())
                        <ul class="flex flex-col divide-y divide-trait-doux rounded-champ border border-trait">
                            @foreach ($piecesGardees as $piece)
                                <li wire:key="piece-{{ $piece->id }}" class="flex items-center justify-between gap-3 px-3 py-2 text-courant">
                                    <a href="{{ route('annonces.fichier', $piece->id) }}" target="_blank" class="flex min-w-0 items-center gap-2 font-medium text-encre-700 hover:underline"><x-ui.icone nom="document" taille="size-4" class="shrink-0" /><span class="truncate">{{ $piece->nom }}</span> <span class="shrink-0 text-sm font-normal text-texte-2">· {{ $piece->tailleLisible() }}</span></a>
                                    <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="enleverPieceJointe({{ $piece->id }})">Enlever</x-ui.bouton>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    @if ($fichiers !== [])
                        <ul class="flex flex-col divide-y divide-trait-doux rounded-champ border border-trait">
                            @foreach ($fichiers as $position => $fichier)
                                <li wire:key="fichier-{{ $position }}-{{ $fichier->getFilename() }}" class="flex items-center justify-between gap-3 px-3 py-2 text-courant">
                                    <span class="min-w-0 truncate">{{ $fichier->getClientOriginalName() }} <span class="text-sm text-texte-2">· {{ number_format($fichier->getSize() / 1048576, 1, ',', ' ') }} Mo</span></span>
                                    <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="retirerFichier({{ $position }})">Retirer</x-ui.bouton>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    @if ($piecesGardees->count() + count($fichiers) < \App\Domaine\Portail\Services\Annonces::FICHIERS_MAXIMUM)
                        <label class="inline-flex h-10 w-fit cursor-pointer items-center gap-2 rounded-champ border border-trait-fort bg-white px-3.5 text-courant font-medium hover:bg-fond focus-within:ring-3 focus-within:ring-encre-100">
                            <x-ui.icone nom="plus" taille="size-4" />Joindre des fichiers
                            <input type="file" wire:model="ajout" multiple class="sr-only">
                        </label>
                    @endif
                    <span wire:loading wire:target="ajout" class="text-sm text-texte-2">Envoi en cours…</span>
                    <p class="text-sm text-texte-2">PDF, Word, Excel, PowerPoint, texte, image, son, vidéo ou archive ZIP : {{ \App\Domaine\Portail\Services\Annonces::FICHIERS_MAXIMUM }} fichiers au plus, 20 Mo chacun (50 Mo pour un son ou une vidéo). Les familles les ouvrent depuis le portail.</p>
                    @error('ajout.*')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                </div>
                @if ($panneau === 'publier' && ($annonce['cible'] ?? '') !== 'enseignants')
                    <label class="flex items-center gap-2 text-courant"><input type="checkbox" wire:model.live="annonce.par_email" class="size-[18px] accent-encre-600"> Envoyer aussi aux parents par {{ $canal }}</label>
                @endif
                @if ($apercu)
                    <x-ui.alerte ton="info">
                        @if (isset($apercu['sms']))
                            {{ $apercu['destinataires'] }} numéro(s) · {{ $apercu['unites'] }} caractères, soit {{ $apercu['sms'] }} SMS par parent ({{ $apercu['destinataires'] * $apercu['sms'] }} SMS facturés).
                        @else
                            {{ $apercu['destinataires'] }} famille(s) recevront l’annonce par e-mail. Les familles sans adresse e-mail la lisent sur le portail.
                        @endif
                    </x-ui.alerte>
                    <div class="rounded-panneau border border-trait bg-fond px-4 py-3">
                        <p class="text-sm text-texte-2">Aperçu de l’e-mail</p>
                        <p class="mt-1 font-semibold">{{ $apercu['sujet'] }}</p>
                        <p class="mt-2 whitespace-pre-line text-courant">{{ $apercu['texte'] }}</p>
                    </div>
                @endif
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Revenir</x-ui.bouton>
                @if ($panneau === 'modifier')
                    <x-ui.bouton type="submit" form="form-annonce" chargement="modifier">Enregistrer</x-ui.bouton>
                @else
                    <x-ui.bouton type="submit" form="form-annonce" chargement="publier">Publier</x-ui.bouton>
                @endif
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
