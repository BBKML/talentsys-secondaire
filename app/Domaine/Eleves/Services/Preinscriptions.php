<?php

namespace App\Domaine\Eleves\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Eleves\Enums\LienParente;
use App\Domaine\Eleves\Enums\StatutPreinscription;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Preinscription;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Modules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Préinscription en ligne (30/12/2026) : module « sur demande », fermé tant que l'école ne l'a pas activé. */
final class Preinscriptions
{
    public const MODULE = 'preinscription';

    public function __construct(
        private readonly EntiteCourante $entite,
        private readonly Modules $modules,
    ) {}

    /** @return Collection<int, Entite> établissements qui reçoivent des demandes en ligne */
    public function etablissements(): Collection
    {
        return Entite::query()->actives()->orderBy('nom')->get()->filter(fn (Entite $e) => $this->modules->actif(self::MODULE, $e->id))->values()->toBase();
    }

    /**
     * Demande d'une famille, sans connexion. Une demande identique déjà en attente n'est pas doublée, et la
     * réponse reste la même : la page ne dit rien de ce que l'école a déjà enregistré.
     *
     * @param  array<string, mixed>  $saisie
     */
    public function deposer(int $entiteId, array $saisie): void
    {
        if (! $this->etablissements()->contains('id', $entiteId)) {
            throw new RegleMetierException('Choisissez l’établissement.');
        }
        $this->entite->pour($entiteId, function () use ($entiteId, $saisie) {
            $donnees = $this->valider($saisie);
            $deja = Preinscription::query()->where('statut', StatutPreinscription::EnAttente)->where('nom', $donnees['nom'])->where('prenoms', $donnees['prenoms'])
                ->where('date_naissance', $donnees['date_naissance'])->where('responsable_telephone', $donnees['responsable_telephone'])->exists();
            if (! $deja) {
                Preinscription::query()->create(['entite_id' => $entiteId, 'statut' => StatutPreinscription::EnAttente] + $donnees);
            }
        });
    }

    public function classerSansSuite(Preinscription $demande, User $auteur): void
    {
        $this->exigerDroit($auteur);
        $this->exigerEnAttente($demande);
        $demande->update(['statut' => StatutPreinscription::Refusee, 'traitee_par' => $auteur->id, 'traitee_le' => now()]);
    }

    /** L'élève vient d'être inscrit à partir de cette demande. */
    public function marquerInscrite(Preinscription $demande, Inscription $inscription, User $auteur): void
    {
        $this->exigerDroit($auteur);
        $this->exigerEnAttente($demande);
        $demande->update(['statut' => StatutPreinscription::Inscrite, 'inscription_id' => $inscription->id, 'traitee_par' => $auteur->id, 'traitee_le' => now()]);
    }

    private function exigerDroit(User $auteur): void
    {
        if (! $auteur->can('preinscriptions.traiter')) {
            throw new RegleMetierException('Votre rôle ne permet pas de traiter les préinscriptions.');
        }
    }

    private function exigerEnAttente(Preinscription $demande): void
    {
        if ($demande->statut !== StatutPreinscription::EnAttente) {
            throw new RegleMetierException('Cette demande est déjà traitée.');
        }
    }

    /**
     * @param  array<string, mixed>  $saisie
     * @return array<string, mixed>
     */
    private function valider(array $saisie): array
    {
        $texte = function (string $cle, int $max, ?string $obligatoire = null) use ($saisie): ?string {
            $valeur = $saisie[$cle] ?? '';
            $valeur = is_scalar($valeur) ? trim(strip_tags((string) $valeur)) : '';
            if ($valeur === '' && $obligatoire !== null) {
                throw new RegleMetierException($obligatoire);
            }
            if (mb_strlen($valeur) > $max) {
                throw new RegleMetierException("Un des textes est trop long ($max caractères au plus).");
            }

            return $valeur === '' ? null : $valeur;
        };
        $nom = mb_strtoupper((string) $texte('nom', 80, 'Indiquez le nom de l’enfant.'));
        $prenoms = $texte('prenoms', 120, 'Indiquez les prénoms de l’enfant.');
        $sexe = $texte('sexe', 1);
        if (! in_array($sexe, ['F', 'M'], true)) {
            throw new RegleMetierException('Indiquez si l’enfant est une fille ou un garçon.');
        }
        $date = (string) $texte('date_naissance', 10, 'Indiquez la date de naissance de l’enfant.');
        $naissance = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? CarbonImmutable::createFromFormat('!Y-m-d', $date) : null;
        $age = $naissance ? (int) $naissance->diffInYears(CarbonImmutable::today()) : -1;
        if ($naissance === null || $age < 8 || $age > 30) {
            throw new RegleMetierException('Vérifiez la date de naissance : un élève du secondaire a entre 8 et 30 ans.');
        }
        $niveau = Niveau::query()->find((int) $texte('niveau_id', 20, 'Choisissez la classe demandée.')) ?? throw new RegleMetierException('Choisissez la classe demandée.');
        $lien = LienParente::tryFrom((string) $texte('responsable_lien', 20)) ?? throw new RegleMetierException('Indiquez votre lien avec l’enfant.');
        $responsableNom = mb_strtoupper((string) $texte('responsable_nom', 80, 'Indiquez votre nom.'));
        $responsablePrenoms = $texte('responsable_prenoms', 120, 'Indiquez vos prénoms.');
        $telephone = Telephone::normaliser($texte('responsable_telephone', 25));
        if ($telephone === null || ! Telephone::estValide($telephone)) {
            throw new RegleMetierException('Indiquez un numéro de téléphone à 10 chiffres, par exemple 07 07 12 34 56.');
        }
        $email = $texte('responsable_email', 150);
        if ($email !== null && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RegleMetierException('Vérifiez l’adresse e-mail.');
        }
        $national = $texte('matricule_national', 30);

        return [
            'niveau_id' => $niveau->id, 'nom' => $nom, 'prenoms' => $prenoms, 'sexe' => $sexe, 'date_naissance' => $naissance->toDateString(),
            'lieu_naissance' => $texte('lieu_naissance', 80), 'matricule_national' => $national === null ? null : mb_strtoupper($national),
            'etablissement_origine' => $texte('etablissement_origine', 150), 'responsable_nom' => $responsableNom, 'responsable_prenoms' => $responsablePrenoms,
            'responsable_telephone' => $telephone, 'responsable_email' => $email === null ? null : mb_strtolower($email), 'responsable_lien' => $lien,
            'message' => $texte('message', 500),
        ];
    }
}
