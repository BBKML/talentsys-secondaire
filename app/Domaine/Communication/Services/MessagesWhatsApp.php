<?php

namespace App\Domaine\Communication\Services;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Eleves\Modeles\Tuteur;
use App\Domaine\Finances\Enums\StatutEncaissement;
use App\Domaine\Finances\Modeles\Encaissement;
use App\Domaine\Finances\Services\ComptesEleves;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Support\Montant;
use App\Domaine\VieScolaire\Modeles\ConseilDiscipline;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * S2-08 : messages WhatsApp préparés depuis l'application (fiche de l'élève, impayés, absences du
 * jour, reçu, convocation). Le texte vient d'un modèle modifiable (Paramètres › Communication) ;
 * l'utilisateur ouvre le lien wa.me et envoie lui-même. Chaque clic est noté dans l'historique
 * de communication, honnêtement : « préparé », l'envoi réel n'est pas vérifiable. Aucun envoi
 * automatique. Chaque cas exige le droit de l'écran d'où il part (aucun droit nouveau).
 */
final class MessagesWhatsApp
{
    public const CANAL = 'whatsapp';

    /** Lien ouvert par l'utilisateur : rien ne permet de savoir si le message est parti. */
    public const PREPARE = 'prepare';

    /** Cas => [modèle, droit exigé]. */
    public const CAS = [
        'contact' => ['whatsapp_contact', 'eleves.voir'],
        'relance' => ['whatsapp_relance', 'impayes.relancer'],
        'absence' => ['whatsapp_absence', 'absences.gerer'],
        'paiement' => ['whatsapp_paiement', 'encaissements.creer'],
        'convocation' => ['whatsapp_convocation', 'sanctions.prononcer'],
    ];

    public function __construct(
        private readonly LienWhatsApp $liens,
        private readonly ModelesMessages $modeles,
        private readonly ComptesEleves $comptes,
    ) {}

    /**
     * Lien à afficher sur le bouton, sans rien noter ; un numéro invalide donne une erreur lisible.
     *
     * @return array{lien: ?string, erreur: ?string}
     */
    public function bouton(string $cas, int $id, ?string $date = null): array
    {
        try {
            $message = $this->construire($cas, $id, $date);

            return ['lien' => $this->liens->lien($message['telephone'], $message['texte']), 'erreur' => null];
        } catch (RegleMetierException $erreur) {
            return ['lien' => null, 'erreur' => $erreur->getMessage()];
        }
    }

    /** Clic sur « Envoyer par WhatsApp » : noté dans l'historique de communication. */
    public function noter(string $cas, int $id, User $auteur, ?string $date = null): MessageSortant
    {
        $droit = self::CAS[$cas][1] ?? throw new RegleMetierException('Message WhatsApp inconnu.');
        if (! $auteur->can($droit)) {
            throw new RegleMetierException('Vous n’avez pas le droit de préparer ce message.');
        }
        $message = $this->construire($cas, $id, $date);
        $numero = $this->liens->numero($message['telephone']);

        return MessageSortant::query()->create([
            'entite_id' => $message['entite_id'], 'canal' => self::CANAL, 'destinataire' => '+'.LienWhatsApp::INDICATIF.$numero,
            'sujet' => 'Message WhatsApp préparé par '.$auteur->nomComplet().' le '.now()->format('d/m/Y à H:i').' (envoi non vérifiable)',
            'contenu' => $message['texte'], 'statut' => self::PREPARE, 'tentatives' => 0,
            'origine_type' => $message['origine']->getMorphClass(), 'origine_id' => $message['origine']->getKey(),
            'prepare_par' => $auteur->id,
        ]);
    }

