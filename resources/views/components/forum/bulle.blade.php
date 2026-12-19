@props(['message', 'mien' => false, 'etiquette' => null, 'moderateur' => false, 'piece', 'photos' => true, 'ressource' => null, 'ancre' => true])
{{-- Bulle d'un message du forum (écran du personnel et portail élève) : nom et rôle de l'auteur, message
     cité, texte, photos et PDF, heure. Un message masqué ne montre que la mention « masqué » : son auteur
     et les modérateurs voient aussi le motif, les modérateurs lisent encore le texte. « photos » : la
     photo de profil d'un élève ne se montre pas aux autres élèves (règle de Profils::peutVoirPhoto). Les
     actions (Répondre, Signaler, Masquer…) vont dans le slot, sous la bulle.
     Lot 2 : une question porte sa matière, son état (à résoudre, résolue) et le cours ou l'exercice dont
     elle part (« ressource » : adresse de sa page, ou null) ; la bonne réponse de sa question est
     marquée ; les personnes citées (@Prénom Nom) sont en gras. « ancre » : false pour une bulle répétée
     ailleurs que dans la conversation (fil d'une question), sans l'identifiant de la page. --}}
@php
    $masque = $message->estMasque();
    $voitLeTexte = ! $masque || $moderateur;
    $cite = $message->reponseA;
    $fiche = $message->relationLoaded('fiche') ? $message->fiche : null;
    $bonne = $message->relationLoaded('question') && $message->question?->fiche?->bonne_reponse_id === $message->id;
    $mentions = $message->relationLoaded('mentions') ? $message->mentions->pluck('utilisateur')->filter() : collect();
    $adresseRessource = $fiche && $ressource ? $ressource($fiche) : null;
    $images = $message->pieces->filter(fn ($p) => $p->estUneImage())->values();
    $documents = $message->pieces->reject(fn ($p) => $p->estUneImage())->values();
    $poids = fn (int $octets) => $octets >= 1048576 ? number_format($octets / 1048576, 1, ',', ' ').' Mo' : max(1, (int) round($octets / 1024)).' Ko';
@endphp
<article @if ($ancre) id="message-{{ $message->id }}" @endif class="flex scroll-mt-4 items-end gap-2 {{ $mien ? 'flex-row-reverse' : '' }}">
    @unless ($mien)
        <x-ui.avatar :utilisateur="$photos || $message->auteur->personnel_id !== null ? $message->auteur : null" :personne="$message->auteur" taille="size-8" class="mb-1" />
    @endunless
    <div class="flex max-w-[85%] min-w-0 flex-col gap-1 sm:max-w-[70%] {{ $mien ? 'items-end' : 'items-start' }}">
        <div class="flex min-w-0 flex-col gap-1.5 rounded-panneau px-3.5 py-2.5 shadow-pose {{ $masque ? 'border border-dashed border-trait-fort bg-discret' : ($mien ? 'rounded-br-none bg-encre-50' : 'rounded-bl-none border border-trait-doux bg-white') }}">
            @unless ($mien)
                <p class="text-sm font-semibold text-encre-700">{{ $message->auteur->nomComplet() }}@if ($etiquette)<span class="font-normal text-texte-2"> · {{ $etiquette }}</span>@endif</p>
            @endunless
            @if ($masque)
                <p class="flex items-start gap-1.5 text-sm text-texte-2"><x-ui.icone nom="cadenas" taille="size-4" class="mt-0.5" /><span>Message masqué par la modération{{ ($moderateur || $mien) && $message->masque_motif ? ' : '.$message->masque_motif : '' }}</span></p>
            @endif
            @if ($fiche)
                <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
                    <span class="inline-flex items-center gap-1 font-semibold text-encre-700"><x-ui.icone nom="aide" taille="size-4" />Question{{ $fiche->matiere ? ' · '.$fiche->matiere->libelle : '' }}</span>
                    @if ($fiche->estResolue())
                        <x-ui.etiquette ton="succes"><x-ui.icone nom="valider" taille="size-4" class="mr-1" />Résolue</x-ui.etiquette>
                    @else
                        <x-ui.etiquette ton="attention">À résoudre</x-ui.etiquette>
                    @endif
                </p>
            @endif
            @if ($bonne && ! $masque)
                <p><x-ui.etiquette ton="succes"><x-ui.icone nom="valider" taille="size-4" class="mr-1" />Bonne réponse</x-ui.etiquette></p>
            @endif
            @if ($voitLeTexte)
                @if ($fiche && $fiche->origine())
                    @if ($adresseRessource)
                        <a href="{{ $adresseRessource }}" class="flex items-center gap-1.5 text-sm font-medium text-encre-700 no-underline hover:underline"><x-ui.icone nom="lecture" taille="size-4" />{{ $fiche->origine() }}</a>
                    @else
                        <p class="flex items-center gap-1.5 text-sm text-texte-2"><x-ui.icone nom="lecture" taille="size-4" />{{ $fiche->origine() }}</p>
                    @endif
                @endif
                @if ($cite)
                    <a href="#message-{{ $cite->id }}" class="flex flex-col border-l-2 border-encre-600 pl-2.5 text-sm text-texte-2 no-underline hover:text-texte">
                        <span class="font-semibold text-encre-700">{{ $cite->auteur->nomComplet() }}</span>
                        <span class="line-clamp-2">{{ $cite->estMasque() ? 'Message masqué' : ($cite->texte ?: 'Photo ou PDF') }}</span>
                    </a>
                @endif
                @if ($message->texte)
                    <p class="text-courant break-words whitespace-pre-line {{ $masque ? 'text-texte-2 italic' : '' }}">{{ $mentions->isEmpty() ? $message->texte : \App\Domaine\Forum\Services\MentionsForum::html($message->texte, $mentions) }}</p>
                @endif
                @if ($images->isNotEmpty())
                    <div class="grid gap-1 {{ $images->count() > 1 ? 'grid-cols-2' : '' }}">
                        @foreach ($images as $image)
                            <a href="{{ $piece($image) }}" target="_blank" rel="noopener" class="block overflow-hidden rounded-champ bg-discret">
                                <img src="{{ $piece($image) }}" alt="Photo jointe ({{ $image->fichier_nom }})" loading="lazy" class="{{ $images->count() > 1 ? 'h-36 w-full sm:h-44' : 'max-h-72 w-auto' }} object-cover">
                            </a>
                        @endforeach
                    </div>
                @endif
                @foreach ($documents as $document)
                    <a href="{{ $piece($document) }}" target="_blank" rel="noopener" class="flex min-h-10 items-center gap-2 rounded-champ border border-trait bg-white px-3 py-2 text-sm font-medium text-encre-700 no-underline hover:bg-survol">
                        <x-ui.icone nom="document" taille="size-4" /><span class="min-w-0 truncate">{{ $document->fichier_nom }}</span><span class="shrink-0 font-normal text-texte-2">PDF · {{ $poids($document->fichier_taille) }}</span>
                    </a>
                @endforeach
            @endif
            <p class="self-end text-sm leading-4 text-texte-2"><time datetime="{{ $message->created_at->toIso8601String() }}">{{ $message->created_at->format('H\hi') }}</time></p>
        </div>
        {{ $slot }}
    </div>
</article>
