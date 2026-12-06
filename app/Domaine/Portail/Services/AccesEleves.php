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
        return $this->pdf->depuisVue('pdf.portail.codes-eleves', [
            'classe' => $classe,
            'codes' => $codes,
            'adresse' => rtrim((string) config('app.url'), '/').'/connexion',
            'entite' => Entite::query()->findOrFail($classe->entite_id),
            'annee' => AnneeScolaire::query()->findOrFail($classe->annee_scolaire_id),
        ], numeroterPages: false);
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
                if ($compte !== null && $compte->actif) {
                    $resultat['deja']++;

                    continue;
                }
                $resultat['codes'][] = ['eleve' => $inscription->eleve, 'code' => $this->preparer($inscription, $compte, $auteur)];
            }
        });
        usort($resultat['codes'], fn ($a, $b) => [$a['eleve']->nom, $a['eleve']->prenoms] <=> [$b['eleve']->nom, $b['eleve']->prenoms]);

        return $resultat;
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
