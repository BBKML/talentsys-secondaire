<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Carte scolaire {{ $numero }}</title>
    <style>
        @font-face { font-family: 'Source Sans 3'; font-weight: 400; src: url('{{ $police('SourceSans3-Regular.ttf') }}') format('truetype'); }
        @font-face { font-family: 'Source Sans 3'; font-weight: 700; src: url('{{ $police('SourceSans3-Bold.ttf') }}') format('truetype'); }
        @page { margin: 0; }
        body { font-family: 'Source Sans 3', sans-serif; margin: 0; color: #16202e; font-size: 6.5pt; line-height: 1.25; }
        .bandeau { background: {{ app(\App\Domaine\Socle\Services\Apparence::class)->couleur($entite->id) }}; color: #ffffff; padding: 4pt 6pt; font-weight: 700; font-size: 7pt; }
        td { vertical-align: top; }
    </style>
</head>
<body>
    <table class="bandeau" style="width: 100%;"><tr>
        <td>{{ $entite->nom }}</td>
        <td style="text-align: right; font-weight: 400;">CARTE SCOLAIRE {{ $annee->libelle }}</td>
    </tr></table>
    <table style="width: 100%; padding: 5pt 6pt 0;"><tr>
        <td style="width: 52pt;">
            @if ($photo)<img src="{{ $photo }}" alt="" style="width: 48pt; height: 60pt; border: 0.5pt solid #cdd2da;">@else<div style="width: 48pt; height: 60pt; border: 0.5pt solid #cdd2da;"></div>@endif
        </td>
        <td style="padding-left: 4pt;">
            <div style="font-size: 9pt; font-weight: 700;">{{ $eleve->nom }}</div>
            <div style="font-size: 8pt; margin-bottom: 3pt;">{{ $eleve->prenoms }}</div>
            <div>Classe : <strong>{{ $inscription->classe->nom }}</strong></div>
            <div>Matricule : <strong>{{ $eleve->matricule }}</strong></div>
            <div>{{ $eleve->sexe === 'F' ? 'Née' : 'Né' }} le {{ $eleve->date_naissance->format('d/m/Y') }}</div>
            <div>{{ $inscription->statut_affectation->libelle() }}{{ $eleve->sexe === 'F' ? 'e' : '' }}</div>
        </td>
        <td style="width: 48pt; text-align: right;">
            <img src="{{ $qr }}" alt="" style="width: 46pt; height: 46pt;">
            <div style="font-size: 5pt; color: #4d5868; margin-top: 1pt;">{{ $numero }}</div>
        </td>
    </tr></table>
</body>
</html>
