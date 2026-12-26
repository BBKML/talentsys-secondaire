<div>
    @if ($annee)
        <x-ui.panneau titre="Portail des familles non réinscrites">
            <div class="flex flex-col gap-4 px-5 pb-5">
                <p class="text-courant text-texte-2">
                    La clôture de l’année ne ferme aucun accès : les familles consultent le bulletin annuel et la décision pendant les vacances.
                    Les familles dont aucun enfant n’est inscrit en {{ $annee->libelle }} perdent l’accès au portail le lendemain de la date limite de réinscription @if ($limite)({{ $limite->format('d/m/Y') }})@endif, d’elles-mêmes. Rien n’est supprimé : un accès se rouvre depuis la fiche de l’élève.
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
                    <p class="text-courant">Aucune famille concernée pour l’instant.</p>
                @else
                    <ul class="flex flex-col gap-1 text-courant">
                        @foreach ($nonReinscrits as $ligne)
                            <li><span class="font-semibold">{{ $ligne['nom'] }}</span>@if ($ligne['identifiant']) · <span class="tabular-nums">{{ $ligne['identifiant'] }}</span>@endif <span class="text-texte-2">— {{ $ligne['enfants'] }}</span></li>
                        @endforeach
                    </ul>
                    <div>
                        <x-ui.confirmation titre="Fermer les accès des familles non réinscrites ?" confirmer="Fermer les accès" action="fermerNonReinscrits" variante="danger">
                            <x-slot:declencheur><x-ui.bouton variante="secondaire">Fermer leurs accès dès maintenant ({{ count($nonReinscrits) }})</x-ui.bouton></x-slot:declencheur>
                            Ces comptes ne verront plus les enfants listés ; un compte sans plus aucun enfant est désactivé. La fermeture est notée au journal.
                        </x-ui.confirmation>
                    </div>
                @endif
            </div>
        </x-ui.panneau>
    @endif
</div>
