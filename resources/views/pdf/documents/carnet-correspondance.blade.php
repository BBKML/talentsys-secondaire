@extends('pdf.documents.officiel')

@section('corps')
    <table style="width: 100%; margin-bottom: 18pt; border-collapse: collapse;">
        <tr>
            <td style="width: 90pt; vertical-align: top;">
                @if ($photo)
                    <img src="{{ $photo }}" alt="" style="width: 78pt; height: 98pt; border: 0.75pt solid #cdd2da;">
                @else
                    <div style="width: 78pt; height: 98pt; border: 0.75pt solid #cdd2da;"></div>
                @endif
            </td>
            <td style="vertical-align: top;">
                <div style="font-size: 15pt; font-weight: 700;">{{ $eleve->nom }} {{ $eleve->prenoms }}</div>
                <p style="margin-top: 8pt;">Classe : <strong>{{ $inscription->classe->nom }}</strong></p>
                <p>Matricule : <strong>{{ $eleve->matricule }}</strong></p>
                <p>Année scolaire : <strong>{{ $annee->libelle }}</strong></p>
            </td>
        </tr>
    </table>

    <h2 style="font-size: 14pt; border-bottom: 1pt solid #cdd2da; padding-bottom: 4pt;">Emploi du temps</h2>
    <table style="width: 100%; border-collapse: collapse; font-size: 9.5pt;">
        <thead>
            <tr style="background: #eef1f5;">
                <th style="padding: 5pt; text-align: left; border: 0.5pt solid #cdd2da;">Jour</th>
                <th style="padding: 5pt; text-align: left; border: 0.5pt solid #cdd2da;">Horaire</th>
                <th style="padding: 5pt; text-align: left; border: 0.5pt solid #cdd2da;">Matière</th>
                <th style="padding: 5pt; text-align: left; border: 0.5pt solid #cdd2da;">Enseignant</th>
                <th style="padding: 5pt; text-align: left; border: 0.5pt solid #cdd2da;">Salle</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($coursCarnet as $cours)
                <tr>
                    <td style="padding: 5pt; border: 0.5pt solid #cdd2da;">{{ $cours->libelleJour() }}{{ $cours->semaine ? ' · semaine '.$cours->semaine : '' }}</td>
                    <td style="padding: 5pt; border: 0.5pt solid #cdd2da;">{{ $cours->creneau->horaire() }}</td>
                    <td style="padding: 5pt; border: 0.5pt solid #cdd2da;">{{ $cours->matiere->libelle_court }}</td>
                    <td style="padding: 5pt; border: 0.5pt solid #cdd2da;">{{ $cours->personnel->nomComplet() }}</td>
                    <td style="padding: 5pt; border: 0.5pt solid #cdd2da;">{{ $cours->salle?->nom ?? '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h2 style="font-size: 14pt; margin-top: 20pt; border-bottom: 1pt solid #cdd2da; padding-bottom: 4pt;">Règlement intérieur</h2>
    <div style="white-space: pre-line;">{{ $reglement }}</div>
@endsection
