@extends('pdf.layout')
@section('titre', $titre)
@section('contenu')
    <p>{{ $introduction }} Ce code provisoire ne sert qu’une fois : chacun choisit son mot de passe à la première connexion. Gardez cette liste en lieu sûr, puis détruisez-la.</p>
    <table style="width: 100%; border-collapse: collapse; margin-top: 10pt;">
        @foreach ($coupons as $coupon)
            <tr style="page-break-inside: avoid;">
                @include('pdf.portail.partiels.coupon', ['coupon' => $coupon, 'adresse' => $adresse])
            </tr>
        @endforeach
        <tr><td style="border-top: 1px dashed #8a94a6;"></td></tr>
    </table>
@endsection
