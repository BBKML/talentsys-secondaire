@extends('pdf.layout')
@section('titre', 'Relance de paiement')
@section('contenu')
    @foreach ($lettres as $lettre)
        @php
            $eleve = $lettre['inscription']->eleve;
            $responsable = $lettre['responsable'];
        @endphp
        <div style="{{ $loop->last ? '' : 'page-break-after: always;' }}">
            <p style="text-align: right;">{{ now()->translatedFormat('j F Y') }}</p>
            <p>
                @if ($responsable)
                    <strong>{{ trim(($responsable->civilite ? $responsable->civilite.' ' : '').$responsable->nom.' '.$responsable->prenoms) }}</strong><br>
                    {{ \App\Domaine\Comptes\Support\Telephone::formater($responsable->telephone) }}@if ($responsable->adresse)<br>{{ $responsable->adresse }}@endif
                @else
                    <strong>Aux parents de {{ $eleve->nomComplet() }}</strong>
                @endif
            </p>
            <p style="margin-top: 14pt;"><strong>Objet : solde échu de {{ $eleve->nomComplet() }} ({{ $lettre['inscription']->classe->nom }}, matricule {{ $eleve->matricule }})</strong></p>
            <p>Madame, Monsieur,</p>
            <p>Sauf erreur de notre part, les sommes suivantes restent dues à ce jour :</p>
            <table class="liste">
                <thead><tr><th>Frais</th><th>Échéance</th><th>Date limite</th><th class="nombre">Reste à payer</th></tr></thead>
                <tbody>
                    @foreach ($lettre['echeances'] as $echeance)
                        <tr>
                            <td>{{ $echeance->obligation->libelle }}@if ($echeance->obligation->inscription->annee_scolaire_id !== $annee->id) (arriéré {{ $echeance->obligation->inscription->anneeScolaire->libelle }})@endif</td>
                            <td>{{ $echeance->libelle }}</td>
                            <td>{{ $echeance->date_limite->format('d/m/Y') }}</td>
                            <td class="nombre">{{ \App\Domaine\Socle\Support\Montant::formater($echeance->reste()) }}</td>
                        </tr>
                    @endforeach
                    <tr><td colspan="3"><strong>Total échu</strong></td><td class="nombre"><strong>{{ \App\Domaine\Socle\Support\Montant::formater($lettre['total']) }}</strong></td></tr>
                </tbody>
            </table>
            <p style="margin-top: 12pt;">Nous vous remercions de bien vouloir régulariser cette situation auprès de la caisse de l'établissement. En cas de difficulté, la comptabilité peut convenir avec vous d'un échéancier.</p>
            <p>Veuillez agréer, Madame, Monsieur, nos salutations distinguées.</p>
            <p style="margin-top: 22pt; text-align: right;">La comptabilité<br>{{ $entite->nom }}</p>
        </div>
    @endforeach
@endsection
