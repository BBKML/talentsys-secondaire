<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Carnet de correspondance" :sous-titre="$inscription->eleve->nomComplet().' · '.$inscription->classe->nom.' · '.$inscription->anneeScolaire->libelle">
        <x-ui.bouton variante="secondaire" :href="route('eleves.fiche', $inscription->eleve_id)" wire:navigate>Fiche élève</x-ui.bouton>
    </x-ui.en-tete>

    @error('carnet')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror

    <x-ui.panneau titre="Écrire aux responsables">
        <form wire:submit="ecrire" class="flex flex-col gap-4 px-5 pt-1 pb-5">
            <x-ui.champ libelle="Objet" nom="objet" wire:model="objet" maxlength="150" />
            <div class="flex flex-col gap-1.5">
                <label for="contenu" class="text-sm font-semibold">Message</label>
                <textarea id="contenu" wire:model="contenu" rows="5" maxlength="5000" class="rounded-champ border border-trait bg-white px-3 py-2 text-courant"></textarea>
                @error('contenu')<p class="text-sm text-erreur">{{ $message }}</p>@enderror
            </div>
            <p class="text-sm text-texte-2">Le mot sera publié sur le portail et envoyé par e-mail au responsable qui accepte les messages.</p>
            <div><x-ui.bouton type="submit" chargement="ecrire">Publier le mot</x-ui.bouton></div>
        </form>
    </x-ui.panneau>

    <x-ui.panneau titre="Historique des mots">
        @if ($mots->isEmpty())
            <p class="px-5 py-5 text-courant text-texte-2">Aucun mot n’a encore été envoyé aux responsables.</p>
        @else
            <ul class="flex flex-col px-5 pb-3">
                @foreach ($mots as $mot)
                    <li wire:key="mot-{{ $mot->id }}" class="flex flex-wrap items-start justify-between gap-4 border-t border-trait-doux py-4 first:border-t-0">
                        <div class="flex min-w-0 flex-1 flex-col gap-1">
                            <span class="text-courant font-semibold">{{ $mot->objet }}</span>
                            <span class="text-sm text-texte-2">Le {{ $mot->cree_le->format('d/m/Y à H:i') }} · {{ $mot->auteur->nomComplet() }}</span>
                            <p class="whitespace-pre-line text-courant">{{ $mot->contenu }}</p>
                            @if ($mot->lu_le)
                                <span class="text-sm text-succes">Lu le {{ $mot->lu_le->format('d/m/Y à H:i') }}</span>
                            @elseif ($mot->signale_non_lu_le)
                                <span class="text-sm text-attention">Non lu depuis trois jours · signalé à son auteur</span>
                            @else
                                <span class="text-sm text-texte-2">En attente de lecture</span>
                            @endif
                        </div>
                        <x-ui.bouton variante="discret" class="h-9" :href="route('eleves.carnet.imprimer', ['eleve' => $inscription->eleve_id, 'mot' => $mot->id])" target="_blank">Imprimer</x-ui.bouton>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.panneau>
</div>
