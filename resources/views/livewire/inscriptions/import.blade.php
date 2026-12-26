<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Inscriptions">
        <x-slot:actions>
            @if ($annees->isNotEmpty() && ! $resultat)
                <label for="annee-import" class="sr-only">Année des inscriptions</label>
                <select id="annee-import" wire:model.live="anneeId" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant tabular-nums focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                    @foreach ($annees as $choixAnnee)
                        <option value="{{ $choixAnnee->id }}">Inscriptions {{ $choixAnnee->libelle }}</option>
                    @endforeach
                </select>
            @endif
        </x-slot:actions>
    </x-ui.en-tete>

    <x-inscriptions.onglets :annee="$annee?->id" />

    @if ($importes)
        <x-ui.alerte ton="succes">{{ $importes }} élève{{ $importes > 1 ? 's' : '' }} importé{{ $importes > 1 ? 's' : '' }} et inscrit{{ $importes > 1 ? 's' : '' }} en {{ $annee?->libelle }}. Les fiches sont dans Élèves ; les pièces du dossier se cochent depuis chaque fiche.</x-ui.alerte>
        {{-- 25/12/2026 : un import compte des centaines d'élèves ; le portail s'ouvre ensuite classe par classe (coupons à distribuer en classe). --}}
        @if ($classesAOuvrir !== [])
            <x-ui.alerte ton="info">Portail : ouvrez-le maintenant classe par classe, dans « Portail à ouvrir » ci-dessous.</x-ui.alerte>
        @endif
    @endif

    @if (! $resultat)
        <x-ui.panneau titre="Importer une liste d'élèves">
            <form wire:submit="analyser" class="flex flex-col gap-4 px-5 pt-1 pb-5">
                <ol class="flex list-decimal flex-col gap-1.5 pl-5 text-courant text-texte-2">
                    <li><a href="{{ route('inscriptions.import.modele') }}" class="font-semibold text-encre-700">Téléchargez le modèle Excel</a> et recopiez-y vos élèves, une ligne par élève.</li>
                    <li>Vérifiez que les classes de {{ $annee?->libelle }} existent (Classes) : la colonne « Classe » doit reprendre leur nom exact.</li>
                    <li>Déposez le fichier : un aperçu complet s'affiche, rien n'est enregistré avant votre confirmation.</li>
                </ol>
                @error('fichier')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <div class="flex flex-wrap items-center gap-3">
                    <label class="inline-flex h-10 cursor-pointer items-center rounded-champ border border-trait-fort bg-white px-4 text-courant font-semibold hover:bg-fond">
                        {{ $fichier ? $fichier->getClientOriginalName() : 'Choisir le fichier Excel' }}
                        <input type="file" wire:model="fichier" accept=".xlsx" class="sr-only">
                    </label>
                    <x-ui.bouton type="submit" chargement="analyser" :disabled="! $fichier">Afficher l'aperçu</x-ui.bouton>
                    <span wire:loading wire:target="fichier" class="text-sm text-texte-2">Envoi du fichier…</span>
                </div>
            </form>
        </x-ui.panneau>
    @else
        <div class="flex flex-wrap gap-4">
            @foreach ([['Lignes lues', $resultat['valides'] + $resultat['erreurs'], null], ['Prêtes à importer', $resultat['valides'], 'succes'], ['En erreur', $resultat['erreurs'], $resultat['erreurs'] > 0 ? 'attention' : null]] as [$libelle, $valeur, $ton])
                <div class="flex min-w-45 flex-1 flex-col gap-1 rounded-panneau border border-trait bg-white px-5 py-4">
                    <span class="text-sm text-texte-2">{{ $libelle }}</span>
                    <span class="text-chiffre leading-8 font-semibold tabular-nums {{ $ton === 'attention' ? 'text-attention' : ($ton === 'succes' ? 'text-succes' : '') }}">{{ number_format($valeur, 0, ',', ' ') }}</span>
                </div>
            @endforeach
        </div>

        @error('fichier')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror

        @if ($enErreur->isNotEmpty())
            <x-ui.panneau titre="Lignes en erreur : elles ne seront pas importées">
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th class="w-20">Ligne</th><th>Élève</th><th>À corriger dans le fichier</th></tr></thead>
                        <tbody>
                            @foreach ($enErreur as $ligne)
                                <tr wire:key="erreur-{{ $ligne['ligne'] }}">
                                    <td class="tabular-nums">{{ $ligne['ligne'] }}</td>
                                    <td>{{ $ligne['donnees']['identite']['nom'] }} {{ $ligne['donnees']['identite']['prenoms'] }}</td>
                                    <td class="text-sm text-erreur">{{ implode(' ', $ligne['erreurs']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-ui.panneau>
        @endif

        @if ($apercu->isNotEmpty())
            <x-ui.panneau :titre="'Aperçu'.($resultat['valides'] > 20 ? ' : 20 premières lignes sur '.$resultat['valides'] : '')">
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th class="w-20">Ligne</th><th>Élève</th><th>Né(e) le</th><th>Classe</th><th>Responsable</th></tr></thead>
                        <tbody>
                            @foreach ($apercu as $ligne)
                                <tr wire:key="apercu-{{ $ligne['ligne'] }}">
                                    <td class="tabular-nums">{{ $ligne['ligne'] }}</td>
                                    <td class="font-medium">{{ mb_strtoupper($ligne['donnees']['identite']['nom']) }} {{ $ligne['donnees']['identite']['prenoms'] }}</td>
                                    <td class="tabular-nums">{{ \Carbon\CarbonImmutable::parse($ligne['donnees']['identite']['date_naissance'])->format('d/m/Y') }}</td>
                                    <td>{{ $ligne['donnees']['classe'] }}</td>
                                    <td class="text-sm">{{ $ligne['donnees']['responsables'][0]['nom'] }} {{ $ligne['donnees']['responsables'][0]['prenoms'] }} · {{ \App\Domaine\Comptes\Support\Telephone::formater($ligne['donnees']['responsables'][0]['telephone']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-ui.panneau>
        @endif

        <div class="flex flex-wrap items-center justify-end gap-3">
            <span wire:loading wire:target="importer" class="text-sm text-texte-2">Import en cours, environ une minute pour 800 élèves : gardez la page ouverte.</span>
            <x-ui.bouton variante="secondaire" wire:click="annulerAnalyse" wire:loading.attr="disabled" wire:target="importer">Annuler : ne rien importer</x-ui.bouton>
            @if ($resultat['valides'] > 0)
                <x-ui.bouton wire:click="importer" chargement="importer">Importer {{ $resultat['valides'] }} élève{{ $resultat['valides'] > 1 ? 's' : '' }}</x-ui.bouton>
            @endif
        </div>
    @endif

    @if ($classesAOuvrir !== [] || $notesPortail !== [])
        <x-ui.panneau titre="Portail à ouvrir">
            <div class="flex flex-col gap-4 px-5 pb-5">
                <p class="text-courant text-texte-2">Élèves importés, ou inscrits avant que le portail ne s’ouvre de lui-même. Pour chaque classe, un clic télécharge la feuille des coupons à découper (un par élève, à lui remettre en classe) et envoie leur lien d’activation aux parents qui ont une adresse e-mail. Les parents sans adresse : depuis la fiche de l’élève, quand ils passent.</p>
                @foreach ($notesPortail as $note)
                    <x-ui.alerte ton="attention">Portail non ouvert · {{ $note }}</x-ui.alerte>
                @endforeach
                @if ($classesAOuvrir === [])
                    <p class="text-courant">Le portail est ouvert pour toutes les classes.</p>
                @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Classe</th><th>Élèves sans accès</th><th>Parents à prévenir par e-mail</th><th class="w-48"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach ($classesAOuvrir as $ligne)
                                <tr wire:key="portail-{{ $ligne['classe']->id }}">
                                    <td class="font-semibold">{{ $ligne['classe']->nom }}</td>
                                    <td class="tabular-nums">{{ $ligne['eleves'] }}</td>
                                    <td class="tabular-nums">{{ $ligne['parents'] }}</td>
                                    <td class="text-right">
                                        <x-ui.confirmation :titre="'Ouvrir le portail de '.$ligne['classe']->nom.' ?'" confirmer="Ouvrir et télécharger les coupons" action="ouvrirPortailClasse({{ $ligne['classe']->id }})">
                                            <x-slot:declencheur><x-ui.bouton variante="secondaire" class="h-8 px-2.5">Ouvrir le portail</x-ui.bouton></x-slot:declencheur>
                                            Chaque élève sans accès reçoit un code provisoire, imprimé sur la feuille de coupons téléchargée : il ne s’affiche qu’une fois, imprimez-la tout de suite. Les parents qui ont une adresse e-mail reçoivent leur lien d’activation.
                                        </x-ui.confirmation>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @endif
            </div>
        </x-ui.panneau>
    @endif

    @can('eleves.modifier')
        <x-ui.panneau titre="Photos par lot">
            <form wire:submit="importerPhotos" class="flex flex-col gap-4 px-5 pt-1 pb-5">
                <p class="text-courant text-texte-2">Déposez une archive .zip de photos nommées par matricule, par exemple « 26-00012.jpg ». Chaque photo est recadrée au format de la carte scolaire.</p>
                @error('archive')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                @if ($photos)
                    <x-ui.alerte :ton="$photos['inconnues'] ? 'attention' : 'succes'">
                        {{ $photos['importees'] }} photo{{ $photos['importees'] > 1 ? 's' : '' }} enregistrée{{ $photos['importees'] > 1 ? 's' : '' }}.
                        @if ($photos['inconnues']) Sans élève correspondant : {{ implode(', ', array_slice($photos['inconnues'], 0, 10)) }}{{ count($photos['inconnues']) > 10 ? '…' : '' }}@endif
                    </x-ui.alerte>
                @endif
                <div class="flex flex-wrap items-center gap-3">
                    <label class="inline-flex h-10 cursor-pointer items-center rounded-champ border border-trait-fort bg-white px-4 text-courant font-semibold hover:bg-fond">
                        {{ $archive ? $archive->getClientOriginalName() : 'Choisir l’archive .zip' }}
                        <input type="file" wire:model="archive" accept=".zip" class="sr-only">
                    </label>
                    <x-ui.bouton type="submit" variante="secondaire" chargement="importerPhotos" :disabled="! $archive">Importer les photos</x-ui.bouton>
                    <span wire:loading wire:target="archive" class="text-sm text-texte-2">Envoi de l'archive…</span>
                </div>
            </form>
        </x-ui.panneau>
    @endcan
</div>
