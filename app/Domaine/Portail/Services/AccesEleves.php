<?php

namespace App\Domaine\Portail\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Documents\Pdf;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\JournalAudit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Portail élève (POR-02) : l'élève se connecte avec son matricule et un code provisoire remis
 * par l'établissement sur la liste de sa classe ; il le change à la première connexion
 * (décision du client du 04/12/2026). Il ne voit que ses notes, bulletins, emploi du temps et
 * devoirs.
 */
final class AccesEleves
{
    public function __construct(
        private readonly Comptes $comptes,
        private readonly JournalAudit $journal,
        private readonly Pdf $pdf,
    ) {}

    /**
     * Liste de la classe avec les codes, à découper et remettre à chaque élève.
     *
     * @param  list<array{eleve: Eleve, code: string}>  $codes
     */
    public function listePdf(Classe $classe, array $codes): string
    {
        return $this->couponsPdf(
            'Accès au portail élève · '.$classe->nom,
            'Classe de '.$classe->nom.'. Découpez et remettez à chaque élève sa ligne.',
            array_map(fn (array $ligne) => self::coupon($ligne['eleve'], $ligne['code']), $codes),
            Entite::query()->findOrFail($classe->entite_id),
            AnneeScolaire::query()->findOrFail($classe->annee_scolaire_id),
        );
    }

    /**
     * Coupons à découper (format de la liste par classe), pour toute liste de comptes ouverts.
     *
     * @param  list<array{nom: string, precision: string, type: string, identifiant: string, code: string}>  $coupons
     */
    public function couponsPdf(string $titre, string $introduction, array $coupons, Entite $entite, AnneeScolaire $annee): string
    {
        return $this->pdf->depuisVue('pdf.portail.codes-eleves', [
            'titre' => $titre,
            'introduction' => $introduction,
            'coupons' => $coupons,
            'adresse' => self::adresse(),
            'entite' => $entite,
            'annee' => $annee,
        ], numeroterPages: false);
    }

    /** @return array{nom: string, precision: string, type: string, identifiant: string, code: string} */
    public static function coupon(Eleve $eleve, string $code, string $precision = ''): array
    {
        return ['nom' => $eleve->nom.' '.$eleve->prenoms, 'precision' => $precision, 'type' => 'matricule', 'identifiant' => (string) $eleve->matricule, 'code' => $code];
    }

    /** Adresse de connexion imprimée sur les coupons : celle du site déclarée à l'installation (APP_URL). */
    public static function adresse(): string
    {
        return rtrim((string) config('app.url'), '/').'/connexion';
    }

    /**
     * Ouvre le portail aux élèves inscrits de la classe qui n'ont pas encore de compte actif.
     * Les codes ne sont jamais conservés en clair : ils ne s'affichent que dans ce résultat.
     *
     * @return array{codes: list<array{eleve: Eleve, code: string}>, deja: int}
     */
    public function ouvrirClasse(Classe $classe, User $auteur): array
    {
        $this->exigerDroit($auteur);
        $resultat = ['codes' => [], 'deja' => 0];
        DB::transaction(function () use ($classe, &$resultat, $auteur) {
            foreach ($this->inscrits($classe) as $inscription) {
                $compte = $this->compte($inscription->eleve);
                if ($this->garderMotDePasse($compte, $inscription->entite_id)) {
                    $resultat['deja']++;

                    continue;
                }
                $resultat['codes'][] = ['eleve' => $inscription->eleve, 'code' => $this->preparer($inscription, $compte, $auteur)];
            }
        });
        usort($resultat['codes'], fn ($a, $b) => [$a['eleve']->nom, $a['eleve']->prenoms] <=> [$b['eleve']->nom, $b['eleve']->prenoms]);

        return $resultat;
    }

    /**
     * Dès l'inscription (demande du responsable, 25/12/2026) : ouvre le portail de l'élève et rend
     * son code provisoire, imprimé en coupon sur la fiche d'inscription et remis à l'élève. Le code
     * se crée une seule fois : un compte déjà utilisé (élève réinscrit, même fermé depuis) garde
     * son mot de passe, null ; un mot de passe oublié se remplace par « Nouveau code ».
     */
    public function ouvrirALInscription(Inscription $inscription, User $auteur): ?string
    {
        $this->exigerDroit($auteur);
        $inscription->loadMissing('eleve');
        $compte = $this->compte($inscription->eleve);
        if ($this->garderMotDePasse($compte, $inscription->entite_id)) {
            return null;
        }

        return DB::transaction(fn () => $this->preparer($inscription, $compte, $auteur));
    }

    /**
     * Compte actif, ou fermé mais dont l'élève a déjà choisi son mot de passe : il est rouvert et
     * rattaché tel quel, sans nouveau code. Faux : il faut un code (pas de compte, ou code jamais servi).
     */
    private function garderMotDePasse(?User $compte, int $entiteId): bool
    {
        if ($compte === null || (! $compte->actif && $compte->doit_changer_mdp)) {
            return false;
        }
        if (! $compte->actif) {
            $compte->forceFill(['actif' => true])->save();
            $this->journal->noter($compte, 'ouverture_portail');
        }
        $this->rattacher($compte, $entiteId);

        return true;
    }