    /**
     * @return array{telephone: ?string, texte: string, entite_id: int, origine: Model}
     */
    public function construire(string $cas, int $id, ?string $date = null): array
    {
        [$modele] = self::CAS[$cas] ?? throw new RegleMetierException('Message WhatsApp inconnu.');
        $jour = $date === null ? CarbonImmutable::today() : CarbonImmutable::parse($date);

        [$inscription, $origine, $variables, $financier] = match ($cas) {
            'contact' => $this->contact($id),
            'relance' => $this->relance($id, $jour),
            'absence' => $this->absence($id, $jour),
            'paiement' => $this->paiement($id),
            'convocation' => $this->convocation($id),
        };
        $inscription->loadMissing(['eleve', 'classe']);
        $variables += [
            'eleve' => $inscription->eleve->prenoms.' '.$inscription->eleve->nom,
            'classe' => (string) $inscription->classe?->nom,
            'etablissement' => (string) Entite::query()->whereKey($inscription->entite_id)->value('nom'),
        ];

        return [
            'telephone' => $this->destinataire($inscription->eleve, $financier)?->telephone,
            'texte' => $this->modeles->rendre($modele, $variables, $inscription->entite_id),
            'entite_id' => $inscription->entite_id,
            'origine' => $origine,
        ];
    }

    /** Numéro affiché à côté du bouton (07 07 12 34 56). */
    public function numeroAffiche(string $cas, int $id, ?string $date = null): ?string
    {
        try {
            $telephone = $this->construire($cas, $id, $date)['telephone'];
        } catch (RegleMetierException) {
            return null;
        }

        return $telephone === null ? null : Telephone::formater($telephone);
    }

    /** @return array{0: Inscription, 1: Model, 2: array<string, string>, 3: bool} */
    private function contact(int $eleveId): array
    {
        $eleve = Eleve::query()->findOrFail($eleveId);
        $inscription = Inscription::query()->where('eleve_id', $eleve->id)->actives()->latest('id')->first()
            ?? Inscription::query()->where('eleve_id', $eleve->id)->latest('id')->first()
            ?? throw new RegleMetierException('Cet élève n’a pas d’inscription dans l’établissement.');

        return [$inscription, $eleve, [], false];
    }

    /** @return array{0: Inscription, 1: Model, 2: array<string, string>, 3: bool} */
    private function relance(int $inscriptionId, CarbonImmutable $jour): array
    {
        $inscription = Inscription::query()->findOrFail($inscriptionId);
        // Même total que la liste des impayés : échu de l'année et arriérés des années précédentes.
        $situation = $this->comptes->situation($inscription, $jour);
        $echu = (int) $situation['echu'] + (int) $situation['arrieres'];
        if ($echu <= 0) {
            throw new RegleMetierException('Aucun solde échu pour cet élève : pas de relance à envoyer.');
        }

        return [$inscription, $inscription, ['montant' => Montant::formater($echu), 'date' => $jour->format('d/m/Y')], true];
    }

    /** @return array{0: Inscription, 1: Model, 2: array<string, string>, 3: bool} */
    private function absence(int $inscriptionId, CarbonImmutable $jour): array
    {
        $inscription = Inscription::query()->findOrFail($inscriptionId);

        return [$inscription, $inscription, ['date' => $jour->format('d/m/Y')], false];
    }

    /** @return array{0: Inscription, 1: Model, 2: array<string, string>, 3: bool} */
    private function paiement(int $encaissementId): array
    {
        $recu = Encaissement::query()->with('inscription')->findOrFail($encaissementId);
        if ($recu->statut !== StatutEncaissement::Valide) {
            throw new RegleMetierException('Ce reçu est annulé : pas de confirmation de paiement.');
        }

        return [$recu->inscription, $recu, ['montant' => Montant::formater($recu->montant), 'recu' => $recu->numero_recu, 'date' => $recu->encaisse_le->format('d/m/Y')], true];
    }

    /** @return array{0: Inscription, 1: Model, 2: array<string, string>, 3: bool} */
    private function convocation(int $conseilId): array
    {
        $conseil = ConseilDiscipline::query()->with('inscription')->findOrFail($conseilId);

        return [$conseil->inscription, $conseil, ['date' => $conseil->date_seance->format('d/m/Y'), 'heure' => $conseil->date_seance->format('H:i')], false];
    }

    /** Contact prioritaire ; pour l'argent, le responsable financier d'abord. */
    private function destinataire(Eleve $eleve, bool $financier): ?Tuteur
    {
        $responsabilites = $eleve->responsabilites()->with('tuteur')->get();
        $choisie = ($financier ? $responsabilites->first(fn (Responsabilite $r) => $r->responsable_financier) : null)
            ?? $responsabilites->first(fn (Responsabilite $r) => $r->contact_prioritaire)
            ?? $responsabilites->first();

        return $choisie?->tuteur;
    }
}
