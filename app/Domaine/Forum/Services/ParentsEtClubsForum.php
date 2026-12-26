<?php

namespace App\Domaine\Forum\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Enums\LienParente;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Eleves\Modeles\Tuteur;
use App\Domaine\Eleves\Services\Responsables;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\Modules;
use App\Domaine\VieEtablissement\Modeles\Club;
use App\Domaine\VieEtablissement\Modeles\MembreClub;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Forum, lot 3 : qui sont les membres des groupes de parents et de clubs, lus au moment même (comme ceux
 * des classes) : rien à recopier quand un enfant change de classe ou qu'un élève quitte un club.
 *
 * - Parents d'une classe : les comptes des responsables d'un élève inscrit dans la classe, quand la
 *   fiche de l'élève leur ouvre le portail (« Accès au portail »). Un compte sert toutes les fiches qui
 *   portent son numéro (S2-11). L'élève majeur responsable de lui-même n'y entre pas : il a le groupe
 *   de sa classe.
 * - Club : les élèves membres en cours, inscrits cette année, et l'encadreur du club.
 * - Lot 5, parents d'un niveau : les mêmes parents, pour toutes les classes du niveau.
 */
final class ParentsEtClubsForum
{
    public function __construct(
        private readonly Responsables $responsables,
        private readonly Modules $modules,
        private readonly CharteForum $reglages,
    ) {}

    /**
     * Sortes de groupes ouvertes dans l'établissement (Paramètres › Forum) ; ceux des clubs demandent
     * aussi le module Clubs.
     *
     * @return array{parents: bool, clubs: bool, niveaux: bool, parents_niveaux: bool, disciplines: bool, disciplines_niveaux: bool}
     */
    public function ouverts(int $entiteId): array
    {
        $groupes = $this->reglages->groupes($entiteId);
        $groupes['clubs'] = $groupes['clubs'] && $this->modules->actif('clubs', $entiteId);

        return $groupes;
    }

    /**
     * Établissements où un parent trouve le forum : un enfant y est inscrit cette année, le forum y est
     * ouvert, et des groupes de parents aussi (de la classe ou, lot 5, du niveau).
     *
     * @param  list<array{eleve: Eleve, inscription: Inscription, financier: bool}>  $enfants  Portail::enfants
     * @return list<int>
     */
    public function entitesDuParent(array $enfants): array
    {
        $annee = AnneeScolaire::active();
        if ($annee === null) {
            return [];
        }

        return collect($enfants)->map(fn (array $e) => $e['inscription'])
            ->filter(fn (Inscription $i) => $i->annee_scolaire_id === $annee->id && $i->etat === EtatInscription::Active)
            ->map(fn (Inscription $i) => (int) $i->entite_id)->unique()
            ->filter(fn (int $id) => $this->modules->actif('forum', $id) && ($this->ouverts($id)['parents'] || $this->ouverts($id)['parents_niveaux']))
            ->values()->all();
    }

