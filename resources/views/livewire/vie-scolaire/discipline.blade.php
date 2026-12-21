<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Discipline" :sous-titre="$voit ? 'Sanctions, propositions des enseignants, élèves à risque et conseils de discipline.' : 'Vos propositions de sanction, transmises à la vie scolaire.'">
        <x-slot:actions>
            @if ($prononce)
                <x-ui.bouton variante="secondaire" wire:click="ouvrirConvocation">Convoquer un conseil</x-ui.bouton>
                <x-ui.bouton wire:click="ouvrirSanction">Prononcer une sanction</x-ui.bouton>
            @else
                <x-ui.bouton wire:click="ouvrirSanction">Proposer une sanction</x-ui.bouton>
            @endif
        </x-slot:actions>
    </x-ui.en-tete>

    @if ($voit)
        <nav aria-label="Sections de la discipline" class="-mx-4 flex gap-1 overflow-x-auto border-b border-trait px-4 [scrollbar-width:none] md:mx-0 md:flex-wrap md:px-0">
            @foreach (['sanctions' => 'Sanctions', 'propositions' => 'Propositions'.($nombrePropositions > 0 ? ' ('.$nombrePropositions.')' : ''), 'risque' => 'Élèves à risque', 'conseils' => 'Conseils de discipline'] as $cle => $libelle)
                <button type="button" wire:click="choisirOnglet('{{ $cle }}')" @if ($onglet === $cle) aria-current="page" @endif
                    class="-mb-px shrink-0 border-b-2 px-3 py-2.5 whitespace-nowrap text-courant {{ $onglet === $cle ? 'border-encre-600 font-semibold text-encre-700' : 'border-transparent font-medium text-texte-2 hover:text-texte' }}">{{ $libelle }}</button>
            @endforeach
        </nav>
    @endif

    @if (! $annee)
        <x-ui.panneau><x-ui.etat-vide titre="Aucune année active" texte="La discipline suit l’année active." /></x-ui.panneau>
    @elseif ($onglet === 'sanctions')
        <x-ui.panneau :titre="$voit ? 'Sanctions de l’année' : 'Mes propositions'">
            @if ($sanctions->isEmpty())
                <x-ui.etat-vide titre="Aucune sanction" :texte="$voit ? 'Aucune sanction cette année.' : 'Vous n’avez proposé aucune sanction cette année.'" />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Faits</th><th>Élève</th><th>Classe</th><th>Sanction</th><th>Motif</th><th>État</th><th class="w-px"></th></tr></thead>
                        <tbody>
                            @foreach ($sanctions as $s)
                                <tr wire:key="sanction-{{ $s->id }}">
                                    <td class="whitespace-nowrap tabular-nums">{{ $s->date_faits->format('d/m/Y') }}</td>
                                    <td class="font-medium">@if ($voit)<a href="{{ route('eleves.fiche', $s->inscription->eleve_id) }}" wire:navigate>{{ $s->inscription->eleve->nom }} {{ $s->inscription->eleve->prenoms }}</a>@else{{ $s->inscription->eleve->nom }} {{ $s->inscription->eleve->prenoms }}@endif</td>
                                    <td>{{ $s->inscription->classe->nom }}</td>
                                    <td>{{ $s->intitule() }}</td>
                                    <td class="text-sm">{{ $s->motifDisciplinaire->libelle }}@if ($s->motif_annulation)<span class="block text-texte-2">{{ $s->motif_annulation }}</span>@endif</td>
                                    <td><x-ui.etiquette :ton="$s->statut->ton()">{{ $s->statut->libelle() }}</x-ui.etiquette></td>
                                    <td class="whitespace-nowrap">
                                        @if ($voit && $s->statut->value === 'prononcee')
                                            <x-ui.bouton variante="discret" class="h-8 px-2.5" :href="route('discipline.courrier', $s->id)" target="_blank">Courrier</x-ui.bouton>
                                            @if ($prononce && $s->type->code !== 'EXD')
                                                <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ouvrirRaison('annuler', {{ $s->id }})">Annuler</x-ui.bouton>
                                            @endif
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>
    @elseif ($onglet === 'propositions')
        <x-ui.panneau titre="Propositions des enseignants">
            @if ($propositions->isEmpty())
                <x-ui.etat-vide titre="Aucune proposition" texte="Les sanctions proposées par les enseignants apparaissent ici." />
            @else
                <ul class="flex flex-col divide-y divide-trait">
                    @foreach ($propositions as $p)
                        <li wire:key="proposition-{{ $p->id }}" class="flex flex-wrap items-center justify-between gap-3 px-5 py-3">
                            <span class="text-courant">
                                <span class="font-semibold">{{ $p->inscription->eleve->nom }} {{ $p->inscription->eleve->prenoms }}</span> · {{ $p->inscription->classe->nom }}
                                <span class="block text-sm text-texte-2">{{ $p->type->libelle }} · {{ $p->motifDisciplinaire->libelle }} · faits du {{ $p->date_faits->format('d/m/Y') }} · proposée par {{ $p->proposant?->name }}</span>
                                @if ($p->description)<span class="block text-sm">{{ $p->description }}</span>@endif
                            </span>
                            @if ($prononce)
                                <span class="flex gap-2">
                                    <x-ui.bouton variante="discret" wire:click="ouvrirRaison('ecarter', {{ $p->id }})">Écarter</x-ui.bouton>
                                    <x-ui.bouton variante="secondaire" wire:click="reprendre({{ $p->id }})">Prononcer</x-ui.bouton>
                                </span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.panneau>
    @elseif ($onglet === 'risque')
        <x-ui.panneau titre="Élèves à risque">
            <p class="px-5 pb-3 text-sm text-texte-2">Depuis la rentrée, dès {{ $seuils['heures'] }} h d’absence non justifiée, {{ $seuils['retards'] }} retards ou {{ $seuils['sanctions'] }} sanctions. Les seuils se règlent dans Paramètres › Vie scolaire.</p>
            @if ($risque === [])
                <x-ui.etat-vide titre="Aucun élève à risque" texte="Aucun élève n’atteint les seuils réglés." />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Élève</th><th>Classe</th><th class="text-right">Abs. non just.</th><th class="text-right">Retards</th><th class="text-right">Sanctions</th><th>Alerte</th><th class="w-px"></th></tr></thead>
                        <tbody>
                            @foreach ($risque as $ligne)
                                <tr wire:key="risque-{{ $ligne['inscription']->id }}">
                                    <td class="font-medium"><a href="{{ route('eleves.fiche', $ligne['inscription']->eleve_id) }}" wire:navigate>{{ $ligne['inscription']->eleve->nom }} {{ $ligne['inscription']->eleve->prenoms }}</a></td>
                                    <td>{{ $ligne['inscription']->classe->nom }}</td>
                                    <td class="text-right tabular-nums">{{ \App\Domaine\VieScolaire\Services\Absences::heures($ligne['minutes_non_justifiees']) }}</td>
                                    <td class="text-right tabular-nums">{{ $ligne['retards'] }}</td>
                                    <td class="text-right tabular-nums">{{ $ligne['sanctions'] }}</td>
                                    <td class="text-sm">{{ implode(' · ', $ligne['raisons']) }}</td>
                                    <td class="whitespace-nowrap">
                                        @if ($prononce)
                                            <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ouvrirSanction({{ $ligne['inscription']->id }})">Sanction</x-ui.bouton>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>
    @else
        <x-ui.panneau titre="Conseils de discipline">
            @if ($conseils->isEmpty())
                <x-ui.etat-vide titre="Aucun conseil" texte="Aucun conseil de discipline cette année." />
            @else
                <ul class="flex flex-col divide-y divide-trait">
                    @foreach ($conseils as $c)
                        <li wire:key="conseil-{{ $c->id }}" class="flex flex-wrap items-center justify-between gap-3 px-5 py-3">
                            <span class="text-courant">
                                <span class="font-semibold">{{ $c->inscription->eleve->nom }} {{ $c->inscription->eleve->prenoms }}</span> · {{ $c->inscription->classe->nom }}
                                <span class="block text-sm text-texte-2">Séance du {{ $c->date_seance->format('d/m/Y à H:i') }} · {{ $c->motifDisciplinaire->libelle }}{{ $c->sanction ? ' · '.$c->sanction->intitule().' ('.mb_strtolower($c->sanction->statut->libelle()).')' : '' }}</span>
                            </span>
                            <span class="flex flex-wrap items-center gap-2">
                                <x-ui.etiquette :ton="$c->statut->value === 'convoque' ? 'attention' : 'neutre'">{{ $c->statut->libelle() }}</x-ui.etiquette>
                                <x-ui.bouton variante="discret" class="h-8 px-2.5" :href="route('discipline.convocation', $c->id)" target="_blank">Convocation</x-ui.bouton>
                                @if ($prononce && $c->statut->value === 'convoque')
                                    <x-ui.bouton-whatsapp cas="convocation" :id="$c->id" compact />
                                @endif
                                @if ($c->statut->value === 'tenu')
                                    <x-ui.bouton variante="discret" class="h-8 px-2.5" :href="route('discipline.proces-verbal', $c->id)" target="_blank">Procès-verbal</x-ui.bouton>
                                @endif
                                @if ($prononce && $c->statut->value === 'convoque')
                                    <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ouvrirRaison('annuler_conseil', {{ $c->id }})">Annuler</x-ui.bouton>
                                    <x-ui.bouton variante="secondaire" class="h-8 px-2.5" wire:click="ouvrirDecision({{ $c->id }})">Décision</x-ui.bouton>
                                @endif
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.panneau>
    @endif

    @if ($panneau === 'sanction' || $panneau === 'convoquer')
        <x-ui.panneau-lateral :titre="$panneau === 'convoquer' ? 'Convoquer le conseil de discipline' : ($prononce ? 'Prononcer une sanction' : 'Proposer une sanction')">
            <form id="form-discipline" wire:submit="{{ $panneau === 'convoquer' ? 'convoquer' : 'enregistrerSanction' }}" class="flex flex-col gap-5">
                @error('sanction')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                @error('convocation')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                @if ($eleveChoisi)
                    <div class="flex items-center justify-between gap-3 rounded-champ border border-trait px-4 py-2">
                        <span class="text-courant"><span class="font-semibold">{{ $eleveChoisi->eleve->nom }} {{ $eleveChoisi->eleve->prenoms }}</span> · {{ $eleveChoisi->classe->nom }}</span>
                        @unless ($propositionId)<x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="$set('inscriptionId', null)">Changer</x-ui.bouton>@endunless
                    </div>
                @else
                    <x-ui.champ libelle="Élève (nom ou matricule)" nom="recherche" wire:model.live.debounce.300ms="recherche" autocomplete="off" />
                    @foreach ($trouves as $trouve)
                        <button type="button" wire:key="choix-{{ $trouve->id }}" wire:click="choisirEleve({{ $trouve->id }})" class="rounded-champ border border-trait px-4 py-2 text-left text-courant hover:bg-fond">
                            <span class="font-semibold">{{ $trouve->eleve->nom }} {{ $trouve->eleve->prenoms }}</span> · {{ $trouve->classe->nom }} · {{ $trouve->eleve->matricule }}
                        </button>
                    @endforeach
                @endif

                @if ($panneau === 'sanction')
                    <x-ui.selecteur libelle="Sanction" nom="sanction.type_sanction_id" wire:model.live="sanction.type_sanction_id">
                        @foreach ($types as $type)
                            <option value="{{ $type->id }}">{{ $type->libelle }}{{ $type->validation_direction && $prononce ? ' (validée par le directeur)' : '' }}</option>
                        @endforeach
                    </x-ui.selecteur>
                    <x-ui.selecteur libelle="Motif" nom="sanction.motif_disciplinaire_id" wire:model="sanction.motif_disciplinaire_id">
                        @foreach ($motifs as $motif)
                            <option value="{{ $motif->id }}">{{ $motif->libelle }}</option>
                        @endforeach
                    </x-ui.selecteur>
                    <x-ui.champ libelle="Date des faits" nom="sanction.date_faits" type="date" wire:model="sanction.date_faits" />
                    @if ($prononce && (int) ($sanction['type_sanction_id'] ?? 0) === $exclusionTemporaire)
                        <div class="grid grid-cols-2 gap-4">
                            <x-ui.champ libelle="Exclu(e) du" nom="sanction.date_debut" type="date" wire:model="sanction.date_debut" />
                            <x-ui.champ libelle="Au (inclus)" nom="sanction.date_fin" type="date" wire:model="sanction.date_fin" />
                        </div>
                    @endif
                    <div class="flex flex-col gap-1.5">
                        <label for="sanction-description" class="text-sm font-semibold">Ce qui s’est passé <span class="font-normal text-texte-2">(facultatif)</span></label>
                        <textarea id="sanction-description" wire:model="sanction.description" rows="4" class="rounded-champ border border-trait-fort px-3 py-2 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                    </div>
                    @if ($prononce)<p class="text-sm text-texte-2">Le parent est prévenu par message ; le courrier s’imprime depuis la liste.</p>@endif
                @else
                    <x-ui.selecteur libelle="Motif" nom="convocation.motif_disciplinaire_id" wire:model="convocation.motif_disciplinaire_id">
                        @foreach ($motifs as $motif)
                            <option value="{{ $motif->id }}">{{ $motif->libelle }}</option>
                        @endforeach
                    </x-ui.selecteur>
                    <div class="flex flex-col gap-1.5">
                        <label for="convocation-faits" class="text-sm font-semibold">Faits reprochés</label>
                        <textarea id="convocation-faits" wire:model="convocation.faits" rows="4" class="rounded-champ border border-trait-fort px-3 py-2 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <x-ui.champ libelle="Date de la séance" nom="convocation.date" type="date" wire:model="convocation.date" />
                        <x-ui.champ libelle="Heure" nom="convocation.heure" type="time" wire:model="convocation.heure" />
                    </div>
                    @include('livewire.vie-scolaire.partiels.membres')
                @endif
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-discipline" :chargement="$panneau === 'convoquer' ? 'convoquer' : 'enregistrerSanction'">{{ $panneau === 'convoquer' ? 'Convoquer' : ($prononce ? 'Prononcer' : 'Proposer') }}</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @elseif ($panneau === 'tenir')
        <x-ui.panneau-lateral titre="Décision du conseil de discipline">
            <form id="form-decision" wire:submit="tenir" class="flex flex-col gap-5">
                @error('decision')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <div class="flex flex-col gap-1.5">
                    <label for="decision" class="text-sm font-semibold">Décision et motivation</label>
                    <textarea id="decision" wire:model="decision" rows="5" class="rounded-champ border border-trait-fort px-3 py-2 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                </div>
                <label class="flex items-center gap-2.5 text-courant"><input type="checkbox" wire:model.live="avecSanction" class="size-[18px] accent-encre-600"> Le conseil prononce une sanction</label>
                @if ($avecSanction)
                    <x-ui.selecteur libelle="Sanction" nom="sanctionConseil.type_sanction_id" wire:model.live="sanctionConseil.type_sanction_id">
                        @foreach ($typesConseil as $type)
                            <option value="{{ $type->id }}">{{ $type->libelle }}</option>
                        @endforeach
                    </x-ui.selecteur>
                    @if ((int) ($sanctionConseil['type_sanction_id'] ?? 0) === $exclusionTemporaire)
                        <div class="grid grid-cols-2 gap-4">
                            <x-ui.champ libelle="Exclu(e) du" nom="sanctionConseil.date_debut" type="date" wire:model="sanctionConseil.date_debut" />
                            <x-ui.champ libelle="Au (inclus)" nom="sanctionConseil.date_fin" type="date" wire:model="sanctionConseil.date_fin" />
                        </div>
                    @endif
                    <p class="text-sm text-texte-2">Une exclusion prend effet après la validation du directeur ; l’exclusion définitive enregistre alors le départ de l’élève.</p>
                @endif
                @include('livewire.vie-scolaire.partiels.membres', ['titreMembres' => 'Membres présents', 'aideMembres' => 'La liste reprend les convoqués : retirez les absents, ajoutez une personne présente qui n’était pas convoquée.'])
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-decision" chargement="tenir">Enregistrer la décision</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @elseif (in_array($panneau, ['ecarter', 'annuler', 'annuler_conseil'], true))
        <x-ui.panneau-lateral :titre="['ecarter' => 'Écarter la proposition', 'annuler' => 'Annuler la sanction', 'annuler_conseil' => 'Annuler le conseil'][$panneau]">
            <form id="form-raison" wire:submit="confirmerRaison" class="flex flex-col gap-5">
                @error('raison')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <div class="flex flex-col gap-1.5">
                    <label for="raison" class="text-sm font-semibold">Motif</label>
                    <textarea id="raison" wire:model="raison" rows="3" class="rounded-champ border border-trait-fort px-3 py-2 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                </div>
                @if ($panneau === 'annuler')<p class="text-sm text-texte-2">Les heures d’exclusion redeviennent des absences à justifier.</p>@endif
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Retour</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-raison" chargement="confirmerRaison">Confirmer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
