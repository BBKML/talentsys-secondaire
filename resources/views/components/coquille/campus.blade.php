@props(['entites', 'active', 'id'])
{{-- Choix de l'établissement (campus) actif ; un seul campus : son nom.
     Une liste déroulante coupe un long nom : le nom entier s'affiche (deux lignes au plus,
     infobulle au-delà) et la vraie liste, transparente, le recouvre (clavier, lecteur d'écran).
     Envoi au changement par Alpine : la CSP (S3-13) bloque les attributs onchange en ligne. --}}
@if ($entites->count() > 1)
    <form method="POST" action="{{ route('entite.choisir') }}" {{ $attributes->merge(['class' => 'relative']) }}>
        @csrf
        <div class="champ-menu flex min-h-10 items-center gap-2 rounded-champ border border-trait-fort bg-white py-1.5 pr-2 pl-2.5 has-[select:focus-visible]:outline-2 has-[select:focus-visible]:outline-offset-2 has-[select:focus-visible]:outline-encre-600 has-[select:hover]:border-texte-3"
            aria-hidden="true" title="{{ $active?->nom }}">
            <span class="line-clamp-2 min-w-0 flex-1 text-courant leading-5 break-words text-texte">{{ $active?->nom }}</span>
            <x-ui.icone nom="chevron-bas" taille="size-4" class="text-texte-2" />
        </div>
        <label for="{{ $id }}" class="sr-only">Établissement</label>
        <select id="{{ $id }}" name="entite_id" x-on:change="$el.form.submit()" title="{{ $active?->nom }}"
            class="absolute inset-0 size-full cursor-pointer appearance-none opacity-0 focus:outline-none">
            @foreach ($entites as $entite)
                <option value="{{ $entite->id }}" @selected($entite->id === $active?->id)>{{ $entite->nom }}@if ($entite->estSiege()) (siège)@endif</option>
            @endforeach
        </select>
        <noscript><button type="submit" class="mt-1 text-sm text-encre-700">Changer</button></noscript>
    </form>
@else
    <span {{ $attributes->merge(['class' => 'line-clamp-2 text-sm break-words text-texte-2']) }} title="{{ $active?->nom }}">{{ $active?->nom }}</span>
@endif
