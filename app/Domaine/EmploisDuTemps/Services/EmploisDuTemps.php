<?php

namespace App\Domaine\EmploisDuTemps\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\EmploisDuTemps\Modeles\CoursPlanifie;
use App\Domaine\EmploisDuTemps\Modeles\Creneau;
use App\Domaine\EmploisDuTemps\Modeles\EmploiDuTemps;
use App\Domaine\EmploisDuTemps\Modeles\Generation;
use App\Domaine\EmploisDuTemps\Modeles\IndisponibilitePersonnel;
use App\Domaine\Pedagogie\Modeles\Affectation;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Programme;
use App\Domaine\Pedagogie\Modeles\Salle;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\EntiteCourante;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Emplois du temps (ENS-01) : versions datées, placement des cours à partir des affectations,
 * conflits détectés pendant la saisie (RG-ENS-02, CA-ENS-01), publication.
 * Un enseignant, une salle ou une classe n'a jamais deux cours sur le même créneau, sauf deux
 * matières d'options différentes (l'allemand et l'espagnol enseignés aux deux moitiés d'une classe).
 */
final class EmploisDuTemps
{
    public function __construct(private readonly EntiteCourante $entiteCourante, private readonly Ouvertures $ouvertures) {}

    /**
     * Nouvel emploi du temps ; « copier » reprend les cours d'une version existante.
     *
     * @param  array<string, mixed>  $donnees  libelle, valide_du, valide_au, alternance, lundi_semaine_a
     */
    public function creer(array $donnees, int $entiteId, User $auteur, ?EmploiDuTemps $copier = null): EmploiDuTemps
    {
        $this->exigerGestion($auteur);
        $annee = AnneeScolaire::active() ?? throw new RegleMetierException('Aucune année active : activez l’année avant de préparer l’emploi du temps.');
        $valeurs = $this->valeurs($donnees, $annee);

        return DB::transaction(function () use ($valeurs, $entiteId, $annee, $auteur, $copier) {
            $emploi = EmploiDuTemps::query()->create($valeurs + ['entite_id' => $entiteId, 'annee_scolaire_id' => $annee->id, 'cree_par' => $auteur->id]);
            if ($copier !== null) {
                foreach ($copier->cours as $cours) {
                    $emploi->cours()->create($cours->only(['entite_id', 'classe_id', 'matiere_id', 'personnel_id', 'salle_id', 'jour', 'creneau_id', 'epingle'])
                        + ['semaine' => $emploi->alternance ? $cours->semaine : null]);
                }
            }

            return $emploi;
        });
    }

    /**
     * Un brouillon se modifie librement. Une version publiée (D-EDT-23, P3) ne change plus que de
     * nom et de date de fin : la fin peut être fixée à aujourd'hui ou plus tard, jamais avant.
     *
     * @param  array<string, mixed>  $donnees
     */
    public function modifier(EmploiDuTemps $emploi, array $donnees, User $auteur): void
    {
        $this->exigerGestion($auteur);
        $valeurs = $this->valeurs($donnees, AnneeScolaire::query()->findOrFail($emploi->annee_scolaire_id));
        if ($emploi->estPublie()) {
            $emploi->fill($valeurs);
            if (array_diff(array_keys($emploi->getDirty()), EmploiDuTemps::MODIFIABLES_UNE_FOIS_PUBLIE) !== []) {
                $emploi->refresh();
                throw new RegleMetierException('Cet emploi du temps est publié : seuls son nom et sa date de fin peuvent changer. Pour le reste (début, semaines A/B, cours), créez une nouvelle version à partir de la date voulue.');
            }
        }
        DB::transaction(function () use ($emploi, $valeurs) {
            $emploi->update($valeurs);
            if ($emploi->estPublie()) {
                $this->verifierChevauchement($emploi);

                return;
            }
            // Écriture en masse réservée aux brouillons (§ 2.4) : ne plus alterner efface les semaines A/B.
            if (! $emploi->alternance) {
                $emploi->cours()->whereNotNull('semaine')->update(['semaine' => null]);
            }
        });
    }

    /**
     * Publie : visible des enseignants, des parents et de l'appel par séance. Une seule opération
     * sous verrous, règles revérifiées, version en vigueur arrêtée la veille (service Publication).
     */
    public function publier(EmploiDuTemps $emploi, User $auteur, ?string $motif = null, bool $reporterADemain = false): void
    {
        $this->exigerGestion($auteur);
        app(Publication::class)->publier($emploi, $auteur, $motif, $reporterADemain);
        $emploi->refresh();
    }

    /**
     * Brouillon produit par une génération (§ 2.7) : jamais publié ici. Pour une modification
     * exceptionnelle, la version de base est recopiée par la copie ordinaire (classes protégées
     * comprises) ; seuls les cours des classes recalculées sont remplacés par ceux du calcul.
     * Les classes protégées sont comparées champ par champ avant l'enregistrement : une différence
     * annule tout.
     *
     * @param  array<string, mixed>  $donnees  libelle, valide_du, valide_au, alternance, lundi_semaine_a
     * @param  list<array{classe: int, matiere: int, enseignant: int, salle: int|null, jour: int, creneau: int, semaine: string|null, epingle: bool}>  $seances
     * @param  list<int>  $classesCalculees
     */
    public function brouillonCalcule(array $donnees, int $entiteId, User $auteur, ?EmploiDuTemps $base, array $seances, array $classesCalculees): EmploiDuTemps
    {
        return DB::transaction(function () use ($donnees, $entiteId, $auteur, $base, $seances, $classesCalculees) {
            $brouillon = $this->creer($donnees, $entiteId, $auteur, $base);
            $this->exigerBrouillon($brouillon);
            // Écriture en masse réservée aux brouillons (§ 2.4) : celui-ci vient d'être créé.
            $brouillon->cours()->whereIn('classe_id', $classesCalculees)->delete();
            $lignes = [];
            $maintenant = now();
            foreach ($seances as $s) {
                if (! in_array($s['classe'], $classesCalculees, true)) {
                    continue;
                }
                $lignes[] = [
                    'entite_id' => $entiteId, 'emploi_du_temps_id' => $brouillon->id, 'classe_id' => $s['classe'], 'matiere_id' => $s['matiere'],
                    'personnel_id' => $s['enseignant'], 'salle_id' => $s['salle'], 'jour' => $s['jour'], 'creneau_id' => $s['creneau'],
                    'semaine' => $brouillon->alternance ? $s['semaine'] : null, 'epingle' => $s['epingle'], 'created_at' => $maintenant, 'updated_at' => $maintenant,
                ];
            }
            foreach (array_chunk($lignes, 500) as $paquet) {
                CoursPlanifie::query()->insert($paquet);
            }
            if ($base !== null) {
                $ecarts = $this->differencesProtegees($base, $brouillon, $classesCalculees);
                if ($ecarts !== []) {
                    throw new RegleMetierException('Les classes protégées ne sont pas identiques à la version de base ('.$ecarts[0].') : rien n’est enregistré.');
                }
            }

            return $brouillon;
        });
    }

