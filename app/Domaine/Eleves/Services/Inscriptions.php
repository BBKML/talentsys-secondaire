<?php

namespace App\Domaine\Eleves\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Enums\Regime;
use App\Domaine\Eleves\Enums\StatutAffectation;
use App\Domaine\Eleves\Enums\TypeInscription;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\PieceFournie;
use App\Domaine\Eleves\Modeles\PieceRequise;
use App\Domaine\Finances\Services\Obligations;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Option;
use App\Domaine\Pedagogie\Modeles\Programme;
use App\Domaine\Pedagogie\Modeles\Serie;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as Liste;
use Illuminate\Support\Facades\DB;

/**
 * Inscription d'un élève (ELV-04, P-SEC-1) en une seule opération : fiche de
 * l'élève (nouvelle ou existante), responsables, classe, options, pièces.
 */
final class Inscriptions
{
    public function __construct(
        private readonly EntiteCourante $entiteCourante,
        private readonly Eleves $eleves,
        private readonly Responsables $responsables,
        private readonly Numerotation $numerotation,
        private readonly Obligations $obligations,
        private readonly Parcours $parcours,
    ) {}

    /**
     * Effectif de chaque classe de l'année : inscriptions actives (§11 du modèle).
     *
     * @return Liste<int, int> classe_id => effectif
     */
    public function effectifs(AnneeScolaire $annee): Liste
    {
        return Inscription::query()->actives()->where('annee_scolaire_id', $annee->id)
            ->selectRaw('classe_id, COUNT(*) AS effectif')->groupBy('classe_id')
            ->pluck('effectif', 'classe_id')->map(fn ($n) => (int) $n);
    }

    /**
     * Classes d'un niveau et d'une série, la moins chargée en premier (P-SEC-1).
     *
     * @return Collection<int, Classe>
     */
    public function classesProposees(AnneeScolaire $annee, Niveau $niveau, ?Serie $serie): Collection
    {
        $effectifs = $this->effectifs($annee);

        return Classe::query()->enService()
            ->where('annee_scolaire_id', $annee->id)
            ->where('niveau_id', $niveau->id)
            ->where('serie_id', $serie?->id)
            ->orderBy('nom')
            ->get()
            ->each(fn (Classe $classe) => $classe->setAttribute('effectif', $effectifs->get($classe->id, 0)))
            ->sortBy(fn (Classe $classe) => [$classe->getAttribute('effectif') / max(1, $classe->capacite), $classe->nom])
            ->values();
    }

    /**
     * Options proposées pour une classe, regroupées : celles qui s'excluent forment
     * un groupe (« LV2 » : un seul choix), les autres sont libres.
     *
     * @return Liste<string, Collection<int, Option>>
     */
    public function optionsProposees(Classe $classe): Liste
    {
        $ids = Programme::query()
            ->where('annee_scolaire_id', $classe->annee_scolaire_id)
            ->where('niveau_id', $classe->niveau_id)
            ->where('serie_cle', $classe->serie_id ?? 0)
            ->whereNotNull('option_id')
            ->pluck('option_id')->unique();

        return Option::query()->actives()->whereIn('id', $ids)->orderBy('libelle')->get()
            ->groupBy(fn (Option $option) => $option->groupe_exclusif ?? 'Options');
    }

