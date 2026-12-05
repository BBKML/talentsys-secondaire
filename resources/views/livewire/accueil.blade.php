@php
    $octets = fn (?int $n) => $n === null ? 'inconnu' : number_format($n / 1024 ** 3, 1, ',', ' ').' Go';
@endphp
<div class="flex flex-col gap-8">
    <x-ui.en-tete :surtitre="ucfirst(now()->translatedFormat('l j F Y'))" :titre="'Bonjour, '.$utilisateur->prenoms" />

    @canany(['inscriptions.creer', 'eleves.voir'])
        <div class="flex flex-wrap items-center gap-4 rounded-[10px] border border-trait bg-white px-5 py-4">
            @can('inscriptions.creer')
                <x-ui.bouton icone="plus" :href="route('inscriptions.nouvelle')" wire:navigate>Inscrire un élève</x-ui.bouton>
            @endcan
            <span class="text-[15px] text-texte-2">Pour retrouver un élève, tapez son nom, son matricule ou le téléphone d'un parent dans la recherche, en haut (<kbd class="rounded border border-trait px-1.5 text-sm">Ctrl K</kbd>).</span>
        </div>
    @endcanany

    @can('validations.voir')
        <div class="flex flex-wrap items-center justify-between gap-4 rounded-[10px] border {{ $aValider ? 'border-attention bg-attention-fond' : 'border-trait bg-white' }} px-5 py-4">
            <span class="text-[15px] {{ $aValider ? 'font-semibold' : 'text-texte-2' }}">
                {{ $aValider ? $aValider.' demande'.($aValider > 1 ? 's' : '').' à valider (remises…)' : 'Aucune demande à valider.' }}
            </span>
            <x-ui.bouton :variante="$aValider ? 'principal' : 'secondaire'" :href="route('validations')" wire:navigate>Ouvrir « À valider »</x-ui.bouton>
        </div>
    @endcan

    @if ($paie && ($paie['echeances'] || $paie['aValider']))
        <div class="flex flex-wrap items-center justify-between gap-4 rounded-[10px] border border-attention bg-attention-fond px-5 py-4">
            <span class="text-[15px] font-semibold">
                {{ collect([
                    $paie['echeances'] ? $paie['echeances'].' contrat'.($paie['echeances'] > 1 ? 's' : '').' du personnel se termine'.($paie['echeances'] > 1 ? 'nt' : '').' dans 30 jours ou moins' : null,
                    $paie['aValider'] ? $paie['aValider'].' fiche'.($paie['aValider'] > 1 ? 's' : '').' de paie à valider' : null,
                ])->filter()->implode(' · ') }}
            </span>
            <x-ui.bouton variante="secondaire" :href="route('personnel-paie', ['onglet' => $paie['echeances'] ? 'echeances' : 'vacations'])" wire:navigate>Ouvrir « Personnel et paie »</x-ui.bouton>
        </div>
    @endif

    @if ($finances)
        <x-ui.panneau titre="Finances">
            <div class="grid grid-cols-4 gap-4 px-5 pt-1 pb-5 max-lg:grid-cols-2">
                @foreach ([['Encaissé aujourd’hui', \App\Domaine\Socle\Support\Montant::formater($finances['jour'])], ['Encaissé ce mois', \App\Domaine\Socle\Support\Montant::formater($finances['mois'])], ['Recouvrement de l’année', $finances['taux'] !== null ? $finances['taux'].' %' : '—'], ['Dépenses payées ce mois', \App\Domaine\Socle\Support\Montant::formater($finances['depenses'])]] as [$libelle, $valeur])
                    <div class="flex flex-col gap-1">
                        <span class="text-sm text-texte-2">{{ $libelle }}</span>
                        <span class="text-[22px] leading-7 font-semibold tabular-nums">{{ $valeur }}</span>
                    </div>
                @endforeach
            </div>
        </x-ui.panneau>
    @endif

    @if ($etat)
        <x-ui.panneau titre="État du système">
            <dl class="grid grid-cols-[minmax(0,220px)_minmax(0,1fr)] gap-x-6 px-5 pt-2 pb-5 text-[15px] max-md:grid-cols-1">
                <dt class="border-t border-[#eef0f3] py-3 text-texte-2">Année scolaire</dt>
                <dd class="border-t border-[#eef0f3] py-3 max-md:border-t-0 max-md:pt-0">
                    @if ($etat['annee_active'])
                        <span class="tabular-nums">{{ $etat['annee_active']->libelle }}</span>
                    @else
                        <span class="text-attention">Aucune année active.</span>
                        @can('annees.creer')<a href="{{ route('parametres.annees') }}" class="ml-2 font-semibold text-encre-700 no-underline" wire:navigate>Préparer l'année</a>@endcan
                    @endif
                </dd>

                <dt class="border-t border-[#eef0f3] py-3 text-texte-2">Dernière sauvegarde</dt>
                <dd class="border-t border-[#eef0f3] py-3 max-md:border-t-0 max-md:pt-0">
                    @if ($etat['derniere_sauvegarde'])
                        <span class="tabular-nums">{{ $etat['derniere_sauvegarde']->demarree_le->translatedFormat('j F Y à H:i') }}</span>
                    @else
                        Aucune sauvegarde réussie.
                    @endif
                    @if ($etat['sauvegarde_en_retard'])
                        <x-ui.etiquette ton="attention" class="ml-2">À faire</x-ui.etiquette>
                    @endif
                    @unless ($etat['mysqldump_trouve'])
                        <p class="mt-1 text-sm text-erreur">L'outil mysqldump est introuvable : renseignez TALENSYS_MYSQLDUMP dans le fichier .env.</p>
                    @endunless
                </dd>

                <dt class="border-t border-[#eef0f3] py-3 text-texte-2">Licence</dt>
                <dd class="border-t border-[#eef0f3] py-3 max-md:border-t-0 max-md:pt-0">
                    @if ($etat['licence']->titulaire)<span class="font-semibold">{{ $etat['licence']->titulaire }}</span> · @endif
                    {{ $etat['licence']->message() }}
                </dd>

                <dt class="border-t border-[#eef0f3] py-3 text-texte-2">Tâches de fond</dt>
                <dd class="border-t border-[#eef0f3] py-3 tabular-nums max-md:border-t-0 max-md:pt-0">
                    {{ $etat['taches_en_attente'] }} en attente
                    @if ($etat['taches_en_echec'] > 0)
                        · <span class="text-erreur">{{ $etat['taches_en_echec'] }} en échec</span>
                    @endif
                </dd>

                <dt class="border-t border-[#eef0f3] py-3 text-texte-2">Espace disque libre</dt>
                <dd class="border-t border-[#eef0f3] py-3 tabular-nums max-md:border-t-0 max-md:pt-0">{{ $octets($etat['disque_libre_octets']) }} sur {{ $octets($etat['disque_total_octets']) }}</dd>

                <dt class="border-t border-[#eef0f3] py-3 text-texte-2">Heure du serveur</dt>
                <dd class="border-t border-[#eef0f3] py-3 tabular-nums max-md:border-t-0 max-md:pt-0">{{ $etat['heure_serveur']->format('H:i') }} ({{ config('app.timezone') }})</dd>

                <dt class="border-t border-[#eef0f3] py-3 text-texte-2">Version</dt>
                <dd class="border-t border-[#eef0f3] py-3 max-md:border-t-0 max-md:pt-0">
                    <span class="tabular-nums">TalentSys Secondaire {{ $etat['version'] }}</span>
                    @if ($etat['migrations_en_attente'] > 0 || $etat['droits_manquants'] > 0)
                        <x-ui.etiquette ton="attention" class="ml-2">Mise à jour à terminer</x-ui.etiquette>
                        <p class="mt-1 text-sm text-attention">
                            @if ($etat['migrations_en_attente'] > 0){{ $etat['migrations_en_attente'] }} évolution{{ $etat['migrations_en_attente'] > 1 ? 's' : '' }} de la base en attente. @endif
                            @if ($etat['droits_manquants'] > 0)Droits des rôles à synchroniser : des menus peuvent manquer. @endif
                            Sur le serveur, lancez : <span class="font-mono">php artisan talensys:mettre-a-jour</span>
                        </p>
                    @endif
                </dd>
            </dl>
        </x-ui.panneau>
    @endif
</div>
