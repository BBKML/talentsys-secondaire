<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Procès-verbal du conseil de classe</title>
    @include('pdf.evaluations.partiels.pv-conseil-styles')
</head>
<body>
    <div class="pied">
        {{ $entite->nom }} · Procès-verbal du conseil de classe · {{ $classe->nom }} · {{ $periode->libelle }}
        @if ($projet) · PROJET non validé @else · version {{ $conseil->pv_version }} validée le {{ $conseil->pv_valide_le?->format('d/m/Y') }} @endif
    </div>

    @include('pdf.evaluations.partiels.pv-conseil-corps')
</body>
</html>
