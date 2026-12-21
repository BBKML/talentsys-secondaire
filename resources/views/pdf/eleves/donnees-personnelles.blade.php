@extends('pdf.layout')
@section('titre', 'Données personnelles')
@section('styles')
    {{-- Une page : tableaux resserrés, intitulés en gris (critique des documents du 20/12/2026). --}}
    h3 { font-size: 11pt; margin: 10pt 0 4pt; page-break-after: avoid; }
    table.liste td { padding: 2.5pt 5pt; }
    table.liste td.intitule { color: #4d5868; width: 32%; }
@endsection
@section('contenu')
    @php($tel = fn (?string $numero) => \App\Domaine\Comptes\Support\Telephone::formater((string) $numero))
    <p style="margin-top: 0;">Relevé des données personnelles que {{ lcfirst(\App\Domaine\Socle\Support\Redaction::le($entite->nom)) }} détient sur l’élève ci-dessous, remis à sa famille sur sa demande.</p>

    <h3>Identité</h3>
    <table class="liste"><tbody>
        <tr><td class="intitule">Nom et prénoms</td><td>{{ $eleve->nomComplet() }}</td></tr>
        <tr><td class="intitule">Matricule</td><td>{{ $eleve->matricule }}@if ($eleve->matricule_national) (national : {{ $eleve->matricule_national }})@endif</td></tr>
        <tr><td class="intitule">Sexe</td><td>{{ $eleve->sexe === 'F' ? 'Féminin' : 'Masculin' }}</td></tr>
        <tr><td class="intitule">Naissance</td><td>{{ $eleve->date_naissance->format('d/m/Y') }}@if ($eleve->lieu_naissance) à {{ $eleve->lieu_naissance }}@endif</td></tr>
        <tr><td class="intitule">Nationalité</td><td>{{ $eleve->nationalite }}</td></tr>
        <tr><td class="intitule">Quartier</td><td>{{ $eleve->quartier ?? '—' }}</td></tr>
        <tr><td class="intitule">Photo</td><td>{{ $eleve->photo_chemin ? 'Oui' : 'Non' }}</td></tr>
        <tr><td class="intitule">Droit à l’image</td><td>{{ $eleve->droit_image ? 'Accordé' : 'Non accordé' }}</td></tr>
        <tr><td class="intitule">Contact d’urgence</td><td>{{ $eleve->contact_urgence ?? '—' }}</td></tr>
        @if ($sante)
            <tr><td class="intitule">Santé</td><td>{{ $eleve->sante ?? '—' }}</td></tr>
        @else
            <tr><td class="intitule">Santé</td><td class="discret">Informations réservées à la direction et à la vie scolaire.</td></tr>
        @endif
    </tbody></table>

    <h3>Responsables</h3>
    <table class="liste">
        <thead><tr><th>Lien</th><th>Nom</th><th>Téléphone</th><th>E-mail</th><th>Adresse</th></tr></thead>
        <tbody>
            @forelse ($responsables as $r)
                <tr>
                    <td>{{ $r->lien->libelle() }}@if ($r->contact_prioritaire) (contact prioritaire)@endif</td>
                    <td>{{ $r->tuteur->nomComplet() }}</td>
                    <td style="white-space: nowrap;">{{ $tel($r->tuteur->telephone) }}@if ($r->tuteur->telephone_2)<br>{{ $tel($r->tuteur->telephone_2) }}@endif</td>
                    <td>{{ $r->tuteur->email ?? '—' }}</td>
                    <td>{{ $r->tuteur->adresse ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="discret">Aucun responsable enregistré.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h3>Scolarité dans l’établissement</h3>
    <table class="liste">
        <thead><tr><th>Année</th><th>Classe</th><th>Numéro d’inscription</th></tr></thead>
        <tbody>
            @foreach ($inscriptions as $i)
                <tr><td>{{ $i->anneeScolaire->libelle }}</td><td>{{ $i->classe->nom }}</td><td>{{ $i->numero ?? '—' }}</td></tr>
            @endforeach
        </tbody>
    </table>

    <h3>Vie scolaire et paiements</h3>
    <table class="liste"><tbody>
        <tr><td class="intitule">Absences enregistrées</td><td>{{ \App\Domaine\Socle\Support\Redaction::nombre($absences, 'demi-journée') }}, {{ \App\Domaine\Socle\Support\Redaction::nombre($retards, 'retard') }}</td></tr>
        <tr><td class="intitule">Sanctions prononcées</td><td>
            @forelse ($sanctions as $s)
                {{ $s->date_faits->format('d/m/Y') }} : {{ $s->intitule() }} ({{ $s->motifDisciplinaire->libelle }})@if (! $loop->last)<br>@endif
            @empty
                Aucune
            @endforelse
        </td></tr>
        <tr><td class="intitule">Paiements</td><td>{{ \App\Domaine\Socle\Support\Redaction::nombre($nombre_paiements, 'paiement') }}, {{ \App\Domaine\Socle\Support\Montant::formater($paiements) }} au total</td></tr>
    </tbody></table>

    <p class="discret" style="margin-top: 12pt;">Les notes, bulletins et reçus sont disponibles sur demande et sur le portail des familles. Pour faire corriger une information inexacte, adressez-vous au secrétariat.
        Édité le {{ $edite_le->format('d/m/Y à H:i') }} par {{ $edite_par->nomComplet() }}.</p>
@endsection
