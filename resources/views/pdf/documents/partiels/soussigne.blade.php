@php
    // Signataire de Paramètres › Signatures pour ce document s'il y en a un, sinon celui du campus.
    $signature ??= null;
    $titre = $signature['fonction'] ?? ($entite->signataire_titre ?? 'Le chef d’établissement');
    $nomSignataire = $signature['nom'] ?? $entite->signataire_nom;
    // « Le Proviseur » devient « proviseur » dans la phrase ; une signataire (« La Directrice ») accorde « soussignée ».
    $fonction = mb_strtolower((string) preg_replace('/^(Le|La|L’|L\')\s*/u', '', $titre));
    $accord = str_starts_with($titre, 'La ') ? 'e' : '';
@endphp
<p>Je soussigné{{ $accord }}, {{ $nomSignataire ?? '..............................' }}, {{ $fonction }} {{ \App\Domaine\Socle\Support\Redaction::du($entite->nom) }}@if ($signature && $signature['delegation']), agissant par délégation du chef d’établissement,@endif {{ $verbe }} que l'élève :</p>
