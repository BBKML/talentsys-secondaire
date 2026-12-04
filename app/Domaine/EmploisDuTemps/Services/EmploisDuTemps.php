<?php

namespace App\Domaine\EmploisDuTemps\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\EmploisDuTemps\Modeles\CoursPlanifie;
use App\Domaine\EmploisDuTemps\Modeles\Creneau;
use App\Domaine\EmploisDuTemps\Modeles\EmploiDuTemps;
use App\Domaine\Pedagogie\Modeles\Affectation;
use App\Domaine\Pedagogie\Modeles\Classe;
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
    public function __construct(private readonly EntiteCourante $entiteCourante) {}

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
                    $emploi->cours()->create($cours->only(['entite_id', 'classe_id', 'matiere_id', 'personnel_id', 'salle_id', 'jour', 'creneau_id'])
                        + ['semaine' => $emploi->alternance ? $cours->semaine : null]);
                }
            }

            return $emploi;
        });
    }

    /** @param  array<string, mixed>  $donnees */
    public function modifier(EmploiDuTemps $emploi, array $donnees, User $auteur): void
    {
        $this->exigerGestion($auteur);
        $valeurs = $this->valeurs($donnees, AnneeScolaire::query()->findOrFail($emploi->annee_scolaire_id));
        DB::transaction(function () use ($emploi, $valeurs) {
            $emploi->update($valeurs);
            if (! $emploi->alternance) {
                $emploi->cours()->whereNotNull('semaine')->update(['semaine' => null]);
            }
            if ($emploi->estPublie()) {
                $this->verifierChevauchement($emploi);
            }
        });
    }

    /** Publie : visible des enseignants, des parents et de l'appel par séance. */
    public function publier(EmploiDuTemps $emploi, User $auteur): void
    {
        $this->exigerGestion($auteur);
        if ($emploi->estPublie()) {
            throw new RegleMetierException('Cet emploi du temps est déjà publié.');
        }
        if (! $emploi->cours()->exists()) {
            throw new RegleMetierException('Placez au moins un cours avant de publier.');
        }
        $this->verifierChevauchement($emploi);
        $emploi->update(['publie_le' => now(), 'publie_par' => $auteur->id]);
    }

    /** Un brouillon vide se supprime ; un emploi du temps publié se remplace par une nouvelle version. */
    public function supprimer(EmploiDuTemps $emploi, User $auteur): void
    {
        $this->exigerGestion($auteur);
        if ($emploi->estPublie()) {
            throw new RegleMetierException('Un emploi du temps publié ne se supprime pas : créez une nouvelle version à partir de la date voulue.');
        }
        DB::transaction(function () use ($emploi) {
            $emploi->cours()->delete();
            $emploi->delete();
        });
    }

    /**
     * Place un cours (ou le déplace si « cours » est donné). L'enseignant est celui de l'affectation.
     *
     * @param  array<string, mixed>  $donnees  classe_id, matiere_id, salle_id, jour, creneau_id, semaine
     */
    public function placer(EmploiDuTemps $emploi, array $donnees, User $auteur, ?CoursPlanifie $cours = null): CoursPlanifie
    {
        $this->exigerGestion($auteur);
        $valeurs = $this->cours($emploi, $donnees);
        $conflits = $this->conflits($emploi, $valeurs, $cours?->id);
        if ($conflits !== []) {
            throw new RegleMetierException($conflits[0]);
        }

        return DB::transaction(function () use ($emploi, $valeurs, $cours) {
            if ($cours !== null) {
                $cours->update($valeurs);

                return $cours;
            }

            return $emploi->cours()->create($valeurs + ['entite_id' => $emploi->entite_id]);
        });
    }

    public function retirer(CoursPlanifie $cours, User $auteur): void
    {
        $this->exigerGestion($auteur);
        $cours->delete();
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
            return $this->conflits($emploi, $this->cours($emploi, $donnees), $coursId);
        } catch (RegleMetierException) {
            return [];
        }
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
        $faits = 0;
        $refuses = [];
        foreach ($this->ecartsAffectations($emploi) as $cours) {
            $affectation = $this->enseignant($cours->classe, $cours->matiere_id, $emploi);
            $valeurs = $cours->only(['classe_id', 'matiere_id', 'salle_id', 'jour', 'creneau_id', 'semaine']) + ['personnel_id' => $affectation?->personnel_id];
            $conflits = $this->conflits($emploi, $valeurs, $cours->id);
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
     * Heures de cours placées par matière pour une classe (une séance compte pour une heure de
     * cours ; une séance A ou B, pour moitié), comparées au volume horaire du programme ou de l'affectation.
     *
     * @return list<array{matiere: string, enseignant: string, placees: float, prevues: ?float}>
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
        if ($salleId !== null && ! Salle::query()->where('entite_id', $emploi->entite_id)->whereKey($salleId)->exists()) {
            throw new RegleMetierException('Cette salle n’existe pas dans l’établissement.');
        }
        $semaine = $emploi->alternance && in_array($donnees['semaine'] ?? null, ['A', 'B'], true) ? $donnees['semaine'] : null;

        return ['classe_id' => $classe->id, 'matiere_id' => $matiereId, 'personnel_id' => $affectation->personnel_id, 'salle_id' => $salleId,
            'jour' => $jour, 'creneau_id' => $creneau->id, 'semaine' => $semaine];
    }

    /**
     * RG-ENS-02 : même créneau (même jour, semaines qui se recouvrent), dans cet emploi du temps
     * et, pour l'enseignant, dans ceux des autres établissements valables en même temps.
     *
     * @param  array<string, mixed>  $valeurs
     * @return list<string>
     */
    private function conflits(EmploiDuTemps $emploi, array $valeurs, ?int $ignorer): array
    {
        $creneau = Creneau::query()->findOrFail($valeurs['creneau_id']);
        $memeCreneau = fn (Builder $q) => $q->where('jour', $valeurs['jour'])
            ->when($valeurs['semaine'] !== null, fn (Builder $s) => $s->where(fn (Builder $w) => $w->whereNull('semaine')->orWhere('semaine', $valeurs['semaine'])))
            ->when($ignorer, fn (Builder $i) => $i->whereKeyNot($ignorer));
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

    private function exigerGestion(User $auteur): void
    {
        if (! $auteur->can('emplois-du-temps.gerer')) {
            throw new RegleMetierException('Votre rôle ne permet pas de modifier les emplois du temps.');
        }
    }
}
