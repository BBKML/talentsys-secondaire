<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $apparenceNom ?? 'TalentSys Secondaire' }}</title>
    @include('layouts.icone-onglet')
    @livewireStyles
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @if ($apparenceCss ?? null)
        <style>{!! $apparenceCss !!}</style>
    @endif
</head>
<body class="bg-texte">
{{ $slot }}
@livewireScriptConfig
</body>
</html>
