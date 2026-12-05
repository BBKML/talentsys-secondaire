@extends('pdf.layout')
@section('titre', 'Données personnelles')
@section('contenu')
    <p>Relevé des données personnelles que <strong>{{ $entite->nom }}</strong> détient sur l’élève ci-dessous, remis à sa famille sur sa demande.</p>

    <h3>Identité</h3>
    <table class="liste"><tbody>
        <tr><td style="width: 32%;">Nom et prénoms</td><td>{{ $eleve->nomComplet() }}</td></tr>
        <tr><td>Matricule</td><td>{{ $eleve->matricule }}@if ($eleve->matricule_national) (national : {{ $eleve->matricule_national }})@endif</td></tr>
        <tr><td>Sexe</td><td>{{ $eleve->sexe === 'F' ? 'Féminin' : 'Masculin' }}</td></tr>
        <tr><td>Naissance</td><td>{{ $eleve->date_naissance->format('d/m/Y') }}@if ($eleve->lieu_naissance) à {{ $eleve->lieu_naissance }}@endif</td></tr>
        <tr><td>Nationalité</td><td>{{ $eleve->nationalite }}</td></tr>
        <tr><td>Quartier</td><td>{{ $eleve->quartier ?? '—' }}</td></tr>
        <tr><td>Photo</td><td>{{ $eleve->photo_chemin ? 'Oui' : 'Non' }}</td></tr>
        <tr><td>Droit à l’image</td><td>{{ $eleve->droit_image ? 'Accordé' : 'Non accordé' }}</td></tr>
        <tr><td>Contact d’urgence</td><td>{{ $eleve->contact_urgence ?? '—' }}</td></tr>
        @if ($sante)
            <tr><td>Santé</td><td>{{ $eleve->sante ?? '—' }}</td></tr>
        @else
            <tr><td>Santé</td><td class="discret">Informations réservées à la direction et à la vie scolaire.</td></tr>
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
                    <td>{{ $r->tuteur->telephone }}@if ($r->tuteur->telephone_2) · {{ $r->tuteur->telephone_2 }}@endif</td>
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
        <tr><td style="width: 32%;">Absences enregistrées</td><td>{{ $absences }} demi-journée(s), {{ $retards }} retard(s)</td></tr>
        <tr><td>Sanctions prononcées</td><td>
            @forelse ($sanctions as $s)
                {{ $s->date_faits->format('d/m/Y') }} : {{ $s->intitule() }} ({{ $s->motifDisciplinaire->libelle }})@if (! $loop->last)<br>@endif
            @empty
                Aucune
            @endforelse
        </td></tr>
        <tr><td>Paiements</td><td>{{ $nombre_paiements }} paiement(s), {{ \App\Domaine\Socle\Support\Montant::formater($paiements) }} au total</td></tr>
    </tbody></table>

    <p class="discret" style="margin-top: 12pt;">Les notes, bulletins et reçus sont disponibles sur demande et sur le portail des familles. Pour faire corriger une information inexacte, adressez-vous au secrétariat.
        Édité le {{ $edite_le->format('d/m/Y à H:i') }} par {{ $edite_par->nomComplet() }}.</p>
@endsection
