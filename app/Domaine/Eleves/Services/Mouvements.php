<?php

namespace App\Domaine\Eleves\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Enums\TypeDepart;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\MouvementClasse;
use App\Domaine\Finances\Services\Obligations;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Contrats\TraitementDemande;
use App\Domaine\Socle\Enums\TypeDemande;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\DemandeValidation;
use App\Domaine\Socle\Services\DemandesValidation;
use App\Domaine\Socle\Services\JournalAudit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Vie de l'inscription en cours d'année : changement de classe (ELV-07,
 * RG-ELV-06), changement de série validé par le directeur (ELV-13), départ et réintégration (ELV-08, RG-ELV-05). Rien n'est supprimé.
 */
final class Mouvements implements TraitementDemande
{
    public function __construct(
        private readonly Inscriptions $inscriptions,
        private readonly JournalAudit $journal,
        private readonly Obligations $obligations,
        private readonly DemandesValidation $demandes,
    ) {}

    /**
     * P-SEC-5 : au sein du même niveau et de la même série ; l'historique garde
     * l'ancienne classe et les notes suivent l'élève.
     *
     * @return list<string> avertissements (capacité dépassée)
     */
    public function changerDeClasse(Inscription $inscription, Classe $destination, CarbonImmutable $date, ?string $motif, User $auteur): array
    {
        $origine = $inscription->classe;
        $inscription->anneeScolaire->exigerModifiable();
        $this->exigerActive($inscription);

        if ($destination->id === $origine->id) {
            throw new RegleMetierException("{$inscription->eleve->prenoms} est déjà en {$origine->nom}.");
        }
        if ($destination->annee_scolaire_id !== $inscription->annee_scolaire_id || $destination->archivee) {
            throw new RegleMetierException("La classe {$destination->nom} n'est pas une classe ouverte de cette année.");
        }
        if ($destination->niveau_id !== $origine->niveau_id || $destination->serie_id !== $origine->serie_id) {
            throw new RegleMetierException('Un changement de classe se fait dans le même niveau et la même série. Pour changer de série, utilisez « Changer de série » ; pour changer de niveau, corrigez l’inscription.');
        }
        $this->verifierDate($inscription, $date);

        DB::transaction(function () use ($inscription, $origine, $destination, $date, $motif, $auteur) {
            MouvementClasse::query()->create([
                'inscription_id' => $inscription->id,
                'classe_origine_id' => $origine->id,
                'classe_destination_id' => $destination->id,
                'date_effet' => $date->toDateString(),
                'motif' => ($motif = trim((string) $motif)) === '' ? null : mb_substr($motif, 0, 255),
                'cree_par' => $auteur->id,
            ]);
            $inscription->update(['classe_id' => $destination->id]);
        });

        return $this->inscriptions->avertissements($destination->refresh());
    }

