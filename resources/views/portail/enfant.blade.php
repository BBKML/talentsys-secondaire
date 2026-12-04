@extends('layouts.portail')
@section('titre', $eleve->prenoms.' '.$eleve->nom)
@section('contenu')
    <div class="flex flex-col gap-1">
        @unless ($pourEleve)<a href="{{ route('portail') }}" class="text-[15px] text-encre-700">← Tous mes enfants</a>@endunless
        <h1 class="text-[24px] leading-8 font-semibold">{{ $eleve->prenoms }} {{ $eleve->nom }}</h1>
        <p class="text-[15px] text-texte-2">{{ $inscription->classe->nom }} · {{ $inscription->anneeScolaire->libelle }} · matricule {{ $eleve->matricule }}</p>
    </div>

    <nav aria-label="Rubriques" class="flex flex-wrap gap-2 text-[15px]">
        @if ($devoirs->isNotEmpty())<a href="#travail" class="rounded-full border border-trait bg-white px-3 py-2">Travail à faire</a>@endif
        <a href="#notes" class="rounded-full border border-trait bg-white px-3 py-2">Notes</a>
        <a href="#bulletins" class="rounded-full border border-trait bg-white px-3 py-2">Bulletins</a>
        @if ($conseils !== [])<a href="#conseil-classe" class="rounded-full border border-trait bg-white px-3 py-2">Conseil de classe</a>@endif
        @if ($emploiDuTemps)<a href="#emploi-du-temps" class="rounded-full border border-trait bg-white px-3 py-2">Emploi du temps</a>@endif
        @unless ($pourEleve)<a href="#assiduite" class="rounded-full border border-trait bg-white px-3 py-2">Assiduité</a>@endunless
        @if ($sanctions->isNotEmpty())<a href="#discipline" class="rounded-full border border-trait bg-white px-3 py-2">Discipline</a>@endif
        @if ($finances)<a href="#paiements" class="rounded-full border border-trait bg-white px-3 py-2">Paiements</a>@endif
        @if ($motsParents->isNotEmpty())<a href="#carnet" class="rounded-full border border-trait bg-white px-3 py-2">Carnet</a>@endif
    </nav>

    @if ($activites->isNotEmpty())
        <section id="activites" class="flex flex-col gap-2 rounded-xl border border-trait bg-white p-4">
            <h2 class="text-[18px] font-semibold">Sorties et activités</h2>
            <ul class="flex flex-col divide-y divide-trait">
                @foreach ($activites as $participation)
                    <li class="flex flex-col gap-1 py-3 text-[15px]">
                        <span class="font-semibold">{{ $participation->activite->titre }}</span>
                        <span class="text-sm text-texte-2">{{ $participation->activite->type->libelle() }} · le {{ $participation->activite->date_debut->translatedFormat('l j F') }} à {{ $participation->activite->date_debut->format('H\hi') }}@if ($participation->activite->lieu) · {{ $participation->activite->lieu }}@endif</span>
                        @if ($participation->autorisee_le)
                            <span class="text-sm text-succes">Autorisation enregistrée le {{ $participation->autorisee_le->format('d/m/Y') }}</span>
                        @elseif ($parent->exists)
                            <form method="post" action="{{ route('portail.activites.autoriser', $participation->id) }}">
                                @csrf
                                <button type="submit" class="min-h-11 font-semibold text-encre-700">J’autorise {{ $eleve->prenoms }} à participer</button>
                            </form>
                        @else
                            <span class="text-sm text-texte-2">Autorisation attendue.</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($devoirs->isNotEmpty())
        <section id="travail" class="flex flex-col gap-2 rounded-xl border border-trait bg-white p-4">
            <h2 class="text-[18px] font-semibold">Travail à faire</h2>
            <ul class="flex flex-col divide-y divide-trait">
                @foreach ($devoirs as $devoir)
                    <li class="flex flex-col gap-0.5 py-2 text-[15px]">
                        <span class="text-sm text-texte-2">{{ $devoir->matiere->libelle }} · {{ $devoir->travail_pour ? 'pour le '.ucfirst($devoir->travail_pour->translatedFormat('l j F')) : 'donné le '.$devoir->date_seance->format('d/m') }}</span>
                        <span class="whitespace-pre-line">{{ $devoir->travail }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <section id="notes" class="flex flex-col gap-2 rounded-xl border border-trait bg-white p-4">
        <h2 class="text-[18px] font-semibold">Notes</h2>
        @if ($notes->isEmpty())
            <p class="text-[15px] text-texte-2">Aucune note pour l’instant : elles apparaissent quand l’enseignant a terminé la saisie.</p>
        @else
            <ul class="flex flex-col divide-y divide-trait">
                @foreach ($notes as $note)
                    <li class="flex items-baseline justify-between gap-3 py-2 text-[15px]">
                        <span>
                            <span class="font-medium">{{ $note->evaluation->matiere->libelle }}</span>
                            <span class="block text-sm text-texte-2">{{ $note->evaluation->type->libelle }}{{ $note->evaluation->titre ? ' · '.$note->evaluation->titre : '' }} · {{ $note->evaluation->date_evaluation->format('d/m/Y') }}</span>
                        </span>
                        <span class="whitespace-nowrap tabular-nums"><strong>{{ $note->affichage() }}</strong> / {{ rtrim(rtrim($note->evaluation->bareme, '0'), '.') }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section id="bulletins" class="flex flex-col gap-2 rounded-xl border border-trait bg-white p-4">
        <h2 class="text-[18px] font-semibold">Bulletins</h2>
        @forelse ($bulletins as $bulletin)
            <a href="{{ route('portail.bulletin', $bulletin->id) }}" class="flex min-h-11 items-center justify-between gap-3 text-[15px]">
                <span>{{ $bulletin->periode?->libelle ?? 'Bulletin annuel' }}{{ $bulletin->version > 1 ? ' (rectificatif)' : '' }}</span>
                <span class="text-sm text-encre-700">Télécharger (PDF)</span>
            </a>
        @empty
            <p class="text-[15px] text-texte-2">Aucun bulletin publié pour l’instant.</p>
        @endforelse
    </section>

    @if ($conseils !== [])
        <section id="conseil-classe" class="flex flex-col gap-3 rounded-xl border border-trait bg-white p-4">
            <h2 class="text-[18px] font-semibold">Décisions du conseil de classe</h2>
            @foreach (array_reverse($conseils) as $decision)
                <div class="flex flex-col gap-1.5 text-[15px] {{ $loop->first ? '' : 'border-t border-trait pt-3' }}">
                    <span class="font-semibold">{{ $decision['periode'] }}</span>
                    <span>Distinction : {{ $decision['distinction'] ?? 'aucune' }}@if ($decision['sanctions'] !== []) · {{ implode(' · ', $decision['sanctions']) }}@endif</span>
                    @if ($decision['appreciation'])<span class="text-texte-2">« {{ $decision['appreciation'] }} »</span>@endif
                    @foreach ($decision['mesures'] as $mesure)
                        <span class="rounded-[8px] bg-discret px-3 py-2"><strong>{{ $mesure['libelle'] }}</strong>@if ($mesure['recommandation']) : {{ $mesure['recommandation'] }}@endif</span>
                    @endforeach
                </div>
            @endforeach
        </section>
    @endif

 @if ($emploiDuTemps)
        <section id="emploi-du-temps" class="flex flex-col gap-2 rounded-xl border border-trait bg-white p-4">
            <h2 class="text-[18px] font-semibold">Emploi du temps</h2>
            @foreach ($emploiDuTemps as $jour => $coursDuJour)
                <h3 class="pt-1 text-[16px] font-semibold">{{ $jour }}</h3>
                <ul class="flex flex-col divide-y divide-trait">
                    @foreach ($coursDuJour as $cours)
                        <li class="flex items-baseline justify-between gap-3 py-1.5 text-[15px]">
                            <span><span class="tabular-nums text-texte-2">{{ $cours->creneau->debut() }}</span> · {{ $cours->matiere->libelle }}</span>
                            <span class="text-sm text-texte-2">{{ $cours->personnel->nomComplet() }}{{ $cours->salle ? ' · '.$cours->salle->nom : '' }}</span>
                        </li>
                    @endforeach
                </ul>
            @endforeach
        </section>
    @endif

    @unless ($pourEleve)
    <section id="assiduite" class="flex flex-col gap-2 rounded-xl border border-trait bg-white p-4">
        <h2 class="text-[18px] font-semibold">Assiduité</h2>
        @if ($absences->isEmpty())
            <p class="text-[15px] text-texte-2">Aucune absence ni aucun retard cette année.</p>
        @else
            <ul class="flex flex-col divide-y divide-trait">
                @foreach ($absences as $absence)
                    <li class="flex items-baseline justify-between gap-3 py-2 text-[15px]">
                        <span>
                            {{ $absence->date_absence->format('d/m/Y') }} · {{ $absence->type->value === 'retard' ? 'retard de '.$absence->minutes.' min' : 'absence ('.($absence->appel?->heure_debut ? 'séance de '.substr($absence->appel->heure_debut, 0, 5) : mb_strtolower($absence->demi_journee->libelle())).')' }}
                        </span>
                        <span class="text-sm {{ $absence->statut->value === 'non_justifiee' ? 'font-semibold text-attention' : 'text-texte-2' }}">{{ $absence->statut->libelle() }}</span>
                    </li>
                @endforeach
            </ul>
            <p class="text-sm text-texte-2">Pour justifier une absence, adressez-vous à la vie scolaire avec un justificatif.</p>
        @endif
    </section>
    @endunless

    @if ($sanctions->isNotEmpty())
        <section id="discipline" class="flex flex-col gap-2 rounded-xl border border-trait bg-white p-4">
            <h2 class="text-[18px] font-semibold">Discipline</h2>
            <ul class="flex flex-col divide-y divide-trait">
                @foreach ($sanctions as $sanction)
                    <li class="py-2 text-[15px]">
                        <span class="font-medium">{{ $sanction->intitule() }}</span>
                        <span class="block text-sm text-texte-2">{{ $sanction->motifDisciplinaire->libelle }} · faits du {{ $sanction->date_faits->format('d/m/Y') }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($motsParents->isNotEmpty())
        <section id="carnet" class="flex flex-col gap-2 rounded-xl border border-trait bg-white p-4">
            <h2 class="text-[18px] font-semibold">Carnet de correspondance</h2>
            <ul class="flex flex-col divide-y divide-trait">
                @foreach ($motsParents as $mot)
                    <li class="flex flex-col gap-1 py-3 text-[15px]">
                        <span class="font-semibold">{{ $mot->objet }}</span>
                        <span class="text-sm text-texte-2">Le {{ $mot->cree_le->format('d/m/Y à H:i') }}</span>
                        <p class="whitespace-pre-line">{{ $mot->contenu }}</p>
                        @if ($mot->lu_le)
                            <span class="text-sm text-succes">Lu le {{ $mot->lu_le->format('d/m/Y à H:i') }}</span>
                        @elseif ($parent->exists)
                            <form method="post" action="{{ route('portail.mots.lu', $mot->id) }}">
                                @csrf
                                <button type="submit" class="min-h-11 font-semibold text-encre-700">J’ai lu ce mot</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($finances)
        <section id="paiements" class="flex flex-col gap-3 rounded-xl border border-trait bg-white p-4">
            <h2 class="text-[18px] font-semibold">Paiements</h2>
            <dl class="grid grid-cols-2 gap-3 text-[15px]">
                <div><dt class="text-sm text-texte-2">Total dû</dt><dd class="font-semibold tabular-nums">{{ \App\Domaine\Socle\Support\Montant::formater($finances['du']) }}</dd></div>
                <div><dt class="text-sm text-texte-2">Déjà réglé</dt><dd class="font-semibold tabular-nums">{{ \App\Domaine\Socle\Support\Montant::formater($finances['regle']) }}</dd></div>
                <div><dt class="text-sm text-texte-2">Reste à payer</dt><dd class="font-semibold tabular-nums">{{ \App\Domaine\Socle\Support\Montant::formater($finances['reste']) }}</dd></div>
                <div><dt class="text-sm text-texte-2">Échu à ce jour</dt><dd class="font-semibold tabular-nums {{ $finances['echu'] > 0 ? 'text-erreur' : '' }}">{{ \App\Domaine\Socle\Support\Montant::formater($finances['echu']) }}</dd></div>
                @if ($finances['arrieres'] > 0)
                    <div class="col-span-2"><dt class="text-sm text-texte-2">Arriérés des années précédentes</dt><dd class="font-semibold tabular-nums text-erreur">{{ \App\Domaine\Socle\Support\Montant::formater($finances['arrieres']) }}</dd></div>
                @endif
            </dl>
            <h3 class="text-[16px] font-semibold">Échéances</h3>
            <ul class="flex flex-col divide-y divide-trait">
                @foreach ($finances['obligations'] as $obligation)
                    @foreach ($obligation->echeances as $echeance)
                        @if ($echeance->etat->value !== 'annulee')
                            <li class="flex items-baseline justify-between gap-3 py-2 text-[15px]">
                                <span>{{ $obligation->libelle }} · {{ $echeance->libelle }}<span class="block text-sm text-texte-2">avant le {{ $echeance->date_limite->format('d/m/Y') }}</span></span>
                                <span class="whitespace-nowrap tabular-nums {{ $echeance->reste() > 0 && $echeance->date_limite->isPast() ? 'font-semibold text-erreur' : '' }}">{{ $echeance->reste() > 0 ? \App\Domaine\Socle\Support\Montant::formater($echeance->reste()) : 'Réglée' }}</span>
                            </li>
                        @endif
                    @endforeach
                @endforeach
            </ul>
            <p class="text-sm text-texte-2">Le paiement se fait à la caisse de l’établissement.</p>
        </section>
    @endif

    @include('portail.partiels.annonces')
@endsection