    /**
     * P-SEC-1. Données : `eleve_id` (élève déjà connu) ou `identite` (nouvel élève,
     * avec `autre_personne_confirmee`), `responsables` (nouvel élève), `classe_id`,
     * `type`, `statut_affectation`, `regime`, `redoublant`, `options`, `ref_decision_affectation`.
     *
     * @param  array<string, mixed>  $donnees
     * @return array{inscription: Inscription, avertissements: list<string>}
     */
    public function inscrire(array $donnees, User $auteur, ?CarbonImmutable $le = null): array
    {
        $classe = Classe::query()->with(['anneeScolaire', 'niveau'])->find($donnees['classe_id'] ?? 0)
            ?? throw new RegleMetierException('Choisissez la classe.');
        $annee = $classe->anneeScolaire;
        $annee->exigerModifiable();
        if ($classe->archivee) {
            throw new RegleMetierException("La classe {$classe->nom} est archivée.");
        }

        $type = TypeInscription::tryFrom((string) ($donnees['type'] ?? '')) ?? throw new RegleMetierException("Choisissez le type d'inscription.");
        $statut = StatutAffectation::tryFrom((string) ($donnees['statut_affectation'] ?? '')) ?? throw new RegleMetierException('Indiquez si l’élève est affecté ou non affecté.');
        $regime = Regime::tryFrom((string) ($donnees['regime'] ?? '')) ?? throw new RegleMetierException('Choisissez le régime.');
        $options = $this->verifierOptions($classe, array_map('intval', (array) ($donnees['options'] ?? [])));
        $existant = isset($donnees['eleve_id']) ? Eleve::query()->findOrFail((int) $donnees['eleve_id']) : null;

        if ($existant !== null) {
            $this->refuserSiDejaInscrit($existant, $annee);
        }
        // RG-FIN-02 : sans tarif pour un frais obligatoire, on n'inscrit pas.
        if ($tarifManquant = $this->obligations->tarifManquant($classe, $statut, $regime)) {
            throw new RegleMetierException($tarifManquant);
        }

        // ELV-14 : dernière année avant l'arrivée, facultative, contrôlée avant d'inscrire.
        $anterieur = array_filter(array_map(fn ($v) => trim((string) $v), (array) ($donnees['parcours_anterieur'] ?? [])), fn ($v) => $v !== '');
        if ($anterieur !== []) {
            $this->parcours->valider($anterieur);
        }

        $inscription = DB::transaction(function () use ($donnees, $auteur, $le, $classe, $annee, $type, $statut, $regime, $options, $existant, $anterieur) {
            $eleve = $existant ?? $this->eleves->creer(
                (array) ($donnees['identite'] ?? []),
                $this->numerotation->matriculeEleve($annee),
                (bool) ($donnees['autre_personne_confirmee'] ?? false),
            );

            if ($existant === null) {
                $responsables = array_values(array_filter((array) ($donnees['responsables'] ?? []), fn ($r) => trim((string) ($r['telephone'] ?? '')) !== ''));
                if ($responsables === []) {
                    throw new RegleMetierException('Indiquez au moins un responsable joignable par téléphone.');
                }
                foreach ($responsables as $index => $responsable) {
                    $this->responsables->rattacher($eleve, $responsable, [
                        'lien' => (string) ($responsable['lien'] ?? ''),
                        'contact_prioritaire' => $index === 0,
                        'responsable_financier' => $index === 0 || (bool) ($responsable['responsable_financier'] ?? false),
                    ]);
                }
            }

            $inscription = Inscription::query()->create([
                'annee_scolaire_id' => $annee->id,
                'eleve_id' => $eleve->id,
                'classe_id' => $classe->id,
                'numero' => $this->numerotation->numeroInscription($annee, $this->entiteCourante->pourSaisie()),
                'type' => $type,
                'statut_affectation' => $statut,
                'regime' => $regime,
                'redoublant' => (bool) ($donnees['redoublant'] ?? false),
                'date_inscription' => ($le ?? CarbonImmutable::today())->toDateString(),
                'ref_decision_affectation' => $statut === StatutAffectation::Affecte ? (trim((string) ($donnees['ref_decision_affectation'] ?? '')) ?: null) : null,
                'etat' => EtatInscription::Active,
                'creee_par' => $auteur->id,
            ]);
            $inscription->options()->sync($options);
            $this->recalculerDossier($inscription);
            // FIN-04 : frais obligatoires et facultatifs choisis (null = ceux proposés d'office).
            $this->obligations->generer($inscription, $auteur, array_key_exists('frais_facultatifs', $donnees)
                ? array_values(array_map('intval', (array) $donnees['frais_facultatifs'])) : null);
            if ($anterieur !== []) {
                $this->parcours->enregistrer($eleve, $anterieur, $auteur);
            }

            return $inscription;
        });

        return ['inscription' => $inscription->refresh(), 'avertissements' => $this->avertissements($classe)];
    }

