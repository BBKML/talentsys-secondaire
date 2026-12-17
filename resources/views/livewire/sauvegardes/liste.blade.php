@php
    use App\Domaine\Socle\Modeles\Sauvegarde;
    $taille = fn (?int $octets) => $octets === null ? '—' : ($octets >= 1048576 ? number_format($octets / 1048576, 1, ',', ' ').' Mo' : number_format($octets / 1024, 0, ',', ' ').' Ko');
@endphp
<div class="flex flex-col gap-6" @if ($actualiser) wire:poll.5s @endif>
    <x-ui.en-tete titre="Sauvegardes" :sous-titre="($frequence === '6h' ? 'Une sauvegarde automatique est faite toutes les 6 heures (4 h, 10 h, 16 h et 22 h).' : 'Une sauvegarde automatique est faite chaque soir à 22 h.').' Vous pouvez en lancer une à tout moment.'">
        <x-slot:actions>
            @can('sauvegardes.lancer')
                <x-ui.bouton icone="sauvegarde" wire:click="lancer" chargement="lancer" :disabled="$actualiser">Sauvegarder maintenant</x-ui.bouton>
            @endcan
        </x-slot:actions>
    </x-ui.en-tete>

    @foreach ($alertes as $alerte)
        <x-ui.alerte :ton="$alerte['niveau'] === 'rouge' ? 'erreur' : 'attention'" wire:key="alerte-{{ $alerte['cle'] }}">{{ $alerte['message'] }}</x-ui.alerte>
    @endforeach

    @unless ($mysqldumpTrouve)
        <x-ui.alerte ton="erreur">L'outil mysqldump est introuvable sur ce serveur : aucune sauvegarde ne peut réussir. Renseignez son chemin (TALENSYS_MYSQLDUMP) dans le fichier .env.</x-ui.alerte>
    @endunless

    <x-ui.panneau>
        @if ($sauvegardes->isEmpty())
            <x-ui.etat-vide titre="Aucune sauvegarde pour l'instant" texte="Lancez la première maintenant : elle contiendra la base de données et les fichiers déposés.">
                @can('sauvegardes.lancer')<x-ui.bouton icone="sauvegarde" wire:click="lancer">Sauvegarder maintenant</x-ui.bouton>@endcan
            </x-ui.etat-vide>
        @else
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Date</th><th>Archive</th><th class="nombre">Taille</th><th>Lancée par</th><th>État</th></tr></thead>
                    <tbody>
                        @foreach ($sauvegardes as $sauvegarde)
                            <tr wire:key="sauvegarde-{{ $sauvegarde->id }}">
                                <td class="tabular-nums">{{ $sauvegarde->demarree_le->format('d/m/Y H:i') }}</td>
                                <td class="text-sm">
                                    <span class="block">{{ $sauvegarde->fichier }}</span>
                                    @if ($sauvegarde->empreinte_sha256)<span class="block font-mono text-sm text-texte-2" title="Empreinte SHA-256">{{ substr($sauvegarde->empreinte_sha256, 0, 16) }}…</span>@endif
                                    @if ($sauvegarde->erreur)<span class="block text-sm text-erreur">{{ $sauvegarde->erreur }}</span>@endif
                                </td>
                                <td class="nombre">{{ $taille($sauvegarde->taille_octets) }}</td>
                                <td class="text-sm">{{ $sauvegarde->auteur?->nomComplet() ?? 'Automatique' }}</td>
                                <td>
                                    @switch($sauvegarde->statut)
                                        @case(Sauvegarde::REUSSIE)<x-ui.etiquette ton="succes">Réussie</x-ui.etiquette>@if ($sauvegarde->copie_externe) <x-ui.etiquette ton="info">Copiée</x-ui.etiquette>@endif @break
                                        @case(Sauvegarde::EN_COURS)<x-ui.etiquette ton="info">En cours</x-ui.etiquette>@break
                                        @case(Sauvegarde::ECHOUEE)<x-ui.etiquette ton="erreur">Échouée</x-ui.etiquette>@break
                                        @default<x-ui.etiquette>Archive supprimée</x-ui.etiquette>
                                    @endswitch
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.panneau>

    @can('sauvegardes.parametrer')
        <div class="w-72">
            <x-ui.selecteur libelle="Sauvegarde automatique" nom="frequence" wire:model.live="frequence"
                aide="Toutes les 6 heures : au plus 6 heures de saisies perdues en cas de panne, au lieu d'une journée.">
                <option value="quotidienne">Chaque soir à 22 h</option>
                <option value="6h">Toutes les 6 heures</option>
            </x-ui.selecteur>
        </div>
    @endcan

    <dl class="grid grid-cols-[minmax(0,220px)_minmax(0,1fr)] gap-x-6 gap-y-2 text-sm max-md:grid-cols-1">
        <dt class="text-texte-2">Dossier des archives</dt><dd class="font-mono text-sm break-all">{{ $dossier }}</dd>
        <dt class="text-texte-2">Copie externe</dt><dd>{{ $copieExterne ?: 'Non configurée (TALENSYS_SAUVEGARDE_COPIE)' }}</dd>
        <dt class="text-texte-2">Chiffrement</dt><dd>{{ $chiffrement ? 'Archives chiffrées (AES-256)' : 'Non chiffrées' }}</dd>
        <dt class="text-texte-2">Clé de chiffrement</dt><dd>Absente des archives : gardez au coffre une copie de la ligne <code class="font-mono">APP_KEY</code> du fichier .env, avec le mot de passe des sauvegardes. Sans elle, la santé des élèves, l'infirmerie et la double authentification restaurées seraient illisibles. Empreinte de la clé actuelle : <span class="font-mono">{{ $empreinteCle }}…</span></dd>
        <dt class="text-texte-2">Conservation</dt><dd>{{ $retention['quotidiennes'] }} quotidiennes, {{ $retention['hebdomadaires'] }} hebdomadaires, {{ $retention['mensuelles'] }} mensuelles</dd>
        <dt class="text-texte-2">Restauration</dt><dd>Par la commande <code class="font-mono">php artisan talensys:restaurer</code>, décrite dans le guide d'exploitation.</dd>
    </dl>
</div>
