<?php

namespace App\Domaine\Eleves\Services;

use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Eleves\Enums\LienParente;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Eleves\Modeles\Tuteur;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Responsables des élèves (ELV-03, RG-ELV-04) : un responsable est reconnu par
 * son téléphone et partagé entre frères et sœurs. Chaque élève garde au moins
 * un responsable, un seul contact prioritaire et au moins un responsable financier.
 */
final class Responsables
{
    public function parTelephone(?string $saisie): ?Tuteur
    {
        $telephone = Telephone::normaliser($saisie);

        return $telephone && Telephone::estValide($telephone) ? Tuteur::query()->where('telephone', $telephone)->first() : null;
    }

    /**
     * Enfants déjà inscrits d'un responsable (CA-ELV-02) : ceux de l'entité active,
     * et le nombre de ceux inscrits ailleurs dans le groupe.
     *
     * @return array{visibles: Collection<int, Eleve>, ailleurs: int}
     */
    public function enfants(Tuteur $tuteur): array
    {
        $tous = $tuteur->eleves()->pluck('eleves.id');
        $visibles = Eleve::query()->visibles()->whereIn('id', $tous)->orderBy('date_naissance')->get();

        return ['visibles' => $visibles, 'ailleurs' => $tous->count() - $visibles->count()];
    }

    /**
     * Rattache un responsable, existant (même téléphone) ou nouveau.
     *
     * @param  array<string, mixed>  $tuteur  telephone, nom, prenoms, civilite…
     * @param  array{lien: string, contact_prioritaire?: bool, responsable_financier?: bool, recoit_sms?: bool}  $lien  l'accès au portail s'ouvre par AccesPortail
     */
    public function rattacher(Eleve $eleve, array $tuteur, array $lien): Responsabilite
    {
        return DB::transaction(function () use ($eleve, $tuteur, $lien) {
            $fiche = $this->parTelephone($tuteur['telephone'] ?? null) ?? $this->creerTuteur($tuteur);

            if (Responsabilite::query()->where('eleve_id', $eleve->id)->where('tuteur_id', $fiche->id)->exists()) {
                throw new RegleMetierException("{$fiche->nomComplet()} est déjà responsable de cet élève.");
            }

            $premier = ! Responsabilite::query()->where('eleve_id', $eleve->id)->exists();
            // Le premier responsable est, par défaut, contact prioritaire et responsable financier.
            $prioritaire = (bool) ($lien['contact_prioritaire'] ?? $premier) || $premier;

            if ($prioritaire) {
                $this->retirerPrioritaire($eleve);
            }

            $responsabilite = Responsabilite::query()->create([
                'eleve_id' => $eleve->id,
                'tuteur_id' => $fiche->id,
                'lien' => LienParente::tryFrom($lien['lien']) ?? throw new RegleMetierException('Précisez le lien avec l’élève : père, mère, tuteur…'),
                'contact_prioritaire' => $prioritaire,
                'prioritaire_unique' => $prioritaire ? 1 : null,
                'responsable_financier' => (bool) ($lien['responsable_financier'] ?? $premier) || $premier,
                'recoit_sms' => (bool) ($lien['recoit_sms'] ?? true),
            ]);

            $this->verifier($eleve);

            return $responsabilite;
        });
    }

    /**
     * @param  array{lien: string, contact_prioritaire: bool, responsable_financier: bool, recoit_sms: bool}  $lien  l'accès au portail s'ouvre par AccesPortail
     */
    public function modifierLien(Responsabilite $responsabilite, array $lien): void
    {
        DB::transaction(function () use ($responsabilite, $lien) {
            if ($lien['contact_prioritaire'] && ! $responsabilite->contact_prioritaire) {
                $this->retirerPrioritaire($responsabilite->eleve);
            }

            $responsabilite->update([
                'lien' => LienParente::tryFrom($lien['lien']) ?? throw new RegleMetierException('Précisez le lien avec l’élève.'),
                'contact_prioritaire' => $lien['contact_prioritaire'],
                'prioritaire_unique' => $lien['contact_prioritaire'] ? 1 : null,
                'responsable_financier' => $lien['responsable_financier'],
                'recoit_sms' => $lien['recoit_sms'],
            ]);

            $this->verifier($responsabilite->eleve);
        });
    }

    /** @param  array<string, mixed>  $donnees */
    public function modifierTuteur(Tuteur $tuteur, array $donnees): void
    {
        $tuteur->update($this->valider($donnees, $tuteur));
    }

