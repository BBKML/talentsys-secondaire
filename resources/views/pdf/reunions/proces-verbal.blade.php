@extends('pdf.layout')
@section('titre', 'Procès-verbal de réunion')
@section('officiel', '1')
@section('styles')
    table.presents td { width: 33%; padding: 2pt 6pt 2pt 0; vertical-align: top; }
    .signatures .place { height: 50pt; }
@endsection
@section('contenu')
    @php
        $presents = $participants->where('present', true);
        $absents = $participants->filter(fn ($p) => $p->convoque_le !== null && $p->present !== true);
    @endphp
    <p>
        <strong>{{ $reunion->titre }}</strong>@if (mb_strtolower(trim($reunion->titre)) !== mb_strtolower($reunion->type->libelle())) · {{ $reunion->type->libelle() }}@endif<br>
        Le {{ \App\Domaine\Socle\Support\Redaction::date($reunion->debut_le, true) }} à {{ $reunion->debut_le->format('H\hi') }}@if ($reunion->lieu), {{ $reunion->lieu }}@endif@if ($reunion->en_ligne){{ $reunion->lieu ? ' et en ligne' : ', en ligne' }}@endif.
        @if ($reunion->pv_version > 1)
            <br>Version {{ $reunion->pv_version }}@if ($reunion->pv_motif_correction) (correction : {{ $reunion->pv_motif_correction }})@endif.
        @endif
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
        {{-- Trois noms par ligne : une longue liste de parents tient en peu de place. --}}
        <table class="presents" style="width: 100%;">
            @foreach ($presents->chunk(3) as $ligne)
                <tr>@foreach ($ligne as $participant)<td>{{ $participant->nom }}</td>@endforeach</tr>
            @endforeach
        </table>
    @endif
    @if ($absents->isNotEmpty())
        <p class="discret">{{ $absents->count() > 1 ? 'Convoqués absents' : 'Convoqué absent' }} : {{ $absents->count() }}.</p>
    @endif

    <h2 style="font-size: 12pt; margin: 12pt 0 4pt;">Compte rendu</h2>
    <p style="white-space: pre-line;">{{ $reunion->pv_contenu }}</p>

    <p style="margin-top: 18pt;">{{ \App\Domaine\Socle\Support\Redaction::faitLe($entite, $visa['le'] ?? $reunion->debut_le) }}.</p>
    <table class="signatures" style="width: 100%; margin-top: 6pt;"><tr>
        <td style="width: 50%; text-align: center; vertical-align: top;"><div style="font-weight: 600;">Le secrétaire de séance</div><div class="place"></div></td>
        <td style="width: 50%; text-align: center; vertical-align: top;"><div style="font-weight: 600;">Le chef d’établissement</div><div class="place"></div>@if ($visa){{ $visa['par']->prenoms }} {{ $visa['par']->nom }}@endif</td>
    </tr></table>
@endsection
