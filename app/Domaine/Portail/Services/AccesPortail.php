<?php

namespace App\Domaine\Portail\Services;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Communication\Services\MessagesFamilles;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Activations;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Eleves\Modeles\Tuteur;
use App\Domaine\Eleves\Services\Responsables;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\JournalAudit;
use App\Domaine\Socle\Services\Parametres;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Accès des parents au portail (POR-03, SOC-07) : ouvert depuis la fiche de l'élève, enfant par
 * enfant, ou en masse pour les responsables qui ont une adresse e-mail. Avec une adresse, un lien
 * d'activation part par e-mail et le parent choisit son mot de passe ; sans adresse (D21), un code
 * provisoire s'affiche pour être remis en main propre, à changer à la première connexion.
 * Identifiant : l'adresse e-mail ou le numéro de téléphone.
 */
final class AccesPortail
{
    public const COMPTE_DU_PERSONNEL = 'Ce responsable se connecte avec un compte qui sert aussi au personnel : son mot de passe et son activation se gèrent dans Utilisateurs, par un administrateur.';

    public function __construct(
        private readonly Comptes $comptes,
        private readonly EntiteCourante $entiteCourante,
        private readonly JournalAudit $journal,
        private readonly MessagesFamilles $familles,
        private readonly Activations $activations,
        private readonly Responsables $responsables,
        private readonly Parametres $parametres,
    ) {}

    /**
     * S2-11 : le compte du portail d'une fiche, ou celui d'une autre fiche qui porte le même numéro
     * (deux parents, un seul compte de connexion par numéro).
     */
    public function compteDuNumero(int $tuteurId): ?User
    {
        return User::query()->whereIn('tuteur_id', $this->responsables->tuteursDuNumero($tuteurId))
            ->orderByRaw('tuteur_id = ? desc', [$tuteurId])->orderBy('id')->first();
    }

    /**
     * S2-11 : nom affiché d'un compte partagé, « KOUASSI Jean et KOUASSI Ama » (fiches du numéro qui
     * ont l'accès ouvert) ; un seul responsable : son nom habituel. Un nom choisi par le secrétariat
     * n'est jamais remplacé.
     */
    public function actualiserNomFamille(User $compte): void
    {
        if ($compte->nom_famille_personnalise || $compte->tuteur_id === null) {
            return;
        }
        $ids = $this->responsables->tuteursDuNumero((int) $compte->tuteur_id);
        $avecAcces = Responsabilite::query()->whereIn('tuteur_id', $ids)->where('acces_portail', true)->distinct()->pluck('tuteur_id');
        $fiches = Tuteur::query()->whereIn('id', $avecAcces)->orderBy('id')->get();
        $nom = $fiches->count() > 1 ? mb_substr($fiches->map(fn (Tuteur $t) => trim($t->nom.' '.$t->prenoms))->implode(' et '), 0, 190) : null;
        if ($nom !== $compte->nom_famille) {
            $compte->forceFill(['nom_famille' => $nom])->save();
        }
    }

    /** S2-11 : le secrétariat renomme un compte partagé ; vide, le nom redevient automatique. */
    public function renommer(User $compte, string $nom, User $auteur): void
    {
        $this->exigerDroit($auteur);
        if ($compte->tuteur_id === null) {
            throw new RegleMetierException('Seul le compte d’un responsable se renomme ici.');
        }
        $nom = trim(preg_replace('/\s+/', ' ', $nom) ?? '');
        if ($nom !== '' && (mb_strlen($nom) < 3 || mb_strlen($nom) > 190)) {
            throw new RegleMetierException('Le nom du compte compte de 3 à 190 caractères.');
        }
        DB::transaction(function () use ($compte, $nom) {
            $compte->forceFill(['nom_famille' => $nom === '' ? null : $nom, 'nom_famille_personnalise' => $nom !== ''])->save();
            $this->actualiserNomFamille($compte);
            $this->journal->noter($compte, 'compte_renomme', null, ['nom' => $nom === '' ? null : $nom]);
        });
    }

