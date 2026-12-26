<?php

namespace App\Domaine\Eleves\Services;

use App\Domaine\Communication\Notifications\NotificationInterne;
use App\Domaine\Communication\Services\AvisFamilles;
use App\Domaine\Communication\Services\Destinataires;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Enums\TypeDocument;
use App\Domaine\Eleves\Modeles\DemandeDocument;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\JournalAudit;
use App\Domaine\Socle\Services\Parametres;
use App\Domaine\Socle\Support\Montant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * « Demander un document » depuis le portail (lot 4 du 24/12/2026) : le parent, ou l'élève pour les
 * documents simples, demande un certificat, une attestation ou un autre document et dit à quoi il
 * servira. Le secrétariat la reçoit dans « À traiter », la prépare, puis la délivre : le document
 * numéroté entre au registre et la famille le télécharge, ou vient le retirer, selon le choix de
 * l'établissement pour ce document. Une seule demande en cours par document ; frais éventuels
 * annoncés, à régler à la caisse (pas de paiement en ligne).
 */
final class DemandesDocuments
{
    /** Réglages de l'établissement (Paramètres), par document : proposé, mode, délai, frais. */
    public const PARAMETRE = 'documents.demandes_en_ligne';

    /** Délais annoncés aux familles, en heures. */
    public const DELAIS = [24 => 'Sous 24 heures', 48 => 'Sous 48 heures', 72 => 'Sous 3 jours', 168 => 'Sous une semaine'];

    /** Frais d'un document : 100 000 F CFA au plus (garde-fou contre une faute de frappe). */
    public const MONTANT_MAXIMUM = 100000;

    /** Demandes « autre document » en cours à la fois, pour un élève. */
    public const AUTRES_EN_COURS_MAXIMUM = 3;

    public const LONGUEUR_TEXTE = 160;

    /**
     * Documents qui se demandent en ligne, dans l'ordre du portail ; true : l'élève peut le demander
     * lui-même. Le certificat de sortie (exeat) et « autre » sont réservés aux parents.
     */
    public const DOCUMENTS = [
        'certificat_scolarite' => true,
        'attestation_frequentation' => true,
        'parcours_scolaire' => true,
        'carte_scolaire' => true,
        'certificat_sortie' => false,
        DemandeDocument::AUTRE => false,
    ];

    /** Remis en main propre seulement : une carte se fabrique, « autre » n'a pas de modèle à générer. */
    public const RETRAIT_SEULEMENT = ['carte_scolaire', DemandeDocument::AUTRE];

    /** Ne se délivrent plus à un élève parti (DocumentsEleves::verifier). */
    private const ELEVE_INSCRIT_SEULEMENT = ['certificat_scolarite', 'carte_scolaire'];

    public function __construct(
        private readonly Parametres $parametres,
        private readonly EntiteCourante $entiteCourante,
        private readonly DocumentsEleves $documents,
        private readonly JournalAudit $journal,
    ) {}

    public static function libelle(string $type): string
    {
        return TypeDocument::tryFrom($type)?->libelle() ?? 'Autre document';
    }

    /**
     * Remise d'un document : sur le portail seulement s'il se génère et qu'il est gratuit. Audit A-04 du
     * 26/12/2026 : les frais se règlent à la caisse, le secrétariat remet le document sur présentation du
     * reçu ; un document payant téléchargé ne serait jamais payé (aucun frais n'entre au compte de l'élève).
     */
    public static function mode(string $type, string $choisi, int $montant): string
    {
        return $choisi === DemandeDocument::TELECHARGEMENT && $montant === 0 && ! in_array($type, self::RETRAIT_SEULEMENT, true)
            ? DemandeDocument::TELECHARGEMENT
            : DemandeDocument::RETRAIT;
    }

