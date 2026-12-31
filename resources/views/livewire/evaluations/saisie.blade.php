@php
    use App\Domaine\Socle\Support\Nombre;
    $total = count($eleves);
    $saisies = max(0, $total - $stats['manquantes']);
    $part = $total > 0 ? (int) round($saisies * 100 / $total) : 0;
    $compteur = $saisies.' '.($saisies > 1 ? 'notes saisies' : 'note saisie').' sur '.$total
        .' · '.$stats['absents'].' '.($stats['absents'] > 1 ? 'absents' : 'absent')
        .' · '.$stats['dispenses'].' '.($stats['dispenses'] > 1 ? 'dispensés' : 'dispensé');
@endphp
{{-- Saisie des notes (P-ENS-1, maquette « Enseignant · Saisie des notes ») : la grille à gauche,
     l'évaluation (avancement, statistiques, actions) à droite et toujours visible. --}}
<div class="flex flex-col gap-6" x-data="grilleNotes({{ $evaluation->id }}, @js($modifiees))">
    <x-ui.en-tete aide="notes" :surtitre="'Notes · '.$evaluation->classe->nom.' · '.$evaluation->matiere->libelle"
        :titre="$evaluation->type->libelle.($evaluation->titre ? ' · '.$evaluation->titre : '')"
        :sous-titre="$evaluation->periode->libelle.' · '.$evaluation->date_evaluation->translatedFormat('D j M Y').' · barème '.Nombre::decimal($evaluation->bareme)">
        <x-slot:actions>
            <x-ui.bouton variante="secondaire" :href="$correction ? route('suivi-notes') : route('notes', ['cours' => $evaluation->classe_id.'-'.$evaluation->matiere_id])" wire:navigate>Retour</x-ui.bouton>
        </x-slot:actions>
    </x-ui.en-tete>

    @error('evaluation')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror

    @if ($verrouillee)
        <x-ui.alerte ton="info">Le {{ $evaluation->periode->libelle }} est verrouillé pour la {{ $evaluation->classe->nom }} : le conseil de classe l’a validé, les notes sont consultables mais ne changent plus.</x-ui.alerte>
    @elseif ($deposee && ! $correction)
        <x-ui.alerte ton="info">Les notes sont déposées depuis le {{ $evaluation->terminee_le?->format('d/m/Y') }} : elles ne changent plus. Pour une correction, demandez au censeur de les rouvrir.</x-ui.alerte>
    @elseif ($correction)
        <div class="rounded-panneau border border-attention/40 bg-attention-fond px-5 py-4">
            <x-ui.champ libelle="Motif de la correction (obligatoire, inscrit au journal)" nom="motif" wire:model.blur="motif" aide="Vous corrigez les notes d’un enseignant : {{ $evaluation->enseignant->nomComplet() }}." />
        </div>
    @endif

    <div x-show="nbAttente > 0" x-cloak class="flex items-center gap-3 rounded-panneau border border-attention/40 bg-attention-fond px-5 py-3 text-courant text-attention">
        <x-ui.icone nom="alerte" />
        <span><strong x-text="nbAttente"></strong> note(s) pas encore envoyée(s) : connexion interrompue. Elles sont gardées sur ce poste et repartent toutes seules au retour du réseau.</span>
    </div>

    @unless ($figee)
        {{-- Aide-mémoire du clavier. --}}
        <p class="flex flex-wrap items-center gap-x-5 gap-y-2 rounded-panneau bg-encre-50 px-4 py-2.5 text-courant text-encre-800">
            <span class="flex items-center gap-1.5"><kbd class="touche">Entrée</kbd> élève suivant</span>
            <span class="flex items-center gap-1.5"><kbd class="touche">a</kbd> absent</span>
            <span class="flex items-center gap-1.5"><kbd class="touche">aj</kbd> absent justifié</span>
            <span class="flex items-center gap-1.5"><kbd class="touche">d</kbd> dispensé</span>
            <span class="flex items-center gap-1.5 md:hidden">Sur téléphone : boutons « Abs. » et « Disp. », un second appui annule</span>
            <span class="flex items-center gap-1.5 max-md:hidden"><kbd class="touche">Ctrl</kbd><kbd class="touche">V</kbd> coller une colonne copiée depuis Excel</span>
        </p>
    @endunless

    <p class="sticky top-3 z-10 rounded-panneau md:top-20 border border-trait bg-white px-4 py-2.5 text-courant font-semibold tabular-nums shadow-pose lg:hidden" aria-live="polite">{{ $compteur }}</p>

    <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_300px]">
        <x-ui.panneau class="overflow-hidden">
            <p class="sr-only">Saisissez la note puis Entrée pour passer à l’élève suivant ; « a » = absent, « aj » = absent justifié, « d » = dispensé ; case vide = pas de note. Une colonne copiée depuis Excel se colle en une fois.</p>
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th class="w-12">N°</th><th>Élève</th><th class="text-center">Note sur {{ Nombre::decimal($evaluation->bareme) }}</th><th class="max-sm:hidden">Enregistrement</th></tr></thead>
                    <tbody wire:ignore>
                        @foreach ($eleves as $i => $inscription)
                            @php
                                $note = $notes->get($inscription->id);
                                $valeur = $note?->affichage() ?? '';
                            @endphp
                            <tr wire:key="ligne-note-{{ $inscription->id }}" class="focus-within:[&>td]:bg-encre-50/70">
                                <td class="tabular-nums text-texte-2">{{ $i + 1 }}</td>
                                <td class="font-medium">
                                    {{ $inscription->eleve->nom }} {{ $inscription->eleve->prenoms }}
                                    <span class="block text-sm sm:hidden">
                                        <span x-show="etats[{{ $inscription->id }}] === 'erreur'" x-text="messages[{{ $inscription->id }}]" class="text-erreur"></span>
                                    </span>
                                </td>
                                <td class="px-1 py-1.5 text-center">
                                    @if (in_array($inscription->id, $dispensesMatiere, true))
                                        {{-- S2-05 : dispensé de la matière (fiche de l'élève) : rien à saisir. --}}
                                        <span class="inline-flex min-h-11 items-center rounded-champ bg-discret px-3 text-courant font-semibold text-encre-800">Dispensé de la matière</span>
                                    @else
                                    {{-- Critique de design du 19/12 : sur ordinateur, « Abs. » et « Disp. » à côté de la case
                                         (une ligne par élève, ~56 px) ; empilés sous la case sur téléphone seulement. --}}
                                    <span class="flex flex-col items-center gap-1.5 md:flex-row md:justify-center">
                                    <input type="text" inputmode="decimal" autocomplete="off" value="{{ $valeur }}" data-initiale="{{ $valeur }}"
                                        data-ligne="{{ $i }}" data-colonne="0" data-inscription="{{ $inscription->id }}"
                                        aria-label="Note de {{ $inscription->eleve->nom }} {{ $inscription->eleve->prenoms }}"
                                        @disabled($figee)
                                        x-on:change="quitter($event)" x-on:keydown.enter.prevent="suivante($event)" x-on:paste="coller($event)"
                                        :class="{ 'border-erreur text-erreur': etats[{{ $inscription->id }}] === 'erreur', 'border-attention': etats[{{ $inscription->id }}] === 'attente', 'border-succes': etats[{{ $inscription->id }}] === 'ok' }"
                                        class="h-11 w-24 rounded-champ border border-trait-fort bg-white text-center text-courant font-semibold tabular-nums transition-[border-color,box-shadow] duration-150 focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none disabled:bg-discret disabled:font-normal">
                                    @unless ($figee)
                                        {{-- S2-03 : sur téléphone, un appui pour absent ou dispensé ; un second appui annule. --}}
                                        <span class="flex justify-center gap-1.5">
                                            @foreach (['a' => ['Abs.', 'Absent'], 'd' => ['Disp.', 'Dispensé']] as $code => [$court, $long])
                                                <button type="button" x-on:click="basculer({{ $inscription->id }}, '{{ $code }}')"
                                                    :aria-pressed="estEtat({{ $inscription->id }}, '{{ $code }}') ? 'true' : 'false'"
                                                    aria-label="{{ $long }} : {{ $inscription->eleve->nom }} {{ $inscription->eleve->prenoms }}"
                                                    :class="estEtat({{ $inscription->id }}, '{{ $code }}') ? 'border-encre-700 bg-encre-700 text-white' : 'border-trait-fort bg-white text-encre-800'"
                                                    class="min-h-11 min-w-14 rounded-champ border px-2 text-courant font-semibold">{{ $court }}</button>
                                            @endforeach
                                        </span>
                                    @endunless
                                    </span>
                                    <span class="mt-1 block text-sm empty:hidden font-semibold text-encre-800" x-text="libelleEtat({{ $inscription->id }})">{{ $note !== null && $note->etat !== \App\Domaine\Evaluations\Enums\EtatNote::Notee ? $note->etat->libelle() : '' }}</span>
                                    @endif
                                    <button type="button" x-show="modifiees[{{ $inscription->id }}]" @if (! in_array($inscription->id, $modifiees, true)) x-cloak @endif
                                        x-on:click="$wire.voirHistorique({{ $inscription->id }})"
                                        class="mx-auto mt-1 flex items-center gap-1 rounded-champ px-1.5 py-0.5 text-sm font-medium text-encre-700 hover:bg-encre-50">
                                        <x-ui.icone nom="horloge" taille="size-4" />Modifiée
                                    </button>
                                </td>
                                <td class="text-sm max-sm:hidden">
                                    <span x-show="etats[{{ $inscription->id }}] === 'erreur'" x-text="messages[{{ $inscription->id }}]" class="text-erreur"></span>
                                    <span x-show="etats[{{ $inscription->id }}] === 'attente'" class="text-attention">Pas encore envoyée</span>
                                    <span x-show="etats[{{ $inscription->id }}] === 'envoi'" class="text-texte-3">Envoi…</span>
                                    <span x-show="etats[{{ $inscription->id }}] === 'ok'" x-cloak class="inline-flex items-center gap-1 text-succes"><x-ui.icone nom="valider" taille="size-4" />Enregistrée</span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-ui.panneau>

        {{-- L'évaluation : reste visible pendant la saisie (ordinateur). --}}
        <aside class="flex flex-col gap-4 rounded-panneau border border-trait bg-white p-5 shadow-pose lg:sticky lg:top-24">
            <h2 class="text-intertitre font-semibold">Cette évaluation</h2>
            <div class="flex flex-col gap-2">
                <div class="flex items-baseline justify-between text-courant">
                    <span class="text-texte-2">Notes saisies</span>
                    <span class="font-semibold tabular-nums">{{ $saisies }} sur {{ $total }}</span>
                </div>
                {{-- Le total est déjà au-dessus : ici, seulement les absents et les dispensés. --}}
                <p class="text-sm text-texte-2 tabular-nums max-lg:hidden">{{ $stats['absents'].' '.($stats['absents'] > 1 ? 'absents' : 'absent').' · '.$stats['dispenses'].' '.($stats['dispenses'] > 1 ? 'dispensés' : 'dispensé') }}</p>
                <x-ui.jauge :valeur="$part" :ton="$part === 100 ? 'succes' : 'encre'" hauteur="h-2" />
            </div>
            <dl class="flex flex-col text-courant">
                <div class="flex items-baseline justify-between border-t border-trait-doux py-2.5"><dt class="text-texte-2">Moyenne</dt><dd class="font-semibold tabular-nums">{{ $stats['moyenne'] !== null ? Nombre::decimal($stats['moyenne']) : '—' }}</dd></div>
                <div class="flex items-baseline justify-between border-t border-trait-doux py-2.5"><dt class="text-texte-2">Plus basse</dt><dd class="font-semibold tabular-nums">{{ $stats['min'] !== null ? Nombre::decimal($stats['min']) : '—' }}</dd></div>
                <div class="flex items-baseline justify-between border-t border-trait-doux py-2.5"><dt class="text-texte-2">Plus haute</dt><dd class="font-semibold tabular-nums">{{ $stats['max'] !== null ? Nombre::decimal($stats['max']) : '—' }}</dd></div>
                <div class="flex items-baseline justify-between border-t border-trait-doux py-2.5"><dt class="text-texte-2">Sans note</dt><dd class="font-semibold tabular-nums {{ $stats['manquantes'] > 0 ? 'text-attention' : '' }}">{{ $stats['manquantes'] }}</dd></div>
            </dl>

            @if ($deposee && ! $verrouillee)
                <div class="flex flex-col gap-3 border-t border-trait-doux pt-4">
                    <x-ui.etiquette ton="succes" class="self-start">Notes déposées le {{ $evaluation->terminee_le?->format('d/m/Y') }}</x-ui.etiquette>
                    @can('notes.corriger')
                        <form wire:submit="rouvrir" class="flex flex-col gap-3">
                            <x-ui.champ libelle="Motif pour rouvrir" nom="motifReouverture" wire:model="motifReouverture" aide="L’enseignant pourra de nouveau modifier ces notes. Le motif est inscrit au journal." />
                            <x-ui.bouton type="submit" variante="secondaire" class="w-full" chargement="rouvrir">Rouvrir les notes</x-ui.bouton>
                        </form>
                    @endcan
                </div>
            @elseif (! $verrouillee)
                <div class="flex flex-col gap-3 border-t border-trait-doux pt-4">
                    @if ($evaluation->etat->value !== 'terminee')
                        <x-ui.bouton class="w-full" wire:click="terminer" chargement="terminer">Terminer</x-ui.bouton>
                        <p class="text-sm text-texte-2">Les parents voient ces notes quand vous avez terminé la saisie. Vous pourrez encore les corriger tant que vous ne les avez pas déposées.</p>
                    @else
                        <x-ui.etiquette ton="succes" class="self-start">Saisie terminée le {{ $evaluation->terminee_le?->format('d/m/Y') }}</x-ui.etiquette>
                    @endif
                    {{-- Dépôt (28/12/2026) : caché tant que des notes attendent le retour du réseau. --}}
                    <div x-show="nbAttente === 0" class="flex flex-col gap-2 [&>div]:w-full [&>div>span]:w-full">
                        <x-ui.confirmation titre="Déposer ces notes ?" confirmer="Déposer les notes" action="deposer">
                            <x-slot:declencheur><x-ui.bouton :variante="$evaluation->etat->value === 'terminee' ? 'principal' : 'secondaire'" icone="valider" class="w-full">Déposer les notes</x-ui.bouton></x-slot:declencheur>
                            @if ($stats['manquantes'] > 0)<strong class="text-attention">{{ $stats['manquantes'] }} {{ $stats['manquantes'] > 1 ? 'élèves n’ont' : 'élève n’a' }} pas encore de note.</strong>@endif
                            Après le dépôt, vous ne pourrez plus modifier ces notes : seul le censeur pourra les rouvrir. Les parents les verront.
                        </x-ui.confirmation>
                        <p class="text-sm text-texte-2">Une fois déposées, les notes ne changent plus.</p>
                    </div>
                    @if ($absentsJustifies > 0)
                        <x-ui.bouton variante="secondaire" class="h-auto min-h-10 w-full py-2 whitespace-normal" wire:click="reporterAbsences" chargement="reporterAbsences">Noter « aj » les {{ $absentsJustifies }} absent(s) justifié(s) à l’appel</x-ui.bouton>
                    @endif
                    <form wire:submit="changerBareme" class="flex flex-col gap-1.5">
                        <label for="nouveau-bareme" class="text-sm font-semibold">Corriger le barème</label>
                        <div class="flex items-center gap-2">
                            <input id="nouveau-bareme" type="text" inputmode="numeric" wire:model="nouveauBareme" class="h-10 w-20 rounded-champ border border-trait-fort bg-white px-2 text-center tabular-nums focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                            <x-ui.bouton type="submit" variante="secondaire" chargement="changerBareme">Appliquer</x-ui.bouton>
                        </div>
                    </form>
                    <div class="flex flex-col gap-2 border-t border-trait-doux pt-4">
                        <h3 class="text-sm font-semibold">Saisir sans connexion</h3>
                        <p class="text-sm text-texte-2">Téléchargez le modèle Excel, remplissez la colonne « Note » chez vous, puis déposez-le : vous verrez les notes avant de les enregistrer.</p>
                        <x-ui.bouton variante="secondaire" icone="telecharger" class="w-full" wire:click="telechargerModele" chargement="telechargerModele">Modèle Excel</x-ui.bouton>
                        <form wire:submit="analyserFichier" class="flex flex-col gap-2">
                            <label for="fichier-notes" class="text-sm font-semibold">Fichier rempli (.xlsx)</label>
                            <input id="fichier-notes" type="file" accept=".xlsx" wire:model="fichier" class="text-sm file:mr-3 file:min-h-10 file:rounded-champ file:border file:border-trait-fort file:bg-white file:px-3 file:font-medium">
                            @error('fichier')<p class="text-sm text-erreur">{{ $message }}</p>@enderror
                            <x-ui.bouton type="submit" variante="secondaire" class="w-full" chargement="analyserFichier">Vérifier le fichier</x-ui.bouton>
                        </form>
                    </div>
                    @if ($notes->isEmpty())
                        <x-ui.confirmation titre="Supprimer cette évaluation ?" confirmer="Supprimer" action="supprimer" variante="danger">
                            <x-slot:declencheur><x-ui.bouton variante="discret" class="px-0 text-erreur hover:bg-transparent hover:underline">Supprimer l’évaluation</x-ui.bouton></x-slot:declencheur>
                            Elle n’a aucune note. Vous pourrez en créer une autre.
                        </x-ui.confirmation>
                    @endif
                </div>
            @endif
        </aside>
    </div>

    @if ($historique !== null)
        <x-ui.panneau-lateral :titre="'Historique de la note · '.$historique['eleve']">
            <p class="text-courant text-texte-2">Chaque modification et chaque effacement de cette note, du plus ancien au plus récent. Cet historique ne peut être ni modifié ni supprimé.</p>
            <ol class="flex flex-col gap-3 text-courant">
                @foreach ($historique['phrases'] as $phrase)
                    <li class="border-t border-trait-doux pt-3 first:border-t-0 first:pt-0">{{ $phrase }}</li>
                @endforeach
            </ol>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Fermer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($apercu !== null)
        @php
            $enErreur = collect($apercu)->whereNotNull('erreur')->count();
            $aEnregistrer = collect($apercu)->filter(fn ($l) => $l['erreur'] === null && $l['change'])->count();
        @endphp
        <x-ui.panneau-lateral titre="Notes du fichier" fermer="annulerImport">
            <p class="text-courant"><strong>{{ $aEnregistrer }}</strong> note(s) à enregistrer @if ($enErreur > 0) · <strong class="text-erreur">{{ $enErreur }}</strong> ligne(s) en erreur, ignorée(s)@endif. Une case vide ou une note identique ne change rien.</p>
            <div class="overflow-x-auto">
                <table class="w-full text-courant">
                    <thead><tr class="text-left text-sm text-texte-2"><th class="py-1.5">Élève</th><th class="py-1.5 text-right">Avant</th><th class="py-1.5 text-right">Fichier</th></tr></thead>
                    <tbody>
                        @foreach ($apercu as $ligne)
                            <tr class="border-t border-trait-doux">
                                <td class="py-1.5">{{ $ligne['eleve'] }}@if ($ligne['erreur'])<span class="block text-sm text-erreur">Ligne {{ $ligne['ligne'] }} : {{ $ligne['erreur'] }}</span>@endif</td>
                                <td class="py-1.5 text-right tabular-nums text-texte-2">{{ $ligne['avant'] }}</td>
                                <td class="py-1.5 text-right tabular-nums {{ $ligne['change'] ? 'font-semibold' : 'text-texte-2' }}">{{ $ligne['saisie'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="annulerImport">Annuler</x-ui.bouton>
                <x-ui.bouton wire:click="importerFichier" chargement="importerFichier" :disabled="$aEnregistrer === 0">Enregistrer {{ $aEnregistrer }} note(s)</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
