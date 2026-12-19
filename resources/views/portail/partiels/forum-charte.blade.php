{{-- Charte du forum à accepter avant d'écrire (une fois, puis à chaque nouvelle version du texte). --}}
<section aria-labelledby="titre-charte" class="flex flex-col gap-3 rounded-panneau border border-encre-600/30 bg-white p-5 shadow-pose">
    <h2 id="titre-charte" class="flex items-center gap-2 text-intertitre leading-7 font-semibold"><x-ui.icone nom="discussion" class="text-encre-700" />Avant d’écrire : la charte du forum</h2>
    <div class="text-courant whitespace-pre-line text-texte">{{ $charte }}</div>
    <form method="POST" action="{{ route('portail.forum.charte') }}" class="flex flex-wrap items-center gap-3">
        @csrf
        @if ($groupeRetour)
            <input type="hidden" name="groupe" value="{{ $groupeRetour }}">
        @elseif ($entiteCharte ?? null)
            <input type="hidden" name="entite" value="{{ $entiteCharte }}">
        @endif
        <button type="submit" class="inline-flex h-11 items-center justify-center rounded-champ border border-encre-600 bg-encre-600 px-5 text-courant font-semibold text-white shadow-pose hover:bg-encre-700">J’ai lu la charte et je l’accepte</button>
        <span class="text-sm text-texte-2">Vous pouvez lire les groupes sans l’accepter.</span>
    </form>
</section>
