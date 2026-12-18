<?php

namespace App\Domaine\VieScolaire\Services;

use App\Domaine\Communication\Services\MessagesFamilles;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\JournalAudit;
use App\Domaine\Socle\Services\Parametres;
use App\Domaine\VieScolaire\Enums\DemiJournee;
use App\Domaine\VieScolaire\Enums\StatutAbsence;
use App\Domaine\VieScolaire\Enums\TypeAbsence;
use App\Domaine\VieScolaire\Modeles\Absence;
use App\Domaine\VieScolaire\Modeles\Appel;
use App\Domaine\VieScolaire\Modeles\MotifAbsence;
use App\Domaine\VieScolaire\Modeles\PassageInfirmerie;
use App\Domaine\VieScolaire\Modeles\VisiteMedicale;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Registre médical de l'entité : seules les personnes autorisées voient ces données (RG-ELV-07). */
final class Infirmerie
{
    public function __construct(
        private readonly Parametres $parametres,
        private readonly JournalAudit $journal,
        private readonly MessagesFamilles $familles,
    ) {}

    public function enregistrerPassage(Inscription $inscription, string $motif, ?string $soins, string $suite, User $auteur): PassageInfirmerie
    {
        $this->exigerGestion($auteur);
        $inscription = $this->inscriptionActive($inscription);
        $motif = trim($motif);
        $soins = trim((string) $soins);
        if ($motif === '' || mb_strlen($motif) > 255) {
            throw new RegleMetierException('Indiquez le motif du passage (255 caractères au maximum).');
        }
        if (! in_array($suite, ['retour_classe', 'renvoi_maison', 'evacuation'], true)) {
            throw new RegleMetierException('Choisissez la suite donnée à l’élève.');
        }

        return DB::transaction(function () use ($inscription, $motif, $soins, $suite, $auteur) {
            $passage = PassageInfirmerie::query()->create([
                'entite_id' => $inscription->entite_id,
                'inscription_id' => $inscription->id,
                'arrive_le' => now(),
                'motif' => $motif,
                'soins' => $soins === '' ? null : $soins,
                'suite' => $suite,
                'saisi_par' => $auteur->id,
            ]);

            if ($suite === 'renvoi_maison') {
                $this->justifierResteDeLaJournee($passage, $auteur);
            }

            $this->journal->noter($passage, 'passage_infirmerie');

            return $passage;
        });
    }

    public function enregistrerVisite(Inscription $inscription, string $date, string $type, ?string $observations, User $auteur): VisiteMedicale
    {
        $this->exigerGestion($auteur);
        $inscription = $this->inscriptionActive($inscription);
        $type = trim($type);
        if ($type === '' || mb_strlen($type) > 40) {
            throw new RegleMetierException('Indiquez le type de visite (40 caractères au maximum).');
        }
        try {
            $visite = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? CarbonImmutable::createFromFormat('!Y-m-d', $date) : null;
        } catch (\InvalidArgumentException) {
            $visite = null;
        }
        if ($visite === null || $visite->toDateString() !== $date || $visite->isAfter(CarbonImmutable::today())) {
            throw new RegleMetierException('Indiquez une date de visite valide, au plus tard aujourd’hui.');
        }

        $visite = VisiteMedicale::query()->create([
            'entite_id' => $inscription->entite_id,
            'inscription_id' => $inscription->id,
            'date_visite' => $date,
            'type' => $type,
            'observations' => trim((string) $observations) === '' ? null : trim((string) $observations),
            'saisi_par' => $auteur->id,
        ]);
        $this->journal->noter($visite, 'visite_medicale');

        return $visite;
    }

