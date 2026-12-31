<table class="signatures" style="width: 100%; margin-top: 7pt; page-break-inside: avoid;"><tr>
    @foreach ([
        ['Le professeur principal', $classe->professeurPrincipal?->nomComplet()],
        ['Le censeur', null],
        [$entite->signataire_titre ?: 'Le chef d’établissement', $entite->signataire_nom],
    ] as [$qualite, $nom])
        <td style="width: 33%; height: 46pt; vertical-align: top; border: 0.5pt solid #b9ccef; padding: 3pt 8pt;"><strong>{{ $qualite }}</strong>@if ($nom)<br>{{ $nom }}@endif</td>
    @endforeach
</tr></table>
