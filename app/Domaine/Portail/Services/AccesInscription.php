<?php

namespace App\Domaine\Portail\Services;

use App\Domaine\Communication\Services\MessagesFamilles;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use Illuminate\Support\Collection;

/**
 * Accès au portail ouverts dès l'inscription et la réinscription (demande du responsable,
 * 25/12/2026), sans page à part pour les créer ensuite (« Comptes du portail » a disparu) :
 * - l'élève reçoit un code provisoire (identifiant : son matricule), imprimé sur un coupon à
 *   découper et remis à l'élève lui-même ;
 * - chaque responsable reçoit son lien d'activation par e-mail ; sans adresse, un code provisoire
 *   sur son propre coupon (identifiant : son numéro de téléphone).
 * Le code se crée une seule fois : un compte déjà utilisé garde son mot de passe ; un mot de passe
 * oublié se remplace par « Nouveau code » sur la fiche de l'élève. Les codes ne sont jamais conservés : ni en base
 * en clair, ni dans la fiche gardée au registre.
 */
final class AccesInscription
{
    public function __construct(
        private readonly AccesEleves $eleves,
        private readonly AccesPortail $parents,
        private readonly MessagesFamilles $familles,
    ) {}

    /**
     * Sans $parentsSansAdresse (réinscription d'une classe, parents pas forcément présents), un
     * parent sans adresse e-mail n'est pas ouvert : son code se remet en main propre depuis la fiche
     * de l'élève.
     *
     * @return array{codes: array<string, string>, notes: list<string>, liens: int, sans_adresse: list<int>} codes :
     *                                                                                                       « eleve » ou « tuteur:ID » => code provisoire ; notes : ce qui n'a pas pu être ouvert, et
     *                                                                                                       pourquoi ; liens : liens d'activation partis par e-mail ; sans_adresse : fiches des parents laissés
     */
    public function ouvrir(Inscription $inscription, User $auteur, bool $parentsSansAdresse = true): array
    {
        if (! $auteur->can('portail.ouvrir')) {
            return ['codes' => [], 'notes' => ['Votre rôle ne permet pas d’ouvrir le portail : le secrétariat l’ouvre depuis la fiche de l’élève.'], 'liens' => 0, 'sans_adresse' => []];
        }
        $inscription->loadMissing('eleve.responsabilites.tuteur');
        $codes = [];
        $notes = [];
        $liens = 0;
        $sansAdresse = [];

        try {
            $code = $this->eleves->ouvrirALInscription($inscription, $auteur);
            if ($code !== null) {
                $codes['eleve'] = $code;
            }
        } catch (RegleMetierException $erreur) {
            $notes[] = 'Portail de l’élève : '.$erreur->getMessage();
        }

        foreach ($inscription->eleve->responsabilites as $responsabilite) {
            // Accès déjà ouvert (autre enfant inscrit) : rien ne change, le parent garde son mot de passe.
            if ($responsabilite->acces_portail && $this->parents->compte($responsabilite->tuteur)?->actif) {
                continue;
            }
            if (! $parentsSansAdresse && $this->familles->adresse($responsabilite->tuteur, MessagesFamilles::EMAIL) === null) {
                $sansAdresse[] = (int) $responsabilite->tuteur_id;

                continue;
            }
            if (($refus = $this->refusAutomatique($responsabilite)) !== null) {
                $notes[] = $refus;

                continue;
            }
            try {
                $resultat = $this->parents->ouvrir($responsabilite, $auteur);
            } catch (RegleMetierException $erreur) {
                $notes[] = $responsabilite->tuteur->nomComplet().' : '.$erreur->getMessage();

                continue;
            }
            // Lien d'activation, ou compte déjà utilisé : le parent est prévenu que l'enfant s'ajoute.
            $liens += $resultat['lien'] || $resultat['prevenu'] ? 1 : 0;
            if ($resultat['code'] !== null) {
                $codes['tuteur:'.$responsabilite->tuteur_id] = $resultat['code'];
            }
        }

        return ['codes' => $codes, 'notes' => $notes, 'liens' => $liens, 'sans_adresse' => $sansAdresse];
    }

