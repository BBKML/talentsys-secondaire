@extends('layouts.portail')
@section('titre', $ressource->titre)
@if ($urlFichier && $ressource->modeLecture() === 'pdf')
    @push('scripts')
        @vite('resources/js/lecteur.js')
    @endpush
@endif
@section('contenu')
    <div class="entete-portail flex flex-col gap-2">
        <a href="{{ route('portail.bibliotheque') }}" class="inline-flex min-h-10 w-fit items-center gap-1.5 text-courant font-medium text-encre-700 no-underline hover:underline">
            <x-ui.icone nom="chevron-droite" taille="size-4" class="rotate-180" />Bibliothèque
        </a>
        <h1 class="text-titre leading-8 font-semibold tracking-[-0.01em]">{{ $ressource->titre }}</h1>
        <p class="text-courant text-texte-2">{{ collect([$ressource->categorie->libelle(), $ressource->matiere?->libelle, $ressource->niveau?->libelle, $ressource->auteurs])->filter()->implode(' · ') }}</p>
        @if ($ressource->description)
            <p class="max-w-3xl text-courant">{{ $ressource->description }}</p>
        @endif
    </div>

    @include('bibliotheque.lecteur')
@endsection
