@extends('layouts.portail')
@section('titre', 'Accueil')
@section('contenu')
    <h1 class="text-[24px] leading-8 font-semibold">Bonjour {{ $parent->prenoms }}</h1>

    @forelse ($enfants as $enfant)
        @php
            $carte = $enfant['carte'];
            $eleve = $enfant['eleve'];
        @endphp
        <a href="{{ route('portail.enfant', $eleve->id) }}" class="flex flex-col gap-3 rounded-xl border border-trait bg-white p-4 text-texte no-underline hover:border-encre-600">
            <span class="flex items-baseline justify-between gap-3">
                <span class="text-[18px] font-semibold">{{ $eleve->prenoms }} {{ $eleve->nom }}</span>
                <span class="text-sm text-texte-2">{{ $enfant['inscription']->classe->nom }}</span>
            </span>
            <span class="flex flex-col gap-1 text-[15px]">
                <span><span class="text-texte-2">Dernières notes :</span>
                    @forelse ($carte['notes'] as $note)
                        {{ $loop->first ? '' : ' · ' }}{{ $note->evaluation->matiere->libelle_court ?: $note->evaluation->matiere->libelle }} <strong>{{ $note->affichage() }}</strong>/{{ rtrim(rtrim($note->evaluation->bareme, '0'), '.') }}
                    @empty
                        aucune pour l’instant
                    @endforelse
                </span>
                <span><span class="text-texte-2">Absences (30 derniers jours) :</span> <strong class="{{ $carte['absences'] > 0 ? 'text-attention' : '' }}">{{ $carte['absences'] }}</strong></span>
                @if ($carte['finances'])
                    <span><span class="text-texte-2">Reste à payer :</span> <strong class="{{ $carte['finances']['echu'] > 0 ? 'text-erreur' : '' }}">{{ \App\Domaine\Socle\Support\Montant::formater($carte['finances']['reste'] + $carte['finances']['arrieres']) }}</strong>
                        @if ($carte['finances']['echu'] > 0) · dont {{ \App\Domaine\Socle\Support\Montant::formater($carte['finances']['echu']) }} échu @elseif ($carte['finances']['prochaine']) · prochaine échéance le {{ $carte['finances']['prochaine']->date_limite->format('d/m/Y') }} @endif
                    </span>
                @endif
                <span><span class="text-texte-2">Bulletins disponibles :</span> {{ $carte['bulletins'] }}</span>
            </span>
        </a>
    @empty
        <p class="rounded-xl border border-trait bg-white p-4 text-[15px]">Aucun enfant n’est encore relié à votre compte. Adressez-vous au secrétariat.</p>
    @endforelse

    @include('portail.partiels.annonces')
@endsection
