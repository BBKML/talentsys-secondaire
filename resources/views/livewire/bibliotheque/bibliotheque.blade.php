@php
    $visibilites = ['tous' => 'Tout l’établissement (personnel, élèves et familles)', 'classes' => 'Des classes (leurs élèves et leurs familles)', 'personnel' => 'Le personnel seulement'];
    $sousTitres = [
        'numerique' => 'Manuels, cours, sujets de BEPC et de BAC… à lire ou télécharger. Les élèves et leurs familles les retrouvent dans leur portail.',
        'papier' => 'Le catalogue du CDI : chaque livre, ses exemplaires et ceux qui sont disponibles.',
        'prets' => 'Les livres prêtés, les retards en tête. Durée d’un prêt : '.$regleActuelles['duree'].' jours ; '.$regleActuelles['eleve'].' livre(s) au plus par élève, '.$regleActuelles['personnel'].' par membre du personnel.',
        'mes-emprunts' => 'Les livres du CDI que vous avez empruntés.',
    ];
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Bibliothèque" :sous-titre="$sousTitres[$onglet]">
        <x-slot:actions>
            @if ($onglet === 'numerique' && $peutPublier)
                <x-ui.bouton icone="plus" wire:click="ouvrirRessource">Publier une ressource</x-ui.bouton>
            @elseif ($onglet === 'papier' && $peutGerer)
                <x-ui.bouton icone="plus" wire:click="ouvrirOuvrage">Ajouter un livre</x-ui.bouton>
            @elseif ($onglet === 'prets' && $peutGerer)
                <x-ui.bouton variante="secondaire" icone="reglages" wire:click="ouvrirRegles">Règles de prêt</x-ui.bouton>
                <x-ui.bouton icone="plus" wire:click="ouvrirPret">Nouveau prêt</x-ui.bouton>
            @endif
        </x-slot:actions>
    </x-ui.en-tete>

    <nav aria-label="Sections de la bibliothèque" class="-mx-4 flex gap-1 overflow-x-auto border-b border-trait px-4 [scrollbar-width:none] md:mx-0 md:flex-wrap md:px-0">
        @foreach ($onglets as $cle => $libelle)
            <button type="button" wire:click="changerOnglet('{{ $cle }}')" @if ($onglet === $cle) aria-current="page" @endif
                class="-mb-px shrink-0 border-b-2 px-3 py-2.5 text-[15px] {{ $onglet === $cle ? 'border-encre-600 font-semibold text-encre-700' : 'border-transparent font-medium text-texte-2 hover:text-texte' }}">{{ $libelle }}</button>
        @endforeach
    </nav>

    @if (in_array($onglet, ['numerique', 'papier', 'prets'], true))
        <div class="flex flex-wrap items-end gap-3">
            <x-ui.recherche id="recherche-bibliotheque" :libelle="$onglet === 'prets' ? 'Rechercher un prêt' : 'Rechercher un titre'" wire:model.live.debounce.300ms="q"
                :placeholder="$onglet === 'prets' ? 'Titre, numéro d’exemplaire, élève…' : 'Titre, auteur, cote, ISBN…'" />
            @if ($onglet !== 'prets')
                <div class="w-full max-w-[260px]">
                    <x-ui.selecteur libelle="Catégorie" nom="categorie" wire:model.live="categorie">
                        <option value="">Toutes</option>
                        @foreach ($categories as $cat)
                            <option value="{{ $cat->value }}">{{ $cat->libelle() }}</option>
                        @endforeach
                    </x-ui.selecteur>
                </div>
            @endif
        </div>
    @endif

    @if ($onglet === 'numerique')
        <x-ui.panneau class="overflow-hidden">
            @if ($ressources->isEmpty())
                <x-ui.etat-vide titre="Aucune ressource numérique" :texte="$peutPublier ? 'Publiez un manuel, un cours ou un sujet d’examen : il sera proposé aux classes choisies.' : 'Les ressources publiées par le bibliothécaire et les enseignants apparaîtront ici.'" />
            @else
                <ul class="divide-y divide-trait-doux">
                    @foreach ($ressources as $ressource)
                        <li wire:key="ressource-{{ $ressource->id }}" class="flex flex-wrap items-start gap-x-4 gap-y-2 px-5 py-4">
                            <span class="flex size-10 shrink-0 items-center justify-center rounded-[8px] bg-encre-50 text-sm font-bold text-encre-700" aria-hidden="true">{{ $ressource->format() ?? 'WEB' }}</span>
                            <div class="flex min-w-0 flex-1 flex-col gap-1">
                                <span class="font-semibold">{{ $ressource->titre }}</span>
                                <span class="text-sm text-texte-2">
                                    {{ $ressource->categorie->libelle() }}{{ $ressource->matiere ? ' · '.$ressource->matiere->libelle : '' }}{{ $ressource->niveau ? ' · '.$ressource->niveau->libelle : '' }}{{ $ressource->auteurs ? ' · '.$ressource->auteurs : '' }}
                                </span>
                                <span class="flex flex-wrap items-center gap-2 text-sm text-texte-2">
                                    @if ($ressource->visibilite === 'classes')
                                        <x-ui.etiquette ton="info">{{ $ressource->classes->pluck('nom')->implode(', ') }}</x-ui.etiquette>
                                    @elseif ($ressource->visibilite === 'personnel')
                                        <x-ui.etiquette>Personnel</x-ui.etiquette>
                                    @else
                                        <x-ui.etiquette ton="succes">Tout l’établissement</x-ui.etiquette>
                                    @endif
                                    Publiée par {{ $ressource->auteur->nomComplet() }} le {{ $ressource->created_at->format('d/m/Y') }}{{ $ressource->tailleLisible() ? ' · '.$ressource->tailleLisible() : '' }}
                                </span>
                                @if ($ressource->description)
                                    <p class="text-[15px] text-texte-2">{{ $ressource->description }}</p>
                                @endif
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                @if ($ressource->fichier_chemin)
                                    <x-ui.bouton variante="secondaire" class="h-9 px-3" icone="telecharger" :href="route('bibliotheque.fichier', $ressource->id)" target="_blank">Ouvrir</x-ui.bouton>
                                @endif
                                @if ($ressource->lien)
                                    <a href="{{ $ressource->lien }}" target="_blank" rel="noopener noreferrer" class="inline-flex h-9 items-center rounded-champ border border-trait-fort bg-white px-3 text-[15px] font-semibold text-texte shadow-pose hover:bg-survol">Lien</a>
                                @endif
                                @if ($peutGerer || ($peutPublier && $ressource->publie_par === auth()->id()))
                                    <x-ui.bouton variante="discret" class="h-9 px-3" wire:click="ouvrirRessource({{ $ressource->id }})">Modifier</x-ui.bouton>
                                    <x-ui.bouton variante="discret" class="h-9 px-3" wire:click="ouvrirArchivage({{ $ressource->id }})">Archiver</x-ui.bouton>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
                <div class="border-t border-trait px-4 py-3">{{ $ressources->links() }}</div>
            @endif
        </x-ui.panneau>
    @elseif ($onglet === 'papier')
        <x-ui.panneau class="overflow-hidden">
            @if ($ressources->isEmpty())
                <x-ui.etat-vide titre="Aucun livre au catalogue" :texte="$peutGerer ? 'Ajoutez les livres du CDI avec leur nombre d’exemplaires : chaque exemplaire reçoit un numéro à coller sur le livre.' : 'Le bibliothécaire n’a pas encore saisi le catalogue du CDI.'" />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Titre</th><th>Catégorie</th><th>Cote</th><th class="text-right">Disponibles</th>@if ($peutGerer)<th class="text-right"><span class="sr-only">Actions</span></th>@endif</tr></thead>
                        <tbody>
                            @foreach ($ressources as $ressource)
                                <tr wire:key="livre-{{ $ressource->id }}">
                                    <td>
                                        <span class="block font-semibold">{{ $ressource->titre }}</span>
                                        <span class="block text-sm text-texte-2">{{ collect([$ressource->auteurs, $ressource->editeur, $ressource->annee_parution])->filter()->implode(' · ') }}</span>
                                    </td>
                                    <td class="text-sm">{{ $ressource->categorie->libelle() }}{{ $ressource->visibilite === 'personnel' ? ' · personnel' : '' }}</td>
                                    <td class="text-sm tabular-nums">{{ $ressource->cote ?? '—' }}</td>
                                    <td class="text-right tabular-nums">
                                        @php $libres = $disponibles[$ressource->id] ?? 0; @endphp
                                        <x-ui.etiquette :ton="$libres > 0 ? 'succes' : 'attention'">{{ $libres }} sur {{ $ressource->exemplaires_en_rayon }}</x-ui.etiquette>
                                    </td>
                                    @if ($peutGerer)
                                        <td class="text-right whitespace-nowrap">
                                            @if ($libres > 0)
                                                <x-ui.bouton variante="secondaire" class="h-8 px-2.5" wire:click="ouvrirPret({{ $ressource->id }})">Prêter</x-ui.bouton>
                                            @endif
                                            <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ouvrirExemplaires({{ $ressource->id }})">Exemplaires</x-ui.bouton>
                                            <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ouvrirRessource({{ $ressource->id }})">Modifier</x-ui.bouton>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-trait px-4 py-3">{{ $ressources->links() }}</div>
            @endif
        </x-ui.panneau>
    @elseif ($onglet === 'prets')
        <x-ui.panneau class="overflow-hidden">
            @if ($emprunts->isEmpty())
                <x-ui.etat-vide titre="Aucun livre prêté" texte="Les prêts en cours apparaissent ici, avec l’emprunteur et la date de retour prévue." />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Livre</th><th>Emprunteur</th><th>Prêté le</th><th>Retour prévu</th><th>Statut</th><th class="text-right"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach ($emprunts as $emprunt)
                                <tr wire:key="emprunt-{{ $emprunt->id }}">
                                    <td><span class="block font-semibold">{{ $emprunt->exemplaire->ressource->titre }}</span><span class="block text-sm text-texte-2 tabular-nums">Exemplaire {{ $emprunt->exemplaire->code }}</span></td>
                                    <td class="text-sm">{{ $emprunt->emprunteur() }}</td>
                                    <td class="whitespace-nowrap text-sm tabular-nums">{{ $emprunt->emprunte_le->format('d/m/Y') }}</td>
                                    <td class="whitespace-nowrap text-sm tabular-nums">{{ $emprunt->retour_prevu_le->format('d/m/Y') }}{{ $emprunt->prolongations ? ' (prolongé)' : '' }}</td>
                                    <td>
                                        @if ($emprunt->enRetard())
                                            <x-ui.etiquette ton="erreur">{{ $emprunt->joursDeRetard() }} jour(s) de retard</x-ui.etiquette>
                                        @else
                                            <x-ui.etiquette ton="info">En cours</x-ui.etiquette>
                                        @endif
                                    </td>
                                    <td class="text-right whitespace-nowrap">
                                        @if ($emprunt->prolongations < \App\Domaine\Bibliotheque\Services\Emprunts::PROLONGATIONS_MAXIMUM)
                                            <x-ui.confirmation titre="Prolonger ce prêt ?" confirmer="Prolonger" action="prolonger({{ $emprunt->id }})" variante="secondaire">
                                                <x-slot:declencheur><x-ui.bouton variante="discret" class="h-8 px-2.5">Prolonger</x-ui.bouton></x-slot:declencheur>
                                                « {{ $emprunt->exemplaire->ressource->titre }} » reste prêté {{ $regleActuelles['duree'] }} jours de plus. Un prêt ne se prolonge qu’une fois.
                                            </x-ui.confirmation>
                                        @endif
                                        <x-ui.bouton variante="secondaire" class="h-8 px-2.5" wire:click="ouvrirRetour({{ $emprunt->id }})">Retour</x-ui.bouton>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>
    @else
        <x-ui.panneau class="overflow-hidden">
            @if ($mesEmprunts->isEmpty())
                <x-ui.etat-vide titre="Aucun emprunt" texte="Les livres du CDI que vous empruntez apparaîtront ici, avec leur date de retour." />
            @else
                <ul class="divide-y divide-trait-doux">
                    @foreach ($mesEmprunts as $emprunt)
                        <li wire:key="mien-{{ $emprunt->id }}" class="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5">
                            <span class="flex flex-col"><span class="font-semibold">{{ $emprunt->exemplaire->ressource->titre }}</span><span class="text-sm text-texte-2">Exemplaire {{ $emprunt->exemplaire->code }} · emprunté le {{ $emprunt->emprunte_le->format('d/m/Y') }}</span></span>
                            @if (! $emprunt->enCours())
                                <x-ui.etiquette ton="succes">{{ $emprunt->issue === 'perdu' ? 'Déclaré perdu' : 'Rendu' }} le {{ $emprunt->rendu_le->format('d/m/Y') }}</x-ui.etiquette>
                            @elseif ($emprunt->enRetard())
                                <x-ui.etiquette ton="erreur">À rendre depuis le {{ $emprunt->retour_prevu_le->format('d/m/Y') }}</x-ui.etiquette>
                            @else
                                <x-ui.etiquette ton="info">À rendre le {{ $emprunt->retour_prevu_le->format('d/m/Y') }}</x-ui.etiquette>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.panneau>
    @endif

    @if ($panneau === 'ressource')
        <x-ui.panneau-lateral :titre="$cible ? 'Modifier la ressource' : 'Publier une ressource'">
            <form id="form-ressource" wire:submit="enregistrerRessource" class="flex flex-col gap-5">
                @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.champ libelle="Titre" nom="fiche.titre" wire:model="fiche.titre" placeholder="Sujet de BEPC 2024 · Mathématiques" />
                <x-ui.selecteur libelle="Catégorie" nom="fiche.categorie" wire:model="fiche.categorie">
                    <option value="">Choisissez…</option>
                    @foreach ($categories as $cat)
                        <option value="{{ $cat->value }}">{{ $cat->libelle() }}</option>
                    @endforeach
                </x-ui.selecteur>
                <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                    <x-ui.selecteur libelle="Matière" nom="fiche.matiere_id" wire:model="fiche.matiere_id" :facultatif="$peutGerer">
                        <option value="">{{ $peutGerer ? 'Aucune' : 'Choisissez…' }}</option>
                        @foreach ($matieres as $matiere)
                            <option value="{{ $matiere->id }}">{{ $matiere->libelle }}</option>
                        @endforeach
                    </x-ui.selecteur>
                    <x-ui.selecteur libelle="Niveau" nom="fiche.niveau_id" wire:model="fiche.niveau_id" facultatif>
                        <option value="">Tous</option>
                        @foreach ($niveaux as $niveau)
                            <option value="{{ $niveau->id }}">{{ $niveau->libelle }}</option>
                        @endforeach
                    </x-ui.selecteur>
                </div>
                <x-ui.champ libelle="Auteur(s)" nom="fiche.auteurs" wire:model="fiche.auteurs" facultatif />
                <div class="flex flex-col gap-1.5">
                    <label for="champ-fichier" class="text-sm font-semibold">Fichier @if ($cible)<span class="font-normal text-texte-2">(pour le remplacer)</span>@endif</label>
                    <input id="champ-fichier" type="file" wire:model="fichier" class="text-[15px] file:mr-3 file:min-h-10 file:rounded-champ file:border file:border-trait-fort file:bg-white file:px-3 file:font-medium">
                    <p wire:loading wire:target="fichier" class="text-sm text-texte-2">Envoi du fichier…</p>
                    @error('fichier')<p class="text-sm text-erreur">{{ $message }}</p>@enderror
                    <p class="text-sm text-texte-2">PDF, Word, PowerPoint, Excel, OpenDocument, image, MP3 ou MP4 ; 10 Mo au plus.</p>
                </div>
                <x-ui.champ libelle="Lien" nom="fiche.lien" type="url" wire:model="fiche.lien" placeholder="https://…" facultatif aide="Une vidéo ou une page en ligne, à la place du fichier ou en plus." />
                <fieldset class="flex flex-col gap-2">
                    <legend class="mb-1 text-sm font-semibold">Pour qui ?</legend>
                    @foreach ($visibilites as $valeur => $libelle)
                        @if ($valeur !== 'tous' || $peutGerer)
                            <label class="flex items-center gap-2 text-[15px]"><input type="radio" wire:model.live="fiche.visibilite" value="{{ $valeur }}" class="size-[18px] accent-encre-600"> {{ $libelle }}</label>
                        @endif
                    @endforeach
                </fieldset>
                @if (($fiche['visibilite'] ?? '') === 'classes')
                    <fieldset class="flex flex-col gap-2">
                        <legend class="mb-1 text-sm font-semibold">Classes</legend>
                        @forelse ($classes as $classe)
                            <label wire:key="classe-{{ $classe->id }}" class="flex items-center gap-2 text-[15px]"><input type="checkbox" wire:model="classesChoisies" value="{{ $classe->id }}" class="size-[18px] accent-encre-600"> {{ $classe->nom }}</label>
                        @empty
                            <p class="text-sm text-texte-2">Aucune classe : vous publiez pour les classes où vous êtes affecté cette année.</p>
                        @endforelse
                    </fieldset>
                @endif
                <div class="flex flex-col gap-1.5">
                    <label for="champ-description" class="text-sm font-semibold">Description <span class="font-normal text-texte-2">(facultatif)</span></label>
                    <textarea id="champ-description" wire:model="fiche.description" rows="3" maxlength="1000" class="rounded-champ border border-trait-fort px-3 py-2 text-[15px] focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                </div>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-ressource" chargement="enregistrerRessource">{{ $cible ? 'Enregistrer' : 'Publier' }}</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($panneau === 'ouvrage')
        <x-ui.panneau-lateral :titre="$cible ? 'Modifier le livre' : 'Ajouter un livre'">
            <form id="form-ouvrage" wire:submit="enregistrerOuvrage" class="flex flex-col gap-5">
                @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.champ libelle="Titre" nom="fiche.titre" wire:model="fiche.titre" />
                <x-ui.champ libelle="Auteur(s)" nom="fiche.auteurs" wire:model="fiche.auteurs" facultatif />
                <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                    <x-ui.champ libelle="Éditeur" nom="fiche.editeur" wire:model="fiche.editeur" facultatif />
                    <x-ui.champ libelle="Année de parution" nom="fiche.annee_parution" inputmode="numeric" wire:model="fiche.annee_parution" facultatif />
                    <x-ui.champ libelle="ISBN" nom="fiche.isbn" wire:model="fiche.isbn" facultatif />
                    <x-ui.champ libelle="Cote" nom="fiche.cote" wire:model="fiche.cote" facultatif aide="Son rangement au CDI." />
                </div>
                <x-ui.selecteur libelle="Catégorie" nom="fiche.categorie" wire:model="fiche.categorie">
                    @foreach ($categories as $cat)
                        <option value="{{ $cat->value }}">{{ $cat->libelle() }}</option>
                    @endforeach
                </x-ui.selecteur>
                <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                    <x-ui.selecteur libelle="Matière" nom="fiche.matiere_id" wire:model="fiche.matiere_id" facultatif>
                        <option value="">Aucune</option>
                        @foreach ($matieres as $matiere)
                            <option value="{{ $matiere->id }}">{{ $matiere->libelle }}</option>
                        @endforeach
                    </x-ui.selecteur>
                    <x-ui.selecteur libelle="Niveau" nom="fiche.niveau_id" wire:model="fiche.niveau_id" facultatif>
                        <option value="">Tous</option>
                        @foreach ($niveaux as $niveau)
                            <option value="{{ $niveau->id }}">{{ $niveau->libelle }}</option>
                        @endforeach
                    </x-ui.selecteur>
                </div>
                <fieldset class="flex flex-col gap-2">
                    <legend class="mb-1 text-sm font-semibold">Visible par</legend>
                    <label class="flex items-center gap-2 text-[15px]"><input type="radio" wire:model="fiche.visibilite" value="tous" class="size-[18px] accent-encre-600"> Tout l’établissement, familles comprises</label>
                    <label class="flex items-center gap-2 text-[15px]"><input type="radio" wire:model="fiche.visibilite" value="personnel" class="size-[18px] accent-encre-600"> Le personnel seulement (livre du maître…)</label>
                </fieldset>
                @if (! $cible)
                    <x-ui.champ libelle="Nombre d’exemplaires" nom="nombre" inputmode="numeric" wire:model="nombre" aide="Chacun reçoit un numéro (L0012-1, L0012-2…) à coller sur le livre." />
                @endif
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-ouvrage" chargement="enregistrerOuvrage">{{ $cible ? 'Enregistrer' : 'Ajouter au catalogue' }}</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($panneau === 'exemplaires' && $cibleRessource)
        <x-ui.panneau-lateral :titre="'Exemplaires · '.$cibleRessource->titre">
            @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
            <ul class="flex flex-col divide-y divide-trait-doux rounded-[8px] border border-trait">
                @foreach ($cibleRessource->exemplaires as $exemplaire)
                    <li wire:key="exemplaire-{{ $exemplaire->id }}" class="flex flex-wrap items-center justify-between gap-2 px-3 py-2.5 text-[15px]">
                        <span class="font-semibold tabular-nums">{{ $exemplaire->code }}{{ $exemplaire->etat === 'abime' ? ' · abîmé' : '' }}</span>
                        @if ($exemplaire->retire_le)
                            <span class="text-sm text-texte-2">Retiré le {{ $exemplaire->retire_le->format('d/m/Y') }} · {{ $exemplaire->motif_retrait }}</span>
                        @elseif ($exemplaire->empruntEnCours)
                            <x-ui.etiquette ton="info">Prêté · retour le {{ $exemplaire->empruntEnCours->retour_prevu_le->format('d/m/Y') }}</x-ui.etiquette>
                        @else
                            <x-ui.etiquette ton="succes">Disponible</x-ui.etiquette>
                        @endif
                    </li>
                @endforeach
            </ul>
            <form wire:submit="ajouterExemplaires" class="flex items-end gap-3">
                <div class="w-32"><x-ui.champ libelle="Nouveaux exemplaires" nom="nombre" inputmode="numeric" wire:model="nombre" /></div>
                <x-ui.bouton type="submit" variante="secondaire" chargement="ajouterExemplaires">Ajouter</x-ui.bouton>
            </form>
            @php $retirables = $cibleRessource->exemplaires->filter(fn ($e) => $e->retire_le === null && $e->empruntEnCours === null); @endphp
            @if ($retirables->isNotEmpty())
                <form wire:submit="retirerExemplaire" class="flex flex-col gap-3 border-t border-trait pt-4">
                    <x-ui.selecteur libelle="Retirer un exemplaire" nom="exemplaireARetirer" wire:model="exemplaireARetirer">
                        <option value="">Choisissez…</option>
                        @foreach ($retirables as $exemplaire)
                            <option value="{{ $exemplaire->id }}">{{ $exemplaire->code }}</option>
                        @endforeach
                    </x-ui.selecteur>
                    <x-ui.champ libelle="Motif" nom="motif" wire:model="motif" placeholder="Trop abîmé, désherbage…" />
                    <x-ui.bouton type="submit" variante="secondaire" chargement="retirerExemplaire" class="w-fit">Retirer l’exemplaire</x-ui.bouton>
                </form>
            @endif
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Fermer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($panneau === 'archiver' && $cibleRessource)
        <x-ui.panneau-lateral :titre="'Archiver · '.$cibleRessource->titre">
            <form id="form-archiver" wire:submit="archiver" class="flex flex-col gap-5">
                @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <p class="text-[15px] text-texte-2">La ressource ne sera plus proposée, ni ici ni dans le portail des familles. Elle reste dans les archives de l’établissement.</p>
                <x-ui.champ libelle="Motif" nom="motif" wire:model="motif" placeholder="Programme changé, nouvelle édition…" />
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-archiver" variante="danger" chargement="archiver">Archiver</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($panneau === 'pret')
        <x-ui.panneau-lateral titre="Nouveau prêt">
            <form id="form-pret" wire:submit="preter" class="flex flex-col gap-5">
                @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                @if ($exemplaireChoisi)
                    <p class="text-[15px]">Livre : <span class="font-semibold">{{ $exemplaireChoisi->ressource->titre }}</span> · exemplaire {{ $exemplaireChoisi->code }}
                        <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="$set('pret.exemplaire_id', '')">Changer</x-ui.bouton></p>
                @else
                    <x-ui.champ libelle="Rechercher le livre" nom="rechercheExemplaire" wire:model.live.debounce.300ms="rechercheExemplaire" aide="Titre ou numéro d’exemplaire (L0012-1)." />
                    @foreach ($exemplairesLibres as $exemplaire)
                        <button type="button" wire:key="libre-{{ $exemplaire->id }}" wire:click="choisirExemplaire({{ $exemplaire->id }})" class="rounded-[6px] border border-trait px-3 py-2 text-left text-[15px] hover:bg-discret">{{ $exemplaire->ressource->titre }} · {{ $exemplaire->code }}</button>
                    @endforeach
                @endif
                <fieldset class="flex flex-col gap-2">
                    <legend class="mb-1 text-sm font-semibold">Emprunteur</legend>
                    <label class="flex items-center gap-2 text-[15px]"><input type="radio" wire:model.live="pret.type" value="eleve" class="size-[18px] accent-encre-600"> Un élève</label>
                    <label class="flex items-center gap-2 text-[15px]"><input type="radio" wire:model.live="pret.type" value="personnel" class="size-[18px] accent-encre-600"> Un membre du personnel</label>
                </fieldset>
                @if (($pret['type'] ?? '') === 'eleve')
                    @if ($eleveChoisi)
                        <p class="text-[15px]">Élève : <span class="font-semibold">{{ $eleveChoisi->eleve->nomComplet() }}</span> ({{ $eleveChoisi->classe->nom }})
                            <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="$set('pret.inscription_id', '')">Changer</x-ui.bouton></p>
                    @else
                        <x-ui.champ libelle="Rechercher l’élève" nom="rechercheEleve" wire:model.live.debounce.300ms="rechercheEleve" aide="Nom, prénom ou matricule." />
                        @foreach ($eleves as $eleve)
                            <button type="button" wire:key="eleve-{{ $eleve->id }}" wire:click="choisirEleve({{ $eleve->id }})" class="rounded-[6px] border border-trait px-3 py-2 text-left text-[15px] hover:bg-discret">{{ $eleve->eleve->nomComplet() }} · {{ $eleve->classe->nom }}</button>
                        @endforeach
                    @endif
                @else
                    <x-ui.selecteur libelle="Membre du personnel" nom="pret.personnel_id" wire:model="pret.personnel_id">
                        <option value="">Choisissez…</option>
                        @foreach ($personnels as $personnel)
                            <option value="{{ $personnel->id }}">{{ $personnel->nomComplet() }}</option>
                        @endforeach
                    </x-ui.selecteur>
                @endif
                <x-ui.champ libelle="Observation" nom="pret.observation" wire:model="pret.observation" facultatif />
                <p class="text-sm text-texte-2">Retour prévu dans {{ $regleActuelles['duree'] }} jours.</p>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-pret" chargement="preter">Enregistrer le prêt</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($panneau === 'retour' && $cibleEmprunt)
        <x-ui.panneau-lateral :titre="'Retour · '.$cibleEmprunt->exemplaire->ressource->titre">
            @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
            <p class="text-[15px]">Exemplaire <span class="font-semibold">{{ $cibleEmprunt->exemplaire->code }}</span>, emprunté le {{ $cibleEmprunt->emprunte_le->format('d/m/Y') }} par {{ $cibleEmprunt->emprunteur() }}.</p>
            <form id="form-retour" wire:submit="rendre" class="flex flex-col gap-2">
                <p class="mb-1 text-sm font-semibold">État du livre rendu</p>
                <label class="flex items-center gap-2 text-[15px]"><input type="radio" wire:model="etatRetour" value="bon" class="size-[18px] accent-encre-600"> Bon état</label>
                <label class="flex items-center gap-2 text-[15px]"><input type="radio" wire:model="etatRetour" value="abime" class="size-[18px] accent-encre-600"> Abîmé (il reste prêtable)</label>
            </form>
            <form wire:submit="declarerPerdu" class="flex flex-col gap-3 border-t border-trait pt-4">
                <p class="text-sm font-semibold">Livre perdu ?</p>
                <x-ui.champ libelle="Ce qui est arrivé" nom="motif" wire:model="motif" placeholder="Perdu, remboursé par la famille…" />
                <x-ui.bouton type="submit" variante="secondaire" chargement="declarerPerdu" class="w-fit">Déclarer perdu</x-ui.bouton>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-retour" chargement="rendre">Enregistrer le retour</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($panneau === 'regles')
        <x-ui.panneau-lateral titre="Règles de prêt">
            <form id="form-regles" wire:submit="enregistrerRegles" class="flex flex-col gap-5">
                @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.champ libelle="Durée d’un prêt (jours)" nom="regles.duree" inputmode="numeric" wire:model="regles.duree" />
                <x-ui.champ libelle="Livres empruntés en même temps par un élève" nom="regles.eleve" inputmode="numeric" wire:model="regles.eleve" />
                <x-ui.champ libelle="Livres empruntés en même temps par un membre du personnel" nom="regles.personnel" inputmode="numeric" wire:model="regles.personnel" />
                <p class="text-sm text-texte-2">Un emprunteur qui a un livre en retard le rend avant d’en emprunter un autre. Un prêt se prolonge une fois.</p>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-regles" chargement="enregistrerRegles">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