    public function retirer(Responsabilite $responsabilite): void
    {
        // Règles vérifiées avant la suppression : rien n'est retiré si elles l'interdisent.
        $liens = Responsabilite::query()->where('eleve_id', $responsabilite->eleve_id)->get();
        if ($liens->count() <= 1) {
            throw new RegleMetierException('Un élève garde au moins un responsable joignable par téléphone.');
        }
        if ($responsabilite->responsable_financier && $liens->where('responsable_financier', true)->count() === 1) {
            throw new RegleMetierException('Un élève garde au moins un responsable financier : désignez-en d’abord un autre.');
        }

        DB::transaction(function () use ($responsabilite) {
            $eleve = $responsabilite->eleve;
            $responsabilite->delete();

            // Le contact prioritaire retiré est remplacé par le premier responsable restant.
            $restants = Responsabilite::query()->where('eleve_id', $eleve->id)->orderBy('id')->get();
            if ($restants->isNotEmpty() && ! $restants->contains('contact_prioritaire', true)) {
                $restants->first()->update(['contact_prioritaire' => true, 'prioritaire_unique' => 1]);
            }

            $this->verifier($eleve);
        });
    }

    /** RG-ELV-04, contrôlé après chaque modification. */
    public function verifier(Eleve $eleve): void
    {
        $liens = Responsabilite::query()->where('eleve_id', $eleve->id)->get();

        if ($liens->isEmpty()) {
            throw new RegleMetierException('Un élève garde au moins un responsable joignable par téléphone.');
        }
        if ($liens->where('contact_prioritaire', true)->count() !== 1) {
            throw new RegleMetierException('Un élève a un seul contact prioritaire.');
        }
        if (! $liens->contains('responsable_financier', true)) {
            throw new RegleMetierException('Un élève garde au moins un responsable financier.');
        }
    }

    /** @param  array<string, mixed>  $donnees */
    private function creerTuteur(array $donnees): Tuteur
    {
        return Tuteur::query()->create($this->valider($donnees));
    }

    private function retirerPrioritaire(Eleve $eleve): void
    {
        Responsabilite::query()->where('eleve_id', $eleve->id)->where('contact_prioritaire', true)->get()
            ->each(fn (Responsabilite $r) => $r->update(['contact_prioritaire' => false, 'prioritaire_unique' => null]));
    }

    /**
     * @param  array<string, mixed>  $donnees
     * @return array<string, mixed>
     */
    private function valider(array $donnees, ?Tuteur $tuteur = null): array
    {
        $telephone = Telephone::normaliser($donnees['telephone'] ?? null);
        if ($telephone === null || ! Telephone::estValide($telephone)) {
            throw new RegleMetierException('Le téléphone du responsable est obligatoire : 10 chiffres, par ex. 07 07 12 34 56.');
        }
        if (Tuteur::query()->where('telephone', $telephone)->when($tuteur, fn ($q) => $q->whereKeyNot($tuteur->id))->exists()) {
            throw new RegleMetierException('Ce numéro est déjà celui d’un autre responsable.');
        }

        $nom = mb_strtoupper(trim((string) ($donnees['nom'] ?? '')));
        $prenoms = trim((string) ($donnees['prenoms'] ?? ''));
        if ($nom === '' || $prenoms === '') {
            throw new RegleMetierException('Le nom et les prénoms du responsable sont obligatoires.');
        }

        $telephone2 = Telephone::normaliser($donnees['telephone_2'] ?? null);
        if ($telephone2 !== null && ! Telephone::estValide($telephone2)) {
            throw new RegleMetierException('Le second téléphone du responsable est invalide.');
        }

        $email = trim((string) ($donnees['email'] ?? ''));
        if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RegleMetierException('L’adresse e-mail du responsable est invalide.');
        }

        $texte = fn (string $cle, int $max) => ($v = trim((string) ($donnees[$cle] ?? ''))) === '' ? null : mb_substr($v, 0, $max);

        return [
            'civilite' => in_array($donnees['civilite'] ?? null, ['M.', 'Mme', 'Mlle'], true) ? $donnees['civilite'] : null,
            'nom' => mb_substr($nom, 0, 80),
            'prenoms' => mb_substr($prenoms, 0, 120),
            'telephone' => $telephone,
            'telephone_2' => $telephone2,
            'email' => $email === '' ? null : mb_strtolower($email),
            'profession' => $texte('profession', 80),
            'adresse' => $texte('adresse', 255),
        ];
    }
}
