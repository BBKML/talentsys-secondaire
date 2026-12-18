{{-- Lecteur de la bibliothèque, commun à l'espace du personnel et au portail des familles (décision du
     client du 06/12/2026 : vidéos et fichiers se lisent dans la plateforme). PDF dessiné par PDF.js,
     vidéo et son par le lecteur du navigateur (avance possible : fichier servi par morceaux), image et
     texte affichés dans la page, vidéo YouTube, Vimeo ou Dailymotion intégrée.
     Sert aussi aux supports des cours en ligne (E-learning, 17/12/2026 ; plusieurs par cours depuis le
     18/12/2026, vue elearning.supports).
     Paramètres : $ressource, $urlFichier (null si le fichier manque), $texte (contenu d'un .txt). --}}
@php
    $aFichier = $ressource->fichier_chemin !== null;
    $mode = $aFichier ? $ressource->modeLecture() : null;
    $videoDuLien = $ressource->videoIntegree();
    $urlTelecharger = $urlFichier ? $urlFichier.'?telecharger=1' : null;
    $boutonOutil = 'inline-flex h-10 min-w-10 items-center justify-center gap-2 rounded-champ border border-trait-fort bg-white px-2.5 text-courant font-semibold text-texte hover:bg-survol disabled:cursor-not-allowed disabled:opacity-40';
    $lienSecondaire = 'inline-flex min-h-11 items-center gap-2 rounded-champ border border-trait-fort bg-white px-4 font-semibold text-texte no-underline shadow-pose hover:bg-survol';
    $message = 'flex flex-col items-start gap-3 rounded-panneau border border-trait bg-white px-5 py-5 text-courant shadow-pose';
    $deCours = $ressource instanceof \App\Domaine\Elearning\Modeles\Support;
    $nomAffiche = $deCours ? $ressource->nom() : $ressource->titre;
@endphp
<div class="flex flex-col gap-4">
    @if ($aFichier && $urlFichier === null)
        <div class="{{ $message }}" role="alert">
            <p class="font-semibold text-erreur">{{ $deCours ? 'Ce fichier du cours est introuvable.' : 'Le fichier de cette ressource est introuvable.' }}</p>
            <p class="text-texte-2">{{ $deCours ? 'Signalez-le à l’enseignant : il doit l’envoyer à nouveau.' : 'Signalez-le à la bibliothèque : il doit être publié à nouveau.' }}</p>
        </div>
    @elseif ($mode === 'pdf')
        <div data-lecteur-pdf="{{ $urlFichier }}" x-data="lecteurPdf" wire:ignore class="flex flex-col overflow-hidden rounded-panneau border border-trait bg-white shadow-pose">
            <div data-barre hidden class="flex flex-wrap items-center gap-2 border-b border-trait px-3 py-2">
                <span data-compteur class="mr-auto text-courant font-medium text-texte-2" aria-live="polite"></span>
                <button type="button" data-zoom-moins class="{{ $boutonOutil }}" ><x-ui.icone nom="moins" />Réduire</button>
                <span data-valeur-zoom class="min-w-14 text-center text-courant tabular-nums">100 %</span>
                <button type="button" data-zoom-plus class="{{ $boutonOutil }}" ><x-ui.icone nom="plus" />Agrandir</button>
                <button type="button" data-ajuster class="{{ $boutonOutil }}">Largeur de la page</button>
                <button type="button" data-plein-ecran hidden class="{{ $boutonOutil }}">Plein écran</button>
            </div>
            <div data-pages tabindex="0" aria-label="Pages du document" class="h-[78dvh] space-y-3 overflow-auto bg-discret p-3 [:fullscreen>&]:h-auto [:fullscreen>&]:flex-1">
                <p data-etat class="mx-auto mt-10 max-w-md text-center text-courant text-texte-2 data-[ton=erreur]:font-semibold data-[ton=erreur]:text-erreur">Chargement du document…</p>
            </div>
            <noscript>
                <p class="border-t border-trait px-4 py-3 text-courant">Le lecteur a besoin de JavaScript, désactivé sur ce navigateur. <a href="{{ $urlFichier }}">Ouvrir le PDF</a>.</p>
            </noscript>
        </div>
    @elseif ($mode === 'video')
        <video controls preload="metadata" playsinline src="{{ $urlFichier }}" class="max-h-[78dvh] w-full rounded-panneau bg-black">
            Votre navigateur ne lit pas cette vidéo : <a href="{{ $urlTelecharger }}">téléchargez-la</a>.
        </video>
    @elseif ($mode === 'audio')
        <div class="rounded-panneau border border-trait bg-white px-5 py-5 shadow-pose">
            <audio controls preload="metadata" src="{{ $urlFichier }}" class="w-full">
                Votre navigateur ne lit pas ce son : <a href="{{ $urlTelecharger }}">téléchargez-le</a>.
            </audio>
        </div>
    @elseif ($mode === 'image')
        <img src="{{ $urlFichier }}" alt="{{ $nomAffiche }}" class="mx-auto max-h-[85dvh] w-auto max-w-full rounded-panneau border border-trait bg-white shadow-pose">
    @elseif ($mode === 'texte' && $texte !== null)
        <pre class="max-h-[78dvh] overflow-auto rounded-panneau border border-trait bg-white px-5 py-4 font-sans text-courant leading-7 break-words whitespace-pre-wrap shadow-pose">{{ $texte }}</pre>
    @elseif ($aFichier)
        <div class="{{ $message }}">
            <p class="font-semibold">{{ $mode === 'texte' ? 'Ce texte est trop long pour s’afficher dans la page.' : 'Ce format ne s’affiche pas dans la plateforme.' }}</p>
            <p class="text-texte-2">Téléchargez-le pour le lire.</p>
        </div>
    @endif

    @if ($ressource->lien)
        @if ($videoDuLien)
            <div class="aspect-video w-full overflow-hidden rounded-panneau bg-black">
                <iframe src="{{ $videoDuLien }}" title="{{ $nomAffiche }}" class="size-full" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; fullscreen" allowfullscreen referrerpolicy="strict-origin-when-cross-origin" loading="lazy"></iframe>
            </div>
        @else
            <div class="{{ $message }}">
                <p>{{ $aFichier ? 'Complément en ligne' : ($deCours ? 'Ce lien mène' : 'Cette ressource se trouve') }} sur le site <strong>{{ parse_url($ressource->lien, PHP_URL_HOST) }}</strong>, qui ne s’affiche pas à l’intérieur de la plateforme.</p>
                <a href="{{ $ressource->lien }}" target="_blank" rel="noopener noreferrer" class="{{ $lienSecondaire }}">Ouvrir le site</a>
            </div>
        @endif
    @endif

    @if ($urlTelecharger)
        <p class="text-sm text-texte-2">
            <a href="{{ $urlTelecharger }}" class="inline-flex min-h-11 items-center gap-2 font-medium">
                <x-ui.icone nom="telecharger" taille="size-4" />Télécharger pour lire sans connexion ({{ collect([$ressource->format(), $ressource->tailleLisible()])->filter()->implode(' · ') }})
            </a>
        </p>
    @endif
</div>
