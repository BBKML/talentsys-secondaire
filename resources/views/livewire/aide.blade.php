<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Aide" sous-titre="Le guide court de votre rôle. Les autres guides sont accessibles ci-dessous." />

    <nav class="flex flex-wrap gap-2" aria-label="Guides">
        @foreach ($titres as $cle => $titre)
            <a href="{{ route('aide', ['guide' => $cle]) }}" wire:navigate @if ($guide === $cle) aria-current="page" @endif
                class="rounded-champ px-3 py-1.5 text-sm {{ $guide === $cle ? 'bg-encre-50 font-semibold text-encre-700' : 'text-texte-2 hover:bg-discret hover:text-texte' }}">{{ $titre }}</a>
        @endforeach
    </nav>

    <x-ui.panneau titre="Guide illustré">
        <div class="flex flex-wrap items-center gap-3 px-5 pb-4 text-courant">
            <p class="w-full text-texte-2">Chaque démarche pas à pas, avec des captures d'écran. Le PDF s'ouvre dans un nouvel onglet : vous pouvez l'imprimer.</p>
            <x-ui.bouton :href="route('aide.guide', ['guide' => $guidePdf])" target="_blank" rel="noopener">Ouvrir mon guide (PDF)</x-ui.bouton>
            @if ($guidePdf !== 'complet')
                <x-ui.bouton variante="secondaire" :href="route('aide.guide', ['guide' => 'complet'])" target="_blank" rel="noopener">Guide complet (PDF)</x-ui.bouton>
            @endif
        </div>
    </x-ui.panneau>

    <x-ui.panneau>
        <div class="max-w-3xl px-5 py-4 text-courant leading-relaxed [&_h1]:mb-3 [&_h1]:text-fenetre [&_h1]:font-bold [&_h2]:mt-5 [&_h2]:mb-2 [&_h2]:text-intertitre [&_h2]:font-semibold [&_p]:my-2 [&_ul]:my-2 [&_ul]:list-disc [&_ul]:pl-6 [&_ol]:my-2 [&_ol]:list-decimal [&_ol]:pl-6 [&_li]:my-1 [&_blockquote]:my-3 [&_blockquote]:border-l-4 [&_blockquote]:border-encre-200 [&_blockquote]:pl-3 [&_blockquote]:text-texte-2 [&_code]:font-mono [&_code]:text-sm [&_a]:text-encre-700 [&_a]:underline">
            {!! $contenu !!}
        </div>
    </x-ui.panneau>

    <x-ui.panneau titre="Pour tous">
        <div class="max-w-3xl px-5 pb-4 text-courant leading-relaxed [&_ul]:list-disc [&_ul]:pl-6 [&_li]:my-1">
            {!! $communs !!}
        </div>
    </x-ui.panneau>
</div>