    /**
     * Correction d'une inscription sans changer de classe : statut, régime,
     * redoublement, options, référence d'affectation.
     *
     * @param  array<string, mixed>  $donnees
     */
    public function corriger(Inscription $inscription, array $donnees, User $auteur): void
    {
        $inscription->anneeScolaire->exigerModifiable();
        $statut = StatutAffectation::tryFrom((string) ($donnees['statut_affectation'] ?? '')) ?? throw new RegleMetierException('Indiquez si l’élève est affecté ou non affecté.');
        $options = $this->verifierOptions($inscription->classe, array_map('intval', (array) ($donnees['options'] ?? [])));

        DB::transaction(function () use ($inscription, $donnees, $statut, $options, $auteur) {
            $inscription->update([
                'statut_affectation' => $statut,
                'regime' => Regime::tryFrom((string) ($donnees['regime'] ?? '')) ?? throw new RegleMetierException('Choisissez le régime.'),
                'redoublant' => (bool) ($donnees['redoublant'] ?? false),
                'ref_decision_affectation' => $statut === StatutAffectation::Affecte ? (trim((string) ($donnees['ref_decision_affectation'] ?? '')) ?: null) : null,
            ]);
            $inscription->options()->sync($options);
            $this->recalculerDossier($inscription);
            // RG-ELV-06 : les frais suivent le nouveau statut ou le nouveau régime.
            $this->obligations->recalculer($inscription, $auteur);
        });
    }

    /**
     * Pièces exigées pour l'inscription, avec celles déjà reçues (ELV-05).
     *
     * @return Liste<int, array{piece: PieceRequise, fournie: ?PieceFournie}>
     */
    public function pieces(Inscription $inscription): Liste
    {
        $inscription->loadMissing('classe.niveau');
        $fournies = PieceFournie::query()->where('inscription_id', $inscription->id)->get()->keyBy('piece_requise_id');

        return PieceRequise::query()->where('actif', true)->orderBy('id')->get()
            ->filter(fn (PieceRequise $piece) => $piece->exigeePour($inscription) || $fournies->has($piece->id))
            ->map(fn (PieceRequise $piece) => ['piece' => $piece, 'fournie' => $fournies->get($piece->id)])
            ->values();
    }

    /**
     * Pièces encore attendues de chaque dossier incomplet d'une page de liste (critique du 19/12 :
     * « 2 pièces manquantes » plutôt que « Incomplet » sur chaque ligne). Deux lectures pour toute la page.
     *
     * @param  iterable<Inscription>  $inscriptions
     * @return array<int, int> nombre de pièces manquantes par inscription incomplète
     */
    public function piecesManquantes(iterable $inscriptions): array
    {
        $incompletes = new Collection(array_values(array_filter(
            is_array($inscriptions) ? $inscriptions : iterator_to_array($inscriptions, false),
            fn (Inscription $inscription) => ! $inscription->dossier_complet,
        )));
        if ($incompletes->isEmpty()) {
            return [];
        }
        $incompletes->loadMissing('classe.niveau');
        $pieces = PieceRequise::query()->where('actif', true)->get();
        $fournies = PieceFournie::query()->whereIn('inscription_id', $incompletes->modelKeys())->get(['inscription_id', 'piece_requise_id'])
            ->groupBy('inscription_id')->map(fn (Liste $lignes) => $lignes->pluck('piece_requise_id')->all());

        return $incompletes->mapWithKeys(fn (Inscription $inscription) => [$inscription->id => $pieces
            ->filter(fn (PieceRequise $piece) => $piece->exigeePour($inscription) && ! in_array($piece->id, $fournies->get($inscription->id, []), true))
            ->count()])->all();
    }

