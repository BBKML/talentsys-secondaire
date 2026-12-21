{{-- Fiche du campus ouvert (demande du client du 15/12/2026) : les autres campus, le siège et les temps
     de trajet se gèrent sur la page « Tous les campus » du super administrateur. --}}
<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Paramètres" sous-titre="Fiche du campus ouvert. Son nom, son signataire et son numéro d'autorisation figurent sur les documents officiels.">
        <x-slot:actions>
            @if ($modifiable)
                @can('entites.modifier')
                    <x-ui.bouton icone="crayon" wire:click="editer({{ $entite->id }})">Modifier</x-ui.bouton>
                @endcan
            @endif
        </x-slot:actions>
    </x-ui.en-tete>

    <x-parametres.cadre>

    <article @class([
        'flex flex-col gap-5 rounded-panneau border bg-white p-5 shadow-pose',
        'border-encre-300 ring-1 ring-encre-100' => $entite->estSiege(),
        'border-trait' => ! $entite->estSiege(),
    ])>
        <header class="flex items-start gap-4">
            <span class="flex size-14 shrink-0 items-center justify-center overflow-hidden rounded-champ border border-trait bg-fond">
                @if ($entite->logo_chemin)
                    <img src="{{ route('entites.image', ['entite' => $entite->id, 'quoi' => 'logo', 'v' => md5((string) $entite->logo_chemin)]) }}" alt="" class="size-12 object-contain">
                @else
                    <x-ui.icone nom="livre" taille="size-6" class="text-encre-600" />
                @endif
            </span>
            <div class="flex min-w-0 flex-1 flex-col gap-0.5">
                <h2 class="text-intertitre font-semibold break-words">{{ $entite->nom }}</h2>
                <span class="text-sm text-texte-2">{{ $entite->code }}@if ($entite->sigle) · {{ $entite->sigle }}@endif · {{ $entite->type->libelle() }}</span>
                {{-- Sur téléphone, l'étiquette passe sous le nom : à droite, elle lui laissait 100 px et le coupait au milieu d'un mot. --}}
                @if ($entite->estSiege())<x-ui.etiquette ton="info" class="mt-1 self-start sm:hidden">Siège du groupe</x-ui.etiquette>@endif
            </div>
            @if ($entite->estSiege())<x-ui.etiquette ton="info" class="max-sm:hidden">Siège du groupe</x-ui.etiquette>@endif
        </header>

        <dl class="grid max-w-md grid-cols-3 gap-2 text-center">
            <div class="rounded-champ bg-fond px-2 py-2"><dt class="text-sm text-texte-2">Élèves</dt><dd class="text-intertitre font-semibold tabular-nums">{{ $chiffres['eleves'] }}</dd></div>
            <div class="rounded-champ bg-fond px-2 py-2"><dt class="text-sm text-texte-2">Personnel</dt><dd class="text-intertitre font-semibold tabular-nums">{{ $chiffres['personnel'] }}</dd></div>
            <div class="rounded-champ bg-fond px-2 py-2"><dt class="text-sm text-texte-2">Comptes</dt><dd class="text-intertitre font-semibold tabular-nums">{{ $chiffres['comptes'] }}</dd></div>
        </dl>

        <dl class="grid gap-x-6 gap-y-3 text-courant sm:grid-cols-2">
            <div class="flex flex-col gap-0.5">
                <dt class="text-sm text-texte-2">Responsable</dt>
                <dd>@if ($entite->responsable){{ $entite->responsable->nom }} {{ $entite->responsable->prenoms }}@else<span class="text-attention">à désigner</span>@endif</dd>
            </div>
            <div class="flex flex-col gap-0.5">
                <dt class="text-sm text-texte-2">Contact</dt>
                <dd>
                    @if ($entite->telephone || $entite->email)
                        {{ \App\Domaine\Comptes\Support\Telephone::formater($entite->telephone) }}@if ($entite->telephone && $entite->email) · @endif{{ $entite->email }}
                    @else<span class="text-attention">à compléter</span>@endif
                </dd>
            </div>
            <div class="flex flex-col gap-0.5">
                <dt class="text-sm text-texte-2">Adresse</dt>
                <dd>@if ($entite->adresse || $entite->ville){{ collect([$entite->adresse, $entite->ville])->filter()->implode(', ') }}@else<span class="text-attention">à compléter</span>@endif</dd>
            </div>
            <div class="flex flex-col gap-0.5">
                <dt class="text-sm text-texte-2">Numéro d'autorisation</dt>
                <dd>@if ($entite->numero_autorisation){{ $entite->numero_autorisation }}@else<span class="text-attention">à compléter</span>@endif</dd>
            </div>
            <div class="flex flex-col gap-0.5">
                <dt class="text-sm text-texte-2">Signataire</dt>
                <dd>@if ($entite->signataire_nom){{ $entite->signataire_nom }}@if ($entite->signataire_titre), {{ $entite->signataire_titre }}@endif @else<span class="text-attention">à compléter</span>@endif</dd>
            </div>
            <div class="flex flex-col gap-0.5">
                <dt class="text-sm text-texte-2">Logo et cachet</dt>
                <dd>{{ $entite->logo_chemin ? 'Logo ajouté' : 'Pas de logo' }} · {{ $entite->cachet_chemin ? 'cachet ajouté' : 'pas de cachet' }}</dd>
            </div>
        </dl>
    </article>

    @can('entites.administrer')
        <p class="text-sm text-texte-2">Ajouter un campus, en désactiver un, changer le siège du groupe ou saisir les temps de trajet entre campus : page <a href="{{ route('campus') }}" wire:navigate class="font-semibold text-encre-700 hover:underline">« Tous les campus »</a>.</p>
    @endcan

    @if ($panneau)
        <x-ui.panneau-lateral titre="Modifier le campus">
            <form id="form-entite" wire:submit="enregistrer" class="flex flex-col gap-5">
                @include('livewire.parametres.partiels.champs-campus', ['creation' => false])
                @if ($editee)
                    <x-ui.selecteur libelle="Responsable du campus" nom="responsable" wire:model="responsable" aide="Un compte du personnel ayant un rôle dans ce campus. Le titre ne donne aucun droit : ce sont ses rôles qui comptent.">
                        <option value="">Aucun pour le moment</option>
                        @foreach ($responsablesPossibles as $possible)<option value="{{ $possible->id }}">{{ $possible->nom }} {{ $possible->prenoms }}</option>@endforeach
                    </x-ui.selecteur>
                    <div class="grid grid-cols-2 gap-4 border-t border-trait pt-4 max-sm:grid-cols-1">
                        @foreach (['logo' => 'Logo des documents', 'cachet' => 'Cachet et signature'] as $quoi => $libelleImage)
                            <div class="flex flex-col gap-2">
                                <span class="text-sm font-semibold">{{ $libelleImage }} <span class="font-normal text-texte-2">(facultatif)</span></span>
                                @if ($editee->{$quoi.'_chemin'})
                                    <img src="{{ route('entites.image', ['entite' => $editee->id, 'quoi' => $quoi, 'v' => md5((string) $editee->{$quoi.'_chemin'})]) }}" alt="" class="h-20 w-auto self-start rounded-champ border border-trait bg-white object-contain p-1">
                                    <button type="button" wire:click="retirerImage('{{ $quoi }}')" class="self-start text-sm font-semibold text-encre-700">Retirer</button>
                                @endif
                                <label class="inline-flex h-9 cursor-pointer items-center self-start rounded-champ border border-trait-fort bg-white px-3 text-sm font-semibold hover:bg-fond">
                                    {{ $editee->{$quoi.'_chemin'} ? 'Remplacer' : 'Choisir une image' }}
                                    <input type="file" wire:model="{{ $quoi }}" accept="image/png,image/jpeg" class="sr-only">
                                </label>
                                @error($quoi)<p class="text-sm text-erreur">{{ $message }}</p>@enderror
                            </div>
                        @endforeach
                    </div>
                @endif
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-entite" chargement="enregistrer">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
    </x-parametres.cadre>
</div>
