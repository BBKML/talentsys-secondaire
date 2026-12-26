<?php

namespace App\Domaine\Eleves\Services;

use App\Domaine\Communication\Services\AvisFamilles;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Enums\TypeDocument;
use App\Domaine\Eleves\Modeles\DocumentDelivre;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\EmploisDuTemps\Services\EmploisDuTemps;
use App\Domaine\Finances\Services\ComptesEleves;
use App\Domaine\Portail\Services\AccesEleves;
use App\Domaine\Portail\Services\AccesInscription;
use App\Domaine\Socle\Documents\Pdf;
use App\Domaine\Socle\Enums\DocumentSigne;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EnteteDocuments;
use App\Domaine\Socle\Services\JournalAudit;
use App\Domaine\Socle\Services\Sequences;
use App\Domaine\Socle\Services\Signatures;
use App\Domaine\Socle\Support\Montant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

/**
 * Documents délivrés aux élèves (ELV-10) : numérotés, conservés en PDF avec
 * leur empreinte, vérifiables par QR (ELV-11), inscrits au registre.
 */
final class DocumentsEleves
{
    public function __construct(
        private readonly Pdf $pdf,
        private readonly Sequences $sequences,
        private readonly Inscriptions $inscriptions,
        private readonly EmploisDuTemps $emploisDuTemps,
        private readonly JournalAudit $journal,
        private readonly Parcours $parcours,
        private readonly Signatures $signatures,
        private readonly ComptesEleves $comptes,
    ) {}

    public function delivrer(Inscription $inscription, TypeDocument $type, User $auteur): DocumentDelivre
    {
        $inscription->loadMissing(['eleve', 'classe.niveau', 'anneeScolaire', 'options']);
        $this->verifier($inscription, $type);

        return DB::transaction(function () use ($inscription, $type, $auteur) {
            $annee = $inscription->anneeScolaire;
            $numero = $type->prefixe().'-'.substr($annee->libelle, 0, 4).'-'
                .str_pad((string) $this->sequences->suivant('document_'.$type->value, $inscription->entite_id, $annee->libelle), 5, '0', STR_PAD_LEFT);
            $jeton = Str::random(32);
            $maintenant = CarbonImmutable::now();

            $contenu = $this->pdf->depuisVue('pdf.documents.'.str_replace('_', '-', $type->value), $this->donnees($inscription, $type, $numero, $jeton, $maintenant), ...$this->format($type));

            $chemin = 'documents/'.$inscription->entite_id.'/'.$annee->libelle.'/'.Str::uuid().'.pdf';
            Storage::disk('local')->put($chemin, $contenu);

            return DocumentDelivre::query()->create([
                'eleve_id' => $inscription->eleve_id,
                'inscription_id' => $inscription->id,
                'type' => $type,
                'numero' => $numero,
                'jeton_verification' => $jeton,
                'fichier_chemin' => $chemin,
                'empreinte_sha256' => hash('sha256', $contenu),
                'delivre_par' => $auteur->id,
                'delivre_le' => $maintenant,
            ]);
        });
    }

    /**
     * Fiche d'inscription remise à la famille juste après l'inscription (25/12/2026) : la fiche du
     * registre, mêmes numéro et date, plus les coupons à découper des codes provisoires du portail.
     * Cette version n'est jamais conservée : les codes ne sont gardés nulle part en clair.
     *
     * @param  array<string, string>  $codes  « eleve » ou « tuteur:ID » => code provisoire
     */
    public function ficheRemise(DocumentDelivre $fiche, array $codes): string
    {
        if ($fiche->type !== TypeDocument::FicheInscription || $fiche->estAnnule()) {
            throw new RegleMetierException('Cette fiche d’inscription n’est plus valable : délivrez-en une nouvelle.');
        }
        $inscription = Inscription::query()->with(['eleve', 'classe.niveau', 'anneeScolaire', 'options'])->findOrFail($fiche->inscription_id);

        return $this->pdf->depuisVue('pdf.documents.fiche-inscription',
            ['codes' => $codes, 'coupons' => app(AccesInscription::class)->coupons($inscription, $codes)]
                + $this->donnees($inscription, TypeDocument::FicheInscription, $fiche->numero, $fiche->jeton_verification, $fiche->delivre_le),
            ...$this->format(TypeDocument::FicheInscription));
    }

