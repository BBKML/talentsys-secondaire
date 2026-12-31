<div class="flex flex-col gap-6">
    <x-ui.en-tete :titre="'Séance du conseil · '.$conseil->classe->nom" :sous-titre="$conseil->periode->libelle.($conseil->date_prevue ? ' · '.$conseil->date_prevue->translatedFormat('l j F').' '.$conseil->creneau() : '').($conseil->lieu ? ' · '.$conseil->lieu : '')">
        <x-slot:actions>
            <x-ui.etiquette :ton="$conseil->statut->ton()">{{ $conseil->statut->libelle() }}</x-ui.etiquette>
            <x-ui.bouton variante="secondaire" icone="telecharger" wire:click="telechargerFiche" chargement="telechargerFiche">Fiche Excel du conseil</x-ui.bouton>
            <x-ui.bouton variante="secondaire" :href="route('conseils.preparation', $conseil->id)" wire:navigate>Préparation</x-ui.bouton>
        </x-slot:actions>
    </x-ui.en-tete>

    {{-- Parcours de la séance : étapes numérotées, celles déjà passées cochées. --}}
    <nav aria-label="Étapes de la séance" class="-mx-4 overflow-x-auto px-4 [scrollbar-width:none] md:mx-0 md:px-0">
        <ol class="flex min-w-max gap-2 md:grid md:min-w-0 md:grid-cols-5">
            @foreach ($etapes as $numero => $libelle)
                <li>
                    <button type="button" wire:click="aller({{ $numero }})" @if ($etape === $numero) aria-current="step" @endif
                        class="flex w-full items-center gap-3 rounded-panneau border px-3 py-2.5 text-left transition-colors duration-150 {{ $etape === $numero ? 'border-encre-600 bg-encre-50 shadow-pose' : 'border-trait bg-white hover:border-trait-fort' }}">
                        <span class="flex size-8 shrink-0 items-center justify-center rounded-full text-sm font-bold {{ $etape === $numero ? 'bg-encre-600 text-white' : ($numero < $etape ? 'bg-succes-fond text-succes' : 'bg-discret text-texte-2') }}">
                            @if ($numero < $etape)<x-ui.icone nom="valider" taille="size-4" /><span class="sr-only">{{ $numero }}</span>@else{{ $numero }}@endif
                        </span>
                        <span class="flex min-w-0 flex-col leading-5">
                            <span class="text-sm text-texte-2">Étape {{ $numero }}</span>
                            <span class="font-semibold whitespace-nowrap {{ $etape === $numero ? 'text-encre-700' : '' }}">{{ $libelle }}</span>
                        </span>
                    </button>
                </li>
            @endforeach
        </ol>
    </nav>

    @error('seance')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror

    @if ($close && $generation['etat']?->enCours())
        {{-- 22/12/2026 : l'écran ouvert lance la génération des bulletins (sans ouvrier de file) et la suit. --}}
        <div wire:poll.3s>
            @if ($peutGenerer)
                <livewire:evaluations.generateur-bulletins :conseil-id="$conseil->id" :key="'generateur-'.$conseil->id" />
            @endif
            <x-ui.alerte ton="info">
                Séance close le {{ $conseil->seance_close_le?->translatedFormat('j F Y à H\hi') ?? $conseil->valide_le?->translatedFormat('j F Y') }} : décisions arrêtées.
                @if ($generation['etat']->value === 'en_attente')
                    Démarrage de la génération de {{ $generation['total'] }} bulletin(s)…
                @else
                    Génération des bulletins : {{ $generation['faits'] }} sur {{ $generation['total'] }}. Vous pouvez quitter cet écran : elle se termine seule.
                @endif
            </x-ui.alerte>
        </div>
    @elseif ($close && $generation['etat']?->value === 'echec')
        <x-ui.alerte ton="erreur">Séance close : décisions arrêtées, mais la génération des bulletins a échoué ({{ $generation['erreur'] }}). Relancez-la depuis l’écran du conseil de classe (menu Conseils).</x-ui.alerte>
    @elseif ($close)
        <x-ui.alerte ton="succes">Séance close le {{ $conseil->seance_close_le?->translatedFormat('j F Y à H\hi') ?? $conseil->valide_le?->translatedFormat('j F Y') }} : décisions arrêtées, bulletins figés.</x-ui.alerte>
    @elseif (! $enCours && $etape !== 1)
        <x-ui.alerte ton="info">La séance n’est pas encore ouverte : ces informations se consultent, les décisions se prennent après l’ouverture (étape 1).</x-ui.alerte>
    @endif

    {{-- ── Étape 1 : ouverture ── --}}
    @if ($etape === 1)
        <div class="grid gap-6 lg:grid-cols-3">
            <x-ui.panneau titre="Présences" class="lg:col-span-2">
                @if ($peutRediger && ! $close)
                    <p class="px-5 pb-2 text-sm text-texte-2">{{ $membres->isEmpty() ? 'Les membres habituels de la classe s’inscrivent à l’ouverture de la séance.' : 'Tout le monde est présent d’office : ne signalez que les absents.' }}</p>
                @endif
                <ul class="flex flex-col divide-y divide-trait px-5 pb-3">
                    @foreach ($membres as $membre)
                        <li class="flex flex-wrap items-center justify-between gap-3 py-2.5" wire:key="membre-{{ $membre->id }}">
                            <span>
                                <span class="font-medium">{{ $membre->nom() }}</span>
                                <span class="block text-sm text-texte-2">{{ $membre->libelleQualite() }}@if ($membre->emarge_le) · émargé à {{ $membre->emarge_le->format('H\hi') }}@endif @if ($membre->present === false && $membre->motif_absence) · {{ $membre->motif_absence }}@endif</span>
                            </span>
                            @if ($peutRediger && ! $close)
                                <span class="flex flex-wrap items-center gap-2">
                                    @if ($membre->present === false)
                                        <x-ui.etiquette ton="attention">Absent</x-ui.etiquette>
                                        <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="pointer({{ $membre->id }}, true)">Remettre présent</x-ui.bouton>
                                    @else
                                        <input type="text" wire:model="motifs.{{ $membre->id }}" placeholder="Motif d’absence (facultatif)" aria-label="Motif d’absence de {{ $membre->nom() }}"
                                            class="h-8 w-48 rounded-champ border border-trait-fort px-2 text-sm">
                                        <x-ui.bouton variante="secondaire" class="h-8 px-2.5" wire:click="pointer({{ $membre->id }}, false)">Marquer absent</x-ui.bouton>
                                    @endif
                                </span>
                            @else
                                <x-ui.etiquette :ton="$membre->present === true ? 'succes' : ($membre->present === false ? 'attention' : 'neutre')">{{ $membre->present === true ? 'Présent' : ($membre->present === false ? 'Absent' : 'Non pointé') }}</x-ui.etiquette>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </x-ui.panneau>
            <x-ui.panneau titre="Ordre du jour">
                <p class="whitespace-pre-line px-5 pb-4 text-courant">{{ $conseil->ordre_du_jour }}</p>
                @if ($peutTenir && in_array($conseil->statut->value, ['programme', 'preparation'], true))
                    <div class="border-t border-trait px-5 py-4">
                        <x-ui.confirmation titre="Ouvrir la séance ?" confirmer="Ouvrir la séance" action="ouvrir">
                            <x-slot:declencheur><x-ui.bouton>Ouvrir la séance</x-ui.bouton></x-slot:declencheur>
                            L’heure d’ouverture est notée. Tous les membres que vous n’avez pas marqués absents sont notés présents.
                        </x-ui.confirmation>
                    </div>
                @elseif ($conseil->seance_ouverte_le)
                    <p class="border-t border-trait px-5 py-3 text-sm text-texte-2">Séance ouverte à {{ $conseil->seance_ouverte_le->format('H\hi') }}.</p>
                @endif
            </x-ui.panneau>
        </div>
    @endif

    {{-- ── Étape 2 : bilan général ── --}}
    @if ($etape === 2 && $synthese)
        @php($g = $synthese['general'])
        <section aria-label="Chiffres clés" class="grid grid-cols-2 gap-3 md:grid-cols-4">
            @foreach ([['Effectif · classés', $synthese['effectif'].' · '.$synthese['classes']], ['Moyenne de la classe', \App\Domaine\Socle\Support\Nombre::virgule($g['moyenne'])], ['Réussite (≥ 10)', \App\Domaine\Socle\Support\Nombre::pourcentage($g['taux'])], ['Plus forte · plus faible', \App\Domaine\Socle\Support\Nombre::virgule($g['plus_forte']).' · '.\App\Domaine\Socle\Support\Nombre::virgule($g['plus_faible'])]] as [$libelle, $valeur])
                <div class="flex flex-col gap-1 rounded-panneau border border-trait bg-white px-4 py-3 shadow-pose">
                    <span class="text-sm text-texte-2">{{ $libelle }}</span>
                    <span class="text-valeur font-semibold tabular-nums">{{ $valeur }}</span>
                </div>
            @endforeach
        </section>
        <div class="grid gap-6 lg:grid-cols-2">
            <x-ui.panneau titre="Disciplines">
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Discipline</th><th class="text-right">Moyenne</th><th class="text-right">Réussite</th></tr></thead>
                        <tbody>
                            @foreach ($synthese['matieres'] as $m)
                                <tr><td>{{ $m['matiere'] }} @if ($m['faible'])<x-ui.etiquette ton="attention">difficile</x-ui.etiquette>@endif</td>
                                    <td class="text-right tabular-nums">{{ \App\Domaine\Socle\Support\Nombre::virgule($m['statistiques']['moyenne'] ?? null) }}</td>
                                    <td class="text-right tabular-nums">{{ \App\Domaine\Socle\Support\Nombre::pourcentage($m['taux']) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-ui.panneau>
            <x-ui.panneau titre="Observations des professeurs et de l’éducateur">
                <ul class="flex flex-col divide-y divide-trait px-5 pb-3">
                    @forelse ($suivi as $s)
                        @if ($s['observation'])
                            <li class="py-2.5"><span class="text-sm font-semibold">{{ $s['membre']->nom() }} · {{ $s['membre']->libelleQualite() }}</span>
                                <p class="whitespace-pre-line text-courant">{{ $s['observation']->texte }}</p></li>
                        @endif
                    @empty
                        <li class="py-2.5 text-sm text-texte-2">Aucune observation écrite.</li>
                    @endforelse
                </ul>
            </x-ui.panneau>
        </div>
        <x-ui.panneau titre="Analyse des résultats et difficultés générales">
            <div class="flex flex-col gap-3 px-5 pb-4">
                @if ($bilanManquant)<x-ui.alerte ton="attention">Ce texte est obligatoire pour soumettre le procès-verbal. Écrivez-le ou cliquez sur « Proposer un texte », relisez, puis enregistrez : vous reviendrez à la clôture.</x-ui.alerte>@endif
                <textarea wire:model="textes.bilan_general" rows="6" aria-label="Analyse des résultats" @disabled(! $editable)
                    @if ($bilanManquant) x-data x-init="$nextTick(() => { $el.scrollIntoView({ block: 'center' }); $el.focus({ preventScroll: true }) })" @endif
                    class="w-full rounded-champ border border-trait-fort bg-white px-3 py-2 text-courant disabled:bg-discret focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                @if ($editable)
                    <div class="flex flex-wrap gap-3">
                        <x-ui.bouton variante="secondaire" wire:click="proposerBilan" chargement="proposerBilan">Proposer un texte</x-ui.bouton>
                        <x-ui.bouton wire:click="enregistrerTextes">Enregistrer</x-ui.bouton>
                    </div>
                @endif
            </div>
        </x-ui.panneau>
    @endif

    {{-- ── Étape 3 : examen individuel ── --}}
    @if ($etape === 3 && $synthese && $enCours && $peutTenir)
        <x-ui.panneau titre="Conseil tenu sur papier">
            <form wire:submit="analyserFiche" class="flex flex-col gap-3 px-5 pb-5 sm:flex-row sm:flex-wrap sm:items-end">
                <p class="w-full text-courant text-texte-2">Sans connexion pendant la réunion : imprimez la « Fiche Excel du conseil » (en haut), notez-y les décisions, recopiez-les dans le fichier, puis déposez-le ici. Vous verrez chaque décision avant de l’enregistrer ; les élèves concernés sont notés « examinés ». Une case vide ne change rien. Pour changer une moyenne, remplissez « Moyenne retenue » et « Motif du changement ».</p>
                <div class="flex flex-col gap-1.5">
                    <label for="fichier-conseil" class="text-sm font-semibold">Fiche remplie (.xlsx)</label>
                    <input id="fichier-conseil" type="file" accept=".xlsx" wire:model="fichier" class="text-sm file:mr-3 file:min-h-10 file:rounded-champ file:border file:border-trait-fort file:bg-white file:px-3 file:font-medium">
                    @error('fichier')<p class="text-sm text-erreur">{{ $message }}</p>@enderror
                </div>
                <x-ui.bouton type="submit" variante="secondaire" chargement="analyserFiche">Vérifier la fiche</x-ui.bouton>
            </form>
        </x-ui.panneau>
    @endif
    @if ($etape === 3 && $synthese)
        <x-ui.panneau>
            <x-slot:actions>
                @if ($enCours && $peutTenir)
                    <x-ui.confirmation titre="Examiner toute la classe ?" confirmer="Examiner la classe" action="examinerClasse">
                        <x-slot:declencheur><x-ui.bouton>Examiner toute la classe</x-ui.bouton></x-slot:declencheur>
                        D’après sa moyenne, chaque élève reçoit son appréciation générale, sa distinction (tableau d’honneur, encouragements, félicitations) ou sa sanction de travail, et il est noté « examiné ». Ce que vous avez déjà décidé ou écrit ne change pas. Vous pourrez encore tout modifier, élève par élève, jusqu’à la clôture.
                    </x-ui.confirmation>
                @endif
            </x-slot:actions>
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Élève</th><th class="text-right">Moyenne</th><th class="text-right">Rang</th><th>Proposition du barème</th><th>Décision du conseil</th><th>Examiné</th></tr></thead>
                    <tbody>
                        @foreach ($synthese['resultats']['eleves'] as $ligne)
                            @php($id = $ligne['inscription']->id)
                            @php($d = $decisions->get($id))
                            <tr wire:key="examen-{{ $id }}">
                                <td><button type="button" wire:click="choisirEleve({{ $id }})" class="text-left font-medium text-encre-700 hover:underline">{{ $ligne['inscription']->eleve->nomComplet() }}</button></td>
                                <td class="text-right tabular-nums">{{ \App\Domaine\Socle\Support\Nombre::virgule($ligne['moyenne']) }}@if ($ligne['motif_moyenne'] !== null)<span class="block text-sm text-texte-2">calculée : {{ \App\Domaine\Socle\Support\Nombre::virgule($ligne['moyenne_calculee']) }}</span>@endif</td>
                                <td class="text-right tabular-nums">{{ $ligne['classe'] ? $ligne['rang'] : 'NC' }}</td>
                                <td class="text-sm">
                                    @if ($ligne['classe'])
                                        @include('livewire.evaluations.partials.recompense-sanction', ['distinction' => $ligne['distinction_proposee'], 'travail' => $ligne['sanction_travail_proposee'], 'conduite' => null])
                                    @else
                                        <span class="text-texte-2">Non classé</span>
                                    @endif
                                </td>
                                <td class="text-sm">
                                    @include('livewire.evaluations.partials.recompense-sanction', ['distinction' => $d?->distinction, 'travail' => $d?->sanction_travail, 'conduite' => $d?->sanction_conduite])
                                    @if ($ligne['appreciation'])<span class="mt-1 block text-texte-2">{{ $ligne['appreciation'] }}</span>@endif
                                </td>
                                <td>@if ($d?->examine_le)<x-ui.etiquette ton="succes">Oui</x-ui.etiquette>@else<x-ui.etiquette>Non</x-ui.etiquette>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-ui.panneau>
    @endif

    {{-- ── Étape 4 : synthèse ── --}}
    @if ($etape === 4)
        <x-ui.panneau titre="Synthèse de la classe">
            <div class="grid gap-4 px-5 pb-4 md:grid-cols-2">
                @foreach (['bilan_pedagogique' => 'Bilan pédagogique', 'bilan_educatif' => 'Bilan éducatif', 'points_forts' => 'Points forts', 'difficultes' => 'Difficultés', 'mesures_accompagnement' => 'Mesures d’accompagnement', 'recommandations' => 'Recommandations générales pour la classe'] as $champ => $libelle)
                    <div class="flex flex-col gap-1.5">
                        <label for="texte-{{ $champ }}" class="text-sm font-semibold">{{ $libelle }}</label>
                        <textarea id="texte-{{ $champ }}" wire:model="textes.{{ $champ }}" rows="4" @disabled(! $editable)
                            class="w-full rounded-champ border border-trait-fort bg-white px-3 py-2 text-courant disabled:bg-discret focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                    </div>
                @endforeach
            </div>
            @if ($editable)<div class="px-5 pb-4"><x-ui.bouton variante="secondaire" wire:click="enregistrerTextes">Enregistrer la synthèse</x-ui.bouton></div>@endif
        </x-ui.panneau>
    @endif

    {{-- ── Étape 5 : clôture ── --}}
    @if ($etape === 5 && $bilan)
        <div class="grid gap-6 lg:grid-cols-2">
            <x-ui.panneau titre="Synthèse des décisions">
                <div class="flex flex-col gap-3 px-5 pb-4 text-courant">
                    <p>{{ $bilan['examines'] }} élève(s) examiné(s) sur {{ $bilan['eleves'] }}.</p>
                    @foreach (['Distinctions' => $bilan['distinctions'], 'Sanctions de travail et de conduite' => $bilan['sanctions'], 'Mesures' => $bilan['mesures']] as $titre => $liste)
                        <div><span class="text-sm font-semibold">{{ $titre }}</span>
                            <p class="text-texte-2">{{ $liste === [] ? 'Aucune.' : collect($liste)->map(fn ($n, $l) => "$l : $n")->implode(' · ') }}</p></div>
                    @endforeach
                    @if ($bilan['non_examines'] !== [])
                        <x-ui.alerte>À examiner avant de clore : {{ implode(', ', $bilan['non_examines']) }}.</x-ui.alerte>
                    @endif
                    @if ($bilan['non_decidees'] > 0 && ! $close)
                        <x-ui.alerte ton="info">{{ $bilan['non_decidees'] }} élève(s) sans décision explicite de distinction ou de sanction de travail : à la clôture, aucune mention ne leur sera portée. Pour suivre le barème, cliquez sur « Examiner toute la classe » à l’étape 3.</x-ui.alerte>
                    @endif
                </div>
            </x-ui.panneau>
            <x-ui.panneau titre="Observations finales">
                <div class="flex flex-col gap-3 px-5 pb-4">
                    <textarea wire:model="textes.observations_finales" rows="5" aria-label="Observations finales" @disabled(! $editable)
                        class="w-full rounded-champ border border-trait-fort bg-white px-3 py-2 text-courant disabled:bg-discret focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                    @if ($editable)<div><x-ui.bouton variante="secondaire" wire:click="enregistrerTextes">Enregistrer</x-ui.bouton></div>@endif
                    @if ($enCours && $peutTenir)
                        <div class="border-t border-trait pt-4">
                            <x-ui.confirmation titre="Clore la séance du conseil de la {{ $conseil->classe->nom }} ?" confirmer="Clore la séance" action="cloturer">
                                <x-slot:declencheur><x-ui.bouton>Clore la séance</x-ui.bouton></x-slot:declencheur>
                                L’heure de clôture est notée, les décisions sont arrêtées, les bulletins figés et les notes de la période verrouillées pour la classe. Le procès-verbal attendra la validation du président.
                            </x-ui.confirmation>
                        </div>
                    @endif
                </div>
            </x-ui.panneau>
        </div>
        @if ($close)
            @include('livewire.evaluations.partials.proces-verbal')
        @endif
    @endif

    {{-- ── Panneau d'examen d'un élève ── --}}
    @if ($fiche)
        @php($l = $fiche['ligne'])
        @php($d = $decisions->get($l['inscription']->id))
        @php($modifiable = $enCours && $peutTenir)
        <x-ui.panneau-lateral :titre="$l['inscription']->eleve->nomComplet()">
            <dl class="grid grid-cols-2 gap-3 text-courant">
                <div><dt class="text-sm text-texte-2">Moyenne · rang</dt><dd class="font-semibold tabular-nums">{{ \App\Domaine\Socle\Support\Nombre::virgule($l['moyenne']) }} · {{ $l['classe'] ? $l['rang'].' / '.$fiche['effectif_classe'] : 'non classé' }}</dd></div>
                <div><dt class="text-sm text-texte-2">Évolution</dt><dd class="tabular-nums">{{ \App\Domaine\Socle\Support\Nombre::virgule($fiche['precedente']) }}@if ($fiche['ecart'] !== null) ({{ \App\Domaine\Socle\Support\Nombre::ecart($fiche['ecart']) }})@endif</dd></div>
                <div class="col-span-2"><dt class="text-sm text-texte-2">Assiduité · discipline</dt><dd>{{ $fiche['heures_non_justifiees'] }} non just. · {{ $l['assiduite']['retards'] }} retard(s) · {{ $fiche['sanctions']->count() }} sanction(s)</dd></div>
            </dl>
            @foreach ($fiche['signalements'] as $signalement)
                <p class="rounded-champ border border-trait px-3 py-2 text-courant"><span class="block text-sm text-texte-2">{{ $signalement->membre->nom() }} · {{ $signalement->rubrique?->libelle() }}</span>{{ $signalement->texte }}</p>
            @endforeach

            @if ($l['motif_moyenne'] !== null || ($modifiable && $l['moyenne_calculee'] !== null))
                <section aria-label="Moyenne retenue" class="flex flex-col gap-3">
                    <h3 class="font-semibold">Moyenne retenue par le conseil</h3>
                    <p class="text-sm text-texte-2">Moyenne calculée : {{ \App\Domaine\Socle\Support\Nombre::virgule($l['moyenne_calculee']) }}. @if ($modifiable)Pour la changer, écrivez la nouvelle moyenne et le motif. Case vide : la moyenne calculée s’applique.@endif</p>
                    @if ($modifiable)
                        <x-ui.champ libelle="Nouvelle moyenne sur 20" nom="moyenne" wire:model="moyenne" inputmode="decimal" :facultatif="true" />
                        <x-ui.champ libelle="Motif du changement" nom="motifMoyenne" wire:model="motifMoyenne" maxlength="255" />
                        <div><x-ui.bouton variante="secondaire" wire:click="enregistrerMoyenne">Enregistrer la moyenne</x-ui.bouton></div>
                    @else
                        <p class="text-courant">Motif : {{ $l['motif_moyenne'] }}</p>
                    @endif
                </section>
            @endif

            <section aria-label="Décisions" class="flex flex-col gap-3">
                <h3 class="font-semibold">Décisions du conseil</h3>
                <p class="text-sm text-texte-2">Proposition du barème : récompense : {{ mb_strtolower($l['distinction_proposee']->libelle()) }} ; sanction de travail : {{ $l['sanction_travail_proposee']->court() }}.</p>
                <x-ui.selecteur libelle="Distinction" nom="decision-distinction" wire:change="decider('distinction', $event.target.value)" :disabled="! $modifiable">
                    <option value="">Non décidée</option>
                    @foreach ($distinctions as $choix)<option value="{{ $choix->value }}" @selected($d?->distinction === $choix)>{{ $choix->libelle() }}</option>@endforeach
                </x-ui.selecteur>
                <x-ui.selecteur libelle="Sanction de travail" nom="decision-travail" wire:change="decider('sanction_travail', $event.target.value)" :disabled="! $modifiable">
                    <option value="">Non décidée</option>
                    @foreach ($sanctions as $choix)<option value="{{ $choix->value }}" @selected($d?->sanction_travail === $choix)>{{ $choix->libelle('de travail') }}</option>@endforeach
                </x-ui.selecteur>
                <x-ui.selecteur libelle="Sanction de conduite" nom="decision-conduite" wire:change="decider('sanction_conduite', $event.target.value)" :disabled="! $modifiable">
                    @foreach ($sanctions as $choix)<option value="{{ $choix->value }}" @selected(($d?->sanction_conduite ?? \App\Domaine\Evaluations\Enums\Sanction::Aucune) === $choix)>{{ $choix->libelle('de conduite') }}</option>@endforeach
                </x-ui.selecteur>
                <p class="text-sm text-texte-2">Le conseil de classe ne prononce pas d’exclusion : elle relève du conseil de discipline.</p>
                @if ($modifiable && ($d?->distinction === null || $d?->sanction_travail === null) && $l['classe'])
                    <div><x-ui.bouton variante="secondaire" wire:click="retenirProposition">Retenir la proposition du barème</x-ui.bouton></div>
                @endif
            </section>

            <section aria-label="Appréciation générale" class="flex flex-col gap-2">
                <h3 class="font-semibold">Appréciation générale (bulletin)</h3>
                <p class="text-courant">{{ $l['appreciation'] ?? 'Aucune appréciation.' }}</p>
                @if ($modifiable)
                    <textarea wire:model="appreciation" rows="2" aria-label="Nouvelle appréciation générale" placeholder="Remplacer l’appréciation…" class="w-full rounded-champ border border-trait-fort bg-white px-3 py-2 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                    <div><x-ui.bouton variante="secondaire" wire:click="enregistrerAppreciation">Enregistrer l’appréciation</x-ui.bouton></div>
                @endif
            </section>

            <section aria-label="Mesures" class="flex flex-col gap-2">
                <h3 class="font-semibold">Mesures et recommandations</h3>
                @forelse ($mesuresEleve as $ligneMesure)
                    <div class="flex items-start justify-between gap-2 rounded-champ border border-trait px-3 py-2" wire:key="mesure-{{ $ligneMesure->id }}">
                        <span class="text-courant">
                            <x-ui.etiquette :ton="$ligneMesure->mesure->categorie->ton()">{{ $ligneMesure->mesure->libelle }}</x-ui.etiquette>
                            @if ($ligneMesure->motif)<span class="block">Motif : {{ $ligneMesure->motif }}</span>@endif
                            @if ($ligneMesure->recommandation)<span class="block">Recommandation : {{ $ligneMesure->recommandation }}</span>@endif
                            <span class="block text-sm text-texte-2">{{ $ligneMesure->visible_parents ? 'Visible des parents' : 'Interne à l’établissement' }}</span>
                        </span>
                        @if ($modifiable)<x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="retirerMesure({{ $ligneMesure->id }})">Retirer</x-ui.bouton>@endif
                    </div>
                @empty
                    <p class="text-sm text-texte-2">Aucune mesure.</p>
                @endforelse
                @if ($modifiable)
                    <x-ui.selecteur libelle="Ajouter une mesure" nom="mesure.mesure_conseil_id" wire:model.live="mesure.mesure_conseil_id">
                        <option value="">Choisissez…</option>
                        @foreach ($catalogue->groupBy(fn ($m) => $m->categorie->libelle()) as $famille => $choix)
                            <optgroup label="{{ $famille }}">@foreach ($choix as $m)<option value="{{ $m->id }}">{{ $m->libelle }}</option>@endforeach</optgroup>
                        @endforeach
                    </x-ui.selecteur>
                    <x-ui.champ libelle="Motif" nom="mesure.motif" wire:model="mesure.motif" :facultatif="true" />
                    <x-ui.champ libelle="Recommandation" nom="mesure.recommandation" wire:model="mesure.recommandation" :facultatif="true" />
                    <label class="flex items-center gap-2 text-courant"><input type="checkbox" wire:model="mesure.visible_parents" class="size-4"> Visible des parents sur le portail</label>
                    <div><x-ui.bouton variante="secondaire" wire:click="ajouterMesure">Ajouter la mesure</x-ui.bouton></div>
                @endif
            </section>

            <section aria-label="Observation confidentielle" class="flex flex-col gap-2">
                <h3 class="font-semibold">Observation du conseil (confidentielle)</h3>
                <p class="text-sm text-texte-2">Situation personnelle, familiale ou sociale : jamais sur le bulletin ni sur le portail.</p>
                <textarea wire:model="observation" rows="3" aria-label="Observation confidentielle" @disabled(! $modifiable) class="w-full rounded-champ border border-trait-fort bg-white px-3 py-2 text-courant disabled:bg-discret focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                @if ($modifiable)<div><x-ui.bouton variante="secondaire" wire:click="enregistrerObservation">Enregistrer l’observation</x-ui.bouton></div>@endif
            </section>

            @if ($modifiable)
                <x-slot:pied>
                    <x-ui.bouton wire:click="examineSuivant">Examiné · élève suivant</x-ui.bouton>
                </x-slot:pied>
            @endif
        </x-ui.panneau-lateral>
    @endif

    {{-- ── Aperçu de la fiche du conseil déposée ── --}}
    @if ($apercu !== null)
        @php($aEnregistrer = collect($apercu)->filter(fn ($l) => $l['erreurs'] === [] && ($l['valeurs'] !== [] || ($l['examiner'] ?? false)))->count())
        @php($enErreur = collect($apercu)->filter(fn ($l) => $l['erreurs'] !== [])->count())
        <x-ui.panneau-lateral titre="Décisions de la fiche" fermer="annulerImport">
            <p class="text-courant"><strong>{{ $aEnregistrer }}</strong> élève(s) à mettre à jour @if ($enErreur > 0) · <strong class="text-erreur">{{ $enErreur }}</strong> ligne(s) en erreur, ignorée(s) @endif</p>
            <ul class="flex flex-col">
                @foreach ($apercu as $ligne)
                    <li class="flex flex-col gap-0.5 border-t border-trait-doux py-2 text-courant first:border-t-0">
                        <span class="font-semibold">{{ $ligne['eleve'] }}</span>
                        @foreach ($ligne['erreurs'] as $erreur)<span class="text-sm text-erreur">Ligne {{ $ligne['ligne'] }} · {{ $erreur }}</span>@endforeach
                        @if ($ligne['erreurs'] === [] && $ligne['libelles'] === [])<span class="text-sm text-texte-2">Rien de nouveau.</span>@endif
                        @foreach ($ligne['libelles'] as $libelle)<span class="text-sm">{{ $libelle }}</span>@endforeach
                    </li>
                @endforeach
            </ul>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="annulerImport">Annuler</x-ui.bouton>
                <x-ui.bouton wire:click="importerFiche" chargement="importerFiche" :disabled="$aEnregistrer === 0">Enregistrer les décisions</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
