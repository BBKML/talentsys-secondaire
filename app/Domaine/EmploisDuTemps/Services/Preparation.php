<?php

namespace App\Domaine\EmploisDuTemps\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\EmploisDuTemps\Enums\MomentPrefere;
use App\Domaine\EmploisDuTemps\Enums\NiveauIndisponibilite;
use App\Domaine\EmploisDuTemps\Enums\SourceVolume;
use App\Domaine\EmploisDuTemps\Modeles\IndisponibilitePersonnel;
use App\Domaine\Pedagogie\Enums\RythmeClasse;
use App\Domaine\Pedagogie\Enums\TypeSalle;
use App\Domaine\Pedagogie\Modeles\Affectation;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Pedagogie\Modeles\Programme;
use App\Domaine\Pedagogie\Modeles\Salle;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use Illuminate\Support\Facades\DB;

/**
 * Réglages du censeur avant la génération automatique (P2, C4), avec son droit
 * `emplois-du-temps.gerer` : type des salles et classes simultanées, rythme des classes, règles
 * des matières, validation des volumes, indisponibilités. L'administrateur garde la saisie des
 * salles et du programme. Chaque réglage est inscrit au journal (trait Journalise).
 */
final class Preparation
{
    /** Découpages nommés ; un découpage précis s'écrit « 2+2+1 » (séances de 1 à 4 h). */
    public const DECOUPAGES = [
        'deux_possibles' => 'Séances de 2 h possibles',
        'deux_obligatoires' => 'Séances de 2 h obligatoires',
    ];

    /**
     * Propositions affichées au censeur (§ 5.4), à appliquer ou non : des règles d'organisation,
     * pas des volumes. Rien n'est présenté comme officiel.
     *
     * @var array<string, array{decoupage: string, type_salle: string, moment_prefere: string|null}>
     */
    public const PROPOSITIONS = [
        'EPS' => ['decoupage' => 'deux_obligatoires', 'type_salle' => 'terrain_eps', 'moment_prefere' => 'bords'],
        'SVT' => ['decoupage' => 'deux_possibles', 'type_salle' => 'labo_svt', 'moment_prefere' => null],
        'PC' => ['decoupage' => 'deux_possibles', 'type_salle' => 'labo_pc', 'moment_prefere' => null],
    ];

    public function reglerSalle(Salle $salle, ?string $type, int $classesSimultanees, User $auteur): void
    {
        $this->exigerGestion($auteur);
        $type = $type === null || $type === '' ? null : (TypeSalle::tryFrom($type) ?? throw new RegleMetierException('Choisissez un type de salle dans la liste.'));
        if ($classesSimultanees < 1 || $classesSimultanees > 10) {
            throw new RegleMetierException('Une salle accueille de 1 à 10 classes en même temps (un terrain d’EPS peut en accueillir plusieurs).');
        }
        $salle->update(['type' => $type->value ?? $salle->type, 'classes_simultanees' => $classesSimultanees]);
    }

    public function reglerRythme(Classe $classe, string $rythme, User $auteur): void
    {
        $this->exigerGestion($auteur);
        $valeur = RythmeClasse::tryFrom($rythme) ?? throw new RegleMetierException('Choisissez le rythme : journée entière, matin ou après-midi.');
        $classe->update(['rythme' => $valeur]);
    }