    /**
     * S2-11, numéros recyclés par les opérateurs. La clôture d'année ne ferme rien : les familles
     * consultent le bulletin annuel et la décision pendant les vacances. Sont concernés les accès
     * ouverts aux enfants passés par cet établissement qui n'ont pas d'inscription en cours dans
     * l'année active.
     *
     * @return Collection<int, Responsabilite>
     */
    public function nonReinscrits(?AnneeScolaire $annee = null): Collection
    {
        $annee ??= AnneeScolaire::active();
        if ($annee === null) {
            return new Collection;
        }
        $passes = Inscription::query()->distinct()->pluck('eleve_id');
        $inscrits = $this->entiteCourante->sansCloisonnement(fn () => Inscription::query()->where('annee_scolaire_id', $annee->id)
            ->where('etat', EtatInscription::Active)->distinct()->pluck('eleve_id'));

        return Responsabilite::query()->where('acces_portail', true)->whereIn('eleve_id', $passes)->whereNotIn('eleve_id', $inscrits)
            ->with(['tuteur', 'eleve'])->orderBy('tuteur_id')->get();
    }

    /**
     * Comptes concernés, pour la liste montrée avant confirmation : un compte par numéro, ses enfants.
     *
     * @return list<array{compte: ?User, nom: string, identifiant: ?string, enfants: string}>
     */
    public function comptesNonReinscrits(?AnneeScolaire $annee = null): array
    {
        $lignes = [];
        foreach ($this->nonReinscrits($annee)->groupBy(fn (Responsabilite $r) => $this->compteDuNumero((int) $r->tuteur_id)->id ?? 't'.$r->tuteur_id) as $groupe) {
            $premiere = $groupe->first();
            $compte = $this->compteDuNumero((int) $premiere->tuteur_id);
            $lignes[] = [
                'compte' => $compte,
                'nom' => $compte?->nomAffiche() ?? $premiere->tuteur->nomComplet(),
                'identifiant' => $compte?->identifiantAffiche(),
                'enfants' => $groupe->map(fn (Responsabilite $r) => $r->eleve->nomComplet())->unique()->implode(', '),
            ];
        }

        return $lignes;
    }

    /**
     * Date limite de réinscription de l'année (paramètre portail.date_fermeture_non_reinscrits, « jj/mm »,
     * 31/10 par défaut) : la première date de ce jour et de ce mois à partir du début de l'année.
     */
    public function dateLimite(AnneeScolaire $annee, int $entiteId): CarbonImmutable
    {
        $valeur = (string) $this->parametres->valeur('portail.date_fermeture_non_reinscrits', $entiteId);
        [$jour, $mois] = self::jourMois($valeur) ?? [31, 10];
        $date = CarbonImmutable::create($annee->date_debut->year, $mois, $jour)->startOfDay();

        return $date->lt($annee->date_debut) ? $date->addYear() : $date;
    }

    /** « jj/mm » valide, ou null. @return array{0: int, 1: int}|null */
    public static function jourMois(string $valeur): ?array
    {
        if (preg_match('#^(\d{1,2})/(\d{1,2})$#', trim($valeur), $m) !== 1) {
            return null;
        }
        [$jour, $mois] = [(int) $m[1], (int) $m[2]];

        return checkdate($mois, $jour, 2028) ? [$jour, $mois] : null;
    }

    /** Le secrétariat règle la date limite (« jj/mm »). */
    public function reglerDateLimite(string $valeur, int $entiteId, User $auteur): void
    {
        $this->exigerDroit($auteur);
        $jourMois = self::jourMois($valeur) ?? throw new RegleMetierException('Indiquez la date limite au format jj/mm, par exemple 31/10.');
        $this->parametres->definir('portail.date_fermeture_non_reinscrits', sprintf('%02d/%02d', $jourMois[0], $jourMois[1]), $entiteId);
    }

