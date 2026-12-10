<?php

namespace App\Domaine\Eleves\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\TypeInscription;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\PieceFournie;
use App\Domaine\Eleves\Modeles\Tuteur;
use App\Domaine\Evaluations\Enums\DecisionAnnuelle;
use App\Domaine\Evaluations\Enums\StatutConseil;
use App\Domaine\Evaluations\Modeles\DecisionConseil;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Serie;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Réinscriptions (ELV-06, P-SEC-2) : les élèves de l'an dernier, classe par
 * classe, vers le niveau suivant (admis) ou le même niveau (redoublants), selon la
 * décision du conseil de fin d'année quand elle existe (EVA-12).
 */
final class Reinscriptions
{
    /** Choix de la réinscription : nouveau numéro donné par la famille (les deux autres : Responsables). */
    public const NUMERO_MODIFIE = 'modifie';

    public function __construct(
        private readonly EntiteCourante $entiteCourante,
        private readonly Inscriptions $inscriptions,
        private readonly Responsables $responsables,
    ) {}

    /** Année précédente qui a des inscriptions dans l'entité. */
    public function anneeSource(AnneeScolaire $cible): ?AnneeScolaire
    {
        return AnneeScolaire::query()->where('libelle', '<', $cible->libelle)->orderByDesc('libelle')->get()
            ->first(fn (AnneeScolaire $annee) => Inscription::query()->where('annee_scolaire_id', $annee->id)->exists());
    }

    /**
     * Une ligne par élève inscrit (et toujours présent) en fin d'année source.
     *
     * @return Collection<int, array{source: Inscription, deja: ?Inscription, niveauAdmis: ?Niveau, classeAdmis: ?Classe, classeRedoublement: ?Classe, decision: ?DecisionAnnuelle}>
     */
    public function propositions(AnneeScolaire $source, AnneeScolaire $cible, ?int $classeId = null): Collection
    {
        $inscrits = Inscription::query()->actives()
            ->with(['eleve.tuteurs', 'classe.niveau.niveauSuivant', 'classe.serie'])
            ->where('annee_scolaire_id', $source->id)
            ->when($classeId, fn ($q) => $q->where('classe_id', $classeId))
            ->get()
            ->sortBy(fn (Inscription $i) => $i->eleve->nom.' '.$i->eleve->prenoms)
            ->values();

        // Décision retenue par le conseil de fin d'année (EVA-12) et série d'orientation.
        $decisions = DecisionConseil::query()->whereIn('inscription_id', $inscrits->modelKeys())
            ->whereHas('conseil', fn ($q) => $q->where('avec_decisions_annuelles', true)->whereIn('statut', StatutConseil::figes()))
            ->get()->keyBy('inscription_id');

        // Déjà réinscrits pour l'année cible, ici ou dans une autre entité du groupe (RG-ELV-01).
        $deja = $this->entiteCourante->sansCloisonnement(fn () => Inscription::query()->with('classe')
            ->where('annee_scolaire_id', $cible->id)->whereIn('eleve_id', $inscrits->pluck('eleve_id'))->get()->keyBy('eleve_id'));

        // Classe la moins chargée et séries d'un niveau : cherchées une fois par niveau et série,
        // pas deux fois par élève (40 élèves = 80 recherches auparavant).
        $moinsChargees = [];
        $moinsChargee = function (Niveau $niveau, ?int $serieId) use ($cible, &$moinsChargees): ?Classe {
            $cle = $niveau->id.'|'.$serieId;
            if (! array_key_exists($cle, $moinsChargees)) {
                $moinsChargees[$cle] = $this->moinsChargee($cible, $niveau, $serieId);
            }

            return $moinsChargees[$cle];
        };
        $series = [];

        return $inscrits->map(function (Inscription $inscription) use ($deja, $decisions, $moinsChargee, &$series) {
            $niveau = $inscription->classe->niveau;
            $suivant = $niveau->niveauSuivant;
            $proposition = $decisions->get($inscription->id)->proposition ?? [];
            $decision = DecisionAnnuelle::tryFrom((string) ($proposition['decision_retenue'] ?? ''));
            // La série d'orientation du conseil, sinon celle de la classe si elle existe au niveau suivant (1ère D → Tle D).
            $serieSuivante = $suivant && $suivant->avec_serie ? ($proposition['serie_retenue'] ?? $inscription->classe->serie_id) : null;
            if ($suivant && $suivant->avec_serie) {
                $series[$suivant->id] ??= $suivant->series()->pluck('series.id')->map(fn ($id) => (int) $id)->all();
                if ($serieSuivante === null || ! in_array((int) $serieSuivante, $series[$suivant->id], true)) {
                    $serieSuivante = false;
                }
            }

            return [
                'source' => $inscription,
                'deja' => $deja->get($inscription->eleve_id),
                'niveauAdmis' => $suivant,
                'classeAdmis' => $suivant && $serieSuivante !== false ? $moinsChargee($suivant, (int) $serieSuivante ?: null) : null,
                'classeRedoublement' => $moinsChargee($niveau, $inscription->classe->serie_id),
                'decision' => $decision,
            ];
        });
    }

