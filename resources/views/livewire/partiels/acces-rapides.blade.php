{{-- Accès rapides de l'accueil : écrans du compte à portée de main ($acces, calculé par accueil.blade.php). --}}
@if ($acces->isNotEmpty())
    <section aria-labelledby="titre-acces" @class(['flex flex-col gap-3', 'md:hidden' => $accesTelephoneSeul])>
        <h2 id="titre-acces" class="text-intertitre font-semibold">Accès rapides</h2>
        <ul class="grid grid-cols-2 gap-3 sm:grid-cols-3 {{ in_array($acces->count(), [3, 5, 6], true) ? '' : 'lg:grid-cols-4' }}">
            @foreach ($acces as $entree)
                <li>
                    <a href="{{ route($entree['route']) }}" wire:navigate
                        class="group flex h-full items-center gap-3 rounded-panneau border border-transparent px-4 py-3.5 {{ \App\View\CodeCouleur::pastille(\App\View\CodeCouleur::pourRoute($entree['route'])) }} shadow-pose transition-[border-color,box-shadow,transform] duration-150 hover:-translate-y-px hover:border-encre-200 hover:shadow-[0_4px_14px_rgb(23_28_38/0.07)]">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-champ {{ \App\View\CodeCouleur::plein(\App\View\CodeCouleur::pourRoute($entree['route'])) }}">
                            <x-ui.icone :nom="$entree['icone']" />
                        </span>
                        <span class="min-w-0 text-courant leading-5 font-semibold">{{ $entree['libelle'] }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </section>
@endif
