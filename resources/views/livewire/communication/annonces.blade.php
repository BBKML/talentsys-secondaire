<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Annonces" :sous-titre="'Informations publiées sur le portail des parents, et au choix envoyées par '.$canal.'.'">
        <x-slot:actions>
            <x-ui.bouton wire:click="ouvrir">Publier une annonce</x-ui.bouton>
        </x-slot:actions>
    </x-ui.en-tete>

    <x-ui.panneau>
        @if ($liste->isEmpty())
            <x-ui.etat-vide titre="Aucune annonce cette année" texte="Réunion de parents, fermeture exceptionnelle, rappel de paiement : publiez-la ici, les parents la lisent sur le portail." />
        @else
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Annonce</th><th>Pour</th><th>Publiée le</th><th>Messages</th><th>État</th><th class="w-28"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach ($liste as $ligne)
                            <tr wire:key="annonce-{{ $ligne->id }}" @class(['text-texte-2' => $ligne->retiree_le !== null])>
                                <td>
                                    <span class="font-semibold">{{ $ligne->titre }}</span>
                                    <span class="block max-w-xl truncate text-sm text-texte-2">{{ $ligne->contenu }}</span>
                                    @if ($ligne->fichiers->isNotEmpty())
                                        <span class="mt-1 flex flex-wrap gap-x-3 gap-y-1 text-sm">
                                            @foreach ($ligne->fichiers as $fichier)
                                                <a href="{{ route('annonces.fichier', $fichier->id) }}" target="_blank" class="inline-flex items-center gap-1 font-medium text-encre-700 hover:underline"><x-ui.icone nom="document" taille="size-4" />{{ $fichier->nom }}</a>
                                            @endforeach
                                        </span>
                                    @endif
                                </td>
                                <td class="text-sm">{{ $ligne->libelleCible() }}</td>
                                <td class="text-sm tabular-nums">{{ $ligne->publiee_le->format('d/m/Y H:i') }}<span class="block text-texte-2">{{ $ligne->auteur->nomComplet() }}</span></td>
                                <td class="text-sm tabular-nums">{{ $ligne->par_email ? $ligne->emails_envoyes : '—' }}</td>
                                <td>@if ($ligne->retiree_le)<x-ui.etiquette>Retirée</x-ui.etiquette>@else<x-ui.etiquette ton="succes">En ligne</x-ui.etiquette>@endif</td>
                                <td class="text-right">
                                    @unless ($ligne->retiree_le)
                                        <x-ui.confirmation titre="Retirer cette annonce ?" confirmer="Retirer" action="retirer({{ $ligne->id }})">
                                            <x-slot:declencheur><x-ui.bouton variante="discret" class="h-8 px-2.5">Retirer</x-ui.bouton></x-slot:declencheur>
                                            « {{ $ligne->titre }} » disparaît du portail. Les messages déjà partis ne sont pas rappelés.
                                        </x-ui.confirmation>
                                    @endunless
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.panneau>

    @if ($panneau === 'publier')
        <x-ui.panneau-lateral titre="Publier une annonce">
            <form id="form-annonce" wire:submit="publier" class="flex flex-col gap-5">
                @error('annonce')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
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
                </fieldset>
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
                    @if (count($fichiers) < \App\Domaine\Portail\Services\Annonces::FICHIERS_MAXIMUM)
                        <label class="inline-flex h-10 w-fit cursor-pointer items-center gap-2 rounded-champ border border-trait-fort bg-white px-3.5 text-courant font-medium hover:bg-fond focus-within:ring-3 focus-within:ring-encre-100">
                            <x-ui.icone nom="plus" taille="size-4" />Joindre des fichiers
                            <input type="file" wire:model="ajout" multiple class="sr-only">
                        </label>
                    @endif
                    <span wire:loading wire:target="ajout" class="text-sm text-texte-2">Envoi en cours…</span>
                    <p class="text-sm text-texte-2">PDF, Word, Excel, PowerPoint, texte, image, son, vidéo ou archive ZIP : {{ \App\Domaine\Portail\Services\Annonces::FICHIERS_MAXIMUM }} fichiers au plus, 20 Mo chacun (50 Mo pour un son ou une vidéo). Les familles les ouvrent depuis le portail.</p>
                    @error('ajout.*')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                </div>
                <label class="flex items-center gap-2 text-courant"><input type="checkbox" wire:model.live="annonce.par_email" class="size-[18px] accent-encre-600"> Envoyer aussi aux parents par {{ $canal }}</label>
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
                <x-ui.bouton type="submit" form="form-annonce" chargement="publier">Publier</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
