@extends('pdf.layout')
@use(App\Domaine\CahierTextes\Enums\NatureObservation)
@section('titre', 'Cahier de textes')
@section('contenu')
    {{-- Modèle papier du client, au programme éducatif ivoirien : période, compétence visée et thème,
         puis Classe | Date et horaire | Activités et objectifs | Signature ; observations en bas. --}}
    <style>
        .identite { width: 100%; margin-bottom: 4pt; }
        .identite td { padding: 1pt 0; }
        h2.periode { font-size: 12pt; font-weight: 700; margin: 10pt 0 4pt; padding: 3pt 6pt; background: #eef1f5; border-left: 3pt solid #16202e; }
        h2.periode span { font-size: 9pt; font-weight: 400; color: #4d5868; }
        .rubrique { margin: 6pt 0 3pt; font-size: 10pt; line-height: 1.35; }
        .rubrique strong { font-weight: 700; }
        table.cahier { width: 100%; border-collapse: collapse; margin-bottom: 4pt; }
        table.cahier th { font-weight: 600; text-align: left; padding: 3pt 5pt; border: 0.5pt solid #8f98a6; background: #f1f3f6; font-size: 9.5pt; }
        table.cahier td { padding: 3pt 5pt; border: 0.5pt solid #aeb5c0; vertical-align: top; font-size: 9.5pt; line-height: 1.15; }
        table.cahier tr { page-break-inside: avoid; }
        .etiquette { font-weight: 600; }
        .petit { font-size: 8.5pt; color: #4d5868; }
        .multi { white-space: pre-line; }
        .vide { color: #4d5868; font-size: 9.5pt; margin: 4pt 0 6pt; }
        table.observations { width: 100%; border-collapse: collapse; margin-top: 6pt; page-break-inside: avoid; }
        table.observations td { width: 50%; vertical-align: top; border: 0.5pt solid #8f98a6; padding: 4pt 6pt; font-size: 9.5pt; line-height: 1.15; }
        table.observations .titre { font-weight: 700; margin-bottom: 3pt; }
        table.observations .une { margin-bottom: 4pt; }
        /* Sans observation enregistrée : la place d'écrire à la main, comme sur le cahier papier. */
        table.observations .place { height: 54pt; }
    </style>

    <table class="identite"><tr>
        <td><strong>Enseignant :</strong> {{ $personnel->nomComplet() }}</td>
        <td><strong>Matière :</strong> {{ $matiere->libelle }}</td>
        <td><strong>{{ count($cahier['classes']) > 1 ? 'Classes' : 'Classe' }} :</strong> {{ $cahier['classes'] === [] ? '—' : implode(', ', $cahier['classes']) }}</td>
    </tr></table>

    @if ($cahier['periodes'] === [])
        <p class="vide">Aucune période n’est encore commencée.</p>
    @endif

    @foreach ($cahier['periodes'] as $bloc)
        <h2 class="periode">{{ $bloc['periode']->libelle }} <span>du {{ $bloc['periode']->date_debut->format('d/m/Y') }} au {{ $bloc['periode']->date_fin->format('d/m/Y') }}</span></h2>

        @forelse ($bloc['sections'] as $section)
            <div class="rubrique">
                @if ($section['competence'] !== null || $section['theme'] !== null)
                    <strong>Compétence visée :</strong> {{ $section['competence'] ?? '—' }}<br>
                    <strong>Thème :</strong> {{ $section['theme'] ?? '—' }}
                @else
                    <strong>Séances hors progression</strong>
                @endif
            </div>
            <table class="cahier">
                <thead><tr>
                    <th style="width: 52pt;">Classe</th>
                    <th style="width: 104pt;">Date et horaire</th>
                    <th>Activités et objectifs</th>
                    <th style="width: 76pt;">Signature</th>
                </tr></thead>
                <tbody>
                    @foreach ($section['lignes'] as $ligne)
                        <tr>
                            <td>{{ implode(', ', $ligne['classes']) }}</td>
                            <td>
                                @foreach ($ligne['seances'] as $seance)
                                    <div>@if (count($ligne['classes']) > 1)<span class="etiquette">{{ $seance['classe'] }}</span> · @endif{{ ucfirst($seance['date']->translatedFormat('D d/m/Y')) }}<br><span class="petit">{{ $seance['debut'] }} – {{ $seance['fin'] }}</span></div>
                                @endforeach
                            </td>
                            <td>
                                @if ($ligne['activite'])<div><span class="etiquette">Activité :</span> {{ $ligne['activite'] }}</div>@endif
                                <div><span class="etiquette">Titre de la leçon :</span> {{ $ligne['titre'] }}</div>
                                @if ($ligne['objectifs'])<div class="multi"><span class="etiquette">Objectif(s) d’apprentissage :</span> {{ $ligne['objectifs'] }}</div>@endif
                                @if ($ligne['support'])<div><span class="etiquette">Support :</span> {{ $ligne['support'] }}</div>@endif
                                @if ($ligne['contenu'])<div class="petit multi">{{ $ligne['contenu'] }}</div>@endif
                                @if ($ligne['travail'])<div class="petit"><span class="etiquette">Travail à faire :</span> {{ $ligne['travail'] }}</div>@endif
                            </td>
                            <td class="petit">
                                Écrit le {{ $ligne['ecrit_le']->format('d/m/Y') }}<br>
                                @if ($ligne['visees'] === $ligne['pages'])
                                    Visé le {{ $ligne['vise_le']?->format('d/m/Y') }}
                                @elseif ($ligne['visees'] > 0)
                                    Visé : {{ $ligne['visees'] }} {{ $ligne['visees'] > 1 ? 'séances' : 'séance' }} sur {{ $ligne['pages'] }}
                                @else
                                    Non visé
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @empty
            <p class="vide">Aucune séance écrite pendant cette période.</p>
        @endforelse

        <table class="observations"><tr>
            @foreach ([NatureObservation::Inspection, NatureObservation::Direction] as $nature)
                <td>
                    <div class="titre">{{ $nature->titre() }}</div>
                    @forelse ($bloc['observations'][$nature->value] as $observation)
                        <div class="une">
                            <span class="petit">Le {{ $observation->date_observation->format('d/m/Y') }}, {{ $observation->observateur }}{{ $observation->fonction ? ', '.$observation->fonction : '' }} :</span>
                            <div class="multi">{{ $observation->texte }}</div>
                        </div>
                    @empty
                        <div class="place"></div>
                    @endforelse
                </td>
            @endforeach
        </tr></table>
    @endforeach
@endsection