    /**
     * Ferme les accès des familles non réinscrites : action manuelle confirmée (auteur) ou date limite
     * passée (tâche quotidienne, sans auteur). Rien n'est supprimé ; l'accès se rouvre depuis la fiche.
     * Le compte sans plus aucun enfant est désactivé.
     *
     * @return int nombre d'accès fermés
     */
    public function fermerNonReinscrits(?User $auteur = null, ?AnneeScolaire $annee = null): int
    {
        if ($auteur !== null) {
            $this->exigerDroit($auteur);
        }
        $annee ??= AnneeScolaire::active();
        if ($annee === null) {
            return 0;
        }
        $origine = $auteur === null ? 'date limite de réinscription' : 'action manuelle';

        $familles = array_map(fn (array $l) => $l['nom'].' — '.$l['enfants'], $this->comptesNonReinscrits($annee));

        return DB::transaction(function () use ($annee, $origine, $familles) {
            $fermees = $this->nonReinscrits($annee);
            foreach ($fermees as $responsabilite) {
                $responsabilite->update(['acces_portail' => false]);
                $this->journal->noter($responsabilite, 'fermeture_portail', 'Non réinscrit en '.$annee->libelle.' ('.$origine.')');
            }
            foreach ($fermees->pluck('tuteur_id')->unique() as $tuteurId) {
                $this->desactiverSansEnfant((int) $tuteurId);
            }
            if ($fermees->isNotEmpty()) {
                // La liste des familles sert au résumé affiché sur l'accueil du secrétariat.
                $this->journal->noter($annee, 'fermeture_familles', $origine, ['acces_fermes' => $fermees->count(), 'familles' => array_slice($familles, 0, 500)]);
            }

            return $fermees->count();
        });
    }

    /** Jours d'avance de l'alerte affichée sur l'accueil du secrétariat avant la fermeture automatique. */
    public const JOURS_ALERTE = 7;

    /**
     * Accueil du secrétariat, les 7 jours qui précèdent la date limite : familles qui perdront l'accès.
     *
     * @return array{date: CarbonImmutable, familles: list<string>}|null
     */
    public function alerteFermeture(int $entiteId): ?array
    {
        $annee = AnneeScolaire::active();
        if ($annee === null) {
            return null;
        }
        $limite = $this->dateLimite($annee, $entiteId);
        $aujourdhui = CarbonImmutable::today();
        if ($aujourdhui->lt($limite->subDays(self::JOURS_ALERTE)) || $aujourdhui->gt($limite)) {
            return null;
        }
        $familles = array_map(fn (array $l) => $l['nom'].' — '.$l['enfants'], $this->comptesNonReinscrits($annee));

        return $familles === [] ? null : ['date' => $limite, 'familles' => $familles];
    }

    /**
     * Accueil du secrétariat, les 7 jours qui suivent une fermeture (date limite ou action manuelle) :
     * familles dont l'accès a été fermé.
     *
     * @return array{date: CarbonImmutable, origine: string, familles: list<string>}|null
     */
    public function resumeFermeture(int $entiteId): ?array
    {
        $ligne = DB::table('journal_audit')->where('action', 'fermeture_familles')->where('entite_id', $entiteId)
            ->where('cree_le', '>=', CarbonImmutable::today()->subDays(self::JOURS_ALERTE)->format('Y-m-d H:i:s'))
            ->orderByDesc('id')->first();
        if ($ligne === null) {
            return null;
        }
        $donnees = json_decode((string) $ligne->apres, true) ?: [];

        return [
            'date' => CarbonImmutable::parse($ligne->cree_le),
            'origine' => (string) $ligne->motif,
            'familles' => array_values(array_map('strval', (array) ($donnees['familles'] ?? []))),
        ];
    }

    /**
     * Tâche quotidienne : pour chaque établissement dont la date limite de l'année active est passée.
     *
     * @return int nombre d'accès fermés
     */
    public function fermerApresDateLimite(): int
    {
        $annee = AnneeScolaire::active();
        if ($annee === null) {
            return 0;
        }
        $total = 0;
        foreach (Entite::query()->pluck('id') as $entiteId) {
            if (now()->startOfDay()->gt($this->dateLimite($annee, (int) $entiteId))) {
                $total += $this->entiteCourante->pour((int) $entiteId, fn () => $this->fermerNonReinscrits(null, $annee));
            }
        }

        return $total;
    }

    /** Compte désactivé quand aucune fiche de son numéro n'a plus d'accès ouvert. */
    private function desactiverSansEnfant(int $tuteurId): void
    {
        $ids = $this->responsables->tuteursDuNumero($tuteurId);
        $compte = $this->compteDuNumero($tuteurId);
        if ($compte === null) {
            return;
        }
        $restants = Responsabilite::query()->whereIn('tuteur_id', $ids)->where('acces_portail', true)->exists();
        if (! $restants && $compte->estParentSeulement()) {
            $compte->forceFill(['actif' => false])->save();
        }
        $this->actualiserNomFamille($compte);
    }