    /**
     * CA-EDT-12 : les cours des classes non recalculées, comparés champ par champ (jour, créneau,
     * matière, enseignant, salle, semaine) entre deux versions. Rend les différences, en clair.
     *
     * @param  list<int>  $classesCalculees
     * @return list<string>
     */
    public function differencesProtegees(EmploiDuTemps $base, EmploiDuTemps $autre, array $classesCalculees): array
    {
        $lire = fn (EmploiDuTemps $e) => $e->cours()->with('classe')->whereNotIn('classe_id', $classesCalculees ?: [0])->get()
            ->map(fn (CoursPlanifie $c) => [$c->classe->nom, implode('|', [$c->classe_id, $c->jour, $c->creneau_id, $c->matiere_id, $c->personnel_id, $c->salle_id ?? 0, $c->semaine ?? ''])]);
        $avant = $lire($base);
        $apres = $lire($autre);
        $cles = fn (Collection $l) => $l->pluck(1)->sort()->values()->all();
        if ($cles($avant) === $cles($apres)) {
            return [];
        }
        $clesAvant = $avant->pluck(1)->flip();
        $clesApres = $apres->pluck(1)->flip();
        $manquants = $avant->filter(fn (array $l) => ! $clesApres->has($l[1]));
        $ajoutes = $apres->filter(fn (array $l) => ! $clesAvant->has($l[1]));

        return $manquants->merge($ajoutes)->map(fn (array $l) => 'classe '.$l[0])->unique()->values()->all() ?: ['nombre de cours différent'];
    }

    /** Empreinte des cours d'une version (forme canonique, triée) : inscrite au journal à la publication. */
    public function empreinteCours(EmploiDuTemps $emploi): string
    {
        $lignes = CoursPlanifie::query()->withoutGlobalScopes()->where('emploi_du_temps_id', $emploi->id)
            ->get(['classe_id', 'matiere_id', 'personnel_id', 'salle_id', 'jour', 'creneau_id', 'semaine'])
            ->map(fn (CoursPlanifie $c) => implode('|', [$c->classe_id, $c->matiere_id, $c->personnel_id, $c->salle_id ?? 0, $c->jour, $c->creneau_id, $c->semaine ?? '']))
            ->sort()->values()->all();

        return hash('sha256', implode("\n", $lignes));
    }

    /**
     * Un brouillon se supprime avec ses cours ; un emploi du temps publié se remplace par une nouvelle
     * version. Brouillon d'une génération automatique : la génération reste à l'historique, abandonnée,
     * et celles qui en partaient perdent seulement ce point de départ.
     */
    public function supprimer(EmploiDuTemps $emploi, User $auteur): void
    {
        $this->exigerGestion($auteur);
        if ($emploi->estPublie()) {
            throw new RegleMetierException('Un emploi du temps publié ne se supprime pas : créez une nouvelle version à partir de la date voulue.');
        }
        DB::transaction(function () use ($emploi) {
            Generation::query()->where('emploi_produit_id', $emploi->id)->whereIn('statut', [Generation::EN_COURS, Generation::TERMINEE])
                ->update(['statut' => Generation::ABANDONNEE, 'en_cours_unique' => null, 'probleme' => null, 'etat' => null]);
            Generation::query()->where('emploi_produit_id', $emploi->id)->update(['emploi_produit_id' => null]);
            Generation::query()->where('emploi_base_id', $emploi->id)->update(['emploi_base_id' => null]);
            $emploi->cours()->delete();
            $emploi->delete();
        });
    }

    /**
     * Place un cours, du créneau « creneau_id » (début) au créneau « creneau_fin_id » (fin,
     * facultatif) : un cours de deux heures occupe deux créneaux consécutifs, enregistrés comme
     * deux séances (appel, cahier de textes et heures restent comptés par séance). Avec « cours »,
     * c'est le cours existant (toutes ses séances consécutives) qui est déplacé ou allongé.
     * L'enseignant est celui de l'affectation. Rend la première séance.
     *
     * @param  array<string, mixed>  $donnees  classe_id, matiere_id, salle_id, jour, creneau_id, creneau_fin_id, semaine
     */
    public function placer(EmploiDuTemps $emploi, array $donnees, User $auteur, ?CoursPlanifie $cours = null): CoursPlanifie
    {
        $this->exigerGestion($auteur);
        $this->exigerBrouillon($emploi);
        if ($cours !== null && $cours->emploi_du_temps_id !== $emploi->id) {
            throw new RegleMetierException('Ce cours appartient à une autre version de l’emploi du temps.');
        }
        $valeurs = $this->cours($emploi, $donnees);
        $plage = $this->plage($emploi, (int) $valeurs['creneau_id'], (int) ($donnees['creneau_fin_id'] ?? 0));
        $fermeture = $this->fermeture($emploi, $valeurs, $plage);
        if ($fermeture !== null) {
            throw new RegleMetierException($fermeture);
        }
        $anciens = $cours !== null ? $this->bloc($cours) : collect();
        $conflits = $this->conflitsPlage($emploi, $valeurs, $plage, $anciens->pluck('id')->all());
        if ($conflits !== []) {
            throw new RegleMetierException($conflits[0]);
        }

        return DB::transaction(function () use ($emploi, $valeurs, $plage, $anciens) {
            $seances = [];
            // Les séances existantes sont reprises dans l'ordre, les autres créées, le surplus retiré.
            foreach ($plage as $i => $creneau) {
                $ligne = ['creneau_id' => $creneau->id] + $valeurs;
                $existante = $anciens->get($i);
                if ($existante !== null) {
                    $existante->update($ligne);
                    $seances[] = $existante;
                } else {
                    $seances[] = $emploi->cours()->create($ligne + ['entite_id' => $emploi->entite_id]);
                }
            }
            $anciens->slice(count($plage))->each(fn (CoursPlanifie $c) => $c->delete());

            return $seances[0];
        });
    }

    /** Retire le cours de la grille, avec ses séances consécutives (un cours de deux heures disparaît en entier). */
    public function retirer(CoursPlanifie $cours, User $auteur): void
    {
        $this->exigerGestion($auteur);
        $this->exigerBrouillon($cours->emploiDuTemps);
        DB::transaction(fn () => $this->bloc($cours)->each(fn (CoursPlanifie $c) => $c->delete()));
    }