    /** Un document annulé reste au registre ; la page de vérification le dit annulé. */
    public function annuler(DocumentDelivre $document, string $motif): void
    {
        if ($document->estAnnule()) {
            throw new RegleMetierException('Ce document est déjà annulé.');
        }
        if (mb_strlen(trim($motif)) < 5) {
            throw new RegleMetierException("Indiquez le motif de l'annulation.");
        }

        $document->update(['annule_le' => CarbonImmutable::now(), 'motif_annulation' => mb_substr(trim($motif), 0, 255)]);
        $this->journal->noter($document, 'annulation', trim($motif));
        // La famille est prévenue ; le motif, interne, ne lui est pas transmis.
        $document->loadMissing('inscription');
        app(AvisFamilles::class)->prevenir($document->inscription, 'document_annule',
            ['document' => $document->type->libelle(), 'date' => $document->delivre_le->format('d/m/Y')], $document);
    }

    /** PDF conservé, contrôlé par son empreinte avant d'être remis. */
    public function contenu(DocumentDelivre $document): string
    {
        $contenu = (string) Storage::disk('local')->get($document->fichier_chemin);
        if (! hash_equals($document->empreinte_sha256, hash('sha256', $contenu))) {
            throw new RegleMetierException("Le fichier de ce document a été altéré : délivrez-en un nouveau et prévenez l'administrateur.");
        }

        return $contenu;
    }

    private function verifier(Inscription $inscription, TypeDocument $type): void
    {
        $partie = $inscription->etat === EtatInscription::Partie;

        if ($type === TypeDocument::CertificatSortie && ! $partie) {
            throw new RegleMetierException("Le certificat de sortie se délivre après l'enregistrement du départ.");
        }
        if ($type === TypeDocument::CarnetCorrespondance && $partie) {
            throw new RegleMetierException('Le carnet de correspondance se délivre uniquement à un élève actuellement inscrit.');
        }
        if (in_array($type, [TypeDocument::CertificatScolarite, TypeDocument::CarteScolaire], true) && $partie) {
            throw new RegleMetierException("{$inscription->eleve->prenoms} a quitté l'établissement : délivrez plutôt une attestation de fréquentation ou un certificat de sortie.");
        }
        $this->exigerInscriptionConfirmee($inscription, $type);
    }

    /**
     * Décision du 25/12/2026 : tant que le frais d'inscription n'est pas payé, l'inscription n'est
     * pas confirmée ; l'élève est en classe, mais sans certificat de scolarité ni carte scolaire.
     * Aussi vérifié à la demande en ligne d'un parent (DemandesDocuments).
     */
    public function exigerInscriptionConfirmee(Inscription $inscription, TypeDocument $type): void
    {
        if (! in_array($type, [TypeDocument::CertificatScolarite, TypeDocument::CarteScolaire], true)) {
            return;
        }
        $reste = $this->comptes->restesFraisInscription([$inscription->id])[$inscription->id] ?? 0;
        if ($reste > 0) {
            $inscription->loadMissing('eleve');
            $document = $type === TypeDocument::CarteScolaire ? 'La carte scolaire' : 'Le certificat de scolarité';
            throw new RegleMetierException("L’inscription de {$inscription->eleve->prenoms} n’est pas encore confirmée : il reste ".Montant::formater($reste)." de frais d’inscription à payer à la caisse. $document se délivre après ce paiement.");
        }
    }

    /** @return array{0: string, 1: string|array<int, float>, 2: bool} orientation, papier, pages numérotées */
    private function format(TypeDocument $type): array
    {
        // Carte au format bancaire (85,6 × 54 mm), en points, sans numéro de page.
        return $type === TypeDocument::CarteScolaire ? ['portrait', [0, 0, 242.65, 153.07], false] : ['portrait', 'a4', false];
    }