    /**
     * Ouvre l'accès du responsable à cet enfant ; crée son compte au premier enfant.
     *
     * nouveau : compte créé ou réactivé ; lien : lien d'activation parti par e-mail ;
     * code : code provisoire à remettre en main propre (aucun message n'est parti).
     *
     * @return array{compte: User, nouveau: bool, lien: bool, code: ?string}
     */
    public function ouvrir(Responsabilite $responsabilite, User $auteur): array
    {
        $this->exigerDroit($auteur);
        $responsabilite->loadMissing(['tuteur', 'eleve']);
        $tuteur = $responsabilite->tuteur;
        $telephone = Telephone::normaliser($tuteur->telephone);
        $telephone = $telephone !== null && Telephone::estValide($telephone) ? $telephone : null;
        $email = $this->familles->adresse($tuteur, MessagesFamilles::EMAIL);
        if ($telephone === null && $email === null) {
            throw new RegleMetierException('Ni le numéro de téléphone ni l’adresse e-mail de '.$tuteur->nomComplet().' ne sont valides : corrigez-les avant d’ouvrir l’accès.');
        }
        $inscription = $this->inscriptionActive($responsabilite->eleve_id)
            ?? throw new RegleMetierException('L’élève n’a pas d’inscription en cours : le portail ne montre que les élèves inscrits.');

        return DB::transaction(function () use ($responsabilite, $tuteur, $telephone, $email, $inscription, $auteur) {
            $nouveau = false;
            // S2-11 : un compte existe déjà pour ce numéro (autre parent) : il est partagé, pas recréé.
            $compte = $this->compteDuNumero($tuteur->id);
            if ($compte === null) {
                [$compte, $emailDuCompte] = $this->compteExistant($telephone, $email);
                if ($compte === null) {
                    if ($telephone === null && $emailDuCompte === null) {
                        throw new RegleMetierException('L’adresse e-mail de '.$tuteur->nomComplet().' est déjà l’identifiant d’un autre responsable : indiquez son numéro de téléphone, il servira d’identifiant.');
                    }
                    [$compte] = $this->comptes->creer(['nom' => $tuteur->nom, 'prenoms' => $tuteur->prenoms, 'telephone' => $telephone,
                        'email' => $emailDuCompte], [$inscription->entite_id => ['parent']]);
                    $nouveau = true;
                }
                $compte->forceFill(['tuteur_id' => $tuteur->id])->save();
            }
            if (! $compte->actif) {
                // Un compte du personnel désactivé ne se rouvre pas par le portail (Utilisateurs seulement).
                if (! $compte->estParentSeulement()) {
                    throw new RegleMetierException(self::COMPTE_DU_PERSONNEL);
                }
                $compte->forceFill(['actif' => true])->save();
                $nouveau = true;
            }

            $responsabilite->update(['acces_portail' => true]);
            $this->rattacher($compte, $inscription->entite_id);
            $this->actualiserNomFamille($compte);
            $this->journal->noter($responsabilite, 'ouverture_portail');
            $envoi = $nouveau ? $this->transmettre($compte, $tuteur, $inscription->entite_id, $auteur) : ['lien' => false, 'code' => null];

            return ['compte' => $compte, 'nouveau' => $nouveau] + $envoi;
        });
    }

    /**
     * Nouveau lien d'activation (ou, sans adresse e-mail, nouveau code provisoire) ; l'ancien ne
     * fonctionne plus.
     *
     * @return array{lien: bool, code: ?string}
     */
    public function renvoyerCode(Responsabilite $responsabilite, User $auteur): array
    {
        $this->exigerDroit($auteur);
        $responsabilite->loadMissing('tuteur');
        $compte = $this->compteDuNumero((int) $responsabilite->tuteur_id);
        if ($compte === null || ! $compte->actif || ! $responsabilite->acces_portail) {
            throw new RegleMetierException('L’accès au portail n’est pas ouvert pour ce responsable.');
        }
        $entiteId = $this->inscriptionActive($responsabilite->eleve_id)->entite_id ?? $this->entiteCourante->principale();

        return $this->transmettre($compte, $responsabilite->tuteur, $entiteId, $auteur);
    }

