@extends('pdf.layout')
@section('titre', 'Convocation')
@section('officiel', '1')
@section('contenu')
    @include('pdf.vie-scolaire.partiels.destinataire')
    <p style="margin-top: 14pt;"><strong>Objet : convocation au conseil de discipline de {{ $inscription->eleve->nomComplet() }} ({{ $inscription->classe->nom }}, matricule {{ $inscription->eleve->matricule }})</strong></p>
    <p>Madame, Monsieur,</p>
    <p>Le conseil de discipline de l’établissement se réunira le <strong>{{ \App\Domaine\Socle\Support\Redaction::date($conseil->date_seance, true) }} à {{ $conseil->date_seance->format('H\hi') }}</strong> pour examiner la situation de votre enfant.</p>
    <table class="liste">
        <tbody>
            <tr><td style="width: 30%;">Motif</td><td>{{ $conseil->motifDisciplinaire->libelle }}</td></tr>
            <tr><td>Faits reprochés</td><td>{{ $conseil->faits }}</td></tr>
        </tbody>
    </table>
    <p style="margin-top: 10pt;">Votre présence, ainsi que celle de votre enfant, est vivement souhaitée. Vous pouvez présenter vos observations, par écrit ou oralement, et vous faire assister de la personne de votre choix.</p>
    <p>Veuillez agréer, Madame, Monsieur, nos salutations distinguées.</p>
    <table class="signatures" style="width: 100%; margin-top: 16pt;"><tr>
        <td style="width: 50%; vertical-align: top;"></td>
        <td style="text-align: center; vertical-align: top;">
            @include('pdf.partiels.signature', ['signature' => $signature ?? null, 'cachet' => $cachet ?? null, 'titre' => $entite->signataire_titre ?? 'Le chef d’établissement', 'nom' => $entite->signataire_nom ?? '', 'hauteur' => 55])
        </td>
    </tr></table>
@endsection
