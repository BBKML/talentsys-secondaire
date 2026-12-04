<p style="text-align: right;">{{ now()->translatedFormat('j F Y') }}</p>
<p>
    @if ($responsable)
        <strong>{{ trim(($responsable->civilite ? $responsable->civilite.' ' : '').$responsable->nom.' '.$responsable->prenoms) }}</strong><br>
        {{ \App\Domaine\Comptes\Support\Telephone::formater($responsable->telephone) }}@if ($responsable->adresse)<br>{{ $responsable->adresse }}@endif
    @else
        <strong>Aux parents de {{ $inscription->eleve->nomComplet() }}</strong>
    @endif
</p>