    /**
     * Épingle (ou libère) le cours entier, avec ses séances consécutives : le calcul automatique ne
     * le déplacera pas. Brouillon seulement.
     */
    public function epingler(CoursPlanifie $cours, bool $epingle, User $auteur): void
    {
        $this->exigerGestion($auteur);
        $this->exigerBrouillon($cours->emploiDuTemps);
        DB::transaction(fn () => $this->bloc($cours)->each(fn (CoursPlanifie $c) => $c->update(['epingle' => $epingle])));
    }

    /**
     * Le cours complet auquel appartient cette séance : les séances placées sur des créneaux
     * consécutifs du même jour, pour la même classe, la même matière, le même enseignant, la même
     * salle et les mêmes semaines. Dans l'ordre de la journée.
     *
     * @return Collection<int, CoursPlanifie>
     */
    public function bloc(CoursPlanifie $cours): Collection
    {
        $creneaux = $this->creneaux($cours->entite_id)->values();
        $voisins = CoursPlanifie::query()->where('emploi_du_temps_id', $cours->emploi_du_temps_id)->where('jour', $cours->jour)
            ->where('classe_id', $cours->classe_id)->where('matiere_id', $cours->matiere_id)->get()
            ->filter(fn (CoursPlanifie $c) => self::cle($c) === self::cle($cours))->keyBy('creneau_id');
        $position = $creneaux->search(fn (Creneau $c) => $c->id === $cours->creneau_id);
        if ($position === false) {
            return collect([$cours]);
        }
        [$debut, $fin] = [$position, $position];
        while ($debut > 0 && $voisins->has($creneaux[$debut - 1]->id) && self::enchaines($creneaux[$debut - 1], $creneaux[$debut])) {
            $debut--;
        }
        while ($fin < $creneaux->count() - 1 && $voisins->has($creneaux[$fin + 1]->id) && self::enchaines($creneaux[$fin], $creneaux[$fin + 1])) {
            $fin++;
        }

        return $creneaux->slice($debut, $fin - $debut + 1)->map(fn (Creneau $c) => $voisins->get($c->id))->values()->toBase();
    }

    /**
     * Cases fusionnées de la grille : un cours de plusieurs créneaux s'affiche d'un seul bloc
     * (seulement quand chaque case qu'il couvre ne contient que lui).
     *
     * @param  array<int, array<int, list<CoursPlanifie>>>  $cases  rendu de parCase()
     * @param  iterable<Creneau>  $creneaux  dans l'ordre de la journée
     * @return array{hauteur: array<int, array<int, int>>, masquees: array<int, array<int, true>>, fin: array<int, array<int, string>>}
     */
    public function fusions(array $cases, iterable $creneaux): array
    {
        $creneaux = collect($creneaux)->values();
        $fusions = ['hauteur' => [], 'masquees' => [], 'fin' => []];
        foreach ($cases as $jour => $parCreneau) {
            $i = 0;
            while ($i < $creneaux->count()) {
                $seul = self::seul($parCreneau[$creneaux[$i]->id] ?? []);
                $j = $i;
                while ($seul !== null && $j + 1 < $creneaux->count() && self::enchaines($creneaux[$j], $creneaux[$j + 1])
                    && ($suivant = self::seul($parCreneau[$creneaux[$j + 1]->id] ?? [])) !== null && self::cle($suivant) === self::cle($seul)) {
                    $fusions['masquees'][$jour][$creneaux[$j + 1]->id] = true;
                    $j++;
                }
                if ($j > $i) {
                    $fusions['hauteur'][$jour][$creneaux[$i]->id] = $j - $i + 1;
                    $fusions['fin'][$jour][$creneaux[$i]->id] = $creneaux[$j]->fin();
                }
                $i = $j + 1;
            }
        }

        return $fusions;
    }

    /**
     * CA-ENS-01 : les conflits du cours envisagé, dits en clair, avant tout enregistrement.
     *
     * @param  array<string, mixed>  $donnees
     * @return list<string>
     */
    public function apercuConflits(EmploiDuTemps $emploi, array $donnees, ?int $coursId = null): array
    {
        try {
            $valeurs = $this->cours($emploi, $donnees);
            $plage = $this->plage($emploi, (int) $valeurs['creneau_id'], (int) ($donnees['creneau_fin_id'] ?? 0));
            $cours = $coursId ? CoursPlanifie::query()->where('emploi_du_temps_id', $emploi->id)->find($coursId) : null;
            $fermeture = $this->fermeture($emploi, $valeurs, $plage);
            if ($fermeture !== null) {
                return [$fermeture];
            }

            return $this->conflitsPlage($emploi, $valeurs, $plage, $cours ? $this->bloc($cours)->pluck('id')->all() : []);
        } catch (RegleMetierException) {
            return [];
        }
    }

    /**
     * Les créneaux du début à la fin du cours. Un cours ne traverse pas une longue pause : au-delà
     * de 30 minutes entre deux créneaux (la pause de midi), ce sont deux cours.
     *
     * @return list<Creneau>
     */
    public function plage(EmploiDuTemps $emploi, int $debutId, int $finId = 0): array
    {
        $creneaux = $this->creneaux($emploi->entite_id)->values();
        $debut = $creneaux->search(fn (Creneau $c) => $c->id === $debutId);
        if ($debut === false) {
            throw new RegleMetierException('Choisissez l’heure de début du cours.');
        }
        $fin = $finId === 0 ? $debut : $creneaux->search(fn (Creneau $c) => $c->id === $finId);
        if ($fin === false) {
            throw new RegleMetierException('Choisissez l’heure de fin du cours.');
        }
        if ($fin < $debut) {
            throw new RegleMetierException('La fin du cours doit venir après son début.');
        }
        $plage = $creneaux->slice($debut, $fin - $debut + 1)->values();
        for ($i = 1; $i < $plage->count(); $i++) {
            if (! self::enchaines($plage[$i - 1], $plage[$i])) {
                throw new RegleMetierException('Un cours ne traverse pas la pause de '.$plage[$i - 1]->fin().' à '.$plage[$i]->debut().' : placez un cours avant et un autre après.');
            }
        }

        return $plage->all();
    }

    /**
     * Les fins possibles d'un cours qui commence à ce créneau : lui-même et les suivants, jusqu'à
     * la prochaine longue pause.
     *
     * @return list<Creneau>
     */
    public function finsPossibles(EmploiDuTemps $emploi, int $debutId): array
    {
        $creneaux = $this->creneaux($emploi->entite_id)->values();
        $i = $creneaux->search(fn (Creneau $c) => $c->id === $debutId);
        if ($i === false) {
            return [];
        }
        $fins = [$creneaux[$i]];
        while ($i + 1 < $creneaux->count() && self::enchaines($creneaux[$i], $creneaux[$i + 1])) {
            $fins[] = $creneaux[++$i];
        }

        return $fins;
    }

