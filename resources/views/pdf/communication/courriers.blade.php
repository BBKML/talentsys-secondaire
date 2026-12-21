@extends('pdf.layout')
@section('titre', 'Courrier aux parents')
{{-- Une lettre par page, chacune avec l'en-tête officiel, le lieu et la date (critique des documents du 20/12/2026). --}}
@section('lettres', '1')
@section('contenu')
    @foreach ($courriers as $courrier)
        <div class="lettre" style="{{ $loop->last ? '' : 'page-break-after: always;' }}">
            @include('pdf.partiels.entete-officiel')
            <p style="text-align: right;">{{ \App\Domaine\Socle\Support\Redaction::lieuEtDate($entite, $courrier->created_at) }}</p>
            <div class="bloc-droite" style="margin-top: 8pt;"><strong>{{ $courrier->destinataire }}</strong></div>
            <p class="objet">Objet : {{ $courrier->sujet }}</p>
            <p style="white-space: pre-line;">{{ $courrier->contenu }}</p>
            <table class="signatures" style="width: 100%; margin-top: 18pt;"><tr>
                <td style="width: 50%;"></td>
                <td style="text-align: center; vertical-align: top;">
                    @include('pdf.partiels.signature', ['signature' => null, 'cachet' => null, 'titre' => 'Le secrétariat', 'nom' => '', 'hauteur' => 50])
                </td>
            </tr></table>
        </div>
    @endforeach
@endsection
