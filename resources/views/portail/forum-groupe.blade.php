@extends('layouts.portail')
@section('titre', $groupe->titre())
@push('scripts')
    @vite('resources/js/forum.js')
@endpush
@section('contenu')
    {{-- Conversation d'un groupe du forum (demande du 18/12/2026). Sans JavaScript : le formulaire envoie et
         recharge la page, « Actualiser » montre les nouveaux messages ; la conversation commence en bas
         (colonne inversée). forum.js ajoute la mise à jour toute seule et l'envoi sans recharger.
         Lot 2 : onglets Questions et Rechercher, question posée depuis la zone d'écriture ou depuis un
         cours en ligne (?cours=, ?exercice=). --}}
    @include('portail.partiels.forum-entete', ['onglet' => 'conversation'])

    @if ($charte !== null)
        @include('portail.partiels.forum-charte', ['charte' => $charte, 'groupeRetour' => $groupe->id])
    @endif

    <section aria-label="Conversation" class="flex flex-col overflow-hidden rounded-panneau border border-trait bg-white shadow-pose">
        <div class="flex h-[60dvh] min-h-80 flex-col-reverse overflow-y-auto bg-fond" data-forum-fil
            data-adresse="{{ route('portail.forum.fil', ['groupe' => $groupe->id, 'nombre' => $nombre]) }}"
            data-revision="{{ $revision }}" data-ecriture="{{ $acces->peutEcrire() ? '1' : '0' }}">
            <div class="flex flex-col gap-3 px-3 py-4 sm:px-4" data-forum-contenu>
                @include('portail.partiels.forum-fil')
            </div>
        </div>

        @if ($acces->peutEcrire())
            @include('portail.partiels.forum-ecrire', ['reponse' => $reponse, 'retour' => null])
        @else
            <p class="flex items-start gap-2 border-t border-trait px-4 py-4 text-courant text-texte-2"><x-ui.icone nom="cadenas" class="mt-0.5" />{{ $acces->refus }}</p>
        @endif
    </section>
@endsection
