<?php

namespace App\Domaine\VieScolaire\Services;

use App\Domaine\Communication\Services\MessagesFamilles;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\VieScolaire\Enums\StatutConseilDiscipline;
use App\Domaine\VieScolaire\Modeles\ConseilDiscipline;
use App\Domaine\VieScolaire\Modeles\MembreConseilDiscipline;
use App\Domaine\VieScolaire\Modeles\MotifDisciplinaire;
use App\Domaine\VieScolaire\Modeles\Sanction;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Conseil de discipline (VIE-07) : convocation (e-mail et lettre aux parents), membres
 * convoqués puis présents (table membres_conseil_discipline, audit B-07), décision et procès-verbal. La décision peut prononcer une sanction, dont l'exclusion
 * définitive, qui attend alors la validation du directeur (RG-VIE-05).
 */
final class ConseilsDiscipline
{
    public function __construct(
        private readonly Sanctions $sanctions,
        private readonly MessagesFamilles $familles,
    ) {}

    /**
     * @param  list<array{nom?: mixed, qualite?: mixed}>  $membres
     */
    public function convoquer(Inscription $inscription, int $motifId, string $faits, CarbonImmutable $seance, array $membres, User $auteur): ConseilDiscipline
    {
        if (! $auteur->can('sanctions.prononcer')) {
            throw new RegleMetierException('Seule la vie scolaire convoque le conseil de discipline.');
        }
        if ($inscription->etat !== EtatInscription::Active) {
            throw new RegleMetierException('Cet élève a quitté l’établissement.');
        }
        $motif = MotifDisciplinaire::query()->where('actif', true)->find($motifId) ?? throw new RegleMetierException('Choisissez le motif.');
        if (mb_strlen(trim($faits)) < 10) {
            throw new RegleMetierException('Décrivez les faits reprochés : ils figurent sur la convocation.');
        }
        if ($seance->isBefore(CarbonImmutable::now())) {
            throw new RegleMetierException('La séance se tient après la convocation : choisissez une date à venir.');
        }
        $liste = $this->membres($membres);
        if (ConseilDiscipline::query()->where('inscription_id', $inscription->id)->where('statut', StatutConseilDiscipline::Convoque)->exists()) {
            throw new RegleMetierException('Un conseil de discipline est déjà convoqué pour cet élève : tenez-le ou annulez-le.');
        }

        $conseil = DB::transaction(function () use ($inscription, $motif, $faits, $seance, $liste, $auteur) {
            $conseil = ConseilDiscipline::query()->create([
                'entite_id' => $inscription->entite_id, 'inscription_id' => $inscription->id, 'motif_disciplinaire_id' => $motif->id,
                'faits' => mb_substr(trim($faits), 0, 4000), 'date_seance' => $seance,
                'statut' => StatutConseilDiscipline::Convoque, 'convoque_par' => $auteur->id,
            ]);
            foreach ($liste as $i => $membre) {
                $this->ajouterMembre($conseil, $i + 1, $membre, true);
            }

            return $conseil;
        });
        $this->convoquerParent($conseil->setRelation('inscription', $inscription));

        return $conseil;
    }

    /**
     * La séance a eu lieu : décision écrite et, le cas échéant, la sanction prononcée. Les présents
     * sont rapprochés des convoqués par le nom (casse et espaces ignorés) : un convoqué non retrouvé
     * est noté absent, un présent de plus est ajouté. La liste des convoqués reste.
     *
     * @param  list<array{nom?: mixed, qualite?: mixed}>  $membres  membres présents
     * @param  array<string, mixed>|null  $sanction  type_sanction_id, date_debut, date_fin ; null : pas de sanction
     */
    public function tenir(ConseilDiscipline $conseil, string $decision, array $membres, ?array $sanction, User $auteur): ConseilDiscipline
    {
        if (! $auteur->can('sanctions.prononcer')) {
            throw new RegleMetierException('Seule la vie scolaire enregistre la décision du conseil.');
        }
        if ($conseil->statut !== StatutConseilDiscipline::Convoque) {
            throw new RegleMetierException('Ce conseil n’est plus en attente de décision.');
        }
        if (mb_strlen(trim($decision)) < 10) {
            throw new RegleMetierException('Rédigez la décision du conseil : elle figure au procès-verbal.');
        }
        if ($conseil->date_seance->isAfter(CarbonImmutable::now())) {
            throw new RegleMetierException('La séance n’a pas encore eu lieu.');
        }
        $liste = $this->membres($membres);

        return DB::transaction(function () use ($conseil, $decision, $liste, $sanction, $auteur) {
            $prononcee = null;
            if ($sanction !== null) {
                $prononcee = $this->sanctions->prononcer($conseil->inscription, $sanction + [
                    'motif_disciplinaire_id' => $conseil->motif_disciplinaire_id,
                    'date_faits' => $conseil->created_at?->toDateString() ?? CarbonImmutable::today()->toDateString(),
                    'description' => 'Décision du conseil de discipline du '.$conseil->date_seance->format('d/m/Y').' : '.trim($decision),
                ], $auteur, $conseil);
            }
            $this->noterPresents($conseil, $liste);
            $conseil->update([
                'statut' => StatutConseilDiscipline::Tenu, 'tenu_le' => now(), 'decision' => mb_substr(trim($decision), 0, 4000),
                'sanction_id' => $prononcee?->id,
            ]);

            return $conseil;
        });
    }