    /** Deux créneaux qui se suivent dans un même cours : 30 minutes de pause au plus (récréation). */
    public static function enchaines(Creneau $avant, Creneau $apres): bool
    {
        [$h1, $m1] = array_map('intval', explode(':', $avant->heure_fin));
        [$h2, $m2] = array_map('intval', explode(':', $apres->heure_debut));

        return ($h2 * 60 + $m2) - ($h1 * 60 + $m1) <= 30;
    }

    /** Ce qui fait d'une suite de séances un seul cours. */
    private static function cle(CoursPlanifie $cours): string
    {
        return implode('|', [$cours->classe_id, $cours->matiere_id, $cours->personnel_id, $cours->salle_id ?? 0, $cours->semaine ?? '']);
    }

    /** @param  list<CoursPlanifie>  $case */
    private static function seul(array $case): ?CoursPlanifie
    {
        return count($case) === 1 ? $case[0] : null;
    }

    /**
     * L'enseignant affecté à cette classe et cette matière, à la date d'entrée en vigueur.
     */
    public function enseignant(Classe $classe, int $matiereId, EmploiDuTemps $emploi): ?Affectation
    {
        $date = CarbonImmutable::today()->max($emploi->valide_du);

        return Affectation::query()->with('personnel')->where('classe_id', $classe->id)->where('matiere_id', $matiereId)
            ->where('est_remplacement', false)
            ->where('date_debut', '<=', $date->toDateString())
            ->where(fn ($q) => $q->whereNull('date_fin')->orWhere('date_fin', '>=', $date->toDateString()))
            ->orderByDesc('date_debut')->first()
            ?? Affectation::query()->with('personnel')->where('classe_id', $classe->id)->where('matiere_id', $matiereId)
                ->where('est_remplacement', false)->whereNull('date_fin')->first();
    }

    /**
     * Les matières qu'on peut placer pour cette classe : ses affectations, avec l'enseignant.
     *
     * @return Collection<int, Affectation>
     */
    public function affectationsPlacables(Classe $classe, EmploiDuTemps $emploi): Collection
    {
        return Affectation::query()->with(['matiere', 'personnel'])->where('classe_id', $classe->id)->where('est_remplacement', false)
            ->where(fn ($q) => $q->whereNull('date_fin')->orWhere('date_fin', '>=', $emploi->valide_du->toDateString()))
            ->get()->unique('matiere_id')->sortBy(fn (Affectation $a) => [$a->matiere->ordre_bulletin, $a->matiere->libelle])->values()->toBase();
    }

    /**
     * Le cours placé ne suit plus l'affectation (nouvel enseignant titulaire) : à mettre à jour.
     *
     * @return Collection<int, CoursPlanifie>
     */
    public function ecartsAffectations(EmploiDuTemps $emploi): Collection
    {
        return $emploi->cours()->with(['classe', 'matiere', 'personnel'])->get()
            ->filter(function (CoursPlanifie $cours) use ($emploi) {
                $affectation = $this->enseignant($cours->classe, $cours->matiere_id, $emploi);

                return $affectation !== null && $affectation->personnel_id !== $cours->personnel_id;
            })->values()->toBase();
    }

    /** Reporte les nouveaux enseignants sur la grille ; un cours en conflit reste tel quel et est signalé. */
    public function suivreAffectations(EmploiDuTemps $emploi, User $auteur): array
    {
        $this->exigerGestion($auteur);
        $this->exigerBrouillon($emploi);
        $faits = 0;
        $refuses = [];
        foreach ($this->ecartsAffectations($emploi) as $cours) {
            $affectation = $this->enseignant($cours->classe, $cours->matiere_id, $emploi);
            $valeurs = $cours->only(['classe_id', 'matiere_id', 'salle_id', 'jour', 'creneau_id', 'semaine']) + ['personnel_id' => $affectation?->personnel_id];
            $conflits = $this->conflits($emploi, $valeurs, [$cours->id]);
            if ($conflits === []) {
                $cours->update(['personnel_id' => $valeurs['personnel_id']]);
                $faits++;
            } else {
                $refuses[] = $cours->classe->nom.' · '.$cours->matiere->libelle_court.' ('.$cours->libelleJour().') : '.$conflits[0];
            }
        }

        return ['faits' => $faits, 'refuses' => $refuses];
    }

    /**
     * L'emploi du temps publié valable ce jour-là pour l'entité.
     */
    public function publieLe(int $entiteId, CarbonImmutable $jour): ?EmploiDuTemps
    {
        return EmploiDuTemps::query()->publies()->valablesLe($jour)->where('entite_id', $entiteId)->orderByDesc('valide_du')->first();
    }

    /**
     * Les séances d'un enseignant ce jour-là (emplois du temps publiés de toutes ses entités).
     *
     * @return Collection<int, CoursPlanifie>
     */
    public function seancesDuJour(int $personnelId, CarbonImmutable $jour): Collection
    {
        return EmploiDuTemps::query()->publies()->valablesLe($jour)->get()
            ->flatMap(fn (EmploiDuTemps $emploi) => $emploi->cours()->with(['classe', 'matiere', 'salle', 'creneau'])
                ->where('personnel_id', $personnelId)->where('jour', $jour->dayOfWeekIso)
                ->where(fn (Builder $q) => $q->whereNull('semaine')->orWhere('semaine', $emploi->semaineDe($jour)))->get())
            ->sortBy(fn (CoursPlanifie $c) => $c->creneau->heure_debut)->values()->toBase();
    }

    /** Durée (minutes) de la séance que la classe a ce jour-là à cette heure (« 08:25 ») ; null si l'emploi du temps publié n'en dit rien. */
    public function dureeDeLaSeance(Classe $classe, CarbonImmutable $jour, string $heure): ?int
    {
        $emploi = $this->publieLe($classe->entite_id, $jour);

        return $emploi?->cours()->with('creneau')->where('classe_id', $classe->id)->where('jour', $jour->dayOfWeekIso)
            ->where(fn (Builder $q) => $q->whereNull('semaine')->orWhere('semaine', $emploi->semaineDe($jour)))->get()
            ->first(fn (CoursPlanifie $c) => $c->creneau->debut() === substr($heure, 0, 5))?->creneau->minutes();
    }