    public function prevenirParent(PassageInfirmerie $passage, string $canal, User $auteur): PassageInfirmerie
    {
        $this->exigerGestion($auteur);
        $passage->loadMissing('inscription.eleve.responsabilites.tuteur');
        if ($passage->parent_prevenu_le !== null) {
            throw new RegleMetierException('Le responsable a déjà été prévenu pour ce passage.');
        }

        $responsabilites = $passage->inscription->eleve->responsabilites;
        if ($canal === 'telephone') {
            $telephone = $responsabilites->sortByDesc('contact_prioritaire')
                ->map(fn ($r) => Telephone::normaliser((string) $r->tuteur->telephone))
                ->first(fn ($n) => $n !== null && Telephone::estValide($n));
            if ($telephone === null) {
                throw new RegleMetierException('Aucun numéro de téléphone valide n’est indiqué pour cette famille.');
            }
        } elseif ($canal === 'email') {
            $destinataire = $this->familles->destinataire($responsabilites, $passage->entite_id);
            if ($destinataire === null) {
                throw new RegleMetierException('Aucun responsable autorisé ne possède d’adresse e-mail valide.');
            }
            $eleve = $passage->inscription->eleve;
            $etablissement = (string) Entite::query()->whereKey($passage->entite_id)->value('nom');
            $this->familles->envoyer($destinataire, 'infirmerie', [
                'nom' => $eleve->prenoms.' '.$eleve->nom,
                'etablissement' => $etablissement,
            ], $passage, $passage->entite_id);
        } else {
            throw new RegleMetierException('Choisissez le téléphone ou l’e-mail.');
        }

        $passage->update(['parent_prevenu_le' => now(), 'parent_prevenu_par' => $canal]);

        return $passage->refresh();
    }

    /** Une séance ultérieure est à excuser si l'élève a été renvoyé avant son début. */
    public function renvoyeAvant(Inscription $inscription, CarbonImmutable $debut): bool
    {
        return PassageInfirmerie::query()->where('inscription_id', $inscription->id)
            ->where('suite', 'renvoi_maison')->where('arrive_le', '>=', $debut->startOfDay())
            ->where('arrive_le', '<=', $debut)->exists();
    }

    /**
     * Un appel validé après un renvoi est justifié, tout en consommant les minutes
     * déjà portées par l'absence partielle créée lors du passage à l'infirmerie. Revalidé,
     * il ne consomme que la différence : le total justifié de la demi-journée ne bouge pas.
     */
    public function justifierAppelApresRenvoi(Inscription $inscription, Appel $appel, User $auteur): bool
    {
        $heure = $appel->heure_debut ?? (string) $this->parametres->valeur(
            $appel->demi_journee === DemiJournee::Matin ? 'vie_scolaire.debut_matin' : 'vie_scolaire.debut_apres_midi',
            $appel->entite_id,
        );
        $debut = CarbonImmutable::parse($appel->date_appel->toDateString().' '.$heure);
        if (! $this->renvoyeAvant($inscription, $debut)) {
            return false;
        }

        $motif = $this->motifMaladie();
        $absencePartielle = Absence::query()->where('inscription_id', $inscription->id)
            ->where('date_absence', $appel->date_appel->toDateString())
            ->where('demi_journee', $appel->demi_journee)->whereNull('appel_id')
            ->where('type', TypeAbsence::Absence)->where('statut', StatutAbsence::Justifiee)
            ->where('motif_absence_id', $motif->id)->lockForUpdate()->first();
        $existante = Absence::query()->where('appel_id', $appel->id)->where('inscription_id', $inscription->id)->lockForUpdate()->first();
        $dejaPrises = $existante !== null && $existante->type === TypeAbsence::Absence && $existante->statut === StatutAbsence::Justifiee
            && $existante->motif_absence_id === $motif->id ? $existante->minutes : 0;
        $disponibles = $dejaPrises + ($absencePartielle->minutes ?? 0);
        $minutes = $disponibles > 0 ? min($appel->minutes, $disponibles) : $appel->minutes;

        if ($existante === null) {
            Absence::query()->create([
                'entite_id' => $appel->entite_id,
                'inscription_id' => $inscription->id,
                'appel_id' => $appel->id,
                'date_absence' => $appel->date_appel->toDateString(),
                'demi_journee' => $appel->demi_journee,
                'type' => TypeAbsence::Absence,
                'minutes' => $minutes,
                'statut' => StatutAbsence::Justifiee,
                'motif_absence_id' => $motif->id,
                'traitee_par' => $auteur->id,
                'traitee_le' => now(),
                'saisie_par' => $auteur->id,
            ]);
        } else {
            $existante->update([
                'type' => TypeAbsence::Absence,
                'minutes' => $minutes,
                'statut' => StatutAbsence::Justifiee,
                'motif_absence_id' => $motif->id,
                'traitee_par' => $auteur->id,
                'traitee_le' => now(),
            ]);
        }

        if ($absencePartielle !== null) {
            if ($disponibles <= $minutes) {
                $absencePartielle->delete();
            } else {
                $absencePartielle->update(['minutes' => $disponibles - $minutes]);
            }
        }

        return true;
    }

