<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Conseils de classe" aide="bulletins" sous-titre="Programmer, composer et convoquer chaque conseil, puis le tenir : les bulletins sont figés à sa clôture.">
        @if ($peutTenir || $recueil)
            <x-slot:actions>
                @if ($recueil)
                    <x-ui.bouton variante="secondaire" :href="$recueil" target="_blank">Procès-verbaux de la période (PDF)</x-ui.bouton>
                @endif
                @if ($peutTenir)
                    <x-ui.bouton variante="secondaire" :href="route('conseils.examens')" wire:navigate>Résultats d’examen</x-ui.bouton>
                @endif
            </x-slot:actions>
        @endif
    </x-ui.en-tete>

    @if (! $anneeChoisie || $periodes->isEmpty())
        <x-ui.panneau><x-ui.etat-vide titre="Aucune période" texte="Les périodes de l’année se règlent dans Paramètres › Années scolaires." /></x-ui.panneau>
    @else
        <div class="flex flex-wrap items-end gap-4">
            <div class="w-44">
                <x-ui.selecteur libelle="Année scolaire" nom="annee" wire:model.live="annee">
                    @foreach ($annees as $choix)<option value="{{ $choix->id }}">{{ $choix->libelle }}</option>@endforeach
                </x-ui.selecteur>
            </div>
            <div class="w-48">
                <x-ui.selecteur libelle="Période" nom="periode" wire:model.live="periode">
                    @foreach ($periodes as $choix)<option value="{{ $choix->id }}">{{ $choix->libelle }}</option>@endforeach
                </x-ui.selecteur>
            </div>
            <div class="w-48">
                <x-ui.selecteur libelle="Niveau" nom="niveau" wire:model.live="niveau">
                    <option value="">Tous les niveaux</option>
                    @foreach ($niveaux as $choixNiveau)<option value="{{ $choixNiveau->id }}">{{ $choixNiveau->libelle }}</option>@endforeach
                </x-ui.selecteur>
            </div>
            <div class="w-48">
                <x-ui.selecteur libelle="Statut" nom="statut" wire:model.live="statut">
                    <option value="">Tous</option>
                    <option value="a_programmer">À programmer</option>
                    @foreach ($statuts as $choixStatut)<option value="{{ $choixStatut->value }}">{{ $choixStatut->libelle() }}</option>@endforeach
                </x-ui.selecteur>
            </div>
        </div>

        <section aria-label="Tableau de bord" class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
            @foreach ([['À programmer', $compteurs['sans']], ['Programmés', $compteurs['programmes']], ['En préparation ou en cours', $compteurs['preparation']], ['En attente de validation', $compteurs['attente']], ['Validés', $compteurs['valides']]] as [$libelle, $nombre])
                {{-- Le chiffre en bas de la tuile : alignés d'une tuile à l'autre même quand le libellé tient sur deux lignes. --}}
                <div class="flex flex-col gap-1 rounded-panneau border border-trait bg-white px-4 py-3">
                    <span class="text-sm text-texte-2">{{ $libelle }}</span>
                    <span class="mt-auto text-chiffre font-semibold tabular-nums">{{ $nombre }}</span>
                </div>
            @endforeach
            <div class="flex flex-col gap-1 rounded-panneau border border-trait bg-white px-4 py-3">
                <span class="text-sm text-texte-2">Moyenne des classes · réussite</span>
                @if ($global['moyenne'] === null)
                    <span class="mt-auto text-chiffre font-semibold">—</span>
                    <span class="text-sm text-texte-2">aucun conseil validé</span>
                @else
                    <span class="mt-auto text-chiffre font-semibold tabular-nums">{{ \App\Domaine\Socle\Support\Nombre::virgule($global['moyenne']) }}<span class="text-courant font-normal text-texte-2"> · {{ \App\Domaine\Socle\Support\Nombre::pourcentage($global['taux']) }}</span></span>
                @endif
            </div>
        </section>

        <x-ui.panneau>
            @if ($classes->isEmpty())
                <x-ui.etat-vide titre="Aucune classe" texte="Aucune classe ne correspond à ces filtres." />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Classe</th><th class="text-right">Effectif</th><th>Séance</th><th>Président</th><th>Statut</th><th class="text-right">Moyenne · réussite</th><th class="w-px"></th></tr></thead>
                        <tbody>
                            @foreach ($classes as $classe)
                                @php($conseil = $conseils->get($classe->id))
                                <tr wire:key="conseil-{{ $classe->id }}">
                                    <td class="font-medium">{{ $classe->nom }}</td>
                                    <td class="text-right tabular-nums">{{ $effectifs->get($classe->id, 0) }}</td>
                                    <td class="text-sm">
                                        @if ($conseil?->date_prevue)
                                            {{ ucfirst($conseil->date_prevue->translatedFormat('D j M')) }} à {{ $conseil->date_prevue->format('H\hi') }}@if ($conseil->lieu)<span class="block text-texte-2">{{ $conseil->lieu }}</span>@endif
                                        @else
                                            <span class="text-texte-2">—</span>
                                        @endif
                                    </td>
                                    <td class="text-sm">{{ $conseil?->membres->first(fn ($m) => $m->qualite->value === 'president')?->personnel?->nomComplet() ?? '—' }}</td>
                                    <td>
                                        @if ($conseil === null)
                                            <x-ui.etiquette>À programmer</x-ui.etiquette>
                                        @else
                                            <x-ui.etiquette :ton="$conseil->statut->ton()">{{ $conseil->statut->libelle() }}</x-ui.etiquette>
                                            @if ($conseil->statut->value === 'termine')<x-ui.etiquette ton="info">{{ $conseil->pv_soumis_le ? 'PV à valider' : 'PV en rédaction' }}</x-ui.etiquette>@endif
                                        @endif
                                    </td>
                                    <td class="text-right text-sm tabular-nums">
                                        @php($r = $conseil ? $resultats->get($conseil->id) : null)
                                        {{ $r ? \App\Domaine\Socle\Support\Nombre::virgule($r['moyenne']).' · '.\App\Domaine\Socle\Support\Nombre::pourcentage($r['taux']) : '—' }}
                                    </td>
                                    <td class="whitespace-nowrap text-right">
                                        @if ($peutProgrammer && ($conseil === null || $conseil->statut->estModifiable()))
                                            <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ouvrirProgrammation({{ $classe->id }})">{{ $conseil?->date_prevue ? 'Programmation' : 'Programmer' }}</x-ui.bouton>
                                        @endif
                                        @if ($conseil)
                                            <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ouvrirComposition({{ $classe->id }})">Membres ({{ $conseil->membres->count() }})</x-ui.bouton>
                                        @endif
                                        @if ($conseil && $conseil->statut->value !== 'brouillon')
                                            <x-ui.bouton variante="discret" class="h-8 px-2.5" :href="route('conseils.preparation', $conseil->id)" wire:navigate>Préparation</x-ui.bouton>
                                            @if ($peutSieger)
                                                <x-ui.bouton variante="discret" class="h-8 px-2.5" :href="route('conseils.seance', $conseil->id)" wire:navigate>Séance</x-ui.bouton>
                                            @endif
                                        @endif
                                        @if ($peutTenir)
                                            <x-ui.bouton variante="discret" class="h-8 px-2.5" :href="route('conseils.classe', [$periode, $classe->id])" wire:navigate>{{ $conseil === null || $conseil->statut->estModifiable() ? 'Préparer' : 'Ouvrir' }}</x-ui.bouton>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>

        <div class="grid gap-6 lg:grid-cols-2">
            <x-ui.panneau titre="Avancement par période">
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Période</th><th class="text-right">Tenus</th><th class="text-right">Programmés</th><th class="text-right">À programmer</th></tr></thead>
                        <tbody>
                            @foreach ($parPeriode as $ligne)
                                <tr><td>{{ $ligne['periode']->libelle }}</td><td class="text-right tabular-nums">{{ $ligne['tenus'] }}</td><td class="text-right tabular-nums">{{ $ligne['programmes'] }}</td><td class="text-right tabular-nums">{{ $ligne['a_programmer'] }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-ui.panneau>
            <x-ui.panneau titre="Par niveau, pour cette période">
                @if ($parNiveau->isEmpty())
                    <x-ui.etat-vide titre="Aucun conseil programmé pour cette période" />
                @else
                    <div class="overflow-x-auto">
                        <table class="tableau">
                            <thead><tr><th>Niveau</th><th class="text-right">Tenus</th><th class="text-right">Programmés</th></tr></thead>
                            <tbody>
                                @foreach ($parNiveau as $libelleNiveau => $ligne)
                                    <tr><td>{{ $libelleNiveau }}</td><td class="text-right tabular-nums">{{ $ligne['tenus'] }}</td><td class="text-right tabular-nums">{{ $ligne['total'] }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-ui.panneau>
        </div>
    @endif

    @if ($panneau === 'programmation' && $classeOuverte)
        <x-ui.panneau-lateral :titre="'Programmer le conseil de la '.$classeOuverte->nom">
            <form id="form-programmation" wire:submit="programmer" class="flex flex-col gap-5">
                @error('programme')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <div class="grid grid-cols-2 gap-4">
                    <x-ui.champ libelle="Date" nom="programme.date" type="date" wire:model="programme.date" />
                    <x-ui.champ libelle="Heure" nom="programme.heure" type="time" wire:model="programme.heure" />
                </div>
                <x-ui.champ libelle="Lieu" nom="programme.lieu" wire:model="programme.lieu" maxlength="100" placeholder="Ex. : Salle des professeurs" facultatif />
                <div class="flex flex-col gap-1.5">
                    <label for="champ-programme-ordre" class="text-sm font-semibold">Ordre du jour</label>
                    <textarea id="champ-programme-ordre" wire:model="programme.ordre_du_jour" rows="6" class="w-full rounded-champ border border-trait-fort bg-white px-3 py-2 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                </div>
                @unless ($conseilOuvert)
                    <p class="text-sm text-texte-2">À l’enregistrement, la composition habituelle est proposée : chef d’établissement, censeur, professeur principal, professeurs de la classe et éducateur de niveau. Vous l’ajustez ensuite.</p>
                @endunless
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Revenir</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-programmation" chargement="programmer">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @elseif ($panneau === 'composition' && $classeOuverte)
        <x-ui.panneau-lateral :titre="'Membres du conseil · '.$classeOuverte->nom">
            <div class="flex flex-col gap-5">
                @if ($conseilOuvert)
                    <p class="text-courant">
                        <x-ui.etiquette :ton="$conseilOuvert->statut->ton()">{{ $conseilOuvert->statut->libelle() }}</x-ui.etiquette>
                        @if ($conseilOuvert->date_prevue) {{ ucfirst($conseilOuvert->date_prevue->translatedFormat('l j F')) }} à {{ $conseilOuvert->date_prevue->format('H\hi') }}{{ $conseilOuvert->lieu ? ' · '.$conseilOuvert->lieu : '' }}@endif
                        @if ($conseilOuvert->convoque_le)<span class="block text-sm text-texte-2">Convoqué le {{ $conseilOuvert->convoque_le->format('d/m/Y à H\hi') }}</span>@endif
                    </p>
                    @if ($membres->isEmpty())
                        <p class="text-sm text-texte-2">Aucun membre pour l’instant.</p>
                    @else
                        <ul class="flex flex-col">
                            @foreach ($membres as $m)
                                <li wire:key="membre-{{ $m->id }}" class="flex items-center justify-between gap-3 border-t border-trait-doux py-2 first:border-t-0">
                                    <span class="flex flex-col">
                                        <span class="text-courant font-semibold">{{ $m->nom() }}</span>
                                        <span class="text-sm text-texte-2">{{ $m->libelleQualite() }}{{ $m->personnel && ! $m->personnel->compte ? ' · sans compte TalentSys' : '' }}</span>
                                    </span>
                                    @if ($peutProgrammer && $conseilOuvert->statut->estModifiable())
                                        <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="retirerMembre({{ $m->id }})">Retirer</x-ui.bouton>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    @if ($peutProgrammer && $conseilOuvert->statut->estModifiable())
                        <form wire:submit="ajouterMembre" class="flex flex-col gap-4 border-t border-trait pt-4">
                            <h3 class="text-sm font-semibold">Ajouter un membre</h3>
                            @error('membre')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                            <x-ui.selecteur libelle="Qualité" nom="membre.qualite" wire:model.live="membre.qualite">
                                @foreach ($qualites as $q)<option value="{{ $q->value }}">{{ $q->libelle() }}</option>@endforeach
                            </x-ui.selecteur>
                            <x-ui.selecteur :libelle="$qualiteChoisie->source() === 'eleve' ? 'Élève de la classe' : ($qualiteChoisie->source() === 'tuteur' ? 'Responsable d’un élève de la classe' : 'Personne (fiche du personnel)')" nom="membre.personne" wire:model="membre.personne">
                                <option value="">Choisir…</option>
                                @foreach ($personnes as $id => $nom)<option value="{{ $id }}">{{ $nom }}</option>@endforeach
                            </x-ui.selecteur>
                            @if ($qualiteChoisie->value === 'enseignant')
                                <x-ui.selecteur libelle="Matière représentée" nom="membre.matiere_id" wire:model="membre.matiere_id" facultatif>
                                    <option value="">—</option>
                                    @foreach ($matieresClasse as $matiere)<option value="{{ $matiere->id }}">{{ $matiere->libelle }}</option>@endforeach
                                </x-ui.selecteur>
                            @endif
                            <p class="text-sm text-texte-2">Un intervenant extérieur (inspecteur, conseiller d’orientation, assistant social) s’enregistre d’abord dans Personnel, sans compte de connexion.</p>
                            <div class="flex flex-wrap gap-2">
                                <x-ui.bouton variante="secondaire" type="submit" chargement="ajouterMembre">Ajouter</x-ui.bouton>
                                <x-ui.bouton variante="discret" wire:click="composerParDefaut" chargement="composerParDefaut">Proposer la composition habituelle</x-ui.bouton>
                            </div>
                        </form>
                    @endif
                @endif
            </div>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Revenir</x-ui.bouton>
                @if ($peutProgrammer && $conseilOuvert?->statut->estModifiable())
                    @if ($conseilOuvert->statut->value === 'programme')
                        <x-ui.bouton variante="secondaire" wire:click="lancerPreparation" chargement="lancerPreparation">Lancer la préparation</x-ui.bouton>
                    @endif
                    <x-ui.bouton wire:click="convoquer" chargement="convoquer">{{ $conseilOuvert->convoque_le ? 'Convoquer de nouveau' : 'Convoquer les membres' }}</x-ui.bouton>
                @endif
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