    public function annuler(ConseilDiscipline $conseil, string $raison, User $auteur): void
    {
        if (! $auteur->can('sanctions.prononcer')) {
            throw new RegleMetierException('Seule la vie scolaire annule un conseil de discipline.');
        }
        if ($conseil->statut !== StatutConseilDiscipline::Convoque) {
            throw new RegleMetierException('Seul un conseil convoqué s’annule.');
        }
        if (mb_strlen(trim($raison)) < 3) {
            throw new RegleMetierException('Indiquez le motif de l’annulation.');
        }
        $conseil->update(['statut' => StatutConseilDiscipline::Annule, 'motif_annulation' => mb_substr(trim($raison), 0, 255)]);
    }

    /**
     * Les membres convoqués, pour préremplir la liste des présents le jour de la séance.
     *
     * @return list<array{nom: string, qualite: string}>
     */
    public function convoques(ConseilDiscipline $conseil): array
    {
        return $conseil->composition()->where('convoque', true)->orderBy('ordre')->get()
            ->map(fn (MembreConseilDiscipline $m) => ['nom' => $m->nom, 'qualite' => $m->qualite])->values()->all();
    }

    /** La sanction issue du conseil, s'il y en a une. */
    public function sanction(ConseilDiscipline $conseil): ?Sanction
    {
        return $conseil->sanction_id ? Sanction::query()->with('type')->find($conseil->sanction_id) : null;
    }

    /**
     * @param  list<array{nom?: mixed, qualite?: mixed}>  $membres
     * @return list<array{nom: string, qualite: string}>
     */
    private function membres(array $membres): array
    {
        $liste = [];
        foreach ($membres as $membre) {
            $nom = trim((string) ($membre['nom'] ?? ''));
            if ($nom !== '') {
                $liste[] = ['nom' => mb_substr($nom, 0, 120), 'qualite' => mb_substr(trim((string) ($membre['qualite'] ?? '')), 0, 80)];
            }
        }
        if (count($liste) < 3) {
            throw new RegleMetierException('Indiquez au moins trois membres du conseil, avec leur qualité.');
        }

        return $liste;
    }

    /** @param  list<array{nom: string, qualite: string}>  $presents */
    private function noterPresents(ConseilDiscipline $conseil, array $presents): void
    {
        $cle = fn (string $nom) => mb_strtolower((string) preg_replace('/\s+/u', ' ', trim($nom)));
        $membres = $conseil->composition()->orderBy('ordre')->get();
        $retrouves = [];
        $dernier = (int) $membres->max('ordre');
        foreach ($presents as $present) {
            $membre = $membres->first(fn (MembreConseilDiscipline $m) => $m->convoque && ! isset($retrouves[$m->id]) && $cle($m->nom) === $cle($present['nom']));
            if ($membre === null) {
                $this->ajouterMembre($conseil, ++$dernier, $present, false, true);

                continue;
            }
            $retrouves[$membre->id] = true;
            $membre->update(['nom' => $present['nom'], 'qualite' => $present['qualite'], 'present' => true]);
        }
        foreach ($membres as $membre) {
            if (! isset($retrouves[$membre->id])) {
                $membre->update(['present' => false]);
            }
        }
    }

    /** @param  array{nom: string, qualite: string}  $membre */
    private function ajouterMembre(ConseilDiscipline $conseil, int $ordre, array $membre, bool $convoque, ?bool $present = null): void
    {
        MembreConseilDiscipline::query()->create([
            'entite_id' => $conseil->entite_id, 'conseil_discipline_id' => $conseil->id, 'ordre' => $ordre,
            'nom' => $membre['nom'], 'qualite' => $membre['qualite'], 'convoque' => $convoque, 'present' => $present,
        ]);
    }

    private function convoquerParent(ConseilDiscipline $conseil): void
    {
        $inscription = $conseil->inscription->loadMissing('eleve.responsabilites.tuteur');
        $variables = [
            'nom' => $inscription->eleve->prenoms.' '.$inscription->eleve->nom,
            'date' => $conseil->date_seance->format('d/m/Y'),
            'heure' => $conseil->date_seance->format('H:i'),
            'etablissement' => (string) Entite::query()->whereKey($inscription->entite_id)->value('nom'),
        ];
        $destinataire = $this->familles->destinataire($inscription->eleve->responsabilites, $inscription->entite_id);
        if ($destinataire === null) {
            // D21 : famille sans adresse e-mail, la convocation attend dans « Courriers à imprimer ».
            $this->familles->courrier($inscription->eleve->responsabilites, $variables['nom'], 'convocation_discipline', $variables, $conseil, $inscription->entite_id);

            return;
        }
        try {
            $this->familles->envoyer($destinataire, 'convocation_discipline', $variables, $conseil, $inscription->entite_id);
            $conseil->update(['parent_convoque_le' => now()]);
        } catch (RegleMetierException) {
            // La lettre de convocation reste à remettre.
        }
    }
}
