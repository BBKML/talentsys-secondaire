@extends('pdf.layout')
@section('titre', 'Notification de sanction')
@section('contenu')
    @include('pdf.vie-scolaire.partiels.destinataire')
    <p style="margin-top: 14pt;"><strong>Objet : {{ $sanction->type->libelle }} de {{ $inscription->eleve->nomComplet() }} ({{ $inscription->classe->nom }}, matricule {{ $inscription->eleve->matricule }})</strong></p>
    <p>Madame, Monsieur,</p>
    <p>Nous vous informons que votre enfant <strong>{{ $inscription->eleve->nomComplet() }}</strong> a fait l’objet de la sanction suivante : <strong>{{ mb_strtolower($sanction->intitule()) }}</strong>.</p>
    <table class="liste">
        <tbody>
            <tr><td style="width: 30%;">Motif</td><td>{{ $sanction->motifDisciplinaire->libelle }}</td></tr>
            <tr><td>Date des faits</td><td>{{ $sanction->date_faits->format('d/m/Y') }}</td></tr>
            @if ($sanction->description)<tr><td>Faits</td><td>{{ $sanction->description }}</td></tr>@endif
            @if ($sanction->date_debut && $sanction->date_fin)<tr><td>Période d’exclusion</td><td>du {{ $sanction->date_debut->format('d/m/Y') }} au {{ $sanction->date_fin->format('d/m/Y') }} inclus</td></tr>@endif
        </tbody>
    </table>
    @if ($sanction->date_debut && $sanction->date_fin)
        <p style="margin-top: 10pt;">Pendant cette période, votre enfant ne doit pas se présenter dans l’établissement. Il reprendra les cours le jour de classe suivant, accompagné de l’un de ses parents.</p>
    @endif
    <p style="margin-top: 10pt;">Nous comptons sur votre collaboration pour que cette situation ne se reproduise pas. La vie scolaire reste à votre disposition pour en parler.</p>
    <p>Veuillez agréer, Madame, Monsieur, nos salutations distinguées.</p>
    <table style="width: 100%; margin-top: 22pt;"><tr>
        <td style="width: 50%;" class="discret">Signature du parent, précédée de « Lu et pris connaissance » :</td>
        @if ($signature ?? null)
            <td style="text-align: center;">
                @include('pdf.partiels.signature', ['signature' => $signature, 'cachet' => $cachet ?? null, 'titre' => 'La vie scolaire', 'nom' => '', 'hauteur' => 45])
                <div>{{ $entite->nom }}</div>
            </td>
        @else
            <td style="text-align: right;">La vie scolaire<br>{{ $entite->nom }}</td>
        @endif
    </tr></table>
@endsection
