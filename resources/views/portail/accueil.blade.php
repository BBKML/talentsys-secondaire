@extends('layouts.portail')
@section('titre', 'Accueil')
@section('contenu')
    {{-- Bandeau illustré de l'espace (demandes du 25/12/2026) : portail d'apprentissage pour l'élève (fournitures
         scolaires), carnet de liaison pour les parents (maison, cartable, bulletin, téléphone). --}}
    <x-decor.bandeau :espace="$pourEleve ? 'eleve' : 'famille'" :surtitre="ucfirst(now()->translatedFormat('l j F Y'))"
        :titre="'Bonjour, '.($parent->nom_famille ? $parent->nomAffiche() : $parent->prenoms)"
        :texte="count($enfants) === 0 ? null : ($pourEleve ? 'Votre scolarité en un coup d’œil, sur votre portail d’apprentissage.' : 'Le suivi de '.(count($enfants) > 1 ? 'vos enfants' : 'votre enfant').' en un coup d’œil.')" />

    @forelse ($enfants as $enfant)
        @php
            $carte = $enfant['carte'];
            $eleve = $enfant['eleve'];
            $reste = $carte['finances'] ? $carte['finances']['reste'] + $carte['finances']['arrieres'] : null;
        @endphp
        <a href="{{ route('portail.enfant', $eleve->id) }}" class="group flex flex-col overflow-hidden rounded-panneau border border-trait bg-white text-texte no-underline shadow-pose transition-[border-color,box-shadow] duration-150 hover:border-encre-200 hover:shadow-[0_4px_14px_rgb(23_28_38/0.07)]">
            <span class="mb-4 flex items-center gap-3 bg-sujet px-4 py-4 text-white">
                <x-ui.photo-eleve :eleve="$eleve" :portail="true" taille="size-11" texte="text-courant" />
                <span class="flex min-w-0 flex-1 flex-col">
                    <span class="truncate text-intertitre font-semibold">{{ $eleve->prenoms }} {{ $eleve->nom }}</span>
                    <span class="text-courant font-semibold">{{ $enfant['inscription']->classe->nom }}</span>
                </span>
                <span class="flex items-center gap-1 text-sm font-semibold">Tout voir<x-ui.icone nom="chevron-droite" taille="size-4" class="transition-transform group-hover:translate-x-0.5" /></span>
            </span>
            <div class="px-4 pb-4">@include('portail.partiels.aujourdhui', ['aujourdhui' => $carte['aujourdhui'], 'avecFinances' => $carte['finances'] !== null])</div>
            @php
                // Sprint 2.1 : une case par module actif dans l'établissement de l'enfant.
                $avecNotes = $carte['modules']['notes'];
                $avecAbsences = $carte['modules']['absences'];
                $cases = 2 * (int) $avecNotes + (int) $avecAbsences + (int) ($carte['finances'] !== null);
                $colonnes = [1 => 'sm:grid-cols-1', 2 => 'sm:grid-cols-2', 3 => 'sm:grid-cols-3', 4 => 'sm:grid-cols-4'][$cases] ?? 'sm:grid-cols-1';
            @endphp
            @if ($cases > 0)
            {{-- En couleurs (demande du 26/12/2026) : une teinte par sujet (App\View\CodeCouleur), notes en violet,
                 absences en rose, bulletins en bleu, argent en corail. Les états gardent leur couleur (attention, erreur). --}}
            <span class="grid grid-cols-1 gap-1.5 px-4 pb-4 text-courant {{ $colonnes }}">
                @if ($avecNotes)
                <span class="flex flex-col gap-1 rounded-champ px-4 py-3 bg-matiere-violet">
                    <span class="flex items-start gap-1.5 text-sm font-medium text-texte-2"><x-ui.icone nom="crayon" taille="size-4" class="mt-0.5 text-matiere-violet-fonce" />Dernières notes</span>
                    <span class="leading-6">
                        @forelse ($carte['notes'] as $note)
                            {{ $loop->first ? '' : ' · ' }}{{ $note->evaluation->matiere->libelle_court ?: $note->evaluation->matiere->libelle }} <strong class="tabular-nums">{{ $note->affichage() }}</strong>/{{ rtrim(rtrim($note->evaluation->bareme, '0'), '.') }}
                        @empty
                            <span class="text-texte-2">aucune pour l’instant</span>
                        @endforelse
                    </span>
                </span>
                @endif
                @if ($avecAbsences)
                <span class="flex flex-col gap-1 rounded-champ px-4 py-3 bg-matiere-rose">
                    <span class="flex items-start gap-1.5 text-sm font-medium text-texte-2"><x-ui.icone nom="appel" taille="size-4" class="mt-0.5 text-matiere-rose-fonce" />Absences (30 derniers jours)</span>
                    <strong class="text-valeur leading-7 tabular-nums {{ $carte['absences'] > 0 ? 'text-attention' : 'text-matiere-rose-fonce' }}">{{ $carte['absences'] }}</strong>
                </span>
                @endif
                @if ($avecNotes)
                <span class="flex flex-col gap-1 rounded-champ px-4 py-3 bg-matiere-bleu">
                    <span class="flex items-start gap-1.5 text-sm font-medium text-texte-2"><x-ui.icone nom="document" taille="size-4" class="mt-0.5 text-matiere-bleu-fonce" />Bulletins disponibles</span>
                    <strong class="text-valeur leading-7 tabular-nums text-matiere-bleu-fonce">{{ $carte['bulletins'] }}</strong>
                </span>
                @endif
                @if ($carte['finances'])
                    <span class="flex flex-col gap-1 rounded-champ px-4 py-3 bg-matiere-corail">
                        <span class="flex items-start gap-1.5 text-sm font-medium text-texte-2"><x-ui.icone nom="caisse" taille="size-4" class="mt-0.5 text-matiere-corail-fonce" />Reste à payer</span>
                        <strong class="text-valeur leading-7 tabular-nums {{ $carte['finances']['echu'] > 0 ? 'text-erreur' : 'text-matiere-corail-fonce' }}">{{ \App\Domaine\Socle\Support\Montant::formater($reste) }}</strong>
                        {{-- « dont … échu » seulement s'il diffère du reste (sinon le même montant deux fois, déjà sous « Ce jour »). --}}
                        @if ($carte['finances']['echu'] > 0 && $carte['finances']['echu'] < $reste)
                            <span class="text-sm text-erreur">dont {{ \App\Domaine\Socle\Support\Montant::formater($carte['finances']['echu']) }} échu</span>
                        @elseif ($carte['finances']['prochaine'])
                            <span class="text-sm text-texte-2">prochaine échéance le {{ $carte['finances']['prochaine']->date_limite->format('d/m/Y') }}</span>
                        @endif
                    </span>
                @endif
            </span>
            @endif
        </a>
        @foreach ($carte['piecesRefusees'] as $refusee)
            {{-- Pièce refusée par le secrétariat : visible même pour une famille sans e-mail. --}}
            <a href="{{ route('portail.enfant', ['eleve' => $eleve->id, 'rubrique' => 'dossier']) }}" class="-mt-3 flex min-h-12 items-center justify-between gap-3 rounded-panneau border border-erreur/30 bg-erreur-fond px-4 py-3 text-courant text-erreur no-underline">
                <span><span class="font-semibold">Pièce refusée{{ $pourEleve ? '' : ' ('.$eleve->prenoms.')' }} : {{ $refusee['libelle'] }}</span>@if ($refusee['motif']) — {{ $refusee['motif'] }}@endif</span>
                <span class="flex shrink-0 items-center gap-1 font-semibold">Renvoyer<x-ui.icone nom="chevron-droite" taille="size-4" /></span>
            </a>
        @endforeach
        @if ($carte['piecesManquantes'] > 0)
            {{-- Demande du client du 07/12/2026 : la pièce oubliée s'envoie depuis le portail. --}}
            <a href="{{ route('portail.enfant', ['eleve' => $eleve->id, 'rubrique' => 'dossier']) }}" class="-mt-3 flex min-h-12 items-center justify-between gap-3 rounded-panneau border border-attention/30 bg-attention-fond px-4 py-3 text-courant text-attention no-underline">
                <span>{{ $pourEleve ? 'Votre dossier' : 'Dossier de '.$eleve->prenoms }} : {{ $carte['piecesManquantes'] }} pièce{{ $carte['piecesManquantes'] > 1 ? 's' : '' }} à envoyer au secrétariat.</span>
                <span class="flex items-center gap-1 font-semibold">Envoyer<x-ui.icone nom="chevron-droite" taille="size-4" /></span>
            </a>
        @endif
    @empty
        <div class="flex flex-col items-center gap-2 rounded-panneau border border-trait bg-white px-6 py-10 text-center shadow-pose">
            <p class="text-courant font-semibold">{{ $pourEleve ? 'Aucune inscription active' : 'Aucun enfant relié' }}</p>
            <p class="max-w-md text-courant text-texte-2">{{ $pourEleve ? 'Votre inscription de cette année n’est pas encore active, ou l’établissement n’a pas ouvert le portail. Adressez-vous au secrétariat.' : 'Aucun enfant n’est encore relié à votre compte, ou l’établissement n’a pas ouvert le portail. Adressez-vous au secrétariat.' }}</p>
        </div>
    @endforelse

    @include('portail.partiels.reunions')
    @include('portail.partiels.annonces')
@endsection
