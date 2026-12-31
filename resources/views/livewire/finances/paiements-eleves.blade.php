@php
    use App\Domaine\Finances\Services\SuiviPaiements;
    use App\Domaine\Socle\Support\Montant;
    use App\Livewire\Finances\PaiementsEleves;
    $pastille = fn (bool $choisie) => 'inline-flex h-10 items-center gap-2 rounded-full border px-4 text-courant font-semibold '.($choisie ? 'border-encre-600 bg-encre-600 text-white' : 'border-trait-fort bg-white text-texte hover:border-texte-3 hover:bg-survol');
    $liste = $enDettes ? 'arrieres' : 'echeanciers';
    // Liste des contrôles, une page par classe (17/12/2026).
    $parametresListe = array_filter(['rapport' => 'debiteurs', 'classe' => $classe, 'frais' => $frais]);
    $paye = $totaux['total'] > 0 ? (int) floor(100 * $totaux['regle'] / $totaux['total']) : 0;
    $peutRelancer = auth()->user()?->can('impayes.relancer');
    $rapports = auth()->user()?->can('rapports.finances');
    $exports = auth()->user()?->can('exports.finances');
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Paiements des élèves" sous-titre="Qui a payé, qui est en retard, et qui doit encore de l’argent.">
        <x-slot:actions>
            @if (($rapports || $exports) && $annee)
                <x-ui.menu libelle="Imprimer ou exporter" icone="imprimer">
                    @if ($exports)
                        <x-ui.menu-lien :href="route($liste.'.pdf', $exportParametres)" target="_blank">Cette liste, en PDF</x-ui.menu-lien>
                        <x-ui.menu-lien :href="route($liste.'.excel', $exportParametres)">Cette liste, en Excel</x-ui.menu-lien>
                    @endif
                    @if ($rapports)
                        <x-ui.menu-lien :href="route('rapports.imprimer', $parametresListe)" target="_blank" detail="Une page par classe">Élèves qui doivent, à imprimer</x-ui.menu-lien>
                    @endif
                    @if ($exports)
                        <x-ui.menu-lien :href="route('rapports.export', $parametresListe)" detail="Une feuille par classe">Élèves qui doivent, en Excel</x-ui.menu-lien>
                    @endif
                </x-ui.menu>
            @endif
        </x-slot:actions>
    </x-ui.en-tete>

    @if (! $annee)
        <x-ui.panneau><x-ui.etat-vide titre="Aucune année scolaire" texte="Créez d’abord l’année dans Paramètres › Années scolaires." /></x-ui.panneau>
    @else
        {{-- Le chiffre qui compte, et ce qu'on peut faire tout de suite. --}}
        <section aria-label="Résumé" class="flex flex-col gap-5 rounded-panneau border border-trait bg-white p-5 shadow-pose">
            <div class="flex flex-wrap items-end justify-between gap-x-10 gap-y-4">
                @foreach ($enDettes
                    ? [['Dettes d’avant et des élèves partis', $totalDettes['reste'], false], ['Dont élèves inscrits', $totalDettes['inscrits'], false], ['Dont partis ou non réinscrits', $totalDettes['partis'], false]]
                    : [['Il reste à encaisser', $totaux['reste'], false], ['Dont en retard', $totaux['echu'], $totaux['echu'] > 0]] as [$libelle, $valeur, $alerte])
                    <p class="flex flex-col gap-1">
                        <span class="text-courant text-texte-2">{{ $libelle }}</span>
                        <span class="text-chiffre font-semibold whitespace-nowrap tabular-nums {{ $alerte ? 'text-attention' : '' }}">{{ Montant::formater($valeur) }}</span>
                    </p>
                @endforeach
                <div class="sm:ml-auto">
                    @if ($peutRelancer && $nombreARelancer > 0)
                        <x-ui.bouton icone="envoyer" wire:click="relancerTous" chargement="relancerTous">{{ $nombreARelancer > 1 ? 'Relancer les '.number_format($nombreARelancer, 0, ',', ' ').' familles' : 'Relancer la famille' }}{{ $enDettes ? '' : ' en retard' }}</x-ui.bouton>
                    @endif
                </div>
            </div>
            @if (! $enDettes && $totaux['total'] > 0)
                <div class="flex flex-col gap-1.5">
                    <x-ui.jauge :valeur="$paye" hauteur="h-3" ton="succes" />
                    <p class="text-courant text-texte-2"><strong class="text-texte">{{ $paye }} %</strong> déjà payés : {{ Montant::formater($totaux['regle']) }} sur {{ Montant::formater($totaux['total']) }}</p>
                </div>
            @endif
        </section>

        <section aria-label="Liste des élèves" x-data="{ plus: @js($filtresCaches > 0) }" class="rounded-panneau border border-trait bg-white shadow-pose">
            <div class="flex flex-col gap-4 p-5">
                <div role="group" aria-label="Situation" class="flex flex-wrap gap-2">
                    @foreach (PaiementsEleves::VUES as $cle => $libelle)
                        <button type="button" wire:key="vue-{{ $cle }}" wire:click="choisirVue('{{ $cle }}')" aria-pressed="{{ $vue === $cle ? 'true' : 'false' }}" class="{{ $pastille($vue === $cle) }}">{{ $libelle }} <span class="font-normal tabular-nums">{{ number_format($compteurs[$cle], 0, ',', ' ') }}</span></button>
                    @endforeach
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <input type="search" wire:model.live.debounce.250ms="recherche" placeholder="Nom, matricule ou téléphone" aria-label="Chercher un élève"
                        class="h-10 min-w-0 flex-1 basis-60 rounded-champ border border-trait-fort bg-white px-3 text-courant placeholder:text-texte-2 focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                    @if (! $enDettes)
                        <select wire:model.live="classe" aria-label="Classe" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                            <option value="">Toutes les classes</option>
                            @foreach ($classes as $choix)<option value="{{ $choix->id }}">{{ $choix->nom }}</option>@endforeach
                        </select>
                    @endif
                    <x-ui.bouton variante="secondaire" icone="filtre" x-on:click="plus = ! plus" x-bind:aria-expanded="plus.toString()"><span x-text="plus ? 'Moins de filtres' : 'Plus de filtres'">Plus de filtres</span></x-ui.bouton>
                    @if ($filtre)<x-ui.bouton variante="discret" wire:click="effacerFiltres">Effacer les filtres</x-ui.bouton>@endif
                </div>
                <div x-show="plus" x-cloak class="grid grid-cols-4 gap-4 max-lg:grid-cols-2 max-sm:grid-cols-1">
                    @if ($enDettes)
                        <x-ui.selecteur libelle="Année de la dette" nom="origine" wire:model.live="origine">
                            <option value="">Toutes les années</option>
                            @foreach ($annees->where('date_debut', '<=', $active?->date_debut) as $choix)<option value="{{ $choix->id }}">{{ $choix->libelle }}{{ $choix->id === $active?->id ? ' (élèves partis)' : '' }}</option>@endforeach
                        </x-ui.selecteur>
                    @else
                        <x-ui.selecteur libelle="Année scolaire" nom="anneeId" wire:model.live="anneeId">
                            @foreach ($annees as $choix)<option value="{{ $choix->id }}">{{ $choix->libelle }}</option>@endforeach
                        </x-ui.selecteur>
                        <x-ui.selecteur libelle="Niveau" nom="niveau" wire:model.live="niveau">
                            <option value="">Tous les niveaux</option>
                            @foreach ($niveaux as $choix)<option value="{{ $choix->id }}">{{ $choix->libelle }}</option>@endforeach
                        </x-ui.selecteur>
                        <x-ui.selecteur libelle="Frais" nom="frais" wire:model.live="frais">
                            <option value="">Tous les frais</option>
                            @foreach ($types as $choix)<option value="{{ $choix->id }}">{{ $choix->libelle }}</option>@endforeach
                        </x-ui.selecteur>
                    @endif
                    <x-ui.selecteur libelle="Élèves" nom="inscrit" wire:model.live="inscrit">
                        <option value="">Inscrits et partis</option>
                        @foreach (SuiviPaiements::INSCRITS as $cle => $libelle)<option value="{{ $cle }}">{{ $libelle }}</option>@endforeach
                    </x-ui.selecteur>
                    @if ($enDettes)
                        <x-ui.selecteur libelle="Paiement" nom="paiement" wire:model.live="paiement">
                            <option value="">Payé en partie ou rien payé</option>
                            @foreach (SuiviPaiements::PAIEMENTS as $cle => $libelle)<option value="{{ $cle }}">{{ $libelle }}</option>@endforeach
                        </x-ui.selecteur>
                        <x-ui.selecteur libelle="Doit depuis" nom="anciennete" wire:model.live="anciennete">
                            <option value="">Peu importe</option>
                            @foreach (SuiviPaiements::ANCIENNETES as $cle => $libelle)<option value="{{ $cle }}">{{ $libelle }}</option>@endforeach
                        </x-ui.selecteur>
                    @else
                        <x-ui.selecteur libelle="En retard depuis" nom="retard" wire:model.live="retard">
                            <option value="">Peu importe</option>
                            @foreach (SuiviPaiements::RETARDS as $cle => $libelle)<option value="{{ $cle }}">{{ $libelle }}</option>@endforeach
                        </x-ui.selecteur>
                        <x-ui.champ libelle="À payer à partir du" nom="du" type="date" wire:model.live="du" />
                        <x-ui.champ libelle="Jusqu’au" nom="au" type="date" wire:model.live="au" />
                    @endif
                </div>
                @if (! $enDettes && ($frais || $du !== '' || $au !== ''))
                    <p class="text-sm text-texte-2">Les montants comptent seulement {{ $frais ? '« '.$types->firstWhere('id', $frais)?->libelle.' »' : 'les tranches de ces dates' }}{{ $frais && ($du !== '' || $au !== '') ? ', aux dates choisies' : '' }}.@if ($peutRelancer) La relance rappelle tout ce que la famille doit déjà.@endif</p>
                @endif
                @error('selection')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
            </div>

            @if ($lignes === [])
                @if ($filtre)
                    <x-ui.etat-vide titre="Aucun élève ne correspond" texte="Changez la recherche ou les filtres." />
                @elseif ($enDettes)
                    <x-ui.etat-vide titre="Aucune dette" texte="Personne ne doit d’argent sur une année passée, et aucun élève parti n’a de dette." />
                @elseif ($vue === 'en_retard')
                    <x-ui.etat-vide titre="Personne n’est en retard" texte="Tous les élèves ont payé ce qu’ils devaient à ce jour." />
                @else
                    <x-ui.etat-vide titre="Aucun élève ici" texte="Les frais d’un élève sont créés à son inscription, d’après les prix de Frais de scolarité." />
                @endif
            @else
                <div data-cases x-data>
                    @if ($peutRelancer && $relancables !== [])
                        <div class="flex min-h-14 flex-wrap items-center gap-x-4 gap-y-2 border-t border-trait bg-fond px-5 py-2 text-courant">
                            <x-ui.tout-cocher variante="case" :nombre="count($lignes)" />
                            <span x-text="$wire.inscriptionsSelectionnees.length ? $wire.inscriptionsSelectionnees.length + ' élève' + ($wire.inscriptionsSelectionnees.length > 1 ? 's cochés' : ' coché') : 'Cochez des élèves pour ne relancer que ces familles.'" class="min-w-0 flex-1 text-texte-2">Cochez des élèves pour ne relancer que ces familles.</span>
                            <span x-show="$wire.inscriptionsSelectionnees.length" x-cloak class="flex flex-wrap gap-2">
                                <x-ui.bouton wire:click="previsualiser" chargement="previsualiser">Relancer par e-mail</x-ui.bouton>
                                <x-ui.bouton variante="secondaire" icone="imprimer" wire:click="telechargerLettres" chargement="telechargerLettres">Lettres à imprimer</x-ui.bouton>
                            </span>
                        </div>
                    @endif
                    <ul class="divide-y divide-trait border-t border-trait">
                        @foreach ($lignes as $ligne)
                            @php
                                $eleve = $enDettes ? $ligne['eleve'] : $ligne['inscription']->eleve;
                                $nom = $eleve->nomComplet();
                                $aPayer = $enDettes ? $ligne['annees'][0]['inscription_id'] : $ligne['inscription']->id;
                                $aRelancer = $enDettes ? ($actuelles[$eleve->id] ?? null) : $ligne['inscription']->id;
                                $aRelancer = $aRelancer !== null && isset($relancables[$aRelancer]) ? $aRelancer : null;
                                $estOuverte = ! $enDettes && $ouverte === $ligne['inscription']->id;
                            @endphp
                            <li wire:key="paiement-{{ $enDettes ? 'd'.$eleve->id : $ligne['inscription']->id }}">
                                <div class="flex flex-wrap items-center gap-x-5 gap-y-3 px-5 py-3.5 text-courant">
                                    @if ($peutRelancer && $relancables !== [])
                                        <span class="flex size-5 items-center">
                                            @if ($aRelancer)<input type="checkbox" wire:model="inscriptionsSelectionnees" value="{{ $aRelancer }}" aria-label="Choisir {{ $nom }}" class="size-[18px] accent-encre-600">@endif
                                        </span>
                                    @endif
                                    <div class="min-w-0 flex-1 basis-52">
                                        <span class="block font-semibold">
                                            @can('eleves.voir')
                                                <a href="{{ route('eleves.fiche', ['eleve' => $eleve->id, 'section' => 'finances']) }}" wire:navigate class="text-texte no-underline hover:text-encre-700 hover:underline">{{ $nom }}</a>
                                            @else
                                                {{ $nom }}
                                            @endcan
                                        </span>
                                        <span class="block text-sm text-texte-2">
                                            @if ($enDettes)
                                                {{ $ligne['situation'] }}@if ($ligne['telephone']) · <span class="whitespace-nowrap">{{ $ligne['telephone'] }}</span>@endif
                                            @else
                                                {{ $ligne['inscription']->classe->nom }} · {{ $eleve->matricule }}@if ($ligne['inscription']->etat->value === 'partie') · <span class="font-semibold text-attention">Parti</span>@endif
                                            @endif
                                        </span>
                                    </div>
                                    <div class="min-w-0 flex-1 basis-52">
                                        @if ($enDettes)
                                            @foreach ($ligne['annees'] as $due)
                                                <span wire:key="dette-{{ $due['inscription_id'] }}" class="block text-sm tabular-nums"><span class="font-semibold">{{ $due['annee'] }}</span> : {{ Montant::formater($due['regle'], false) }} payés sur {{ Montant::formater($due['total']) }}
                                                    @can('finances.voir')<a href="{{ route('finances.releve', $due['inscription_id']) }}" target="_blank" class="ml-1 font-semibold text-encre-700 hover:underline" aria-label="Relevé {{ $due['annee'] }} de {{ $nom }}">Relevé</a>@endcan</span>
                                            @endforeach
                                        @else
                                            <x-ui.jauge :valeur="$ligne['regle']" :max="max(1, $ligne['total'])" hauteur="h-2" :ton="$ligne['situation'] === 'en_retard' ? 'ocre' : 'succes'" />
                                            <span class="mt-1 block text-sm text-texte-2 tabular-nums">{{ Montant::formater($ligne['regle'], false) }} payés sur {{ Montant::formater($ligne['total']) }}</span>
                                        @endif
                                    </div>
                                    <div class="basis-44 text-right max-sm:basis-full max-sm:text-left">
                                        @if ($ligne['reste'] < 1)
                                            <span class="font-semibold text-succes">Tout est payé</span>
                                        @else
                                            <span class="block font-semibold whitespace-nowrap tabular-nums">Reste {{ Montant::formater($ligne['reste']) }}</span>
                                            @if ($enDettes)
                                                <span class="block text-sm text-attention">depuis {{ SuiviPaiements::duree($ligne['depuis']) }}</span>
                                            @elseif ($ligne['echu'] > 0)
                                                <span class="block text-sm whitespace-nowrap text-attention tabular-nums">{{ $ligne['echu'] < $ligne['reste'] ? Montant::formater($ligne['echu']).' en retard' : 'En retard' }}{{ $ligne['prochaine']->isToday() ? ' aujourd’hui' : ' de '.SuiviPaiements::duree($ligne['prochaine']) }}</span>
                                            @elseif ($ligne['prochaine'])
                                                <span class="block text-sm whitespace-nowrap text-texte-2">À payer avant le {{ $ligne['prochaine']->translatedFormat('j F') }}</span>
                                            @endif
                                            @if (! $enDettes && $anciennes->has($eleve->id))<span class="block text-sm text-attention tabular-nums">et {{ Montant::formater((int) $anciennes->get($eleve->id)) }} d’années passées</span>@endif
                                        @endif
                                    </div>
                                    <div class="flex items-center justify-end gap-1 {{ $enDettes ? 'sm:basis-40' : 'sm:basis-64' }}">
                                        @if ($aRelancer)<x-ui.bouton-whatsapp cas="relance" :id="$aRelancer" icone-seule libelle="Rappel par WhatsApp à la famille de {{ $nom }}" />@endif
                                        @if ($peutEncaisser && $ligne['reste'] > 0)<x-ui.bouton variante="secondaire" :href="route('caisse', ['inscription' => $aPayer])" wire:navigate aria-label="Encaisser {{ $nom }}">Encaisser</x-ui.bouton>@endif
                                        @if (! $enDettes)<x-ui.bouton variante="discret" class="px-3" wire:click="basculer({{ $ligne['inscription']->id }})" aria-expanded="{{ $estOuverte ? 'true' : 'false' }}" aria-label="{{ $estOuverte ? 'Fermer le détail' : 'Détail' }} de {{ $nom }}">{{ $estOuverte ? 'Fermer' : 'Détail' }}</x-ui.bouton>@endif
                                    </div>
                                </div>
                                @if ($estOuverte)
                                    <div class="border-t border-trait-doux bg-fond px-5 py-3">
                                        <div class="overflow-x-auto">
                                            <table class="w-full text-sm">
                                                <thead><tr class="text-left text-texte-2"><th class="py-2 pe-3 font-medium">Frais</th><th class="px-3 py-2 font-medium">À payer avant le</th><th class="px-3 py-2 text-right font-medium">Prix</th><th class="px-3 py-2 text-right font-medium">Payé</th><th class="px-3 py-2 text-right font-medium">Reste</th><th class="px-3 py-2 font-medium">État</th></tr></thead>
                                                <tbody>
                                                    @foreach ($tranches as $tranche)
                                                        @php
                                                            $etat = SuiviPaiements::etatTranche($tranche);
                                                        @endphp
                                                        <tr wire:key="tranche-{{ $tranche->id }}" class="border-t border-trait-doux">
                                                            <td class="py-2 pe-3">{{ $tranche->obligation->libelle }}{{ $tranche->libelle !== $tranche->obligation->libelle ? ' · '.$tranche->libelle : '' }}</td>
                                                            <td class="px-3 py-2 tabular-nums {{ $etat === 'En retard' ? 'font-semibold text-attention' : '' }}">{{ $tranche->date_limite->format('d/m/Y') }}</td>
                                                            <td class="px-3 py-2 text-right tabular-nums">{{ Montant::formater($tranche->montant - $tranche->montant_annule, false) }}</td>
                                                            <td class="px-3 py-2 text-right tabular-nums">{{ $tranche->montant_regle > 0 ? Montant::formater($tranche->montant_regle, false) : '—' }}</td>
                                                            <td class="px-3 py-2 text-right tabular-nums">{{ Montant::formater($tranche->reste(), false) }}</td>
                                                            <td class="px-3 py-2 {{ $etat === 'En retard' ? 'text-attention' : 'text-texte-2' }}">{{ $etat }}</td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                        @can('finances.voir')
                                            <div class="pt-3"><x-ui.bouton variante="secondaire" icone="imprimer" :href="route('finances.releve', $ligne['inscription']->id)" target="_blank">Relevé de compte</x-ui.bouton></div>
                                        @endcan
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-trait px-5 py-3">
                    <span class="text-sm text-texte-2">{{ number_format($pagination->total(), 0, ',', ' ') }} élève{{ $pagination->total() > 1 ? 's' : '' }}</span>
                    {{ $pagination->links() }}
                </div>
            @endif
        </section>
    @endif

    @if ($previsualisation !== [] || $sansAdresse !== [])
        <x-ui.panneau-lateral titre="Aperçu des relances" fermer="annulerApercu">
            @error('envoi')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
            <div class="flex flex-col gap-4">
                @if ($sansAdresse !== [])
                    <section class="rounded-panneau border border-attention bg-attention-fond px-4 py-4">
                        <p class="font-semibold">{{ count($sansAdresse) }} famille{{ count($sansAdresse) > 1 ? 's' : '' }} sans adresse e-mail : relance par lettre</p>
                        @can('impayes.relancer')
                            <div class="mt-3"><x-ui.bouton variante="secondaire" wire:click="lettresSansAdresse" chargement="lettresSansAdresse">Lettres PDF de ces familles</x-ui.bouton></div>
                        @endcan
                        <p class="mt-3 text-courant">{{ implode(', ', $sansAdresse) }}</p>
                    </section>
                @endif
                @foreach ($previsualisation as $id => $apercu)
                    <article wire:key="apercu-relance-{{ $id }}" class="rounded-panneau border border-trait bg-fond px-4 py-4">
                        <p class="font-semibold">{{ $apercu['nom'] }} · {{ Montant::formater($apercu['montant']) }}</p>
                        <p class="mt-1 text-sm text-texte-2">E-mail à {{ $apercu['destinataire'] }} · doit depuis le {{ $apercu['date_limite'] }}</p>
                        <p class="mt-3 whitespace-pre-line text-courant">{{ $apercu['message'] }}</p>
                    </article>
                @endforeach
            </div>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="annulerApercu">Retour</x-ui.bouton>
                @if ($previsualisation !== [])
                    @can('impayes.relancer')
                    <x-ui.bouton wire:click="envoyer" chargement="envoyer">Envoyer {{ count($previsualisation) }} relance{{ count($previsualisation) > 1 ? 's' : '' }} par e-mail</x-ui.bouton>
                    @endcan
                @endif
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($relances->isNotEmpty())
        <details wire:ignore.self class="group rounded-panneau border border-trait bg-white shadow-pose">
            <summary class="flex min-h-12 cursor-pointer list-none items-center justify-between gap-3 px-5 text-courant font-semibold [&::-webkit-details-marker]:hidden">Dernières relances<x-ui.icone nom="chevron-bas" taille="size-4" class="text-texte-2 transition-transform group-open:rotate-180" /></summary>
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Date</th><th>Élève</th><th>Canal</th><th class="text-right">Montant lors de la relance</th><th>Enregistrée par</th><th>État du message</th></tr></thead>
                    <tbody>
                        @foreach ($relances as $relance)
                            <tr wire:key="historique-relance-{{ $relance->id }}">
                                <td class="whitespace-nowrap tabular-nums">{{ $relance->cree_le->format('d/m/Y H:i') }}</td>
                                <td>{{ $relance->inscription->eleve->nomComplet() }}</td>
                                <td>{{ $relance->canal->libelle() }}</td>
                                <td class="text-right tabular-nums">{{ Montant::formater($relance->montant_du) }}</td>
                                <td>{{ $relance->auteur->nomComplet() }}</td>
                                <td>{{ $relance->messageSortant?->statut ?? 'Enregistrée' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @endif
</div>
