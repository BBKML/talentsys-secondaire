<div class="flex flex-col gap-5" @if ($generation?->estEnCours()) wire:poll.5s="verifierAvancement" @endif>
    <nav aria-label="Étapes de la génération" class="flex flex-wrap gap-2">
        @foreach ($etapes as $cle => $libelle)
            <button type="button" wire:click="$set('etape', '{{ $cle }}')" @if ($etape === $cle) aria-current="step" @endif
                class="h-9 rounded-full border px-3.5 text-courant {{ $etape === $cle ? 'border-encre-600 bg-encre-600 font-semibold text-white' : 'border-trait bg-white font-medium text-texte-2 hover:text-texte' }}">{{ $libelle }}</button>
        @endforeach
    </nav>

    {{-- 22/12/2026 : l'écran ouvert fait avancer le calcul lui-même, à toutes les étapes, sans attendre la tâche planifiée. --}}
    @if ($generation?->estEnCours())
        <livewire:emplois-du-temps.calculateur :generation-id="$generation->id" :key="'calculateur-'.$generation->id" />
    @endif

    @if ($generation?->estEnCours() && $etape !== 'generation')
        <x-ui.alerte ton="info">Un calcul est en cours ({{ \App\Domaine\Socle\Support\Nombre::pourcentage($generation->progression) }}). Suivez-le à l’étape « Génération ».</x-ui.alerte>
    @endif

    @if ($etape === 'preparation')
        <livewire:emplois-du-temps.preparation />
    @elseif (! $annee)
        <x-ui.alerte ton="attention">Aucune année active : activez l’année avant de générer l’emploi du temps.</x-ui.alerte>
    @elseif ($etape === 'generation')
        @if ($generation?->estEnCours())
            <x-ui.panneau titre="Calcul en cours">
                <div class="flex flex-col gap-3 px-5 pb-5">
                    @if ($generation->tranche === 0)
                        <div class="h-3 w-full overflow-hidden rounded-full bg-encre-50" role="progressbar" aria-valuetext="Démarrage du calcul">
                            <div class="h-full w-2/5 animate-defilement rounded-full bg-encre-600 motion-reduce:animate-none"></div>
                        </div>
                        <p class="text-courant"><span class="font-semibold">Démarrage du calcul…</span> La première étape s’affiche dans une quinzaine de secondes.</p>
                    @else
                        <x-ui.jauge :valeur="$generation->progression" :minimum="4" fond="encre" hauteur="h-3" libelle="Avancement du calcul" />
                        <p class="text-courant">
                            <span class="font-semibold">{{ \App\Domaine\Socle\Support\Nombre::pourcentage($generation->progression) }}</span> · {{ $generation->tranche }} tranche(s) de calcul · {{ $generation->secondes_calcul }} s de calcul
                            @if ($estimation) · fin estimée vers {{ $estimation }} @endif
                        </p>
                    @endif
                    @if ($serveurCalcule)
                        <p class="text-sm text-texte-2">Vous pouvez quitter cet écran : le serveur continue le calcul.</p>
                    @else
                        <p class="text-sm text-texte-2">Le calcul avance tant que cet écran est ouvert, même dans un onglet que vous ne regardez pas. Si vous le fermez, il s’interrompt sans rien perdre et reprend à votre retour.</p>
                    @endif
                    @if ($attente = $generation->minutesSansAvancee())
                        <x-ui.alerte ton="attention">Aucune avancée depuis {{ $attente }} minutes. Si vous venez de revenir sur cet écran, le calcul reprend dans quelques secondes ; sinon, rechargez la page, et si rien ne change, prévenez le responsable technique.</x-ui.alerte>
                    @endif
                    <div>
                        @if ($generation->arret_demande)
                            <x-ui.etiquette ton="attention">Arrêt demandé : le calcul s’arrête dans quelques secondes et garde le meilleur résultat</x-ui.etiquette>
                        @else
                            <x-ui.bouton wire:click="arreter">Arrêter et garder le meilleur résultat</x-ui.bouton>
                        @endif
                    </div>
                </div>
            </x-ui.panneau>
        @else
            <x-ui.panneau titre="Nouvelle génération">
                <div class="grid gap-4 px-5 pb-5 sm:grid-cols-2">
                    <x-ui.selecteur libelle="Type" nom="reglages.type" wire:model.live="reglages.type">
                        <option value="globale">Globale : tout l’emploi du temps</option>
                        <option value="exceptionnelle">Modification exceptionnelle : quelques classes</option>
                    </x-ui.selecteur>
                    <x-ui.champ libelle="Date d’effet" nom="reglages.valide_du" type="date" wire:model.live="reglages.valide_du" facultatif
                        aide="Vide : le premier jour de l’année si rien n’est publié, sinon demain." />
                    @if ($reglages['type'] === 'exceptionnelle')
                        <x-ui.selecteur libelle="Motif" nom="reglages.motif" wire:model.live="reglages.motif">
                            <option value="">Choisissez…</option>
                            @foreach ($motifs as $valeur => $libelle)
                                <option value="{{ $valeur }}">{{ $libelle }}</option>
                            @endforeach
                        </x-ui.selecteur>
                        <x-ui.champ libelle="Précision du motif" nom="reglages.motif_detail" wire:model="reglages.motif_detail" :facultatif="$reglages['motif'] !== 'autre'" />
                        <fieldset class="flex flex-col gap-2 sm:col-span-2" data-cases>
                            <legend class="text-sm font-semibold">Classes à recalculer (les autres sont protégées)</legend>
                            @if ($suggestions !== [])
                                <p class="text-sm text-texte-2">Classes touchées depuis la version en vigueur, à cocher vous-même si besoin :
                                    @foreach ($suggestions as $classeId => $raisons)
                                        <span class="font-semibold">{{ $nomsClasses[$classeId] ?? '' }}</span> ({{ implode(', ', $raisons) }})@if (! $loop->last) ; @endif
                                    @endforeach
                                </p>
                            @endif
                            <x-ui.tout-cocher :nombre="count($classes)" class="-ml-1.5 self-start" />
                            <div class="flex flex-wrap gap-x-5 gap-y-2">
                                @foreach ($classes as $classe)
                                    <label class="flex items-center gap-2 text-courant"><input type="checkbox" value="{{ $classe->id }}" wire:model="classesCochees" class="size-[18px] accent-encre-600"> {{ $classe->nom }}</label>
                                @endforeach
                            </div>
                        </fieldset>
                    @else
                        <label class="flex items-center gap-2 text-courant sm:col-span-2"><input type="checkbox" wire:model="reglages.ecarter_bloquees" class="size-[18px] accent-encre-600"> Écarter du calcul les classes bloquées par la préparation (elles seront signalées)</label>
                    @endif
                    <label class="flex items-center gap-2 text-courant sm:col-span-2"><input type="checkbox" wire:model="reglages.garder_epingles" class="size-[18px] accent-encre-600"> Garder les cours épinglés à leur place</label>
                    <x-ui.champ libelle="Durée de calcul au plus (minutes)" nom="reglages.duree_minutes" type="number" min="1" max="30" wire:model="reglages.duree_minutes" />
                </div>
                <details class="border-t border-trait-doux px-5 py-4">
                    <summary class="cursor-pointer text-courant font-semibold">Importance des règles de confort</summary>
                    <div class="mt-3 grid gap-3 sm:grid-cols-2">
                        @foreach ($regles as $code => $libelle)
                            <x-ui.selecteur :libelle="$code.' · '.$libelle" :nom="'reglages.poids.'.$code" wire:model="reglages.poids.{{ $code }}">
                                @foreach ($importances as $valeur => $texte)
                                    <option value="{{ $valeur }}">{{ $texte }}</option>
                                @endforeach
                            </x-ui.selecteur>
                        @endforeach
                    </div>
                </details>
                <div class="flex justify-end border-t border-trait-doux px-5 py-4">
                    <x-ui.bouton wire:click="lancer" wire:loading.attr="disabled">Lancer le calcul</x-ui.bouton>
                </div>
            </x-ui.panneau>
            @if ($generation && $generation->statut === 'echouee')
                <x-ui.alerte ton="erreur">Dernière génération échouée : {{ $generation->erreur }} Rien n’a changé.</x-ui.alerte>
            @endif
        @endif
    @elseif ($etape === 'verification')
        @if (! $generation || ! $generation->rapport)
            <x-ui.etat-vide titre="Aucun résultat à vérifier" texte="Lancez une génération : son rapport s’affichera ici." />
        @else
            @php
                $rapport = $generation->rapport;
            @endphp
            <x-ui.panneau titre="Rapport · {{ $generation->libelleStatut() }}">
                <div class="flex flex-col gap-3 px-5 pb-5 text-courant">
                    @if ($generation->statut === 'echouee')
                        <x-ui.alerte ton="erreur">{{ $generation->erreur }}</x-ui.alerte>
                    @endif
                    <p>
                        <span class="font-semibold">{{ $rapport['placees'] ?? 0 }}</span> séance(s) placée(s) par le calcul,
                        {{ $rapport['fixes'] ?? 0 }} reprise(s) telles quelles,
                        <span class="font-semibold">{{ count($rapport['non_placees'] ?? []) }}</span> non placée(s).
                        @isset($rapport['identiques']) Les {{ $rapport['identiques'] }} autres classes sont identiques à la version en vigueur. @endisset
                    </p>
                    @if (($rapport['ecartees'] ?? []) !== [])
                        <x-ui.alerte ton="attention">Classes écartées du calcul : {{ collect($rapport['ecartees'])->map(fn ($id) => $nomsClasses[$id] ?? '?')->implode(', ') }}.</x-ui.alerte>
                    @endif
                    @if (($rapport['options_sans_salle'] ?? 0) > 0)
                        <x-ui.alerte ton="attention">{{ $rapport['options_sans_salle'] }} séance(s) d’option en parallèle sans seconde salle libre : attribuez une salle dans la grille.</x-ui.alerte>
                    @endif
                    @isset($rapport['indicateurs'])
                        <ul class="grid gap-1 sm:grid-cols-2">
                            <li>Trous des classes : {{ $rapport['indicateurs']['trous_classes'] }}</li>
                            <li>Trous des enseignants : {{ $rapport['indicateurs']['trous_enseignants'] }}</li>
                            <li>Matière vue deux fois le même jour : {{ $rapport['indicateurs']['matiere_deux_fois'] }}</li>
                            <li>Heures au-delà de la journée préférée : {{ $rapport['indicateurs']['journees_longues'] }}</li>
                            <li>Créneaux « à éviter » utilisés : {{ $rapport['indicateurs']['a_eviter'] }}</li>
                            <li>Moments préférés non tenus : {{ $rapport['indicateurs']['preferences_non_tenues'] }}</li>
                            @isset($rapport['indicateurs']['heures_fraiches_non_tenues'])<li>EPS hors des heures fraîches : {{ $rapport['indicateurs']['heures_fraiches_non_tenues'] }}</li>@endisset
                            @if ($generation->type === 'exceptionnelle')<li>Séances déplacées : {{ $rapport['indicateurs']['deplaces'] }}</li>@endif
                        </ul>
                    @endisset
                    <p class="text-sm text-texte-2">{{ $rapport['secondes'] ?? 0 }} s de calcul en {{ $rapport['tranches'] ?? 0 }} tranche(s)@if ($rapport['arretee'] ?? false), arrêté à la demande @endif.</p>
                </div>
            </x-ui.panneau>
            @if (($rapport['eps_hors_heures'] ?? []) !== [])
                <x-ui.panneau titre="EPS hors des heures fraîches">
                    <p class="px-5 pb-2 text-courant text-texte-2">Ces séances d’EPS ne sont ni en fin d’après-midi ni tôt le matin. Vous pouvez les déplacer dans la grille, si un bon moment se libère.</p>
                    <ul class="flex flex-col px-5 pb-4">
                        @foreach ($rapport['eps_hors_heures'] as $seance)
                            <li class="flex flex-col gap-1 border-t border-trait-doux py-3 text-courant first:border-t-0">
                                <span><span class="font-semibold">{{ $seance['seance'] }}</span> : {{ $seance['quand'] }}.</span>
                                @if ($seance['raisons'] !== [])<span class="text-texte-2">Aux bons moments : {{ implode(' ; ', $seance['raisons']) }}.</span>@endif
                            </li>
                        @endforeach
                    </ul>
                </x-ui.panneau>
            @endif
            @if (($rapport['non_placees'] ?? []) !== [])
                <x-ui.panneau titre="Séances non placées">
                    <ul class="flex flex-col px-5 pb-4">
                        @foreach ($rapport['non_placees'] as $seance)
                            <li class="flex flex-col gap-1 border-t border-trait-doux py-3 text-courant first:border-t-0">
                                <span class="font-semibold">{{ $seance['seance'] }}</span>
                                @if ($seance['raisons'] !== [])<span>Raisons : {{ implode(' ; ', $seance['raisons']) }}.</span>@endif
                                @if ($seance['bloquants'] !== [])<span>Ce qui bloque : {{ implode(' ; ', $seance['bloquants']) }}.</span>@endif
                                <span class="text-texte-2">Pistes : {{ implode(' ', $seance['pistes']) }}</span>
                            </li>
                        @endforeach
                    </ul>
                </x-ui.panneau>
            @endif
            @if ($generation->statut === 'terminee' && $generation->emploi_produit_id)
                <x-ui.panneau titre="Et maintenant ?">
                    <p class="px-5 pb-3 text-courant text-texte-2">
                        Le brouillon n’est visible que par l’administration tant qu’il n’est pas publié. Regardez-le
                        <a class="font-semibold text-encre-700 hover:underline" href="{{ route('emplois-du-temps', ['edt' => $generation->emploi_produit_id]) }}" wire:navigate>par classe</a>,
                        <a class="font-semibold text-encre-700 hover:underline" href="{{ route('emplois-du-temps', ['edt' => $generation->emploi_produit_id, 'vue' => 'enseignant']) }}" wire:navigate>par enseignant</a>
                        ou <a class="font-semibold text-encre-700 hover:underline" href="{{ route('emplois-du-temps', ['edt' => $generation->emploi_produit_id, 'vue' => 'salle']) }}" wire:navigate>par salle</a>,
                        corrigez si besoin, puis revenez ici pour le publier.
                    </p>
                    <div class="flex flex-wrap items-center gap-3 px-5 pb-5">
                        <x-ui.bouton :href="route('emplois-du-temps', ['edt' => $generation->emploi_produit_id])">Voir et corriger le brouillon</x-ui.bouton>
                        <x-ui.bouton variante="secondaire" wire:click="recalculer">Recalculer en gardant les corrections</x-ui.bouton>
                        <x-ui.bouton variante="secondaire" wire:click="autreProposition">Autre proposition</x-ui.bouton>
                        <x-ui.bouton variante="discret" wire:click="$set('etape', 'publication')">Publier…</x-ui.bouton>
                        <x-ui.confirmation titre="Abandonner cette génération ?" confirmer="Abandonner" action="abandonner" variante="danger">
                            <x-slot:declencheur><x-ui.bouton variante="discret">Abandonner</x-ui.bouton></x-slot:declencheur>
                            Le brouillon produit est supprimé. La génération reste inscrite au journal.
                        </x-ui.confirmation>
                    </div>
                </x-ui.panneau>
            @endif
        @endif
    @elseif ($etape === 'publication')
        <x-ui.panneau titre="Publier un brouillon">
            <div class="flex flex-col gap-4 px-5 pb-5">
                <x-ui.selecteur libelle="Brouillon" nom="brouillonId" wire:model.live="brouillonId">
                    <option value="">Choisissez…</option>
                    @foreach ($brouillons as $version)
                        <option value="{{ $version->id }}">{{ $version->libelle }} ({{ $version->periode() }})</option>
                    @endforeach
                </x-ui.selecteur>
                @if ($brouillon && $apercu)
                    @if ($apercu['modifie_par'])
                        <x-ui.alerte ton="attention">Brouillon modifié par {{ $apercu['modifie_par'] }} : vérifiez la grille avant de publier.</x-ui.alerte>
                    @endif
                    @if ($apercu['refus'] !== [])
                        <x-ui.alerte ton="erreur">
                            Publication impossible en l’état :
                            <ul class="mt-1 list-disc pl-5">@foreach (array_slice($apercu['refus'], 0, 10) as $refus)<li>{{ $refus }}</li>@endforeach</ul>
                        </x-ui.alerte>
                    @else
                        @if ($apercu['confirmer'] !== [])
                            <x-ui.alerte ton="attention">
                                À confirmer avant de publier (le motif est inscrit au journal) :
                                <ul class="mt-1 list-disc pl-5">@foreach (array_slice($apercu['confirmer'], 0, 15) as $point)<li>{{ $point }}</li>@endforeach</ul>
                                @if (count($apercu['confirmer']) > 15)<p>… et {{ count($apercu['confirmer']) - 15 }} autres.</p>@endif
                            </x-ui.alerte>
                            <x-ui.champ libelle="Motif de la publication malgré ces points" nom="motifPublication" wire:model="motifPublication" />
                        @endif
                        @if ($dateEffet && ! $dateEffet->equalTo($brouillon->valide_du))
                            <x-ui.alerte ton="info">La date prévue ({{ $brouillon->valide_du->format('d/m/Y') }}) est passée et un emploi du temps est déjà en vigueur : celui-ci s’appliquera à partir de demain, {{ $dateEffet->format('d/m/Y') }}. Les jours écoulés gardent leurs appels et leur cahier de textes.</x-ui.alerte>
                        @endif
                        <p class="text-courant text-texte-2">« {{ $brouillon->libelle }} » sera publié à partir du {{ ($dateEffet ?? $brouillon->valide_du)->format('d/m/Y') }} ; la version en vigueur s’arrêtera la veille. Les enseignants concernés seront prévenus.</p>
                        <div>
                            <x-ui.confirmation titre="Publier cet emploi du temps ?" confirmer="Publier" :action="$dateEffet && ! $dateEffet->equalTo($brouillon->valide_du) ? 'publier(true)' : 'publier'">
                                <x-slot:declencheur><x-ui.bouton>Publier à partir du {{ ($dateEffet ?? $brouillon->valide_du)->format('d/m/Y') }}</x-ui.bouton></x-slot:declencheur>
                                Une version publiée ne se modifie plus : toute correction passera par une nouvelle version.
                            </x-ui.confirmation>
                        </div>
                    @endif
                @endif
            </div>
        </x-ui.panneau>
    @else
        <x-ui.panneau titre="Générations">
            @if ($historique->isEmpty())
                <x-ui.etat-vide titre="Aucune génération" texte="Les générations lancées sur ce campus apparaîtront ici." />
            @else
                <ul class="flex flex-col px-5 pb-4">
                    @foreach ($historique as $ligne)
                        <li class="flex flex-wrap items-center gap-3 border-t border-trait-doux py-3 text-courant first:border-t-0">
                            <span class="font-semibold">{{ $ligne->created_at->format('d/m/Y H:i') }}</span>
                            <span>{{ $ligne->type === 'globale' ? 'Globale' : 'Modification ('.mb_strtolower($motifs[$ligne->motif] ?? '').')' }}</span>
                            <span class="text-texte-2">par {{ $ligne->auteur->nom ?? '?' }}, effet le {{ $ligne->valide_du->format('d/m/Y') }}</span>
                            <x-ui.etiquette :ton="match ($ligne->statut) { 'publiee' => 'succes', 'echouee' => 'erreur', 'terminee', 'en_cours' => 'info', default => 'neutre' }">{{ $ligne->libelleStatut() }}</x-ui.etiquette>
                            <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="voirRapport({{ $ligne->id }})">Rapport</x-ui.bouton>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.panneau>
        @if ($publications->isNotEmpty())
            <x-ui.panneau titre="Publications">
                <ul class="flex flex-col px-5 pb-4">
                    @foreach ($publications as $entree)
                        @php
                            $apres = json_decode($entree->apres ?? '[]', true) ?: [];
                        @endphp
                        <li class="border-t border-trait-doux py-2 text-courant first:border-t-0">
                            {{ \Carbon\CarbonImmutable::parse($entree->cree_le)->format('d/m/Y H:i') }} ·
                            @if ($entree->action === 'edt_publication') Publication (empreinte {{ mb_substr($apres['empreinte'] ?? '', 0, 12) }}…)
                            @elseif ($entree->action === 'edt_cloture') Version arrêtée au {{ isset($apres['valide_au']) ? \Carbon\CarbonImmutable::parse($apres['valide_au'])->format('d/m/Y') : '' }}
                            @else Confirmation : {{ $entree->motif }} @endif
                        </li>
                    @endforeach
                </ul>
            </x-ui.panneau>
        @endif
    @endif
</div>