    /** @return array<string, mixed> */
    private function donnees(Inscription $inscription, TypeDocument $type, string $numero, string $jeton, CarbonImmutable $le): array
    {
        $entite = Entite::query()->findOrFail($inscription->entite_id);
        $adresse = route('verification', $jeton);
        $image = fn (?string $chemin, string $mime) => $chemin && Storage::disk('local')->exists($chemin)
            ? 'data:'.$mime.';base64,'.base64_encode((string) Storage::disk('local')->get($chemin))
            : null;
        $coursCarnet = collect();
        if ($type === TypeDocument::CarnetCorrespondance) {
            $reglement = trim((string) $entite->reglement_interieur);
            if ($reglement === '') {
                throw new RegleMetierException('Renseignez le règlement intérieur dans Paramètres avant de délivrer le carnet.');
            }
            if (! $inscription->eleve->photo_chemin || ! Storage::disk('local')->exists($inscription->eleve->photo_chemin)) {
                throw new RegleMetierException('Ajoutez une photo à la fiche élève avant de délivrer le carnet de correspondance.');
            }

            $emploi = $this->emploisDuTemps->publieLe($inscription->entite_id, $le);
            if ($emploi === null) {
                throw new RegleMetierException('Publiez un emploi du temps valable aujourd’hui avant de délivrer le carnet.');
            }

            $semaine = $emploi->semaineDe($le);
            $coursCarnet = $this->emploisDuTemps->grille($emploi, 'classe', $inscription->classe_id)
                ->filter(fn ($cours) => $cours->semaine === null || $cours->semaine === $semaine)
                ->sortBy(fn ($cours) => [$cours->jour, $cours->creneau->heure_debut])
                ->values();
            if ($coursCarnet->isEmpty()) {
                throw new RegleMetierException('Aucun cours n’est publié pour la classe de cet élève dans l’emploi du temps valable.');
            }
        }

        return [
            'type' => $type,
            'numero' => $numero,
            'le' => $le,
            'entite' => $entite,
            'annee' => $inscription->anneeScolaire,
            'inscription' => $inscription,
            'eleve' => $inscription->eleve,
            'entete' => app(EnteteDocuments::class)->pour($entite),
            'logo' => $image($entite->logo_chemin, 'image/png'),
            'cachet' => $image($entite->cachet_chemin, 'image/png'),
            // Paramètres › Signatures : le signataire de ce document, s'il y en a un (sinon signature à la main).
            'signature' => ($document = DocumentSigne::tryFrom($type->value)) !== null ? $this->signatures->pour($document, $entite->id) : null,
            'photo' => $image($inscription->eleve->photo_chemin, 'image/jpeg'),
            'adresseVerification' => $adresse,
            'qr' => 'data:image/svg+xml;base64,'.base64_encode((string) QrCode::format('svg')->size(240)->margin(0)->errorCorrection('M')->generate($adresse)),
            'pieces' => $type === TypeDocument::FicheInscription ? $this->inscriptions->pieces($inscription) : collect(),
            'responsables' => $type === TypeDocument::FicheInscription ? $inscription->eleve->responsabilites()->with('tuteur')->orderByDesc('contact_prioritaire')->get() : collect(),
            // Fiche d'inscription (25/12/2026) : frais de l'année à régler, et accès au portail (identifiants ;
            // les codes provisoires ne s'impriment que sur la fiche remise, voir ficheRemise()).
            'frais' => $type === TypeDocument::FicheInscription ? $this->comptes->situation($inscription, $le) : null,
            'resteFraisInscription' => $type === TypeDocument::FicheInscription ? ($this->comptes->restesFraisInscription([$inscription->id])[$inscription->id] ?? 0) : 0,
            'portail' => $type === TypeDocument::FicheInscription ? app(AccesInscription::class)->lignes($inscription) : [],
            'adressePortail' => AccesEleves::adresse(),
            'codes' => [],
            'coupons' => [],
            'coursCarnet' => $coursCarnet,
            'reglement' => $type === TypeDocument::CarnetCorrespondance ? $entite->reglement_interieur : null,
            'parcours' => $type === TypeDocument::ParcoursScolaire ? $this->parcours->lignes($inscription->eleve) : [],
        ];
    }
}
