{{-- Couleur du campus (Paramètres › Apparence) pour les pages sans gabarit : erreurs, vérification d'un document,
     salle de réunion. Une page d'erreur doit s'afficher même sans base de données : couleur d'origine alors. --}}
@php
    try {
        $apparence = app(\App\Domaine\Socle\Services\Apparence::class);
        $couleurCampus = $apparence->css(app(\App\Domaine\Socle\Services\EntiteCourante::class)->principale() ?? $apparence->siege()?->id);
    } catch (\Throwable) {
        $couleurCampus = null;
    }
@endphp
@if ($couleurCampus)
    <style>{!! $couleurCampus !!}</style>
@endif
