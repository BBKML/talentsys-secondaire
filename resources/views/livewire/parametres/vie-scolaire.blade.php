<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Paramètres" />
    <x-parametres.cadre>

    <form wire:submit="enregistrer" class="flex flex-col gap-6">
        <x-ui.panneau titre="L’appel">
            <div class="flex flex-col gap-4 px-5 pt-1 pb-5">
                <div class="max-w-xs">
                    <x-ui.selecteur libelle="Mode d’appel" nom="modeAppel" wire:model.live="modeAppel">
                        <option value="demi_journee">Par demi-journée</option>
                        <option value="seance">Par séance</option>
                    </x-ui.selecteur>
                </div>
                @if ($modeAppel === 'seance')
                    <p class="max-w-2xl text-courant text-texte-2">Chaque enseignant fait l’appel à son cours. Si l’emploi du temps est publié, il donne l’heure et la durée du cours. Sinon, l’enseignant les indique en faisant l’appel : 1, 2, 3 ou 4 heures de cours.</p>
                    @include('livewire.parametres.partiels.heure-de-cours')
                @else
                    <p class="max-w-2xl text-courant text-texte-2">L’appel se fait une fois le matin et une fois l’après-midi, souvent par l’éducateur. Les durées disent combien d’heures compter à un élève absent.</p>
                    @include('livewire.parametres.partiels.horaires-journee')
                @endif
                <div class="max-w-xs"><x-ui.champ libelle="Appel en retard : jours accordés à l’enseignant" nom="joursAppelRetard" type="number" min="0" max="30" wire:model="joursAppelRetard" aide="Pour recopier une liste d’appel papier (coupure, pas de connexion). 0 : le jour même seulement. La vie scolaire, elle, saisit à toute date." /></div>
                <fieldset class="flex flex-col gap-2" data-cases>
                    <legend class="mb-1 text-sm font-semibold text-texte">Jours de classe</legend>
                    <x-ui.tout-cocher :nombre="count($nomsJours)" class="-ml-1.5 self-start" />
                    <div class="flex flex-wrap gap-x-5 gap-y-2">
                        @foreach ($nomsJours as $valeur => $nom)
                            <label class="flex items-center gap-2 text-courant"><input type="checkbox" value="{{ $valeur }}" wire:model="jours" class="size-[18px] accent-encre-600"> {{ $nom }}</label>
                        @endforeach
                    </div>
                    @error('jours') <p class="text-sm text-erreur">{{ $message }}</p> @enderror
                </fieldset>
            </div>
        </x-ui.panneau>
        <x-ui.panneau titre="Autres horaires">
            <div class="flex flex-col gap-4 px-5 pt-1 pb-5">
                @if ($modeAppel === 'seance')
                    <p class="max-w-2xl text-courant text-texte-2">Ces horaires ne changent pas les heures comptées à l’appel. Ils servent aux retards à l’entrée et aux élèves que l’infirmerie renvoie chez eux.</p>
                    @include('livewire.parametres.partiels.horaires-journee')
                @else
                    <p class="max-w-2xl text-courant text-texte-2">Cette durée ne sert pas à l’appel par demi-journée. Elle est proposée dans le cahier de textes et pour les rattrapages des enseignants.</p>
                    @include('livewire.parametres.partiels.heure-de-cours')
                @endif
            </div>
        </x-ui.panneau>
        <x-ui.panneau titre="Retards">
            <div class="flex flex-col gap-4 px-5 pt-1 pb-5">
                <p class="text-courant text-texte-2">Au-delà de ce seuil, un retard compte comme une absence sur le bulletin.</p>
                <div class="max-w-[260px]"><x-ui.champ libelle="Long retard au-delà de (minutes)" nom="retardAbsence" type="number" min="1" max="240" wire:model="retardAbsence" /></div>
            </div>
        </x-ui.panneau>
        <x-ui.panneau titre="Élèves à risque">
            <div class="flex flex-col gap-4 px-5 pt-1 pb-5">
                <p class="text-courant text-texte-2">Un élève apparaît dans « Discipline › Élèves à risque » dès qu’il atteint l’un de ces seuils depuis la rentrée. À 0, le critère est ignoré.</p>
                <div class="grid max-w-2xl grid-cols-3 gap-4 max-sm:grid-cols-1">
                    <x-ui.champ libelle="Heures d’absence non justifiée" nom="risqueHeures" type="number" min="0" wire:model="risqueHeures" />
                    <x-ui.champ libelle="Retards" nom="risqueRetards" type="number" min="0" wire:model="risqueRetards" />
                    <x-ui.champ libelle="Sanctions" nom="risqueSanctions" type="number" min="0" wire:model="risqueSanctions" />
                </div>
            </div>
        </x-ui.panneau>
        <x-ui.panneau titre="Messages d’absence aux parents">
            <div class="flex flex-col gap-4 px-5 pt-1 pb-5">
                <p class="text-courant text-texte-2">Un seul e-mail par enfant et par jour, au contact prioritaire qui a une adresse.</p>
                <div class="grid max-w-2xl grid-cols-2 gap-4 max-sm:grid-cols-1">
                    <x-ui.selecteur libelle="Envoi" nom="avisAbsence" wire:model="avisAbsence">
                        <option value="desactive">Désactivé (prévenir depuis la vue du jour)</option>
                        <option value="immediat">Dès la validation de l’appel</option>
                        <option value="recapitulatif">Un récapitulatif chaque jour</option>
                    </x-ui.selecteur>
                    <x-ui.champ libelle="Heure du récapitulatif" nom="heureRecapitulatif" type="time" wire:model="heureRecapitulatif" />
                </div>
            </div>
        </x-ui.panneau>
        <div><x-ui.bouton type="submit" chargement="enregistrer">Enregistrer</x-ui.bouton></div>
    </form>

    {{-- ELV-15 : rôles que les élèves peuvent tenir dans leur classe (commun à tout le groupe). --}}
    <x-ui.panneau titre="Rôles d’élèves dans la classe" class="overflow-hidden">
        <p class="px-5 pb-3 text-courant text-texte-2">Désignés par le censeur, le professeur principal ou l’éducateur dans « Responsables de classe ». Un rôle « unique » n’a qu’un titulaire par classe.</p>
        <div class="overflow-x-auto">
            <table class="tableau">
                <thead><tr><th>Rôle</th><th>Titulaire</th><th>État</th><th class="text-right"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                    @foreach ($rolesEleve as $role)
                        <tr wire:key="role-eleve-{{ $role->id }}">
                            <td class="font-semibold">{{ $role->libelle }}</td>
                            <td class="text-sm">{{ $role->un_par_classe ? 'Unique' : 'Plusieurs possibles' }}</td>
                            <td><x-ui.etiquette :ton="$role->actif ? 'succes' : 'neutre'">{{ $role->actif ? 'Proposé' : 'Retiré' }}</x-ui.etiquette></td>
                            <td class="text-right"><x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="basculerRole({{ $role->id }})">{{ $role->actif ? 'Retirer' : 'Proposer de nouveau' }}</x-ui.bouton></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <form wire:submit="ajouterRole" class="flex flex-wrap items-end gap-4 border-t border-trait px-5 py-4">
            <div class="w-72"><x-ui.champ libelle="Nouveau rôle" nom="nouveauRole" wire:model="nouveauRole" placeholder="Ex. : Responsable de la propreté" /></div>
            <label class="flex h-10 items-center gap-2 text-courant"><input type="checkbox" wire:model="nouveauRoleUnique" class="size-[18px] accent-encre-600"> Un seul par classe</label>
            <x-ui.bouton type="submit" variante="secondaire" chargement="ajouterRole">Ajouter le rôle</x-ui.bouton>
        </form>
    </x-ui.panneau>
    </x-parametres.cadre>
</div>
