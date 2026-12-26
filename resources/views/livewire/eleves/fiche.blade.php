@php
    use App\Domaine\Comptes\Support\Telephone;
    use App\Domaine\Socle\Support\Montant;
    use Illuminate\Support\Str;
    $sections = ['scolarite' => 'Scolarité', 'responsables' => 'Responsables', 'documents' => 'Documents', 'historique' => 'Parcours'];
    if (auth()->user()->can('finances.voir') || auth()->user()->can('finances.voir_solde')) {
        $sections['finances'] = 'Finances';
    }
    if (auth()->user()->can('absences.voir')) {
        $sections['assiduite'] = 'Assiduité';
    }
    if (auth()->user()->can('sanctions.voir')) {
        $sections['discipline'] = 'Discipline';
    }
    $feminin = $eleve->sexe === 'F';
@endphp
<div class="flex flex-col gap-6">
    {{-- En-tête (ELV-01) : retour à la liste, identité, situation et actions. --}}
    <a href="{{ route('eleves') }}" wire:navigate class="-mb-2 inline-flex w-fit items-center gap-1 text-courant font-medium text-encre-700 hover:underline">
        <x-ui.icone nom="chevron-droite" taille="size-4" class="rotate-180" />Élèves
    </a>
    <div class="flex flex-wrap items-start gap-5 rounded-panneau border border-trait bg-white p-5 shadow-pose">
        <button type="button" @can('eleves.modifier') wire:click="ouvrirPhoto" @endcan
            class="group relative flex h-[112px] w-[90px] shrink-0 items-center justify-center overflow-hidden rounded-panneau border border-trait bg-encre-50"
            aria-label="{{ $eleve->photo_chemin ? 'Photo de l’élève' : 'Ajouter une photo' }}">
            {{-- Photo officielle, sinon la photo de profil choisie par l'élève (jamais sur les documents). --}}
            @if ($eleve->adressePhoto())
                <img src="{{ $eleve->adressePhoto() }}" alt="" class="size-full object-cover">
            @else
                <span class="text-chiffre font-semibold text-encre-700">{{ $eleve->initiales() }}</span>
            @endif
            @can('eleves.modifier')
                <span class="absolute inset-x-0 bottom-0 bg-texte/60 py-1 text-center text-sm text-white opacity-0 transition-opacity group-hover:opacity-100">Photo</span>
            @endcan
        </button>
        <div class="flex min-w-0 flex-[1_1_280px] flex-col gap-1.5">
            <h1 class="text-titre leading-9 font-semibold tracking-[-0.01em]">{{ $eleve->nom }} {{ $eleve->prenoms }}</h1>
            <p class="text-courant text-texte-2 tabular-nums">
                Matricule {{ $eleve->matricule }}
                @can('eleves.corriger_matricule')<button type="button" wire:click="editerMatricule" class="ml-1 text-sm font-semibold text-encre-700">Corriger</button>@endcan
                · {{ $feminin ? 'Née' : 'Né' }} le {{ $eleve->date_naissance->format('d/m/Y') }} ({{ $eleve->age() }} ans)
            </p>
            <div class="flex flex-wrap items-center gap-2 pt-1">
                @if ($inscription)
                    <x-ui.etiquette ton="info">{{ $inscription->classe->nom }} · {{ $inscription->anneeScolaire->libelle }}</x-ui.etiquette>
                    <x-ui.etiquette>{{ $inscription->statut_affectation->libelle() }}</x-ui.etiquette>
                    @if ($inscription->redoublant)<x-ui.etiquette>Redoublant{{ $feminin ? 'e' : '' }}</x-ui.etiquette>@endif
                    @if ($inscription->etat->value === 'partie')<x-ui.etiquette ton="erreur">Parti{{ $feminin ? 'e' : '' }}</x-ui.etiquette>@endif
                    @if ($resteFraisInscription > 0)
                        <x-ui.etiquette ton="attention" title="Le frais d’inscription n’est pas entièrement payé : pas de certificat de scolarité ni de carte scolaire d’ici là.">Inscription non confirmée · reste {{ \App\Domaine\Socle\Support\Montant::formater($resteFraisInscription) }}</x-ui.etiquette>
                    @endif
                    @if ($inscription->dossier_complet)
                        <x-ui.etiquette ton="succes">Dossier complet</x-ui.etiquette>
                    @else
                        <x-ui.etiquette ton="attention">Dossier incomplet</x-ui.etiquette>
                    @endif
                @endif
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @can('eleves.modifier')
                <x-ui.bouton variante="secondaire" icone="crayon" wire:click="editerIdentite">Modifier l'identité</x-ui.bouton>
            @endcan
            @canany(['mots-parents.creer', 'eleves.donnees_personnelles'])
                <x-ui.menu libelle="Plus">
                    @can('mots-parents.creer')
                        <x-ui.menu-lien :href="route('eleves.carnet', $eleve->id)" icone="courrier" wire:navigate>Carnet de correspondance</x-ui.menu-lien>
                    @endcan
                    @can('eleves.donnees_personnelles')
                        <x-ui.menu-lien :href="route('eleves.donnees-personnelles', $eleve->id)" icone="document" target="_blank">Données personnelles (PDF)</x-ui.menu-lien>
                    @endcan
                </x-ui.menu>
            @endcanany
        </div>
    </div>

    @error('fiche')
        @unless ($panneau)<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@endunless
    @enderror

    <nav aria-label="Sections de la fiche" class="-mx-4 flex gap-1 overflow-x-auto border-b border-trait px-4 [scrollbar-width:none] md:mx-0 md:px-0">
        @foreach ($sections as $cle => $libelle)
            <button type="button" wire:click="$set('section', '{{ $cle }}')" @if ($section === $cle) aria-current="page" @endif
                class="-mb-px shrink-0 border-b-2 px-3 py-2.5 text-courant whitespace-nowrap transition-colors {{ $section === $cle ? 'border-encre-600 font-semibold text-encre-700' : 'border-transparent font-medium text-texte-2 hover:text-texte' }}">{{ $libelle }}</button>
        @endforeach
    </nav>

    @if ($section === 'scolarite')
        <div class="flex flex-wrap items-start gap-6">
            <x-ui.panneau :titre="$inscription ? 'Inscription '.$inscription->anneeScolaire->libelle : 'Inscription'" class="min-w-0 flex-[1_1_380px]">
                @if ($inscription && $modifiable)
                    @canany(['inscriptions.modifier', 'inscriptions.changer_serie'])
                        <x-slot:actions>
                            @if ($inscription->etat->value === 'active')
                                @can('inscriptions.modifier')
                                    <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="corrigerInscription">Corriger</x-ui.bouton>
                                    <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ouvrirChangement">Changer de classe</x-ui.bouton>
                                @endcan
                                @if ($inscription->classe->serie_id && ! $serieEnAttente)
                                    @can('inscriptions.changer_serie')
                                        <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ouvrirChangementSerie">Changer de série</x-ui.bouton>
                                    @endcan
                                @endif
                                @can('inscriptions.modifier')
                                    <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ouvrirDepart">Enregistrer un départ</x-ui.bouton>
                                @endcan
                            @else
                                @can('inscriptions.modifier')
                                    <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ouvrirReintegration">Réintégrer</x-ui.bouton>
                                @endcan
                            @endif
                        </x-slot:actions>
                    @endcanany
                @endif
                @if ($serieEnAttente)
                    <x-ui.alerte ton="info" class="mx-5 mb-3">Changement de série demandé : {{ $serieEnAttente->destination->nom }} à partir du {{ $serieEnAttente->date_effet->format('d/m/Y') }}, en attente de la décision du directeur.</x-ui.alerte>
                @endif
                @if ($inscription)
                    <dl class="grid grid-cols-[minmax(0,180px)_minmax(0,1fr)] gap-x-4 gap-y-2.5 px-5 pt-1 pb-5 text-courant">
                        <dt class="text-texte-2">Classe</dt><dd class="font-semibold">{{ $inscription->classe->nom }}@if ($rolesEleve) <span class="font-normal text-texte-2">· {{ implode(', ', $rolesEleve) }}</span>@endif</dd>
                        <dt class="text-texte-2">N° d'inscription</dt><dd class="tabular-nums">{{ $inscription->numero }} · le {{ $inscription->date_inscription->format('d/m/Y') }}</dd>
                        <dt class="text-texte-2">Type</dt><dd>{{ $inscription->type->libelle() }}</dd>
                        <dt class="text-texte-2">Statut</dt><dd>{{ $inscription->statut_affectation->libelle() }}@if ($inscription->ref_decision_affectation) · décision {{ $inscription->ref_decision_affectation }}@endif</dd>
                        <dt class="text-texte-2">Régime</dt><dd>{{ $inscription->regime->libelle() }}</dd>
                        @if ($clubsEleve->isNotEmpty())
                            <dt class="text-texte-2">Clubs</dt><dd>{{ $clubsEleve->pluck('nom')->implode(', ') }}</dd>
                        @endif
                        @if ($pretsEleve->isNotEmpty())
                            <dt class="text-texte-2">Prêts en cours</dt><dd>{{ $pretsEleve->flatMap(fn ($p) => $p->lignes->filter(fn ($l) => $l->enCours() > 0)->map(fn ($l) => $l->enCours().' × '.$l->article->designation().' (retour prévu le '.$p->retour_prevu_le->format('d/m/Y H:i').')'))->implode(', ') }}</dd>
                        @endif
                        @if ($boursesEleve->isNotEmpty())
                            <dt class="text-texte-2">Bourse</dt><dd>{{ $boursesEleve->map(fn ($b) => $b->libelle())->implode(', ') }}</dd>
                        @endif
                        <dt class="text-texte-2">Options</dt><dd>{{ $inscription->options->pluck('libelle')->implode(', ') ?: 'Aucune' }}</dd>
                        @if ($inscription->etat->value === 'partie')
                            <dt class="text-texte-2">Départ</dt>
                            <dd>{{ $inscription->type_depart?->libelle() }} le {{ $inscription->date_depart?->format('d/m/Y') }}@if ($inscription->etablissement_accueil) · vers {{ $inscription->etablissement_accueil }}@endif<span class="block text-sm text-texte-2">{{ $inscription->motif_depart }}</span></dd>
                        @endif
                    </dl>
                @endif
            </x-ui.panneau>

            @if ($inscription)
                <livewire:eleves.dispenses-eleve :inscription="$inscription->id" :key="'dispenses-'.$inscription->id" />
            @endif

            <x-ui.panneau titre="Pièces du dossier" class="min-w-0 flex-[1_1_320px]">
                @if ($pieces->isEmpty())
                    <p class="px-5 pt-1 pb-5 text-sm text-texte-2">Aucune pièce n'est exigée pour cette inscription.</p>
                @else
                    <div data-cases>
                        @if ($modifiable && auth()->user()->can('inscriptions.modifier'))
                            <div class="px-5 pt-1"><x-ui.tout-cocher :nombre="count($pieces)" class="-ml-1.5" /></div>
                        @endif
                        <ul class="flex flex-col px-5 pt-1 pb-4">
                            @foreach ($pieces as $ligne)
                                <li wire:key="piece-{{ $ligne['piece']->id }}" class="flex items-center justify-between gap-3 border-t border-trait-doux py-2.5 first:border-t-0">
                                    <label class="flex items-center gap-2.5 text-courant">
                                        <input type="checkbox" @checked($ligne['fournie']) wire:change="marquerPiece({{ $ligne['piece']->id }}, $event.target.checked)"
                                            @disabled(! $modifiable || ! auth()->user()->can('inscriptions.modifier')) class="size-[18px] accent-encre-600">
                                        {{ $ligne['piece']->libelle }}
                                    </label>
                                    @if ($ligne['fournie'])
                                        <span class="flex items-center gap-3 text-sm text-texte-2 tabular-nums">
                                            reçue le {{ $ligne['fournie']->recue_le->format('d/m/Y') }}
                                            @if ($ligne['fournie']->fichier_chemin)
                                                @can('inscriptions.modifier')
                                                    <a href="{{ route('eleves.piece-recue', $ligne['fournie']->id) }}" target="_blank" class="font-semibold text-encre-700 hover:underline">Voir</a>
                                                @endcan
                                            @endif
                                        </span>
                                    @endif
                                </li>
                                @if ($piecesEnvoyees->has($ligne['piece']->id))
                                    <li wire:key="piece-envoyee-{{ $ligne['piece']->id }}" class="-mt-1 mb-1 flex flex-wrap items-center justify-between gap-x-4 gap-y-2 rounded-champ bg-attention-fond px-3 py-2.5 text-sm">
                                        <span>Envoyée depuis le portail le {{ $piecesEnvoyees[$ligne['piece']->id]->deposee_le->format('d/m/Y à H:i') }} par {{ $piecesEnvoyees[$ligne['piece']->id]->deposant->nomComplet() }}</span>
                                        @can('inscriptions.modifier')
                                            <span class="flex items-center gap-4">
                                                <a href="{{ route('eleves.piece-envoyee', $piecesEnvoyees[$ligne['piece']->id]->id) }}" target="_blank" class="font-semibold text-encre-700 hover:underline">Voir</a>
                                                @if ($modifiable)
                                                    <button type="button" wire:click="accepterPiece({{ $piecesEnvoyees[$ligne['piece']->id]->id }})" class="font-semibold text-succes hover:underline">Accepter</button>
                                                    <button type="button" wire:click="ouvrirRefusPiece({{ $piecesEnvoyees[$ligne['piece']->id]->id }})" class="font-semibold text-erreur hover:underline">Refuser</button>
                                                @endif
                                            </span>
                                        @endcan
                                    </li>
                                @endif
                            @endforeach
                        </ul>
                    </div>
                @endif
            </x-ui.panneau>
        </div>

        <div class="flex flex-wrap items-start gap-6">
            <x-ui.panneau titre="Identité" class="min-w-0 flex-[1_1_380px]">
                <dl class="grid grid-cols-[minmax(0,180px)_minmax(0,1fr)] gap-x-4 gap-y-2.5 px-5 pt-1 pb-5 text-courant">
                    <dt class="text-texte-2">Lieu de naissance</dt><dd>{{ $eleve->lieu_naissance ?? '—' }}</dd>
                    <dt class="text-texte-2">Nationalité</dt><dd>{{ $eleve->nationalite }}</dd>
                    <dt class="text-texte-2">Matricule national</dt><dd class="tabular-nums">{{ $eleve->matricule_national ?? '—' }}</dd>
                    <dt class="text-texte-2">Quartier</dt><dd>{{ $eleve->quartier ?? '—' }}</dd>
                    <dt class="text-texte-2">Droit à l'image</dt><dd>{{ $eleve->droit_image ? 'Accordé' : 'Non accordé' }}</dd>
                </dl>
            </x-ui.panneau>
            @if ($voitSante)
                <x-ui.panneau titre="Santé et urgence" class="min-w-0 flex-[1_1_320px]">
                    <dl class="grid grid-cols-[minmax(0,140px)_minmax(0,1fr)] gap-x-4 gap-y-2.5 px-5 pt-1 pb-5 text-courant">
                        <dt class="text-texte-2">Santé</dt><dd class="whitespace-pre-line">{{ $eleve->sante ?? 'Rien de signalé' }}</dd>
                        <dt class="text-texte-2">En cas d'urgence</dt><dd>{{ $eleve->contact_urgence ?? '—' }}</dd>
                    </dl>
                </x-ui.panneau>
            @endif
        </div>
    @elseif ($section === 'responsables')
        {{-- 25/12/2026 : l'accès de l'élève se gère ici (la page « Comptes du portail » n'existe plus). --}}
        @can('portail.ouvrir')
            <x-ui.panneau titre="Portail de l’élève">
                <div class="flex flex-wrap items-center justify-between gap-3 px-5 pb-4">
                    <div class="flex flex-wrap items-center gap-2 text-courant">
                        <span>Identifiant : <span class="font-semibold tabular-nums">{{ $eleve->matricule }}</span> (matricule)</span>
                        @if ($compteEleve?->actif)
                            <x-ui.etiquette ton="succes">{{ $compteEleve->doit_changer_mdp ? 'Code remis, jamais connecté' : 'Actif' }}</x-ui.etiquette>
                        @elseif ($compteEleve)
                            <x-ui.etiquette>Fermé</x-ui.etiquette>
                        @else
                            <x-ui.etiquette>Pas encore ouvert</x-ui.etiquette>
                        @endif
                    </div>
                    <div class="flex flex-wrap items-center gap-1">
                        @if ($compteEleve?->actif)
                            <x-ui.confirmation titre="Donner un nouveau code ?" confirmer="Afficher le code" action="nouveauCodeEleve">
                                <x-slot:declencheur><x-ui.bouton variante="discret" class="h-8 px-2.5">Nouveau code</x-ui.bouton></x-slot:declencheur>
                                Un nouveau code provisoire s’affichera ici, à remettre à {{ $eleve->prenoms }} ; l’ancien ne fonctionnera plus. Il le changera à la première connexion.
                            </x-ui.confirmation>
                            <x-ui.confirmation titre="Fermer le portail de l’élève ?" confirmer="Fermer le portail" action="fermerPortailEleve" variante="danger">
                                <x-slot:declencheur><x-ui.bouton variante="discret" class="h-8 px-2.5">Fermer le portail</x-ui.bouton></x-slot:declencheur>
                                {{ $eleve->prenoms }} ne pourra plus se connecter ; son compte est gardé et pourra être rouvert.
                            </x-ui.confirmation>
                        @else
                            <x-ui.confirmation titre="Ouvrir le portail de l’élève ?" confirmer="Ouvrir le portail" action="ouvrirPortailEleve">
                                <x-slot:declencheur><x-ui.bouton variante="discret" class="h-8 px-2.5">Ouvrir le portail</x-ui.bouton></x-slot:declencheur>
                                {{ $eleve->prenoms }} verra ses notes, ses bulletins, son emploi du temps et ses devoirs. @if ($compteEleve && ! $compteEleve->doit_changer_mdp)Il a déjà choisi son mot de passe : il le garde.@else Un code provisoire s’affichera ici, à lui remettre.@endif
                            </x-ui.confirmation>
                        @endif
                    </div>
                </div>
            </x-ui.panneau>
        @endcan
        <x-ui.panneau titre="Responsables">
            @can('eleves.modifier')
                <x-slot:actions><x-ui.bouton variante="secondaire" icone="plus" class="h-9" wire:click="ajouterResponsable">Ajouter un responsable</x-ui.bouton></x-slot:actions>
            @endcan
            @if ($codePortail)
                <div class="px-5 pt-3">
                    <x-ui.alerte :ton="$codePortail['echec'] ? 'attention' : 'info'">
                        {{ $codePortail['echec'] ? 'Aucun message n’a pu partir. ' : '' }}Remettez à {{ $codePortail['nom'] }} son identifiant ({{ $codePortail['identifiant'] }}) et son code provisoire : <strong class="font-mono text-intertitre tracking-wider">{{ $codePortail['code'] }}</strong>. Il le changera à la première connexion.
                        <x-ui.bouton variante="discret" class="ml-2 h-8 px-2.5" wire:click="oublierCodePortail">C’est fait</x-ui.bouton>
                    </x-ui.alerte>
                </div>
            @endif
            <ul class="flex flex-col px-5 pb-3">
                @foreach ($responsabilites as $responsabilite)
                    @php
                        $fiche = $responsabilite->tuteur;
                        $freres = $freresEtSoeurs($responsabilite);
                    @endphp
                    <li wire:key="responsable-{{ $responsabilite->id }}" class="flex flex-wrap items-start justify-between gap-4 border-t border-trait-doux py-4 first:border-t-0">
                        <div class="flex min-w-0 flex-col gap-1">
                            <span class="flex items-center gap-2.5 text-courant font-semibold"><x-ui.avatar :utilisateur="$fiche->compte" :personne="$fiche" /><span>{{ $fiche->nomComplet() }} <span class="font-normal text-texte-2">· {{ $responsabilite->lien->libelle() }}</span></span></span>
                            <span class="text-sm tabular-nums">
                                <a href="tel:{{ $fiche->telephone }}" class="text-encre-700 no-underline">{{ Telephone::formater($fiche->telephone) }}</a>
                                @if ($fiche->telephone_2) · <a href="tel:{{ $fiche->telephone_2 }}" class="text-encre-700 no-underline">{{ Telephone::formater($fiche->telephone_2) }}</a>@endif
                                @if ($fiche->email) · {{ $fiche->email }}@endif
                            </span>
                            @if ($fiche->telephone_etat === 'a_verifier')
                                <span class="flex flex-wrap items-center gap-2 text-sm">
                                    <x-ui.etiquette ton="attention">Numéro à vérifier</x-ui.etiquette>
                                    <span class="text-texte-2">aucun SMS automatique tant qu’il n’est pas confirmé</span>
                                    @can('eleves.modifier')
                                        <button type="button" wire:click="confirmerNumero({{ $responsabilite->id }})" class="font-semibold text-encre-700 underline-offset-2 hover:underline">Numéro confirmé</button>
                                    @endcan
                                </span>
                            @endif
                            @if ($fiche->profession)<span class="text-sm text-texte-2">{{ $fiche->profession }}</span>@endif
                            @if ($responsabilite->contact_prioritaire)
                                <x-ui.bouton-whatsapp cas="contact" :id="$eleve->id" compact />
                            @endif
                            <div class="flex flex-wrap gap-1.5 pt-1">
                                @if ($responsabilite->contact_prioritaire)<x-ui.etiquette ton="info">Contact prioritaire</x-ui.etiquette>@endif
                                @if ($responsabilite->responsable_financier)<x-ui.etiquette>Responsable financier</x-ui.etiquette>@endif
                                @if ($responsabilite->recoit_emails)<x-ui.etiquette>Reçoit les e-mails</x-ui.etiquette>@endif
                                @if ($responsabilite->acces_portail)<x-ui.etiquette>Accès au portail</x-ui.etiquette>@endif
                            </div>
                            @if ($freres->isNotEmpty())
                                <span class="pt-1 text-sm text-texte-2">Aussi responsable de :
                                    @foreach ($freres as $frere)
                                        <a href="{{ route('eleves.fiche', $frere->id) }}" wire:navigate class="text-encre-700 no-underline">{{ $frere->prenoms }} {{ $frere->nom }}</a>@if (! $loop->last), @endif
                                    @endforeach
                                </span>
                            @endif
                        </div>
                        <div class="flex flex-wrap items-center gap-1">
                            @can('parents.voir')
                                <x-ui.bouton variante="discret" class="h-8 px-2.5" :href="route('parents', ['fiche' => $responsabilite->tuteur_id, 'enfants' => 'tous'])" wire:navigate>Fiche du parent</x-ui.bouton>
                            @endcan
                            @can('portail.ouvrir')
                                @if ($responsabilite->acces_portail)
                                    @if ($superAdministrateur)
                                        <x-ui.bouton variante="discret" class="h-8 px-2.5" :href="route('portail.apercu', $responsabilite->tuteur_id)">Voir son portail</x-ui.bouton>
                                    @endif
                                    @if (($compteDuNumero = $comptePortail($responsabilite)) && $compteDuNumero->nom_famille)
                                        <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ouvrirRenommer({{ $responsabilite->id }})">Nom du compte</x-ui.bouton>
                                    @endif
                                    <x-ui.confirmation :titre="$fiche->email ? 'Envoyer un nouveau lien ?' : 'Donner un nouveau code ?'" :confirmer="$fiche->email ? 'Envoyer le lien' : 'Afficher le code'" action="renvoyerCodePortail({{ $responsabilite->id }})">
                                        <x-slot:declencheur><x-ui.bouton variante="discret" class="h-8 px-2.5">{{ $fiche->email ? 'Renvoyer le lien' : 'Nouveau code' }}</x-ui.bouton></x-slot:declencheur>
                                        @if ($fiche->email)
                                            Un nouveau lien d’activation part par e-mail à {{ $fiche->email }} ; {{ $fiche->nomComplet() }} y choisira un nouveau mot de passe. L’ancien lien ne fonctionnera plus.
                                        @else
                                            Un nouveau code provisoire s’affichera ici, à remettre à {{ $fiche->nomComplet() }} ; l’ancien ne fonctionnera plus et le compte sera déconnecté de tous les appareils où il est ouvert.
                                        @endif
                                    </x-ui.confirmation>
                                    <x-ui.confirmation titre="Fermer l’accès au portail ?" confirmer="Fermer l’accès" action="fermerPortail({{ $responsabilite->id }})" variante="danger">
                                        <x-slot:declencheur><x-ui.bouton variante="discret" class="h-8 px-2.5">Fermer le portail</x-ui.bouton></x-slot:declencheur>
                                        {{ $fiche->nomComplet() }} ne verra plus {{ $eleve->prenoms }} sur le portail. Sans autre enfant, son compte est désactivé.
                                    </x-ui.confirmation>
                                @else
                                    <x-ui.confirmation titre="Ouvrir l’accès au portail ?" confirmer="Ouvrir l’accès" action="ouvrirPortail({{ $responsabilite->id }})">
                                        <x-slot:declencheur><x-ui.bouton variante="discret" class="h-8 px-2.5">Ouvrir le portail</x-ui.bouton></x-slot:declencheur>
                                        {{ $fiche->nomComplet() }} pourra suivre {{ $eleve->prenoms }} (notes, bulletins, absences{{ $responsabilite->responsable_financier ? ', paiements' : '' }}). @if ($fiche->email)Un lien d’activation part par e-mail à {{ $fiche->email }} : il y choisira son mot de passe, puis se connectera avec cette adresse ou son numéro.@else Sa fiche n’a pas d’adresse e-mail : un code provisoire s’affichera ici, à lui remettre. Son identifiant sera son numéro ({{ Telephone::formater($fiche->telephone) }}).@endif
                                    </x-ui.confirmation>
                                @endif
                            @endcan
                            @can('eleves.modifier')
                                <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="editerResponsable({{ $responsabilite->id }})">Modifier</x-ui.bouton>
                            @endcan
                        </div>
                    </li>
                @endforeach
            </ul>
        </x-ui.panneau>
    @elseif ($section === 'documents')
        @php
            $partie = $inscription?->etat->value === 'partie';
            $delivrables = collect($typesDocument)->reject(fn ($t) => $partie ? in_array($t->value, ['certificat_scolarite', 'carte_scolaire', 'carnet_correspondance'], true) : $t->value === 'certificat_sortie');
            $nouveau = $documentDelivre ? $documents->firstWhere('id', $documentDelivre) : null;
        @endphp
        @if ($nouveau)
            <div class="flex flex-wrap items-center justify-between gap-4 rounded-panneau border border-encre-100 bg-white px-5 py-4">
                <span class="text-courant"><span class="font-semibold">{{ $nouveau->type->libelle() }} n° {{ $nouveau->numero }}</span> prêt à imprimer.</span>
                <x-ui.bouton :href="route('documents.pdf', $nouveau->id)" target="_blank">Ouvrir et imprimer</x-ui.bouton>
            </div>
        @endif
        @can('documents.delivrer')
            @if ($inscription && $modifiable)
                <x-ui.panneau titre="Délivrer un document">
                    <div class="flex flex-wrap gap-2 px-5 pt-1 pb-5">
                        @can('mots-parents.creer')
                            <x-ui.bouton variante="secondaire" :href="route('eleves.carnet', $eleve->id)" wire:navigate>Ouvrir le carnet de correspondance</x-ui.bouton>
                        @endcan
                        @foreach ($delivrables as $typeDocument)
                            <x-ui.bouton variante="secondaire" wire:click="delivrerDocument('{{ $typeDocument->value }}')" chargement="delivrerDocument">{{ $typeDocument->libelle() }}</x-ui.bouton>
                        @endforeach
                    </div>
                </x-ui.panneau>
            @endif
        @endcan
        <x-ui.panneau titre="Documents délivrés">
            @if ($documents->isEmpty())
                <x-ui.etat-vide titre="Aucun document délivré" texte="Chaque document délivré est numéroté, conservé et vérifiable par son code QR." />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Document</th><th>Numéro</th><th>Délivré le</th><th>État</th><th class="w-40"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach ($documents as $document)
                                <tr wire:key="document-{{ $document->id }}" @class(['text-texte-2' => $document->estAnnule()])>
                                    <td class="font-medium">{{ $document->type->libelle() }}</td>
                                    <td class="text-sm tabular-nums">{{ $document->numero }}</td>
                                    <td class="text-sm tabular-nums">{{ $document->delivre_le->format('d/m/Y H:i') }}<span class="block text-texte-2">par {{ $document->auteur->nomComplet() }}</span></td>
                                    <td>@if ($document->estAnnule())<x-ui.etiquette ton="erreur">Annulé</x-ui.etiquette>@else<x-ui.etiquette ton="succes">Valable</x-ui.etiquette>@endif</td>
                                    <td class="text-right whitespace-nowrap">
                                        <x-ui.bouton variante="discret" class="h-8 px-2.5" :href="route('documents.pdf', $document->id)" target="_blank">Ouvrir</x-ui.bouton>
                                        @if ($nouveauCodePossible && $document->type->value === 'fiche_inscription' && ! $document->estAnnule())
                                            @can('documents.delivrer')
                                                <x-ui.confirmation titre="Imprimer la fiche avec un nouveau code ?" confirmer="Imprimer" action="ficheAvecNouveauCode({{ $document->id }})">
                                                    <x-slot:declencheur><x-ui.bouton variante="discret" class="h-8 px-2.5">Avec un nouveau code</x-ui.bouton></x-slot:declencheur>
                                                    {{ $eleve->prenoms }} ne s’est jamais connecté(e) au portail : un nouveau code provisoire s’imprime sur le coupon de cette fiche. L’ancien code ne fonctionnera plus.
                                                </x-ui.confirmation>
                                            @endcan
                                        @endif
                                        @can('documents.annuler')
                                            @unless ($document->estAnnule())
                                                <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="demanderAnnulation({{ $document->id }})">Annuler</x-ui.bouton>
                                            @endunless
                                        @endcan
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>
        @if ($periodesSurDemande->isNotEmpty())
            <x-ui.panneau titre="Bulletin sur demande">
                <p class="px-5 text-sm text-texte-2">Parti(e) avant le conseil de classe, l’élève n’est pas classé(e) ; son bulletin s’édite à la demande avec la mention « Non classé ».</p>
                <div class="flex flex-wrap gap-2 px-5 pt-2 pb-5">
                    @foreach ($periodesSurDemande as $periodeDemande)
                        <x-ui.bouton variante="secondaire" wire:click="bulletinSurDemande({{ $periodeDemande->id }})" chargement="bulletinSurDemande">Bulletin du {{ $periodeDemande->libelle }}</x-ui.bouton>
                    @endforeach
                </div>
            </x-ui.panneau>
        @endif
        @if ($bulletins->isNotEmpty())
            <x-ui.panneau titre="Bulletins">
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Période</th><th>Classe</th><th class="text-right">Moyenne</th><th>Rang</th><th>Version</th><th class="w-24"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach ($bulletins as $bulletin)
                                @php
                                    $contenuBulletin = $bulletin->donnees['contenu'];
                                @endphp
                                <tr wire:key="bulletin-{{ $bulletin->id }}" @class(['text-texte-2' => $bulletin->statut->value === 'remplace'])>
                                    <td class="font-medium">{{ $contenuBulletin['periode'] }} <span class="block text-sm font-normal text-texte-2">{{ $contenuBulletin['annee'] }}</span></td>
                                    <td>{{ $contenuBulletin['classe'] }}</td>
                                    <td class="text-right font-semibold tabular-nums">{{ $contenuBulletin['moyenne'] ?? 'NC' }}</td>
                                    <td>{{ $contenuBulletin['non_classe'] ? 'Non classé' : $contenuBulletin['rang'] }}</td>
                                    <td>
                                        @if ($bulletin->statut->value === 'remplace')
                                            <x-ui.etiquette>Remplacé (v{{ $bulletin->version }})</x-ui.etiquette>
                                        @elseif ($bulletin->version > 1)
                                            <x-ui.etiquette ton="attention">Rectificatif v{{ $bulletin->version }}</x-ui.etiquette>
                                        @else
                                            <x-ui.etiquette ton="succes">Valable</x-ui.etiquette>
                                        @endif
                                    </td>
                                    <td class="text-right"><x-ui.bouton variante="discret" class="h-8 px-2.5" :href="route('bulletins.pdf', $bulletin->id)" target="_blank">Ouvrir</x-ui.bouton></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-ui.panneau>
        @endif
    @elseif ($section === 'finances' && auth()->user()->can('finances.voir'))
        @if ($inscription)
            @livewire(\App\Livewire\Eleves\FinancesEleve::class, ['inscriptionId' => $inscription->id], key('finances-eleve-'.$inscription->id))
        @else
            <x-ui.etat-vide titre="Aucune inscription" texte="Le relevé financier apparaîtra dès que l'élève sera inscrit." />
        @endif
    @elseif ($section === 'assiduite')
        <x-ui.panneau titre="Absences et retards de l’année">
            @if ($assiduite->isEmpty())
                <x-ui.etat-vide titre="Aucune absence" texte="Aucune absence ni aucun retard cette année." />
            @else
                <div x-data="{ choisies: [] }">
                    @can('absences.gerer')
                        <div class="flex items-center justify-between gap-3 px-5 pb-3">
                            <span class="text-sm text-texte-2">Cochez les journées à justifier : toutes leurs absences le seront ensemble.</span>
                            <x-ui.bouton variante="secondaire" x-bind:disabled="choisies.length === 0" x-on:click="$wire.ouvrirJustificationAbsences(choisies)">Justifier</x-ui.bouton>
                        </div>
                    @endcan
                    <div class="overflow-x-auto">
                        <table class="tableau" data-cases>
                            <thead><tr>@can('absences.gerer')<th class="w-px"><x-ui.tout-cocher variante="case" :nombre="$assiduite->filter(fn ($a) => $a->statut->value === 'non_justifiee')->count()" /></th>@endcan<th>Jour</th><th>Quoi</th><th>Durée</th><th>État</th><th>Motif</th></tr></thead>
                            <tbody>
                                @foreach ($assiduite as $absence)
                                    <tr wire:key="assiduite-{{ $absence->id }}">
                                        @can('absences.gerer')
                                            <td>@if ($absence->statut->value === 'non_justifiee')<input type="checkbox" value="{{ $absence->id }}" x-model.number="choisies" class="size-[18px] accent-encre-600" aria-label="Choisir le {{ $absence->date_absence->format('d/m/Y') }}">@endif</td>
                                        @endcan
                                        <td class="whitespace-nowrap tabular-nums">{{ $absence->date_absence->format('d/m/Y') }}</td>
                                        <td>{{ $absence->type->value === 'retard' ? 'Retard' : 'Absence' }} · {{ $absence->appel?->heure_debut ? 'séance de '.substr($absence->appel->heure_debut, 0, 5) : mb_strtolower($absence->demi_journee->libelle()) }}</td>
                                        <td class="tabular-nums">{{ $absence->type->value === 'retard' ? $absence->minutes.' min' : \App\Domaine\VieScolaire\Services\Absences::heures($absence->minutes) }}</td>
                                        <td>
                                            @if ($absence->statut->value === 'justifiee')<x-ui.etiquette ton="succes">Justifiée</x-ui.etiquette>@elseif ($absence->statut->value === 'exclusion')<x-ui.etiquette ton="info">Exclusion</x-ui.etiquette>@else<x-ui.etiquette ton="attention">Non justifiée</x-ui.etiquette>@endif
                                        </td>
                                        <td class="text-sm">
                                            {{ $absence->motif?->libelle }}
                                            @if ($absence->justificatif_chemin)<a href="{{ route('vie-scolaire.justificatif', $absence->id) }}" class="text-encre-700 underline">pièce</a>@endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </x-ui.panneau>
    @elseif ($section === 'discipline')
        <x-ui.panneau titre="Sanctions et conseils de discipline">
            @can('sanctions.prononcer')
                @if ($inscription && $inscription->etat->value === 'active')
                    <x-slot:actions><x-ui.bouton variante="secondaire" :href="route('discipline', ['eleve' => $inscription->id])">Sanction</x-ui.bouton></x-slot:actions>
                @endif
            @endcan
            @if ($discipline->isEmpty())
                <x-ui.etat-vide titre="Aucune sanction" texte="Aucune sanction pour cet élève." />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Faits</th><th>Sanction</th><th>Motif</th><th>État</th><th class="w-px"></th></tr></thead>
                        <tbody>
                            @foreach ($discipline as $sanction)
                                <tr wire:key="sanction-{{ $sanction->id }}">
                                    <td class="whitespace-nowrap tabular-nums">{{ $sanction->date_faits->format('d/m/Y') }}</td>
                                    <td>{{ $sanction->intitule() }}</td>
                                    <td class="text-sm">{{ $sanction->motifDisciplinaire->libelle }}</td>
                                    <td><x-ui.etiquette :ton="$sanction->statut->ton()">{{ $sanction->statut->libelle() }}</x-ui.etiquette></td>
                                    <td>@if ($sanction->statut->value === 'prononcee')<x-ui.bouton variante="discret" class="h-8 px-2.5" :href="route('discipline.courrier', $sanction->id)" target="_blank">Courrier</x-ui.bouton>@endif</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>
    @elseif ($section === 'finances')
        @if ($inscription && $soldeSansDetail)
            @php
                $soldeTotal = $soldeSansDetail['reste'] + $soldeSansDetail['arrieres'];
                $echuTotal = $soldeSansDetail['echu'] + $soldeSansDetail['arrieres'];
            @endphp
            <x-ui.panneau titre="Situation financière">
                <dl class="grid grid-cols-4 gap-4 px-5 pt-1 pb-5 max-lg:grid-cols-2">
                    <div class="flex flex-col gap-1"><dt class="text-sm text-texte-2">Solde restant</dt><dd class="text-valeur leading-7 font-semibold tabular-nums">{{ Montant::formater($soldeTotal) }}</dd></div>
                    <div class="flex flex-col gap-1"><dt class="text-sm text-texte-2">Échu à ce jour</dt><dd class="text-valeur leading-7 font-semibold tabular-nums {{ $echuTotal > 0 ? 'text-attention' : '' }}">{{ Montant::formater($echuTotal) }}</dd></div>
                    <div class="flex flex-col gap-1"><dt class="text-sm text-texte-2">Arriérés antérieurs</dt><dd class="text-valeur leading-7 font-semibold tabular-nums {{ $soldeSansDetail['arrieres'] > 0 ? 'text-attention' : '' }}">{{ Montant::formater($soldeSansDetail['arrieres']) }}</dd></div>
                    <div class="flex flex-col gap-1"><dt class="text-sm text-texte-2">Prochaine échéance</dt><dd class="text-courant font-semibold">{{ $soldeSansDetail['prochaine'] ? Montant::formater($soldeSansDetail['prochaine']->reste()).' · '.$soldeSansDetail['prochaine']->date_limite->format('d/m/Y') : 'Aucune échéance à venir' }}</dd></div>
                </dl>
            </x-ui.panneau>
        @else
            <x-ui.etat-vide titre="Aucune inscription" texte="Le solde apparaîtra dès que l'élève sera inscrit." />
        @endif
    @else
        <x-ui.panneau titre="Parcours scolaire" class="overflow-hidden">
            @can('eleves.modifier')
                <x-slot:actions>
                    <x-ui.bouton variante="discret" class="h-8 px-2.5" icone="plus" wire:click="ouvrirAnterieur">Année avant l'arrivée</x-ui.bouton>
                </x-slot:actions>
            @endcan
            @if ($parcours === [])
                <p class="px-5 pb-5 text-courant text-texte-2">Aucune année pour l'instant.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Année</th><th>Établissement</th><th>Classe</th><th class="text-right">Moyenne</th><th class="text-right">Rang</th><th>Décision</th><th>Examen</th><th class="text-right"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach ($parcours as $ligne)
                                <tr wire:key="parcours-{{ $ligne['annee'] }}">
                                    <td class="tabular-nums">{{ $ligne['annee'] }}</td>
                                    <td>{{ $ligne['etablissement'] }}</td>
                                    <td class="font-medium">{{ $ligne['classe'] }}</td>
                                    <td class="text-right tabular-nums">{{ $ligne['moyenne'] ?? '—' }}</td>
                                    <td class="text-right tabular-nums">{{ $ligne['rang'] ?? '—' }}</td>
                                    <td class="text-sm">{{ $ligne['decision'] ?? '—' }}</td>
                                    <td class="text-sm">{{ $ligne['examen'] ?? '—' }}</td>
                                    <td class="text-right">
                                        @if ($ligne['anterieur'])
                                            @can('eleves.modifier')
                                                <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ouvrirAnterieur({{ $ligne['anterieur']->id }})">Corriger</x-ui.bouton>
                                            @endcan
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="px-5 py-3 text-sm text-texte-2">Années chez nous : bulletins annuels validés. Pour un dossier de transfert, délivrez le « Parcours scolaire » dans Documents.</p>
            @endif
        </x-ui.panneau>

        <x-ui.panneau titre="Scolarité dans l'établissement">
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Année</th><th>Classe</th><th>Type</th><th>Statut</th><th>État</th></tr></thead>
                    <tbody>
                        @foreach ($historique as $ligne)
                            <tr wire:key="historique-{{ $ligne->id }}">
                                <td class="tabular-nums">{{ $ligne->anneeScolaire->libelle }}</td>
                                <td class="font-medium">{{ $ligne->classe->nom }}
                                    @foreach ($ligne->mouvements as $mouvementClasse)
                                        <span class="block text-sm font-normal text-texte-2">{{ $mouvementClasse->origine->nom }} → {{ $mouvementClasse->destination->nom }} le {{ $mouvementClasse->date_effet->format('d/m/Y') }}@if ($mouvementClasse->type === 'serie') (changement de série)@endif</span>
                                    @endforeach
                                </td>
                                <td class="text-sm">{{ $ligne->type->libelle() }}@if ($ligne->redoublant) · redoublant{{ $feminin ? 'e' : '' }} @endif</td>
                                <td class="text-sm">{{ $ligne->statut_affectation->libelle() }}</td>
                                <td>@if ($ligne->etat->value === 'active')<x-ui.etiquette ton="succes">Inscrit{{ $feminin ? 'e' : '' }}</x-ui.etiquette>@else<x-ui.etiquette>Parti{{ $feminin ? 'e' : '' }} le {{ $ligne->date_depart?->format('d/m/Y') }}</x-ui.etiquette>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-ui.panneau>
    @endif

    {{-- Panneaux d'édition --}}
    @if ($panneau === 'identite')
        <x-ui.panneau-lateral titre="Identité de l'élève">
            <form id="form-identite" wire:submit="enregistrerIdentite" class="flex flex-col gap-5">
                @error('fiche')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                    <x-ui.champ libelle="Nom" nom="identite.nom" wire:model="identite.nom" />
                    <x-ui.champ libelle="Prénoms" nom="identite.prenoms" wire:model="identite.prenoms" />
                </div>
                <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                    <fieldset class="flex flex-col gap-2">
                        <legend class="mb-1 text-sm font-semibold">Sexe</legend>
                        <div class="flex h-10 items-center gap-5">
                            <label class="flex items-center gap-2 text-courant"><input type="radio" value="F" wire:model="identite.sexe" class="size-[18px] accent-encre-600"> Fille</label>
                            <label class="flex items-center gap-2 text-courant"><input type="radio" value="M" wire:model="identite.sexe" class="size-[18px] accent-encre-600"> Garçon</label>
                        </div>
                    </fieldset>
                    <x-ui.champ libelle="Date de naissance" nom="identite.date_naissance" type="date" wire:model="identite.date_naissance" />
                </div>
                <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                    <x-ui.champ libelle="Lieu de naissance" nom="identite.lieu_naissance" wire:model="identite.lieu_naissance" facultatif />
                    <x-ui.champ libelle="Nationalité" nom="identite.nationalite" wire:model="identite.nationalite" />
                    <x-ui.champ libelle="Matricule national" nom="identite.matricule_national" wire:model="identite.matricule_national" facultatif />
                    <x-ui.champ libelle="Quartier" nom="identite.quartier" wire:model="identite.quartier" facultatif />
                </div>
                <x-ui.champ libelle="Contact en cas d'urgence" nom="identite.contact_urgence" wire:model="identite.contact_urgence" facultatif />
                @if ($voitSante)
                    <div class="flex flex-col gap-1.5">
                        <label for="identite-sante" class="text-sm font-semibold">Santé <span class="font-normal text-texte-2">(facultatif, visible de la direction et de la vie scolaire)</span></label>
                        <textarea id="identite-sante" wire:model="identite.sante" rows="3" class="rounded-champ border border-trait-fort px-3 py-2 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                    </div>
                @endif
                <label class="flex items-center gap-2.5 text-courant">
                    <input type="checkbox" wire:model="identite.droit_image" class="size-[18px] accent-encre-600">
                    Droit à l'image accordé
                </label>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-identite" chargement="enregistrerIdentite">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @elseif ($panneau === 'renommer')
        <x-ui.panneau-lateral titre="Nom du compte du portail">
            <form id="form-renommer" wire:submit="renommerCompte" class="flex flex-col gap-5">
                @error('fiche')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <p class="text-courant text-texte-2">Ce compte est partagé par les responsables qui ont le même numéro. Par défaut, il porte leurs noms (« KOUASSI Jean et KOUASSI Ama »).</p>
                <x-ui.champ libelle="Nom affiché" nom="nomCompte" wire:model="nomCompte" facultatif aide="Laissez vide pour revenir aux noms des responsables." />
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-renommer" chargement="renommerCompte">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @elseif ($panneau === 'nouveau_responsable' || $panneau === 'responsable')
        <x-ui.panneau-lateral :titre="$panneau === 'responsable' ? 'Modifier le responsable' : 'Ajouter un responsable'">
            <form id="form-responsable" wire:submit="{{ $panneau === 'responsable' ? 'enregistrerResponsable' : 'enregistrerNouveauResponsable' }}" class="flex flex-col gap-5">
                @error('fiche')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.champ libelle="Téléphone" nom="tuteur.telephone" wire:model.live.debounce.400ms="tuteur.telephone" inputmode="tel" placeholder="07 07 12 34 56" />
                @if ($numeroConnus !== [])
                    <x-eleves.numero-partage :connus="$numeroConnus" :modele="$panneau === 'nouveau_responsable' ? 'tuteur' : null" :choix="$tuteur['choix_numero'] ?? ''" :nom-different="$nomDifferent" />
                @endif
                <div class="grid grid-cols-[110px_minmax(0,1fr)] gap-4">
                    <x-ui.selecteur libelle="Civilité" nom="tuteur.civilite" wire:model="tuteur.civilite">
                        <option value="">—</option><option value="M.">M.</option><option value="Mme">Mme</option><option value="Mlle">Mlle</option>
                    </x-ui.selecteur>
                    <x-ui.champ libelle="Nom" nom="tuteur.nom" wire:model.live.debounce.400ms="tuteur.nom" />
                </div>
                <x-ui.champ libelle="Prénoms" nom="tuteur.prenoms" wire:model.live.debounce.400ms="tuteur.prenoms" />
                @if ($panneau === 'responsable')
                    <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                        <x-ui.champ libelle="Second téléphone" nom="tuteur.telephone_2" wire:model="tuteur.telephone_2" inputmode="tel" facultatif />
                        <x-ui.champ libelle="E-mail" nom="tuteur.email" type="email" wire:model="tuteur.email" facultatif />
                        <x-ui.champ libelle="Profession" nom="tuteur.profession" wire:model="tuteur.profession" facultatif />
                        <x-ui.champ libelle="Adresse" nom="tuteur.adresse" wire:model="tuteur.adresse" facultatif />
                    </div>
                @endif
                <x-ui.selecteur libelle="Lien avec l'élève" nom="lien.lien" wire:model="lien.lien">
                    <option value="">Choisir</option>
                    @foreach ($liens as $choixLien)
                        <option value="{{ $choixLien->value }}">{{ $choixLien->libelle() }}</option>
                    @endforeach
                </x-ui.selecteur>
                <fieldset class="flex flex-col gap-2.5">
                    <legend class="mb-1 text-sm font-semibold">Rôle auprès de l'élève</legend>
                    <label class="flex items-center gap-2.5 text-courant"><input type="checkbox" wire:model="lien.contact_prioritaire" class="size-[18px] accent-encre-600"> Contact prioritaire (un seul par élève)</label>
                    <label class="flex items-center gap-2.5 text-courant"><input type="checkbox" wire:model="lien.responsable_financier" class="size-[18px] accent-encre-600"> Responsable financier</label>
                    <label class="flex items-center gap-2.5 text-courant"><input type="checkbox" wire:model="lien.recoit_emails" class="size-[18px] accent-encre-600"> Reçoit les e-mails de l’établissement</label>
                </fieldset>
                @if ($panneau === 'responsable')
                    <div class="flex items-center justify-between gap-3 border-t border-trait pt-4">
                        <span class="text-sm text-texte-2">L'élève doit garder au moins un responsable.</span>
                        <x-ui.confirmation titre="Retirer ce responsable de la fiche ?" confirmer="Retirer" action="retirerResponsable">
                            <x-slot:declencheur><x-ui.bouton variante="secondaire">Retirer</x-ui.bouton></x-slot:declencheur>
                            Il ne sera plus responsable de {{ $eleve->prenoms }}. Sa fiche est conservée pour ses autres enfants.
                        </x-ui.confirmation>
                    </div>
                @endif
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-responsable" chargement="{{ $panneau === 'responsable' ? 'enregistrerResponsable' : 'enregistrerNouveauResponsable' }}">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @elseif ($panneau === 'inscription' && $inscription)
        <x-ui.panneau-lateral :titre="'Inscription '.$inscription->anneeScolaire->libelle">
            <form id="form-correction" wire:submit="enregistrerCorrection" class="flex flex-col gap-5">
                @error('fiche')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <p class="text-sm text-texte-2">Pour changer de classe, de niveau ou de série, utilisez le changement de classe (avec historique).</p>
                <fieldset class="flex flex-col gap-2">
                    <legend class="mb-1 text-sm font-semibold">Statut</legend>
                    <div class="flex gap-5">
                        <label class="flex items-center gap-2 text-courant"><input type="radio" value="affecte" wire:model.live="correction.statut_affectation" class="size-[18px] accent-encre-600"> Affecté</label>
                        <label class="flex items-center gap-2 text-courant"><input type="radio" value="non_affecte" wire:model.live="correction.statut_affectation" class="size-[18px] accent-encre-600"> Non affecté</label>
                    </div>
                </fieldset>
                @if (($correction['statut_affectation'] ?? '') === 'affecte')
                    <x-ui.champ libelle="Référence de la décision d'affectation" nom="correction.ref_decision_affectation" wire:model="correction.ref_decision_affectation" facultatif />
                @endif
                <x-ui.selecteur libelle="Régime" nom="correction.regime" wire:model="correction.regime">
                    @foreach ($regimes as $choixRegime)
                        <option value="{{ $choixRegime->value }}">{{ $choixRegime->libelle() }}</option>
                    @endforeach
                </x-ui.selecteur>
                @foreach ($optionsProposees as $groupe => $choixOptions)
                    @php
                        $cleGroupe = 'g_'.Str::slug($groupe, '_');
                    @endphp
                    <fieldset wire:key="correction-{{ $cleGroupe }}" class="flex flex-col gap-2">
                        <legend class="mb-1 text-sm font-semibold">{{ $groupe }}</legend>
                        <div class="flex flex-wrap gap-5">
                            <label class="flex items-center gap-2 text-courant"><input type="radio" value="" wire:model="correction.options.{{ $cleGroupe }}" class="size-[18px] accent-encre-600"> Aucune</label>
                            @foreach ($choixOptions as $option)
                                <label class="flex items-center gap-2 text-courant"><input type="radio" value="{{ $option->id }}" wire:model="correction.options.{{ $cleGroupe }}" class="size-[18px] accent-encre-600"> {{ $option->libelle }}</label>
                            @endforeach
                        </div>
                    </fieldset>
                @endforeach
                <label class="flex items-center gap-2.5 text-courant">
                    <input type="checkbox" wire:model="correction.redoublant" class="size-[18px] accent-encre-600">
                    Redoublant{{ $feminin ? 'e' : '' }}
                </label>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-correction" chargement="enregistrerCorrection">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @elseif ($panneau === 'changement' && $inscription)
        <x-ui.panneau-lateral titre="Changer de classe">
            <form id="form-changement" wire:submit="changerDeClasse" class="flex flex-col gap-5">
                @error('fiche')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <p class="text-sm text-texte-2">Actuellement en {{ $inscription->classe->nom }}. Le changement garde l'historique ; les notes suivent l'élève.</p>
                @if ($classesPossibles->isEmpty())
                    <x-ui.alerte ton="info">Aucune autre classe de {{ $inscription->classe->niveau->code }}{{ $inscription->classe->serie_id ? ' dans cette série' : '' }} cette année.</x-ui.alerte>
                @else
                    <fieldset class="flex flex-col gap-2">
                        <legend class="mb-1 text-sm font-semibold">Nouvelle classe</legend>
                        @foreach ($classesPossibles as $possible)
                            <label wire:key="destination-{{ $possible->id }}" class="flex items-center justify-between gap-3 rounded-champ border border-trait-fort px-3 py-2.5 text-courant">
                                <span class="flex items-center gap-2.5"><input type="radio" value="{{ $possible->id }}" wire:model="mouvement.classe" class="size-[18px] accent-encre-600"> <span class="font-semibold">{{ $possible->nom }}</span></span>
                                <span class="text-sm tabular-nums {{ $possible->effectif >= $possible->capacite ? 'font-semibold text-attention' : 'text-texte-2' }}">{{ $possible->effectif }} / {{ $possible->capacite }}</span>
                            </label>
                        @endforeach
                    </fieldset>
                @endif
                <x-ui.champ libelle="À partir du" nom="mouvement.date" type="date" wire:model="mouvement.date" />
                <x-ui.champ libelle="Motif" nom="mouvement.motif" wire:model="mouvement.motif" facultatif />
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-changement" chargement="changerDeClasse">Valider</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @elseif ($panneau === 'anterieur')
        <x-ui.panneau-lateral :titre="$anterieurId ? 'Corriger une année du parcours' : 'Année avant l’arrivée'">
            <form id="form-anterieur" wire:submit="enregistrerAnterieur" class="flex flex-col gap-5">
                @error('fiche')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <p class="text-sm text-texte-2">D'après le dossier de l'élève (bulletin annuel de son ancien établissement).</p>
                <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                    <x-ui.champ libelle="Année scolaire" nom="anterieur.annee" wire:model="anterieur.annee" placeholder="Ex. : 2024-2025" />
                    <x-ui.champ libelle="Classe" nom="anterieur.classe" wire:model="anterieur.classe" placeholder="Ex. : 3e 2" />
                </div>
                <x-ui.champ libelle="Établissement" nom="anterieur.etablissement" wire:model="anterieur.etablissement" />
                <div class="grid grid-cols-3 gap-4 max-sm:grid-cols-1">
                    <x-ui.champ libelle="Série" nom="anterieur.serie" wire:model="anterieur.serie" facultatif />
                    <x-ui.champ libelle="Moyenne annuelle" nom="anterieur.moyenne" wire:model="anterieur.moyenne" inputmode="decimal" facultatif />
                    <x-ui.champ libelle="Rang" nom="anterieur.rang" wire:model="anterieur.rang" inputmode="numeric" facultatif />
                </div>
                <x-ui.champ libelle="Décision de fin d'année" nom="anterieur.decision" wire:model="anterieur.decision" placeholder="Ex. : Admis en 2nde" facultatif />
                <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                    <x-ui.champ libelle="Examen (BEPC ou BAC)" nom="anterieur.examen" wire:model="anterieur.examen" facultatif />
                    <x-ui.champ libelle="Résultat" nom="anterieur.resultat_examen" wire:model="anterieur.resultat_examen" placeholder="Ex. : Admis" facultatif />
                </div>
            </form>
            <x-slot:pied>
                @if ($anterieurId)
                    <x-ui.confirmation titre="Retirer cette année du parcours ?" confirmer="Retirer" action="retirerAnterieur">
                        <x-slot:declencheur><x-ui.bouton variante="secondaire">Retirer</x-ui.bouton></x-slot:declencheur>
                        La ligne saisie par erreur disparaît du parcours ; la trace reste dans le journal d'audit.
                    </x-ui.confirmation>
                @endif
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-anterieur" chargement="enregistrerAnterieur">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @elseif ($panneau === 'serie' && $inscription)
        <x-ui.panneau-lateral titre="Changer de série">
            <form id="form-serie" wire:submit="demanderChangementSerie" class="flex flex-col gap-5">
                @error('fiche')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <p class="text-sm text-texte-2">Actuellement en {{ $inscription->classe->nom }}. Le directeur valide la demande dans « À valider ». Les notes déjà saisies sont gardées ; les bulletins suivants suivent le programme de la nouvelle série, et les frais sont recalculés si sa grille diffère.</p>
                @if ($classesPossibles->isEmpty())
                    <x-ui.alerte ton="info">Aucune classe d'une autre série en {{ $inscription->classe->niveau->code }} cette année.</x-ui.alerte>
                @else
                    <fieldset class="flex flex-col gap-2">
                        <legend class="mb-1 text-sm font-semibold">Classe de la nouvelle série</legend>
                        @foreach ($classesPossibles as $possible)
                            <label wire:key="serie-{{ $possible->id }}" class="flex items-center justify-between gap-3 rounded-champ border border-trait-fort px-3 py-2.5 text-courant">
                                <span class="flex items-center gap-2.5"><input type="radio" value="{{ $possible->id }}" wire:model="mouvement.classe" class="size-[18px] accent-encre-600"> <span class="font-semibold">{{ $possible->nom }}</span></span>
                                <span class="text-sm tabular-nums {{ $possible->effectif >= $possible->capacite ? 'font-semibold text-attention' : 'text-texte-2' }}">{{ $possible->effectif }} / {{ $possible->capacite }}</span>
                            </label>
                        @endforeach
                    </fieldset>
                @endif
                <x-ui.champ libelle="À partir du" nom="mouvement.date" type="date" wire:model="mouvement.date" />
                <x-ui.champ libelle="Motif" nom="mouvement.motif" wire:model="mouvement.motif" />
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-serie" chargement="demanderChangementSerie">Envoyer au directeur</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @elseif ($panneau === 'depart' && $inscription)
        <x-ui.panneau-lateral titre="Enregistrer un départ">
            <form id="form-depart" wire:submit="enregistrerDepart" class="flex flex-col gap-5">
                @error('fiche')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <fieldset class="flex flex-col gap-2">
                    <legend class="mb-1 text-sm font-semibold">Type de départ</legend>
                    @foreach ($typesDepart as $typeDepart)
                        <label class="flex items-center gap-2.5 text-courant"><input type="radio" value="{{ $typeDepart->value }}" wire:model.live="mouvement.type" class="size-[18px] accent-encre-600"> {{ $typeDepart->libelle() }}</label>
                    @endforeach
                </fieldset>
                <x-ui.champ libelle="Date du départ" nom="mouvement.date" type="date" wire:model="mouvement.date" />
                <x-ui.champ libelle="Motif" nom="mouvement.motif" wire:model="mouvement.motif" />
                @if (($mouvement['type'] ?? '') === 'transfert')
                    <x-ui.champ libelle="Établissement d'accueil" nom="mouvement.accueil" wire:model="mouvement.accueil" />
                @endif
                <x-ui.alerte ton="info">Rien n'est supprimé : à partir de cette date, l'élève sort des listes et des appels ; ses notes et ses paiements restent consultables. Une réintégration reste possible.</x-ui.alerte>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-depart" chargement="enregistrerDepart">Enregistrer le départ</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @elseif ($panneau === 'reintegration' && $inscription)
        <x-ui.panneau-lateral titre="Réintégrer l'élève">
            <form id="form-reintegration" wire:submit="reintegrer" class="flex flex-col gap-5">
                @error('fiche')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <p class="text-sm text-texte-2">{{ $eleve->prenoms }} reprend sa place en {{ $inscription->classe->nom }}, sur la même fiche. Le départ annulé reste inscrit au journal.</p>
                <x-ui.champ libelle="Motif" nom="mouvement.motif" wire:model="mouvement.motif" />
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-reintegration" chargement="reintegrer">Réintégrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @elseif ($panneau === 'annulation' && $documentAAnnulerFiche)
        <x-ui.panneau-lateral :titre="'Annuler le document '.$documentAAnnulerFiche->numero">
            <form id="form-annulation-fiche" wire:submit="annulerDocument" class="flex flex-col gap-5">
                @error('fiche')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.alerte ton="attention">Le document reste au registre ; scanné, son QR indiquera qu'il est annulé.</x-ui.alerte>
                <x-ui.champ libelle="Motif de l'annulation" nom="motifAnnulation" wire:model="motifAnnulation" />
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Revenir</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-annulation-fiche" variante="danger" chargement="annulerDocument">Annuler le document</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @elseif ($panneau === 'matricule')
        <x-ui.panneau-lateral titre="Corriger le matricule">
            <form id="form-matricule" wire:submit="enregistrerMatricule" class="flex flex-col gap-5">
                @error('fiche')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <p class="text-sm text-texte-2">Le matricule ne change pas d'une année à l'autre. Une correction est inscrite au journal d'audit avec son motif.</p>
                <x-ui.champ libelle="Matricule" nom="nouveauMatricule" wire:model="nouveauMatricule" />
                <x-ui.champ libelle="Motif de la correction" nom="motifMatricule" wire:model="motifMatricule" />
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-matricule" chargement="enregistrerMatricule">Corriger</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @elseif ($panneau === 'refus_piece' && $depotARefuserFiche)
        <x-ui.panneau-lateral :titre="'Refuser la pièce : '.$depotARefuserFiche->pieceRequise->libelle">
            <form id="form-refus-piece" wire:submit="refuserPiece" class="flex flex-col gap-5">
                <p class="text-sm text-texte-2">La famille lit votre motif sur son portail et peut renvoyer la pièce.</p>
                <x-ui.champ libelle="Motif du refus" nom="motifRefusPiece" wire:model="motifRefusPiece" aide="Par exemple : « Photo floue, renvoyez-la mieux éclairée. »" />
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-refus-piece" variante="danger" chargement="refuserPiece">Refuser la pièce</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @elseif ($panneau === 'photo')
        <x-ui.panneau-lateral titre="Photo de l'élève">
            <div x-data="photoEleve" x-on:photo-enregistrer.window="enregistrer()" class="flex flex-col gap-4">
                @error('fiche')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <p x-show="erreur" x-text="erreur" class="text-sm text-erreur"></p>
                <div class="flex flex-wrap gap-3">
                    <label class="inline-flex h-10 cursor-pointer items-center rounded-champ border border-trait-fort bg-white px-4 text-courant font-semibold hover:bg-fond">
                        Choisir un fichier
                        <input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" x-on:change="charger($event.target.files[0])">
                    </label>
                    <x-ui.bouton variante="secondaire" x-show="! camera" x-on:click="demarrerCamera">Prendre avec la webcam</x-ui.bouton>
                    <x-ui.bouton x-show="camera" x-on:click="capturer">Prendre la photo</x-ui.bouton>
                </div>
                <video x-ref="video" x-show="camera" playsinline muted class="w-full rounded-champ bg-texte"></video>
                <div x-show="image && ! camera" class="flex flex-col items-center gap-3">
                    <canvas x-ref="toile" width="480" height="600" class="h-[300px] w-[240px] cursor-move touch-none rounded-champ border border-trait"
                        x-on:pointerdown="debut($event)" x-on:pointermove="deplacer($event)" x-on:pointerup="fin($event)" x-on:pointercancel="fin($event)"></canvas>
                    <label class="flex w-[240px] items-center gap-3 text-sm text-texte-2">
                        Zoom
                        <input type="range" x-bind:min="min" x-bind:max="min * 4" step="0.01" x-bind:value="echelle" x-on:input="zoomer(Number($event.target.value))" class="flex-1 accent-encre-600">
                    </label>
                    <span class="text-sm text-texte-2">Faites glisser l'image pour cadrer le visage.</span>
                </div>
            </div>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton x-data x-on:click="$dispatch('photo-enregistrer')">Enregistrer la photo</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
