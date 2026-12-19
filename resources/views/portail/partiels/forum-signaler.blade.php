{{-- « Signaler » un message du forum dans le portail, sans JavaScript : le formulaire s'ouvre sur place. --}}
<details class="group">
    <summary class="inline-flex min-h-8 cursor-pointer list-none items-center font-medium text-texte-2 hover:text-texte hover:underline [&::-webkit-details-marker]:hidden">Signaler</summary>
    <form method="POST" action="{{ route('portail.forum.signaler', ['message' => $message->id]) }}" class="mt-1 flex w-72 max-w-full flex-col gap-2 rounded-champ border border-trait bg-white p-3 shadow-pose">
        @csrf
        <fieldset class="flex flex-col gap-1">
            <legend class="mb-1 text-sm font-semibold text-texte">Pourquoi ce message vous gêne-t-il ?</legend>
            @foreach ($motifs as $cle => $libelle)
                <label class="flex min-h-9 items-center gap-2 text-sm text-texte"><input type="radio" name="motif" value="{{ $cle }}" required class="size-4 accent-encre-600">{{ $libelle }}</label>
            @endforeach
        </fieldset>
        <label class="flex flex-col gap-1 text-sm text-texte">
            <span class="font-semibold">Précision <span class="font-normal text-texte-2">(facultatif)</span></span>
            <input type="text" name="precision" maxlength="300" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
        </label>
        <button type="submit" class="inline-flex h-10 items-center justify-center rounded-champ border border-encre-600 bg-white px-4 text-courant font-semibold text-encre-700 hover:bg-encre-50">Signaler ce message</button>
    </form>
</details>
