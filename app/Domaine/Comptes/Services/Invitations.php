<?php

namespace App\Domaine\Comptes\Services;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Communication\Services\Messagerie;
use App\Domaine\Communication\Services\ModelesMessages;
use App\Domaine\Comptes\Modeles\JetonActivation;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Pedagogie\Services\Personnels;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\JournalAudit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Invitations du personnel (Phase 2, module 7). Un compte qui a une adresse e-mail reçoit un lien
 * d'activation (72 heures, une seule fois) : son titulaire choisit lui-même son mot de passe, que
 * personne d'autre ne voit. Sans adresse, le mot de passe temporaire reste affiché une seule fois.
 * Les liens sont ceux du portail (Activations) ; les parents et les élèves gardent leurs écrans.
 */
final class Invitations
{
    public const EN_ATTENTE = 'en_attente';

    public const EXPIREE = 'expiree';

    public const ACCEPTEE = 'acceptee';

    public const ANNULEE = 'annulee';

    public const ETATS = [
        self::EN_ATTENTE => 'En attente',
        self::EXPIREE => 'Expirée',
        self::ACCEPTEE => 'Acceptée',
        self::ANNULEE => 'Annulée',
    ];

    /**
     * Rôle proposé par défaut selon la fonction, pour la création en masse (validé le 06/12/2026) : la
     * direction et les « autres » n'ont pas de rôle proposé, on le choisit ligne par ligne.
     */
    public const ROLE_PROPOSE = [
        'enseignant' => 'enseignant',
        'educateur' => 'surveillant',
        'administratif' => 'secretaire',
    ];

    public function __construct(
        private readonly Comptes $comptes,
        private readonly Activations $activations,
        private readonly Messagerie $messagerie,
        private readonly ModelesMessages $modeles,
        private readonly Personnels $personnels,
        private readonly EntiteCourante $entiteCourante,
        private readonly JournalAudit $journal,
    ) {}

    /**
     * Juste après la création d'un compte du personnel : invitation par e-mail s'il a une adresse
     * (le mot de passe temporaire n'est alors montré à personne), sinon le mot de passe temporaire.
     *
     * Si l'invitation ne peut pas partir (plafond d'e-mails…), le mot de passe temporaire est rendu
     * à la place : le compte reste utilisable.
     *
     * @return array{invite: bool, motDePasse: ?string, raison: ?string}
     */
    public function apresCreation(User $compte, string $motDePasse, User $auteur): array
    {
        if ($compte->email === null) {
            return ['invite' => false, 'motDePasse' => $motDePasse, 'raison' => null];
        }
        try {
            $this->inviter($compte, $auteur);
        } catch (RegleMetierException $erreur) {
            return ['invite' => false, 'motDePasse' => $motDePasse, 'raison' => $erreur->getMessage()];
        }

        return ['invite' => true, 'motDePasse' => null, 'raison' => null];
    }

    /** Envoie (ou renvoie) le lien d'invitation ; un lien précédent ne fonctionne plus. */
    public function inviter(User $compte, User $auteur): MessageSortant
    {
        if ($compte->estParentSeulement() || $compte->estEleveSeulement()) {
            throw new RegleMetierException('Les comptes des parents et des élèves s’ouvrent depuis la fiche de l’élève (onglet Responsables).');
        }
        if (! $compte->actif) {
            throw new RegleMetierException('Ce compte est désactivé : réactivez-le avant de l’inviter.');
        }
        if ($compte->email === null) {
            throw new RegleMetierException('Ce compte n’a pas d’adresse e-mail : indiquez-la, ou réinitialisez son mot de passe et remettez-le en main propre.');
        }
        $this->comptes->verifierGestion($compte, $auteur, 'utilisateurs.reinitialiser');
        if ($compte->is($auteur)) {
            throw new RegleMetierException('Vous ne pouvez pas vous inviter vous-même.');
        }

        $entiteId = $this->entiteDe($compte);

        return DB::transaction(function () use ($compte, $auteur, $entiteId) {
            $lien = $this->activations->emettre($compte, $auteur);
            $variables = [
                'nom' => trim($compte->prenoms.' '.$compte->nom),
                'lien' => $lien,
                'identifiant' => $compte->email,
                'heures' => (string) Activations::DUREE_HEURES,
                'etablissement' => (string) Entite::query()->whereKey($entiteId)->value('nom'),
            ];
            $message = $this->messagerie->email(
                (string) $compte->email,
                strtr((string) config('talensys.messages.invitation_personnel.sujet'), ['{etablissement}' => $variables['etablissement']]),
                $this->modeles->rendre('invitation_personnel', $variables, $entiteId),
                $compte,
                $entiteId,
            );
            if ($message->statut === MessageSortant::PLAFOND) {
                throw new RegleMetierException('Le plafond d’e-mails du mois est atteint : l’invitation n’est pas partie. Réinitialisez plutôt le mot de passe et remettez-le en main propre.');
            }
            // Tant que le lien n'est pas utilisé, le mot de passe temporaire tiré à la création ne sert pas.
            $compte->forceFill(['doit_changer_mdp' => true])->save();
            $this->journal->noter($compte, 'invitation_envoyee', null, ['entite_id' => $entiteId]);

            return $message;
        });
    }