    /**
     * Réglages de l'établissement, complétés par les réglages livrés.
     *
     * @return array<string, array{propose: bool, mode: string, delai: int, montant: int, pour_eleve: bool, libelle: string, retrait_seulement: bool}>
     */
    public function reglages(?int $entiteId = null): array
    {
        $entiteId ??= $this->entiteCourante->principale();
        $enregistres = (array) $this->parametres->valeur(self::PARAMETRE, $entiteId);
        $livres = (array) (config('talensys.parametres')[self::PARAMETRE] ?? []);
        $reglages = [];
        foreach (self::DOCUMENTS as $type => $pourEleve) {
            $ligne = (array) ($enregistres[$type] ?? []) + (array) ($livres[$type] ?? []);
            $retrait = in_array($type, self::RETRAIT_SEULEMENT, true);
            $delai = (int) ($ligne['delai'] ?? 0);
            $montant = max(0, (int) ($ligne['montant'] ?? 0));
            $reglages[$type] = [
                'propose' => (bool) ($ligne['propose'] ?? false),
                'mode' => self::mode($type, (string) ($ligne['mode'] ?? ''), $montant),
                'delai' => isset(self::DELAIS[$delai]) ? $delai : 48,
                'montant' => $montant,
                'pour_eleve' => $pourEleve,
                'libelle' => self::libelle($type),
                'retrait_seulement' => $retrait,
            ];
        }

        return $reglages;
    }

    /**
     * Le secrétariat ou la direction choisit les documents proposés, leur délai, leurs frais et leur remise.
     *
     * @param  array<string, array<string, mixed>>  $saisie  par document : propose, mode, delai, montant
     */
    public function regler(array $saisie, User $auteur): void
    {
        if (! $auteur->can('documents.regler')) {
            throw new RegleMetierException('Seuls le secrétariat et la direction règlent les documents demandés en ligne.');
        }
        $nouveaux = [];
        foreach (self::DOCUMENTS as $type => $pourEleve) {
            $ligne = (array) ($saisie[$type] ?? []);
            $libelle = self::libelle($type);
            $delai = (int) ($ligne['delai'] ?? 0);
            if (! isset(self::DELAIS[$delai])) {
                throw new RegleMetierException("Choisissez le délai annoncé pour « $libelle ».");
            }
            $montant = Montant::lire(($ligne['montant'] ?? '') === '' ? 0 : $ligne['montant']);
            if ($montant === null || $montant > self::MONTANT_MAXIMUM) {
                throw new RegleMetierException("Les frais de « $libelle » s’écrivent en chiffres, de 0 à ".Montant::formater(self::MONTANT_MAXIMUM).' (0 : gratuit).');
            }
            $mode = self::mode($type, (string) ($ligne['mode'] ?? ''), $montant);
            $nouveaux[$type] = ['propose' => (bool) ($ligne['propose'] ?? false), 'mode' => $mode, 'delai' => $delai, 'montant' => $montant];
        }
        $entite = $this->entiteCourante->pourSaisie();
        $avant = array_map(fn (array $r) => array_intersect_key($r, array_flip(['propose', 'mode', 'delai', 'montant'])), $this->reglages($entite));
        DB::transaction(function () use ($nouveaux, $entite, $avant) {
            $this->parametres->definir(self::PARAMETRE, $nouveaux, $entite);
            $this->journal->noter(Entite::query()->findOrFail($entite), 'documents_reglages', 'Documents demandés en ligne', ['avant' => $avant, 'apres' => $nouveaux]);
        });
    }

    /**
     * Ce que ce compte peut demander pour cette inscription, avec la demande déjà en cours.
     *
     * @return list<array{type: string, libelle: string, mode: string, delai: int, montant: int, en_cours: ?DemandeDocument}>
     */
    public function proposes(Inscription $inscription, User $compte): array
    {
        $pourEleve = $compte->eleve_id !== null;
        $enCours = DemandeDocument::query()->where('inscription_id', $inscription->id)->whereIn('statut', DemandeDocument::EN_COURS)
            ->where('type', '!=', DemandeDocument::AUTRE)->get()->keyBy('type');
        $proposes = [];
        foreach ($this->reglages($inscription->entite_id) as $type => $reglage) {
            if (! $reglage['propose'] || ($pourEleve && ! $reglage['pour_eleve'])
                || ($inscription->etat === EtatInscription::Partie && in_array($type, self::ELEVE_INSCRIT_SEULEMENT, true))) {
                continue;
            }
            $proposes[] = ['type' => $type, 'libelle' => $type === DemandeDocument::AUTRE ? 'Autre document (précisez)' : $reglage['libelle'],
                'mode' => $reglage['mode'], 'delai' => $reglage['delai'], 'montant' => $reglage['montant'], 'en_cours' => $enCours->get($type)];
        }

        return $proposes;
    }