    /**
     * SOC-07 : ouvre l'accès de tous les responsables autorisés qui ont une adresse e-mail, pour
     * les élèves inscrits de l'établissement (ou d'une classe). Les familles sans adresse sont
     * comptées à part : on leur ouvre l'accès depuis la fiche, code remis en main propre.
     *
     * @return array{ouverts: int, liens: int, deja: int, sans_adresse: int, refus: list<string>}
     */
    public function ouvrirEnMasse(int $entiteId, ?int $classeId, User $auteur): array
    {
        $this->exigerDroit($auteur);
        $bilan = ['ouverts' => 0, 'liens' => 0, 'deja' => 0, 'sans_adresse' => 0, 'refus' => []];
        foreach ($this->candidats($entiteId, $classeId) as $responsabilite) {
            if ($responsabilite->acces_portail) {
                $bilan['deja']++;

                continue;
            }
            if ($this->familles->adresse($responsabilite->tuteur, MessagesFamilles::EMAIL) === null) {
                $bilan['sans_adresse']++;

                continue;
            }
            try {
                $resultat = $this->ouvrir($responsabilite, $auteur);
            } catch (RegleMetierException $erreur) {
                $bilan['refus'][] = $responsabilite->tuteur->nomComplet().' : '.$erreur->getMessage();

                continue;
            }
            $bilan['ouverts']++;
            $bilan['liens'] += $resultat['lien'] ? 1 : 0;
        }

        return $bilan;
    }

    /**
     * Aperçu de l'ouverture en masse, sans rien écrire.
     *
     * @return array{a_ouvrir: int, deja: int, sans_adresse: int}
     */
    public function apercuEnMasse(int $entiteId, ?int $classeId): array
    {
        $apercu = ['a_ouvrir' => 0, 'deja' => 0, 'sans_adresse' => 0];
        foreach ($this->candidats($entiteId, $classeId) as $responsabilite) {
            $cle = match (true) {
                (bool) $responsabilite->acces_portail => 'deja',
                $this->familles->adresse($responsabilite->tuteur, MessagesFamilles::EMAIL) === null => 'sans_adresse',
                default => 'a_ouvrir',
            };
            $apercu[$cle]++;
        }

        return $apercu;
    }

    /** Ferme l'accès à cet enfant ; sans plus aucun enfant, le compte est désactivé. */
    public function fermer(Responsabilite $responsabilite, User $auteur): void
    {
        $this->exigerDroit($auteur);
        DB::transaction(function () use ($responsabilite) {
            $responsabilite->update(['acces_portail' => false]);
            $this->journal->noter($responsabilite, 'fermeture_portail');
            // S2-11 : le compte reste ouvert tant qu'une fiche de son numéro garde un accès.
            $this->desactiverSansEnfant((int) $responsabilite->tuteur_id);
        });
    }

    public function compte(Tuteur $tuteur): ?User
    {
        return $this->compteDuNumero($tuteur->id);
    }

    /** Le compte voit les entités de ses enfants, avec le seul rôle « parent ». */
    private function rattacher(User $compte, int $entiteId): void
    {
        $compte->entites()->syncWithoutDetaching([$entiteId]);
        $registre = app(PermissionRegistrar::class);
        $equipe = $registre->getPermissionsTeamId();
        $registre->setPermissionsTeamId($entiteId);
        $compte->unsetRelation('roles');
        if (! $compte->hasRole('parent')) {
            $compte->assignRole('parent');
        }
        $registre->setPermissionsTeamId($equipe);
        $compte->unsetRelation('roles')->unsetRelation('permissions');
    }

