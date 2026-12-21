@extends('pdf.layout')
@section('titre', 'Relance de paiement')
@section('lettres', '1')
@section('contenu')
    @foreach ($lettres as $lettre)
        @php
            $eleve = $lettre['inscription']->eleve;
            $responsable = $lettre['responsable'];
        @endphp
        <div class="lettre" style="{{ $loop->last ? '' : 'page-break-after: always;' }}">
            @include('pdf.partiels.entete-officiel')
            <p style="text-align: right;">{{ \App\Domaine\Socle\Support\Redaction::lieuEtDate($entite, now()) }}</p>
            <div class="bloc-droite" style="margin-top: 8pt;">
                @if ($responsable)
                    <strong>{{ trim(($responsable->civilite ? $responsable->civilite.' ' : '').$responsable->nom.' '.$responsable->prenoms) }}</strong><br>
                    {{ \App\Domaine\Comptes\Support\Telephone::formater($responsable->telephone) }}@if ($responsable->adresse)<br>{{ $responsable->adresse }}@endif
                @else
                    <strong>Aux parents de {{ $eleve->nomComplet() }}</strong>
                @endif
            </div>
            <p class="objet">Objet : solde échu de {{ $eleve->nomComplet() }} ({{ $lettre['inscription']->classe->nom }}, matricule {{ $eleve->matricule }})</p>
            <p>Madame, Monsieur,</p>
            <p>Sauf erreur de notre part, les sommes suivantes restent dues à ce jour :</p>
            <table class="liste">
                <thead><tr><th>Frais</th><th style="width: 70pt;">Date limite</th><th class="nombre" style="width: 90pt;">Reste à payer</th></tr></thead>
                <tbody>
                    @foreach ($lettre['echeances'] as $echeance)
                        <tr>
                            <td>{{ $echeance->obligation->libelle }}@if (mb_strtolower(trim($echeance->libelle)) !== mb_strtolower(trim($echeance->obligation->libelle))) · {{ $echeance->libelle }}@endif @if ($echeance->obligation->inscription->annee_scolaire_id !== $annee->id) (arriéré {{ $echeance->obligation->inscription->anneeScolaire->libelle }})@endif</td>
                            <td>{{ $echeance->date_limite->format('d/m/Y') }}</td>
                            <td class="nombre">{{ \App\Domaine\Socle\Support\Montant::formater($echeance->reste()) }}</td>
                        </tr>
                    @endforeach
                    <tr><td colspan="2"><strong>Total échu</strong></td><td class="nombre"><strong>{{ \App\Domaine\Socle\Support\Montant::formater($lettre['total']) }}</strong></td></tr>
                </tbody>
            </table>
            <p style="margin-top: 12pt;">Nous vous remercions de bien vouloir régulariser cette situation auprès de la caisse de l'établissement. En cas de difficulté, la comptabilité peut convenir avec vous d'un échéancier.</p>
            <p>Veuillez agréer, Madame, Monsieur, nos salutations distinguées.</p>
            <table class="signatures" style="width: 100%; margin-top: 14pt;"><tr>
                <td style="width: 50%;"></td>
                <td style="text-align: center; vertical-align: top;">
                    @include('pdf.partiels.signature', ['signature' => $signature ?? null, 'cachet' => $cachet ?? null, 'titre' => 'La comptabilité', 'nom' => '', 'hauteur' => 55])
                </td>
            </tr></table>
        </div>
    @endforeach
@endsection