    /** Rubrique « Documents » du portail : un document à demander, ou une demande déjà faite. */
    public function rubriqueVisible(Inscription $inscription, User $compte): bool
    {
        return $this->proposes($inscription, $compte) !== [] || DemandeDocument::query()->where('inscription_id', $inscription->id)->exists();
    }

    /**
     * Les demandes de cette inscription, les plus récentes d'abord.
     *
     * @return Collection<int, DemandeDocument>
     */
    public function deLInscription(Inscription $inscription, int $limite = 30): Collection
    {
        return DemandeDocument::query()->with('document')->where('inscription_id', $inscription->id)
            ->orderByDesc('demandee_le')->orderByDesc('id')->limit($limite)->get()->toBase();
    }

    /** Un parent (ou l'élève, pour les documents simples) demande un document. */
    public function demander(User $demandeur, Inscription $inscription, string $type, ?string $precision, ?string $usage): DemandeDocument
    {
        if (! $demandeur->exists) {
            throw new RegleMetierException('L’aperçu du portail ne permet pas de demander un document.');
        }
        $reglage = $this->reglages($inscription->entite_id)[$type] ?? null;
        if ($reglage === null || ! $reglage['propose']) {
            throw new RegleMetierException('Ce document ne se demande pas en ligne dans cet établissement : adressez-vous au secrétariat.');
        }
        if ($demandeur->eleve_id !== null && ! $reglage['pour_eleve']) {
            throw new RegleMetierException($type === 'certificat_sortie'
                ? 'Le certificat de sortie se demande par un parent, depuis son propre portail.'
                : 'Ce document se demande par un parent, depuis son propre portail.');
        }
        $inscription->loadMissing('eleve');
        if ($inscription->etat === EtatInscription::Partie && in_array($type, self::ELEVE_INSCRIT_SEULEMENT, true)) {
            throw new RegleMetierException($inscription->eleve->prenoms.' a quitté l’établissement : demandez plutôt une attestation de fréquentation ou un certificat de sortie.');
        }
        // Inscription non confirmée (frais d'inscription à payer) : refusé dès la demande (25/12/2026).
        if (($typeDocument = TypeDocument::tryFrom($type)) !== null) {
            $this->documents->exigerInscriptionConfirmee($inscription, $typeDocument);
        }
        $precision = $type === DemandeDocument::AUTRE ? trim((string) $precision) : '';
        if ($type === DemandeDocument::AUTRE && (mb_strlen($precision) < 3 || mb_strlen($precision) > self::LONGUEUR_TEXTE)) {
            throw new RegleMetierException('Dites quel document vous voulez, par exemple « relevé de notes du 1er trimestre » ('.self::LONGUEUR_TEXTE.' caractères au plus).');
        }
        $usage = trim((string) $usage);
        if (mb_strlen($usage) > self::LONGUEUR_TEXTE) {
            throw new RegleMetierException('Dites en '.self::LONGUEUR_TEXTE.' caractères au plus à quoi servira le document.');
        }
        $enCours = DemandeDocument::query()->where('inscription_id', $inscription->id)->where('type', $type)->whereIn('statut', DemandeDocument::EN_COURS)->count();
        if ($type === DemandeDocument::AUTRE && $enCours >= self::AUTRES_EN_COURS_MAXIMUM) {
            throw new RegleMetierException(self::AUTRES_EN_COURS_MAXIMUM.' demandes d’autres documents sont déjà en cours : attendez la réponse du secrétariat.');
        }
        if ($type !== DemandeDocument::AUTRE && $enCours > 0) {
            throw new RegleMetierException('Une demande de ce document est déjà en cours : vous la suivez ci-dessous.');
        }
        $maintenant = CarbonImmutable::now();
        try {
            $demande = DemandeDocument::query()->create([
                'entite_id' => $inscription->entite_id, 'inscription_id' => $inscription->id, 'type' => $type,
                'precision' => $precision !== '' ? $precision : null, 'usage' => $usage !== '' ? $usage : null,
                'statut' => DemandeDocument::RECUE, 'mode' => $reglage['mode'], 'montant' => $reglage['montant'],
                'prevue_le' => $maintenant->addHours($reglage['delai']), 'demandee_par' => $demandeur->id, 'demandee_le' => $maintenant,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Double envoi du formulaire : la première demande suffit (index « en cours » unique).
            throw new RegleMetierException('Une demande de ce document est déjà en cours : vous la suivez ci-dessous.');
        }
        $this->prevenirSecretariat($demande, $demandeur, $inscription);

        return $demande;
    }

    /** La famille retire sa demande tant que le secrétariat ne l'a pas commencée ; l'élève, seulement la sienne. */
    public function retirer(User $compte, DemandeDocument $demande): void
    {
        if (! $compte->exists) {
            throw new RegleMetierException('L’aperçu du portail ne permet pas de retirer une demande.');
        }
        if ($compte->eleve_id !== null && $demande->demandee_par !== $compte->id) {
            throw new RegleMetierException('Seul le parent qui l’a faite peut retirer cette demande.');
        }
        if ($demande->statut !== DemandeDocument::RECUE) {
            throw new RegleMetierException('Le secrétariat a déjà commencé cette demande : adressez-vous à lui.');
        }
        $demande->update(['statut' => DemandeDocument::RETIREE, 'retiree_le' => CarbonImmutable::now()]);
    }

    /** Le secrétariat signale qu'il s'en occupe : la famille voit « En préparation ». */
    public function preparer(DemandeDocument $demande, User $auteur): void
    {
        $this->exigerSecretariat($auteur);
        if ($demande->statut !== DemandeDocument::RECUE) {
            throw new RegleMetierException('Cette demande n’est plus à commencer.');
        }
        $demande->update(['statut' => DemandeDocument::EN_PREPARATION, 'preparee_le' => CarbonImmutable::now(), 'traitee_par' => $auteur->id]);
    }

    /**
     * Le document est prêt : un document du registre est délivré (numéroté, signé, vérifiable par son QR) ;
     * pour « autre », le secrétariat l'a préparé lui-même et la famille vient le retirer.
     */
    public function delivrer(DemandeDocument $demande, User $auteur): void
    {
        $this->exigerSecretariat($auteur);
        if (! in_array($demande->statut, [DemandeDocument::RECUE, DemandeDocument::EN_PREPARATION], true)) {
            throw new RegleMetierException('Cette demande est déjà traitée.');
        }
        $demande->loadMissing('inscription');
        $type = $demande->typeDocument();
        DB::transaction(function () use ($demande, $auteur, $type) {
            $document = $type !== null ? $this->documents->delivrer($demande->inscription, $type, $auteur) : null;
            $demande->update(['statut' => DemandeDocument::PRETE, 'prete_le' => CarbonImmutable::now(), 'traitee_par' => $auteur->id,
                'document_delivre_id' => $document?->id]);
        });
        $consigne = $demande->seTelecharge()
            ? 'Il se télécharge sur le portail des familles, rubrique « Documents ».'
            : 'Il est à retirer au secrétariat.';
        if ($demande->montant > 0) {
            $consigne .= ' Frais : '.Montant::formater($demande->montant).', à régler d’abord à la caisse ; présentez le reçu au secrétariat.';
        }
        app(AvisFamilles::class)->prevenir($demande->inscription, 'document_pret', ['document' => $demande->libelle(), 'consigne' => $consigne], $demande);
    }

    /** Remis en main propre au secrétariat. */
    public function remettre(DemandeDocument $demande, User $auteur): void
    {
        $this->exigerSecretariat($auteur);
        if ($demande->statut !== DemandeDocument::PRETE) {
            throw new RegleMetierException('Seul un document prêt se remet à la famille.');
        }
        $demande->update(['statut' => DemandeDocument::REMISE, 'remise_le' => CarbonImmutable::now(), 'traitee_par' => $auteur->id]);
    }

    public function refuser(DemandeDocument $demande, string $motif, User $auteur): void
    {
        $this->exigerSecretariat($auteur);
        if (! in_array($demande->statut, [DemandeDocument::RECUE, DemandeDocument::EN_PREPARATION], true)) {
            throw new RegleMetierException('Cette demande est déjà traitée.');
        }
        $motif = trim($motif);
        if (mb_strlen($motif) < 3 || mb_strlen($motif) > 255) {
            throw new RegleMetierException('Dites à la famille pourquoi la demande est refusée, par exemple « le départ n’est pas encore enregistré, passez au secrétariat » (255 caractères au plus).');
        }
        $demande->update(['statut' => DemandeDocument::REFUSEE, 'refusee_le' => CarbonImmutable::now(), 'motif_refus' => $motif, 'traitee_par' => $auteur->id]);
        $demande->loadMissing('inscription');
        app(AvisFamilles::class)->prevenir($demande->inscription, 'document_refuse', ['document' => $demande->libelle(), 'motif' => $motif], $demande);
    }

    /**
     * Le PDF d'une demande prête à télécharger ; le premier téléchargement par la famille la marque remise.
     * Le certificat de sortie ne se télécharge que depuis le compte d'un parent.
     */
    public function telecharger(DemandeDocument $demande, User $compte): string
    {
        $demande->loadMissing('document');
        if (! in_array($demande->statut, [DemandeDocument::PRETE, DemandeDocument::REMISE], true)
            || ! $demande->seTelecharge() || $demande->document === null) {
            throw new RegleMetierException($demande->montant > 0
                ? 'Ce document est payant : réglez les frais à la caisse, puis retirez-le au secrétariat avec le reçu.'
                : 'Ce document ne se télécharge pas : il est à retirer au secrétariat.');
        }
        if ($compte->eleve_id !== null && ! (self::DOCUMENTS[$demande->type] ?? false)) {
            throw new RegleMetierException('Ce document se télécharge depuis le compte d’un parent.');
        }
        if ($demande->document->estAnnule()) {
            throw new RegleMetierException('Le secrétariat a annulé ce document : il n’est plus valable. Demandez-en un nouveau.');
        }
        $contenu = $this->documents->contenu($demande->document);
        if ($demande->statut === DemandeDocument::PRETE && $compte->exists) {
            $demande->update(['statut' => DemandeDocument::REMISE, 'remise_le' => CarbonImmutable::now()]);
        }

        return $contenu;
    }

    /**
     * Demandes du secrétariat (établissement ouvert) : « a_traiter » (reçues et en préparation, les plus
     * anciennes d'abord), « pretes » (à remettre), « terminees » (remises, refusées, retirées).
     *
     * @return Builder<DemandeDocument>
     */
    public function liste(string $filtre)
    {
        $requete = DemandeDocument::query()->with(['inscription.eleve', 'inscription.classe', 'demandeur', 'agent', 'document']);

        return match ($filtre) {
            'pretes' => $requete->where('statut', DemandeDocument::PRETE)->orderBy('prete_le')->orderBy('id'),
            'terminees' => $requete->whereIn('statut', [DemandeDocument::REMISE, DemandeDocument::REFUSEE, DemandeDocument::RETIREE])->orderByDesc('updated_at')->orderByDesc('id'),
            default => $requete->whereIn('statut', [DemandeDocument::RECUE, DemandeDocument::EN_PREPARATION])->orderBy('demandee_le')->orderBy('id'),
        };
    }

    /** @return array{a_traiter: int, pretes: int, en_retard: int} */
    public function compteurs(): array
    {
        $parStatut = DemandeDocument::query()->whereIn('statut', DemandeDocument::EN_COURS)
            ->selectRaw('statut, count(*) as nombre')->groupBy('statut')->pluck('nombre', 'statut');

        return [
            'a_traiter' => (int) ($parStatut[DemandeDocument::RECUE] ?? 0) + (int) ($parStatut[DemandeDocument::EN_PREPARATION] ?? 0),
            'pretes' => (int) ($parStatut[DemandeDocument::PRETE] ?? 0),
            'en_retard' => DemandeDocument::query()->whereIn('statut', [DemandeDocument::RECUE, DemandeDocument::EN_PREPARATION])->where('prevue_le', '<', CarbonImmutable::now())->count(),
        ];
    }

    /** Cloche du secrétariat (comptes qui délivrent les documents dans l'établissement de l'élève). */
    private function prevenirSecretariat(DemandeDocument $demande, User $demandeur, Inscription $inscription): void
    {
        $inscription->loadMissing(['eleve', 'classe']);
        $notification = new NotificationInterne(
            'Document demandé en ligne',
            $demandeur->nomComplet().' demande « '.$demande->libelle().' » pour '.$inscription->eleve->nomComplet().' ('.$inscription->classe->nom.').',
            'documents',
            'attention',
            ['onglet' => 'demandes'],
        );
        app(Destinataires::class)->avecPermission('documents.delivrer', $demande->entite_id, $demandeur)
            ->each(fn (User $compte) => $compte->notify($notification));
    }

    private function exigerSecretariat(User $auteur): void
    {
        if (! $auteur->can('documents.delivrer')) {
            throw new RegleMetierException('Seul le secrétariat traite les documents demandés par les familles.');
        }
    }
}