    /**
     * Réinscrit un élève : même statut et même régime que l'an dernier, options
     * gardées si elles sont proposées dans la nouvelle classe ; les pièces déjà
     * fournies restent acquises.
     *
     * S2-11, numéros recyclés par les opérateurs : pour chaque responsable, le numéro est
     * « confirme » avec la famille, « modifie » (nouveau numéro, confirmé) ou « a_verifier ».
     * Rien ne bloque : un numéro sans réponse est à vérifier ; le responsable apparaît alors sur
     * l'accueil du secrétariat et ne reçoit plus de SMS automatique.
     *
     * @param  array<int|string, array{etat?: ?string, telephone?: ?string}>  $numeros  fiche du responsable => choix
     */
    public function reinscrire(Inscription $source, Classe $cible, bool $redouble, User $auteur, array $numeros = []): Inscription
    {
        $source->loadMissing(['classe.niveau', 'anneeScolaire', 'options', 'piecesFournies']);
        $cible->loadMissing(['anneeScolaire', 'niveau']);

        if ($cible->anneeScolaire->libelle <= $source->anneeScolaire->libelle) {
            throw new RegleMetierException('La réinscription se fait pour une année suivante.');
        }

        $niveauAttendu = $redouble ? $source->classe->niveau : $source->classe->niveau->niveauSuivant;
        if ($niveauAttendu === null) {
            throw new RegleMetierException("{$source->eleve->prenoms} termine sa scolarité en {$source->classe->niveau->code} : il n'y a pas de niveau suivant.");
        }
        if ($cible->niveau_id !== $niveauAttendu->id) {
            throw new RegleMetierException("{$source->eleve->prenoms} doit être réinscrit en {$niveauAttendu->code}".($redouble ? ' (redoublement)' : '').", pas en {$cible->niveau->code}.");
        }

        $proposees = $this->inscriptions->optionsProposees($cible)->flatten(1)->pluck('id');

        return DB::transaction(function () use ($source, $cible, $redouble, $auteur, $proposees, $numeros) {
            $this->noterNumeros($source, $numeros, $auteur);
            $inscription = $this->inscriptions->inscrire([
                'eleve_id' => $source->eleve_id,
                'classe_id' => $cible->id,
                'type' => TypeInscription::Reinscription->value,
                'statut_affectation' => $source->statut_affectation->value,
                'regime' => $source->regime->value,
                'redoublant' => $redouble,
                'ref_decision_affectation' => $source->ref_decision_affectation,
                'options' => $source->options->pluck('id')->intersect($proposees)->values()->all(),
            ], $auteur)['inscription'];

            $exigees = $this->inscriptions->pieces($inscription)->pluck('piece.id');
            foreach ($source->piecesFournies->whereIn('piece_requise_id', $exigees) as $piece) {
                PieceFournie::query()->create([
                    'inscription_id' => $inscription->id,
                    'piece_requise_id' => $piece->piece_requise_id,
                    'recue_le' => $piece->recue_le->toDateString(),
                    'fichier_chemin' => $piece->fichier_chemin,
                    'recue_par' => $piece->recue_par,
                ]);
            }
            $this->inscriptions->recalculerDossier($inscription);

            return $inscription->refresh();
        });
    }

    /**
     * Responsables dont le numéro n'a reçu aucun choix : la secrétaire choisit elle-même
     * (Confirmé, Modifié ou À vérifier plus tard), rien n'est présélectionné.
     *
     * @param  array<int|string, array{etat?: ?string, telephone?: ?string}>  $numeros
     * @return list<string> noms des responsables sans choix
     */
    public function numerosSansChoix(Inscription $source, array $numeros): array
    {
        $valeurs = [Responsables::NUMERO_CONFIRME, self::NUMERO_MODIFIE, Responsables::NUMERO_A_VERIFIER];

        return $source->eleve->tuteurs()->get()
            ->reject(fn (Tuteur $tuteur) => in_array($numeros[$tuteur->id]['etat'] ?? null, $valeurs, true))
            ->map(fn (Tuteur $tuteur) => $tuteur->nomComplet())
            ->values()->all();
    }

    /** @param  array<int|string, array{etat?: ?string, telephone?: ?string}>  $numeros */
    private function noterNumeros(Inscription $source, array $numeros, User $auteur): void
    {
        foreach ($source->eleve->tuteurs()->get() as $tuteur) {
            $choix = $numeros[$tuteur->id] ?? [];
            $etat = $choix['etat'] ?? null;
            if ($etat === self::NUMERO_MODIFIE) {
                $telephone = trim((string) ($choix['telephone'] ?? ''));
                if ($telephone === '') {
                    throw new RegleMetierException('indiquez le nouveau numéro de '.$tuteur->nomComplet().'.');
                }
                // Le numéro corrigé avec la famille est confirmé (Responsables::modifierTuteur).
                $this->responsables->modifierTuteur($tuteur, ['telephone' => $telephone] + $tuteur->only(['civilite', 'nom', 'prenoms', 'telephone_2', 'email', 'profession', 'adresse']));
                $this->responsables->marquerNumero($tuteur->refresh(), Responsables::NUMERO_CONFIRME, $auteur);
            } else {
                $this->responsables->marquerNumero($tuteur, $etat === Responsables::NUMERO_CONFIRME ? Responsables::NUMERO_CONFIRME : Responsables::NUMERO_A_VERIFIER, $auteur);
            }
        }
    }

    private function moinsChargee(AnneeScolaire $annee, Niveau $niveau, ?int $serieId): ?Classe
    {
        $serie = $serieId ? Serie::query()->find($serieId) : null;

        return $this->inscriptions->classesProposees($annee, $niveau, $serie)->first();
    }
}
