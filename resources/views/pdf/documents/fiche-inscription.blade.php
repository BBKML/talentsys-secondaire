@extends('pdf.documents.officiel')
@section('corps')
    <table style="width: 100%; border-collapse: collapse; font-size: 10.5pt;">
        <tr>
            <td style="width: 78pt; vertical-align: top;">@if ($photo)<img src="{{ $photo }}" alt="" style="width: 70pt; height: 88pt;">@endif</td>
            <td style="vertical-align: top;">
                <div style="font-size: 14pt; font-weight: 700;">{{ $eleve->nom }} {{ $eleve->prenoms }}</div>
                <div>{{ $eleve->sexe === 'F' ? 'Née' : 'Né' }} le {{ $eleve->date_naissance->format('d/m/Y') }}@if ($eleve->lieu_naissance) à {{ $eleve->lieu_naissance }}@endif · {{ $eleve->nationalite }}</div>
                <div>Matricule {{ $eleve->matricule }}@if ($eleve->matricule_national) · matricule national {{ $eleve->matricule_national }}@endif</div>
                <div style="margin-top: 6pt;">Classe <strong>{{ $inscription->classe->nom }}</strong> · {{ $inscription->type->libelle() }} n° {{ $inscription->numero }} du {{ $inscription->date_inscription->format('d/m/Y') }}</div>
                <div>{{ $inscription->statut_affectation->libelle() }} · {{ $inscription->regime->libelle() }}@if ($inscription->redoublant) · redoublant{{ $eleve->sexe === 'F' ? 'e' : '' }}@endif @if ($inscription->options->isNotEmpty()) · {{ $inscription->options->pluck('libelle')->implode(', ') }}@endif</div>
            </td>
        </tr>
    </table>

    <h3 style="font-size: 12pt; margin: 16pt 0 6pt;">Responsables</h3>
    <table style="width: 100%; border-collapse: collapse; font-size: 10pt;">
        @foreach ($responsables as $responsabilite)
            <tr>
                <td style="padding: 3pt 0; border-bottom: 0.5pt solid #cdd2da;"><strong>{{ $responsabilite->tuteur->nomComplet() }}</strong> · {{ $responsabilite->lien->libelle() }}@if ($responsabilite->contact_prioritaire) · contact prioritaire @endif @if ($responsabilite->responsable_financier) · responsable financier @endif</td>
                <td style="padding: 3pt 0; border-bottom: 0.5pt solid #cdd2da; text-align: right;">{{ \App\Domaine\Comptes\Support\Telephone::formater($responsabilite->tuteur->telephone) }}</td>
            </tr>
        @endforeach
    </table>

    <h3 style="font-size: 12pt; margin: 16pt 0 6pt;">Pièces du dossier</h3>
    <table style="width: 100%; border-collapse: collapse; font-size: 10pt;">
        @foreach ($pieces as $ligne)
            <tr>
                <td style="padding: 2pt 0;">{{ $ligne['piece']->libelle }}</td>
                <td style="padding: 2pt 0; text-align: right; color: {{ $ligne['fournie'] ? '#1e7a4c' : '#8a5a00' }};">{{ $ligne['fournie'] ? 'reçue le '.$ligne['fournie']->recue_le->format('d/m/Y') : 'à fournir' }}</td>
            </tr>
        @endforeach
    </table>

    <table style="width: 100%; margin-top: 28pt; font-size: 10pt;"><tr>
        <td style="width: 50%;">Le responsable de l'élève<br><span class="discret">(signature)</span></td>
        <td style="width: 50%; text-align: right;">
            @if ($signature ?? null)
                <span class="discret">le {{ $le->format('d/m/Y') }}</span>
                @include('pdf.partiels.signature', ['signature' => $signature, 'cachet' => null, 'titre' => 'Le secrétariat', 'nom' => '', 'hauteur' => 40])
            @else
                Le secrétariat<br><span class="discret">le {{ $le->format('d/m/Y') }}</span>
            @endif
        </td>
    </tr></table>
@endsection
