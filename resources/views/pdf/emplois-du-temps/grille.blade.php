@extends('pdf.layout')
@section('titre', 'Emploi du temps · '.$intitule)
@section('contenu')
    <p class="discret" style="margin: 0 0 6pt;">{{ $emploi->libelle }} · {{ $emploi->periode() }}{{ $emploi->alternance ? ' · semaines A et B' : '' }}{{ $emploi->estPublie() ? '' : ' · BROUILLON' }}</p>
    <table class="liste" style="table-layout: fixed;">
        <thead>
            <tr>
                <th style="width: 12%;">Horaire</th>
                @foreach ($jours as $libelleJour)<th>{{ $libelleJour }}</th>@endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($creneaux as $creneau)
                <tr>
                    <td class="discret">{{ $creneau->debut() }} – {{ $creneau->fin() }}</td>
                    @foreach ($jours as $numero => $libelleJour)
                        {{-- Un cours de plusieurs créneaux : une seule case. --}}
                        @continue(isset($fusions['masquees'][$numero][$creneau->id]))
                        <td rowspan="{{ $fusions['hauteur'][$numero][$creneau->id] ?? 1 }}" style="height: 30pt; vertical-align: top; font-size: 9pt;">
                            @foreach ($cases[$numero][$creneau->id] ?? [] as $c)
                                <div style="{{ $loop->first ? '' : 'border-top: 0.5pt dotted #cdd2da; margin-top: 2pt; padding-top: 2pt;' }}">
                                    <strong>{{ $c->matiere->libelle_court }}</strong>{{ $c->semaine ? ' (sem. '.$c->semaine.')' : '' }}<br>
                                    <span class="discret">{{ $vue === 'classe' ? $c->personnel->nomComplet() : $c->classe->nom }}{{ $c->salle && $vue !== 'salle' ? ' · '.$c->salle->nom : '' }}</span>
                                    @if (isset($fusions['fin'][$numero][$creneau->id]))<br><span class="discret">{{ $creneau->debut() }} – {{ $fusions['fin'][$numero][$creneau->id] }}</span>@endif
                                </div>
                            @endforeach
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
@endsection
