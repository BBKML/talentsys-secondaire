@php
    $montant = fn (?int $m) => $m === null ? '—' : \App\Domaine\Socle\Support\Montant::formater($m);
    $onglets = ['etat' => 'État du stock', 'mouvements' => 'Mouvements', 'tenues' => 'Tenues à remettre', 'inventaires' => 'Inventaires', 'articles' => 'Articles'];
    $peutGerer = auth()->user()->can('stock.gerer');
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Stock" sous-titre="Tenues, cantine, matériel d’EPS et fournitures : chaque entrée et chaque sortie est enregistrée, le stock ne devient jamais négatif.">
        <x-slot:actions>
            @can('stock.exporter')
                @if ($magasin)
                    <x-ui.bouton variante="secondaire" :href="route('stock.export', ['magasin' => $magasin->id])">Exporter (Excel)</x-ui.bouton>
                @endif
            @endcan
            @if ($peutGerer && $magasin && in_array($onglet, ['etat', 'mouvements'], true))
                <x-ui.bouton variante="secondaire" wire:click="ouvrirMouvement('sortie')">Sortie</x-ui.bouton>
                <x-ui.bouton icone="plus" wire:click="ouvrirMouvement('entree')">Entrée en stock</x-ui.bouton>
            @endif
        </x-slot:actions>
    </x-ui.en-tete>

    @if ($magasins->isEmpty())
        <x-ui.alerte ton="attention">
            Aucun magasin n’est encore créé. Créez le magasin où sont rangés les articles (par exemple « Magasin principal » ou « Cantine »).
            @if ($peutGerer)
                <div class="mt-3"><x-ui.bouton wire:click="ouvrirMagasin">Créer un magasin</x-ui.bouton></div>
            @endif
        </x-ui.alerte>
    @else
        <div class="flex flex-wrap items-end gap-3">
            <div class="w-64">
                <x-ui.selecteur libelle="Magasin" nom="magasinId" wire:model.live="magasinId">
                    @foreach ($magasins as $unMagasin)
                        <option value="{{ $unMagasin->id }}">{{ $unMagasin->nom }}</option>
                    @endforeach
                </x-ui.selecteur>
            </div>
            @if ($peutGerer)
                <x-ui.bouton variante="discret" wire:click="ouvrirMagasin">Nouveau magasin</x-ui.bouton>
            @endif
        </div>
    @endif

    <nav aria-label="Sections du stock" class="-mx-4 flex gap-1 overflow-x-auto border-b border-trait px-4 [scrollbar-width:none] md:mx-0 md:flex-wrap md:px-0">
        @foreach ($onglets as $cle => $libelle)
            <button type="button" wire:click="$set('onglet', '{{ $cle }}')" @if ($onglet === $cle) aria-current="page" @endif
                class="-mb-px shrink-0 border-b-2 px-3 py-2.5 whitespace-nowrap text-courant {{ $onglet === $cle ? 'border-encre-600 font-semibold text-encre-700' : 'border-transparent font-medium text-texte-2 hover:text-texte' }}">{{ $libelle }}</button>
        @endforeach
    </nav>

    @if ($onglet === 'etat')
        <x-ui.panneau class="overflow-hidden">
            @if ($etat->isEmpty())
                <x-ui.etat-vide titre="Aucun article" texte="Ajoutez les articles dans l’onglet « Articles », puis enregistrez les entrées en stock." />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Article</th><th>Catégorie</th><th class="text-right">Quantité</th><th>Seuil d’alerte</th></tr></thead>
                        <tbody>
                            @foreach ($etat as $ligne)
                                <tr wire:key="etat-{{ $ligne['article']->id }}">
                                    <td class="font-semibold">{{ $ligne['article']->designation() }}</td>
                                    <td class="text-sm">{{ $ligne['article']->categorie->libelle() }}</td>
                                    <td class="text-right tabular-nums">{{ \App\Domaine\Socle\Support\Redaction::quantite($ligne['quantite'], $ligne['article']->unite) }}</td>
                                    <td>
                                        @if ($ligne['alerte'])
                                            <x-ui.etiquette ton="attention">À réapprovisionner (seuil {{ $ligne['article']->seuil_alerte }})</x-ui.etiquette>
                                        @elseif ($ligne['article']->seuil_alerte !== null)
                                            <span class="text-sm text-texte-2">{{ $ligne['article']->seuil_alerte }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>
    @elseif ($onglet === 'mouvements')
        <x-ui.panneau class="overflow-hidden">
            @if ($mouvements->isEmpty())
                <x-ui.etat-vide titre="Aucun mouvement" texte="Les entrées (achats, dons, retours) et les sorties (remises, consommation, pertes) de ce magasin apparaîtront ici." />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Date</th><th>Article</th><th>Type</th><th class="text-right">Quantité</th><th>Détail</th><th>Saisi par</th><th class="text-right"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach ($mouvements as $ligne)
                                @php
                                    $corrige = $ligne->correction !== null;
                                    $corrigeable = ! $corrige && $ligne->annule_mouvement_id === null && ! in_array($ligne->type->value, ['annulation', 'pret', 'retour_pret', 'ajustement'], true);
                                @endphp
                                <tr wire:key="mouvement-{{ $ligne->id }}" @class(['text-texte-2 line-through' => $corrige])>
                                    <td class="whitespace-nowrap tabular-nums">{{ $ligne->date_mouvement->format('d/m/Y H:i') }}</td>
                                    <td>{{ $ligne->article->designation() }}</td>
                                    <td class="text-sm">{{ $ligne->type->libelle() }}</td>
                                    <td class="text-right tabular-nums">{{ $ligne->quantite > 0 ? '+' : '' }}{{ $ligne->quantite }}</td>
                                    <td class="text-sm">
                                        {{ collect([$ligne->inscription?->eleve->nomComplet(), $ligne->fournisseur, $ligne->prix_unitaire !== null ? $montant($ligne->prix_unitaire).' l’unité' : null, $ligne->motif])->filter()->implode(' · ') }}
                                        @if ($ligne->piece_chemin)
                                            <a class="font-semibold text-encre-700" href="{{ route('stock.piece', $ligne->id) }}">Pièce</a>
                                        @endif
                                    </td>
                                    <td class="text-sm">{{ $ligne->auteur->nomComplet() }}</td>
                                    <td class="text-right">
                                        @if ($peutGerer && $corrigeable)
                                            <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ouvrirCorrection({{ $ligne->id }})">Corriger</x-ui.bouton>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>
    @elseif ($onglet === 'tenues')
        <x-ui.panneau class="overflow-hidden">
            @if ($tenues->isEmpty())
                <x-ui.etat-vide titre="Aucune tenue à remettre" texte="Les élèves dont la tenue est entièrement payée à la caisse apparaissent ici jusqu’à sa remise. Reliez chaque article de tenue à son type de frais dans l’onglet « Articles »." />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Élève</th><th>Classe</th><th>Tenue payée</th><th class="text-right"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach ($tenues as $ligne)
                                <tr wire:key="tenue-{{ $ligne->id }}">
                                    <td class="font-semibold">{{ $ligne->inscription->eleve->nomComplet() }}</td>
                                    <td>{{ $ligne->inscription->classe->nom }}</td>
                                    <td>{{ $ligne->typeFrais->libelle }}</td>
                                    <td class="text-right">
                                        @if ($peutGerer && $magasin)
                                            <x-ui.bouton variante="secondaire" class="h-8 px-2.5" wire:click="ouvrirRemise({{ $ligne->id }})">Remettre</x-ui.bouton>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>
    @elseif ($onglet === 'inventaires')
        <x-ui.panneau titre="Inventaires">
            <x-slot:actions>
                @if ($peutGerer && $magasin)
                    <x-ui.bouton variante="secondaire" wire:click="ouvrirInventaire">Commencer l’inventaire de « {{ $magasin->nom }} »</x-ui.bouton>
                @endif
            </x-slot:actions>
            @if ($inventaires->isEmpty())
                <x-ui.etat-vide titre="Aucun inventaire" texte="Un inventaire compare le stock compté au stock calculé ; les écarts sont ajustés après validation du directeur." />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Date</th><th>Magasin</th><th>Statut</th><th>Saisi par</th><th class="text-right"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach ($inventaires as $ligne)
                                <tr wire:key="inventaire-{{ $ligne->id }}">
                                    <td class="tabular-nums">{{ $ligne->date_inventaire->format('d/m/Y') }}</td>
                                    <td>{{ $ligne->magasin->nom }}</td>
                                    <td><x-ui.etiquette :ton="match ($ligne->statut) { 'valide' => 'succes', 'refuse' => 'erreur', 'soumis' => 'attention', default => 'info' }">{{ $ligne->libelleStatut() }}</x-ui.etiquette></td>
                                    <td class="text-sm">{{ $ligne->auteur->nomComplet() }}</td>
                                    <td class="text-right"><a class="text-sm font-semibold text-encre-700" href="{{ route('stock.inventaire', $ligne->id) }}" wire:navigate>Ouvrir</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>
    @else
        <x-ui.panneau titre="Articles">
            <x-slot:actions>
                @if ($peutGerer)
                    <x-ui.bouton variante="secondaire" icone="plus" wire:click="ouvrirArticle">Ajouter un article</x-ui.bouton>
                @endif
            </x-slot:actions>
            @if ($articles->isEmpty())
                <x-ui.etat-vide titre="Aucun article" texte="Ajoutez un article par taille ou par variante : « Tenue garçon » en taille 10 ans, 12 ans…" />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Article</th><th>Catégorie</th><th>Unité</th><th>Tenue payée à la caisse</th><th>Seuil</th><th class="text-right"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach ($articles as $ligne)
                                <tr wire:key="article-{{ $ligne->id }}">
                                    <td class="font-semibold">{{ $ligne->designation() }}@if ($ligne->pretable) <x-ui.etiquette>Prêtable</x-ui.etiquette>@endif</td>
                                    <td class="text-sm">{{ $ligne->categorie->libelle() }}</td>
                                    <td class="text-sm">{{ $ligne->unite }}</td>
                                    <td class="text-sm">{{ $ligne->typeFrais?->libelle ?? '—' }}</td>
                                    <td class="text-sm tabular-nums">{{ $ligne->seuil_alerte ?? '—' }}</td>
                                    <td class="text-right">
                                        @if ($peutGerer)
                                            <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ouvrirArticle({{ $ligne->id }})">Modifier</x-ui.bouton>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>
    @endif

    @if ($panneau === 'magasin')
        <x-ui.panneau-lateral titre="Nouveau magasin">
            <form id="form-magasin" wire:submit="creerMagasin" class="flex flex-col gap-5">
                @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.champ libelle="Nom du magasin" nom="nomMagasin" wire:model="nomMagasin" />
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-magasin" chargement="creerMagasin">Créer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($panneau === 'article')
        <x-ui.panneau-lateral :titre="$articleEdite ? 'Modifier l’article' : 'Ajouter un article'">
            <form id="form-article" wire:submit="enregistrerArticle" class="flex flex-col gap-5">
                @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.selecteur libelle="Catégorie" nom="article.categorie" wire:model="article.categorie">
                    <option value="">Choisissez…</option>
                    @foreach ($categories as $categorie)
                        <option value="{{ $categorie->value }}">{{ $categorie->libelle() }}</option>
                    @endforeach
                </x-ui.selecteur>
                <x-ui.champ libelle="Libellé" nom="article.libelle" wire:model="article.libelle" />
                <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                    <x-ui.champ libelle="Taille ou variante" nom="article.variante" wire:model="article.variante" facultatif />
                    <x-ui.champ libelle="Unité" nom="article.unite" wire:model="article.unite" />
                </div>
                <x-ui.selecteur libelle="Tenue payée à la caisse" nom="article.type_frais_id" wire:model="article.type_frais_id" facultatif>
                    <option value="">Aucune</option>
                    @foreach ($typesTenue as $type)
                        <option value="{{ $type->id }}">{{ $type->libelle }}</option>
                    @endforeach
                </x-ui.selecteur>
                <x-ui.champ libelle="Seuil d’alerte" nom="article.seuil_alerte" wire:model="article.seuil_alerte" inputmode="numeric" facultatif aide="Une alerte s’affiche quand la quantité descend à ce niveau." />
                <label class="flex items-center gap-2 text-courant"><input type="checkbox" wire:model="article.vendable" class="size-[18px] accent-encre-600"> Vendu aux élèves</label>
                <label class="flex items-center gap-2 text-courant"><input type="checkbox" wire:model="article.pretable" class="size-[18px] accent-encre-600"> Prêté (matériel d’EPS, manuels…)</label>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-article" chargement="enregistrerArticle">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if (in_array($panneau, ['entree', 'sortie'], true) && $magasin)
        <x-ui.panneau-lateral :titre="($panneau === 'entree' ? 'Entrée en stock' : 'Sortie de stock').' · '.$magasin->nom">
            <form id="form-mouvement" wire:submit="{{ $panneau === 'entree' ? 'enregistrerEntree' : 'enregistrerSortie' }}" class="flex flex-col gap-5">
                @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.selecteur libelle="Type" nom="mouvement.type" wire:model.live="mouvement.type">
                    @foreach ($panneau === 'entree' ? $typesEntree : $typesSortie as $type)
                        <option value="{{ $type->value }}">{{ $type->libelle() }}</option>
                    @endforeach
                </x-ui.selecteur>
                <x-ui.selecteur libelle="Article" nom="mouvement.article_id" wire:model="mouvement.article_id">
                    <option value="">Choisissez…</option>
                    @foreach ($articles->where('actif', true) as $unArticle)
                        <option value="{{ $unArticle->id }}">{{ $unArticle->designation() }}</option>
                    @endforeach
                </x-ui.selecteur>
                <x-ui.champ libelle="Quantité" nom="mouvement.quantite" wire:model="mouvement.quantite" inputmode="numeric" />
                @if ($panneau === 'entree' && ($mouvement['type'] ?? '') === 'achat')
                    <x-ui.champ libelle="Fournisseur" nom="mouvement.fournisseur" wire:model="mouvement.fournisseur" />
                    <x-ui.champ libelle="Prix unitaire (F CFA)" nom="mouvement.prix_unitaire" wire:model="mouvement.prix_unitaire" inputmode="numeric" />
                    <div>
                        <label for="piece-stock" class="mb-1.5 block text-sm font-medium text-texte">Facture ou bon de livraison (facultatif)</label>
                        <input id="piece-stock" type="file" accept=".jpg,.jpeg,.png,.pdf" wire:model="piece" class="block w-full text-sm text-texte-2 file:mr-3 file:rounded-champ file:border file:border-trait file:bg-fond file:px-3 file:py-2 file:text-sm file:font-semibold file:text-texte">
                        @error('piece')<p class="mt-1 text-sm text-erreur">{{ $message }}</p>@enderror
                    </div>
                @endif
                <x-ui.champ libelle="Motif" nom="mouvement.motif" wire:model="mouvement.motif" :facultatif="($mouvement['type'] ?? '') !== 'perte'" />
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-mouvement" :chargement="$panneau === 'entree' ? 'enregistrerEntree' : 'enregistrerSortie'">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($panneau === 'correction' && $cibleMouvement)
        <x-ui.panneau-lateral titre="Corriger un mouvement">
            <form id="form-correction" wire:submit="corriger" class="flex flex-col gap-5">
                @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <p class="text-courant">{{ $cibleMouvement->type->libelle() }} · {{ $cibleMouvement->article->designation() }} · {{ $cibleMouvement->quantite > 0 ? '+' : '' }}{{ $cibleMouvement->quantite }}</p>
                <div class="flex flex-col gap-1.5">
                    <label for="motif-stock" class="text-sm font-semibold">Motif de la correction</label>
                    <textarea id="motif-stock" wire:model="motif" rows="3" class="rounded-champ border border-trait-fort px-3 py-2 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                </div>
                <p class="text-sm text-texte-2">Un mouvement inverse est enregistré ; les deux restent visibles. Saisissez ensuite le mouvement juste.</p>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Revenir</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-correction" chargement="corriger">Corriger</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($panneau === 'remise' && $obligationRemise && $magasin)
        <x-ui.panneau-lateral :titre="'Remise de tenue à '.$obligationRemise->inscription->eleve->nomComplet()">
            <form id="form-remise" wire:submit="remettre" class="flex flex-col gap-5">
                @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <p class="text-courant">{{ $obligationRemise->typeFrais->libelle }} : payée. Sortie depuis « {{ $magasin->nom }} ».</p>
                <x-ui.selecteur libelle="Tenue et taille" nom="articleRemis" wire:model="articleRemis">
                    <option value="">Choisissez…</option>
                    @foreach ($articlesRemise as $unArticle)
                        <option value="{{ $unArticle->id }}">{{ $unArticle->designation() }}</option>
                    @endforeach
                </x-ui.selecteur>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-remise" chargement="remettre">Remettre la tenue</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