    /**
     * Ouverture automatique (inscription, réinscription, responsable ajouté) : jamais sur le compte
     * d'un membre du personnel. Le téléphone ou l'adresse e-mail saisis pour le parent sont ceux
     * d'un compte du personnel : erreur de saisie probable, rien n'est ouvert, la phrase le dit.
     * Si c'est bien la même personne, le secrétariat ouvre l'accès depuis la fiche de l'élève.
     */
    public function refusAutomatique(Responsabilite $responsabilite): ?string
    {
        $responsabilite->loadMissing('tuteur');
        $tuteur = $responsabilite->tuteur;
        $compte = $this->parents->compteExistantPour($tuteur);
        if ($compte === null || $compte->attributions()->flatten()->diff(['parent'])->isEmpty()) {
            return null;
        }
        $email = $this->familles->adresse($tuteur, MessagesFamilles::EMAIL);
        $coordonnee = $email !== null && $compte->email === $email
            ? 'son adresse e-mail ('.$email.') est celle'
            : 'son numéro de téléphone est celui';

        return $tuteur->nomComplet().' : '.$coordonnee.' du compte de '.$compte->nomComplet().', du personnel de l’établissement. Rien n’a été ouvert : vérifiez l’adresse avec la famille et corrigez-la sur la fiche de l’élève. Si c’est bien la même personne, ouvrez son accès depuis la fiche.';
    }

    /**
     * Réinscription d'une classe, ou classe importée : ouvre le portail de chaque élève (coupons)
     * et de ses parents qui ont une adresse e-mail (lien d'activation).
     *
     * @param  iterable<Inscription>  $inscriptions
     * @return array{coupons: list<array{nom: string, precision: string, type: string, identifiant: string, code: string}>, notes: list<string>, liens: int, sans_adresse: int}
     */
    public function ouvrirPlusieurs(iterable $inscriptions, User $auteur): array
    {
        $bilan = ['coupons' => [], 'notes' => [], 'liens' => 0, 'sans_adresse' => 0];
        $sansAdresse = [];
        foreach ($inscriptions as $inscription) {
            $resultat = $this->ouvrir($inscription, $auteur, parentsSansAdresse: false);
            array_push($bilan['coupons'], ...$this->coupons($inscription, $resultat['codes']));
            $bilan['liens'] += $resultat['liens'];
            // Un parent de plusieurs élèves de la classe ne compte qu'une fois.
            $sansAdresse = array_unique([...$sansAdresse, ...$resultat['sans_adresse']]);
            foreach ($resultat['notes'] as $note) {
                if (! in_array($note, $bilan['notes'], true)) {
                    $bilan['notes'][] = $note;
                }
            }
        }
        $bilan['sans_adresse'] = count($sansAdresse);

        return $bilan;
    }

    /**
     * Bilan d'ouverture d'une classe (réinscription, import), à la suite du message : nouveaux
     * codes, liens partis, parents sans adresse laissés.
     *
     * @param  array{coupons: list<array<string, string>>, liens: int, sans_adresse: int}  $bilan  résultat de ouvrirPlusieurs()
     */
    public static function resume(array $bilan): string
    {
        $codes = count($bilan['coupons']);
        $phrase = match (true) {
            $codes === 1 => ' Portail : 1 nouveau code, sur la feuille de coupons téléchargée.',
            $codes > 1 => " Portail : $codes nouveaux codes, sur la feuille de coupons téléchargée.",
            default => '',
        };
        $phrase .= match (true) {
            $bilan['liens'] === 1 => ' 1 parent reçoit son accès par e-mail.',
            $bilan['liens'] > 1 => " {$bilan['liens']} parents reçoivent leur accès par e-mail.",
            default => '',
        };

        return $phrase.match (true) {
            $bilan['sans_adresse'] === 1 => ' 1 parent sans adresse e-mail : ouvrez son accès depuis la fiche de l’élève quand il passe.',
            $bilan['sans_adresse'] > 1 => " {$bilan['sans_adresse']} parents sans adresse e-mail : ouvrez leur accès depuis la fiche de l’élève quand ils passent.",
            default => '',
        };
    }

