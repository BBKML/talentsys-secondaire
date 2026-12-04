<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <style>
        @font-face { font-family: 'Source Sans 3'; src: url('{{ $police('SourceSans3-Regular.ttf') }}') format('truetype'); font-weight: 400; }
        @font-face { font-family: 'Source Sans 3'; src: url('{{ $police('SourceSans3-Semibold.ttf') }}') format('truetype'); font-weight: 600; }
        body { font-family: 'Source Sans 3', sans-serif; color: #172033; font-size: 13pt; }
        .entete { border-bottom: 1px solid #cbd1dc; padding-bottom: 12px; margin-bottom: 28px; }
        .muted { color: #667085; font-size: 10pt; }
        .message { margin-top: 24px; white-space: pre-wrap; line-height: 1.5; }
    </style>
</head>
<body>
    <header class="entete">
        <strong>{{ $mot->inscription->entite->nom ?? config('app.name') }}</strong>
        <div class="muted">{{ $mot->inscription->eleve->nomComplet() }} · {{ $mot->inscription->classe->nom }} · {{ $mot->inscription->anneeScolaire->libelle }}</div>
    </header>
    <h1>{{ $mot->objet }}</h1>
    <p class="muted">Aux responsables de {{ $mot->inscription->eleve->prenoms }} {{ $mot->inscription->eleve->nom }} · {{ $mot->cree_le->format('d/m/Y') }}</p>
    <div class="message">{{ $mot->contenu }}</div>
    <p class="message">Cordialement,<br>{{ $mot->auteur->nomComplet() }}</p>
</body>
</html>
