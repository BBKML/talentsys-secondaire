{{-- Lieu et date, puis destinataire à droite (place de la fenêtre des enveloppes), comme l'usage des courriers. --}}
<p style="text-align: right;">{{ \App\Domaine\Socle\Support\Redaction::lieuEtDate($entite, now()) }}</p>
<div class="bloc-droite" style="margin-top: 8pt;">
    @if ($responsable)
        <strong>{{ trim(($responsable->civilite ? $responsable->civilite.' ' : '').$responsable->nom.' '.$responsable->prenoms) }}</strong><br>
        {{ \App\Domaine\Comptes\Support\Telephone::formater($responsable->telephone) }}@if ($responsable->adresse)<br>{{ $responsable->adresse }}@endif
    @else
        <strong>Aux parents de {{ $inscription->eleve->nomComplet() }}</strong>
    @endif
</div>