    /**
     * Les cours d'une grille : d'une classe, d'un enseignant ou d'une salle.
     *
     * @param  'classe'|'enseignant'|'salle'  $vue
     * @return Collection<int, CoursPlanifie>
     */
    public function grille(EmploiDuTemps $emploi, string $vue, int $id): Collection
    {
        $colonne = match ($vue) {
            'classe' => 'classe_id',
            'enseignant' => 'personnel_id',
            default => 'salle_id',
        };

        return $emploi->cours()->with(['classe', 'matiere', 'personnel', 'salle', 'creneau'])->where($colonne, $id)->get()->toBase();
    }

    /**
     * Les cours rangés par case de la grille : [jour][créneau] => cours.
     *
     * @param  Collection<int, CoursPlanifie>  $cours
     * @return array<int, array<int, list<CoursPlanifie>>>
     */
    public function parCase(Collection $cours): array
    {
        $cases = [];
        foreach ($cours->sortBy(fn (CoursPlanifie $c) => [$c->semaine ?? '', $c->matiere->libelle_court]) as $c) {
            $cases[$c->jour][$c->creneau_id][] = $c;
        }

        return $cases;
    }

    /**
     * La grille imprimée (ENS-01) : une ligne par créneau et par pause, et pour chaque jour sa
     * case : cours, libre, sans cours (mercredi après-midi, rythme de la classe) ou pause. Un cours
     * de plusieurs créneaux, récréation comprise, s'étend sur des cases qui se suivent (« debut »,
     * « milieu », « fin ») au lieu d'une case fusionnée : le moteur des PDF perd les cases fusionnées
     * coupées par un saut de page et décale alors toute la ligne. Une pause qu'aucun cours ne
     * traverse s'imprime sur toute la largeur.
     *
     * @param  array<int, array<int, list<CoursPlanifie>>>  $cases
     * @param  array<int, string>  $jours
     * @return list<array<string, mixed>>
     */
    public function lignesImpression(array $cases, array $jours, ?Classe $classe, int $entiteId): array
    {
        $creneaux = $this->creneaux($entiteId)->values();
        $fusions = $this->fusions($cases, $creneaux);
        $pourFermeture = $classe ?? new Classe(['nom' => '']);
        $minutes = fn (string $heure) => (int) substr($heure, 0, 2) * 60 + (int) substr($heure, 3, 2);
        $lignes = [];
        foreach ($creneaux as $i => $creneau) {
            $lignes[] = ['type' => 'creneau', 'creneau' => $creneau, 'cellules' => []];
            $suivant = $creneaux[$i + 1] ?? null;
            if ($suivant !== null && $suivant->heure_debut > $creneau->heure_fin) {
                $lignes[] = ['type' => 'pause', 'libelle' => $minutes($suivant->heure_debut) - $minutes($creneau->heure_fin) >= 60 ? 'Pause' : 'Récréation',
                    'debut' => $creneau->fin(), 'fin' => $suivant->debut(), 'cellules' => []];
            }
        }
        $ferme = fn (int $jour, Creneau $c) => ($cases[$jour][$c->id] ?? []) === [] && $this->ouvertures->raisonFermeture($jour, $c, $pourFermeture, $creneaux) !== null;
        foreach (array_keys($jours) as $jour) {
            for ($l = 0; $l < count($lignes); $l++) {
                $ligne = $lignes[$l];
                if ($ligne['type'] === 'pause') {
                    $lignes[$l]['cellules'][$jour] = ['type' => 'pause', 'position' => 'seul'];

                    continue;
                }
                $creneau = $ligne['creneau'];
                $cours = $cases[$jour][$creneau->id] ?? [];
                if ($cours !== []) {
                    $hauteur = $this->etendue($lignes, $l, $fusions['hauteur'][$jour][$creneau->id] ?? 1);
                    $plage = isset($fusions['fin'][$jour][$creneau->id]) ? $creneau->debut().' – '.$fusions['fin'][$jour][$creneau->id] : null;
                    $cellule = ['type' => 'cours', 'cours' => $cours, 'plage' => $plage];
                } elseif ($ferme($jour, $creneau)) {
                    $hauteur = 1;
                    while (($lignes[$l + $hauteur]['type'] ?? null) === 'creneau' && $ferme($jour, $lignes[$l + $hauteur]['creneau'])) {
                        $hauteur++;
                    }
                    $cellule = ['type' => 'ferme'];
                } else {
                    $hauteur = 1;
                    $cellule = ['type' => 'libre'];
                }
                for ($k = 0; $k < $hauteur; $k++) {
                    $position = $hauteur === 1 ? 'seul' : ($k === 0 ? 'debut' : ($k === $hauteur - 1 ? 'fin' : 'milieu'));
                    $lignes[$l + $k]['cellules'][$jour] = $k === 0 ? $cellule + ['position' => $position]
                        : ['type' => $cellule['type'], 'position' => $position, 'cours' => [], 'plage' => $k === $hauteur - 1 ? ($cellule['plage'] ?? null) : null];
                }
                $l += $hauteur - 1;
            }
        }
        foreach ($lignes as $l => $ligne) {
            if ($ligne['type'] === 'pause') {
                $lignes[$l]['pleine'] = collect($ligne['cellules'])->every(fn (array $c) => $c['type'] === 'pause');
            }
        }

        return $lignes;
    }

    /**
     * Le nombre de lignes imprimées qu'occupe un cours de $creneaux créneaux : la récréation
     * qu'il traverse compte.
     *
     * @param  list<array<string, mixed>>  $lignes
     */
    private function etendue(array $lignes, int $depuis, int $creneaux): int
    {
        $etendue = 0;
        for ($l = $depuis, $vus = 0; $l < count($lignes) && $vus < $creneaux; $l++) {
            $etendue++;
            $vus += $lignes[$l]['type'] === 'creneau' ? 1 : 0;
        }

        return $etendue;
    }

    /**
     * Heures de cours placées par matière pour une classe (une séance compte pour une heure de
     * cours ; une séance A ou B, pour moitié), comparées au volume horaire du programme ou de l'affectation.
     *
     * @return list<array{matiere: string, matiere_court: string, enseignant: string, placees: float, prevues: ?float}>
     */
    public function bilan(EmploiDuTemps $emploi, Classe $classe): array
    {
        $cours = $this->grille($emploi, 'classe', $classe->id);
        $prevues = Programme::query()->where('annee_scolaire_id', $classe->annee_scolaire_id)->where('niveau_id', $classe->niveau_id)
            ->where(fn ($q) => $q->whereNull('serie_id')->orWhere('serie_id', $classe->serie_id))->pluck('volume_horaire', 'matiere_id');
        $lignes = [];
        foreach ($this->affectationsPlacables($classe, $emploi) as $affectation) {
            $seances = $cours->where('matiere_id', $affectation->matiere_id)->sum(fn (CoursPlanifie $c) => $c->semaine === null ? 1 : 0.5);
            $volume = $affectation->volume_horaire ?? $prevues[$affectation->matiere_id] ?? null;
            $lignes[] = [
                'matiere' => $affectation->matiere->libelle,
                'matiere_court' => $affectation->matiere->libelle_court ?: $affectation->matiere->libelle,
                'enseignant' => $affectation->personnel->nomComplet(),
                'placees' => (float) $seances,
                'prevues' => $volume !== null && $volume !== '' ? (float) $volume : null,
            ];
        }

        return $lignes;
    }

