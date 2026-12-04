@php
    $titre = $entite->signataire_titre ?? 'Le chef d’établissement';
    // « Le Proviseur » devient « proviseur » dans la phrase ; une signataire (« La Directrice ») accorde « soussignée ».
    $fonction = mb_strtolower((string) preg_replace('/^(Le|La|L’|L\')\s*/u', '', $titre));
    $accord = str_starts_with($titre, 'La ') ? 'e' : '';
@endphp
<p>Je soussigné{{ $accord }}, {{ $entite->signataire_nom ?? '..............................' }}, {{ $fonction }} du {{ $entite->nom }}, {{ $verbe }} que l'élève :</p>
