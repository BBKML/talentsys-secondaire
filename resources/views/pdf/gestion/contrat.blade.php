{{-- Contrat pré-rempli à imprimer et à faire signer (demande du client du 14/12/2026). Texte type proposé :
     l'établissement le fait vérifier par son conseil (expert-comptable, juriste) avant de s'en servir. --}}
@php
    $fcfa = fn (int $m) => \App\Domaine\Socle\Support\Montant::formater($m);
    // « 1er septembre 2026 » (critique des documents du 20/12/2026).
    $date = fn (?\Carbon\CarbonInterface $d) => $d ? \App\Domaine\Socle\Support\Redaction::date($d) : null;
    $telephone = fn (?string $numero) => \App\Domaine\Comptes\Support\Telephone::formater($numero);
    $vacation = $contrat->type->estVacation();
    $feminin = $contrat->personnel->sexe === 'F';
    $partie = $vacation ? ($feminin ? 'la vacataire' : 'le vacataire') : ($feminin ? 'la salariée' : 'le salarié');
    $Partie = ucfirst($partie);
    // Signataire de Paramètres › Signatures pour les contrats s'il y en a un, sinon celui du campus.
    $signature ??= null;
    $titre = $signature['fonction'] ?? ($entite->signataire_titre ?? 'Le chef d’établissement');
    $nomSignataire = $signature['nom'] ?? $entite->signataire_nom;
    $fonctionSignataire = mb_strtolower((string) preg_replace('/^(Le|La|L’|L\')\s*/u', '', $titre));
    $qualite = match ($contrat->personnel->fonction) {
        \App\Domaine\Pedagogie\Enums\FonctionPersonnel::Enseignant => $feminin ? 'd’enseignante' : 'd’enseignant',
        \App\Domaine\Pedagogie\Enums\FonctionPersonnel::Educateur => $feminin ? 'd’éducatrice' : 'd’éducateur',
        \App\Domaine\Pedagogie\Enums\FonctionPersonnel::Administratif => 'de membre du personnel administratif',
        \App\Domaine\Pedagogie\Enums\FonctionPersonnel::Direction => 'de membre de la direction',
        default => 'de ..............................',
    };
    $primes = collect($contrat->primes_fixes ?? []);
    $article = 0;
