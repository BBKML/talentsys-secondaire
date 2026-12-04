@extends('pdf.layout')
@section('titre', 'Courrier aux parents')
@section('contenu')
    @foreach ($courriers as $courrier)
        <div style="{{ $loop->last ? '' : 'page-break-after: always;' }}">
            <p style="text-align: right;">{{ $courrier->created_at->translatedFormat('j F Y') }}</p>
            <p><strong>{{ $courrier->destinataire }}</strong></p>
            <p style="margin-top: 14pt;"><strong>Objet : {{ $courrier->sujet }}</strong></p>
            <p style="white-space: pre-line;">{{ $courrier->contenu }}</p>
            <p style="margin-top: 22pt; text-align: right;">Le secrétariat<br>{{ $entite->nom }}</p>
        </div>
    @endforeach
@endsection
