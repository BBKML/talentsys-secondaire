{{-- Bloc de signature de l'établissement (Paramètres › Signatures, demande du 17/12/2026) :
     délégation éventuelle, fonction, cachet et signature côte à côte, nom. Sans signature
     déposée pour ce document : le titre et le nom par défaut, le cachet, la place de la
     signature à la main.
     Variables : $signature (Signatures::pour, ou null), $cachet (image, ou null), $titre, $nom,
     $hauteur (en points, hauteur des images). --}}
@php
    $signature ??= null;
    $cachet ??= null;
    $hauteurImages = $hauteur ?? 60;
    $imageSignature = $signature['image'] ?? null;
@endphp
@if ($signature && $signature['delegation'])
    <div style="font-size: 85%;">{{ \App\Domaine\Socle\Services\Signatures::DELEGATION }},</div>
@endif
<div style="font-weight: 600;">{{ $signature['fonction'] ?? $titre }}</div>
@if ($cachet || $imageSignature)
    <div style="margin: 3pt 0; white-space: nowrap;">
        @if ($cachet)<img src="{{ $cachet }}" alt="" style="max-height: {{ $hauteurImages }}pt; max-width: {{ $hauteurImages * 2 }}pt; vertical-align: middle;">@endif
        @if ($imageSignature)<img src="{{ $imageSignature }}" alt="" style="max-height: {{ $hauteurImages }}pt; max-width: {{ $hauteurImages * 2.4 }}pt; vertical-align: middle;@if ($cachet) margin-left: 4pt;@endif">@endif
    </div>
@else
    <div style="height: {{ $hauteurImages }}pt;"></div>
@endif
<div>{{ $signature['nom'] ?? $nom }}</div>