    /**
     * Les créneaux de l'entité, dans l'ordre de la journée.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Creneau>
     */
    public function creneaux(?int $entiteId = null): \Illuminate\Database\Eloquent\Collection
    {
        return Creneau::query()->when($entiteId, fn ($q) => $q->where('entite_id', $entiteId))->orderBy('heure_debut')->get();
    }

    /** @param  array<string, mixed>  $donnees libelle, heure_debut, heure_fin */
    public function enregistrerCreneau(array $donnees, int $entiteId, User $auteur, ?Creneau $creneau = null): Creneau
    {
        $this->exigerGestion($auteur);
        $debut = $this->heure($donnees['heure_debut'] ?? null) ?? throw new RegleMetierException('Indiquez l’heure de début (par exemple 07:30).');
        $fin = $this->heure($donnees['heure_fin'] ?? null) ?? throw new RegleMetierException('Indiquez l’heure de fin (par exemple 08:25).');
        if ($fin <= $debut) {
            throw new RegleMetierException('L’heure de fin doit suivre l’heure de début.');
        }
        $libelle = trim((string) ($donnees['libelle'] ?? '')) ?: $debut;
        $chevauche = Creneau::query()->where('entite_id', $entiteId)->when($creneau, fn ($q) => $q->whereKeyNot($creneau->id))
            ->where('heure_debut', '<', $fin.':00')->where('heure_fin', '>', $debut.':00')->first();
        if ($chevauche !== null) {
            throw new RegleMetierException('Ce créneau chevauche celui de '.$chevauche->horaire().'.');
        }
        $valeurs = ['libelle' => mb_substr($libelle, 0, 20), 'heure_debut' => $debut.':00', 'heure_fin' => $fin.':00'];
        if ($creneau !== null) {
            $creneau->update($valeurs);

            return $creneau;
        }

        return Creneau::query()->create($valeurs + ['entite_id' => $entiteId]);
    }

    public function supprimerCreneau(Creneau $creneau, User $auteur): void
    {
        $this->exigerGestion($auteur);
        if (CoursPlanifie::query()->where('creneau_id', $creneau->id)->exists()) {
            throw new RegleMetierException('Des cours sont placés sur ce créneau : retirez-les d’abord de la grille.');
        }
        $creneau->delete();
    }

    /** Les créneaux habituels d'un établissement ivoirien (55 minutes, récréation de 10 h 15 à 10 h 30). */
    public function creneauxHabituels(int $entiteId, User $auteur): int
    {
        $this->exigerGestion($auteur);
        if (Creneau::query()->where('entite_id', $entiteId)->exists()) {
            throw new RegleMetierException('Des créneaux existent déjà : ajoutez ou modifiez-les un par un.');
        }
        $horaires = [['07:30', '08:25'], ['08:25', '09:20'], ['09:20', '10:15'], ['10:30', '11:25'], ['11:25', '12:20'], ['14:30', '15:25'], ['15:25', '16:20'], ['16:20', '17:15']];
        foreach ($horaires as $i => [$debut, $fin]) {
            Creneau::query()->create(['entite_id' => $entiteId, 'libelle' => ($i < 5 ? 'M' : 'S').($i < 5 ? $i + 1 : $i - 4), 'heure_debut' => $debut.':00', 'heure_fin' => $fin.':00']);
        }

        return count($horaires);
    }

    /**
     * @param  array<string, mixed>  $donnees
     * @return array<string, mixed>
     */
    private function cours(EmploiDuTemps $emploi, array $donnees): array
    {
        $classe = Classe::query()->where('annee_scolaire_id', $emploi->annee_scolaire_id)->find((int) ($donnees['classe_id'] ?? 0))
            ?? throw new RegleMetierException('Choisissez la classe.');
        $matiereId = (int) ($donnees['matiere_id'] ?? 0);
        if ($matiereId === 0) {
            throw new RegleMetierException('Choisissez la matière.');
        }
        $affectation = $this->enseignant($classe, $matiereId, $emploi)
            ?? throw new RegleMetierException('Aucun enseignant n’est affecté à cette matière en '.$classe->nom.' : faites l’affectation d’abord (Classes › Affectations).');
        $jour = (int) ($donnees['jour'] ?? 0);
        if (! isset(CoursPlanifie::JOURS[$jour])) {
            throw new RegleMetierException('Choisissez le jour.');
        }
        $creneau = Creneau::query()->where('entite_id', $emploi->entite_id)->find((int) ($donnees['creneau_id'] ?? 0))
            ?? throw new RegleMetierException('Choisissez le créneau.');
        $salleId = (int) ($donnees['salle_id'] ?? 0) ?: null;
        $salle = $salleId !== null ? Salle::query()->where('entite_id', $emploi->entite_id)->find($salleId) : null;
        if ($salleId !== null && $salle === null) {
            throw new RegleMetierException('Cette salle n’existe pas dans l’établissement.');
        }
        // L'EPS se fait sur un terrain (ou en plein air), jamais dans une salle de classe (22/12/2026).
        if ($salle !== null && ! $salle->typeSalle()->accueilleEps() && Matiere::query()->find($matiereId)?->estEps()) {
            throw new RegleMetierException('L’EPS se fait sur un terrain de sport, jamais dans une salle de classe : choisissez un terrain, ou « Sans salle ». Si « '.$salle->nom.' » est un terrain, donnez-lui le type « Terrain d’EPS » (Génération automatique › Préparation › Salles).');
        }
        $semaine = $emploi->alternance && in_array($donnees['semaine'] ?? null, ['A', 'B'], true) ? $donnees['semaine'] : null;

        return ['classe_id' => $classe->id, 'matiere_id' => $matiereId, 'personnel_id' => $affectation->personnel_id, 'salle_id' => $salleId,
            'jour' => $jour, 'creneau_id' => $creneau->id, 'semaine' => $semaine];
    }