    /**
     * Règles d'une matière (§ 5.4), appliquées à toutes ses lignes du programme de l'année sur le
     * campus actif, ou aux seules lignes données.
     *
     * @param  array<string, mixed>  $regles  decoupage, heures_max_jour, type_salle, moment_prefere
     * @param  list<int>|null  $lignes
     */
    public function reglerMatiere(AnneeScolaire $annee, int $matiereId, array $regles, User $auteur, ?array $lignes = null): int
    {
        $this->exigerGestion($auteur);
        $valeurs = [
            'decoupage' => self::decoupage($regles['decoupage'] ?? null),
            'heures_max_jour' => $this->heuresMaxJour($regles['heures_max_jour'] ?? null),
            'type_salle' => $this->facultatif($regles['type_salle'] ?? null, fn (string $v) => TypeSalle::tryFrom($v)?->value, 'Choisissez un type de salle dans la liste.'),
            'moment_prefere' => $this->facultatif($regles['moment_prefere'] ?? null, fn (string $v) => MomentPrefere::tryFrom($v)?->value, 'Choisissez le moment préféré dans la liste.'),
        ];
        $programmes = Programme::query()->where('annee_scolaire_id', $annee->id)->where('matiere_id', $matiereId)
            ->when($lignes !== null, fn ($q) => $q->whereKey($lignes))->get();
        if ($programmes->isEmpty()) {
            throw new RegleMetierException('Cette matière n’est au programme d’aucun niveau cette année.');
        }
        DB::transaction(fn () => $programmes->each(fn (Programme $p) => $p->update($valeurs)));

        return $programmes->count();
    }

    /**
     * Le censeur valide des volumes (D-EDT-18), en donnant leur source. Sans source choisie, chaque
     * ligne garde la sienne (reprise de l'année précédente, saisie antérieure) : une ligne sans
     * source est alors refusée.
     *
     * @param  list<int>  $programmes  identifiants des lignes du programme
     * @param  list<int>  $affectations  identifiants des affectations à volume propre
     */
    public function validerVolumes(array $programmes, array $affectations, ?string $source, ?string $precision, User $auteur): int
    {
        $this->exigerGestion($auteur);
        if ($programmes === [] && $affectations === []) {
            throw new RegleMetierException('Cochez les volumes à valider.');
        }
        $libelle = $this->source($source, $precision);
        $lignes = Programme::query()->with(['matiere'])->whereKey($programmes)->get()
            ->concat(Affectation::query()->with(['matiere', 'classe'])->whereKey($affectations)->get());
        foreach ($lignes as $ligne) {
            if ($ligne->volume_horaire === null) {
                throw new RegleMetierException('Le volume de '.$ligne->matiere->libelle.' n’est pas saisi : l’administrateur le saisit d’abord dans le programme.');
            }
            if ($libelle === null && ($ligne->volume_source === null || $ligne->volume_source === '')) {
                throw new RegleMetierException('Le volume de '.$ligne->matiere->libelle.($ligne instanceof Affectation ? ' en '.$ligne->classe->nom : '').' n’a pas de source : choisissez-en une.');
            }
        }
        DB::transaction(function () use ($lignes, $libelle, $auteur) {
            foreach ($lignes as $ligne) {
                $ligne->update([
                    'volume_source' => $libelle ?? $ligne->volume_source,
                    'volume_statut' => Programme::VOLUME_VALIDE,
                    'volume_valide_le' => now(),
                    'volume_valide_par' => $auteur->id,
                ]);
            }
        });

        return $lignes->count();
    }