    /**
     * ELV-13 : changement de série dans le même niveau (1ère A2 → 1ère D), demandé avec un motif
     * et une date d'effet, appliqué seulement après la validation du directeur (« À valider »).
     */
    public function demanderChangementSerie(Inscription $inscription, Classe $destination, CarbonImmutable $date, string $motif, User $auteur): MouvementClasse
    {
        if (! $auteur->can('inscriptions.changer_serie')) {
            throw new RegleMetierException('Votre rôle ne permet pas de demander un changement de série.');
        }
        $origine = $inscription->classe;
        $inscription->anneeScolaire->exigerModifiable();
        $this->exigerActive($inscription);
        if ($destination->annee_scolaire_id !== $inscription->annee_scolaire_id || $destination->archivee) {
            throw new RegleMetierException("La classe {$destination->nom} n'est pas une classe ouverte de cette année.");
        }
        if ($destination->niveau_id !== $origine->niveau_id) {
            throw new RegleMetierException('Un changement de série se fait dans le même niveau. Pour changer de niveau, corrigez l’inscription.');
        }
        if ($destination->serie_id === $origine->serie_id) {
            throw new RegleMetierException("{$destination->nom} est de la même série : faites un simple changement de classe.");
        }
        if (mb_strlen(trim($motif)) < 3) {
            throw new RegleMetierException('Indiquez le motif du changement de série.');
        }
        $this->verifierDate($inscription, $date);
        if ($this->serieEnAttente($inscription) !== null) {
            throw new RegleMetierException('Un changement de série attend déjà la décision du directeur pour cet élève.');
        }

        return DB::transaction(function () use ($inscription, $origine, $destination, $date, $motif, $auteur) {
            $mouvement = MouvementClasse::query()->create([
                'inscription_id' => $inscription->id,
                'classe_origine_id' => $origine->id,
                'classe_destination_id' => $destination->id,
                'date_effet' => $date->toDateString(),
                'motif' => mb_substr(trim($motif), 0, 255),
                'type' => MouvementClasse::TYPE_SERIE,
                'statut' => MouvementClasse::DEMANDE,
                'cree_par' => $auteur->id,
            ]);
            $demande = $this->demandes->creer(TypeDemande::ChangementSerie, $mouvement,
                'Changement de série — '.$inscription->eleve->nomComplet().' : '.$origine->nom.' → '.$destination->nom.' le '.$date->format('d/m/Y').' ('.trim($motif).')',
                $auteur, $inscription->entite_id);
            $mouvement->update(['demande_validation_id' => $demande->id]);

            return $mouvement;
        });
    }

    /** Demande de changement de série en attente pour cette inscription. */
    public function serieEnAttente(Inscription $inscription): ?MouvementClasse
    {
        return MouvementClasse::query()->with('destination')->where('inscription_id', $inscription->id)
            ->where('type', MouvementClasse::TYPE_SERIE)->where('statut', MouvementClasse::DEMANDE)->first();
    }

    /**
     * Décision du directeur. Validé : l'élève passe dans la nouvelle classe à la date d'effet, ses
     * notes restent sur leurs évaluations (RG-ELV-09), ses frais sont recalculés si la grille de la
     * nouvelle série diffère (RG-ELV-06). Refusé : rien ne change, la demande reste dans l'historique.
     */
    public function appliquerDecision(DemandeValidation $demande, bool $validee): void
    {
        $mouvement = MouvementClasse::query()->with(['inscription.classe', 'inscription.anneeScolaire', 'destination'])->lockForUpdate()->findOrFail($demande->sujet_id);
        if ($mouvement->demande_validation_id !== $demande->id || $mouvement->statut !== MouvementClasse::DEMANDE) {
            throw new RegleMetierException('Ce changement de série ne correspond plus à la demande à traiter.');
        }
        if (! $validee) {
            $mouvement->update(['statut' => MouvementClasse::REFUSE]);

            return;
        }
        $inscription = $mouvement->inscription;
        $inscription->anneeScolaire->exigerModifiable();
        $this->exigerActive($inscription);
        if ($inscription->classe_id !== $mouvement->classe_origine_id) {
            throw new RegleMetierException('L’élève a changé de classe depuis la demande : refusez-la puis faites une nouvelle demande.');
        }

        $mouvement->update(['statut' => MouvementClasse::EFFECTUE]);
        $inscription->update(['classe_id' => $mouvement->classe_destination_id]);
        $inscription->unsetRelation('classe');
        $auteur = User::query()->findOrFail($demande->decidee_par ?? $demande->demandee_par);
        $this->obligations->recalculer($inscription, $auteur, $mouvement->date_effet->max($inscription->date_inscription));
    }

