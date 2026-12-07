@extends('layouts.portail')
@section('titre', 'Accueil')
@section('contenu')
    <div class="flex flex-col gap-1">
        <p class="text-sm text-texte-2">{{ ucfirst(now()->translatedFormat('l j F Y')) }}</p>
        <h1 class="text-[26px] leading-8 font-semibold tracking-[-0.01em]">Bonjour {{ $parent->prenoms }}</h1>
        @if (count($enfants) > 0)
            <p class="text-[15px] text-texte-2">{{ $pourEleve ? 'Votre scolarité' : 'Le suivi de '.(count($enfants) > 1 ? 'vos enfants' : 'votre enfant') }} en un coup d’œil.</p>
        @endif
    </div>

    @forelse ($enfants as $enfant)
        @php
            $carte = $enfant['carte'];
            $eleve = $enfant['eleve'];
            $reste = $carte['finances'] ? $carte['finances']['reste'] + $carte['finances']['arrieres'] : null;
        @endphp
        <a href="{{ route('portail.enfant', $eleve->id) }}" class="group flex flex-col overflow-hidden rounded-panneau border border-trait bg-white text-texte no-underline shadow-pose transition-[border-color,box-shadow] duration-150 hover:border-encre-200 hover:shadow-[0_4px_14px_rgb(23_28_38/0.07)]">
            <span class="flex items-center gap-3 px-4 pt-4 pb-3">
                <x-ui.photo-eleve :eleve="$eleve" :portail="true" taille="size-11" texte="text-[15px]" couleurs="bg-encre-600 text-white" />
                <span class="flex min-w-0 flex-1 flex-col">
                    <span class="truncate text-[18px] font-semibold">{{ $eleve->prenoms }} {{ $eleve->nom }}</span>
                    <span class="text-sm text-texte-2">{{ $enfant['inscription']->classe->nom }}</span>
                </span>
                <span class="flex items-center gap-1 text-sm font-semibold text-encre-700">Tout voir<x-ui.icone nom="chevron-droite" taille="size-4" class="transition-transform group-hover:translate-x-0.5" /></span>
            </span>
            <div class="px-4 pb-4">@include('portail.partiels.aujourdhui', ['aujourdhui' => $carte['aujourdhui'], 'avecFinances' => $carte['finances'] !== null])</div>
            <span class="grid grid-cols-2 border-t border-trait-doux text-[15px] {{ $carte['finances'] ? 'sm:grid-cols-4' : 'sm:grid-cols-3' }}">
                <span class="col-span-2 flex flex-col gap-1 border-b border-trait-doux px-4 py-3 sm:col-span-1 sm:border-r sm:border-b-0">
                    <span class="text-sm text-texte-2">Dernières notes :</span>
                    <span class="leading-6">
                        @forelse ($carte['notes'] as $note)
                            {{ $loop->first ? '' : ' · ' }}{{ $note->evaluation->matiere->libelle_court ?: $note->evaluation->matiere->libelle }} <strong class="tabular-nums">{{ $note->affichage() }}</strong>/{{ rtrim(rtrim($note->evaluation->bareme, '0'), '.') }}
                        @empty
                            <span class="text-texte-3">aucune pour l’instant</span>
                        @endforelse
                    </span>
                </span>
                <span class="flex flex-col gap-1 border-r border-trait-doux px-4 py-3">
                    <span class="text-sm text-texte-2">Absences (30 derniers jours) :</span>
                    <strong class="text-[20px] leading-7 tabular-nums {{ $carte['absences'] > 0 ? 'text-attention' : '' }}">{{ $carte['absences'] }}</strong>
                </span>
                <span class="flex flex-col gap-1 px-4 py-3 {{ $carte['finances'] ? 'sm:border-r sm:border-trait-doux' : '' }}">
                    <span class="text-sm text-texte-2">Bulletins disponibles :</span>
                    <strong class="text-[20px] leading-7 tabular-nums">{{ $carte['bulletins'] }}</strong>
                </span>
                @if ($carte['finances'])
                    <span class="col-span-2 flex flex-col gap-1 border-t border-trait-doux px-4 py-3 sm:col-span-1 sm:border-t-0">
                        <span class="text-sm text-texte-2">Reste à payer :</span>
                        <strong class="text-[20px] leading-7 tabular-nums {{ $carte['finances']['echu'] > 0 ? 'text-erreur' : '' }}">{{ \App\Domaine\Socle\Support\Montant::formater($reste) }}</strong>
                        @if ($carte['finances']['echu'] > 0)
                            <span class="text-sm text-erreur">dont {{ \App\Domaine\Socle\Support\Montant::formater($carte['finances']['echu']) }} échu</span>
                        @elseif ($carte['finances']['prochaine'])
                            <span class="text-sm text-texte-2">prochaine échéance le {{ $carte['finances']['prochaine']->date_limite->format('d/m/Y') }}</span>
                        @endif
                    </span>
                @endif
            </span>
        </a>
        @if ($carte['piecesManquantes'] > 0)
            {{-- Demande du client du 07/12/2026 : la pièce oubliée s'envoie depuis le portail. --}}
            <a href="{{ route('portail.enfant', ['eleve' => $eleve->id, 'rubrique' => 'dossier']) }}" class="-mt-3 flex min-h-12 items-center justify-between gap-3 rounded-panneau border border-attention/30 bg-attention-fond px-4 py-3 text-[15px] text-attention no-underline">
                <span>{{ $pourEleve ? 'Votre dossier' : 'Dossier de '.$eleve->prenoms }} : {{ $carte['piecesManquantes'] }} pièce{{ $carte['piecesManquantes'] > 1 ? 's' : '' }} à envoyer au secrétariat.</span>
                <span class="flex items-center gap-1 font-semibold">Envoyer<x-ui.icone nom="chevron-droite" taille="size-4" /></span>
            </a>
        @endif
    @empty
        <div class="flex flex-col items-center gap-2 rounded-panneau border border-trait bg-white px-6 py-10 text-center shadow-pose">
            <p class="text-base font-semibold">{{ $pourEleve ? 'Aucune inscription active' : 'Aucun enfant relié' }}</p>
            <p class="max-w-md text-[15px] text-texte-2">{{ $pourEleve ? 'Votre inscription de cette année n’est pas encore active. Adressez-vous au secrétariat.' : 'Aucun enfant n’est encore relié à votre compte. Adressez-vous au secrétariat.' }}</p>
        </div>
    @endforelse

    @include('portail.partiels.annonces')
@endsection
