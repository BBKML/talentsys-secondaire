<?php

namespace App\Domaine\Pedagogie\Services;

use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Pedagogie\Modeles\Salle;
use App\Domaine\Pedagogie\Modeles\Serie;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Support\Suppression;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** Classes de l'année dans l'entité active (STR-03, RG-STR-02). */
final class Classes
{
    /** Capacité proposée par défaut à la création. */
    public const CAPACITE_PAR_DEFAUT = 60;

    /** Au-delà, on crée sans doute par erreur (« 40 classes de 6e »). */
    public const NOMBRE_MAXIMUM = 20;

    /**
     * Noms des prochaines classes d'un niveau et d'une série : « 6e 3 », « Tle D2 ».
     * La numérotation reprend après les classes existantes, archivées comprises.
     *
     * @return list<string>
     */
    public function proposerNoms(AnneeScolaire $annee, Niveau $niveau, ?Serie $serie, int $nombre): array
    {
        $prefixe = $this->prefixe($niveau, $serie);
        $motif = '/^'.preg_quote($prefixe, '/').'(\d+)$/u';

        $dejaPris = Classe::query()->where('annee_scolaire_id', $annee->id)->pluck('nom');
        $numero = $dejaPris->map(fn (string $nom) => preg_match($motif, $nom, $m) ? (int) $m[1] : 0)->max() ?? 0;

        $noms = [];
        while (count($noms) < $nombre) {
            $numero++;
            $nom = $prefixe.$numero;
            if (! $dejaPris->contains($nom)) {
                $noms[] = $nom;
            }
        }

        return $noms;
    }

    /**
     * Création groupée (CA-STR-01) : « 4 classes de 6e » donne 6e 1 à 6e 4.
     *
     * @return Collection<int, Classe>
     */
    public function creerGroupe(AnneeScolaire $annee, Niveau $niveau, ?Serie $serie, int $nombre, int $capacite): Collection
    {
        $annee->exigerModifiable();
        $this->verifierNiveauEtSerie($niveau, $serie);

        if ($nombre < 1 || $nombre > self::NOMBRE_MAXIMUM) {
            throw new RegleMetierException('Indiquez un nombre de classes entre 1 et '.self::NOMBRE_MAXIMUM.'.');
        }
        $this->verifierCapacite($capacite);

        return DB::transaction(function () use ($annee, $niveau, $serie, $nombre, $capacite) {
            $classes = new Collection;
            foreach ($this->proposerNoms($annee, $niveau, $serie, $nombre) as $nom) {
                $classes->push(Classe::query()->create([
                    'annee_scolaire_id' => $annee->id,
                    'niveau_id' => $niveau->id,
                    'serie_id' => $serie?->id,
                    'nom' => $nom,
                    'capacite' => $capacite,
                ]));
            }

            return $classes;
        });
    }

    /**
     * Les champs absents (professeur principal, éducateur) restent inchangés.
     *
     * @param  array{nom: string, capacite: int, salle_id: ?int, professeur_principal_id?: ?int, educateur_id?: ?int}  $donnees
     */
    public function modifier(Classe $classe, array $donnees): void
    {
        $classe->anneeScolaire->exigerModifiable();

        $nom = trim($donnees['nom']);
        if ($nom === '' || mb_strlen($nom) > 30) {
            throw new RegleMetierException('Le nom de la classe est obligatoire (30 caractères au plus).');
        }
        if (Classe::query()->where('annee_scolaire_id', $classe->annee_scolaire_id)->where('nom', $nom)->whereKeyNot($classe->id)->exists()) {
            throw new RegleMetierException("Une classe s'appelle déjà « $nom » cette année.");
        }
        $this->verifierCapacite($donnees['capacite']);

        // Le cloisonnement garantit que la salle appartient à l'entité de la classe.
        if ($donnees['salle_id'] !== null && ! Salle::query()->whereKey($donnees['salle_id'])->exists()) {
            throw new RegleMetierException('Cette salle est introuvable.');
        }

        $valeurs = ['nom' => $nom, 'capacite' => $donnees['capacite'], 'salle_id' => $donnees['salle_id']];
        foreach (['professeur_principal_id' => 'Le professeur principal', 'educateur_id' => "L'éducateur"] as $champ => $quoi) {
            if (array_key_exists($champ, $donnees)) {
                $valeurs[$champ] = $this->personnelDeLEntite($donnees[$champ], $quoi);
            }
        }

        $classe->update($valeurs);
    }

    public function archiver(Classe $classe, bool $archivee): void
    {
        $classe->anneeScolaire->exigerModifiable();
        $classe->update(['archivee' => $archivee]);
    }

    /** RG-STR-02 : une classe qui a des élèves ou des évaluations s'archive, elle ne se supprime pas. */
    public function supprimer(Classe $classe): void
    {
        $classe->anneeScolaire->exigerModifiable();
        Suppression::ouRefuser($classe, "La classe {$classe->nom} a déjà des élèves, des évaluations ou des enseignants : archivez-la plutôt.");
    }

    private function personnelDeLEntite(?int $personnelId, string $quoi): ?int
    {
        if ($personnelId === null) {
            return null;
        }

        if (! Personnel::query()->deLEntiteCourante()->where('actif', true)->whereKey($personnelId)->exists()) {
            throw new RegleMetierException("$quoi doit faire partie du personnel en activité de l'établissement.");
        }

        return $personnelId;
    }

    private function prefixe(Niveau $niveau, ?Serie $serie): string
    {
        if ($serie === null) {
            return $niveau->code.' ';
        }

        // « Tle D2 », mais « Tle A1 2 » : un code de série qui finit par un chiffre est séparé du numéro.
        return $niveau->code.' '.$serie->code.(preg_match('/\d$/', $serie->code) ? ' ' : '');
    }

    private function verifierNiveauEtSerie(Niveau $niveau, ?Serie $serie): void
    {
        if ($serie === null && $niveau->avec_serie) {
            throw new RegleMetierException("Choisissez la série : les classes de {$niveau->code} en ont une.");
        }

        if ($serie !== null) {
            if (! $serie->actif) {
                throw new RegleMetierException("La série {$serie->code} est archivée : réactivez-la dans Paramètres › Niveaux et séries.");
            }
            if (! $niveau->series()->whereKey($serie->id)->exists()) {
                throw new RegleMetierException("La série {$serie->code} n'est pas proposée en {$niveau->code}.");
            }
        }
    }

    private function verifierCapacite(int $capacite): void
    {
        if ($capacite < 1 || $capacite > 200) {
            throw new RegleMetierException('La capacité doit être comprise entre 1 et 200 élèves.');
        }
    }
}