    /**
     * P-SEC-6 : à partir de sa date, l'élève sort des listes et des appels ; ses
     * notes et ses paiements restent consultables. Les échéances postérieures au
     * départ sont annulées, les échues restent dues (D11, RG-FIN-14).
     */
    public function enregistrerDepart(Inscription $inscription, TypeDepart $type, CarbonImmutable $date, string $motif, ?string $etablissementAccueil): void
    {
        $inscription->anneeScolaire->exigerModifiable();
        $this->exigerActive($inscription);
        $this->verifierDate($inscription, $date);

        if (! in_array($type, TypeDepart::saisissables(), true)) {
            throw new RegleMetierException('Une exclusion définitive se prononce en conseil de discipline.');
        }
        if (mb_strlen(trim($motif)) < 3) {
            throw new RegleMetierException('Indiquez le motif du départ.');
        }
        $accueil = trim((string) $etablissementAccueil);
        if ($type === TypeDepart::Transfert && $accueil === '') {
            throw new RegleMetierException("Indiquez l'établissement qui accueille l'élève : il figure sur le certificat de sortie.");
        }

        DB::transaction(function () use ($inscription, $type, $date, $motif, $accueil) {
            $inscription->update([
                'etat' => EtatInscription::Partie,
                'date_depart' => $date->toDateString(),
                'type_depart' => $type,
                'motif_depart' => mb_substr(trim($motif), 0, 255),
                'etablissement_accueil' => $accueil === '' ? null : mb_substr($accueil, 0, 150),
            ]);
            $this->obligations->arreterAuDepart($inscription, $date);
        });
    }

    /**
     * RG-VIE-05 : exclusion définitive prononcée en conseil de discipline et validée par le
     * directeur. Appelée seulement par le service des sanctions : même effet qu'un départ.
     */
    public function exclureDefinitivement(Inscription $inscription, CarbonImmutable $date, string $motif): void
    {
        $inscription->anneeScolaire->exigerModifiable();
        $this->exigerActive($inscription);

        DB::transaction(function () use ($inscription, $date, $motif) {
            $inscription->update([
                'etat' => EtatInscription::Partie,
                'date_depart' => $date->toDateString(),
                'type_depart' => TypeDepart::Exclusion,
                'motif_depart' => mb_substr(trim($motif), 0, 255),
                'etablissement_accueil' => null,
            ]);
            $this->obligations->arreterAuDepart($inscription, $date);
        });
    }

    /** ELV-08 : l'élève revient dans l'année, sur la même fiche et la même inscription. */
    public function reintegrer(Inscription $inscription, string $motif): void
    {
        $inscription->anneeScolaire->exigerModifiable();
        if ($inscription->etat !== EtatInscription::Partie) {
            throw new RegleMetierException("{$inscription->eleve->prenoms} n'a pas de départ enregistré.");
        }
        if (mb_strlen(trim($motif)) < 3) {
            throw new RegleMetierException('Indiquez le motif de la réintégration.');
        }

        $depart = ['date' => $inscription->date_depart?->toDateString(), 'type' => $inscription->type_depart?->value, 'motif' => $inscription->motif_depart];
        $dateDepart = $inscription->date_depart;
        DB::transaction(function () use ($inscription, $motif, $depart, $dateDepart) {
            if ($dateDepart !== null) {
                $this->obligations->reprendreApresReintegration($inscription, $dateDepart);
            }
            $inscription->update(['etat' => EtatInscription::Active, 'date_depart' => null, 'type_depart' => null, 'motif_depart' => null, 'etablissement_accueil' => null]);
            $this->journal->noter($inscription, 'reintegration', trim($motif), ['depart_annule' => $depart]);
        });
    }

    private function exigerActive(Inscription $inscription): void
    {
        if ($inscription->etat !== EtatInscription::Active) {
            throw new RegleMetierException("{$inscription->eleve->prenoms} a quitté l'établissement : réintégrez-le d'abord.");
        }
    }

    private function verifierDate(Inscription $inscription, CarbonImmutable $date): void
    {
        $annee = $inscription->anneeScolaire;
        if ($date->lessThan($inscription->date_inscription) || $date->greaterThan($annee->date_fin) || $date->greaterThan(CarbonImmutable::today())) {
            throw new RegleMetierException("La date doit se situer entre l'inscription ({$inscription->date_inscription->format('d/m/Y')}) et aujourd'hui.");
        }
    }
}
