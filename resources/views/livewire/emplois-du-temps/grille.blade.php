<div class="flex flex-col gap-6">
    <x-ui.en-tete :titre="$lectureGlobale ? 'Emplois du temps' : 'Mon emploi du temps'"
        :sous-titre="$emploiCourant ? $emploiCourant->libelle.' · '.$emploiCourant->periode().($emploiCourant->alternance ? ' · semaines A et B' : '') : null">
        <x-slot:actions>
            @if ($emploiCourant && $cible && ! in_array($vue, ['creneaux', 'generation'], true))
                <x-ui.bouton variante="secondaire" :href="route('emplois-du-temps.pdf', ['emploi' => $emploiCourant->id, 'vue' => $vue, 'id' => $cible])" target="_blank">Imprimer</x-ui.bouton>
            @endif
            @if ($gestion && $versions->isEmpty())
                <x-ui.bouton wire:click="nouvelEmploi">Préparer l’emploi du temps</x-ui.bouton>
            @endif
        </x-slot:actions>
    </x-ui.en-tete>

    {{-- Critique de design du 19/12 : les onglets d'abord, l'écran vide dans l'onglet (il était au-dessus). --}}
    @if ($versions->isNotEmpty())
        <div class="flex flex-wrap items-center gap-3">
            @if ($versions->count() > 1)
                <label for="choix-version" class="sr-only">Version</label>
                <select id="choix-version" wire:model.live="emploiId" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                    @foreach ($versions as $version)
                        <option value="{{ $version->id }}">{{ $version->libelle }} ({{ $version->periode() }}){{ $version->estPublie() ? ' · '.mb_strtolower($version->etat()['libelle']) : ' · brouillon créé le '.$version->created_at?->format('d/m à H \h i') }}</option>
                    @endforeach
                </select>
            @endif
            @if ($emploiCourant)
                <x-ui.etiquette :ton="$emploiCourant->etat()['ton']">{{ $emploiCourant->etat()['libelle'] }}</x-ui.etiquette>
                @if ($gestion)
                    <x-ui.bouton variante="discret" class="h-9 px-2.5" wire:click="modifierEmploi">Dates et nom</x-ui.bouton>
                    <x-ui.bouton variante="discret" class="h-9 px-2.5" wire:click="nouvelEmploi(true)">Nouvelle version</x-ui.bouton>
                    @unless ($emploiCourant->estPublie())
                        <x-ui.confirmation titre="Supprimer ce brouillon ?" confirmer="Supprimer" action="supprimerEmploi" variante="danger">
                            <x-slot:declencheur><x-ui.bouton variante="discret" class="h-9 px-2.5">Supprimer</x-ui.bouton></x-slot:declencheur>
                            « {{ $emploiCourant->libelle }} » et ses cours placés seront supprimés.
                        </x-ui.confirmation>
                        <x-ui.confirmation titre="Publier cet emploi du temps ?" confirmer="Publier" :action="$dateEffet && ! $dateEffet->equalTo($emploiCourant->valide_du) ? 'publier(true)' : 'publier'">
                            <x-slot:declencheur><x-ui.bouton class="h-9">Publier</x-ui.bouton></x-slot:declencheur>
                            Les enseignants le verront, les parents aussi sur le portail, et l’appel par séance proposera ses cours à partir du {{ ($dateEffet ?? $emploiCourant->valide_du)->format('d/m/Y') }}.
                            @if ($dateEffet && ! $dateEffet->equalTo($emploiCourant->valide_du))
                                <span class="mt-2 block">La date prévue ({{ $emploiCourant->valide_du->format('d/m/Y') }}) est passée et un emploi du temps est déjà en vigueur : celui-ci s’appliquera à partir de demain, {{ $dateEffet->format('d/m/Y') }} ; l’actuel s’arrête ce soir. Les jours écoulés gardent leurs appels.</span>
                            @endif
                        </x-ui.confirmation>
                    @endunless
                @endif
            @endif
        </div>

        @if ($ecarts > 0)
            <x-ui.alerte ton="attention">
                {{ $ecarts }} cours ne suivent plus les affectations (nouvel enseignant titulaire).
                <x-ui.bouton variante="discret" class="ml-2 h-8 px-2.5" wire:click="suivreAffectations">Mettre à jour la grille</x-ui.bouton>
            </x-ui.alerte>
        @endif
    @endif

    @if ($lectureGlobale)
        <nav aria-label="Vues" class="-mx-4 flex gap-1 overflow-x-auto border-b border-trait px-4 [scrollbar-width:none] md:mx-0 md:flex-wrap md:px-0">
            @foreach (['classe' => 'Par classe', 'enseignant' => 'Par enseignant', 'salle' => 'Par salle'] + ($gestion ? ['creneaux' => 'Créneaux', 'generation' => 'Génération automatique'] : []) as $cle => $libelle)
                <button type="button" wire:click="$set('vue', '{{ $cle }}')" @if ($vue === $cle) aria-current="page" @endif
                    class="-mb-px shrink-0 border-b-2 px-3 py-2.5 whitespace-nowrap text-courant {{ $vue === $cle ? 'border-encre-600 font-semibold text-encre-700' : 'border-transparent font-medium text-texte-2 hover:text-texte' }}">{{ $libelle }}</button>
            @endforeach
        </nav>
    @endif

    @if ($vue === 'generation' && $gestion)
        <livewire:emplois-du-temps.calcul />
    @elseif ($vue === 'creneaux')
        <x-ui.panneau titre="Créneaux horaires">
            <x-slot:actions>
                @if ($creneaux->isEmpty())
                    <x-ui.bouton variante="secondaire" class="h-9" wire:click="creneauxHabituels">Créer les créneaux habituels</x-ui.bouton>
                @endif
                <x-ui.bouton variante="secondaire" icone="plus" class="h-9" wire:click="editerCreneau">Ajouter un créneau</x-ui.bouton>
            </x-slot:actions>
            @if ($creneaux->isEmpty())
                <x-ui.etat-vide titre="Aucun créneau" texte="Les créneaux sont les lignes de la grille, les mêmes chaque jour. « Créer les créneaux habituels » propose huit séances de 55 minutes, de 7 h 30 à 17 h 15." />
            @else
                <ul class="flex flex-col px-5 pb-3">
                    @foreach ($creneaux as $ligne)
                        <li wire:key="creneau-{{ $ligne->id }}" class="flex items-center justify-between gap-4 border-t border-trait-doux py-3 first:border-t-0">
                            <span class="text-courant"><span class="font-semibold">{{ $ligne->libelle }}</span> · {{ $ligne->horaire() }} <span class="text-sm text-texte-2">({{ $ligne->minutes() }} min)</span></span>
                            <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="editerCreneau({{ $ligne->id }})">Modifier</x-ui.bouton>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.panneau>
    @elseif ($emploiCourant)
        @if ($lectureGlobale)
            <div class="flex flex-wrap items-center gap-3">
                <label for="choix-cible" class="text-sm font-semibold">{{ ['classe' => 'Classe', 'enseignant' => 'Enseignant', 'salle' => 'Salle'][$vue] }}</label>
                <select id="choix-cible" wire:model.live="cible" class="h-10 min-w-56 rounded-champ border border-trait-fort bg-white px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                    @forelse ($choix as $id => $nom)
                        <option value="{{ $id }}">{{ $nom }}</option>
                    @empty
                        <option value="">{{ $vue === 'salle' ? 'Aucune salle enregistrée' : 'Aucun cours placé' }}</option>
                    @endforelse
                </select>
            </div>
        @endif

        @if ($sansSalles)
            <x-ui.alerte ton="attention">
                Aucun cours de « {{ $emploiCourant->libelle }} » n’a de salle : la grille de chaque salle est vide.
                @if ($versionAvecSalles)
                    La version « {{ $versionAvecSalles->libelle }} »{{ $versionAvecSalles->estPublie() ? '' : ' (brouillon)' }} en a.
                    <button type="button" wire:click="$set('emploiId', {{ $versionAvecSalles->id }})" class="font-semibold text-encre-700 underline">Afficher cette version</button>
                @endif
            </x-ui.alerte>
        @endif

        @if ($creneaux->isEmpty())
            <x-ui.alerte ton="info">Aucun créneau horaire : {{ $gestion ? 'créez-les dans l’onglet Créneaux.' : 'le censeur doit d’abord les définir.' }}</x-ui.alerte>
        @elseif (! $cible)
            <x-ui.alerte ton="info">{{ $lectureGlobale ? 'Choisissez ce que vous voulez afficher.' : 'Votre compte n’est relié à aucune fiche du personnel : demandez à l’administrateur de le faire.' }}</x-ui.alerte>
        @else
            <x-ui.panneau>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[720px] border-collapse text-sm">
                        <thead>
                            <tr>
                                <th class="w-28 border-b border-trait px-2 py-2 text-left font-semibold text-texte-2">Horaire</th>
                                @foreach ($jours as $libelleJour)
                                    <th class="border-b border-l border-trait px-2 py-2 text-left font-semibold">{{ $libelleJour }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($creneaux as $ligne)
                                <tr wire:key="ligne-{{ $ligne->id }}">
                                    <td class="border-b border-trait px-2 py-2 align-top tabular-nums text-texte-2">{{ $ligne->debut() }}<span class="block">{{ $ligne->fin() }}</span></td>
                                    @foreach ($jours as $numero => $libelleJour)
                                        {{-- Un cours de deux heures (ou plus) : une seule case, sur toute sa hauteur. --}}
                                        @continue(isset($fusions['masquees'][$numero][$ligne->id]))
                                        @php($finBloc = $fusions['fin'][$numero][$ligne->id] ?? null)
                                        <td rowspan="{{ $fusions['hauteur'][$numero][$ligne->id] ?? 1 }}" class="h-16 border-b border-l border-trait p-1 align-top">
                                            <div class="flex h-full flex-col gap-1">
                                                @foreach ($cases[$numero][$ligne->id] ?? [] as $c)
                                                    @php($texte = $vue === 'classe' ? $c->personnel->nomComplet() : $c->classe->nom)
                                                    @if ($modifiable)
                                                        <button type="button" wire:click="case({{ $numero }}, {{ $ligne->id }}, {{ $c->id }})" wire:key="cours-{{ $c->id }}"
                                                            class="grow rounded-champ bg-encre-50 px-2 py-1 text-left hover:bg-encre-100">
                                                            <span class="block font-semibold text-encre-700">{{ $c->matiere->libelle_court }}@if ($c->semaine) <span class="font-normal">· sem. {{ $c->semaine }}</span>@endif @if ($c->epingle)<span class="font-normal text-texte-2">· épinglé</span>@endif</span>
                                                            <span class="block truncate text-texte-2">{{ $texte }}@if ($c->salle && $vue !== 'salle') · {{ $c->salle->nom }}@endif</span>
                                                            @if ($finBloc)<span class="block tabular-nums text-texte-2">{{ $ligne->debut() }} – {{ $finBloc }}</span>@endif
                                                        </button>
                                                    @else
                                                        <div wire:key="cours-{{ $c->id }}" class="grow rounded-champ bg-encre-50 px-2 py-1">
                                                            <span class="block font-semibold text-encre-700">{{ $c->matiere->libelle_court }}@if ($c->semaine) <span class="font-normal">· sem. {{ $c->semaine }}</span>@endif</span>
                                                            <span class="block truncate text-texte-2">{{ $texte }}@if ($c->salle && $vue !== 'salle') · {{ $c->salle->nom }}@endif</span>
                                                            @if ($finBloc)<span class="block tabular-nums text-texte-2">{{ $ligne->debut() }} – {{ $finBloc }}</span>@endif
                                                        </div>
                                                    @endif
                                                @endforeach
                                                {{-- Le cours occupe toute sa case ; « + » seulement sur une case libre, ou pour une autre option ou l'autre semaine. --}}
                                                @if ($modifiable && $vue === 'classe' && empty($cases[$numero][$ligne->id]))
                                                    <button type="button" wire:click="case({{ $numero }}, {{ $ligne->id }})" aria-label="Placer un cours le {{ mb_strtolower($libelleJour) }} à {{ $ligne->debut() }}"
                                                        class="min-h-12 grow rounded-champ border border-dashed border-trait-fort px-2 py-1 text-texte-3 hover:border-encre-600 hover:text-encre-700">+</button>
                                                @elseif ($modifiable && $vue === 'classe' && isset($secondCours[$numero][$ligne->id]))
                                                    <button type="button" wire:click="case({{ $numero }}, {{ $ligne->id }})"
                                                        class="rounded-champ px-2 py-0.5 text-left text-sm text-encre-700 hover:bg-encre-50 hover:underline">{{ $secondCours[$numero][$ligne->id] }}</button>
                                                @endif
                                            </div>
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-ui.panneau>

            @if ($bilan !== [])
                <x-ui.panneau titre="Heures placées par matière">
                    <div class="overflow-x-auto">
                        <table class="tableau">
                            <thead><tr><th>Matière</th><th>Enseignant</th><th class="text-right">Placées / semaine</th><th class="text-right">Prévues</th></tr></thead>
                            <tbody>
                                @foreach ($bilan as $ligne)
                                    <tr>
                                        <td>{{ $ligne['matiere'] }}</td>
                                        <td class="text-sm">{{ $ligne['enseignant'] }}</td>
                                        <td class="text-right tabular-nums {{ $ligne['prevues'] !== null && $ligne['placees'] < $ligne['prevues'] ? 'font-semibold text-attention' : '' }}">{{ rtrim(rtrim(number_format($ligne['placees'], 1, ',', ''), '0'), ',') }} h</td>
                                        <td class="text-right tabular-nums text-texte-2">{{ $ligne['prevues'] !== null ? rtrim(rtrim(number_format($ligne['prevues'], 1, ',', ''), '0'), ',').' h' : '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-ui.panneau>
            @endif
        @endif
    @elseif ($versions->isEmpty())
        <x-ui.panneau>
            <x-ui.etat-vide :titre="$gestion ? 'Aucun emploi du temps cette année' : 'Aucun emploi du temps publié'"
                :texte="$gestion ? 'Vérifiez d’abord les créneaux horaires (onglet Créneaux), puis préparez l’emploi du temps : les cours se placent à partir des affectations.' : 'Il apparaîtra ici dès que le censeur l’aura publié.'" />
        </x-ui.panneau>
    @endif

    @if ($panneau === 'emploi')
        <x-ui.panneau-lateral :titre="isset($emploi['id']) ? 'Modifier l’emploi du temps' : ($nouvelleVersion ? 'Nouvelle version' : 'Préparer l’emploi du temps')">
            <form id="form-emploi" wire:submit="enregistrerEmploi" class="flex flex-col gap-5">
                @error('emploi')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                @if (isset($emploi['id']) && $emploiCourant?->estPublie())
                    <x-ui.alerte ton="info">Cet emploi du temps est publié : seuls son nom et sa date de fin peuvent changer. La fin ne peut pas être avant aujourd’hui.</x-ui.alerte>
                @endif
                @if ($nouvelleVersion)
                    <x-ui.alerte ton="info">Les cours de « {{ $emploiCourant?->libelle }} » sont recopiés. Une fois la nouvelle version publiée, terminez l’ancienne la veille de sa date d’entrée en vigueur.</x-ui.alerte>
                @endif
                <x-ui.champ libelle="Nom" nom="emploi.libelle" wire:model="emploi.libelle" maxlength="80" />
                <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                    <x-ui.champ libelle="En vigueur à partir du" nom="emploi.valide_du" type="date" wire:model="emploi.valide_du" :disabled="isset($emploi['id']) && $emploiCourant?->estPublie()" />
                    <x-ui.champ libelle="Jusqu’au" nom="emploi.valide_au" type="date" wire:model="emploi.valide_au" facultatif aide="Vide : jusqu’à la fin de l’année." />
                </div>
                <label class="flex items-center gap-2.5 text-courant"><input type="checkbox" wire:model.live="emploi.alternance" @disabled(isset($emploi['id']) && $emploiCourant?->estPublie()) class="size-[18px] accent-encre-600"> Semaines A et B (certains cours une semaine sur deux)</label>
                @if ($emploi['alternance'] ?? false)
                    <x-ui.champ libelle="Une semaine A commence le" nom="emploi.lundi_semaine_a" type="date" wire:model="emploi.lundi_semaine_a" facultatif aide="Vide : la semaine d’entrée en vigueur est une semaine A." />
                @endif
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Revenir</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-emploi" chargement="enregistrerEmploi">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @elseif ($panneau === 'cours' && $classeEnCours)
        <x-ui.panneau-lateral :titre="($coursId ? 'Modifier le cours' : 'Placer un cours').' · '.$classeEnCours->nom">
            <form id="form-cours" wire:submit="placer" class="flex flex-col gap-5">
                @error('cours')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <div class="flex flex-col gap-1.5">
                    <label for="champ-cours-matiere" class="text-sm font-semibold">Matière</label>
                    <select id="champ-cours-matiere" wire:model.live="cours.matiere_id" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                        <option value="">Choisir…</option>
                        @foreach ($placables as $affectation)
                            <option value="{{ $affectation->matiere_id }}">{{ $affectation->matiere->libelle }} — {{ $affectation->personnel->nomComplet() }}</option>
                        @endforeach
                    </select>
                    @if ($placables->isEmpty())<p class="text-sm text-attention">Aucune affectation pour cette classe : affectez d’abord les enseignants (Classes › Affectations).</p>@endif
                </div>
                <fieldset class="flex flex-col gap-3">
                    <legend class="sr-only">Quand</legend>
                    <div class="grid grid-cols-3 gap-4 max-sm:grid-cols-1">
                        <div class="flex flex-col gap-1.5">
                            <label for="champ-cours-jour" class="text-sm font-semibold">Jour</label>
                            <select id="champ-cours-jour" wire:model.live="cours.jour" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                                @foreach ($jours as $numero => $libelleJour)<option value="{{ $numero }}">{{ $libelleJour }}</option>@endforeach
                            </select>
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <label for="champ-cours-creneau" class="text-sm font-semibold">Début du cours</label>
                            <select id="champ-cours-creneau" wire:model.live="cours.creneau_id" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant tabular-nums focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                                @foreach ($creneaux as $ligne)<option value="{{ $ligne->id }}">{{ $ligne->debut() }}</option>@endforeach
                            </select>
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <label for="champ-cours-fin" class="text-sm font-semibold">Fin du cours</label>
                            <select id="champ-cours-fin" wire:model.live="cours.creneau_fin_id" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant tabular-nums focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                                @foreach ($fins as $ligne)<option value="{{ $ligne->id }}">{{ $ligne->fin() }}</option>@endforeach
                            </select>
                        </div>
                    </div>
                    @if ($duree)<p class="text-sm text-texte-2">Durée : {{ $duree }}.</p>@endif
                </fieldset>
                <div class="flex flex-col gap-1.5">
                    <label for="champ-cours-salle" class="text-sm font-semibold">{{ $coursEps ? 'Terrain' : 'Salle' }} <span class="font-normal text-texte-2">(facultatif)</span></label>
                    <select id="champ-cours-salle" wire:model.live="cours.salle_id" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                        <option value="">{{ $coursEps ? 'Sans salle (en plein air)' : 'Sans salle' }}</option>
                        @foreach ($salles as $salle)<option value="{{ $salle->id }}">{{ $salle->nom }}</option>@endforeach
                    </select>
                    @if ($coursEps)<p class="text-sm text-texte-2">L’EPS se fait sur un terrain, jamais dans une salle de classe.@if ($salles->isEmpty()) Aucun terrain n’est déclaré : donnez le type « Terrain d’EPS » à vos terrains dans Génération automatique › Préparation › Salles.@endif</p>@endif
                </div>
                @if ($emploiCourant?->alternance)
                    <fieldset class="flex flex-col gap-2">
                        <legend class="mb-1.5 text-sm font-semibold">Semaines</legend>
                        <label class="flex items-center gap-2 text-courant"><input type="radio" wire:model.live="cours.semaine" value="" class="size-[18px] accent-encre-600"> Chaque semaine</label>
                        <label class="flex items-center gap-2 text-courant"><input type="radio" wire:model.live="cours.semaine" value="A" class="size-[18px] accent-encre-600"> Semaine A seulement</label>
                        <label class="flex items-center gap-2 text-courant"><input type="radio" wire:model.live="cours.semaine" value="B" class="size-[18px] accent-encre-600"> Semaine B seulement</label>
                    </fieldset>
                @endif
                @if ($conflits !== [])
                    <x-ui.alerte ton="erreur">
                        <span class="font-semibold">Conflit : ce cours ne peut pas être placé ici.</span>
                        <ul class="mt-1 list-disc pl-5">@foreach ($conflits as $conflit)<li>{{ $conflit }}</li>@endforeach</ul>
                    </x-ui.alerte>
                @endif
                @if ($avertissements !== [])
                    <x-ui.alerte ton="attention">
                        <span class="font-semibold">À vérifier (le cours peut tout de même être placé) :</span>
                        <ul class="mt-1 list-disc pl-5">@foreach ($avertissements as $avertissement)<li>{{ $avertissement }}</li>@endforeach</ul>
                    </x-ui.alerte>
                @endif
                @if ($coursId && $coursEnCours)
                    <div class="flex items-center justify-between gap-3 border-t border-trait pt-4">
                        <span class="text-sm text-texte-2">{{ $coursEnCours->epingle ? 'Épinglé : le calcul automatique ne le déplacera pas.' : 'Le calcul automatique pourra le déplacer.' }}</span>
                        <x-ui.bouton variante="secondaire" class="h-9" wire:click="epinglerCours">{{ $coursEnCours->epingle ? 'Libérer' : 'Épingler' }}</x-ui.bouton>
                    </div>
                @endif
                @if ($coursId)
                    <div class="flex items-center justify-between gap-3 border-t border-trait pt-4">
                        <span class="text-sm text-texte-2">Le cours disparaît de la grille.</span>
                        <x-ui.confirmation titre="Retirer ce cours de la grille ?" confirmer="Retirer" action="retirerCours" variante="danger">
                            <x-slot:declencheur><x-ui.bouton variante="secondaire" class="h-9">Retirer</x-ui.bouton></x-slot:declencheur>
                            Tout le cours est retiré, du début à la fin. Les appels déjà faits sur ce cours sont conservés.
                        </x-ui.confirmation>
                    </div>
                @endif
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Revenir</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-cours" chargement="placer">{{ $coursId ? 'Enregistrer' : 'Placer le cours' }}</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @elseif ($panneau === 'creneau')
        <x-ui.panneau-lateral :titre="$creneauId ? 'Modifier le créneau' : 'Ajouter un créneau'">
            <form id="form-creneau" wire:submit="enregistrerCreneau" class="flex flex-col gap-5">
                @error('creneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.champ libelle="Nom" nom="creneau.libelle" wire:model="creneau.libelle" maxlength="20" facultatif placeholder="Ex. : M1" />
                <div class="grid grid-cols-2 gap-4">
                    <x-ui.champ libelle="Début" nom="creneau.heure_debut" type="time" wire:model="creneau.heure_debut" />
                    <x-ui.champ libelle="Fin" nom="creneau.heure_fin" type="time" wire:model="creneau.heure_fin" />
                </div>
                @if ($creneauId)
                    <div class="flex items-center justify-between gap-3 border-t border-trait pt-4">
                        <span class="text-sm text-texte-2">Seulement si aucun cours n’y est placé.</span>
                        <x-ui.confirmation titre="Supprimer ce créneau ?" confirmer="Supprimer" action="supprimerCreneau" variante="danger">
                            <x-slot:declencheur><x-ui.bouton variante="secondaire" class="h-9">Supprimer</x-ui.bouton></x-slot:declencheur>
                            La ligne disparaît de toutes les grilles.
                        </x-ui.confirmation>
                    </div>
                @endif
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Revenir</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-creneau" chargement="enregistrerCreneau">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
