{{-- En-tête officiel des documents signés remis à l'extérieur (critique des documents du 20/12/2026) :
     lignes officielles et établissement, comme les certificats. Le layout l'imprime une fois en mode
     « officiel » ; en mode « lettres », chaque lettre d'un lot l'inclut en tête de sa page.
     Variable : $entite. --}}
@php
    $logoEntete = $entite->logo_chemin && \Illuminate\Support\Facades\Storage::disk('local')->exists($entite->logo_chemin)
        ? 'data:image/png;base64,'.base64_encode((string) \Illuminate\Support\Facades\Storage::disk('local')->get($entite->logo_chemin)) : null;
@endphp
<div class="entete-officiel">
    <x-pdf.entete :entete="app(\App\Domaine\Socle\Services\EnteteDocuments::class)->pour($entite)" :logo="$logoEntete" hauteur-logo="50pt" />
</div>
