<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Responsables de classe" />

    @if ($classes->isEmpty())
        <x-ui.panneau>
            <x-ui.etat-vide titre="Aucune classe à gérer" texte="Le censeur désigne les responsables de toutes les classes ; le professeur principal et l'éducateur, ceux des classes qui leur sont confiées." />
        </x-ui.panneau>
    @else
        <div class="w-64">
            <x-ui.selecteur libelle="Classe" nom="classeId" wire:model.live="classeId">
                @foreach ($classes as $possible)
                    <option value="{{ $possible->id }}">{{ $possible->nom }}</option>
                @endforeach
            </x-ui.selecteur>
        </div>

        @if ($classe)
            <x-ui.panneau :titre="'En fonction en '.$classe->nom" class="overflow-hidden">
                <x-slot:actions>
                    <x-ui.bouton icone="plus" wire:click="ouvrirDesignation">Désigner un élève</x-ui.bouton>
                </x-slot:actions>
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Rôle</th><th>Élève</th><th>Depuis le</th><th class="text-right"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach ($rolesProposes as $role)
                                @php($mandats = $enCours->where('role_eleve_id', $role->id))
                                @forelse ($mandats as $mandat)
                                    <tr wire:key="mandat-{{ $mandat->id }}">
                                        <td class="font-semibold">{{ $role->libelle }}</td>
                                        <td>{{ $mandat->inscription->eleve->nomComplet() }}</td>
                                        <td class="tabular-nums">{{ $mandat->date_debut->format('d/m/Y') }}</td>
                                        <td class="text-right">
                                            <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ouvrirDesignation({{ $role->id }})">Remplacer</x-ui.bouton>
                                            <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="demanderFin({{ $mandat->id }})">Terminer</x-ui.bouton>
                                        </td>
                                    </tr>
                                @empty
                                    <tr wire:key="vacant-{{ $role->id }}">
                                        <td class="font-semibold">{{ $role->libelle }}</td>
                                        <td class="text-texte-2">Personne</td>
                                        <td></td>
                                        <td class="text-right"><x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ouvrirDesignation({{ $role->id }})">Désigner</x-ui.bouton></td>
                                    </tr>
                                @endforelse
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-ui.panneau>

            @if ($historique->isNotEmpty())
                <x-ui.panneau titre="Historique des mandats" class="overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="tableau">
                            <thead><tr><th>Rôle</th><th>Élève</th><th>Du</th><th>Au</th></tr></thead>
                            <tbody>
                                @foreach ($historique as $mandat)
                                    <tr wire:key="historique-{{ $mandat->id }}">
                                        <td>{{ $mandat->role->libelle }}</td>
                                        <td>{{ $mandat->inscription->eleve->nomComplet() }}</td>
                                        <td class="tabular-nums">{{ $mandat->date_debut->format('d/m/Y') }}</td>
                                        <td class="tabular-nums">{{ $mandat->date_fin?->format('d/m/Y') ?? 'en cours' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-ui.panneau>
            @endif
        @endif
    @endif

    @if ($panneauDesignation && $classe)
        <x-ui.panneau-lateral :titre="'Désigner un élève · '.$classe->nom">
            <form id="form-designation" wire:submit="designer" class="flex flex-col gap-5">
                @error('designation')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.selecteur libelle="Rôle" nom="designation.role" wire:model="designation.role">
                    <option value="">Choisissez…</option>
                    @foreach ($rolesProposes as $role)
                        <option value="{{ $role->id }}">{{ $role->libelle }}</option>
                    @endforeach
                </x-ui.selecteur>
                <x-ui.selecteur libelle="Élève" nom="designation.inscription" wire:model="designation.inscription">
                    <option value="">Choisissez…</option>
                    @foreach ($eleves as $inscription)
                        <option value="{{ $inscription->id }}">{{ $inscription->eleve->nomComplet() }}</option>
                    @endforeach
                </x-ui.selecteur>
                <x-ui.champ libelle="Date de l'élection" nom="designation.date" type="date" wire:model="designation.date" />
                <p class="text-sm text-texte-2">Le chef et le sous-chef sont uniques : désigner un remplaçant termine le mandat du précédent à la même date.</p>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-designation" chargement="designer">Désigner</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($mandatATerminerModele)
        <x-ui.panneau-lateral titre="Terminer un mandat">
            <form id="form-fin" wire:submit="terminer" class="flex flex-col gap-5">
                @error('fin')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <p class="text-courant">{{ $mandatATerminerModele->inscription->eleve->nomComplet() }}, {{ $mandatATerminerModele->role->libelle }} depuis le {{ $mandatATerminerModele->date_debut->format('d/m/Y') }}.</p>
                <x-ui.champ libelle="Dernier jour" nom="dateFin" type="date" wire:model="dateFin" />
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-fin" chargement="terminer">Terminer le mandat</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
