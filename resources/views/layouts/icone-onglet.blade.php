{{-- Icône de l'onglet du navigateur : le logo du campus s'il en a un (ApparenceComposer), sinon la marque TalentSys. --}}
@if ($apparenceIcone ?? null)
    <link rel="icon" type="image/png" href="{{ $apparenceIcone }}">
@else
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="32x32">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
@endif