    /**
     * Les conflits de chaque créneau couvert par le cours.
     *
     * @param  array<string, mixed>  $valeurs
     * @param  list<Creneau>  $plage
     * @param  list<int>  $ignorer
     * @return list<string>
     */
    private function conflitsPlage(EmploiDuTemps $emploi, array $valeurs, array $plage, array $ignorer): array
    {
        $messages = [];
        foreach ($plage as $creneau) {
            array_push($messages, ...$this->conflits($emploi, ['creneau_id' => $creneau->id] + $valeurs, $ignorer));
        }

        return array_values(array_unique($messages));
    }

    /**
     * RG-ENS-02 : même créneau (même jour, semaines qui se recouvrent), dans cet emploi du temps
     * et, pour l'enseignant, dans ceux des autres établissements valables en même temps.
     *
     * @param  array<string, mixed>  $valeurs
     * @param  list<int>  $ignorer  séances du cours déplacé
     * @return list<string>
     */
    private function conflits(EmploiDuTemps $emploi, array $valeurs, array $ignorer = []): array
    {
        $creneau = Creneau::query()->findOrFail($valeurs['creneau_id']);
        $memeCreneau = fn (Builder $q) => $q->where('jour', $valeurs['jour'])
            ->when($valeurs['semaine'] !== null, fn (Builder $s) => $s->where(fn (Builder $w) => $w->whereNull('semaine')->orWhere('semaine', $valeurs['semaine'])))
            ->when($ignorer !== [], fn (Builder $i) => $i->whereKeyNot($ignorer));
        $ici = CoursPlanifie::query()->with(['classe', 'matiere', 'personnel', 'salle'])->where('emploi_du_temps_id', $emploi->id)
            ->where('creneau_id', $creneau->id)->tap($memeCreneau)->get();
        $messages = [];
        $quand = mb_strtolower(CoursPlanifie::JOURS[$valeurs['jour']]).' de '.$creneau->horaire();

        foreach ($ici as $autre) {
            if ($autre->personnel_id === $valeurs['personnel_id']) {
                $messages[] = $autre->personnel->nomComplet().' a déjà cours en '.$autre->classe->nom.' ('.$autre->matiere->libelle_court.') le '.$quand.'.';
            }
            if ($valeurs['salle_id'] !== null && $autre->salle_id === $valeurs['salle_id']) {
                $messages[] = 'La salle '.$autre->salle?->nom.' est déjà occupée par '.$autre->classe->nom.' ('.$autre->matiere->libelle_court.') le '.$quand.'.';
            }
            if ($autre->classe_id === $valeurs['classe_id'] && ! $this->optionsDistinctes($autre->classe, $autre->matiere_id, (int) $valeurs['matiere_id'])) {
                $messages[] = $autre->classe->nom.' a déjà '.$autre->matiere->libelle.' le '.$quand.'.';
            }
        }

        // Le même enseignant dans un autre établissement du groupe, sur des horaires qui se recouvrent.
        $ailleurs = $this->entiteCourante->sansCloisonnement(fn () => CoursPlanifie::query()->with(['classe', 'matiere', 'creneau', 'emploiDuTemps'])
            ->where('personnel_id', $valeurs['personnel_id'])->where('jour', $valeurs['jour'])->where('entite_id', '!=', $emploi->entite_id)
            ->whereHas('emploiDuTemps', fn (Builder $e) => $e->whereNotNull('publie_le')
                ->where(fn (Builder $q) => $q->whereNull('valide_au')->orWhere('valide_au', '>=', $emploi->valide_du->toDateString()))
                ->when($emploi->valide_au, fn (Builder $q) => $q->where('valide_du', '<=', $emploi->valide_au?->toDateString())))
            ->whereHas('creneau', fn (Builder $c) => $c->where('heure_debut', '<', $creneau->heure_fin)->where('heure_fin', '>', $creneau->heure_debut))
            ->get());
        foreach ($ailleurs as $autre) {
            $messages[] = 'Cet enseignant a déjà cours dans un autre établissement ('.$autre->classe->nom.', '.$autre->creneau->horaire().') ce jour-là.';
        }

        return array_values(array_unique($messages));
    }

    /** L'option dont relève cette matière pour la classe (LV2…), ou null pour une matière suivie par tous. */
    public function optionDe(Classe $classe, int $matiereId): ?int
    {
        return Programme::query()->where('annee_scolaire_id', $classe->annee_scolaire_id)->where('niveau_id', $classe->niveau_id)
            ->where(fn ($q) => $q->whereNull('serie_id')->orWhere('serie_id', $classe->serie_id))
            ->where('matiere_id', $matiereId)->whereNotNull('option_id')->value('option_id');
    }

    /** Deux matières d'options différentes peuvent avoir lieu en même temps (groupes déclarés). */
    private function optionsDistinctes(Classe $classe, int $matiereA, int $matiereB): bool
    {
        $options = Programme::query()->where('annee_scolaire_id', $classe->annee_scolaire_id)->where('niveau_id', $classe->niveau_id)
            ->where(fn ($q) => $q->whereNull('serie_id')->orWhere('serie_id', $classe->serie_id))
            ->whereIn('matiere_id', [$matiereA, $matiereB])->pluck('option_id', 'matiere_id');
        $a = $options[$matiereA] ?? null;
        $b = $options[$matiereB] ?? null;

        return $matiereA !== $matiereB && $a !== null && $b !== null && $a !== $b;
    }

    /** RG : deux emplois du temps publiés d'une entité ne se chevauchent pas. */
    private function verifierChevauchement(EmploiDuTemps $emploi): void
    {
        $autre = EmploiDuTemps::query()->publies()->where('entite_id', $emploi->entite_id)->whereKeyNot($emploi->id)
            ->where(fn (Builder $q) => $q->whereNull('valide_au')->orWhere('valide_au', '>=', $emploi->valide_du->toDateString()))
            ->when($emploi->valide_au, fn (Builder $q) => $q->where('valide_du', '<=', $emploi->valide_au?->toDateString()))
            ->first();
        if ($autre !== null) {
            throw new RegleMetierException('La période recouvre celle de « '.$autre->libelle.' » ('.$autre->periode().') : terminez-la la veille du '.$emploi->valide_du->format('d/m/Y').' ou changez les dates.');
        }
    }

