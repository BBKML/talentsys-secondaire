<div class="flex flex-col gap-5">
    <x-ui.alerte ton="info">
        Préparez ici le calcul automatique de l’emploi du temps : la liste d’état dit ce qui manque, les autres rubriques servent à le corriger.
        Quand tout est prêt, passez à l’étape « Génération ».
    </x-ui.alerte>

    <nav aria-label="Préparation" class="flex flex-wrap gap-2">
        @foreach ($sections as $cle => $libelle)
            <button type="button" wire:click="$set('section', '{{ $cle }}')" @if ($section === $cle) aria-current="page" @endif
                class="h-9 rounded-full border px-3.5 text-courant {{ $section === $cle ? 'border-encre-600 bg-encre-50 font-semibold text-encre-700' : 'border-trait bg-white font-medium text-texte-2 hover:text-texte' }}">{{ $libelle }}</button>
        @endforeach
    </nav>

    @if (! $annee)
        <x-ui.alerte ton="attention">Aucune année active : activez l’année avant de préparer l’emploi du temps.</x-ui.alerte>
    @elseif ($section === 'etat')
        <x-ui.panneau titre="État de préparation">
            <x-slot:actions>
                <span class="text-sm text-texte-2">Analyse faite en {{ number_format($resultat['duree_ms'] / 1000, 1, ',', '') }} s</span>
                <x-ui.bouton variante="secondaire" class="h-9" wire:click="$refresh">Relancer</x-ui.bouton>
            </x-slot:actions>
            <ul class="flex flex-col px-5 pb-4">
                @foreach ($resultat['lignes'] as $ligne)
                    <li class="flex items-start gap-3 border-t border-trait-doux py-3 first:border-t-0">
                        @if ($ligne['etat'] === 'bloquant')
                            <x-ui.etiquette ton="erreur" class="shrink-0">✖ Bloquant</x-ui.etiquette>
                        @elseif ($ligne['etat'] === 'avertissement')
                            <x-ui.etiquette ton="attention" class="shrink-0">⚠ À vérifier</x-ui.etiquette>
                        @else
                            <x-ui.etiquette ton="succes" class="shrink-0">✔ Prêt</x-ui.etiquette>
                        @endif
                        <div class="min-w-0 flex-1 text-courant">
                            <span class="font-semibold">{{ $ligne['controle'] }}</span> · {{ $ligne['message'] }}
                        </div>
                        @if ($ligne['lien'] && $ligne['etat'] !== 'pret')
                            @if ($ligne['lien'] === 'creneaux')
                                <x-ui.bouton variante="discret" class="h-8 shrink-0 px-2.5" wire:click="$dispatch('afficher-vue', { vue: 'creneaux' })">Corriger</x-ui.bouton>
                            @else
                                <x-ui.bouton variante="discret" class="h-8 shrink-0 px-2.5" wire:click="$set('section', '{{ $ligne['lien'] }}')">Corriger</x-ui.bouton>
                            @endif
                        @endif
                    </li>
                @endforeach
            </ul>
        </x-ui.panneau>
        @if ($resultat['classes_bloquees'] !== [])
            <x-ui.panneau titre="Classes bloquées">
                <p class="px-5 text-courant text-texte-2">Ces classes ne peuvent pas être calculées en l’état. Elles pourront être écartées du calcul, et seront alors signalées.</p>
                <ul class="flex flex-col px-5 pt-2 pb-4">
                    @foreach ($resultat['classes_bloquees'] as $classeId => $raisons)
                        <li class="border-t border-trait-doux py-2 text-courant first:border-t-0"><span class="font-semibold">{{ $nomsClasses[$classeId] ?? '' }}</span> : {{ implode(' ; ', $raisons) }}</li>
                    @endforeach
                </ul>
            </x-ui.panneau>
        @endif
    @elseif ($section === 'volumes')
        <x-ui.panneau titre="Volumes horaires à valider">
            <x-slot:actions>
                <label class="flex items-center gap-2 text-courant"><input type="checkbox" wire:model.live="seulementAValider" class="size-[18px] accent-encre-600"> Seulement les volumes à valider</label>
            </x-slot:actions>
            <div class="flex flex-col gap-4 px-5 pb-5">
                <p class="text-courant text-texte-2">L’administrateur saisit les volumes dans le programme ; vous les validez ici, avec leur source. Seuls les volumes validés seront placés par le calcul. Un volume modifié repasse « à valider ». Les volumes remplis avec la grille officielle (Classes › Programme) restent aussi à valider.</p>
                @error('volumes')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                @if ($lignes->isEmpty() && $propres->isEmpty())
                    <x-ui.etat-vide titre="Rien à valider" texte="Tous les volumes saisis sont validés." />
                @else
                    <div class="overflow-x-auto">
                        <table class="tableau" data-cases>
                            <thead><tr><th class="w-10"><x-ui.tout-cocher variante="case" :nombre="$lignes->count() + $propres->count()" /></th><th>Niveau</th><th>Matière</th><th class="text-right">Volume</th><th>Source</th><th>Statut</th></tr></thead>
                            <tbody>
                                @foreach ($lignes as $ligne)
                                    <tr wire:key="p-{{ $ligne->id }}">
                                        <td><input type="checkbox" wire:model="coches" value="p-{{ $ligne->id }}" aria-label="Choisir {{ $ligne->matiere->libelle }} en {{ $ligne->niveau_libelle }}" class="size-[18px] accent-encre-600"></td>
                                        <td>{{ $ligne->niveau_libelle }}{{ $ligne->serie_code ? ' '.$ligne->serie_code : '' }}</td>
                                        <td>{{ $ligne->matiere->libelle }}@if ($ligne->option) <span class="text-sm text-texte-2">· option {{ $ligne->option->libelle }}</span>@endif</td>
                                        <td class="text-right tabular-nums">{{ str_replace('.', ',', rtrim(rtrim((string) $ligne->volume_horaire, '0'), '.')) }} h</td>
                                        <td class="text-sm">{{ $ligne->volume_source ?? '—' }}</td>
                                        <td>@if ($ligne->volumeValide())<x-ui.etiquette ton="succes">Validé</x-ui.etiquette>@else<x-ui.etiquette ton="attention">À valider</x-ui.etiquette>@endif</td>
                                    </tr>
                                @endforeach
                                @foreach ($propres as $ligne)
                                    <tr wire:key="a-{{ $ligne->id }}">
                                        <td><input type="checkbox" wire:model="coches" value="a-{{ $ligne->id }}" aria-label="Choisir {{ $ligne->matiere->libelle }} en {{ $ligne->classe->nom }}" class="size-[18px] accent-encre-600"></td>
                                        <td>{{ $ligne->classe->nom }} <span class="text-sm text-texte-2">(volume propre à la classe)</span></td>
                                        <td>{{ $ligne->matiere->libelle }}</td>
                                        <td class="text-right tabular-nums">{{ str_replace('.', ',', rtrim(rtrim((string) $ligne->volume_horaire, '0'), '.')) }} h</td>
                                        <td class="text-sm">{{ $ligne->volume_source ?? '—' }}</td>
                                        <td>@if ($ligne->volumeValide())<x-ui.etiquette ton="succes">Validé</x-ui.etiquette>@else<x-ui.etiquette ton="attention">À valider</x-ui.etiquette>@endif</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="grid grid-cols-2 gap-4 max-md:grid-cols-1">
                        <x-ui.selecteur libelle="Source des volumes cochés" nom="source" wire:model.live="source" aide="Laissez « Garder la source indiquée » si chaque ligne a déjà la sienne.">
                            <option value="">Garder la source indiquée</option>
                            @foreach ($sources as $type)<option value="{{ $type->value }}">{{ $type->libelle() }}</option>@endforeach
                        </x-ui.selecteur>
                        @if ($source !== '' && \App\Domaine\EmploisDuTemps\Enums\SourceVolume::tryFrom($source)?->precisionDemandee())
                            <x-ui.champ libelle="Précision" nom="precision" wire:model="precision" maxlength="150" :aide="'Indiquez '.\App\Domaine\EmploisDuTemps\Enums\SourceVolume::tryFrom($source)->precisionDemandee().'.'" />
                        @endif
                    </div>
                    <div><x-ui.bouton variante="secondaire" wire:click="validerVolumes" chargement="validerVolumes">Valider les volumes cochés</x-ui.bouton></div>
                @endif
            </div>
        </x-ui.panneau>
    @elseif ($section === 'matieres')
        <x-ui.panneau titre="Règles des matières">
            <p class="px-5 text-courant text-texte-2">Ce sont des règles d’organisation, pas des volumes. Elles s’appliquent à toutes les lignes du programme de la matière sur ce campus.</p>
            @if ($matieres->isEmpty())
                <x-ui.etat-vide titre="Aucune matière au programme" texte="L’administrateur saisit le programme de l’année d’abord." />
            @else
                <div class="overflow-x-auto px-5 pb-4">
                    <table class="tableau">
                        <thead><tr><th>Matière</th><th>Découpage</th><th>Au plus par jour</th><th>Salle exigée</th><th>Moment préféré</th><th><span class="sr-only">Action</span></th></tr></thead>
                        <tbody>
                            @foreach ($matieres as $m)
                                @php
                                    $premiere = $m['lignes']->first();
                                    $homogene = $m['lignes']->every(fn ($l) => [$l->decoupage, $l->heures_max_jour, $l->type_salle, $l->moment_prefere] === [$premiere->decoupage, $premiere->heures_max_jour, $premiere->type_salle, $premiere->moment_prefere]);
                                @endphp
                                <tr wire:key="m-{{ $m['matiere']->id }}">
                                    <td>{{ $m['matiere']->libelle }}@unless ($homogene) <span class="text-sm text-attention">· règles différentes selon le niveau</span>@endunless</td>
                                    @if ($m['matiere']->estEps())
                                        <td class="text-sm">Une séance par semaine (tout le volume)</td>
                                        <td class="text-sm">—</td>
                                        <td class="text-sm">{{ $typesSalle[$premiere->typeSalleExige()] ?? 'Terrain d’EPS' }} (ou plein air)</td>
                                        <td class="text-sm">{{ \App\Domaine\EmploisDuTemps\Enums\MomentPrefere::from((string) $premiere->momentExige())->libelle() }}</td>
                                    @else
                                        <td class="text-sm">{{ \App\Domaine\EmploisDuTemps\Services\Preparation::libelleDecoupage($premiere->decoupage) }}</td>
                                        <td class="text-sm tabular-nums">{{ $premiere->heures_max_jour ?? 2 }} h</td>
                                        <td class="text-sm">{{ $typesSalle[$premiere->type_salle] ?? 'Aucune' }}</td>
                                        <td class="text-sm">{{ $premiere->moment_prefere ? \App\Domaine\EmploisDuTemps\Enums\MomentPrefere::from($premiere->moment_prefere)->libelle() : 'Indifférent' }}</td>
                                    @endif
                                    <td class="text-right"><x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="editerMatiere({{ $m['matiere']->id }})">Régler</x-ui.bouton></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>
    @elseif ($section === 'salles')
        <x-ui.panneau titre="Salles">
            <p class="px-5 text-courant text-texte-2">L’administrateur crée les salles ; vous indiquez leur type et le nombre de classes qu’elles accueillent en même temps (un terrain d’EPS peut en accueillir plusieurs).</p>
            @if ($salles->isEmpty())
                <x-ui.etat-vide titre="Aucune salle" texte="L’administrateur enregistre les salles d’abord (Classes › Salles)." />
            @else
                <div class="overflow-x-auto px-5 pb-4">
                    <table class="tableau">
                        <thead><tr><th>Salle</th><th>Type</th><th class="text-right">Places</th><th class="text-right">Classes en même temps</th><th><span class="sr-only">Action</span></th></tr></thead>
                        <tbody>
                            @foreach ($salles as $ligne)
                                <tr wire:key="s-{{ $ligne->id }}">
                                    <td>{{ $ligne->nom }}</td>
                                    <td class="text-sm">{{ $ligne->typeSalle()->libelle() }}@if ($ligne->type && ! \App\Domaine\Pedagogie\Enums\TypeSalle::tryFrom($ligne->type)) <span class="text-texte-2">(saisi : {{ $ligne->type }})</span>@endif</td>
                                    <td class="text-right tabular-nums">{{ $ligne->capacite ?? '—' }}</td>
                                    <td class="text-right tabular-nums">{{ $ligne->classes_simultanees }}</td>
                                    <td class="text-right"><x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="editerSalle({{ $ligne->id }})">Régler</x-ui.bouton></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>
    @elseif ($section === 'classes')
        <x-ui.panneau titre="Rythme des classes">
            <p class="px-5 text-courant text-texte-2">En double vacation, une classe a cours le matin seulement ou l’après-midi seulement. Le matin finit à la pause de midi.</p>
            <div class="overflow-x-auto px-5 pb-4">
                <table class="tableau">
                    <thead><tr><th>Classe</th><th>Salle habituelle</th><th>Rythme</th></tr></thead>
                    <tbody>
                        @foreach ($classes as $ligne)
                            <tr wire:key="c-{{ $ligne->id }}">
                                <td>{{ $ligne->nom }}</td>
                                <td class="text-sm">{{ $ligne->salle->nom ?? 'Aucune' }}</td>
                                <td>
                                    <label for="rythme-{{ $ligne->id }}" class="sr-only">Rythme de {{ $ligne->nom }}</label>
                                    <select id="rythme-{{ $ligne->id }}" wire:change="reglerRythme({{ $ligne->id }}, $event.target.value)" class="h-9 rounded-champ border border-trait-fort bg-white px-2.5 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                                        @foreach ($rythmes as $rythme)<option value="{{ $rythme->value }}" @selected($ligne->rythme === $rythme)>{{ $rythme->libelle() }}</option>@endforeach
                                    </select>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-ui.panneau>
    @elseif ($section === 'indisponibilites')
        <x-ui.panneau titre="Indisponibilités du personnel">
            <x-slot:actions>
                <x-ui.bouton variante="secondaire" icone="plus" class="h-9" wire:click="editerIndisponibilite">Ajouter</x-ui.bouton>
            </x-slot:actions>
            <p class="px-5 text-courant text-texte-2">« Impossible » : le calcul n’y placera jamais de cours. « À éviter » : il l’évitera autant que possible. Au placement à la main, un avertissement s’affiche.</p>
            @if ($indisponibilites->isEmpty())
                <x-ui.etat-vide titre="Aucune indisponibilité" texte="Saisissez celles des vacataires en priorité." />
            @else
                <ul class="flex flex-col px-5 pb-3">
                    @foreach ($indisponibilites as $ligne)
                        <li wire:key="i-{{ $ligne->id }}" class="flex items-center justify-between gap-4 border-t border-trait-doux py-3 first:border-t-0">
                            <span class="text-courant"><span class="font-semibold">{{ $ligne->personnel->nomComplet() }}</span> · {{ $ligne->libelle() }}
                                <x-ui.etiquette :ton="$ligne->niveau->value === 'impossible' ? 'erreur' : 'attention'">{{ $ligne->niveau->libelle() }}</x-ui.etiquette>
                                @if ($ligne->motif)<span class="text-sm text-texte-2">· {{ $ligne->motif }}</span>@endif</span>
                            <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="editerIndisponibilite({{ $ligne->id }})">Modifier</x-ui.bouton>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.panneau>
    @endif

    @if ($panneau === 'matiere' && ($matiereEnCours ?? null))
        <x-ui.panneau-lateral :titre="'Règles · '.$matiereEnCours->libelle">
            <form id="form-matiere" wire:submit="enregistrerMatiere" class="flex flex-col gap-5">
                @error('matiere')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                @if ($matiereEnCours->estEps())
                    <x-ui.alerte ton="info">
                        L’EPS se fait en une seule séance par semaine, de tout son volume (2 h ou plus), sur un terrain ou en plein air, jamais dans une salle de classe.
                        Le calcul la place aux heures fraîches (fin d’après-midi, puis tôt le matin), sauf si vous choisissez un autre moment ci-dessous.
                    </x-ui.alerte>
                @elseif (isset(\App\Domaine\EmploisDuTemps\Services\Preparation::PROPOSITIONS[$matiereEnCours->code]))
                    <x-ui.alerte ton="info">
                        Proposition, à appliquer ou non : pour {{ $matiereEnCours->libelle_court }}, beaucoup d’établissements font des séances de 2 h
                        dans une salle spécialisée. Ce n’est pas une règle officielle.
                        <x-ui.bouton variante="discret" class="ml-1 h-8 px-2.5" wire:click="appliquerProposition">Reprendre la proposition</x-ui.bouton>
                    </x-ui.alerte>
                @endif
                @unless ($matiereEnCours->estEps())
                <x-ui.selecteur libelle="Découpage" nom="regles.decoupage" wire:model.live="regles.decoupage">
                    <option value="">Séances d’1 h</option>
                    @foreach ($decoupages as $valeur => $libelle)<option value="{{ $valeur }}">{{ $libelle }}</option>@endforeach
                    <option value="precis">Découpage précis…</option>
                </x-ui.selecteur>
                @endunless
                @if (($regles['decoupage'] ?? '') === 'precis' && ! $matiereEnCours->estEps())
                    <x-ui.champ libelle="Découpage précis" nom="regles.precis" wire:model="regles.precis" maxlength="20" placeholder="Ex. : 2+2+1" aide="Des séances de 1 à 4 h séparées par « + »." />
                @endif
                @unless ($matiereEnCours->estEps())
                <x-ui.selecteur libelle="Heures au plus par jour" nom="regles.heures_max_jour" wire:model="regles.heures_max_jour" aide="Vide : 2 h.">
                    <option value="">Par défaut (2 h)</option>
                    @foreach ([1, 2, 3, 4] as $h)<option value="{{ $h }}">{{ $h }} h</option>@endforeach
                </x-ui.selecteur>
                @endunless
                <x-ui.selecteur libelle="Type de salle exigé" nom="regles.type_salle" wire:model="regles.type_salle" facultatif :aide="$matiereEnCours->estEps() ? 'L’EPS n’occupe jamais une salle de classe : un terrain d’EPS, ou sans salle (en plein air) si le campus n’a pas de terrain.' : null">
                    <option value="">Aucun</option>
                    @foreach ($typesSalle as $valeur => $libelle)<option value="{{ $valeur }}">{{ $libelle }}</option>@endforeach
                </x-ui.selecteur>
                <x-ui.selecteur libelle="Moment préféré" nom="regles.moment_prefere" wire:model="regles.moment_prefere" facultatif>
                    <option value="">{{ $matiereEnCours->estEps() ? 'Par défaut (aux heures fraîches)' : 'Indifférent' }}</option>
                    @foreach ($moments as $moment)<option value="{{ $moment->value }}">{{ $moment->libelle() }}</option>@endforeach
                </x-ui.selecteur>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Revenir</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-matiere" chargement="enregistrerMatiere">Appliquer à toute la matière</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @elseif ($panneau === 'salle')
        <x-ui.panneau-lateral titre="Régler la salle">
            <form id="form-salle" wire:submit="enregistrerSalle" class="flex flex-col gap-5">
                @error('salle')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.selecteur libelle="Type" nom="salle.type" wire:model="salle.type">
                    <option value="">Garder le type actuel</option>
                    @foreach ($typesSalle as $valeur => $libelle)<option value="{{ $valeur }}">{{ $libelle }}</option>@endforeach
                </x-ui.selecteur>
                <x-ui.champ libelle="Classes accueillies en même temps" nom="salle.classes_simultanees" type="number" min="1" max="10" wire:model="salle.classes_simultanees" aide="1 pour une salle ordinaire ; plus pour un terrain ou une grande salle." />
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Revenir</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-salle" chargement="enregistrerSalle">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @elseif ($panneau === 'indisponibilite')
        <x-ui.panneau-lateral :titre="$indisponibiliteId ? 'Modifier l’indisponibilité' : 'Ajouter une indisponibilité'">
            <form id="form-indisponibilite" wire:submit="enregistrerIndisponibilite" class="flex flex-col gap-5">
                @error('indisponibilite')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.selecteur libelle="Membre du personnel" nom="indisponibilite.personnel_id" wire:model="indisponibilite.personnel_id">
                    <option value="">Choisir…</option>
                    @foreach ($personnels as $personne)<option value="{{ $personne->id }}">{{ $personne->nomComplet() }}</option>@endforeach
                </x-ui.selecteur>
                <x-ui.selecteur libelle="Jour" nom="indisponibilite.jour" wire:model="indisponibilite.jour">
                    @foreach ($jours as $numero => $libelleJour)<option value="{{ $numero }}">{{ $libelleJour }}</option>@endforeach
                </x-ui.selecteur>
                <div class="grid grid-cols-2 gap-4">
                    <x-ui.champ libelle="De" nom="indisponibilite.heure_debut" type="time" wire:model="indisponibilite.heure_debut" />
                    <x-ui.champ libelle="À" nom="indisponibilite.heure_fin" type="time" wire:model="indisponibilite.heure_fin" />
                </div>
                <fieldset class="flex flex-col gap-2">
                    <legend class="mb-1.5 text-sm font-semibold">Niveau</legend>
                    @foreach ($niveaux as $niveau)
                        <label class="flex items-center gap-2 text-courant"><input type="radio" wire:model="indisponibilite.niveau" value="{{ $niveau->value }}" class="size-[18px] accent-encre-600"> {{ $niveau->libelle() }}</label>
                    @endforeach
                </fieldset>
                <x-ui.champ libelle="Motif" nom="indisponibilite.motif" wire:model="indisponibilite.motif" maxlength="200" facultatif placeholder="Ex. : Cours dans un autre établissement" />
                @if ($indisponibiliteId)
                    <div class="flex items-center justify-between gap-3 border-t border-trait pt-4">
                        <span class="text-sm text-texte-2">Le moment redevient disponible.</span>
                        <x-ui.confirmation titre="Supprimer cette indisponibilité ?" confirmer="Supprimer" action="supprimerIndisponibilite" variante="danger">
                            <x-slot:declencheur><x-ui.bouton variante="secondaire" class="h-9">Supprimer</x-ui.bouton></x-slot:declencheur>
                            Elle ne sera plus prise en compte par le calcul.
                        </x-ui.confirmation>
                    </div>
                @endif
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Revenir</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-indisponibilite" chargement="enregistrerIndisponibilite">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
