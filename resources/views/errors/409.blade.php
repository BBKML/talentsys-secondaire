@extends('errors.layout')
{{-- Règle de gestion refusée sur une page (bulletin retenu, PDF ou export pas encore prêt) : abort(409) avec le
     message de RegleMetierException, écrit pour l'utilisateur. Audit du 26/12/2026 : sans cette page, la production
     (APP_DEBUG=false) affichait une page anglaise « Oops! An Error Occurred » sans ce message. --}}
@section('code', '409')
@section('titre', 'Action impossible pour le moment')
@section('texte', $exception->getMessage() !== '' ? $exception->getMessage() : 'Cette action n’est pas possible dans l’état actuel des données. Revenez à la page précédente pour la compléter.')
@section('action')
    <x-ui.bouton :href="url()->previous()">Revenir à la page précédente</x-ui.bouton>
@endsection
