{{-- Champs d'un campus (trait GereLesCampus) : Paramètres › Établissement et page « Campus ».
     $creation : le code se saisit et le démarrage pilote se choisit à la création seulement. --}}
@if ($creation)
    <x-ui.champ libelle="Code" nom="form.code" wire:model="form.code" aide="Court et unique, par exemple LYC. Il ne change plus ensuite." />
@else
    @error('form.code')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
@endif
<x-ui.champ libelle="Nom" nom="form.nom" wire:model="form.nom" />
<div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
    <x-ui.champ libelle="Sigle" nom="form.sigle" wire:model="form.sigle" facultatif />
    <x-ui.selecteur libelle="Type" nom="form.type" wire:model="form.type">
        @foreach ($types as $valeur => $libelle)<option value="{{ $valeur }}">{{ $libelle }}</option>@endforeach
    </x-ui.selecteur>
</div>
<div class="grid grid-cols-[minmax(0,2fr)_minmax(0,1fr)] gap-4 max-sm:grid-cols-1">
    <x-ui.champ libelle="Adresse" nom="form.adresse" wire:model="form.adresse" facultatif />
    <x-ui.champ libelle="Ville" nom="form.ville" wire:model="form.ville" facultatif placeholder="Ex. : Abidjan" aide="Imprimée dans « Fait à …, le … »." />
</div>
<div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
    <x-ui.champ libelle="Téléphone" nom="form.telephone" wire:model="form.telephone" facultatif inputmode="tel" />
    <x-ui.champ libelle="E-mail" nom="form.email" type="email" wire:model="form.email" facultatif />
</div>
<x-ui.champ libelle="Numéro d'autorisation" nom="form.numero_autorisation" wire:model="form.numero_autorisation" facultatif />
<div class="flex min-w-0 flex-col gap-1.5">
    <label for="champ-form-reglement_interieur" class="text-sm font-semibold text-texte">Règlement intérieur <span class="font-normal text-texte-2">(facultatif)</span></label>
    <textarea id="champ-form-reglement_interieur" wire:model="form.reglement_interieur" rows="8" maxlength="10000" aria-describedby="reglement-interieur-aide" class="w-full rounded-champ border border-trait-fort bg-white px-3 py-2 text-courant text-texte focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
    <p id="reglement-interieur-aide" class="text-sm text-texte-2">Imprimé dans le carnet de correspondance. 10 000 caractères au maximum.</p>
    @error('form.reglement_interieur')<p class="text-sm text-erreur">{{ $message }}</p>@enderror
</div>
<div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
    <x-ui.champ libelle="Signataire" nom="form.signataire_nom" wire:model="form.signataire_nom" facultatif />
    <x-ui.champ libelle="Titre du signataire" nom="form.signataire_titre" wire:model="form.signataire_titre" facultatif placeholder="Ex. : Le Proviseur" />
</div>
@if ($creation)
    <label class="flex min-h-11 items-start gap-2.5 text-courant">
        <input type="checkbox" wire:model="demarragePilote" class="mt-0.5 size-[18px] accent-encre-600">
        <span>Démarrage pilote : seulement Élèves et inscriptions, Frais et caisse, Notes et bulletins, Absences et appel.
            <span class="block text-sm text-texte-2">Les autres modules s’activent ensuite dans Paramètres › Modules.</span></span>
    </label>
@endif