    /**
     * Classes de l'année où ce compte de parent a un enfant inscrit qui lui ouvre le portail.
     *
     * @return list<int>
     */
    public function classesDuParent(User $compte, int $entiteId, int $anneeId): array
    {
        if ($compte->tuteur_id === null || $compte->eleve_id !== null) {
            return [];
        }
        $eleves = Responsabilite::query()->whereIn('tuteur_id', $this->responsables->tuteursDuCompte($compte))
            ->where('acces_portail', true)->where('lien', '<>', LienParente::EleveMajeur->value)->pluck('eleve_id');
        if ($eleves->isEmpty()) {
            return [];
        }

        return Inscription::query()->whereIn('eleve_id', $eleves)->where('entite_id', $entiteId)->where('annee_scolaire_id', $anneeId)
            ->actives()->distinct()->pluck('classe_id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /**
     * Clubs dont cet élève est membre cette année.
     *
     * @return list<int>
     */
    public function clubsDeLEleve(User $compte, int $entiteId, int $anneeId): array
    {
        if ($compte->eleve_id === null) {
            return [];
        }
        $inscriptions = Inscription::query()->where('eleve_id', $compte->eleve_id)->where('entite_id', $entiteId)
            ->where('annee_scolaire_id', $anneeId)->actives()->pluck('id');

        return $inscriptions->isEmpty() ? [] : MembreClub::query()->enCours()->whereIn('inscription_id', $inscriptions)
            ->distinct()->pluck('club_id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /**
     * Clubs qu'encadre ce membre du personnel dans l'établissement.
     *
     * @return list<int>
     */
    public function clubsEncadres(User $compte, int $entiteId): array
    {
        return $compte->personnel_id === null ? [] : Club::query()->where('entite_id', $entiteId)->where('encadreur_id', $compte->personnel_id)
            ->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /**
     * Les comptes des parents de la classe, avec leur étiquette : « Mère d’Awa », « Père de Koffi et
     * Ama », « Parent de Yao ». Les élèves de la classe se reconnaissent par leur premier prénom.
     *
     * @return list<array{utilisateur: User, role: string}>
     */
    public function parentsDeLaClasse(int $classeId): array
    {
        return $this->parentsDesClasses([$classeId]);
    }

    /**
     * Lot 5 : les comptes des parents de ces classes (un niveau), avec leur étiquette.
     *
     * @param  list<int>  $classeIds
     * @return list<array{utilisateur: User, role: string}>
     */
    public function parentsDesClasses(array $classeIds): array
    {
        $eleves = $classeIds === [] ? collect() : Inscription::query()->with('eleve:id,nom,prenoms')->whereIn('classe_id', $classeIds)->actives()->get()
            ->pluck('eleve', 'eleve_id');
        if ($eleves->isEmpty()) {
            return [];
        }
        $liens = Responsabilite::query()->with('tuteur:id,telephone')->whereIn('eleve_id', $eleves->keys())
            ->where('acces_portail', true)->where('lien', '<>', LienParente::EleveMajeur->value)->get();
        // Un compte par numéro (S2-11) : celui d'une fiche sert aussi les fiches qui portent le même numéro.
        $telephones = $liens->map(fn (Responsabilite $l) => $l->tuteur->telephone)->filter()->unique()->values();
        $tuteurs = Tuteur::query()->whereIn('telephone', $telephones)->pluck('telephone', 'id')
            ->union($liens->mapWithKeys(fn (Responsabilite $l) => [$l->tuteur_id => $l->tuteur->telephone]));
        $comptes = User::query()->whereIn('tuteur_id', $tuteurs->keys())->whereNull('eleve_id')->where('actif', true)
            ->orderBy('nom')->orderBy('prenoms')->get();

        $parents = [];
        foreach ($comptes as $compte) {
            $telephone = $tuteurs->get($compte->tuteur_id);
            $siens = $liens->filter(fn (Responsabilite $l) => $l->tuteur_id === $compte->tuteur_id
                || ($telephone !== null && $l->tuteur->telephone === $telephone));
            if ($siens->isEmpty()) {
                continue;
            }
            $parents[] = ['utilisateur' => $compte, 'role' => self::etiquette($siens, $eleves)];
        }

        return $parents;
    }

    /**
     * Les élèves membres du club cette année (avec un compte), avec leur classe.
     *
     * @return list<array{utilisateur: User, role: string}>
     */
    public function elevesDuClub(int $clubId, int $anneeId): array
    {
        $inscriptions = Inscription::query()->with('classe:id,nom')->where('annee_scolaire_id', $anneeId)->actives()
            ->whereIn('id', MembreClub::query()->enCours()->where('club_id', $clubId)->select('inscription_id'))
            ->get()->keyBy('eleve_id');
        if ($inscriptions->isEmpty()) {
            return [];
        }

        return User::query()->whereIn('eleve_id', $inscriptions->keys())->where('actif', true)->orderBy('nom')->orderBy('prenoms')->get()
            ->map(fn (User $u) => ['utilisateur' => $u, 'role' => 'Élève · '.($inscriptions->get($u->eleve_id)->classe->nom ?? '')])
            ->values()->all();
    }

    /** Le compte de l'encadreur du club, s'il en a un. */
    public function encadreur(Club $club): ?User
    {
        return $club->encadreur_id === null ? null : User::query()->where('personnel_id', $club->encadreur_id)->where('actif', true)->first();
    }

    /**
     * @param  Collection<int, Responsabilite>  $liens
     * @param  Collection<int, mixed>  $eleves  identifiant de l'élève => élève
     */
    private static function etiquette(Collection $liens, Collection $eleves): string
    {
        $prenoms = $liens->pluck('eleve_id')->unique()
            ->map(fn ($id) => Str::before(trim((string) ($eleves->get($id)->prenoms ?? '')).' ', ' '))
            ->filter()->sort()->values()->all();
        $lien = $liens->first()?->lien;
        $qui = match ($lien) {
            LienParente::Pere => 'Père',
            LienParente::Mere => 'Mère',
            LienParente::Tuteur => 'Tuteur',
            default => 'Parent',
        };
        if ($prenoms === []) {
            return $qui;
        }
        $noms = count($prenoms) > 1 ? implode(', ', array_slice($prenoms, 0, -1)).' et '.end($prenoms) : $prenoms[0];

        return $qui.(preg_match('/^[AEIOUYÉÈÊÂÎÔÛaeiouyéèêâîôû]/u', $noms) === 1 ? ' d’' : ' de ').$noms;
    }
}
