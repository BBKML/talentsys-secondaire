<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Paramètres" />
    <x-parametres.onglets />

    <x-ui.panneau titre="Types d’évaluation">
        <x-slot:actions>
            <x-ui.bouton variante="secondaire" icone="plus" wire:click="editer">Nouveau type</x-ui.bouton>
        </x-slot:actions>
        <p class="px-5 text-sm text-texte-2">Le poids compte dans la moyenne d’une matière. Les valeurs proposées (interrogations 1, devoirs 2, composition 2) seront confirmées sur vos bulletins réels.</p>
        <div class="overflow-x-auto">
            <table class="tableau">
                <thead><tr><th>Type</th><th class="text-right">Poids</th><th>État</th><th class="w-px"></th></tr></thead>
                <tbody>
                    @foreach ($types as $type)
                        <tr wire:key="type-eval-{{ $type->id }}" class="{{ $type->actif ? '' : 'text-texte-3' }}">
                            <td class="font-medium">{{ $type->libelle }}</td>
                            <td class="text-right tabular-nums">{{ \App\Domaine\Socle\Support\Nombre::decimal($type->poids_defaut) }}</td>
                            <td>{{ $type->actif ? 'Actif' : 'Désactivé' }}</td>
                            <td><x-ui.bouton variante="discret" wire:click="editer({{ $type->id }})">Modifier</x-ui.bouton></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-ui.panneau>

    <form wire:submit="enregistrerReglages" class="flex flex-col gap-6">
        <x-ui.panneau titre="Saisie et calcul des notes">
            <p class="px-5 text-sm text-texte-2">Les moyennes des relevés, du conseil de classe et des bulletins suivent ces réglages. Arrondi et moyenne générale sont réglés comme le bulletin officiel ivoirien.</p>
            <div class="grid gap-5 px-5 pt-3 pb-5 sm:grid-cols-2">
                <x-ui.selecteur libelle="Une note se saisit au" nom="pas" wire:model="pas" aide="12,25 accepté au quart de point ; 12,3 refusé.">
                    <option value="0.25">quart de point près</option>
                    <option value="0.5">demi-point près</option>
                    <option value="1">point près</option>
                </x-ui.selecteur>
                <x-ui.selecteur libelle="Moyenne d’une matière" nom="methode" wire:model="methode" aide="Les notes sont d’abord ramenées sur 20.">
                    <option value="par_type">moyenne de chaque type, puis moyenne des types selon leur poids</option>
                    <option value="directe">chaque note selon le poids de son type</option>
                </x-ui.selecteur>
                <x-ui.selecteur libelle="Élève absent à une évaluation (a)" nom="absence" wire:model="absence" aide="L’absent justifié (aj) et le dispensé (d) ne comptent jamais.">
                    <option value="zero">la note compte 0</option>
                    <option value="exclue">l’évaluation ne compte pas pour lui</option>
                </x-ui.selecteur>
                <x-ui.selecteur libelle="Moyennes imprimées avec" nom="decimales" wire:model="decimales" aide="Le rang suit la valeur imprimée.">
                    <option value="2">2 décimales (12,45)</option>
                    <option value="1">1 décimale (12,4)</option>
                </x-ui.selecteur>
                <x-ui.selecteur libelle="Arrondi des moyennes imprimées" nom="arrondi" wire:model="arrondi" aide="Le bulletin officiel arrondit par défaut.">
                    <option value="defaut">par défaut : 10,938 s’imprime 10,93</option>
                    <option value="plus_proche">au plus proche : 10,938 s’imprime 10,94</option>
                </x-ui.selecteur>
                <x-ui.selecteur libelle="Moyenne générale calculée sur" nom="generale" wire:model="generale" aide="Vaut aussi pour les points, les bilans de groupe, la moyenne annuelle et les statistiques.">
                    <option value="imprimees">les moyennes de matière imprimées (comme le bulletin officiel)</option>
                    <option value="exactes">les moyennes de matière exactes, avant arrondi</option>
                </x-ui.selecteur>
            </div>
        </x-ui.panneau>

        <x-ui.panneau titre="Conseil de classe et bulletins">
            <div class="grid gap-5 px-5 pt-1 pb-5 sm:grid-cols-2">
                <x-ui.champ libelle="Classé à partir de (% des coefficients notés)" nom="seuil" inputmode="decimal" wire:model="seuil" aide="En dessous, l’élève est « non classé »." />
                <x-ui.selecteur libelle="Matière facultative" nom="facultative" wire:model="facultative">
                    <option value="bonus">seuls les points au-dessus de 10 s’ajoutent</option>
                    <option value="normale">comptée comme les autres matières</option>
                </x-ui.selecteur>
                <div class="grid grid-cols-3 gap-3 sm:col-span-2">
                    <x-ui.champ libelle="Tableau d’honneur dès" nom="tableauHonneur" inputmode="decimal" wire:model="tableauHonneur" />
                    <x-ui.champ libelle="Encouragements dès" nom="encouragements" inputmode="decimal" wire:model="encouragements" />
                    <x-ui.champ libelle="Félicitations dès" nom="felicitations" inputmode="decimal" wire:model="felicitations" />
                </div>
                <div class="grid grid-cols-2 gap-3 sm:col-span-2">
                    <x-ui.champ libelle="Avertissement de travail sous" nom="avertissement" inputmode="decimal" wire:model="avertissement" aide="Proposé au conseil, qui décide." />
                    <x-ui.champ libelle="Blâme de travail sous" nom="blame" inputmode="decimal" wire:model="blame" />
                </div>
                <label class="flex items-center gap-2.5 text-courant"><input type="checkbox" wire:model="rangMatiere" class="size-[18px] accent-encre-600"> Afficher le rang par matière sur le bulletin</label>
                <label class="flex items-center gap-2.5 text-courant"><input type="checkbox" wire:model="professeurs" class="size-[18px] accent-encre-600"> Bulletin : nom du professeur de chaque matière</label>
                <div class="sm:col-span-2">
                    <x-ui.champ libelle="Texte en pied de bulletin" nom="pied" wire:model="pied" facultatif aide="Par exemple : « Il n’est pas délivré de duplicata. »" />
                </div>
            </div>
        </x-ui.panneau>

        <x-ui.panneau titre="Fin d’année">
            <div class="grid gap-5 px-5 pt-1 pb-5 sm:grid-cols-2">
                <x-ui.selecteur libelle="Moyenne annuelle" nom="annuelle" wire:model="annuelle" aide="Chaque période compte selon son poids (Paramètres › Années scolaires).">
                    <option value="periodes">moyenne des moyennes générales des périodes</option>
                    <option value="matieres">moyenne annuelle de chaque matière, puis moyenne générale</option>
                </x-ui.selecteur>
                <x-ui.champ libelle="Admis à partir de (moyenne annuelle)" nom="admission" inputmode="decimal" wire:model="admission" aide="En 3e et en Terminale, le passage dépend de l’examen." />
                <x-ui.champ libelle="Exclusion proposée sous" nom="exclusion" inputmode="decimal" wire:model="exclusion" facultatif aide="Vide : l’exclusion n’est jamais proposée. Le conseil décide toujours." />
                <x-ui.selecteur libelle="Redoublements permis par cycle" nom="redoublements" wire:model="redoublements" aide="Au-delà, l’exclusion est proposée.">
                    <option value="0">aucun</option>
                    <option value="1">un</option>
                    <option value="2">deux</option>
                </x-ui.selecteur>
                <label class="flex items-start gap-2.5 text-courant sm:col-span-2"><input type="checkbox" wire:model="retenue" class="mt-0.5 size-[18px] accent-encre-600"> <span>Retenir le bulletin d’un élève qui a un solde échu : il n’est ni imprimé ni publié avant règlement ; ses notes restent consultables.</span></label>
            </div>
        </x-ui.panneau>

        <div class="flex flex-col gap-3">
            @error('reglages')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
            <div><x-ui.bouton type="submit" chargement="enregistrerReglages">Enregistrer les réglages</x-ui.bouton></div>
        </div>
    </form>

    <x-ui.panneau titre="Banque d’appréciations">
        <x-slot:actions>
            <x-ui.bouton variante="secondaire" icone="plus" wire:click="editerPhrase">Nouvelle phrase</x-ui.bouton>
        </x-slot:actions>
        <p class="px-5 text-sm text-texte-2">Phrases suggérées selon la moyenne : pour une matière (enseignants) ou pour le conseil de classe.</p>
        <div class="overflow-x-auto">
            <table class="tableau">
                <thead><tr><th>Phrase</th><th>Pour</th><th class="text-right">Moyenne</th><th>État</th><th class="w-px"></th></tr></thead>
                <tbody>
                    @foreach ($phrases as $ligne)
                        <tr wire:key="phrase-{{ $ligne->id }}" class="{{ $ligne->actif ? '' : 'text-texte-3' }}">
                            <td>{{ $ligne->texte }}</td>
                            <td>{{ $ligne->portee === 'conseil' ? 'Conseil' : 'Matière' }}</td>
                            <td class="text-right whitespace-nowrap tabular-nums">
                                @if ($ligne->moyenne_min !== null && $ligne->moyenne_max !== null)
                                    {{ \App\Domaine\Socle\Support\Nombre::decimal($ligne->moyenne_min) }} à {{ \App\Domaine\Socle\Support\Nombre::decimal($ligne->moyenne_max) }}
                                @elseif ($ligne->moyenne_min !== null)
                                    dès {{ \App\Domaine\Socle\Support\Nombre::decimal($ligne->moyenne_min) }}
                                @elseif ($ligne->moyenne_max !== null)
                                    jusqu’à {{ \App\Domaine\Socle\Support\Nombre::decimal($ligne->moyenne_max) }}
                                @else
                                    toutes
                                @endif
                            </td>
                            <td>{{ $ligne->actif ? 'Active' : 'Désactivée' }}</td>
                            <td><x-ui.bouton variante="discret" wire:click="editerPhrase({{ $ligne->id }})">Modifier</x-ui.bouton></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-ui.panneau>

    <x-ui.panneau titre="Mesures du conseil de classe">
        <x-slot:actions>
            <x-ui.bouton variante="secondaire" icone="plus" wire:click="editerMesure">Nouvelle mesure</x-ui.bouton>
        </x-slot:actions>
        <p class="px-5 text-sm text-texte-2">En plus des mentions du bulletin (tableau d’honneur, encouragements, félicitations, avertissements et blâmes, réglés plus haut), le conseil peut décider ces mesures pour un élève. Une mesure « visible des parents » s’affiche sur leur portail ; les autres restent internes.</p>
        <div class="overflow-x-auto">
            <table class="tableau">
                <thead><tr><th>Mesure</th><th>Famille</th><th>Parents</th><th>État</th><th class="w-px"></th></tr></thead>
                <tbody>
                    @foreach ($mesures as $ligne)
                        <tr wire:key="mesure-{{ $ligne->id }}" class="{{ $ligne->actif ? '' : 'text-texte-3' }}">
                            <td>{{ $ligne->libelle }}</td>
                            <td>{{ $ligne->categorie->libelle() }}</td>
                            <td>{{ $ligne->visible_parents ? 'Visible' : 'Interne' }}</td>
                            <td>{{ $ligne->actif ? 'Active' : 'Désactivée' }}</td>
                            <td><x-ui.bouton variante="discret" wire:click="editerMesure({{ $ligne->id }})">Modifier</x-ui.bouton></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-ui.panneau>

    @if ($panneau === 'type')
        <x-ui.panneau-lateral :titre="$editeId ? 'Modifier le type d’évaluation' : 'Nouveau type d’évaluation'">
            <form id="form-type-eval" wire:submit="enregistrer" class="flex flex-col gap-5">
                @error('champs')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.champ libelle="Libellé" nom="champs.libelle" wire:model="champs.libelle" />
                <x-ui.champ libelle="Poids" nom="champs.poids_defaut" inputmode="decimal" wire:model="champs.poids_defaut" />
                <label class="flex items-center gap-2.5 text-courant"><input type="checkbox" wire:model="champs.actif" class="size-[18px] accent-encre-600"> Actif</label>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-type-eval" chargement="enregistrer">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @elseif ($panneau === 'mesure')
        <x-ui.panneau-lateral :titre="$editeId ? 'Modifier la mesure' : 'Nouvelle mesure'">
            <form id="form-mesure" wire:submit="enregistrerMesure" class="flex flex-col gap-5">
                @error('mesure')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.champ libelle="Libellé" nom="mesure.libelle" wire:model="mesure.libelle" />
                <x-ui.selecteur libelle="Famille" nom="mesure.categorie" wire:model="mesure.categorie">
                    @foreach ($categories as $categorie)<option value="{{ $categorie->value }}">{{ $categorie->libelle() }}</option>@endforeach
                </x-ui.selecteur>
                <label class="flex items-center gap-2.5 text-courant"><input type="checkbox" wire:model="mesure.visible_parents" class="size-[18px] accent-encre-600"> Visible des parents (par défaut)</label>
                <label class="flex items-center gap-2.5 text-courant"><input type="checkbox" wire:model="mesure.actif" class="size-[18px] accent-encre-600"> Active</label>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-mesure" chargement="enregistrerMesure">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @elseif ($panneau === 'phrase')
        <x-ui.panneau-lateral :titre="$editeId ? 'Modifier la phrase' : 'Nouvelle phrase'">
            <form id="form-phrase" wire:submit="enregistrerPhrase" class="flex flex-col gap-5">
                @error('phrase')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.champ libelle="Phrase" nom="phrase.texte" wire:model="phrase.texte" />
                <x-ui.selecteur libelle="Pour" nom="phrase.portee" wire:model="phrase.portee">
                    <option value="matiere">une matière (enseignant)</option>
                    <option value="conseil">le conseil de classe</option>
                </x-ui.selecteur>
                <div class="grid grid-cols-2 gap-4">
                    <x-ui.champ libelle="Moyenne dès" nom="phrase.moyenne_min" inputmode="decimal" wire:model="phrase.moyenne_min" facultatif />
                    <x-ui.champ libelle="Jusqu’à" nom="phrase.moyenne_max" inputmode="decimal" wire:model="phrase.moyenne_max" facultatif />
                </div>
                <label class="flex items-center gap-2.5 text-courant"><input type="checkbox" wire:model="phrase.actif" class="size-[18px] accent-encre-600"> Active</label>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-phrase" chargement="enregistrerPhrase">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