@endphp
@extends('pdf.layout')
@section('titre', $contrat->type->titreDuContrat())
@section('officiel', '1')
@section('styles')
    h2 { font-size: 10.5pt; font-weight: 700; margin: 7pt 0 1pt; }
    p, li { line-height: 1.2; }
    p { margin: 0 0 3pt; }
    ul { margin: 0 0 3pt 14pt; padding: 0; }
    .rappel { border: 1pt solid #4d5868; padding: 4pt 6pt; margin-bottom: 8pt; }
    table.signatures { width: 100%; margin-top: 16pt; page-break-inside: avoid; }
    table.signatures td { width: 50%; vertical-align: top; text-align: center; }
@endsection
@section('contenu')
    @unless ($contrat->statut === \App\Domaine\Gestion\Modeles\Contrat::ACTIF)
        <p class="rappel">Copie d’un contrat {{ $contrat->statut === \App\Domaine\Gestion\Modeles\Contrat::RESILIE ? 'résilié' : 'terminé' }} le {{ $date($contrat->cloture_le) }}@if ($contrat->motif_fin) ({{ $contrat->motif_fin }})@endif.</p>
    @endunless

    <h2 style="margin-top: 0;">Entre les soussignés</h2>
    <p><strong>{{ $entite->nom }}</strong>@if ($entite->adresse), {{ $entite->adresse }}@endif@if ($entite->ville), {{ $entite->ville }}@endif@if ($entite->telephone), téléphone {{ $telephone($entite->telephone) }}@endif, représenté par {{ $nomSignataire ?? '..............................' }}, {{ $fonctionSignataire }}@if ($signature && $signature['delegation']){{ ', par délégation du chef d’établissement' }}@endif, ci-après « l’établissement » ;</p>
    <p>et <strong>{{ $contrat->personnel->nomComplet() }}</strong>, matricule {{ $contrat->personnel->matricule }}@if ($contrat->personnel->telephone), téléphone {{ $telephone($contrat->personnel->telephone) }}@endif, ci-après « {{ $partie }} ».</p>
    <p>Il a été convenu ce qui suit.</p>

    <h2>Article {{ ++$article }} — Engagement</h2>
    <p>L’établissement engage {{ $contrat->personnel->nomComplet() }} en qualité {{ $qualite }}@if ($contrat->grade), au grade de « {{ $contrat->grade->libelle }} »@endif, à compter du {{ $date($contrat->date_debut) }}.</p>

    <h2>Article {{ ++$article }} — Durée</h2>
    @if ($contrat->type === \App\Domaine\Gestion\Enums\TypeContrat::Permanent)
        <p>Le présent contrat est conclu pour une durée indéterminée.</p>
    @elseif ($vacation)
        <p>Le présent contrat est conclu {{ $contrat->date_fin ? 'pour la période du '.$date($contrat->date_debut).' au '.$date($contrat->date_fin) : 'à compter du '.$date($contrat->date_debut) }}. Il porte sur les heures d’enseignement inscrites à l’emploi du temps de l’établissement.</p>
    @else
        <p>Le présent contrat est conclu pour une durée déterminée, du {{ $date($contrat->date_debut) }} au {{ $date($contrat->date_fin) }}.</p>
    @endif

    <h2>Article {{ ++$article }} — Rémunération</h2>
    @if ($vacation)
        <p>{{ $Partie }} est rémunéré{{ $feminin ? 'e' : '' }} à l’heure effectuée, au taux de {{ $fcfa((int) $contrat->taux_horaire) }} par heure{{ $contrat->taux_horaire_lycee ? ' au collège et de '.$fcfa($contrat->taux_horaire_lycee).' par heure au lycée' : '' }}. Les heures sont relevées chaque mois sur l’emploi du temps et payées avec une fiche de vacation.</p>
    @else
        <p>{{ $Partie }} perçoit un salaire de base mensuel brut de {{ $fcfa((int) $contrat->salaire_base) }}@if ($primes->isEmpty()).@else, auquel s’ajoutent chaque mois :@endif</p>
        @if ($primes->isNotEmpty())
            <ul>
                @foreach ($primes as $prime)
                    <li>{{ $prime['libelle'] }} : {{ $fcfa((int) $prime['montant']) }}{{ $prime['type'] === 'transport' && ! str_contains(mb_strtolower($prime['libelle']), 'transport') ? ' (indemnité de transport)' : '' }} ;</li>
                @endforeach
            </ul>
        @endif
        <p>Le salaire est versé chaque mois, avec un bulletin de paie.</p>

        <h2>Article {{ ++$article }} — Cotisations et impôt</h2>
        <p>Les cotisations sociales dues à la CNPS et l’impôt sur salaire sont retenus et déclarés selon la réglementation en vigueur.@if ($contrat->numero_cnps) Numéro CNPS de {{ $partie }} : {{ $contrat->numero_cnps }}.@endif</p>
    @endif

    <h2>Article {{ ++$article }} — Obligations</h2>
    <p>{{ $Partie }} s’engage à respecter le règlement intérieur de l’établissement et à exercer ses fonctions selon les instructions de la direction.</p>

    <h2>Article {{ ++$article }} — Fin du contrat</h2>
    @if ($contrat->type === \App\Domaine\Gestion\Enums\TypeContrat::Permanent)
        <p>Chaque partie peut mettre fin au présent contrat dans les conditions prévues par la législation du travail en vigueur.</p>
    @else
        <p>Le présent contrat prend fin à la date prévue. Il peut être rompu avant cette date dans les conditions prévues par la législation du travail en vigueur.</p>
    @endif

    <table class="signatures">
        <tr><td colspan="2" style="text-align: left; padding-bottom: 10pt;">{{ \App\Domaine\Socle\Support\Redaction::faitLe($entite, now()) }}, en deux exemplaires originaux.</td></tr>
        <tr>
            <td>
                <strong>{{ $Partie }}</strong><br>
                <span class="discret">Signature précédée de la mention « Lu et approuvé »</span>
                <div style="height: 46pt;"></div>
                {{ $contrat->personnel->nomComplet() }}
            </td>
            <td>
                <strong>Pour l’établissement</strong><br>
                @include('pdf.partiels.signature', ['signature' => $signature, 'cachet' => $signature ? ($cachet ?? null) : null, 'titre' => $titre, 'nom' => $nomSignataire, 'hauteur' => 46])
            </td>
        </tr>
    </table>
@endsection
