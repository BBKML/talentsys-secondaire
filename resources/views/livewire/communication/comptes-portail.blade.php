<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Comptes du portail" sous-titre="Ouvrez le portail aux parents (lien d’activation par e-mail) et aux élèves (matricule et code sur la liste de la classe)." />

    <nav aria-label="Comptes" class="-mx-4 flex gap-1 overflow-x-auto border-b border-trait px-4 [scrollbar-width:none] md:mx-0 md:flex-wrap md:px-0">
        @foreach (['parents' => 'Parents', 'eleves' => 'Élèves'] as $cle => $libelle)
            <button type="button" wire:click="$set('onglet', '{{ $cle }}')" @if ($onglet === $cle) aria-current="page" @endif
                class="-mb-px shrink-0 border-b-2 px-3 py-2.5 whitespace-nowrap text-courant {{ $onglet === $cle ? 'border-encre-600 font-semibold text-encre-700' : 'border-transparent font-medium text-texte-2 hover:text-texte' }}">{{ $libelle }}</button>
        @endforeach
    </nav>

    @if (! $annee)
        <x-ui.panneau><x-ui.etat-vide titre="Aucune année active" texte="Les comptes s’ouvrent pour les élèves inscrits dans l’année active." /></x-ui.panneau>
    @elseif ($onglet === 'parents')
        <x-ui.panneau>
            <div class="flex flex-col gap-5 p-5">
                <div class="sm:w-64">
                    <x-ui.selecteur libelle="Élèves concernés" nom="classe" wire:model.live="classe">
                        <option value="">Tout l’établissement</option>
                        @foreach ($classes as $choix)
                            <option value="{{ $choix->id }}">{{ $choix->nom }}</option>
                        @endforeach
                    </x-ui.selecteur>
                </div>

                <ul class="flex flex-col gap-1 text-courant">
                    <li><span class="font-semibold tabular-nums">{{ $apercu['a_ouvrir'] }}</span> responsable(s) avec une adresse e-mail recevront un lien d’activation.</li>
                    <li class="text-texte-2"><span class="tabular-nums">{{ $apercu['deja'] }}</span> ont déjà accès au portail.</li>
                    <li class="text-texte-2"><span class="tabular-nums">{{ $apercu['sans_adresse'] }}</span> n’ont pas d’adresse e-mail : ouvrez leur accès depuis la fiche de l’élève, le code s’y affichera pour être remis en main propre.</li>
                </ul>

                @if ($apercu['a_ouvrir'] > 0)
                    <div>
                        <x-ui.confirmation titre="Ouvrir le portail ?" confirmer="Ouvrir et envoyer les liens" action="ouvrir">
                            <x-slot:declencheur><x-ui.bouton>Ouvrir {{ $apercu['a_ouvrir'] }} accès</x-ui.bouton></x-slot:declencheur>
                            {{ $apercu['a_ouvrir'] }} lien(s) d’activation partent par e-mail ; chacun est valable 72 heures et ne sert qu’une fois.
                        </x-ui.confirmation>
                    </div>
                @endif
            </div>
        </x-ui.panneau>

        @if ($bilan)
            <x-ui.panneau titre="Résultat">
                <div class="flex flex-col gap-3 px-5 pb-5">
                    <x-ui.alerte ton="succes">{{ $bilan['ouverts'] }} accès ouvert(s), {{ $bilan['liens'] }} lien(s) d’activation mis en envoi.</x-ui.alerte>
                    @if ($bilan['refus'] !== [])
                        <x-ui.alerte ton="attention">
                            {{ count($bilan['refus']) }} responsable(s) à corriger sur la fiche de l’élève :
                            <ul class="mt-1 list-disc pl-5">
                                @foreach ($bilan['refus'] as $refus)
                                    <li>{{ $refus }}</li>
                                @endforeach
                            </ul>
                        </x-ui.alerte>
                    @endif
                </div>
            </x-ui.panneau>
        @endif

        <x-ui.panneau titre="Familles non réinscrites">
            <div class="flex flex-col gap-4 px-5 pb-5">
                <p class="text-courant text-texte-2">
                    La clôture de l’année ne ferme aucun accès : les familles consultent le bulletin annuel et la décision pendant les vacances.
                    Les accès des familles dont aucun enfant n’est inscrit en {{ $annee->libelle }} se ferment le lendemain de la date limite de réinscription @if ($limite)({{ $limite->format('d/m/Y') }})@endif, ou dès maintenant par le bouton ci-dessous. Rien n’est supprimé : un accès se rouvre depuis la fiche de l’élève.
                </p>
                <form wire:submit="reglerDateLimite" class="flex flex-wrap items-end gap-3">
                    <div class="w-40"><x-ui.champ libelle="Date limite (jj/mm)" nom="dateLimite" wire:model="dateLimite" placeholder="31/10" inputmode="numeric" /></div>
                    <x-ui.bouton type="submit" variante="secondaire" chargement="reglerDateLimite">Enregistrer la date</x-ui.bouton>
                </form>
                @if ($resumeFermeture)
                    <x-ui.alerte ton="succes">
                        Accès fermés le {{ $resumeFermeture['date']->format('d/m/Y') }} ({{ $resumeFermeture['origine'] }}) pour {{ count($resumeFermeture['familles']) }} famille(s) :
                        <ul class="mt-1 list-disc pl-5">
                            @foreach ($resumeFermeture['familles'] as $famille)
                                <li>{{ $famille }}</li>
                            @endforeach
                        </ul>
                    </x-ui.alerte>
                @endif
                @if ($nonReinscrits === [])
                    <p class="text-courant">Aucun compte concerné pour l’instant.</p>
                @else
                    <div>
                        <x-ui.confirmation titre="Fermer les accès des familles non réinscrites ?" confirmer="Fermer les accès" action="fermerNonReinscrits" variante="danger">
                            <x-slot:declencheur><x-ui.bouton variante="secondaire">Fermer les accès des familles non réinscrites ({{ count($nonReinscrits) }})</x-ui.bouton></x-slot:declencheur>
                            Ces comptes ne verront plus les enfants listés ; un compte sans plus aucun enfant est désactivé. La fermeture est notée au journal.
                            <ul class="mt-2 max-h-64 list-disc overflow-y-auto pl-5">
                                @foreach ($nonReinscrits as $ligne)
                                    <li>{{ $ligne['nom'] }}@if ($ligne['identifiant']) · <span class="tabular-nums">{{ $ligne['identifiant'] }}</span>@endif — {{ $ligne['enfants'] }}</li>
                                @endforeach
                            </ul>
                        </x-ui.confirmation>
                    </div>
                    <ul class="flex flex-col gap-1 text-courant">
                        @foreach ($nonReinscrits as $ligne)
                            <li><span class="font-semibold">{{ $ligne['nom'] }}</span>@if ($ligne['identifiant']) · <span class="tabular-nums">{{ $ligne['identifiant'] }}</span>@endif <span class="text-texte-2">— {{ $ligne['enfants'] }}</span></li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </x-ui.panneau>
    @else
        <x-ui.panneau>
            <div class="flex flex-col gap-5 p-5">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-end">
                    <div class="sm:w-64">
                        <x-ui.selecteur libelle="Classe" nom="classe" wire:model.live="classe">
                            <option value="">Choisir…</option>
                            @foreach ($classes as $choix)
                                <option value="{{ $choix->id }}">{{ $choix->nom }}</option>
                            @endforeach
                        </x-ui.selecteur>
                    </div>
                    @if ($eleves->contains(fn ($l) => ! $l['compte']?->actif))
                        <x-ui.confirmation titre="Ouvrir le portail aux élèves ?" confirmer="Ouvrir et imprimer les codes" action="ouvrirEleves">
                            <x-slot:declencheur><x-ui.bouton>Ouvrir et imprimer les codes</x-ui.bouton></x-slot:declencheur>
                            Chaque élève sans accès reçoit un code provisoire, imprimé sur une liste à découper. Les codes ne s’affichent qu’une fois : imprimez la liste tout de suite.
                        </x-ui.confirmation>
                    @endif
                </div>

                @if ($codeEleve)
                    <x-ui.alerte ton="attention">
                        Remettez à {{ $codeEleve['nom'] }} son identifiant (matricule {{ $codeEleve['matricule'] }}) et son nouveau code : <strong class="font-mono text-intertitre tracking-wider">{{ $codeEleve['code'] }}</strong>. Il le changera à la première connexion.
                        <x-ui.bouton variante="discret" class="ml-2 h-8 px-2.5" wire:click="oublierCode">C’est fait</x-ui.bouton>
                    </x-ui.alerte>
                @endif

                @if (! $classe)
                    <p class="text-courant text-texte-2">Choisissez une classe : l’élève se connecte avec son matricule et le code remis par l’établissement. Il voit ses notes, ses bulletins, son emploi du temps et ses devoirs.</p>
                @elseif ($eleves->isEmpty())
                    <x-ui.etat-vide titre="Aucun élève inscrit" texte="Les élèves inscrits dans cette classe apparaîtront ici." />
                @else
                    <div class="overflow-x-auto">
                        <table class="tableau">
                            <thead><tr><th>Élève</th><th>Matricule</th><th>Portail</th><th class="w-48"><span class="sr-only">Actions</span></th></tr></thead>
                            <tbody>
                                @foreach ($eleves as $ligne)
                                    <tr wire:key="eleve-{{ $ligne['eleve']->id }}">
                                        <td class="font-semibold">{{ $ligne['eleve']->nom }} {{ $ligne['eleve']->prenoms }}</td>
                                        <td class="tabular-nums">{{ $ligne['eleve']->matricule }}</td>
                                        <td>
                                            @if ($ligne['compte']?->actif)
                                                <x-ui.etiquette ton="succes">{{ $ligne['compte']->doit_changer_mdp ? 'Code remis' : 'Actif' }}</x-ui.etiquette>
                                            @else
                                                <x-ui.etiquette>Fermé</x-ui.etiquette>
                                            @endif
                                        </td>
                                        <td class="text-right">
                                            @if ($ligne['compte']?->actif)
                                                <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="nouveauCodeEleve({{ $ligne['eleve']->id }})">Nouveau code</x-ui.bouton>
                                                <x-ui.confirmation titre="Fermer le portail de cet élève ?" confirmer="Fermer" action="fermerEleve({{ $ligne['eleve']->id }})" variante="danger">
                                                    <x-slot:declencheur><x-ui.bouton variante="discret" class="h-8 px-2.5">Fermer</x-ui.bouton></x-slot:declencheur>
                                                    {{ $ligne['eleve']->prenoms }} ne pourra plus se connecter ; son compte est gardé et pourra être rouvert.
                                                </x-ui.confirmation>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </x-ui.panneau>
    @endif
</div>
