@php
    use App\Domaine\Comptes\Support\Telephone;
    use Illuminate\Support\Str;
    $derniereClasse = fn ($eleve) => $eleve->inscriptions->sortByDesc('annee_scolaire_id')->first()?->classe?->nom;
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Inscrire un élève" aide="inscription" :sous-titre="$annee ? 'Année '.$annee->libelle : null">
        <x-slot:actions>
            @if ($annees->count() > 1 && ! $inscription)
                <label for="annee-inscription" class="sr-only">Année scolaire</label>
                <select id="annee-inscription" wire:model.live="anneeId" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant tabular-nums focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                    @foreach ($annees as $choix)
                        <option value="{{ $choix->id }}">{{ $choix->libelle }} · {{ mb_strtolower($choix->etat->libelle()) }}</option>
                    @endforeach
                </select>
            @endif
        </x-slot:actions>
    </x-ui.en-tete>

    @if (! $annee)
        <x-ui.panneau>
            <x-ui.etat-vide titre="Aucune année ouverte aux inscriptions" texte="L'administrateur doit d'abord créer l'année scolaire et ses classes." />
        </x-ui.panneau>
    @elseif ($inscription)
        {{-- Confirmation (P-SEC-1, étape 5) --}}
        <x-ui.panneau>
            <div class="flex flex-col gap-5 p-6">
                <div class="flex items-start gap-4">
                    <span class="flex size-11 shrink-0 items-center justify-center rounded-full bg-succes-fond text-succes"><x-ui.icone nom="valider" /></span>
                    <div class="flex flex-col gap-1">
                        <h2 class="text-fenetre font-semibold">{{ $inscription->eleve->prenoms }} {{ $inscription->eleve->nom }} est {{ $inscription->eleve->sexe === 'F' ? 'inscrite' : 'inscrit' }} en {{ $inscription->classe->nom }}</h2>
                        <p class="text-courant text-texte-2 tabular-nums">Matricule {{ $inscription->eleve->matricule }} · inscription n° {{ $inscription->numero }}</p>
                    </div>
                </div>
                @foreach ($avertissements as $avertissement)
                    <x-ui.alerte ton="attention">{{ $avertissement }}</x-ui.alerte>
                @endforeach
                @if ($resteFraisInscription > 0)
                    <x-ui.alerte ton="info">Inscription à confirmer : le frais d’inscription ({{ \App\Domaine\Socle\Support\Montant::formater($resteFraisInscription) }}) se paie à la caisse. L’inscription est confirmée dès ce paiement ; d’ici là, {{ $inscription->eleve->prenoms }} est en classe, mais sans certificat de scolarité ni carte scolaire.</x-ui.alerte>
                @endif
                @if ($dette)
                    <x-ui.alerte>{{ $inscription->eleve->prenoms }} doit encore {{ \App\Domaine\Socle\Support\Montant::formater($dette['reste']) }} des années passées ({{ implode(', ', $dette['annees']) }}). Au guichet, ce reste est encaissé juste après le frais d’inscription.</x-ui.alerte>
                @endif
                @if ($piecesManquantes->isNotEmpty())
                    <x-ui.alerte ton="attention">Dossier incomplet : il manque {{ $piecesManquantes->implode(', ') }}. Cochez les pièces sur la fiche à leur réception.</x-ui.alerte>
                @else
                    <x-ui.alerte ton="succes">Dossier complet.</x-ui.alerte>
                @endif
                {{-- 25/12/2026 : accès au portail ouverts à l'inscription ; les codes s'impriment sur la fiche remise. --}}
                @if ($lignesPortail !== [] || $notesPortail !== [])
                    <div class="flex flex-col gap-2 rounded-panneau border border-trait px-4 py-3">
                        <h3 class="text-courant font-semibold">Accès au portail</h3>
                        @foreach ($lignesPortail as $acces)
                            <p class="text-sm">
                                <span class="font-semibold">{{ $acces['qui'] }}</span> · identifiant <span class="tabular-nums">{{ $acces['identifiant'] }}</span> ·
                                @if (isset($codesPortail[$acces['cle']]))
                                    code provisoire <span class="font-mono font-semibold tracking-wider">{{ $codesPortail[$acces['cle']] }}</span>
                                @else
                                    <span class="text-texte-2">{{ $acces['etat'] }}</span>
                                @endif
                            </p>
                        @endforeach
                        @foreach ($notesPortail as $note)
                            <p class="text-sm text-attention">{{ $note }}</p>
                        @endforeach
                        @if ($codesPortail !== [])
                            @can('documents.delivrer')
                                <p class="text-sm font-semibold">Les codes ne sont imprimés que sur la fiche d’inscription : imprimez-la avant de quitter cet écran.</p>
                                <p class="text-sm text-texte-2">Ils y sont en coupons à découper : remettez à l’élève le sien. Ils ne seront plus affichés ensuite. Si le coupon se perd avant la première connexion, « Avec un nouveau code » sur la fiche de l’élève réimprime la fiche avec un autre code.</p>
                            @else
                                <p class="text-sm text-texte-2">Remettez ces codes maintenant : ils ne seront plus affichés ensuite. En cas d’oubli, « Nouveau code » sur la fiche de l’élève (onglet Responsables).</p>
                            @endcan
                        @endif
                    </div>
                @endif
                {{-- Les codes ne s'affichent qu'ici et sur la fiche téléchargée : quitter sans l'imprimer se confirme. --}}
                @php
                    $imprimerDabord = ! $ficheImprimee && auth()->user()?->can('documents.delivrer');
                    $codesNonImprimes = $imprimerDabord && $codesPortail !== [];
                @endphp
                <div class="flex flex-wrap gap-3">
                    @can('documents.delivrer')
                        <x-ui.bouton :variante="$ficheImprimee ? 'secondaire' : 'principal'" wire:click="imprimerFiche" chargement="imprimerFiche">{{ $ficheImprimee ? 'Télécharger de nouveau la fiche d’inscription' : 'Imprimer la fiche d’inscription' }}</x-ui.bouton>
                    @endcan
                    @if ($codesNonImprimes)
                        <x-ui.confirmation titre="Quitter sans imprimer la fiche ?" confirmer="Quitter sans imprimer" action="voirFiche" variante="danger">
                            <x-slot:declencheur><x-ui.bouton variante="secondaire">Voir la fiche de l’élève</x-ui.bouton></x-slot:declencheur>
                            Les codes provisoires du portail ne sont imprimés que sur la fiche d’inscription. Sans elle, il faudra en donner de nouveaux.
                        </x-ui.confirmation>
                        <x-ui.confirmation titre="Quitter sans imprimer la fiche ?" confirmer="Quitter sans imprimer" action="inscrireUnAutre" variante="danger">
                            <x-slot:declencheur><x-ui.bouton variante="secondaire" icone="plus">Inscrire un autre élève</x-ui.bouton></x-slot:declencheur>
                            Les codes provisoires du portail ne sont imprimés que sur la fiche d’inscription. Sans elle, il faudra en donner de nouveaux.
                        </x-ui.confirmation>
                    @else
                        <x-ui.bouton :variante="$imprimerDabord ? 'secondaire' : 'principal'" :href="route('eleves.fiche', $inscription->eleve_id)" wire:navigate>Voir la fiche de l’élève</x-ui.bouton>
                        <x-ui.bouton variante="secondaire" icone="plus" wire:click="inscrireUnAutre">Inscrire un autre élève</x-ui.bouton>
                    @endif
                </div>
            </div>
        </x-ui.panneau>
    @else
        @error('inscription')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror

        <form id="form-inscription" wire:submit="inscrire" x-data="{ etape: 1 }" class="grid grid-cols-[minmax(0,1fr)_300px] items-start gap-6 max-lg:grid-cols-1">
            <div class="flex min-w-0 flex-col gap-6">
                {{-- 1. Élève --}}
                <x-ui.etape :numero="1" libelle="Élève" titre="Élève" :complete="$etapes[1]" suivante="2. Parents">
                    <div class="flex flex-col gap-4 px-5 pt-1 pb-5">
                        @if ($eleveChoisi)
                            <div class="flex items-center justify-between gap-4 rounded-champ bg-fond px-4 py-3">
                                <div class="flex flex-col gap-0.5">
                                    <span class="text-courant font-semibold">{{ $eleveChoisi->nom }} {{ $eleveChoisi->prenoms }}</span>
                                    <span class="text-sm text-texte-2 tabular-nums">Matricule {{ $eleveChoisi->matricule }} · né{{ $eleveChoisi->sexe === 'F' ? 'e' : '' }} le {{ $eleveChoisi->date_naissance->format('d/m/Y') }}@if ($derniereClasse($eleveChoisi)) · dernière classe : {{ $derniereClasse($eleveChoisi) }}@endif</span>
                                </div>
                                <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="changerEleve">Changer</x-ui.bouton>
                            </div>
                            @if ($dette)
                                <x-ui.alerte>{{ $eleveChoisi->prenoms }} doit encore {{ \App\Domaine\Socle\Support\Montant::formater($dette['reste']) }} des années passées ({{ implode(', ', $dette['annees']) }}). Vous pouvez l’inscrire : au guichet, ce reste est encaissé juste après le frais d’inscription.</x-ui.alerte>
                            @endif
                        @else
                            <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                                <x-ui.champ libelle="Nom" nom="nom" wire:model.live.debounce.400ms="nom" autocomplete="off" />
                                <x-ui.champ libelle="Prénoms" nom="prenoms" wire:model.live.debounce.400ms="prenoms" autocomplete="off" />
                            </div>

                            @if ($ressemblants->isNotEmpty() && $homonymes->isEmpty())
                                <div class="flex flex-col gap-2 rounded-champ bg-fond px-4 py-3">
                                    <span class="text-sm font-semibold">Déjà connus : est-ce l'un d'eux ?</span>
                                    @foreach ($ressemblants as $connu)
                                        <div wire:key="connu-{{ $connu->id }}" class="flex items-center justify-between gap-3">
                                            <span class="text-sm">{{ $connu->nom }} {{ $connu->prenoms }} <span class="text-texte-2 tabular-nums">· {{ $connu->date_naissance->format('d/m/Y') }} · {{ $derniereClasse($connu) }}</span></span>
                                            <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="choisirEleve({{ $connu->id }})">Choisir</x-ui.bouton>
                                        </div>
                                    @endforeach
                                </div>
                            @endif

                            <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                                <fieldset class="flex flex-col gap-2">
                                    <legend class="mb-1 text-sm font-semibold">Sexe</legend>
                                    <div class="flex h-10 items-center gap-5">
                                        <label class="flex items-center gap-2 text-courant"><input type="radio" value="F" wire:model="sexe" class="size-[18px] accent-encre-600"> Fille</label>
                                        <label class="flex items-center gap-2 text-courant"><input type="radio" value="M" wire:model="sexe" class="size-[18px] accent-encre-600"> Garçon</label>
                                    </div>
                                </fieldset>
                                <x-ui.champ libelle="Date de naissance" nom="dateNaissance" type="date" wire:model.live="dateNaissance" />
                            </div>

                            @if ($homonymes->isNotEmpty())
                                <div class="flex flex-col gap-3 rounded-champ border border-attention bg-attention-fond px-4 py-3" role="alert">
                                    <span class="text-courant font-semibold text-attention">Un élève porte déjà ce nom et cette date de naissance</span>
                                    @foreach ($homonymes as $homonyme)
                                        <div wire:key="homonyme-{{ $homonyme->id }}" class="flex items-center justify-between gap-3">
                                            <span class="text-sm tabular-nums">Matricule {{ $homonyme->matricule }} · {{ $homonyme->lieu_naissance ?? 'lieu de naissance non renseigné' }}</span>
                                            <x-ui.bouton variante="secondaire" class="h-8 px-2.5" wire:click="choisirEleve({{ $homonyme->id }})">C'est cet élève</x-ui.bouton>
                                        </div>
                                    @endforeach
                                    <label class="flex items-center gap-2.5 text-sm">
                                        <input type="checkbox" wire:model="autrePersonne" class="size-4 accent-encre-600">
                                        Il s'agit d'une autre personne (ce choix est enregistré au journal)
                                    </label>
                                </div>
                            @endif

                            <details class="group rounded-champ border border-trait px-4 py-3">
                                <summary class="cursor-pointer text-sm font-semibold text-encre-700">Plus d'informations (facultatif)</summary>
                                <div class="mt-4 grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                                    <x-ui.champ libelle="Lieu de naissance" nom="lieuNaissance" wire:model="lieuNaissance" facultatif />
                                    <x-ui.champ libelle="Nationalité" nom="nationalite" wire:model="nationalite" />
                                    <x-ui.champ libelle="Matricule national" nom="matriculeNational" wire:model="matriculeNational" facultatif />
                                    <x-ui.champ libelle="Quartier" nom="quartier" wire:model="quartier" facultatif />
                                </div>
                            </details>
                        @endif
                    </div>
                </x-ui.etape>

                {{-- 2. Responsable --}}
                <x-ui.etape :numero="2" libelle="Parents" :titre="$eleveChoisi ? 'Responsables' : 'Responsable'" :complete="$etapes[2]" suivante="3. Classe et frais">
                    <div class="flex flex-col gap-4 px-5 pt-1 pb-5">
                        @if ($eleveChoisi)
                            @forelse ($eleveChoisi->tuteurs as $tuteur)
                                <div wire:key="tuteur-{{ $tuteur->id }}" class="flex flex-col text-courant">
                                    <span class="font-semibold">{{ $tuteur->nomComplet() }} <span class="font-normal text-texte-2">· {{ $tuteur->pivot->lien->libelle() }}</span></span>
                                    <span class="text-sm text-texte-2 tabular-nums">{{ Telephone::formater($tuteur->telephone) }}</span>
                                </div>
                            @empty
                                <p class="text-sm text-texte-2">Aucun responsable : ajoutez-le depuis la fiche de l'élève.</p>
                            @endforelse
                            <p class="text-sm text-texte-2">Les responsables se modifient depuis la fiche de l'élève.</p>
                            @if ($eleveChoisi->tuteurs->isNotEmpty() && $eleveChoisi->tuteurs->every(fn ($t) => ! filter_var((string) $t->email, FILTER_VALIDATE_EMAIL)))
                                <x-ui.alerte>Aucun responsable n’a d’adresse e-mail : demandez-la et ajoutez-la sur la fiche de l’élève. Sans elle, la famille ne reçoit aucun message.</x-ui.alerte>
                            @endif
                        @else
                            @foreach ($responsables as $i => $responsable)
                                @php
                                    $connu = ($responsable['choix_numero'] ?? '') === 'autre' ? null : ($tuteursConnus[$i] ?? null);
                                @endphp
                                <div wire:key="responsable-{{ $i }}" class="flex flex-col gap-4 @if ($i > 0) border-t border-trait pt-4 @endif">
                                    @if ($i > 0)
                                        <div class="flex items-center justify-between">
                                            <span class="text-sm font-semibold">Second responsable</span>
                                            <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="retirerResponsable({{ $i }})">Retirer</x-ui.bouton>
                                        </div>
                                    @endif
                                    <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                                        <x-ui.champ libelle="Téléphone" nom="responsables.{{ $i }}.telephone" wire:model.live.debounce.400ms="responsables.{{ $i }}.telephone" inputmode="tel" placeholder="07 07 12 34 56" autocomplete="off" />
                                        <x-ui.selecteur libelle="Lien avec l'élève" nom="responsables.{{ $i }}.lien" wire:model="responsables.{{ $i }}.lien">
                                            <option value="">Choisir</option>
                                            @foreach ($liens as $lien)
                                                <option value="{{ $lien->value }}">{{ $lien->libelle() }}</option>
                                            @endforeach
                                        </x-ui.selecteur>
                                    </div>
                                    {{-- S2-11 : le nom se saisit toujours ; un numéro déjà connu demande « même personne » ou « autre parent ». --}}
                                    <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                                        <x-ui.champ libelle="Nom" nom="responsables.{{ $i }}.nom" wire:model.live.debounce.400ms="responsables.{{ $i }}.nom" />
                                        <x-ui.champ libelle="Prénoms" nom="responsables.{{ $i }}.prenoms" wire:model.live.debounce.400ms="responsables.{{ $i }}.prenoms" />
                                    </div>
                                    @if ($numerosConnus[$i] !== [])
                                        <x-eleves.numero-partage :connus="$numerosConnus[$i]" modele="responsables.{{ $i }}" :choix="$responsable['choix_numero'] ?? ''" :nom-different="$nomsDifferents[$i]" />
                                    @endif
                                    @if (! $connu || $connu->email === null)
                                        <x-ui.champ libelle="Adresse e-mail" nom="responsables.{{ $i }}.email" type="email" wire:model.live.debounce.400ms="responsables.{{ $i }}.email" placeholder="nom@exemple.com" facultatif
                                            aide="Les messages de l’établissement (absences, convocations, reçus) partent à cette adresse." />
                                    @endif
                                    @if ($i > 0)
                                        <label class="flex items-center gap-2.5 text-sm">
                                            <input type="checkbox" wire:model="responsables.{{ $i }}.responsable_financier" class="size-4 accent-encre-600">
                                            Responsable financier aussi
                                        </label>
                                    @endif
                                </div>
                            @endforeach
                            @php
                                $avecEmail = collect($responsables)->contains(fn ($r, $i) => filter_var(trim((string) ($r['email'] ?? '')), FILTER_VALIDATE_EMAIL) || filter_var((string) ($tuteursConnus[$i]?->email ?? ''), FILTER_VALIDATE_EMAIL));
                            @endphp
                            @if (! $avecEmail && trim((string) ($responsables[0]['telephone'] ?? '')) !== '')
                                <x-ui.alerte>Demandez une adresse e-mail pour au moins un responsable. Sans elle, la famille ne reçoit aucun message : elle voit tout sur le portail, et ses courriers importants seront à imprimer.</x-ui.alerte>
                            @endif
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <span class="text-sm text-texte-2">Le premier responsable est le contact prioritaire et le responsable financier.</span>
                                @if (count($responsables) < 2)
                                    <x-ui.bouton variante="discret" icone="plus" class="h-8 px-2.5" wire:click="ajouterResponsable">Ajouter un second responsable</x-ui.bouton>
                                @endif
                            </div>
                        @endif
                    </div>
                </x-ui.etape>

                {{-- 3. Scolarité --}}
                <x-ui.etape :numero="3" libelle="Classe et frais" titre="Scolarité" :complete="$etapes[3]" suivante="4. Vérifier et inscrire">
                    <div class="flex flex-col gap-4 px-5 pt-1 pb-5">
                        <fieldset class="flex flex-col gap-2">
                            <legend class="mb-1 text-sm font-semibold">Type d'inscription</legend>
                            <div class="flex flex-wrap gap-5">
                                @foreach ($types as $choixType)
                                    <label class="flex items-center gap-2 text-courant"><input type="radio" value="{{ $choixType->value }}" wire:model="type" class="size-[18px] accent-encre-600"> {{ $choixType->libelle() }}</label>
                                @endforeach
                            </div>
                        </fieldset>

                        <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                            <x-ui.selecteur libelle="Niveau" nom="niveauId" wire:model.live="niveauId">
                                <option value="">Choisir le niveau</option>
                                @foreach ($niveaux as $choixNiveau)
                                    <option value="{{ $choixNiveau->id }}">{{ $choixNiveau->code }} · {{ $choixNiveau->libelle }}</option>
                                @endforeach
                            </x-ui.selecteur>
                            @if ($niveau?->avec_serie)
                                <x-ui.selecteur libelle="Série" nom="serieId" wire:model.live="serieId">
                                    <option value="">Choisir la série</option>
                                    @foreach ($niveau->series as $choixSerie)
                                        <option value="{{ $choixSerie->id }}">{{ $choixSerie->code }} · {{ $choixSerie->libelle }}</option>
                                    @endforeach
                                </x-ui.selecteur>
                            @endif
                        </div>

                        @if ($niveau && (! $niveau->avec_serie || $serieId))
                            @if ($classes->isEmpty())
                                <x-ui.alerte ton="attention">Aucune classe de ce niveau en {{ $annee->libelle }} : elle se crée dans Classes.</x-ui.alerte>
                            @else
                                <fieldset class="flex flex-col gap-2">
                                    <legend class="mb-1 text-sm font-semibold">Classe</legend>
                                    <div class="grid grid-cols-2 gap-2 max-sm:grid-cols-1">
                                        @foreach ($classes as $choixClasse)
                                            @php
                                                $pleine = $choixClasse->effectif >= $choixClasse->capacite;
                                            @endphp
                                            <label wire:key="classe-{{ $choixClasse->id }}" class="flex cursor-pointer items-center justify-between gap-3 rounded-champ border px-3 py-2.5 text-courant {{ $classeId === $choixClasse->id ? 'border-encre-600 bg-encre-50' : 'border-trait-fort' }}">
                                                <span class="flex items-center gap-2.5">
                                                    <input type="radio" value="{{ $choixClasse->id }}" wire:model.live="classeId" class="size-[18px] accent-encre-600">
                                                    <span class="font-semibold">{{ $choixClasse->nom }}</span>
                                                    @if ($loop->first)<x-ui.etiquette ton="info">Proposée</x-ui.etiquette>@endif
                                                </span>
                                                <span class="text-sm tabular-nums {{ $pleine ? 'font-semibold text-attention' : 'text-texte-2' }}">{{ $choixClasse->effectif }} / {{ $choixClasse->capacite }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                    @if ($classe && $classe->effectif >= $classe->capacite)
                                        <p class="text-sm text-attention">{{ $classe->nom }} est pleine : l'inscription reste possible, la capacité sera dépassée.</p>
                                    @endif
                                </fieldset>
                            @endif
                        @endif

                        <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                            <fieldset class="flex flex-col gap-2">
                                <legend class="mb-1 text-sm font-semibold">Statut</legend>
                                <div class="flex h-10 items-center gap-5">
                                    <label class="flex items-center gap-2 text-courant"><input type="radio" value="affecte" wire:model.live="statut" class="size-[18px] accent-encre-600"> Affecté</label>
                                    <label class="flex items-center gap-2 text-courant"><input type="radio" value="non_affecte" wire:model.live="statut" class="size-[18px] accent-encre-600"> Non affecté</label>
                                </div>
                            </fieldset>
                            <x-ui.selecteur libelle="Régime" nom="regime" wire:model.live="regime">
                                @foreach ($regimes as $choixRegime)
                                    <option value="{{ $choixRegime->value }}">{{ $choixRegime->libelle() }}</option>
                                @endforeach
                            </x-ui.selecteur>
                        </div>
                        @if ($statut === 'affecte')
                            <x-ui.champ libelle="Référence de la décision d'affectation" nom="refDecision" wire:model="refDecision" facultatif />
                        @endif

                        @foreach ($optionsProposees as $groupe => $choixOptions)
                            @php
                                $cleGroupe = 'g_'.Str::slug($groupe, '_');
                            @endphp
                            <fieldset wire:key="options-{{ $cleGroupe }}" class="flex flex-col gap-2">
                                <legend class="mb-1 text-sm font-semibold">{{ $groupe }}</legend>
                                <div class="flex flex-wrap gap-5">
                                    <label class="flex items-center gap-2 text-courant"><input type="radio" value="" wire:model="options.{{ $cleGroupe }}" class="size-[18px] accent-encre-600"> Aucune</label>
                                    @foreach ($choixOptions as $option)
                                        <label class="flex items-center gap-2 text-courant"><input type="radio" value="{{ $option->id }}" wire:model="options.{{ $cleGroupe }}" class="size-[18px] accent-encre-600"> {{ $option->libelle }}</label>
                                    @endforeach
                                </div>
                            </fieldset>
                        @endforeach

                        <label class="flex items-center gap-2.5 text-courant">
                            <input type="checkbox" wire:model="redoublant" class="size-[18px] accent-encre-600">
                            Redoublant
                        </label>
                    </div>
                    <div class="px-5 pb-5 lg:hidden">
                        @include('livewire.inscriptions._frais', ['cle' => 'etape'])
                    </div>
                </x-ui.etape>

                @if ($type !== 'reinscription')
                    {{-- ELV-14 : dernière année avant l'arrivée, d'après le bulletin apporté par la famille. --}}
                    <x-ui.panneau titre="Année précédente (facultatif)" x-bind:class="etape === 3 ? '' : 'max-lg:hidden'">
                        <div class="flex flex-col gap-4 px-5 pt-1 pb-5">
                            <p class="text-sm text-texte-2">Elle ouvre le parcours scolaire de l'élève. Vous pourrez ajouter d'autres années sur sa fiche.</p>
                            <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                                <x-ui.champ libelle="Année scolaire" nom="anterieur.annee" wire:model="anterieur.annee" placeholder="Ex. : 2025-2026" facultatif />
                                <x-ui.champ libelle="Classe" nom="anterieur.classe" wire:model="anterieur.classe" placeholder="Ex. : 3e 2" facultatif />
                            </div>
                            <x-ui.champ libelle="Établissement" nom="anterieur.etablissement" wire:model="anterieur.etablissement" facultatif />
                            <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                                <x-ui.champ libelle="Moyenne annuelle" nom="anterieur.moyenne" wire:model="anterieur.moyenne" inputmode="decimal" facultatif />
                                <x-ui.champ libelle="Décision" nom="anterieur.decision" wire:model="anterieur.decision" placeholder="Ex. : Admis en 2nde" facultatif />
                            </div>
                        </div>
                    </x-ui.panneau>
                @endif
            </div>

            {{-- Récapitulatif : classe et frais de l'année (FIN-04). --}}
            <aside data-etape="etape-4" class="sticky top-24 flex flex-col gap-4 rounded-panneau border border-trait bg-white p-5 max-lg:static">
                <button type="button" class="flex min-h-11 w-full items-center justify-between gap-3 text-left lg:hidden"
                    x-on:click="etape = etape === 4 ? 0 : 4" x-bind:aria-expanded="etape === 4 ? 'true' : 'false'">
                    <span class="text-intertitre leading-6 font-semibold">4. Vérifier et inscrire</span>
                    <span class="flex shrink-0 items-center gap-2">
                        @if ($etapes[4])
                            <x-ui.etiquette ton="succes">complète</x-ui.etiquette>
                        @else
                            <x-ui.etiquette ton="attention">à compléter</x-ui.etiquette>
                        @endif
                        <x-ui.icone nom="chevron-bas" class="text-texte-2 transition-transform" x-bind:class="etape === 4 ? 'rotate-180' : ''" />
                    </span>
                </button>
                <h2 class="text-intertitre font-semibold max-lg:hidden">Récapitulatif</h2>
                <div class="contents" x-bind:class="etape === 4 ? '' : 'max-lg:hidden'">
                <dl class="flex flex-col gap-2 text-courant">
                    <div class="flex justify-between gap-3"><dt class="text-texte-2">Élève</dt><dd class="text-right font-medium">{{ $eleveChoisi ? $eleveChoisi->nom.' '.$eleveChoisi->prenoms : (trim($nom.' '.$prenoms) ?: '—') }}</dd></div>
                    {{-- Sur téléphone, le récapitulatif reprend aussi l'identité, le responsable et la scolarité (S3-07). --}}
                    @php
                        $premierResponsable = $responsables[0] ?? [];
                        $tuteurChoisi = $eleveChoisi?->tuteurs->first();
                    @endphp
                    <div class="flex justify-between gap-3 lg:hidden"><dt class="text-texte-2">Naissance</dt><dd class="text-right">@if ($eleveChoisi){{ $eleveChoisi->sexe === 'F' ? 'Fille, née' : 'Garçon, né' }} le {{ $eleveChoisi->date_naissance->format('d/m/Y') }}@elseif ($sexe !== '' && $dateNaissance !== ''){{ $sexe === 'F' ? 'Fille, née' : 'Garçon, né' }} le {{ \Carbon\CarbonImmutable::parse($dateNaissance)->format('d/m/Y') }}@else — @endif</dd></div>
                    <div class="flex justify-between gap-3 lg:hidden"><dt class="text-texte-2">Responsable</dt><dd class="text-right">@if ($tuteurChoisi){{ $tuteurChoisi->nomComplet() }}<span class="block tabular-nums text-texte-2">{{ Telephone::formater($tuteurChoisi->telephone) }}</span>@elseif (trim(($premierResponsable['nom'] ?? '').($premierResponsable['prenoms'] ?? '')) !== ''){{ mb_strtoupper($premierResponsable['nom']) }} {{ $premierResponsable['prenoms'] }}<span class="block tabular-nums text-texte-2">{{ $premierResponsable['telephone'] }}</span>@else — @endif</dd></div>
                    <div class="flex justify-between gap-3 lg:hidden"><dt class="text-texte-2">Inscription</dt><dd class="text-right">{{ \App\Domaine\Eleves\Enums\TypeInscription::tryFrom($type)?->libelle() }}<span class="block text-texte-2">{{ $statut === 'affecte' ? 'Affecté' : 'Non affecté' }} · {{ \App\Domaine\Eleves\Enums\Regime::tryFrom($regime)?->libelle() }}</span></dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-texte-2">Classe</dt><dd class="text-right font-medium">{{ $classe?->nom ?? '—' }}</dd></div>
                    @if ($classe)
                        <div class="flex justify-between gap-3"><dt class="text-texte-2">Effectif après</dt><dd class="text-right tabular-nums">{{ $classe->effectif + 1 }} / {{ $classe->capacite }}</dd></div>
                    @endif
                </dl>
                @include('livewire.inscriptions._frais', ['cle' => 'recapitulatif'])
                <x-ui.bouton type="submit" form="form-inscription" chargement="inscrire" class="w-full">Inscrire</x-ui.bouton>
                </div>
            </aside>
        </form>
    @endif
</div>
