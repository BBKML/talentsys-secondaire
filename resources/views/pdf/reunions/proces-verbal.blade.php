@extends('pdf.layout')
@section('titre', 'Procès-verbal de réunion')
@section('contenu')
    @php
        $presents = $participants->where('present', true);
        $absents = $participants->filter(fn ($p) => $p->convoque_le !== null && $p->present !== true);
    @endphp
    <p>
        <strong>{{ $reunion->titre }}</strong> · {{ $reunion->type->libelle() }}<br>
        Le {{ $reunion->debut_le->translatedFormat('l j F Y') }} à {{ $reunion->debut_le->format('H\hi') }}@if ($reunion->lieu), {{ $reunion->lieu }}@endif@if ($reunion->en_ligne){{ $reunion->lieu ? ' et en ligne' : ', en ligne' }}@endif.
        <br>Version {{ $reunion->pv_version }}@if ($reunion->pv_version > 1 && $reunion->pv_motif_correction) (correction : {{ $reunion->pv_motif_correction }})@endif.
        @if ($visa)
            <br>Validé le {{ $visa['le']->format('d/m/Y à H:i') }} par {{ $visa['par']->prenoms }} {{ $visa['par']->nom }}.
        @else
            <br><strong>PROJET</strong> : procès-verbal non validé.
        @endif
    </p>

    @if ($reunion->ordre_du_jour)
        <h2 style="font-size: 12pt; margin: 12pt 0 4pt;">Ordre du jour</h2>
        <p style="white-space: pre-line;">{{ $reunion->ordre_du_jour }}</p>
    @endif

    <h2 style="font-size: 12pt; margin: 12pt 0 4pt;">Présents ({{ $presents->count() }})</h2>
    @if ($presents->isEmpty())
        <p>Présences non notées.</p>
    @else
        <table class="liste">
            <tbody>
                @foreach ($presents as $participant)
                    <tr><td>{{ $participant->nom }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif
    @if ($absents->isNotEmpty())
        <p class="discret">Convoqués absents : {{ $absents->count() }}.</p>
    @endif

    <h2 style="font-size: 12pt; margin: 12pt 0 4pt;">Compte rendu</h2>
    <p style="white-space: pre-line;">{{ $reunion->pv_contenu }}</p>

    <table style="width: 100%; margin-top: 26pt;"><tr>
        <td>Le secrétaire de séance</td>
        <td style="text-align: right;">Le chef d’établissement</td>
    </tr></table>
@endsection
