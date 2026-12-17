@extends('pdf.layout')
@section('titre', 'Convocation')
@section('contenu')
    @include('pdf.vie-scolaire.partiels.destinataire')
    <p style="margin-top: 14pt;"><strong>Objet : convocation au conseil de discipline de {{ $inscription->eleve->nomComplet() }} ({{ $inscription->classe->nom }}, matricule {{ $inscription->eleve->matricule }})</strong></p>
    <p>Madame, Monsieur,</p>
    <p>Le conseil de discipline de l’établissement se réunira le <strong>{{ $conseil->date_seance->translatedFormat('l j F Y') }} à {{ $conseil->date_seance->format('H:i') }}</strong> pour examiner la situation de votre enfant.</p>
    <table class="liste">
        <tbody>
            <tr><td style="width: 30%;">Motif</td><td>{{ $conseil->motifDisciplinaire->libelle }}</td></tr>
            <tr><td>Faits reprochés</td><td>{{ $conseil->faits }}</td></tr>
        </tbody>
    </table>
    <p style="margin-top: 10pt;">Votre présence, ainsi que celle de votre enfant, est vivement souhaitée. Vous pouvez présenter vos observations, par écrit ou oralement, et vous faire assister de la personne de votre choix.</p>
    <p>Veuillez agréer, Madame, Monsieur, nos salutations distinguées.</p>
    @if ($signature ?? null)
        <table style="width: 100%; margin-top: 18pt;"><tr><td style="width: 50%;"></td><td style="text-align: center;">
            @include('pdf.partiels.signature', ['signature' => $signature, 'cachet' => $cachet ?? null, 'titre' => 'Le chef d’établissement', 'nom' => '', 'hauteur' => 50])
            <div>{{ $entite->nom }}</div>
        </td></tr></table>
    @else
        <p style="margin-top: 22pt; text-align: right;">Le chef d’établissement<br>{{ $entite->nom }}</p>
    @endif
@endsection
