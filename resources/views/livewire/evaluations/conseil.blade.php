@php($maxAppreciation = \App\Domaine\Evaluations\Services\Appreciations::LONGUEUR_MAX_GENERALE)
<div class="flex flex-col gap-6" @if ($generation && $generation['etat']?->enCours()) wire:poll.3s @endif>
    <x-ui.en-tete aide="conseil" :titre="'Conseil de classe · '.$conseil->classe->nom" :sous-titre="$conseil->periode->libelle.' · '.$conseil->statut->libelle()" surtitre="Conseils de classe">
        <x-slot:actions>
            <x-ui.bouton variante="secondaire" :href="route('conseils', ['periode' => $conseil->periode_id])" wire:navigate>Toutes les classes</x-ui.bouton>
            @can('resultats.exporter')
                <x-ui.bouton variante="secondaire" :href="route('resultats.pv.pdf', [$conseil->classe_id, $conseil->periode_id])" target="_blank">PV de notes (PDF)</x-ui.bouton>
                <x-ui.bouton variante="secondaire" :href="route('resultats.pv.excel', [$conseil->classe_id, $conseil->periode_id])">PV de notes (Excel)</x-ui.bouton>
            @endcan
        </x-slot:actions>
    </x-ui.en-tete>

    @if ($enPreparation)
        {{-- S3-03 : contrôles de cohérence avant la validation (P-CEN-2), chacun avec un lien pour corriger. --}}
        @if ($controles === [] && $completude['complet'])
            <x-ui.alerte ton="succes">Contrôles avant la validation : tout est en ordre, le conseil peut siéger.</x-ui.alerte>
        @else
            <x-ui.panneau titre="Contrôles avant la validation">
                <ul class="divide-y divide-trait">
                    @foreach ($controles as $controle)
                        <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3">
                            <span class="flex items-start gap-2">
                                <x-ui.etiquette :ton="$controle['bloquant'] ? 'erreur' : 'attention'">{{ $controle['bloquant'] ? 'Bloquant' : 'À vérifier' }}</x-ui.etiquette>
                                <span>{{ $controle['texte'] }}</span>
                            </span>
                            @if ($controle['lien'])
                                <x-ui.bouton variante="secondaire" :href="$controle['lien']">Corriger</x-ui.bouton>
                            @endif
                        </li>
                    @endforeach
                    @foreach ($completude['matieres'] as $manque)
                        @if ($manque['sans_appreciation'] > 0)
                            <li class="flex items-start gap-2 px-5 py-3">
                                <x-ui.etiquette ton="attention">À vérifier</x-ui.etiquette>
                                <span>{{ $manque['matiere'] }} : {{ $manque['sans_appreciation'] }} élève(s) sans appréciation de l’enseignant.</span>
                            </li>
                        @endif
                    @endforeach
                </ul>
                <p class="px-5 pb-4 text-sm text-texte-2">Seule une matière à coefficient sans aucune note empêche la validation ; les autres points peuvent être corrigés ou laissés en l’état.</p>
            </x-ui.panneau>
        @endif

        <x-ui.panneau titre="Grille du conseil">
            <x-slot:actions>
                <x-ui.bouton variante="secondaire" wire:click="proposerAppreciations">Proposer les appréciations manquantes</x-ui.bouton>
                {{-- Les décisions s'arrêtent en séance (CC-3) : la clôture fige les bulletins. --}}
                <x-ui.bouton :href="route('conseils.seance', $conseil->id)" wire:navigate>{{ $conseil->statut->value === 'en_cours' ? 'Reprendre la séance' : 'Conduire la séance' }}</x-ui.bouton>
            </x-slot:actions>
            @php($stats = $resultats['statistiques'])
            <p class="px-5 text-sm text-texte-2">
                @if ($stats['classes'] > 0)
                    Moyenne de la classe {{ str_replace('.', ',', $stats['moyenne']) }} · plus forte {{ str_replace('.', ',', $stats['plus_forte']) }} · plus faible {{ str_replace('.', ',', $stats['plus_faible']) }} · {{ $stats['classes'] }} élève(s) classé(s) sur {{ count($resultats['eleves']) }}.
                @endif
                Moyennes provisoires, calculées à chaque changement. Rien n’est retenu d’office : une distinction ou une sanction « non décidée » ne figurera pas au bulletin.
            </p>
            <datalist id="phrases-conseil">
                @foreach ($phrases as $phrase)<option value="{{ $phrase->texte }}"></option>@endforeach
            </datalist>
            @if ($resultats['eleves'] === [])
                <x-ui.etat-vide titre="Aucun élève" texte="Aucun élève n’est dans cette classe à la fin de la période." />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead>
                            <tr>
                                <th class="w-px">N°</th><th>Élève</th><th class="text-right">Moy.</th><th>Rang</th><th class="text-right">Abs. non just.</th>
                                @if ($resultats['conduite'])<th>Conduite /20</th>@endif
                                <th>Distinction</th><th>Travail</th><th>Conduite</th><th class="min-w-72">Appréciation du conseil</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($resultats['eleves'] as $ligne)
                                @php($id = $ligne['inscription']->id)
                                <tr wire:key="ligne-conseil-{{ $id }}">
                                    <td class="tabular-nums text-texte-2">{{ $loop->iteration }}</td>
                                    <td class="font-medium whitespace-nowrap">{{ $ligne['inscription']->eleve->nom }} {{ $ligne['inscription']->eleve->prenoms }}</td>
                                    <td class="text-right font-semibold tabular-nums">{{ $ligne['moyenne'] === null ? 'NC' : str_replace('.', ',', $ligne['moyenne']) }}</td>
                                    <td class="whitespace-nowrap">{{ $ligne['classe'] ? $ligne['rang'] : 'Non classé' }}</td>
                                    <td class="text-right whitespace-nowrap tabular-nums">{{ \App\Domaine\VieScolaire\Services\Absences::heures($ligne['assiduite']['non_justifiees']) }}</td>
                                    @if ($resultats['conduite'])
                                        <td><input type="text" inputmode="decimal" aria-label="Note de conduite de {{ $ligne['inscription']->eleve->prenoms }}" value="{{ $ligne['note_conduite'] === null ? '' : str_replace('.', ',', rtrim(rtrim($ligne['note_conduite'], '0'), '.')) }}" wire:change="enregistrer({{ $id }}, 'note_conduite', $event.target.value)" class="h-9 w-20 rounded-champ border border-trait-fort px-2 text-right tabular-nums"></td>
                                    @endif
                                    <td>
                                        <select aria-label="Distinction" wire:change="enregistrer({{ $id }}, 'distinction', $event.target.value)" class="h-9 rounded-champ border border-trait-fort bg-white px-2 text-sm focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                                            <option value="">Non décidée (proposée : {{ $ligne['distinction_proposee']->court() }})</option>
                                            @foreach ($distinctions as $choix)
                                                <option value="{{ $choix->value }}" @selected($ligne['distinction_decidee'] && $ligne['distinction'] === $choix)>{{ $choix->libelle() }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td>
                                        <select aria-label="Sanction de travail" wire:change="enregistrer({{ $id }}, 'sanction_travail', $event.target.value)" class="h-9 rounded-champ border border-trait-fort bg-white px-2 text-sm focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                                            <option value="">Non décidée (proposée : {{ $ligne['sanction_travail_proposee']->court() }})</option>
                                            @foreach ($sanctions as $choix)
                                                <option value="{{ $choix->value }}" @selected($ligne['sanction_travail_decidee'] && $ligne['sanction_travail'] === $choix)>{{ $choix->libelle('de travail') }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td>
                                        <select aria-label="Sanction de conduite" wire:change="enregistrer({{ $id }}, 'sanction_conduite', $event.target.value)" class="h-9 rounded-champ border border-trait-fort bg-white px-2 text-sm focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                                            @foreach ($sanctions as $choix)
                                                <option value="{{ $choix->value }}" @selected($ligne['sanction_conduite'] === $choix)>{{ $choix->libelle('de conduite') }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td>
                                        <div x-data="{ n: {{ mb_strlen((string) $ligne['appreciation']) }} }" class="flex flex-col gap-0.5">
                                            <input x-on:input="n = $event.target.value.length" aria-describedby="compteur-{{ $id }}" type="text" list="phrases-conseil" maxlength="{{ $maxAppreciation }}" aria-label="Appréciation du conseil pour {{ $ligne['inscription']->eleve->prenoms }}" value="{{ $ligne['appreciation'] }}" wire:change="enregistrer({{ $id }}, 'appreciation', $event.target.value)" class="h-9 w-full min-w-72 rounded-champ border border-trait-fort px-2 text-courant">
                                            <span id="compteur-{{ $id }}" data-compteur-max="{{ $maxAppreciation }}" class="text-right text-sm tabular-nums text-texte-2" x-bind:class="n >= {{ $maxAppreciation }} && 'text-erreur'"><span x-text="n">{{ mb_strlen((string) $ligne['appreciation']) }}</span> / {{ $maxAppreciation }}</span>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>

        @if ($annuels)
            <x-ui.panneau titre="Décisions de fin d’année">
                <p class="px-5 text-sm text-texte-2">
                    Moyenne annuelle des périodes{{ $annuels['examen'] ? ' ; en classe d’examen, le passage dépend du résultat du '.$annuels['examen'].' (Conseils de classe › Examens)' : '' }}.
                    Une décision différente de la proposition exige un motif. Un élève arrivé en cours d’année peut recevoir la moyenne de son établissement d’origine (« Reporter »).
                </p>
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead>
                            <tr>
                                <th>Élève</th>
                                @foreach ($annuels['periodes'] as $p)<th class="text-right">{{ $p->libelle }}</th>@endforeach
                                <th class="text-right">Annuelle</th><th>Rang</th>
                                @if ($annuels['examen'])<th>{{ $annuels['examen'] }}</th>@endif
                                <th>Décision</th>
                                @if ($annuels['series_suivantes']->isNotEmpty())<th>Série</th>@endif
                                <th class="min-w-56">Motif si différente</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($annuels['eleves'] as $ligne)
                                @php($id = $ligne['inscription']->id)
                                <tr wire:key="annuel-{{ $id }}">
                                    <td class="font-medium whitespace-nowrap">{{ $ligne['inscription']->eleve->nom }} {{ $ligne['inscription']->eleve->prenoms }}</td>
                                    @foreach ($annuels['periodes'] as $p)
                                        <td class="text-right whitespace-nowrap tabular-nums">
                                            @if (($ligne['periodes'][$p->id]['moyenne'] ?? null) !== null)
                                                {{ str_replace('.', ',', $ligne['periodes'][$p->id]['moyenne']) }}@if ($ligne['periodes'][$p->id]['reportee'])<span class="text-texte-2"> (rep.)</span>@endif
                                            @else
                                                <x-ui.bouton variante="discret" class="h-7 px-2 text-sm" wire:click="ouvrirReport({{ $id }})">Reporter</x-ui.bouton>
                                            @endif
                                        </td>
                                    @endforeach
                                    <td class="text-right font-semibold tabular-nums">{{ $ligne['moyenne'] === null ? 'NC' : str_replace('.', ',', $ligne['moyenne']) }}</td>
                                    <td class="whitespace-nowrap">{{ $ligne['rang'] ?? 'NC' }}</td>
                                    @if ($annuels['examen'])<td>{{ $ligne['examen']?->libelle() ?? 'attendu' }}</td>@endif
                                    <td>
                                        <select aria-label="Décision" wire:change="enregistrer({{ $id }}, 'decision_annuelle', $event.target.value)" class="h-9 rounded-champ border border-trait-fort bg-white px-2 text-sm focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                                            <option value="">Proposée : {{ $ligne['proposition']?->court() ?? ($annuels['examen'] && ! $ligne['examen'] ? 'après l’examen' : 'aucune') }}</option>
                                            @foreach ($decisionsPossibles as $choix)
                                                <option value="{{ $choix->value }}" @selected($ligne['choisie'] === $choix)>{{ $choix->libelle() }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    @if ($annuels['series_suivantes']->isNotEmpty())
                                        <td>
                                            <select aria-label="Série d’orientation" wire:change="enregistrer({{ $id }}, 'serie_orientation', $event.target.value)" class="h-9 rounded-champ border border-trait-fort bg-white px-2 text-sm focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                                                <option value="">—</option>
                                                @foreach ($annuels['series_suivantes'] as $serie)
                                                    <option value="{{ $serie->id }}" @selected($ligne['serie_orientation_id'] === $serie->id)>{{ $serie->code }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                    @endif
                                    <td>
                                        @if ($ligne['choisie'] !== null && $ligne['proposition'] !== null && $ligne['choisie'] !== $ligne['proposition'])
                                            <input type="text" maxlength="255" aria-label="Motif de la décision" value="{{ $ligne['motif_ecart'] }}" wire:change="enregistrer({{ $id }}, 'motif_ecart', $event.target.value)" class="h-9 w-full min-w-56 rounded-champ border px-2 text-courant {{ trim((string) $ligne['motif_ecart']) === '' ? 'border-erreur' : 'border-trait-fort' }} focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-ui.panneau>
        @endif
    @else
        {{-- S2-09 : génération des bulletins hors de la requête de validation ; depuis le 22/12/2026, lancée par l'écran ouvert. --}}
        @if ($generation['etat']?->enCours())
            <x-ui.panneau titre="Génération des bulletins">
                <livewire:evaluations.generateur-bulletins :conseil-id="$conseil->id" :key="'generateur-'.$conseil->id" />
                <div class="flex flex-col gap-3 px-5 pb-5">
                    <x-ui.jauge :valeur="$generation['pourcentage']" :minimum="4" fond="encre" hauteur="h-3" libelle="Bulletins générés" />
                    @if ($generation['etat']->value === 'en_attente')
                        <p class="text-courant"><span class="font-semibold">Démarrage de la génération de {{ $generation['total'] }} bulletin(s)…</span> Le conseil est déjà validé.</p>
                    @else
                        <p class="text-courant"><span class="font-semibold">Génération en cours : {{ $generation['faits'] }} bulletin(s) sur {{ $generation['total'] }}</span>. Vous pouvez quitter cet écran : elle se termine seule ; le conseil est déjà validé.</p>
                    @endif
                    @if ($generation['bloquee'])
                        <x-ui.alerte ton="erreur">La génération n’avance plus depuis 10 minutes : le serveur l’a sans doute interrompue. Relancez-la ; si elle s’arrête encore, prévenez votre technicien.</x-ui.alerte>
                        <div><x-ui.bouton variante="secondaire" wire:click="relancerGeneration">Relancer la génération</x-ui.bouton></div>
                    @endif
                </div>
            </x-ui.panneau>
        @elseif ($generation['etat']?->value === 'echec')
            <x-ui.alerte ton="erreur">
                La génération des bulletins a échoué ({{ $generation['faits'] }} sur {{ $generation['total'] }}) : {{ $generation['erreur'] }} Le conseil reste validé.
                <div class="mt-2"><x-ui.bouton variante="secondaire" wire:click="relancerGeneration">Relancer la génération</x-ui.bouton></div>
            </x-ui.alerte>
        @elseif ($generation['etat']?->value === 'terminee' && $conseil->generation_maj_le?->greaterThan(now()->subMinutes(10)))
            <x-ui.alerte ton="succes">Bulletins prêts : {{ $generation['total'] }} bulletin(s) générés.</x-ui.alerte>
        @endif

        @if ($retenus !== [])
            <x-ui.alerte>{{ count($retenus) }} bulletin(s) retenu(s) pour un solde échu : ils ne s’impriment ni ne se publient avant règlement (les notes restent consultables).</x-ui.alerte>
        @endif
        @if ($conseil->bulletins_chemin === null && $generation['etat'] === null)
            <x-ui.alerte>La période a été verrouillée depuis le suivi des notes, sans tenir le conseil : rouvrez-la pour préparer le conseil et générer les bulletins.</x-ui.alerte>
        @endif

        @if ($conseil->statut->value === 'termine')
            <x-ui.alerte ton="info">Les bulletins se publient une fois le procès-verbal validé par le président du conseil (écran « Séance », étape 5).</x-ui.alerte>
        @endif

        <x-ui.panneau :titre="$conseil->statut->value === 'publie' ? 'Bulletins publiés le '.$conseil->publie_le?->format('d/m/Y') : 'Séance close le '.$conseil->valide_le?->format('d/m/Y')">
            <x-slot:actions>
                @if ($conseil->statut->value !== 'archive')
                    <x-ui.bouton variante="discret" wire:click="ouvrirReouverture">Rouvrir</x-ui.bouton>
                @endif
                @if ($conseil->bulletins_chemin && $bulletinsPrets)
                    <x-ui.bouton variante="secondaire" :href="route('conseils.pv', $conseil->id)" target="_blank">Procès-verbal (PDF)</x-ui.bouton>
                    @can('conseils.exporter')
                        <x-ui.bouton variante="secondaire" :href="route('conseils.pv.excel', $conseil->id)">Procès-verbal (Excel)</x-ui.bouton>
                    @endcan
                    <x-ui.bouton variante="secondaire" :href="route('bulletins.classe', $conseil->id)" target="_blank">Bulletins de la classe</x-ui.bouton>
                    @if ($conseil->annuels_chemin)
                        <x-ui.bouton variante="secondaire" :href="route('bulletins.classe', ['conseil' => $conseil->id, 'annuels' => 1])" target="_blank">Bulletins annuels</x-ui.bouton>
                    @endif
                    @if ($conseil->statut->value === 'valide' || ($retenus !== [] && $conseil->statut->value !== 'termine'))
                        <x-ui.confirmation titre="Publier les bulletins de la {{ $conseil->classe->nom }} ?" confirmer="Publier" action="publier">
                            <x-slot:declencheur><x-ui.bouton>Publier</x-ui.bouton></x-slot:declencheur>
                            Les bulletins deviennent visibles pour les familles, sur le portail.
                        </x-ui.confirmation>
                    @endif
                @endif
            </x-slot:actions>
            @if ($bulletins->isNotEmpty())
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Rang</th><th>Élève</th><th class="text-right">Moyenne</th><th>Distinction</th><th>Sanctions</th><th>Version</th><th class="w-px"></th></tr></thead>
                        <tbody>
                            @foreach ($bulletins->sortBy(fn ($b) => [$b->non_classe ? 1 : 0, $b->rang ?? PHP_INT_MAX]) as $bulletin)
                                @php($c = $bulletin->donnees['contenu'])
                                <tr wire:key="bulletin-{{ $bulletin->id }}">
                                    <td class="whitespace-nowrap">{{ $c['non_classe'] ? 'Non classé' : $c['rang'] }}</td>
                                    <td class="font-medium">{{ $c['eleve']['nom'] }}</td>
                                    <td class="text-right font-semibold tabular-nums">{{ $c['moyenne'] ?? 'NC' }}</td>
                                    <td>{{ $c['distinction'] ?? '' }}</td>
                                    <td>{{ implode(' · ', array_filter([$c['sanction_travail'], $c['sanction_conduite']])) }}</td>
                                    <td>
                                        @if ($bulletin->version > 1)<x-ui.etiquette ton="attention">Rectificatif v{{ $bulletin->version }}</x-ui.etiquette>@else v1 @endif
                                        @isset($retenus[$bulletin->inscription_id])<x-ui.etiquette ton="erreur">Retenu (impayé)</x-ui.etiquette>@endisset
                                    </td>
                                    <td><x-ui.bouton variante="discret" :href="route('bulletins.pdf', $bulletin->id)" target="_blank">Bulletin</x-ui.bouton></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>
    @endif

    @if ($panneau === 'reporter' && $eleveReport)
        <x-ui.panneau-lateral titre="Reporter une moyenne">
            <form id="form-report" wire:submit="reporter" class="flex flex-col gap-5">
                <p class="text-courant text-texte-2">{{ $eleveReport->eleve->nom }} {{ $eleveReport->eleve->prenoms }} est arrivé(e) en cours d’année : sa moyenne générale de l’établissement d’origine compte dans sa moyenne annuelle, marquée « reportée » (D9).</p>
                @error('report')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.selecteur libelle="Période" nom="report.periode_id" wire:model="report.periode_id">
                    <option value="">Choisir…</option>
                    @foreach ($annuels['periodes'] ?? [] as $p)
                        <option value="{{ $p->id }}">{{ $p->libelle }}</option>
                    @endforeach
                </x-ui.selecteur>
                <x-ui.champ libelle="Moyenne générale" nom="report.moyenne" inputmode="decimal" wire:model="report.moyenne" aide="Sur 20, telle qu’imprimée sur le bulletin d’origine." />
                <x-ui.champ libelle="Établissement d’origine" nom="report.etablissement" wire:model="report.etablissement" />
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-report" chargement="reporter">Reporter</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @elseif ($panneau === 'rouvrir')
        <x-ui.panneau-lateral titre="Rouvrir le conseil">
            <form id="form-rouvrir" wire:submit="rouvrir" class="flex flex-col gap-5">
                <p class="text-courant text-texte-2">Les notes et la grille de la classe redeviennent modifiables. À la prochaine validation, seuls les bulletins qui changent sont refaits, en version rectificative portant ce motif ; les autres restent tels quels.</p>
                <x-ui.champ libelle="Motif" nom="motif" wire:model="motif" aide="Par exemple : note de mathématiques mal reportée." />
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-rouvrir" chargement="rouvrir">Rouvrir</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
