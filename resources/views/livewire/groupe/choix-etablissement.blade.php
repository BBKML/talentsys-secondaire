<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Choisissez votre établissement" sous-titre="Vous travaillez dans plusieurs établissements. Entrez dans celui où vous voulez travailler : son nom reste affiché en haut du menu, et « Changer d’établissement » vous ramène ici." />

    <ul class="grid grid-cols-[repeat(auto-fill,minmax(300px,1fr))] gap-4">
        @foreach ($etablissements as $ligne)
            @php
                $entite = $ligne['entite'];
            @endphp
            <li wire:key="etablissement-{{ $entite->id }}" class="flex">
                {{-- Toute la carte mène à l'établissement : la zone du bouton « Entrer » la couvre (after:inset-0). --}}
                <article @class([
                    'group relative flex w-full flex-col gap-4 rounded-panneau border bg-white p-5 shadow-pose transition-colors hover:border-encre-600',
                    'border-encre-600' => $entite->id === $actuel,
                    'border-trait' => $entite->id !== $actuel,
                ])>
                    <div class="flex items-start gap-3">
                        <span class="flex size-12 shrink-0 items-center justify-center overflow-hidden rounded-champ border border-trait bg-fond">
                            @if ($entite->logo_chemin)
                                <img src="{{ route('apparence.logo', ['entite' => $entite->id, 'v' => substr(md5($entite->logo_chemin), 0, 8)]) }}" alt="" class="size-10 object-contain">
                            @else
                                <x-ui.icone nom="livre" taille="size-6" class="text-encre-600" />
                            @endif
                        </span>
                        <div class="flex min-w-0 flex-1 flex-col gap-1">
                            <h2 class="text-intertitre leading-snug font-semibold break-words text-texte">{{ $entite->nom }}</h2>
                            @if ($entite->type)<span class="text-sm text-texte-2">{{ $entite->type->libelle() }}</span>@endif
                            @if ($entite->id === $actuel)<span class="pt-1"><x-ui.etiquette ton="succes">Ouvert en ce moment</x-ui.etiquette></span>@endif
                        </div>
                    </div>
                    <div class="mt-auto flex items-start gap-2 border-t border-trait pt-3 text-courant">
                        <x-ui.icone nom="role" taille="size-5" class="mt-0.5 shrink-0 text-texte-2" />
                        @if ($ligne['roles'] !== [])
                            <p><span class="text-texte-2">{{ count($ligne['roles']) > 1 ? 'Vos rôles' : 'Votre rôle' }} :</span> <span class="font-semibold text-texte">{{ implode(', ', $ligne['roles']) }}</span></p>
                        @else
                            <p class="text-texte-2">Aucun rôle dans cet établissement : adressez-vous à son administrateur.</p>
                        @endif
                    </div>
                    <form method="POST" action="{{ route('entite.choisir') }}" class="flex justify-end">
                        @csrf
                        <input type="hidden" name="entite_id" value="{{ $entite->id }}">
                        <button type="submit" class="flex items-center gap-1 text-courant font-semibold text-encre-700 after:absolute after:inset-0 after:rounded-panneau focus-visible:outline-none focus-visible:after:outline-2 focus-visible:after:outline-offset-2 focus-visible:after:outline-encre-600">
                            Entrer<span class="sr-only"> dans {{ $entite->nom }}</span>
                            <x-ui.icone nom="chevron-droite" taille="size-4" class="transition-transform group-hover:translate-x-0.5" />
                        </button>
                    </form>
                </article>
            </li>
        @endforeach
    </ul>
</div>