    /**
     * Classes de l'année active où le portail reste à ouvrir (élèves importés, ou inscrits avant
     * l'ouverture automatique du 25/12/2026) : élèves sans accès actif, parents qui ont une adresse
     * e-mail et pas encore d'accès. Quatre requêtes pour tout l'établissement.
     *
     * @return list<array{classe: Classe, eleves: int, parents: int}>
     */
    public function classesAOuvrir(int $entiteId): array
    {
        $annee = AnneeScolaire::active();
        if ($annee === null) {
            return [];
        }
        /** @var Collection<int, int> $inscrits eleve_id => classe_id */
        $inscrits = Inscription::query()->where('entite_id', $entiteId)->where('annee_scolaire_id', $annee->id)
            ->where('etat', EtatInscription::Active)->whereNotNull('classe_id')->pluck('classe_id', 'eleve_id')->toBase();
        if ($inscrits->isEmpty()) {
            return [];
        }
        $actifs = User::query()->whereIn('eleve_id', $inscrits->keys())->where('actif', true)->pluck('eleve_id')->flip();
        $eleves = $inscrits->reject(fn ($classeId, $eleveId) => $actifs->has($eleveId))->countBy();
        $parents = Responsabilite::query()->with('tuteur')->whereIn('eleve_id', $inscrits->keys())->where('acces_portail', false)->get()
            ->filter(fn (Responsabilite $r) => $this->familles->adresse($r->tuteur, MessagesFamilles::EMAIL) !== null)
            ->map(fn (Responsabilite $r) => $inscrits[$r->eleve_id])->countBy();

        return Classe::query()->whereIn('id', $eleves->keys()->merge($parents->keys())->unique()->values())->where('archivee', false)
            ->orderBy('nom')->get()
            ->map(fn (Classe $c) => ['classe' => $c, 'eleves' => (int) $eleves->get($c->id, 0), 'parents' => (int) $parents->get($c->id, 0)])
            ->values()->all();
    }

    /**
     * Comptes au portail de l'élève et de ses responsables, tels qu'ils sont, pour la fiche
     * d'inscription : identifiants et état, jamais de code (ceux-ci s'impriment en coupons).
     *
     * @return list<array{cle: string, qui: string, nom: string, precision: string, type: string, identifiant: string, etat: string}>
     */
    public function lignes(Inscription $inscription): array
    {
        $inscription->loadMissing('eleve.responsabilites.tuteur');
        $eleve = $inscription->eleve;
        $lignes = [];

        $compte = $this->eleves->compte($eleve);
        if ($compte !== null && $compte->actif) {
            $lignes[] = ['cle' => 'eleve', 'qui' => 'Élève : '.$eleve->prenoms.' '.$eleve->nom, 'nom' => $eleve->nom.' '.$eleve->prenoms, 'precision' => '',
                'type' => 'matricule', 'identifiant' => (string) $eleve->matricule,
                'etat' => $compte->doit_changer_mdp ? 'Code provisoire remis à l’élève, à changer à la première connexion' : 'Mot de passe déjà choisi par l’élève'];
        }
        foreach ($eleve->responsabilites as $responsabilite) {
            $compte = $this->parents->compte($responsabilite->tuteur);
            if (! $responsabilite->acces_portail || $compte === null || ! $compte->actif) {
                continue;
            }
            $tuteur = $responsabilite->tuteur;
            $lignes[] = [
                'cle' => 'tuteur:'.$responsabilite->tuteur_id,
                'qui' => $responsabilite->lien->libelle().' : '.$tuteur->nomComplet(),
                'nom' => $tuteur->nomComplet(),
                'precision' => $responsabilite->lien->libelle().' de '.$eleve->prenoms.' '.$eleve->nom,
                'type' => $compte->email !== null ? 'e-mail' : 'téléphone',
                'identifiant' => $compte->email ?? Telephone::formater((string) $compte->telephone),
                'etat' => match (true) {
                    ! $compte->doit_changer_mdp => 'Compte déjà utilisé : il se connecte avec son mot de passe habituel',
                    $compte->email !== null => 'Lien d’activation envoyé par e-mail : le parent y choisit son mot de passe',
                    default => 'Code provisoire remis en main propre, à changer à la première connexion',
                },
            ];
        }

        return $lignes;
    }

    /**
     * Coupons à découper des comptes qui viennent de recevoir un code (élève d'abord).
     *
     * @param  array<string, string>  $codes  résultat de ouvrir()
     * @return list<array{nom: string, precision: string, type: string, identifiant: string, code: string}>
     */
    public function coupons(Inscription $inscription, array $codes): array
    {
        if ($codes === []) {
            return [];
        }
        $coupons = [];
        foreach ($this->lignes($inscription) as $ligne) {
            if (isset($codes[$ligne['cle']])) {
                $coupons[] = ['nom' => $ligne['nom'], 'precision' => $ligne['precision'], 'type' => $ligne['type'],
                    'identifiant' => $ligne['identifiant'], 'code' => $codes[$ligne['cle']]];
            }
        }

        return $coupons;
    }
}
