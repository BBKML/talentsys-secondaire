{{-- Coupon d'accès au portail, à découper : liste des codes par classe, fiche d'inscription,
     réinscription (format validé par le responsable, 25/12/2026). Le code ne s'imprime qu'une
     fois, à l'ouverture du compte ; un code perdu se remplace sur la fiche de l'élève (« Nouveau code »).
     Variables : $coupon (AccesInscription::coupons), $adresse. --}}
<td style="border-top: 1px dashed #8a94a6; padding: 9pt 4pt;">
    <strong>{{ $coupon['nom'] }}</strong>@if ($coupon['precision'] !== '')<span style="color: #4d5868;"> · {{ $coupon['precision'] }}</span>@endif<br>
    Adresse : {{ $adresse }}<br>
    Identifiant ({{ $coupon['type'] }}) : <strong>{{ $coupon['identifiant'] }}</strong> · Code provisoire : <strong style="font-family: monospace; font-size: 13pt;">{{ $coupon['code'] }}</strong>
</td>
