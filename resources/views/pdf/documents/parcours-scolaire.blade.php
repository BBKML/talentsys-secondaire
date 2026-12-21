@extends('pdf.documents.officiel')
@section('corps')
    @include('pdf.documents.partiels.soussigne', ['verbe' => 'certifie'])
    <p class="nom">{{ $eleve->nom }} {{ $eleve->prenoms }}</p>
    <p>{{ $eleve->sexe === 'F' ? 'née' : 'né' }} le {{ $eleve->date_naissance->format('d/m/Y') }}@if ($eleve->lieu_naissance) à {{ $eleve->lieu_naissance }}@endif, matricule {{ $eleve->matricule }}, a suivi la scolarité suivante :</p>
    <table style="width: 100%; border-collapse: collapse; margin: 8pt 0; font-size: 9.5pt;">
        <thead><tr><th style="border: 0.5pt solid #999; padding: 3pt 4pt; text-align: left;">Année</th><th style="border: 0.5pt solid #999; padding: 3pt 4pt; text-align: left;">Établissement</th><th style="border: 0.5pt solid #999; padding: 3pt 4pt; text-align: left;">Classe</th><th style="border: 0.5pt solid #999; padding: 3pt 4pt; text-align: right;">Moyenne</th><th style="border: 0.5pt solid #999; padding: 3pt 4pt; text-align: right;">Rang</th><th style="border: 0.5pt solid #999; padding: 3pt 4pt; text-align: left;">Décision</th><th style="border: 0.5pt solid #999; padding: 3pt 4pt; text-align: left;">Examen</th></tr></thead>
        <tbody>
            @foreach ($parcours as $ligne)
                <tr>
                    <td style="border: 0.5pt solid #999; padding: 3pt 4pt;">{{ $ligne['annee'] }}</td>
                    <td style="border: 0.5pt solid #999; padding: 3pt 4pt;">{{ $ligne['etablissement'] }}</td>
                    <td style="border: 0.5pt solid #999; padding: 3pt 4pt;">{{ $ligne['classe'] }}@if ($ligne['serie'] && ! str_contains($ligne['classe'], $ligne['serie'])) ({{ $ligne['serie'] }})@endif</td>
                    <td style="border: 0.5pt solid #999; padding: 3pt 4pt; text-align: right;">{{ $ligne['moyenne'] ?? '—' }}</td>
                    <td style="border: 0.5pt solid #999; padding: 3pt 4pt; text-align: right;">{{ $ligne['rang'] ?? '—' }}</td>
                    <td style="border: 0.5pt solid #999; padding: 3pt 4pt;">{{ \App\Domaine\Socle\Support\Redaction::accorder($ligne['decision'] ?? '—', $eleve->sexe) }}</td>
                    <td style="border: 0.5pt solid #999; padding: 3pt 4pt;">{{ $ligne['examen'] ?? '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p style="font-size: 9pt;">Années passées dans l’établissement : résultats des bulletins annuels validés. Années antérieures : d’après le dossier de l’élève.</p>
    <p>En foi de quoi, le présent relevé lui est délivré pour servir et valoir ce que de droit.</p>
@endsection
