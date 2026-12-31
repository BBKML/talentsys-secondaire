@extends('layouts.portail')
@section('titre', 'Forum')
@section('contenu')
    {{-- Forum du portail élève (demande du 18/12/2026) : les groupes de l'élève, les plus actifs d'abord,
         avec les messages non lus et un « @ » quand on cite l'élève ou qu'on lui répond (lot 2). Sans
         JavaScript (CA-POR-02). Lot 3 : les groupes des clubs de l'élève ; pour un parent, le groupe des
         parents de la classe de chacun de ses enfants. --}}
    @php
        $heure = fn ($date) => $date === null ? '' : ($date->isToday() ? $date->format('H\hi') : ($date->isYesterday() ? 'Hier' : $date->translatedFormat('j M')));
        $apercu = function ($groupe) use ($derniers, $moi) {
            $dernier = $derniers->get($groupe->dernier_message_id);
            if ($dernier === null) {
                return 'Aucun message pour l’instant';
            }
            $qui = $dernier->auteur_id === $moi->id ? 'Vous' : $dernier->auteur->prenoms;

            return $qui.' : '.($dernier->estMasque() ? 'Message masqué' : ($dernier->texte ?: \App\Domaine\Forum\Services\MessagesForum::resumePieces($dernier)));
        };
    @endphp
    <div class="entete-portail flex flex-col gap-1">
        <h1 class="text-titre leading-8 font-semibold tracking-[-0.01em]">Forum</h1>
        @if ($parent)
            <p class="text-courant text-texte-2">Échangez avec les autres parents de la classe de votre enfant et son professeur principal : une réunion, une sortie, une fourniture, une question pratique. Le professeur principal, l’éducateur et la vie scolaire lisent le groupe.</p>
        @else
            <p class="text-courant text-texte-2">Échangez avec votre classe : une question sur un exercice, une leçon pas comprise, une information. Vos enseignants et la vie scolaire lisent les groupes.</p>
        @endif
    </div>

    @if ($charte !== null)
        @include('portail.partiels.forum-charte', ['charte' => $charte, 'groupeRetour' => null, 'entiteCharte' => $entiteCharte])
    @endif

    <section aria-label="Vos groupes" class="overflow-hidden rounded-panneau border border-trait bg-white shadow-pose">
        <ul>
            @forelse ($liste as $groupe)
                @php
                    $nonLu = $nonLus[$groupe->id] ?? 0;
                    $pourVous = $pourMoi[$groupe->id] ?? 0;
                @endphp
                <li>
                    <a href="{{ route('portail.forum.groupe', ['groupe' => $groupe->id]) }}" class="flex items-center gap-3 border-b border-trait-doux px-4 py-3.5 text-texte no-underline last:border-b-0 hover:bg-survol">
                        <span class="flex size-11 shrink-0 items-center justify-center rounded-full bg-encre-50 text-encre-700"><x-ui.icone :nom="$groupe->icone()" /></span>
                        <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                            <span class="flex items-baseline justify-between gap-2">
                                <span class="truncate text-courant font-semibold">{{ match ($groupe->type) { 'classe' => 'Ma classe · '.$groupe->titre(), 'club' => 'Club · '.$groupe->titre(), default => $groupe->titre() } }}</span>
                                <span class="shrink-0 text-sm {{ $nonLu > 0 ? 'font-semibold text-encre-700' : 'text-texte-2' }}">{{ $heure($groupe->dernier_message_le) }}</span>
                            </span>
                            <span class="flex items-center justify-between gap-2">
                                <span class="truncate text-sm text-texte-2">{{ $apercu($groupe) }}</span>
                                <span class="flex shrink-0 items-center gap-1">
                                    @if ($pourVous > 0)
                                        <span class="inline-flex size-6 items-center justify-center rounded-full bg-encre-600 text-sm font-bold text-white" title="On vous cite ou on vous répond">@<span class="sr-only"> : on vous cite ou on vous répond</span></span>
                                    @endif
                                    @if ($nonLu > 0)
                                        <span class="inline-flex h-6 min-w-6 items-center justify-center rounded-full bg-encre-600 px-1.5 text-sm font-semibold text-white">{{ $nonLu > 99 ? '99+' : $nonLu }}<span class="sr-only"> non lus</span></span>
                                    @endif
                                </span>
                            </span>
                        </span>
                    </a>
                </li>
            @empty
                <li class="px-6 py-10 text-center">
                    <p class="text-courant font-semibold">Aucun groupe pour l’instant</p>
                    <p class="mt-1 text-sm text-texte-2">{{ $parent ? 'Le groupe des parents de la classe de votre enfant apparaît ici dès son inscription dans une classe.' : 'Le groupe de votre classe apparaît ici dès votre inscription dans une classe ; ceux de vos clubs, dès que vous en êtes membre.' }}</p>
                </li>
            @endforelse
        </ul>
    </section>

    @if ($parent)
        <p class="text-sm text-texte-2">Pour une question sur votre enfant (ses notes, son comportement, sa santé), adressez-vous au professeur principal ou à la vie scolaire, pas au groupe.</p>
    @else
        <p class="text-sm text-texte-2">Vous écrivez de {{ \App\Domaine\Forum\Services\CharteForum::heureLisible($horaires['debut']) }} à {{ \App\Domaine\Forum\Services\CharteForum::heureLisible($horaires['fin']) }}. Pendant une interrogation en ligne de votre classe, le groupe de la classe passe en lecture seule.</p>
    @endif
@endsection