    /**
     * Indisponibilité d'un membre du personnel du campus, pour l'année active (D-EDT-13).
     *
     * @param  array<string, mixed>  $donnees  personnel_id, jour, heure_debut, heure_fin, niveau, motif
     */
    public function enregistrerIndisponibilite(array $donnees, User $auteur, ?IndisponibilitePersonnel $existante = null): IndisponibilitePersonnel
    {
        $this->exigerGestion($auteur);
        $annee = AnneeScolaire::active() ?? throw new RegleMetierException('Aucune année active : activez l’année d’abord.');
        $personnel = Personnel::query()->deLEntiteCourante()->find((int) ($donnees['personnel_id'] ?? 0))
            ?? throw new RegleMetierException('Choisissez un membre du personnel de l’établissement.');
        $jour = (int) ($donnees['jour'] ?? 0);
        if ($jour < 1 || $jour > 5) {
            throw new RegleMetierException('Choisissez un jour, du lundi au vendredi.');
        }
        $debut = self::heure($donnees['heure_debut'] ?? null) ?? throw new RegleMetierException('Indiquez l’heure de début (par exemple 07:30).');
        $fin = self::heure($donnees['heure_fin'] ?? null) ?? throw new RegleMetierException('Indiquez l’heure de fin (par exemple 12:30).');
        if ($fin <= $debut) {
            throw new RegleMetierException('L’heure de fin doit suivre l’heure de début.');
        }
        $niveau = NiveauIndisponibilite::tryFrom((string) ($donnees['niveau'] ?? '')) ?? throw new RegleMetierException('Choisissez : impossible ou à éviter.');
        $motif = trim((string) ($donnees['motif'] ?? ''));
        $valeurs = [
            'personnel_id' => $personnel->id, 'annee_scolaire_id' => $annee->id, 'jour' => $jour,
            'heure_debut' => $debut.':00', 'heure_fin' => $fin.':00', 'niveau' => $niveau, 'motif' => $motif === '' ? null : mb_substr($motif, 0, 200),
        ];
        $chevauche = IndisponibilitePersonnel::query()->where('personnel_id', $personnel->id)->where('annee_scolaire_id', $annee->id)
            ->where('jour', $jour)->where('heure_debut', '<', $fin.':00')->where('heure_fin', '>', $debut.':00')
            ->when($existante, fn ($q) => $q->whereKeyNot($existante->id))->first();
        if ($chevauche !== null) {
            throw new RegleMetierException($personnel->nomComplet().' a déjà une indisponibilité le '.$chevauche->libelle().' : modifiez-la plutôt.');
        }
        if ($existante !== null) {
            $existante->update($valeurs);

            return $existante;
        }

        return IndisponibilitePersonnel::query()->create($valeurs + ['saisie_par' => $auteur->id]);
    }

    public function supprimerIndisponibilite(IndisponibilitePersonnel $indisponibilite, User $auteur): void
    {
        $this->exigerGestion($auteur);
        if (! Personnel::query()->deLEntiteCourante()->whereKey($indisponibilite->personnel_id)->exists()) {
            throw new RegleMetierException('Ce membre du personnel ne travaille pas dans l’établissement.');
        }
        $indisponibilite->delete();
    }

    /** Valeur enregistrée d'un découpage, ou null (séances d'1 h). Refuse une saisie invalide. */
    public static function decoupage(mixed $saisie): ?string
    {
        $saisie = str_replace(' ', '', trim((string) $saisie));
        if ($saisie === '' || $saisie === 'une_heure') {
            return null;
        }
        if (isset(self::DECOUPAGES[$saisie]) || preg_match('/^[1-4](\+[1-4]){0,9}$/', $saisie) === 1) {
            return $saisie;
        }
        throw new RegleMetierException('Découpage précis : des séances de 1 à 4 h séparées par « + » (par exemple 2+2+1).');
    }

    public static function libelleDecoupage(?string $decoupage): string
    {
        return $decoupage === null ? 'Séances d’1 h' : (self::DECOUPAGES[$decoupage] ?? 'Séances de '.str_replace('+', ' h + ', $decoupage).' h');
    }

    private function source(?string $source, ?string $precision): ?string
    {
        if ($source === null || $source === '') {
            return null;
        }
        $type = SourceVolume::tryFrom($source) ?? throw new RegleMetierException('Choisissez la source dans la liste.');
        $precision = trim((string) $precision);
        if ($type->precisionDemandee() !== null && mb_strlen($precision) < 3) {
            throw new RegleMetierException('Précisez '.$type->precisionDemandee().'.');
        }

        return mb_substr($type->libelle().($precision !== '' ? ' : '.$precision : ''), 0, 200);
    }

    private function heuresMaxJour(mixed $saisie): ?int
    {
        if ($saisie === null || $saisie === '') {
            return null;
        }
        $heures = (int) $saisie;
        if ($heures < 1 || $heures > 4) {
            throw new RegleMetierException('Heures au plus par jour : de 1 à 4.');
        }

        return $heures;
    }

    /** @param  callable(string): ?string  $lire */
    private function facultatif(mixed $saisie, callable $lire, string $erreur): ?string
    {
        if ($saisie === null || $saisie === '') {
            return null;
        }

        return $lire((string) $saisie) ?? throw new RegleMetierException($erreur);
    }

    private static function heure(mixed $valeur): ?string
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
            throw new RegleMetierException('Votre rôle ne permet pas de préparer les emplois du temps.');
        }
    }
}