    /**
     * Avec une adresse e-mail : lien d'activation. Sans adresse : code provisoire, envoyé par SMS
     * si la passerelle est réactivée (D18), sinon renvoyé pour être remis en main propre.
     *
     * @return array{lien: bool, code: ?string}
     */
    private function transmettre(User $compte, Tuteur $tuteur, ?int $entiteId, User $auteur): array
    {
        // Lien d'activation ou code : tous deux fixent le mot de passe. Le compte d'un parent qui
        // sert aussi au personnel (ou à un super administrateur) ne se gère pas d'ici.
        if (! $compte->estParentSeulement()) {
            throw new RegleMetierException(self::COMPTE_DU_PERSONNEL);
        }
        $variables = [
            'nom' => trim($tuteur->prenoms.' '.$tuteur->nom),
            'etablissement' => (string) Entite::query()->whereKey($entiteId)->value('nom'),
        ];
        $email = $this->familles->adresse($tuteur, MessagesFamilles::EMAIL);
        if ($email !== null && $this->familles->canal($entiteId) === MessagesFamilles::EMAIL) {
            $lien = $this->activations->emettre($compte, $auteur);
            $identifiant = $compte->email !== null ? 'votre adresse e-mail ('.$compte->email.')' : 'votre numéro de téléphone';
            try {
                $parti = $this->familles->envoyer($email, 'activation_portail', $variables + [
                    'lien' => $lien, 'identifiant' => $identifiant, 'heures' => (string) Activations::DUREE_HEURES,
                ], $compte, $entiteId)->statut !== MessageSortant::PLAFOND;
            } catch (RegleMetierException) {
                $parti = false;
            }
            if ($parti) {
                return ['lien' => true, 'code' => null];
            }
        }

        $code = $this->comptes->reinitialiserMotDePasse($compte, $auteur);
        $numero = $this->familles->canal($entiteId) === MessagesFamilles::SMS ? $this->familles->adresse($tuteur, MessagesFamilles::SMS) : null;
        if ($numero !== null) {
            try {
                $parti = $this->familles->envoyer($numero, 'code_portail', $variables + [
                    'code' => $code, 'adresse' => rtrim((string) config('app.url'), '/').'/portail',
                ], $compte, $entiteId)->statut !== MessageSortant::PLAFOND;
                if ($parti) {
                    return ['lien' => false, 'code' => null];
                }
            } catch (RegleMetierException) {
            }
        }

        return ['lien' => false, 'code' => $code];
    }

    /**
     * Compte déjà présent pour ce numéro ou cette adresse (un membre du personnel qui est aussi
     * parent), et l'adresse utilisable comme identifiant d'un nouveau compte : deux parents qui
     * partagent une adresse e-mail reçoivent chacun leur lien, mais seul le premier s'y connecte
     * avec elle ; l'autre se connecte avec son numéro.
     *
     * @return array{0: ?User, 1: ?string}
     */
    private function compteExistant(?string $telephone, ?string $email): array
    {
        $parTelephone = $telephone !== null ? User::query()->where('telephone', $telephone)->first() : null;
        if ($parTelephone !== null) {
            if ($parTelephone->tuteur_id !== null) {
                throw new RegleMetierException('Ce numéro de téléphone est déjà celui du compte d’un autre responsable.');
            }

            return [$parTelephone, null];
        }
        $parEmail = $email !== null ? User::query()->where('email', mb_strtolower($email))->first() : null;
        if ($parEmail === null) {
            return [null, $email];
        }

        return $parEmail->tuteur_id === null ? [$parEmail, null] : [null, null];
    }

    /** @return Collection<int, Responsabilite> responsables autorisés des élèves inscrits */
    private function candidats(int $entiteId, ?int $classeId): Collection
    {
        $annee = AnneeScolaire::active();
        if ($annee === null) {
            return new Collection;
        }
        $eleves = Inscription::query()->where('entite_id', $entiteId)->where('annee_scolaire_id', $annee->id)
            ->where('etat', EtatInscription::Active)->when($classeId, fn ($q) => $q->where('classe_id', $classeId))->pluck('eleve_id');

        return Responsabilite::query()->with(['tuteur', 'eleve'])->whereIn('eleve_id', $eleves)->get();
    }

    private function inscriptionActive(int $eleveId): ?Inscription
    {
        return Inscription::query()->where('eleve_id', $eleveId)->where('etat', EtatInscription::Active)
            ->orderByDesc('annee_scolaire_id')->first();
    }

    private function exigerDroit(User $auteur): void
    {
        if (! $auteur->can('portail.ouvrir')) {
            throw new RegleMetierException('Votre rôle ne permet pas de gérer l’accès des parents au portail.');
        }
    }
}
