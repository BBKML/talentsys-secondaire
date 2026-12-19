{{-- Conversation d'un groupe du forum dans le portail : page entière et mise à jour (PortailForumController::fil).
     Sans JavaScript : « Répondre » recharge la page avec le message cité, « Signaler » s'ouvre sur place (<details>).
     Lot 2 : une question mène à sa page (ses réponses). --}}
@php
    $adressePiece = fn ($piece) => route('portail.forum.piece', ['piece' => $piece->id]);
@endphp
@if ($plusAnciens)
    <p class="flex justify-center">
        <a href="{{ route('portail.forum.groupe', ['groupe' => $groupe->id, 'nombre' => $nombre + \App\Domaine\Forum\Services\MessagesForum::PAR_PAGE]) }}" class="inline-flex min-h-10 items-center rounded-full bg-white px-4 text-sm font-semibold text-encre-700 no-underline shadow-pose hover:bg-survol">Messages plus anciens</a>
    </p>
@endif
@forelse ($fil as $message)
    @if ($loop->first || ! $message->created_at->isSameDay($fil[$loop->index - 1]->created_at))
        <p class="flex justify-center"><span class="rounded-full bg-white px-3 py-1 text-sm font-medium text-texte-2 shadow-pose">{{ \App\Domaine\Forum\Services\MessagesForum::jour($message->created_at) }}</span></p>
    @endif
    @php $mien = $message->auteur_id === $moi->id; @endphp
    <x-forum.bulle :message="$message" :mien="$mien" :etiquette="$etiquettes[$message->auteur_id] ?? null" :piece="$adressePiece" :photos="false" :ressource="$lienRessource ?? null">
        @unless ($message->estMasque())
            <div class="flex flex-wrap items-start gap-x-4 px-1 text-sm {{ $mien ? 'justify-end' : '' }}">
                @if ($message->fiche)
                    <a href="{{ route('portail.forum.question', ['groupe' => $groupe->id, 'question' => $message->id]) }}" class="inline-flex min-h-8 items-center font-semibold text-encre-700 no-underline hover:underline">
                        {{ match ($message->fiche->reponses_count) { 0 => 'Voir la question', 1 => 'Voir la réponse', default => 'Voir les '.$message->fiche->reponses_count.' réponses' } }}
                    </a>
                @endif
                @if ($acces->peutEcrire())
                    <a href="{{ route('portail.forum.groupe', ['groupe' => $groupe->id, 'repondre' => $message->id]) }}#ecrire" class="inline-flex min-h-8 items-center font-medium text-encre-700 no-underline hover:underline">Répondre</a>
                @endif
                @unless ($mien)
                    @include('portail.partiels.forum-signaler', ['message' => $message])
                @endunless
            </div>
        @endunless
    </x-forum.bulle>
@empty
    <div class="flex flex-col items-center gap-2 px-6 py-10 text-center">
        <p class="text-courant font-semibold">Aucun message pour l’instant</p>
        @if ($acces->peutEcrire())
            <p class="text-sm text-texte-2">{{ match ($groupe->type) {
                'parents' => 'Écrivez le premier : une information pour les parents de la classe, une question au professeur principal.',
                'club' => 'Écrivez le premier : une idée pour le club, une question à l’encadreur.',
                default => 'Écrivez le premier : une question sur un exercice, une information pour la classe.',
            } }}</p>
        @endif
    </div>
@endforelse
