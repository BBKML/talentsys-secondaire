@props(['entete', 'logo' => null, 'hauteurLogo' => '52pt', 'compact' => false, 'encadre' => false])
{{-- S2-04 : seul en-tête officiel des documents imprimés. `entete` vient de EnteteDocuments::pour()
     (ou du contenu figé d'un bulletin) : lignes officielles à gauche, établissement à droite.
     Variante `encadre` (bulletins, modèle ivoirien) : logo dans un cadre, lignes officielles et nom
     de l'établissement au centre, coordonnées à droite, chacun dans son cadre arrondi. Sans logo ou sans
     coordonnées, leur cadre n'est pas imprimé : pas de cadre vide (critique des documents du 20/12/2026). --}}
@php
    $lignes = $entete['lignes'] ?? $entete['entete'] ?? [];
    $etablissement = $entete['etablissement'] ?? [];
    $coordonnees = collect(['adresse', 'telephone', 'email', 'code_mena', 'autorisation', 'iepp'])->contains(fn ($cle) => filled($etablissement[$cle] ?? null));
@endphp
@if ($compact)
    <div style="font-size: 7.5pt; color: #4d5868; text-transform: uppercase; letter-spacing: 0.2pt; margin-bottom: 3pt;">{{ implode(' · ', $lignes) }}</div>
@elseif ($encadre)
    <table class="entete" style="width: 100%; border-collapse: separate; border-spacing: 0;"><tr>
        @if ($logo)
            <td style="width: 60pt; height: 50pt; border: 0.75pt solid #2b3442; text-align: center; vertical-align: middle; padding: 2pt;">
                <img src="{{ $logo }}" alt="" style="max-height: {{ $hauteurLogo }}; max-width: 54pt;">
            </td>
            <td style="width: 5pt;"></td>
        @endif
        <td style="border: 1pt solid #2b3442; border-radius: 7pt; padding: 3pt 6pt; text-align: center; vertical-align: middle;">
            @foreach ($lignes as $ligne)
                <div class="{{ $loop->index === 1 ? 'devise' : 'officiel' }}">{{ $ligne }}</div>
            @endforeach
            <div style="font-weight: 700; font-size: 9pt; margin-top: 2pt;">{{ $etablissement['nom'] ?? '' }}</div>
        </td>
        @if ($coordonnees)
            <td style="width: 5pt;"></td>
            <td style="width: 39%; border: 1pt solid #2b3442; border-radius: 7pt; padding: 3pt 7pt; vertical-align: middle;">
                <table style="width: 100%; border-collapse: collapse;"><tr>
                    <td style="padding: 0; line-height: 11pt;">
                        @if ($etablissement['adresse'] ?? null)<div>Adresse : <strong>{{ $etablissement['adresse'] }}</strong></div>@endif
                        @if ($etablissement['telephone'] ?? null)<div>Téléphone : <strong>{{ $etablissement['telephone'] }}</strong></div>@endif
                        @if ($etablissement['email'] ?? null)<div>E-mail : <strong>{{ $etablissement['email'] }}</strong></div>@endif
                    </td>
                    <td style="padding: 0; line-height: 11pt; text-align: right; white-space: nowrap;">
                        @if ($etablissement['code_mena'] ?? null)<div>Code : <strong>{{ $etablissement['code_mena'] }}</strong></div>@endif
                        @if ($etablissement['autorisation'] ?? null)<div>Autorisation : <strong>{{ $etablissement['autorisation'] }}</strong></div>@endif
                        @if ($etablissement['iepp'] ?? null)<div>IEPP : <strong>{{ $etablissement['iepp'] }}</strong></div>@endif
                    </td>
                </tr></table>
            </td>
        @endif
    </tr></table>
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