    /**
     * Fiche d'inscription réimprimée avec le coupon de l'élève (25/12/2026) : seulement tant qu'il
     * ne s'est jamais connecté (pas de compte, ou code jamais servi). Un nouveau code remplace l'ancien.
     */
    public function codePourFiche(Inscription $inscription, User $auteur): string
    {
        $this->exigerDroit($auteur);
        $inscription->loadMissing('eleve');
        $compte = $this->compte($inscription->eleve);
        if (! $this->nouveauCodePossible($compte)) {
            throw new RegleMetierException($inscription->eleve->prenoms.' a déjà choisi son mot de passe et se connecte avec. En cas d’oubli : « Nouveau code », dans l’onglet Responsables de sa fiche.');
        }

        return DB::transaction(fn () => $this->preparer($inscription, $compte, $auteur));
    }

    /** Pas encore de compte, ou code provisoire jamais servi : un code peut s'imprimer sur la fiche. */
    public function nouveauCodePossible(?User $compte): bool
    {
        return $compte === null || (bool) $compte->doit_changer_mdp;
    }

    /**
     * Depuis la fiche de l'élève : ouvre son portail (code provisoire) ou le rouvre tel quel s'il a
     * déjà choisi son mot de passe (null).
     */
    public function ouvrir(Eleve $eleve, User $auteur): ?string
    {
        $inscription = $this->inscriptionActive($eleve)
            ?? throw new RegleMetierException('L’élève n’a pas d’inscription en cours : le portail ne montre que les élèves inscrits.');

        return $this->ouvrirALInscription($inscription, $auteur);
    }

    /** Code perdu : un nouveau code provisoire remplace l'ancien. */
    public function nouveauCode(Eleve $eleve, User $auteur): string
    {
        $this->exigerDroit($auteur);
        $inscription = $this->inscriptionActive($eleve)
            ?? throw new RegleMetierException('L’élève n’a pas d’inscription en cours : le portail ne montre que les élèves inscrits.');

        return DB::transaction(fn () => $this->preparer($inscription, $this->compte($eleve), $auteur));
    }

    /** Ferme le portail de l'élève : son compte est désactivé, jamais supprimé. */
    public function fermer(Eleve $eleve, User $auteur): void
    {
        $this->exigerDroit($auteur);
        $compte = $this->compte($eleve);
        if ($compte === null || ! $compte->actif) {
            throw new RegleMetierException('Le portail de cet élève n’est pas ouvert.');
        }
        $compte->forceFill(['actif' => false])->save();
        $this->journal->noter($compte, 'fermeture_portail');
    }

    public function compte(Eleve $eleve): ?User
    {
        return User::query()->where('eleve_id', $eleve->id)->first();
    }

    /** @return Collection<int, array{eleve: Eleve, compte: ?User}> élèves inscrits de la classe et leur compte */
    public function classe(Classe $classe): Collection
    {
        $ids = $this->inscrits($classe)->pluck('eleve_id');
        $comptes = User::query()->whereIn('eleve_id', $ids)->get()->keyBy('eleve_id');

        return Eleve::query()->whereIn('id', $ids)->orderBy('nom')->orderBy('prenoms')->get()
            ->map(fn (Eleve $e) => ['eleve' => $e, 'compte' => $comptes->get($e->id)])->values()->toBase();
    }

    /** Crée ou réactive le compte, avec un nouveau code provisoire à changer à la première connexion. */
    private function preparer(Inscription $inscription, ?User $compte, User $auteur): string
    {
        if ($compte === null) {
            $code = $this->comptes->motDePasseTemporaire(8);
            $compte = (new User)->forceFill([
                'nom' => mb_strtoupper($inscription->eleve->nom),
                'prenoms' => $inscription->eleve->prenoms,
                'password' => $code,
                'actif' => true,
                'doit_changer_mdp' => true,
                'eleve_id' => $inscription->eleve_id,
            ]);
            $compte->save();
            $this->journal->noter($compte, 'ouverture_portail');
        } else {
            $compte->forceFill(['actif' => true])->save();
            $code = $this->comptes->reinitialiserMotDePasse($compte, $auteur);
        }
        $this->rattacher($compte, $inscription->entite_id);

        return $code;
    }

    /** Le compte voit l'entité de l'élève, avec le seul rôle « eleve ». */
    private function rattacher(User $compte, int $entiteId): void
    {
        $compte->entites()->syncWithoutDetaching([$entiteId]);
        $registre = app(PermissionRegistrar::class);
        $equipe = $registre->getPermissionsTeamId();
        $registre->setPermissionsTeamId($entiteId);
        $compte->unsetRelation('roles');
        if (! $compte->hasRole('eleve')) {
            $compte->assignRole('eleve');
        }
        $registre->setPermissionsTeamId($equipe);
        $compte->unsetRelation('roles')->unsetRelation('permissions');
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, Inscription> */
    private function inscrits(Classe $classe): \Illuminate\Database\Eloquent\Collection
    {
        return Inscription::query()->with('eleve')->where('classe_id', $classe->id)->where('etat', EtatInscription::Active)->get();
    }

    private function inscriptionActive(Eleve $eleve): ?Inscription
    {
        return Inscription::query()->where('eleve_id', $eleve->id)->where('etat', EtatInscription::Active)->orderByDesc('annee_scolaire_id')->first();
    }

    private function exigerDroit(User $auteur): void
    {
        if (! $auteur->can('portail.ouvrir')) {
            throw new RegleMetierException('Votre rôle ne permet pas d’ouvrir le portail.');
        }
    }
}