    /**
     * @param  array<string, mixed>  $donnees
     * @return array<string, mixed>
     */
    private function valeurs(array $donnees, AnneeScolaire $annee): array
    {
        $libelle = trim((string) ($donnees['libelle'] ?? ''));
        if (mb_strlen($libelle) < 2 || mb_strlen($libelle) > 80) {
            throw new RegleMetierException('Donnez un nom à l’emploi du temps (par exemple « Emploi du temps du 1er trimestre »).');
        }
        $du = $this->date($donnees['valide_du'] ?? null) ?? throw new RegleMetierException('Indiquez la date d’entrée en vigueur.');
        $au = $this->date($donnees['valide_au'] ?? null);
        if ($au !== null && $au->lt($du)) {
            throw new RegleMetierException('La fin de validité doit suivre son début.');
        }
        if ($du->lt($annee->date_debut) || $du->gt($annee->date_fin) || ($au !== null && $au->gt($annee->date_fin))) {
            throw new RegleMetierException('Les dates doivent rester dans l’année scolaire ('.$annee->date_debut->format('d/m/Y').' – '.$annee->date_fin->format('d/m/Y').').');
        }
        $alternance = (bool) ($donnees['alternance'] ?? false);
        $lundi = $alternance ? ($this->date($donnees['lundi_semaine_a'] ?? null) ?? $du)->startOfWeek() : null;

        return ['libelle' => $libelle, 'valide_du' => $du->toDateString(), 'valide_au' => $au?->toDateString(), 'alternance' => $alternance, 'lundi_semaine_a' => $lundi?->toDateString()];
    }

    private function date(mixed $valeur): ?CarbonImmutable
    {
        if (! is_string($valeur) || $valeur === '') {
            return null;
        }
        try {
            return CarbonImmutable::createFromFormat('!Y-m-d', $valeur) ?: null;
        } catch (Throwable) {
            return null;
        }
    }

    private function heure(mixed $valeur): ?string
    {
        $valeur = str_replace(['h', 'H', ' '], [':', ':', ''], trim((string) $valeur));
        if (preg_match('/^(\d{1,2}):?(\d{2})?$/', $valeur, $m) !== 1 || (int) $m[1] > 23 || (int) ($m[2] ?? 0) > 59) {
            return null;
        }

        return sprintf('%02d:%02d', (int) $m[1], (int) ($m[2] ?? 0));
    }

    /**
     * Avertissements du placement à la main, qui n'empêchent pas d'enregistrer : l'enseignant a
     * déclaré une indisponibilité sur ce moment (« impossible » ou « à éviter »).
     *
     * @param  array<string, mixed>  $donnees
     * @return list<string>
     */
    public function avertissements(EmploiDuTemps $emploi, array $donnees, ?int $coursId = null): array
    {
        try {
            $valeurs = $this->cours($emploi, $donnees);
            $plage = $this->plage($emploi, (int) $valeurs['creneau_id'], (int) ($donnees['creneau_fin_id'] ?? 0));
        } catch (RegleMetierException) {
            return [];
        }
        $debut = $plage[0]->heure_debut;
        $fin = $plage[count($plage) - 1]->heure_fin;

        $messages = IndisponibilitePersonnel::query()->with('personnel')->where('personnel_id', $valeurs['personnel_id'])
            ->where('annee_scolaire_id', $emploi->annee_scolaire_id)->where('jour', $valeurs['jour'])
            ->where('heure_debut', '<', $fin)->where('heure_fin', '>', $debut)->orderBy('heure_debut')->get()
            ->map(fn (IndisponibilitePersonnel $i) => $i->personnel->nomComplet().' est indisponible ('.mb_strtolower($i->niveau->libelle()).') le '.$i->libelle()
                .($i->motif ? ' : '.$i->motif : '').'.')
            ->values()->all();

        // L'EPS : une seule séance dans la semaine, de 2 h ou plus (décision du 22/12/2026).
        if (Matiere::query()->find($valeurs['matiere_id'])?->estEps()) {
            if (count($plage) < 2) {
                $messages[] = 'L’EPS se fait en une seule séance de 2 h ou plus dans la semaine : choisissez une fin de cours plus tardive.';
            }
            $deplace = $coursId !== null ? CoursPlanifie::query()->where('emploi_du_temps_id', $emploi->id)->find($coursId) : null;
            $autreJour = $emploi->cours()->where('classe_id', $valeurs['classe_id'])->where('matiere_id', $valeurs['matiere_id'])->where('jour', '!=', $valeurs['jour'])
                ->when($deplace !== null, fn (Builder $q) => $q->whereKeyNot($this->bloc($deplace)->pluck('id')->all()))->orderBy('jour')->first();
            if ($autreJour !== null) {
                $messages[] = 'Cette classe a déjà de l’EPS le '.mb_strtolower($autreJour->libelleJour()).' : l’EPS se fait une seule fois dans la semaine.';
            }
        }

        return $messages;
    }

    /**
     * Les cours d'une version placés sur un moment fermé (O8), dits en clair. Une copie garde
     * tous les cours de la version d'origine : ils sont à déplacer avant la publication.
     *
     * @return list<string>
     */
    public function coursSurMomentsFermes(EmploiDuTemps $emploi): array
    {
        $creneaux = $this->creneaux($emploi->entite_id);
        $messages = [];
        foreach ($emploi->cours()->with(['classe', 'matiere', 'creneau'])->orderBy('jour')->get() as $cours) {
            if ($this->ouvertures->raisonFermeture($cours->jour, $cours->creneau, $cours->classe, $creneaux) !== null) {
                $messages[] = $cours->classe->nom.' · '.$cours->matiere->libelle_court.' ('.mb_strtolower($cours->libelleJour()).' '.$cours->creneau->horaire().')';
            }
        }

        return $messages;
    }

    /**
     * O8 : la raison pour laquelle ce cours ne peut pas avoir lieu sur ces créneaux, ou null.
     *
     * @param  array<string, mixed>  $valeurs
     * @param  list<Creneau>  $plage
     */
    private function fermeture(EmploiDuTemps $emploi, array $valeurs, array $plage): ?string
    {
        $classe = Classe::query()->findOrFail($valeurs['classe_id']);
        $creneaux = $this->creneaux($emploi->entite_id);
        foreach ($plage as $creneau) {
            $raison = $this->ouvertures->raisonFermeture((int) $valeurs['jour'], $creneau, $classe, $creneaux);
            if ($raison !== null) {
                return $raison;
            }
        }

        return null;
    }

    /** D-EDT-23 : les cours d'une version publiée ne changent plus. */
    private function exigerBrouillon(EmploiDuTemps $emploi): void
    {
        if ($emploi->estPublie()) {
            throw new RegleMetierException('Cet emploi du temps est publié : ses cours ne changent plus. Créez une nouvelle version à partir de la date voulue (bouton « Nouvelle version »).');
        }
    }

    private function exigerGestion(User $auteur): void
    {
        if (! $auteur->can('emplois-du-temps.gerer')) {
            throw new RegleMetierException('Votre rôle ne permet pas de modifier les emplois du temps.');
        }
    }
}
