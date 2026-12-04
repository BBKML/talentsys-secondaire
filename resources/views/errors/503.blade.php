@extends('errors.layout')
@section('code', '503')
@section('titre', 'Mise à jour en cours')
@section('texte', 'TalentSys est en cours de mise à jour ou de maintenance. Réessayez dans quelques minutes : aucune donnée n’est perdue.')
@section('action')
    <x-ui.bouton href="{{ url()->current() }}">Réessayer</x-ui.bouton>
@endsection
