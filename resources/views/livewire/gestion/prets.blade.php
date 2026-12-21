@php
    $onglets = ['en-cours' => 'Non rendus', 'historique' => 'Historique'];
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Prêts de matériel" sous-titre="Ballons, poids, matériel d’EPS… : chaque prêt sort du stock et y revient au retour. Les retards s’affichent en tête.">
        <x-slot:actions>
            @if ($peutPreter)
                <x-ui.bouton icone="plus" wire:click="ouvrirPret">Nouveau prêt</x-ui.bouton>
            @endif
        </x-slot:actions>
    </x-ui.en-tete>

    <nav aria-label="Sections des prêts" class="-mx-4 flex gap-1 overflow-x-auto border-b border-trait px-4 [scrollbar-width:none] md:mx-0 md:flex-wrap md:px-0">
        @foreach ($onglets as $cle => $libelle)
            <button type="button" wire:click="$set('onglet', '{{ $cle }}')" @if ($onglet === $cle) aria-current="page" @endif
                class="-mb-px shrink-0 border-b-2 px-3 py-2.5 whitespace-nowrap text-courant {{ $onglet === $cle ? 'border-encre-600 font-semibold text-encre-700' : 'border-transparent font-medium text-texte-2 hover:text-texte' }}">{{ $libelle }}</button>
        @endforeach
    </nav>

    @if ($onglet === 'historique')
        <div class="grid grid-cols-3 gap-4 max-sm:grid-cols-1">
            <x-ui.selecteur libelle="Article" nom="filtres.article_id" wire:model.live="filtres.article_id">
                <option value="">Tous</option>
                @foreach ($articles as $article)
                    <option value="{{ $article->id }}">{{ $article->designation() }}</option>
                @endforeach
            </x-ui.selecteur>
            <x-ui.selecteur libelle="Enseignant" nom="filtres.personnel_id" wire:model.live="filtres.personnel_id">
                <option value="">Tous</option>
                @foreach ($enseignants as $enseignant)
                    <option value="{{ $enseignant->id }}">{{ $enseignant->nomComplet() }}</option>
                @endforeach
            </x-ui.selecteur>
            @if ($filtres['inscription_id'] !== '')
                <div class="flex items-end"><x-ui.bouton variante="discret" wire:click="$set('filtres.inscription_id', '')">Retirer le filtre sur l’élève</x-ui.bouton></div>
            @endif
        </div>
    @endif

    <x-ui.panneau class="overflow-hidden">
        @if ($prets->isEmpty())
            <x-ui.etat-vide :titre="$onglet === 'en-cours' ? 'Aucun prêt en cours' : 'Aucun prêt'" texte="Les prêts de matériel apparaissent ici, avec l’emprunteur, l’enseignant responsable et le retour prévu." />
        @else
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Emprunteur</th><th>Responsable</th><th>Matériel</th><th>Sorti le</th><th>Retour prévu</th><th>Statut</th><th class="text-right"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach ($prets as $ligne)
                            <tr wire:key="pret-{{ $ligne->id }}">
                                <td class="font-semibold">
                                    @if ($ligne->inscription_id)
                                        <button type="button" class="font-semibold text-encre-700" wire:click="$set('filtres.inscription_id', '{{ $ligne->inscription_id }}'); $set('onglet', 'historique')">{{ $ligne->emprunteur() }}</button>
                                    @else
                                        {{ $ligne->emprunteur() }}
                                    @endif
                                </td>
                                <td class="text-sm">{{ $ligne->responsable->nomComplet() }}</td>
                                <td class="text-sm">
                                    @foreach ($ligne->lignes as $lp)
                                        <span class="block">{{ $lp->quantite }} × {{ $lp->article->designation() }}@if ($lp->rendu_abime || $lp->perdu) <span class="text-texte-2">({{ collect([$lp->rendu_abime ? $lp->rendu_abime.' abîmé(s)' : null, $lp->perdu ? $lp->perdu.' perdu(s)' : null])->filter()->implode(', ') }})</span>@endif</span>
                                    @endforeach
                                </td>
                                <td class="whitespace-nowrap text-sm tabular-nums">{{ $ligne->sorti_le->format('d/m/Y H:i') }}</td>
                                <td class="whitespace-nowrap text-sm tabular-nums">{{ $ligne->retour_prevu_le->format('d/m/Y H:i') }}</td>
                                <td>
                                    @if ($ligne->statut === 'cloture')
                                        <x-ui.etiquette ton="succes">Clôturé le {{ $ligne->cloture_le->format('d/m/Y') }}</x-ui.etiquette>
                                    @elseif ($ligne->enRetard())
                                        <x-ui.etiquette ton="erreur">En retard</x-ui.etiquette>
                                    @else
                                        <x-ui.etiquette ton="info">En cours</x-ui.etiquette>
                                    @endif
                                </td>
                                <td class="text-right">
                                    @if ($ligne->statut === 'en_cours' && $peutPreter)
                                        <x-ui.bouton variante="secondaire" class="h-8 px-2.5" wire:click="ouvrirRetour({{ $ligne->id }})">Retour</x-ui.bouton>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.panneau>

    @if ($panneau === 'pret')
        <x-ui.panneau-lateral titre="Nouveau prêt">
            <form id="form-pret" wire:submit="preter" class="flex flex-col gap-5">
                @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.selecteur libelle="Magasin" nom="pret.magasin_id" wire:model.live="pret.magasin_id">
                    @foreach ($magasins as $magasin)
                        <option value="{{ $magasin->id }}">{{ $magasin->nom }}</option>
                    @endforeach
                </x-ui.selecteur>
                <fieldset class="flex flex-col gap-2">
                    <legend class="mb-1 text-sm font-semibold">Emprunteur</legend>
                    <label class="flex items-center gap-2 text-courant"><input type="radio" wire:model.live="pret.emprunteur_type" value="personnel" class="size-[18px] accent-encre-600"> Un enseignant</label>
                    <label class="flex items-center gap-2 text-courant"><input type="radio" wire:model.live="pret.emprunteur_type" value="eleve" class="size-[18px] accent-encre-600"> Un élève</label>
                </fieldset>
                @if (($pret['emprunteur_type'] ?? '') === 'eleve')
                    @if ($eleveChoisi)
                        <p class="text-courant">Élève : <span class="font-semibold">{{ $eleveChoisi->eleve->nomComplet() }}</span> ({{ $eleveChoisi->classe->nom }})
                            <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="$set('pret.inscription_id', '')">Changer</x-ui.bouton></p>
                    @else
                        <x-ui.champ libelle="Rechercher l’élève" nom="rechercheEleve" wire:model.live.debounce.300ms="rechercheEleve" aide="Nom, prénom ou matricule." />
                        @foreach ($eleves as $eleve)
                            <button type="button" wire:key="eleve-{{ $eleve->id }}" wire:click="choisirEleve({{ $eleve->id }})" class="rounded-champ border border-trait px-3 py-2 text-left text-courant hover:bg-discret">{{ $eleve->eleve->nomComplet() }} · {{ $eleve->classe->nom }}</button>
                        @endforeach
                    @endif
                @else
                    <x-ui.selecteur libelle="Enseignant qui emprunte" nom="pret.personnel_id" wire:model="pret.personnel_id">
                        <option value="">Choisissez…</option>
                        @foreach ($enseignants as $enseignant)
                            <option value="{{ $enseignant->id }}">{{ $enseignant->nomComplet() }}</option>
                        @endforeach
                    </x-ui.selecteur>
                @endif
                <x-ui.selecteur libelle="Enseignant responsable" nom="pret.enseignant_responsable_id" wire:model="pret.enseignant_responsable_id"
                    :facultatif="($pret['emprunteur_type'] ?? '') !== 'eleve'" :aide="($pret['emprunteur_type'] ?? '') !== 'eleve' ? 'Par défaut, l’enseignant qui emprunte.' : 'Obligatoire pour un prêt à un élève.'">
                    <option value="">Choisissez…</option>
                    @foreach ($enseignants as $enseignant)
                        <option value="{{ $enseignant->id }}">{{ $enseignant->nomComplet() }}</option>
                    @endforeach
                </x-ui.selecteur>
                <x-ui.champ libelle="Retour prévu" nom="pret.retour_prevu_le" type="datetime-local" wire:model="pret.retour_prevu_le" />
                <fieldset class="flex flex-col gap-3">
                    <legend class="mb-1 text-sm font-semibold">Matériel prêté</legend>
                    @forelse ($articles as $article)
                        <div wire:key="quantite-{{ $article->id }}" class="flex items-center justify-between gap-3">
                            <label for="quantite-{{ $article->id }}" class="text-courant">{{ $article->designation() }} <span class="text-sm text-texte-2">· {{ $disponibles[$article->id] ?? 0 }} disponible(s)</span></label>
                            <input id="quantite-{{ $article->id }}" type="text" inputmode="numeric" wire:model="quantites.{{ $article->id }}" class="h-9 w-20 rounded-champ border border-trait-fort px-3 text-right text-courant tabular-nums">
                        </div>
                    @empty
                        <p class="text-sm text-texte-2">Aucun article prêtable : cochez « Prêté » sur les articles concernés, dans l’écran Stock.</p>
                    @endforelse
                </fieldset>
                <x-ui.champ libelle="Observation" nom="pret.observation" wire:model="pret.observation" facultatif />
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-pret" chargement="preter">Enregistrer le prêt</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($panneau === 'retour' && $cibleRetour)
        <x-ui.panneau-lateral :titre="'Retour du prêt de '.$cibleRetour->emprunteur()">
            <form id="form-retour" wire:submit="rendre" class="flex flex-col gap-5">
                @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <p class="text-sm text-texte-2">Indiquez, pour chaque article, ce qui est rendu maintenant. Le retour peut se faire en plusieurs fois ; le prêt se clôture quand tout est rendu ou déclaré perdu.</p>
                @foreach ($cibleRetour->lignes as $lp)
                    @if ($lp->enCours() > 0)
                        <fieldset wire:key="retour-{{ $lp->id }}" class="flex flex-col gap-2">
                            <legend class="mb-1 text-courant font-semibold">{{ $lp->article->designation() }} · {{ $lp->enCours() }} encore en prêt</legend>
                            <div class="grid grid-cols-3 gap-3">
                                <x-ui.champ libelle="Bon état" :nom="'retours.'.$lp->id.'.bon'" wire:model="retours.{{ $lp->id }}.bon" inputmode="numeric" />
                                <x-ui.champ libelle="Abîmé" :nom="'retours.'.$lp->id.'.abime'" wire:model="retours.{{ $lp->id }}.abime" inputmode="numeric" />
                                <x-ui.champ libelle="Perdu" :nom="'retours.'.$lp->id.'.perdu'" wire:model="retours.{{ $lp->id }}.perdu" inputmode="numeric" />
                            </div>
                        </fieldset>
                    @endif
                @endforeach
                <x-ui.champ libelle="Motif de la perte" nom="motifPerte" wire:model="motifPerte" facultatif aide="Obligatoire si un article est perdu ou hors d’usage." />
                <p class="text-sm text-texte-2">Un article abîmé revient en stock ; s’il ne peut plus servir, enregistrez ensuite une sortie « Perte ou casse » dans l’écran Stock.</p>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-retour" chargement="rendre">Enregistrer le retour</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
