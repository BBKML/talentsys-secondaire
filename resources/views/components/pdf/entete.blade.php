@props(['entete', 'logo' => null, 'hauteurLogo' => '52pt', 'compact' => false])
{{-- S2-04 : seul en-tête officiel des documents imprimés. `entete` vient de EnteteDocuments::pour()
     (ou du contenu figé d'un bulletin) : lignes officielles à gauche, établissement à droite. --}}
@php
    $lignes = $entete['lignes'] ?? $entete['entete'] ?? [];
    $etablissement = $entete['etablissement'] ?? [];
@endphp
@if ($compact)
    <div style="font-size: 7.5pt; color: #4d5868; text-transform: uppercase; letter-spacing: 0.2pt; margin-bottom: 3pt;">{{ implode(' · ', $lignes) }}</div>
@else
    <table class="entete" style="width: 100%;"><tr>
        <td style="width: 38%;">
            @foreach ($lignes as $ligne)
                <div class="{{ $loop->index === 1 ? 'devise' : 'officiel' }}">{{ $ligne }}</div>
            @endforeach
        </td>
        <td style="width: 24%; text-align: center;">
            @if ($logo)<img src="{{ $logo }}" alt="" style="max-height: {{ $hauteurLogo }}; max-width: 110pt;">@endif
        </td>
        <td style="width: 38%;" class="etablissement">
            <strong>{{ $etablissement['nom'] ?? '' }}</strong>
            @if ($etablissement['adresse'] ?? null)<div class="discret">{{ $etablissement['adresse'] }}</div>@endif
            @if ($etablissement['telephone'] ?? null)<div class="discret">Tél. {{ $etablissement['telephone'] }}</div>@endif
            @if ($etablissement['iepp'] ?? null)<div class="discret">IEPP de {{ $etablissement['iepp'] }}</div>@endif
            @if ($etablissement['code_mena'] ?? null)<div class="discret">Code MENA : {{ $etablissement['code_mena'] }}</div>@endif
            @if ($etablissement['autorisation'] ?? null)<div class="discret">Autorisation n° {{ $etablissement['autorisation'] }}</div>@endif
        </td>
    </tr></table>
@endif
