@php
    use App\Domaine\Socle\Support\Nombre;
@endphp
<div class="flex flex-col gap-6" x-data="grilleNotes({{ $evaluation->id }})">
    <x-ui.en-tete :titre="$evaluation->classe->nom.' · '.$evaluation->matiere->libelle"
        :sous-titre="$evaluation->type->libelle.($evaluation->titre ? ' · '.$evaluation->titre : '').' · '.$evaluation->date_evaluation->format('d/m/Y').' · sur '.Nombre::decimal($evaluation->bareme).' · '.$evaluation->periode->libelle">
        <x-slot:actions>
            <x-ui.bouton variante="secondaire" :href="$correction ? route('suivi-notes') : route('notes', ['cours' => $evaluation->classe_id.'-'.$evaluation->matiere_id])" wire:navigate>Retour</x-ui.bouton>
        </x-slot:actions>
    </x-ui.en-tete>

    @error('evaluation')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror

    @if ($verrouillee)
        <x-ui.alerte ton="info">Le {{ $evaluation->periode->libelle }} est verrouillé pour la {{ $evaluation->classe->nom }} : le conseil de classe l’a validé, les notes sont consultables mais ne changent plus.</x-ui.alerte>
    @elseif ($correction)
        <div class="rounded-panneau border border-attention bg-attention-fond px-5 py-4">
            <x-ui.champ libelle="Motif de la correction (obligatoire, inscrit au journal)" nom="motif" wire:model.blur="motif" aide="Vous corrigez les notes d’un enseignant : {{ $evaluation->enseignant->nomComplet() }}." />
        </div>
    @endif

    <div x-show="nbAttente > 0" x-cloak class="flex items-center gap-3 rounded-panneau border border-attention bg-attention-fond px-5 py-3 text-[15px] text-attention">
        <x-ui.icone nom="alerte" />
        <span><strong x-text="nbAttente"></strong> note(s) pas encore envoyée(s) : connexion interrompue. Elles sont gardées sur ce poste et repartent toutes seules au retour du réseau.</span>
    </div>

    <x-ui.panneau>
        <p class="px-5 pt-4 text-sm text-texte-2">Saisissez la note puis Entrée pour passer à l’élève suivant ; « a » = absent, « aj » = absent justifié, « d » = dispensé ; case vide = pas de note. Une colonne copiée depuis Excel se colle en une fois dans la première case.</p>
        <div class="overflow-x-auto">
            <table class="tableau">
                <thead><tr><th class="w-12">N°</th><th>Élève</th><th class="w-40 text-center">Note sur {{ Nombre::decimal($evaluation->bareme) }}</th><th>Remarque</th></tr></thead>
                <tbody wire:ignore>
                    @foreach ($eleves as $i => $inscription)
                        @php
                            $note = $notes->get($inscription->id);
                            $valeur = $note?->affichage() ?? '';
                        @endphp
                        <tr wire:key="ligne-note-{{ $inscription->id }}">
                            <td class="tabular-nums text-texte-2">{{ $i + 1 }}</td>
                            <td class="font-medium">{{ $inscription->eleve->nom }} {{ $inscription->eleve->prenoms }}</td>
                            <td class="px-1 py-1.5 text-center">
                                <input type="text" inputmode="decimal" autocomplete="off" value="{{ $valeur }}" data-initiale="{{ $valeur }}"
                                    data-ligne="{{ $i }}" data-colonne="0" data-inscription="{{ $inscription->id }}"
                                    aria-label="Note de {{ $inscription->eleve->nom }} {{ $inscription->eleve->prenoms }}"
                                    @disabled($verrouillee)
                                    x-on:change="quitter($event)" x-on:keydown.enter.prevent="suivante($event)" x-on:paste="coller($event)"
                                    :class="{ 'border-erreur': etats[{{ $inscription->id }}] === 'erreur', 'border-attention': etats[{{ $inscription->id }}] === 'attente', 'border-succes': etats[{{ $inscription->id }}] === 'ok' }"
                                    class="h-9 w-24 rounded-[6px] border border-trait-fort bg-white text-center text-[15px] tabular-nums focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none disabled:bg-discret">
                            </td>
                            <td class="text-sm">
                                <span x-show="etats[{{ $inscription->id }}] === 'erreur'" x-text="messages[{{ $inscription->id }}]" class="text-erreur"></span>
                                <span x-show="etats[{{ $inscription->id }}] === 'attente'" class="text-attention">Pas encore envoyée</span>
                                <span x-show="etats[{{ $inscription->id }}] === 'envoi'" class="text-texte-3">Envoi…</span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-ui.panneau>

    <div class="flex flex-wrap items-center justify-between gap-4 rounded-panneau border border-trait bg-white px-5 py-4">
        <dl class="flex flex-wrap gap-x-8 gap-y-2 text-[15px]">
            <div><dt class="text-sm text-texte-2">Moyenne</dt><dd class="font-semibold tabular-nums">{{ $stats['moyenne'] !== null ? Nombre::decimal($stats['moyenne']) : '—' }}</dd></div>
            <div><dt class="text-sm text-texte-2">Plus basse</dt><dd class="font-semibold tabular-nums">{{ $stats['min'] !== null ? Nombre::decimal($stats['min']) : '—' }}</dd></div>
            <div><dt class="text-sm text-texte-2">Plus haute</dt><dd class="font-semibold tabular-nums">{{ $stats['max'] !== null ? Nombre::decimal($stats['max']) : '—' }}</dd></div>
            <div><dt class="text-sm text-texte-2">Sans note</dt><dd class="font-semibold tabular-nums {{ $stats['manquantes'] > 0 ? 'text-attention' : '' }}">{{ $stats['manquantes'] }}</dd></div>
        </dl>
        @unless ($verrouillee)
            <div class="flex flex-wrap items-center gap-3">
                @if ($notes->isEmpty())
                    <x-ui.confirmation titre="Supprimer cette évaluation ?" confirmer="Supprimer" action="supprimer" variante="danger">
                        <x-slot:declencheur><x-ui.bouton variante="secondaire">Supprimer</x-ui.bouton></x-slot:declencheur>
                        Elle n’a aucune note. Vous pourrez en créer une autre.
                    </x-ui.confirmation>
                @endif
                <form wire:submit="changerBareme" class="flex items-center gap-2">
                    <label for="nouveau-bareme" class="text-sm text-texte-2">Corriger le barème</label>
                    <input id="nouveau-bareme" type="text" inputmode="numeric" wire:model="nouveauBareme" class="h-10 w-20 rounded-[6px] border border-trait-fort bg-white px-2 text-center tabular-nums">
                    <x-ui.bouton type="submit" variante="secondaire" chargement="changerBareme">Appliquer</x-ui.bouton>
                </form>
                @if ($absentsJustifies > 0)
                    <x-ui.bouton variante="secondaire" wire:click="reporterAbsences" chargement="reporterAbsences">Noter « aj » les {{ $absentsJustifies }} absent(s) justifié(s) à l’appel</x-ui.bouton>
                @endif
                @if ($evaluation->etat->value !== 'terminee')
                    <x-ui.bouton wire:click="terminer" chargement="terminer">Terminer</x-ui.bouton>
                @else
                    <x-ui.etiquette ton="succes">Saisie terminée le {{ $evaluation->terminee_le?->format('d/m/Y') }}</x-ui.etiquette>
                @endif
            </div>
        @endunless
    </div>
</div>
