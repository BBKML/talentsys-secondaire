@extends('pdf.layout')
@section('titre', 'Procès-verbal')
@section('contenu')
    <p><strong>Conseil de discipline du {{ $conseil->date_seance->format('d/m/Y à H:i') }}</strong></p>
    <table class="liste">
        <tbody>
            <tr><td style="width: 30%;">Élève</td><td>{{ $inscription->eleve->nomComplet() }} · {{ $inscription->classe->nom }} · matricule {{ $inscription->eleve->matricule }}</td></tr>
            <tr><td>Motif</td><td>{{ $conseil->motifDisciplinaire->libelle }}</td></tr>
            <tr><td>Faits reprochés</td><td>{{ $conseil->faits }}</td></tr>
        </tbody>
    </table>
    <p style="margin-top: 10pt;"><strong>Membres présents</strong></p>
    <table class="liste">
        <thead><tr><th>Nom</th><th>Qualité</th><th style="width: 30%;">Signature</th></tr></thead>
        <tbody>
            @foreach ($conseil->composition->where('present', true) as $membre)
                <tr><td>{{ $membre->nom }}</td><td>{{ $membre->qualite }}</td><td style="height: 18pt;"></td></tr>
            @endforeach
        </tbody>
    </table>
    @if ($conseil->composition->where('convoque', true)->where('present', false)->isNotEmpty())
        <p>Convoqués absents : {{ $conseil->composition->where('convoque', true)->where('present', false)->map(fn ($m) => $m->nom.' ('.$m->qualite.')')->implode(', ') }}.</p>
    @endif
    <p style="margin-top: 10pt;"><strong>Décision</strong></p>
    <p>{{ $conseil->decision }}</p>
    @if ($conseil->sanction)
        <p>Sanction prononcée : <strong>{{ $conseil->sanction->intitule() }}</strong>{{ $conseil->sanction->statut->value === 'en_attente' ? ', soumise à la validation du chef d’établissement.' : ' ('.mb_strtolower($conseil->sanction->statut->libelle()).').' }}</p>
    @else
        <p>Aucune sanction n’est prononcée.</p>
    @endif
    <p style="margin-top: 22pt; text-align: right;">Le président du conseil</p>
@endsection