    /** @param  string|null  $fichier  scan de la pièce (pièce envoyée depuis le portail et acceptée) */
    public function marquerPiece(Inscription $inscription, PieceRequise $piece, bool $recue, User $auteur, ?string $fichier = null): void
    {
        DB::transaction(function () use ($inscription, $piece, $recue, $auteur, $fichier) {
            $existante = PieceFournie::query()->where('inscription_id', $inscription->id)->where('piece_requise_id', $piece->id)->first();

            if ($recue && $existante === null) {
                PieceFournie::query()->create([
                    'inscription_id' => $inscription->id,
                    'piece_requise_id' => $piece->id,
                    'recue_le' => CarbonImmutable::today()->toDateString(),
                    'fichier_chemin' => $fichier,
                    'recue_par' => $auteur->id,
                ]);
            } elseif ($recue && $fichier !== null && $existante->fichier_chemin === null) {
                $existante->update(['fichier_chemin' => $fichier]);
            } elseif (! $recue && $existante !== null) {
                $existante->delete();
            }

            $this->recalculerDossier($inscription);
        });
    }

    /** Copie « dossier complet » pour les listes (§11 du modèle de données). */
    public function recalculerDossier(Inscription $inscription): void
    {
        $complet = $this->pieces($inscription)->every(fn (array $ligne) => $ligne['fournie'] !== null);

        if ($inscription->dossier_complet !== $complet) {
            $inscription->update(['dossier_complet' => $complet]);
        }
    }

    /**
     * RG-STR-06 : dépasser la capacité avertit sans bloquer.
     *
     * @return list<string>
     */
    public function avertissements(Classe $classe): array
    {
        $effectif = $this->effectifs($classe->anneeScolaire)->get($classe->id, 0);

        return $effectif > $classe->capacite
            ? ["La classe {$classe->nom} compte désormais $effectif élèves pour {$classe->capacite} places."]
            : [];
    }

    /** RG-ELV-01 : une seule inscription par an dans tout le groupe. */
    public function refuserSiDejaInscrit(Eleve $eleve, AnneeScolaire $annee): void
    {
        $inscription = $this->entiteCourante->sansCloisonnement(fn () => Inscription::query()
            ->with(['classe', 'entite'])->where('eleve_id', $eleve->id)->where('annee_scolaire_id', $annee->id)->first());

        if ($inscription !== null) {
            $ici = $this->entiteCourante->ids() === [$inscription->entite_id];
            throw new RegleMetierException($ici
                ? "{$eleve->nomComplet()} est déjà inscrit en {$inscription->classe->nom} pour {$annee->libelle}."
                : "{$eleve->nomComplet()} est déjà inscrit pour {$annee->libelle} dans un autre établissement du groupe ({$this->nomEntite($inscription->entite_id)}).");
        }
    }

    /**
     * Options choisies : proposées pour la classe, une seule par groupe exclusif.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function verifierOptions(Classe $classe, array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        $proposees = $this->optionsProposees($classe)->flatten(1)->keyBy('id');

        foreach ($ids as $id) {
            if (! $proposees->has($id)) {
                throw new RegleMetierException("Cette option n'est pas proposée en {$classe->nom}.");
            }
        }

        $parGroupe = collect($ids)->map(fn (int $id) => $proposees->get($id))->filter(fn (Option $o) => $o->groupe_exclusif !== null)->groupBy('groupe_exclusif');
        foreach ($parGroupe as $groupe => $choix) {
            if ($choix->count() > 1) {
                throw new RegleMetierException("Une seule option $groupe par élève.");
            }
        }

        return $ids;
    }

    private function nomEntite(int $id): string
    {
        return (string) Entite::query()->whereKey($id)->value('nom');
    }
}
