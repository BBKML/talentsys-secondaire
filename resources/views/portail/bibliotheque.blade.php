@extends('layouts.portail')
@section('titre', 'Bibliothèque')
@section('contenu')
    @php
        $champ = 'h-11 rounded-champ border border-trait-fort bg-white px-3 text-[15px] focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none';
        $intro = [
            'numerique' => 'Manuels, cours, sujets de BEPC et de BAC… publiés par l’établissement : à lire en ligne ou à télécharger.',
            'papier' => 'Les livres du CDI et le nombre d’exemplaires disponibles. Pour emprunter, '.($pourEleve ? 'passez' : 'votre enfant passe').' à la bibliothèque.',
            'emprunts' => $pourEleve ? 'Les livres que vous avez empruntés au CDI et la date où les rendre.' : 'Les livres empruntés au CDI par '.($plusieursEnfants ? 'vos enfants' : 'votre enfant').' et la date où les rendre.',
        ];
    @endphp
    <div class="flex flex-col gap-1">
        <h1 class="text-[26px] leading-8 font-semibold tracking-[-0.01em]">Bibliothèque</h1>
        <p class="text-[15px] text-texte-2">{{ $intro[$onglet] }}</p>
    </div>

    <nav aria-label="Sections de la bibliothèque" class="-mx-4 flex gap-1 overflow-x-auto border-b border-trait px-4 [scrollbar-width:none] md:mx-0 md:px-0">
        @foreach ($onglets as $cle => $libelle)
            <a href="{{ route('portail.bibliotheque', ['onglet' => $cle]) }}" @if ($onglet === $cle) aria-current="page" @endif
                class="-mb-px shrink-0 border-b-2 px-3 py-2.5 text-[15px] no-underline {{ $onglet === $cle ? 'border-encre-600 font-semibold text-encre-700' : 'border-transparent font-medium text-texte-2 hover:text-texte' }}">{{ $libelle }}</a>
        @endforeach
    </nav>

    @if ($onglet !== 'emprunts')
        <form method="get" action="{{ route('portail.bibliotheque') }}" class="flex flex-wrap items-end gap-3">
            <input type="hidden" name="onglet" value="{{ $onglet }}">
            <label class="flex min-w-0 flex-[1_1_220px] flex-col gap-1.5 text-[15px]">
                <span class="font-medium">Rechercher</span>
                <input type="search" name="q" value="{{ $filtres['q'] }}" placeholder="Titre, auteur…" class="{{ $champ }}">
            </label>
            <label class="flex min-w-0 flex-[1_1_200px] flex-col gap-1.5 text-[15px]">
                <span class="font-medium">Catégorie</span>
                <select name="categorie" class="{{ $champ }}">
                    <option value="">Toutes</option>
                    @foreach ($categories as $categorie)
                        <option value="{{ $categorie->value }}" @selected($filtres['categorie'] === $categorie->value)>{{ $categorie->libelle() }}</option>
                    @endforeach
                </select>
            </label>
            <button type="submit" class="inline-flex min-h-11 items-center rounded-champ border border-encre-600 bg-encre-600 px-4 font-semibold text-white shadow-pose hover:bg-encre-700">Chercher</button>
        </form>
    @endif

    @if ($onglet === 'numerique')
        <section class="flex flex-col rounded-panneau border border-trait bg-white shadow-pose">
            @forelse ($ressources as $ressource)
                <article class="flex flex-wrap items-start gap-x-4 gap-y-2 border-b border-trait-doux px-5 py-4 last:border-b-0">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-[8px] bg-encre-50 text-sm font-bold text-encre-700" aria-hidden="true">{{ $ressource->format() ?? 'WEB' }}</span>
                    <div class="flex min-w-0 flex-1 flex-col gap-1">
                        <h2 class="text-[16px] font-semibold">{{ $ressource->titre }}</h2>
                        <p class="text-sm text-texte-2">{{ $ressource->categorie->libelle() }}{{ $ressource->matiere ? ' · '.$ressource->matiere->libelle : '' }}{{ $ressource->niveau ? ' · '.$ressource->niveau->libelle : '' }}{{ $ressource->auteurs ? ' · '.$ressource->auteurs : '' }}</p>
                        @if ($ressource->description)
                            <p class="text-[15px] text-texte-2">{{ $ressource->description }}</p>
                        @endif
                    </div>
                    <div class="flex flex-wrap gap-2">
                        @if ($ressource->fichier_chemin)
                            <a href="{{ route('portail.bibliotheque.fichier', $ressource->id) }}" class="inline-flex min-h-11 items-center gap-2 rounded-champ border border-trait-fort bg-white px-4 font-semibold text-texte no-underline shadow-pose hover:bg-survol">
                                <x-ui.icone nom="telecharger" taille="size-5" />Ouvrir{{ $ressource->tailleLisible() ? ' · '.$ressource->tailleLisible() : '' }}
                            </a>
                        @endif
                        @if ($ressource->lien)
                            <a href="{{ $ressource->lien }}" target="_blank" rel="noopener noreferrer" class="inline-flex min-h-11 items-center rounded-champ border border-trait-fort bg-white px-4 font-semibold text-texte no-underline shadow-pose hover:bg-survol">Voir en ligne</a>
                        @endif
                    </div>
                </article>
            @empty
                <p class="px-5 py-8 text-center text-[15px] text-texte-2">Aucune ressource {{ $filtres['q'] !== '' || $filtres['categorie'] !== '' ? 'ne correspond à votre recherche' : 'n’est encore publiée' }}.</p>
            @endforelse
        </section>
    @elseif ($onglet === 'papier')
        <section class="flex flex-col rounded-panneau border border-trait bg-white shadow-pose">
            @forelse ($ressources as $ressource)
                @php $libres = $disponibles[$ressource->id] ?? 0; @endphp
                <article class="flex flex-wrap items-center justify-between gap-3 border-b border-trait-doux px-5 py-3.5 last:border-b-0">
                    <div class="flex min-w-0 flex-col">
                        <h2 class="text-[16px] font-semibold">{{ $ressource->titre }}</h2>
                        <p class="text-sm text-texte-2">{{ collect([$ressource->auteurs, $ressource->categorie->libelle(), $ressource->cote ? 'cote '.$ressource->cote : null])->filter()->implode(' · ') }}</p>
                    </div>
                    <span @class(['inline-flex h-7 items-center rounded-full px-3 text-sm font-medium', 'bg-succes-fond text-succes' => $libres > 0, 'bg-attention-fond text-attention' => $libres === 0])>
                        {{ $libres > 0 ? $libres.' disponible'.($libres > 1 ? 's' : '') : 'Tous prêtés' }}
                    </span>
                </article>
            @empty
                <p class="px-5 py-8 text-center text-[15px] text-texte-2">Aucun livre {{ $filtres['q'] !== '' || $filtres['categorie'] !== '' ? 'ne correspond à votre recherche' : 'au catalogue pour l’instant' }}.</p>
            @endforelse
        </section>
    @else
        <section class="flex flex-col rounded-panneau border border-trait bg-white shadow-pose">
            @forelse ($emprunts as $emprunt)
                <article class="flex flex-wrap items-center justify-between gap-3 border-b border-trait-doux px-5 py-3.5 last:border-b-0">
                    <div class="flex min-w-0 flex-col">
                        <h2 class="text-[16px] font-semibold">{{ $emprunt->exemplaire->ressource->titre }}</h2>
                        <p class="text-sm text-texte-2">{{ $plusieursEnfants ? $emprunt->inscription->eleve->prenoms.' · ' : '' }}emprunté le {{ $emprunt->emprunte_le->format('d/m/Y') }} · exemplaire {{ $emprunt->exemplaire->code }}</p>
                    </div>
                    @if (! $emprunt->enCours())
                        <span class="inline-flex h-7 items-center rounded-full bg-succes-fond px-3 text-sm font-medium text-succes">{{ $emprunt->issue === 'perdu' ? 'Déclaré perdu' : 'Rendu' }} le {{ $emprunt->rendu_le->format('d/m/Y') }}</span>
                    @elseif ($emprunt->enRetard())
                        <span class="inline-flex h-7 items-center rounded-full bg-erreur-fond px-3 text-sm font-semibold text-erreur">En retard · à rendre depuis le {{ $emprunt->retour_prevu_le->format('d/m/Y') }}</span>
                    @else
                        <span class="inline-flex h-7 items-center rounded-full bg-encre-50 px-3 text-sm font-medium text-encre-700">À rendre le {{ $emprunt->retour_prevu_le->format('d/m/Y') }}</span>
                    @endif
                </article>
            @empty
                <p class="px-5 py-8 text-center text-[15px] text-texte-2">Aucun livre emprunté.</p>
            @endforelse
        </section>
    @endif

    @if ($ressources && ($ressources->previousPageUrl() || $ressources->nextPageUrl()))
        <nav aria-label="Pages" class="flex items-center justify-between gap-3">
            @if ($ressources->previousPageUrl())
                <a href="{{ $ressources->previousPageUrl() }}" class="inline-flex min-h-11 items-center rounded-champ border border-trait-fort bg-white px-4 font-semibold text-texte no-underline hover:bg-survol">Page précédente</a>
            @else
                <span></span>
            @endif
            @if ($ressources->nextPageUrl())
                <a href="{{ $ressources->nextPageUrl() }}" class="inline-flex min-h-11 items-center rounded-champ border border-trait-fort bg-white px-4 font-semibold text-texte no-underline hover:bg-survol">Page suivante</a>
            @endif
        </nav>
    @endif
@endsection
