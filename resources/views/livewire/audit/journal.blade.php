@php
    $resume = function (object $entree): string {
        $avant = json_decode((string) $entree->avant, true) ?: [];
        $apres = json_decode((string) $entree->apres, true) ?: [];
        if ($entree->action === 'modification') {
            return collect($apres)->map(fn ($valeur, $champ) => $champ.' : '.\Illuminate\Support\Str::limit(json_encode($avant[$champ] ?? null, JSON_UNESCAPED_UNICODE), 40).' → '.\Illuminate\Support\Str::limit(json_encode($valeur, JSON_UNESCAPED_UNICODE), 40))->implode(' · ');
        }
        $source = $apres ?: $avant;
        foreach (['libelle', 'nom', 'fichier'] as $cle) {
            if (isset($source[$cle])) {
                return (string) $source[$cle];
            }
        }
        return '';
    };
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Journal d'audit" sous-titre="Qui a fait quoi, et quand. Le journal ne peut être ni modifié ni effacé." />

    <div class="flex flex-wrap items-end gap-4">
        <div class="w-52"><x-ui.selecteur libelle="Objet" nom="objet" wire:model.live="objet">
            <option value="">Tous</option>
            @foreach ($objets as $cle => $libelle)<option value="{{ $cle }}">{{ $libelle }}</option>@endforeach
        </x-ui.selecteur></div>
        <div class="w-60"><x-ui.selecteur libelle="Auteur" nom="utilisateur" wire:model.live="utilisateur">
            <option value="">Tous</option>
            @foreach ($auteurs as $auteur)<option value="{{ $auteur->id }}">{{ $auteur->nom }} {{ $auteur->prenoms }}</option>@endforeach
        </x-ui.selecteur></div>
        <div class="w-44"><x-ui.champ libelle="Du" nom="du" type="date" wire:model.live="du" /></div>
        <div class="w-44"><x-ui.champ libelle="Au" nom="au" type="date" wire:model.live="au" /></div>
    </div>

    <x-ui.panneau>
        @if ($entrees->isEmpty())
            <x-ui.etat-vide titre="Aucune entrée pour ces critères" texte="Élargissez la période ou retirez un filtre." />
        @else
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Date</th><th>Auteur</th><th>Action</th><th>Objet</th><th>Détail</th><th>Adresse IP</th></tr></thead>
                    <tbody>
                        @foreach ($entrees as $entree)
                            <tr wire:key="audit-{{ $entree->id }}">
                                <td class="text-sm whitespace-nowrap tabular-nums">{{ \Carbon\CarbonImmutable::parse($entree->cree_le)->format('d/m/Y H:i:s') }}</td>
                                <td class="text-sm">{{ $entree->auteur_nom ? $entree->auteur_nom.' '.$entree->auteur_prenoms : 'Système' }}</td>
                                <td class="text-sm">{{ \App\Domaine\Socle\Support\LibellesJournal::action($entree->action) }}</td>
                                <td class="text-sm whitespace-nowrap">{{ \App\Domaine\Socle\Support\LibellesJournal::objet($entree->sujet_type) }} @if ($entree->sujet_id)<span class="text-texte-2">n° {{ $entree->sujet_id }}</span>@endif</td>
                                <td class="max-w-[420px] text-sm text-texte-2">
                                    <span class="line-clamp-2 break-words">{{ $resume($entree) }}</span>
                                    @if ($entree->motif)<span class="block text-texte">Motif : {{ $entree->motif }}</span>@endif
                                </td>
                                <td class="text-sm tabular-nums text-texte-2">{{ $entree->ip ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($entrees->hasPages())
                <div class="border-t border-trait px-4 py-3">{{ $entrees->links() }}</div>
            @endif
        @endif
    </x-ui.panneau>
</div>
