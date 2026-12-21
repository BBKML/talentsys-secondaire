{{-- Sous-titre : le libellé « Emploi du temps 2026-2027 » répéterait le titre et l'année de l'en-tête. --}}
@extends('pdf.layout', ['sousTitre' => collect([
    ucfirst(trim((string) preg_replace('/^emploi du temps\s*/iu', '', str_replace($annee->libelle, '', $emploi->libelle)))) ?: null,
    $emploi->periode(),
    $emploi->alternance ? 'semaines A et B' : null,
    $emploi->estPublie() ? null : 'BROUILLON',
])->filter()->implode(' · ')])
@section('titre', 'Emploi du temps · '.$intitule)
@section('styles')
    {{-- Cours teintés, cases libres blanches, pauses visibles (critique des documents du 20/12/2026). --}}
    table.grille td.horaire { color: #4d5868; font-size: 9pt; white-space: nowrap; }
    table.grille td.pause { font-size: 8.5pt; color: #4d5868; text-align: center; padding: 1.5pt 5pt; letter-spacing: 0.3pt; }
@endsection
@section('contenu')
    @php($teintes = app(\App\Domaine\Socle\Services\Apparence::class)->teintes($entite->id))
    @php($creneauxListe = collect($creneaux)->values())
    <table class="liste grille" style="table-layout: fixed;">
        <thead>
            <tr>
                <th style="width: 11%;">Horaire</th>
                @foreach ($jours as $libelleJour)<th class="centre">{{ $libelleJour }}</th>@endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($creneauxListe as $index => $creneau)
                <tr>
                    <td class="horaire" style="background: #fff;">{{ $creneau->debut() }} – {{ $creneau->fin() }}</td>
                    @foreach ($jours as $numero => $libelleJour)
                        {{-- Un cours de plusieurs créneaux : une seule case. --}}
                        @continue(isset($fusions['masquees'][$numero][$creneau->id]))
                        @php($coursCase = $cases[$numero][$creneau->id] ?? [])
                        <td rowspan="{{ $fusions['hauteur'][$numero][$creneau->id] ?? 1 }}" style="height: 30pt; vertical-align: top; font-size: 9pt; {{ $coursCase === [] ? 'background: #fff;' : 'background: '.$teintes[50].'; border-left: 2pt solid '.$teintes[500].';' }}">
                            @foreach ($coursCase as $c)
                                <div style="{{ $loop->first ? '' : 'border-top: 0.5pt dotted #cdd2da; margin-top: 2pt; padding-top: 2pt;' }}">
                                    <strong>{{ $c->matiere->libelle_court }}</strong>{{ $c->semaine ? ' (sem. '.$c->semaine.')' : '' }}<br>
                                    <span class="discret">{{ $vue === 'classe' ? $c->personnel->nomComplet() : $c->classe->nom }}{{ $c->salle && $vue !== 'salle' ? ' · '.$c->salle->nom : '' }}</span>
                                    @if (isset($fusions['fin'][$numero][$creneau->id]))<br><span class="discret">{{ $creneau->debut() }} – {{ $fusions['fin'][$numero][$creneau->id] }}</span>@endif
                                </div>
                            @endforeach
                        </td>
                    @endforeach
                </tr>
                {{-- Entre deux créneaux qui ne se suivent pas : la récréation ou la pause, sur toute la largeur. --}}
                @php($suivant = $creneauxListe[$index + 1] ?? null)
                @if ($suivant && $suivant->debut() > $creneau->fin())
                    @php($minutes = ((int) substr($suivant->debut(), 0, 2) * 60 + (int) substr($suivant->debut(), 3, 2)) - ((int) substr($creneau->fin(), 0, 2) * 60 + (int) substr($creneau->fin(), 3, 2)))
                    <tr><td class="pause" colspan="{{ count($jours) + 1 }}" style="background: #eef0f3;">{{ $minutes >= 60 ? 'Pause' : 'Récréation' }} · {{ $creneau->fin() }} – {{ $suivant->debut() }}</td></tr>
                @endif
            @endforeach
        </tbody>
    </table>
@endsection
