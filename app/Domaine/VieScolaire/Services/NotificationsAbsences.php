<?php

namespace App\Domaine\VieScolaire\Services;

use App\Domaine\Communication\Services\MessagesFamilles;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\VieScolaire\Enums\StatutAbsence;
use App\Domaine\VieScolaire\Enums\TypeAbsence;
use App\Domaine\VieScolaire\Modeles\Absence;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * SMS d'absence aux parents (VIE-05) : au contact prioritaire qui accepte les SMS, un
 * seul par enfant et par jour (RG-VIE-03), quelle que soit la façon dont on l'envoie
 * (à la validation de l'appel, au récapitulatif quotidien ou depuis la vue du jour).
 */
final class NotificationsAbsences
{
    public function __construct(
        private readonly MessagesFamilles $familles,
    ) {}

    /**
     * @param  list<int>|null  $inscriptionIds  null : tous les absents du jour dans l'entité
     * @return array{envoyes: int, deja: int, sans_contact: list<string>}
     */
    public function notifier(int $entiteId, CarbonImmutable $date, ?array $inscriptionIds = null): array
    {
        $absences = Absence::query()->with(['inscription.eleve.responsabilites.tuteur', 'appel'])
            ->where('entite_id', $entiteId)->whereDate('date_absence', $date->toDateString())->where('type', TypeAbsence::Absence)
            ->where('statut', '!=', StatutAbsence::Exclusion)
            ->when($inscriptionIds !== null, fn ($q) => $q->whereIn('inscription_id', $inscriptionIds ?? []))
            ->orderBy('demi_journee')->get();
        $etablissement = (string) Entite::query()->whereKey($entiteId)->value('nom');
        $resultat = ['envoyes' => 0, 'deja' => 0, 'sans_contact' => []];

        foreach ($absences->groupBy('inscription_id') as $inscriptionId => $siennes) {
            // RG-VIE-03 : un SMS par enfant et par jour, même pour une absence de l'après-midi.
            $dejaPrevenu = Absence::query()->where('inscription_id', $inscriptionId)->whereDate('date_absence', $date->toDateString())
                ->whereNotNull('parent_notifie_le')->exists();
            if ($dejaPrevenu) {
                $resultat['deja']++;

                continue;
            }
            $eleve = $siennes->first()->inscription->eleve;
            $destinataire = $this->familles->destinataire($eleve->responsabilites, $entiteId);
            if ($destinataire === null) {
                $resultat['sans_contact'][] = $eleve->nom.' '.$eleve->prenoms;

                continue;
            }
            $this->familles->envoyer($destinataire, 'absence_jour', [
                'nom' => $eleve->prenoms.' '.$eleve->nom,
                'date' => $date->format('d/m/Y'),
                'detail' => $this->detail($siennes),
                'etablissement' => $etablissement,
            ], $siennes->first(), $entiteId);
            Absence::query()->where('inscription_id', $inscriptionId)->whereDate('date_absence', $date->toDateString())->update(['parent_notifie_le' => now()]);
            $resultat['envoyes']++;
        }

        return $resultat;
    }

    /**
     * Contact prioritaire joignable par SMS, sinon un autre responsable qui accepte les SMS.
     *
     * @param  Collection<int, Responsabilite>  $responsabilites
     */
    public function numero(Collection $responsabilites): ?string
    {
        foreach ($responsabilites->where('recoit_sms', true)->sortByDesc('contact_prioritaire') as $responsabilite) {
            $numero = Telephone::normaliser((string) $responsabilite->tuteur->telephone);
            if ($numero !== null && Telephone::estValide($numero)) {
                return $numero;
            }
        }

        return null;
    }

    /** @param  Collection<int, Absence>  $absences */
    private function detail(Collection $absences): string
    {
        return $absences->map(fn (Absence $a) => $a->appel?->heure_debut !== null
            ? 'séance de '.substr((string) $a->appel->heure_debut, 0, 5)
            : mb_strtolower($a->demi_journee->libelle()))->unique()->implode(' et ');
    }
}