    private function justifierResteDeLaJournee(PassageInfirmerie $passage, User $auteur): void
    {
        $date = $passage->arrive_le->toDateString();
        $motif = $this->motifMaladie();

        foreach (DemiJournee::cases() as $demiJournee) {
            $debut = CarbonImmutable::parse($date.' '.$this->parametres->valeur(
                $demiJournee === DemiJournee::Matin ? 'vie_scolaire.debut_matin' : 'vie_scolaire.debut_apres_midi',
                $passage->entite_id,
            ));
            $minutes = $this->parametres->entier(
                $demiJournee === DemiJournee::Matin ? 'vie_scolaire.minutes_matin' : 'vie_scolaire.minutes_apres_midi',
                $passage->entite_id,
            );
            $fin = $debut->addMinutes($minutes);
            if ($fin->lte($passage->arrive_le)) {
                continue;
            }

            $debutAbsence = $passage->arrive_le->gt($debut) ? $passage->arrive_le : $debut;
            $minutesRestantes = max(1, (int) ceil(($fin->getTimestamp() - $debutAbsence->getTimestamp()) / 60));
            $absence = Absence::query()->where('inscription_id', $passage->inscription_id)
                ->where('date_absence', $date)->where('demi_journee', $demiJournee)
                ->whereNull('appel_id')->where('type', TypeAbsence::Absence)->first();
            $valeurs = [
                'entite_id' => $passage->entite_id,
                'type' => TypeAbsence::Absence,
                'minutes' => $minutesRestantes,
                'statut' => StatutAbsence::Justifiee,
                'motif_absence_id' => $motif->id,
                'commentaire' => null,
                'traitee_par' => $auteur->id,
                'traitee_le' => now(),
            ];
            if ($absence === null) {
                Absence::query()->create($valeurs + [
                    'inscription_id' => $passage->inscription_id,
                    'date_absence' => $date,
                    'demi_journee' => $demiJournee,
                    'saisie_par' => $auteur->id,
                ]);
            } else {
                $absence->update($valeurs);
            }
        }
    }

    private function inscriptionActive(Inscription $inscription): Inscription
    {
        return Inscription::query()->actives()->whereKey($inscription->id)->first()
            ?? throw new RegleMetierException('Cette inscription n’est pas active dans l’entité courante.');
    }

    private function exigerGestion(User $auteur): void
    {
        if (! $auteur->can('infirmerie.gerer')) {
            throw new RegleMetierException('Votre rôle ne permet pas de tenir le registre de l’infirmerie.');
        }
    }

    private function motifMaladie(): MotifAbsence
    {
        return MotifAbsence::query()->where('actif', true)->whereRaw('LOWER(libelle) = ?', ['maladie'])->first()
            ?? throw new RegleMetierException('Le motif d’absence « Maladie » doit être activé dans les paramètres de vie scolaire.');
    }
}
