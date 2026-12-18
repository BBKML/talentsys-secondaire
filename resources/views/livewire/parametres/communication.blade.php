@php
    use App\Domaine\Communication\Modeles\MessageSortant;
    $statuts = [
        MessageSortant::EN_ATTENTE => ['info', 'En attente'],
        MessageSortant::ENVOYE => ['succes', 'Envoyé'],
        MessageSortant::ECHEC => ['attention', 'Nouvel essai prévu'],
        MessageSortant::ABANDONNE => ['erreur', 'Abandonné'],
        MessageSortant::PLAFOND => ['erreur', 'Bloqué : plafond atteint'],
        MessageSortant::PREPARE => ['neutre', 'Préparé (envoi non vérifiable)'],
    ];
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Paramètres" />

    <x-parametres.onglets />

    <div class="flex flex-wrap items-start gap-6">
        <x-ui.panneau titre="Envoi des messages" class="min-w-0 flex-[1_1_380px]">
            <div class="flex flex-col gap-4 px-5 pt-1 pb-5">
                <div class="flex flex-col gap-3">
                    <h3 class="text-courant font-semibold">E-mail</h3>
                    <p class="text-courant">Les messages aux familles (absences, sanctions, convocations, accès au portail, annonces, confirmations de paiement) partent par e-mail, à l’adresse du responsable qui accepte les e-mails.</p>
                    @foreach ($reglages['alertes'] as $alerte)
                        <x-ui.alerte ton="attention">{{ $alerte }}</x-ui.alerte>
                    @endforeach
                    <dl class="grid grid-cols-[minmax(0,160px)_minmax(0,1fr)] gap-x-4 gap-y-1.5 rounded-champ bg-fond px-4 py-3 text-courant">
                        <dt class="text-texte-2">Mode d’envoi</dt><dd>{{ $reglages['mailer'] === 'smtp' ? 'Serveur SMTP' : $reglages['mailer'] }}</dd>
                        @if ($reglages['mailer'] === 'smtp')
                            <dt class="text-texte-2">Serveur</dt><dd class="break-all">{{ $reglages['hote'] ?? '—' }}@if ($reglages['port']) : {{ $reglages['port'] }}@endif</dd>
                            <dt class="text-texte-2">Sécurité</dt><dd>{{ $reglages['chiffrement'] }}</dd>
                        @endif
                        <dt class="text-texte-2">Expéditeur</dt><dd class="break-all">{{ $reglages['expediteur'] }}</dd>
                    </dl>
                    @if ($file['en_retard'] > 0)
                        <x-ui.alerte ton="attention">{{ $file['en_retard'] }} e-mail(s) attendent depuis plus de 10 minutes : vérifiez que la tâche planifiée (schedule:run, chaque minute) tourne sur le serveur.</x-ui.alerte>
                    @endif
                    @if ($file['echecs'] > 0)
                        <x-ui.alerte ton="erreur">{{ $file['echecs'] }} e-mail(s) en échec ces 7 derniers jours. Dernière erreur : {{ $file['derniere_erreur'] }}</x-ui.alerte>
                    @endif
                    @can('communication.tester')
                        <div class="flex flex-wrap items-center gap-3">
                            <x-ui.bouton variante="secondaire" wire:click="verifierServeur" chargement="verifierServeur">Vérifier la connexion au serveur</x-ui.bouton>
                            <span wire:loading wire:target="verifierServeur" class="text-sm text-texte-2">Connexion en cours (10 secondes au plus)…</span>
                        </div>
                        @if ($verification)
                            <x-ui.alerte :ton="$verification['ok'] ? 'succes' : 'erreur'">{{ $verification['message'] }}</x-ui.alerte>
                        @endif
                    @endcan
                    <p class="text-courant">Ce mois-ci : <strong class="tabular-nums">{{ $emailsDuMois }}</strong> e-mail(s) aux familles et au personnel.</p>
                    @can('communication.tester')
                        <form wire:submit="envoyerTestEmail" class="flex flex-wrap items-end gap-3">
                            <div class="min-w-0 flex-[1_1_200px]">
                                <x-ui.champ libelle="Envoyer un e-mail d’essai à" nom="adresseTest" type="email" wire:model="adresseTest" placeholder="nom@exemple.com" />
                            </div>
                            <x-ui.bouton type="submit" variante="secondaire" chargement="envoyerTestEmail">Envoyer un e-mail d’essai</x-ui.bouton>
                        </form>
                    @endcan
                    <p class="text-sm text-texte-2">Une famille sans adresse e-mail voit tout sur le portail ; ses courriers importants (sanctions, convocations) attendent dans « Courriers à imprimer ».</p>
                </div>

                @if ($smsActifs)
                    <fieldset class="flex flex-col gap-2 border-t border-trait pt-4">
                        <legend class="mb-1.5 text-sm font-semibold">Canal des messages aux familles (passerelle SMS réactivée)</legend>
                        <label class="flex items-center gap-2 text-courant"><input type="radio" wire:model="canal" value="email" class="size-[18px] accent-encre-600" @cannot('communication.parametrer') disabled @endcannot> Par e-mail</label>
                        <label class="flex items-center gap-2 text-courant"><input type="radio" wire:model="canal" value="sms" class="size-[18px] accent-encre-600" @cannot('communication.parametrer') disabled @endcannot> Par SMS, au numéro du responsable</label>
                        @error('canal')<p class="text-sm text-erreur">{{ $message }}</p>@enderror
                        @can('communication.parametrer')
                            <div><x-ui.bouton variante="secondaire" wire:click="enregistrerCanal" chargement="enregistrerCanal">Enregistrer le choix</x-ui.bouton></div>
                        @endcan
                    </fieldset>

                    <h3 class="border-t border-trait pt-4 text-courant font-semibold">SMS</h3>
                    <p class="text-courant">{{ $passerelle }}</p>
                    @can('communication.tester')
                        <form wire:submit="envoyerTest" class="flex flex-wrap items-end gap-3">
                            <div class="min-w-0 flex-[1_1_200px]">
                                <x-ui.champ libelle="Envoyer un SMS de test au" nom="numeroTest" wire:model="numeroTest" inputmode="tel" placeholder="07 07 12 34 56" />
                            </div>
                            <x-ui.bouton type="submit" variante="secondaire" chargement="envoyerTest">Envoyer le test</x-ui.bouton>
                        </form>
                    @endcan
                    <p class="text-courant">Ce mois-ci : <strong class="tabular-nums">{{ $smsDuMois }}</strong> SMS facturé(s){{ $plafond !== '' ? ' sur '.$plafond.' autorisés' : '' }}.</p>
                    @can('communication.parametrer')
                        <form wire:submit="enregistrerPlafond" class="flex flex-wrap items-end gap-3">
                            <div class="min-w-0 flex-[1_1_200px]">
                                <x-ui.champ libelle="Plafond de SMS par mois" nom="plafond" wire:model="plafond" inputmode="numeric" facultatif aide="Au-delà, les SMS ne partent plus jusqu'au mois suivant. Vide : sans plafond." />
                            </div>
                            <x-ui.bouton type="submit" variante="secondaire" chargement="enregistrerPlafond">Enregistrer</x-ui.bouton>
                        </form>
                    @endcan
                @endif
                <p class="text-sm text-texte-2">Les messages partent par la file d'attente : une coupure d'internet ne bloque aucune action, et chaque envoi est réessayé jusqu'à 5 fois.</p>
            </div>
        </x-ui.panneau>

        <x-ui.panneau titre="Modèles de messages" class="min-w-0 flex-[1_1_420px]">
            <ul class="flex flex-col px-5 pb-3">
                @foreach ($definitions as $cle => $definition)
                    <li wire:key="modele-{{ $cle }}" class="flex items-start justify-between gap-4 border-t border-trait-doux py-3 first:border-t-0">
                        <div class="flex min-w-0 flex-col gap-1">
                            <span class="text-courant font-semibold">{{ $definition['libelle'] }} </span>
                            <span class="line-clamp-2 text-sm text-texte-2">{{ $textes[$cle] }}</span>
                        </div>
                        @can('communication.modifier')
                            <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="editer('{{ $cle }}')">Modifier</x-ui.bouton>
                        @endcan
                    </li>
                @endforeach
            </ul>
        </x-ui.panneau>
    </div>

    <x-ui.panneau titre="Derniers envois">
        @if ($messages->isEmpty())
            <x-ui.etat-vide titre="Aucun message envoyé pour l'instant" texte="Les e-mails envoyés par TalentSys apparaîtront ici, avec leur état." />
        @else
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Date</th><th>Canal</th><th>Destinataire</th><th>Message</th><th>État</th></tr></thead>
                    <tbody>
                        @foreach ($messages as $message)
                            <tr wire:key="message-{{ $message->id }}">
                                <td class="text-sm whitespace-nowrap tabular-nums">{{ $message->created_at->format('d/m/Y H:i') }}</td>
                                <td class="text-sm">{{ match ($message->canal) { 'sms' => 'SMS'.($message->nb_sms > 1 ? ' ×'.$message->nb_sms : ''), 'whatsapp' => 'WhatsApp', default => 'E-mail' } }}</td>
                                <td class="text-sm tabular-nums">{{ in_array($message->canal, ['sms', 'whatsapp'], true) ? \App\Domaine\Comptes\Support\Telephone::formater($message->destinataire) : $message->destinataire }}</td>
                                <td class="max-w-[420px] text-sm text-texte-2">
                                    <span class="line-clamp-2">{{ $message->sujet ? $message->sujet.' · ' : '' }}{{ $message->contenuAffichable() }}</span>
                                    @if ($message->derniere_erreur)<span class="block text-erreur">{{ \Illuminate\Support\Str::limit($message->derniere_erreur, 140) }}</span>@endif
                                </td>
                                <td><x-ui.etiquette :ton="$statuts[$message->statut][0]">{{ $statuts[$message->statut][1] }}</x-ui.etiquette></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.panneau>

    @if ($modeleEdite)
        <x-ui.panneau-lateral :titre="$definitions[$modeleEdite]['libelle']">
            <form id="form-modele" wire:submit="enregistrer" class="flex flex-col gap-4">
                <div class="flex flex-col gap-1.5">
                    <label for="contenu" class="text-sm font-semibold">Texte du message</label>
                    <textarea id="contenu" wire:model.live.debounce.300ms="contenu" rows="7" class="rounded-champ border border-trait-fort px-3 py-2 text-courant leading-[22px] focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                    @error('contenu')<p class="text-sm text-erreur">{{ $message }}</p>@enderror
                </div>
                <p class="text-sm text-texte-2">Marqueurs remplacés à l'envoi : <span class="font-mono">{{ '{'.implode('}, {', $definitions[$modeleEdite]['variables']).'}' }}</span></p>
                @if ($apercu)
                    @if ($apercu['inconnus'] !== [])
                        <x-ui.alerte ton="erreur">Marqueur inconnu : <span class="font-mono">{{ '{'.implode('}, {', $apercu['inconnus']).'}' }}</span>. Il partirait tel quel : corrigez-le.</x-ui.alerte>
                    @endif
                    <div class="rounded-panneau border border-trait bg-fond px-4 py-3">
                        <p class="text-sm text-texte-2">Aperçu avec des valeurs d’exemple</p>
                        @if ($canalEdite === 'email')<p class="mt-1 font-semibold">{{ $apercu['sujet'] }}</p>@endif
                        <p class="mt-2 whitespace-pre-line text-courant">{{ $apercu['texte'] }}</p>
                    </div>
                @endif
                @if ($smsActifs && $canalEdite === 'sms' && $compte)
                    <p class="text-sm tabular-nums">
                        {{ $compte['unites'] }} caractères · <strong>{{ $compte['sms'] }} SMS facturé{{ $compte['sms'] > 1 ? 's' : '' }}</strong> par destinataire
                        @if ($compte['encodage'] === 'UCS-2')<span class="block text-attention">Un caractère spécial réduit la longueur d'un SMS à 70 caractères.</span>@endif
                    </p>
                @endif
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="discret" wire:click="retablir">Rétablir le texte d'origine</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-modele" chargement="enregistrer">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
