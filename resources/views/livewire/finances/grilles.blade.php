@php
    use App\Domaine\Socle\Support\Montant;
    $pastille = fn (bool $choisie) => 'inline-flex h-10 items-center rounded-full border px-4 text-courant font-semibold '.($choisie ? 'border-encre-600 bg-encre-600 text-white' : 'border-trait-fort bg-white text-texte hover:border-texte-3 hover:bg-survol');
    $champ = 'h-10 w-full rounded-champ border border-trait-fort bg-white px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none';
    $parAnnee = $annee ? ['annee' => $annee->id] : [];
    $frequence = fn ($type) => match ($type->periodicite->value) {
        'mensuelle' => 'Chaque mois',
        'tranches' => 'En plusieurs fois',
        default => 'En une fois',
    };
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Frais de scolarité" sous-titre="Combien paie chaque élève, et à quelles dates.">
        <x-slot:actions>
            @if ($annees->isNotEmpty())
                <label for="annee-frais" class="sr-only">Année scolaire</label>
                <select id="annee-frais" wire:model.live="anneeId" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant tabular-nums focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                    @foreach ($annees as $choix)
                        <option value="{{ $choix->id }}">{{ $choix->libelle }} · {{ mb_strtolower($choix->etat->libelle()) }}</option>
                    @endforeach
                </select>
            @endif
            @if ($modifiable && $typesFrais->isNotEmpty())
                <x-ui.bouton icone="plus" wire:click="ajouter">Ajouter un prix</x-ui.bouton>
            @endif
        </x-slot:actions>
    </x-ui.en-tete>

    @if (! $annee)
        <x-ui.panneau>
            <x-ui.etat-vide titre="Aucune année scolaire" texte="Les prix appartiennent à une année : créez-la d'abord dans Paramètres › Années scolaires." />
        </x-ui.panneau>
    @else
        @if ($annee->estCloturee())
            <x-ui.alerte ton="info">L'année {{ $annee->libelle }} est clôturée : ses prix se consultent, ils ne se changent plus.</x-ui.alerte>
        @elseif ($anneeSource)
            <form wire:submit="reprendre" class="flex flex-wrap items-end justify-between gap-4 rounded-panneau border border-encre-100 bg-white px-5 py-4">
                <div class="flex flex-col gap-1">
                    <span class="text-courant font-semibold">Aucun prix pour {{ $annee->libelle }}</span>
                    <span class="text-sm text-texte-2">Reprenez les prix et les dates de paiement de {{ $anneeSource->libelle }}, avec une augmentation si besoin, puis ajustez ce qui change.</span>
                    @error('augmentation')<span class="text-sm text-erreur">{{ $message }}</span>@enderror
                </div>
                <div class="flex items-end gap-3">
                    <div class="flex flex-col gap-1.5">
                        <label for="augmentation" class="text-sm font-semibold">Augmentation (%)</label>
                        <input id="augmentation" type="text" inputmode="decimal" wire:model="augmentation" class="h-10 w-24 rounded-champ border border-trait-fort bg-white px-3 text-courant tabular-nums focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                    </div>
                    <x-ui.bouton type="submit" variante="secondaire" chargement="reprendre">Reprendre les prix de {{ $anneeSource->libelle }}</x-ui.bouton>
                </div>
            </form>
        @endif

        @if ($sansFrais > 0)
            <div class="flex flex-wrap items-center justify-between gap-4 rounded-panneau border border-attention bg-attention-fond px-5 py-4">
                <span class="text-courant font-semibold text-attention">{{ $sansFrais > 1 ? $sansFrais.' élèves sont inscrits' : '1 élève est inscrit' }} sans frais : on ne leur demande rien.</span>
                @can('obligations.modifier')
                    <x-ui.bouton variante="secondaire" :href="route('frais.ecarts', $parAnnee)" wire:navigate>Voir et corriger</x-ui.bouton>
                @endcan
            </div>
        @elseif ($prixChange && $modifiable)
            <div class="flex flex-wrap items-center justify-between gap-4 rounded-panneau bg-encre-50 px-5 py-4">
                <span class="text-courant text-encre-700"><span class="font-semibold">Ce prix vaut pour les prochaines inscriptions.</span> Les élèves déjà inscrits gardent l’ancien.</span>
                @can('obligations.modifier')
                    <x-ui.bouton variante="secondaire" :href="route('frais.ecarts', $parAnnee)" wire:navigate>L’appliquer aux élèves déjà inscrits</x-ui.bouton>
                @endcan
            </div>
        @endif

        @if ($manquants)
            <x-ui.alerte>
                <span class="font-semibold">On ne peut pas inscrire ces élèves, il manque un prix :</span>
                {{ implode(' · ', array_slice($manquants, 0, 8)) }}{{ count($manquants) > 8 ? ' · et '.(count($manquants) - 8).' autres' : '' }}.
            </x-ui.alerte>
        @endif

        @error('liste')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror

        {{-- La question que tout le monde pose : combien paie un élève, et quand. --}}
        @if ($apercu)
            <section aria-label="Combien paie un élève" class="flex flex-col gap-5 rounded-panneau border border-trait bg-white p-5 shadow-pose">
                <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
                    <h2 class="text-fenetre font-semibold">Combien paie un élève de {{ trim($apercu['niveau']->code.' '.$apercu['serie']?->code) }} ?</h2>
                    <div role="group" aria-label="Statut de l’élève" class="flex flex-wrap gap-2">
                        @foreach (['non_affecte' => 'Non affecté', 'affecte' => 'Affecté par l’État'] as $valeur => $libelle)
                            <button type="button" wire:click="$set('apercuStatut', '{{ $valeur }}')" aria-pressed="{{ $apercu['statut']->value === $valeur ? 'true' : 'false' }}" class="{{ $pastille($apercu['statut']->value === $valeur) }}">{{ $libelle }}</button>
                        @endforeach
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-x-6 gap-y-3">
                    <div role="group" aria-label="Niveau" class="flex flex-wrap gap-2">
                        @foreach ($niveauxProposes as $niveau)
                            <button type="button" wire:key="apercu-{{ $niveau->id }}" wire:click="$set('apercuNiveau', '{{ $niveau->id }}')" aria-pressed="{{ $apercu['niveau']->id === $niveau->id ? 'true' : 'false' }}" class="{{ $pastille($apercu['niveau']->id === $niveau->id) }}">{{ $niveau->code }}</button>
                        @endforeach
                    </div>
                    @if ($apercu['series']->isNotEmpty())
                        <label class="flex items-center gap-2 text-sm font-semibold">Série
                            <select wire:model.live="apercuSerie" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant font-normal focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                                @foreach ($apercu['series'] as $serieProposee)
                                    <option value="{{ $serieProposee->id }}" @selected($serieProposee->id === $apercu['serie']?->id)>{{ $serieProposee->code }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endif
                    @if ($apercu['parRegime'])
                        <label class="flex items-center gap-2 text-sm font-semibold">Régime
                            <select wire:model.live="apercuRegime" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant font-normal focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                                @foreach (\App\Domaine\Eleves\Enums\Regime::cases() as $regimePropose)
                                    <option value="{{ $regimePropose->value }}">{{ $regimePropose->libelle() }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endif
                </div>

                <div class="grid gap-x-10 gap-y-6 lg:grid-cols-2">
                    <div>
                        <dl class="divide-y divide-trait text-courant">
                            @foreach ($apercu['lignes'] as $ligne)
                                <div class="flex items-baseline justify-between gap-4 py-2.5">
                                    <dt>{{ $ligne['libelle'] }}@if ($ligne['mensualite'])<span class="block text-sm text-texte-2">{{ Montant::formater($ligne['mensualite']) }} par mois, {{ $ligne['mois'] }} mois</span>@endif</dt>
                                    <dd class="font-semibold whitespace-nowrap tabular-nums">{{ Montant::formater($ligne['montant']) }}</dd>
                                </div>
                            @endforeach
                            @foreach ($apercu['manquants'] as $libelle)
                                <div class="flex items-baseline justify-between gap-4 py-2.5 text-attention">
                                    <dt>{{ $libelle }}</dt>
                                    <dd class="font-semibold">Prix à saisir</dd>
                                </div>
                            @endforeach
                        </dl>
                        <p class="flex flex-wrap items-baseline justify-between gap-x-4 border-t-2 border-texte pt-3">
                            <span class="text-intertitre font-semibold">Total de l’année</span>
                            <span class="text-chiffre font-semibold whitespace-nowrap tabular-nums">{{ Montant::formater($apercu['total']) }}</span>
                        </p>
                    </div>
                    <div class="flex flex-col gap-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h3 class="text-intertitre font-semibold">Quand payer</h3>
                            @if ($modifiable && $apercu['fraisParTranches'])
                                <x-ui.bouton variante="discret" icone="calendrier" :href="route('frais.plans', $parAnnee + ['frais' => $apercu['fraisParTranches'], 'niveau' => $apercu['niveau']->id])" wire:navigate>Changer les dates</x-ui.bouton>
                            @endif
                        </div>
                        <ol class="ml-1.5 flex flex-col border-l-2 border-encre-100">
                            @foreach ($apercu['dates'] as $date)
                                <li class="relative flex items-baseline justify-between gap-4 py-2 pl-5 text-courant before:absolute before:top-3.5 before:-left-[7px] before:size-3 before:rounded-full before:bg-encre-600">
                                    <span>{{ $date['inscription'] ? 'À l’inscription' : 'Avant le '.$date['date']->translatedFormat('j F Y') }}</span>
                                    <span class="font-semibold whitespace-nowrap tabular-nums">{{ Montant::formater($date['montant']) }}</span>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                </div>

                @if ($apercu['choix'])
                    <p class="border-t border-trait pt-4 text-courant text-texte-2"><span class="font-semibold text-texte">En plus, si la famille le choisit :</span>
                        {{ implode(', ', array_map(fn ($c) => $c['libelle'].' '.Montant::formater($c['montant']).($c['mensuel'] ? ' par mois' : ''), $apercu['choix'])) }}.</p>
                @endif
            </section>
        @endif

        @if ($typesFrais->isEmpty())
            <x-ui.panneau>
                <x-ui.etat-vide titre="Aucun frais" texte="Créez d’abord un frais dans « Liste des frais et modes de paiement », en bas de cette page." />
            </x-ui.panneau>
        @endif

        {{-- Les prix : une ligne par groupe d'élèves ; « Modifier » et « Autre prix » ouvrent le formulaire. --}}
        @foreach (['Frais obligatoires' => $obligatoires, 'Frais au choix de la famille' => $facultatifs] as $titreBloc => $blocs)
            @continue($blocs === [])
            <x-ui.panneau :titre="$titreBloc" wire:key="bloc-{{ $loop->index }}">
                <div class="divide-y divide-trait px-5">
                    @foreach ($blocs as $bloc)
                        @php
                            $type = $bloc['type'];
                        @endphp
                        <div wire:key="frais-{{ $type->id }}" class="grid gap-x-8 gap-y-1 py-4 md:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
                            <div class="flex flex-col items-start">
                                <h3 class="text-intertitre font-semibold">{{ $type->libelle }}</h3>
                                <span class="text-sm text-texte-2">{{ $frequence($type) }}</span>
                                @if ($modifiable && $bloc['tarifs'])
                                    <x-ui.bouton variante="discret" icone="plus" class="-ml-4" wire:click="ajouter({{ $type->id }})" aria-label="Autre prix pour {{ $type->libelle }}">Autre prix</x-ui.bouton>
                                @endif
                            </div>
                            <ul class="flex flex-col">
                                @forelse ($bloc['tarifs'] as $tarif)
                                    <li wire:key="tarif-{{ $type->id }}-{{ implode('-', $tarif['ids']) }}" class="flex min-h-11 flex-wrap items-center gap-x-4 text-courant">
                                        <span class="min-w-0 flex-1 basis-40">{{ $tarif['eleves'] }}</span>
                                        <span class="font-semibold whitespace-nowrap tabular-nums">{{ Montant::formater($tarif['montant']) }}@if ($type->periodicite->value === 'mensuelle')<span class="font-normal text-texte-2"> par mois</span>@endif</span>
                                        @if ($modifiable)
                                            <x-ui.bouton variante="discret" class="-mr-4" wire:click="modifier({{ $type->id }}, {{ json_encode($tarif['ids']) }})" aria-label="Modifier {{ $type->libelle }}, {{ $tarif['eleves'] }}">Modifier</x-ui.bouton>
                                        @endif
                                    </li>
                                @empty
                                    <li class="flex min-h-11 flex-wrap items-center justify-between gap-3 text-courant">
                                        <span class="font-medium text-attention">Prix à saisir, sinon on ne peut inscrire personne.</span>
                                        @if ($modifiable)
                                            <x-ui.bouton variante="secondaire" wire:click="ajouter({{ $type->id }})" aria-label="Saisir le prix de {{ $type->libelle }}">Saisir le prix</x-ui.bouton>
                                        @endif
                                    </li>
                                @endforelse
                            </ul>
                        </div>
                    @endforeach
                </div>
            </x-ui.panneau>
        @endforeach

        @if ($inutilises->isNotEmpty())
            <details wire:ignore.self class="group rounded-panneau border border-trait bg-white shadow-pose">
                <summary class="flex min-h-12 cursor-pointer list-none items-center justify-between gap-3 px-5 text-courant font-semibold [&::-webkit-details-marker]:hidden">
                    {{ $inutilises->count() > 1 ? $inutilises->count().' frais que vous n’utilisez pas' : '1 frais que vous n’utilisez pas' }}
                    <x-ui.icone nom="chevron-bas" taille="size-4" class="text-texte-2 transition-transform group-open:rotate-180" />
                </summary>
                <div class="flex flex-col gap-3 px-5 pb-5">
                    <p class="text-sm text-texte-2">Sans prix, personne ne les paie.{{ $modifiable ? ' Pour vous en servir, donnez-leur un prix.' : '' }}</p>
                    <ul class="flex flex-wrap gap-2">
                        @foreach ($inutilises as $type)
                            <li wire:key="inutilise-{{ $type->id }}">
                                @if ($modifiable)
                                    <x-ui.bouton variante="secondaire" icone="plus" wire:click="ajouter({{ $type->id }})" aria-label="Donner un prix à {{ $type->libelle }}">{{ $type->libelle }}</x-ui.bouton>
                                @else
                                    <span class="inline-flex h-10 items-center rounded-champ bg-discret px-4 text-courant">{{ $type->libelle }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            </details>
        @endif
    @endif

    {{-- Ce qui se règle une fois : à part, pour ne pas encombrer la page. --}}
    <nav aria-label="Autres réglages des frais" class="flex flex-col gap-2">
        <h2 class="text-intertitre font-semibold">Autres réglages</h2>
        <ul class="grid gap-3 md:grid-cols-3">
            @foreach (array_filter([
                ['frais.plans', 'calendrier', 'Dates de paiement', 'Niveau par niveau'],
                auth()->user()->can('obligations.modifier') ? ['frais.ecarts', 'renouveler', 'Corriger les élèves déjà inscrits', 'Leur appliquer les prix d’aujourd’hui'] : null,
                ['frais.types', 'liste', 'Liste des frais et modes de paiement', 'Ajouter un frais, Mobile Money, banque…'],
            ]) as [$route, $icone, $libelle, $detail])
                <li>
                    <a href="{{ route($route, $route === 'frais.types' ? [] : $parAnnee) }}" wire:navigate class="flex h-full items-center gap-3 rounded-panneau border border-trait bg-white px-4 py-3 shadow-pose hover:border-texte-3 hover:bg-survol">
                        <x-ui.icone :nom="$icone" class="text-encre-600" />
                        <span class="min-w-0"><span class="block text-courant font-semibold">{{ $libelle }}</span><span class="block text-sm text-texte-2">{{ $detail }}</span></span>
                    </a>
                </li>
            @endforeach
        </ul>
    </nav>

    @if ($annee && $panneau)
        <x-ui.panneau-lateral :titre="$lignesModifiees ? 'Modifier le prix' : 'Ajouter un prix'">
            <form id="form-tarif" wire:submit="enregistrer" class="flex flex-col gap-5">
                @error('tarif')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <div class="flex flex-col gap-1.5">
                    <label for="champ-frais" class="text-sm font-semibold">Pour quel frais ?</label>
                    <select id="champ-frais" wire:model.live="frais" @disabled($lignesModifiees) @error('frais') aria-invalid="true" @enderror
                        class="h-10 w-full rounded-champ border bg-white px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none disabled:bg-discret {{ $errors->has('frais') ? 'border-erreur' : 'border-trait-fort' }}">
                        <option value="">Choisissez le frais</option>
                        @foreach ($typesFrais as $choix)
                            <option value="{{ $choix->id }}">{{ $choix->libelle }}</option>
                        @endforeach
                    </select>
                    @error('frais')<p class="flex items-center gap-1.5 text-sm text-erreur"><x-ui.icone nom="alerte" taille="size-4" />{{ $message }}</p>@enderror
                </div>

                <fieldset class="flex flex-col gap-2" data-cases>
                    <legend class="mb-1 text-sm font-semibold">Quels niveaux ?</legend>
                    <x-ui.tout-cocher :nombre="$niveauxProposes->count()" class="-ml-1.5 self-start" />
                    <div class="grid grid-cols-3 gap-x-4 gap-y-2.5 sm:grid-cols-4">
                        @foreach ($niveauxProposes as $niveau)
                            <label wire:key="niveau-{{ $niveau->id }}" class="flex items-center gap-2 text-courant">
                                <input type="checkbox" wire:model.live="niveaux" value="{{ $niveau->id }}" class="size-[18px] accent-encre-600"> {{ $niveau->code }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                @if ($niveauSeul && $niveauSeul->series->isNotEmpty())
                    <div class="flex flex-col gap-1.5">
                        <label for="champ-serie" class="text-sm font-semibold">Quelle série ?</label>
                        <select id="champ-serie" wire:model.live="serie" class="{{ $champ }}">
                            <option value="">Toutes les séries de {{ $niveauSeul->code }}</option>
                            @foreach ($niveauSeul->series as $choix)
                                <option value="{{ $choix->id }}">{{ $niveauSeul->code }} {{ $choix->code }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif

                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="flex flex-col gap-1.5">
                        <label for="champ-statut" class="text-sm font-semibold">Quels élèves ?</label>
                        <select id="champ-statut" wire:model.live="statut" class="{{ $champ }}">
                            <option value="">Affectés et non affectés</option>
                            <option value="affecte">Affectés par l’État seulement</option>
                            <option value="non_affecte">Non affectés seulement</option>
                        </select>
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <label for="champ-regime" class="text-sm font-semibold">Externes ou internes ?</label>
                        <select id="champ-regime" wire:model.live="regime" class="{{ $champ }}">
                            <option value="">Tous</option>
                            <option value="externe">Externes seulement</option>
                            <option value="demi_pensionnaire">Demi-pensionnaires seulement</option>
                            <option value="interne">Internes seulement</option>
                        </select>
                    </div>
                </div>

                <x-ui.champ libelle="Prix en F CFA" nom="montant" inputmode="numeric" autocomplete="off" placeholder="Par exemple 150 000" wire:model.live.debounce.400ms="montant"
                    :aide="$typeChoisi?->periodicite->value === 'mensuelle' ? 'Le prix d’un mois.' : null" />

                @if ($phrase)
                    <p class="rounded-champ bg-encre-50 px-4 py-3 text-courant font-semibold text-encre-700" role="status">{{ $phrase }}</p>
                @endif
                <p class="text-sm text-texte-2">Un prix pour un niveau précis passe avant celui de tous les niveaux. Les élèves déjà inscrits gardent leur prix.</p>
            </form>
            <x-slot:pied>
                @if ($lignesModifiees)
                    <div class="mr-auto">
                        <x-ui.confirmation titre="Retirer ce prix ?" confirmer="Retirer" action="retirer({{ (int) $frais }}, {{ json_encode($lignesModifiees) }})" variante="danger">
                            <x-slot:declencheur><x-ui.bouton variante="discret">Retirer ce prix</x-ui.bouton></x-slot:declencheur>
                            Ces élèves ne paieront plus ce prix à leur prochaine inscription. Les élèves déjà inscrits ne changent pas.
                        </x-ui.confirmation>
                    </div>
                @endif
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-tarif" chargement="enregistrer">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