    public function annuler(User $compte, User $auteur): void
    {
        $this->comptes->verifierGestion($compte, $auteur, 'utilisateurs.reinitialiser');
        $annulees = JetonActivation::query()->where('user_id', $compte->id)->whereNull('utilise_le')->whereNull('annule_le')->update(['annule_le' => now()]);
        if ($annulees === 0) {
            throw new RegleMetierException('Aucune invitation en cours pour ce compte.');
        }
        $this->journal->noter($compte, 'invitation_annulee');
    }

    /** Renvoie toutes les invitations expirées du campus (jamais celles déjà acceptées). */
    public function relancerExpirees(int $entiteId, User $auteur): int
    {
        $relancees = 0;
        foreach ($this->suivi($entiteId)->where('etat', self::EXPIREE) as $ligne) {
            try {
                $this->inviter($ligne['compte'], $auteur);
                $relancees++;
            } catch (RegleMetierException) {
                // Compte hors de son périmètre ou plafond atteint : il reste dans la liste.
            }
        }

        return $relancees;
    }

    /**
     * Dernière invitation de chaque compte du personnel du campus, avec son état.
     *
     * @return Collection<int, array{compte: User, etat: string, envoyee_le: ?CarbonImmutable, expire_le: CarbonImmutable, acceptee_le: ?CarbonImmutable, emise_par: ?string}>
     */
    public function suivi(int $entiteId): Collection
    {
        $comptes = User::query()
            ->whereHas('entites', fn ($q) => $q->whereKey($entiteId))
            ->whereNull('tuteur_id')->whereNull('eleve_id')
            ->get()->keyBy('id');
        $derniers = JetonActivation::query()->whereIn('user_id', $comptes->keys())
            ->whereIn('id', JetonActivation::query()->selectRaw('MAX(id)')->where('nature', JetonActivation::ACTIVATION)->groupBy('user_id'))
            ->with('emetteur:id,nom,prenoms')
            ->orderByDesc('created_at')->get();

        $suivi = collect();
        foreach ($derniers as $jeton) {
            $compte = $comptes->get($jeton->user_id);
            if (! $compte instanceof User) {
                continue;
            }
            $suivi->push([
                'compte' => $compte,
                'etat' => match (true) {
                    $jeton->utilise_le !== null => self::ACCEPTEE,
                    $jeton->annule_le !== null => self::ANNULEE,
                    $jeton->expire_le->isPast() => self::EXPIREE,
                    default => self::EN_ATTENTE,
                },
                'envoyee_le' => $jeton->created_at,
                'expire_le' => $jeton->expire_le,
                'acceptee_le' => $jeton->utilise_le,
                'emise_par' => $jeton->emetteur?->nomComplet(),
            ]);
        }

        return $suivi;
    }

    /**
     * Membres actifs du personnel du campus qui n'ont pas encore de compte, avec le rôle proposé.
     *
     * @return Collection<int, array{personnel: Personnel, role: ?string}>
     */
    public function personnelSansCompte(): Collection
    {
        return Personnel::query()->deLEntiteCourante()->where('actif', true)->whereDoesntHave('compte')
            ->orderBy('nom')->orderBy('prenoms')->get()
            ->map(fn (Personnel $p) => ['personnel' => $p, 'role' => self::ROLE_PROPOSE[$p->fonction->value] ?? null])
            ->toBase();
    }

    /**
     * Création en masse (Phase 2, module 7) : un compte par membre choisi, avec son rôle dans le
     * campus de travail ; invitation par e-mail, ou mot de passe temporaire à remettre en main propre.
     * Une ligne refusée (doublon d'identifiant, rôle non attribuable…) n'empêche pas les autres.
     *
     * @param  array<int, string>  $choix  identifiant du membre du personnel => rôle
     * @return array{invites: list<string>, motsDePasse: list<array{nom: string, identifiant: string, motDePasse: string}>, refus: list<string>}
     */
    public function creerEnMasse(array $choix, User $auteur): array
    {
        $resultat = ['invites' => [], 'motsDePasse' => [], 'refus' => []];
        $personnes = Personnel::query()->deLEntiteCourante()->whereIn('id', array_keys($choix))->get()->keyBy('id');

        foreach ($choix as $personnelId => $role) {
            $personnel = $personnes->get($personnelId);
            if ($personnel === null || $role === '') {
                continue;
            }
            try {
                [$compte, $motDePasse] = $this->personnels->creerCompte($personnel, $role, $auteur);
                $suite = $this->apresCreation($compte, $motDePasse, $auteur);
                if ($suite['invite']) {
                    $resultat['invites'][] = $compte->nomComplet();
                } else {
                    $resultat['motsDePasse'][] = ['nom' => $compte->nomComplet(), 'identifiant' => $compte->identifiantAffiche(), 'motDePasse' => (string) $suite['motDePasse']];
                }
            } catch (RegleMetierException $erreur) {
                $resultat['refus'][] = $personnel->nomComplet().' : '.$erreur->getMessage();
            }
        }
        $this->journal->noter($auteur, 'comptes_en_masse', null, [
            'entite_id' => $this->entiteCourante->principale(), 'invites' => count($resultat['invites']), 'temporaires' => count($resultat['motsDePasse']), 'refus' => count($resultat['refus']),
        ]);

        return $resultat;
    }

    private function entiteDe(User $compte): ?int
    {
        $courante = $this->entiteCourante->principale();
        $attributions = $compte->attributions();

        return $courante !== null && $attributions->has($courante) ? $courante : ($attributions->keys()->first() ?? $courante);
    }
}
