<?php

namespace App\Domaine\VieScolaire\Services;

use App\Domaine\Communication\Services\MessagesFamilles;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Enums\QualiteMembre;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Modeles\MembreConseil;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\VieScolaire\Enums\StatutConseilDiscipline;
use App\Domaine\VieScolaire\Modeles\ConseilDiscipline;
use App\Domaine\VieScolaire\Modeles\MembreConseilDiscipline;
use App\Domaine\VieScolaire\Modeles\MotifDisciplinaire;
use App\Domaine\VieScolaire\Modeles\Sanction;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Conseil de discipline (VIE-07) : convocation (e-mail et lettre aux parents), membres
 * convoqués puis présents (table membres_conseil_discipline, audit B-07), décision et procès-verbal. La décision peut prononcer une sanction, dont l'exclusion
 * définitive, qui attend alors la validation du directeur (RG-VIE-05).
 */
final class ConseilsDiscipline
{
    public const PRESIDENT = 'Chef d’établissement, président';

    public const CENSEUR = 'Censeur';

    public const PROFESSEUR_PRINCIPAL = 'Professeur principal';

    public const EDUCATEUR = 'Éducateur';

    public const PARENTS = 'Représentant des parents';

    /** Qualités proposées à la saisie, en plus de celles déjà employées sur le campus. */
    public const QUALITES = [
        self::PRESIDENT, self::CENSEUR, self::PROFESSEUR_PRINCIPAL, self::EDUCATEUR, self::PARENTS,
        'Surveillant général', 'Représentant des enseignants', 'Délégué des élèves', 'Conseiller d’orientation', 'Secrétaire de séance',
    ];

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
     * Composition proposée à la convocation ; chaque nom et chaque qualité se remplacent. Le chef
     * d'établissement est le compte « directeur » du campus (à défaut, le signataire de ses documents),
     * le censeur son compte « censeur » ; le professeur principal et l'éducateur sont ceux de la classe
     * de l'élève ; le représentant des parents, celui du dernier conseil de classe de la classe. Un nom
     * introuvable reprend celui de la même qualité au dernier conseil de discipline du campus (hors
     * professeur principal et éducateur, propres à la classe).
     *
     * @return list<array{nom: string, qualite: string}>
     */
    public function compositionProposee(?int $entiteId, ?Inscription $inscription): array
    {
        $entiteId = $inscription->entite_id ?? $entiteId;
        if ($entiteId === null) {
            return array_map(fn (string $qualite) => ['nom' => '', 'qualite' => $qualite], array_slice(self::QUALITES, 0, 5));
        }
        $classe = $inscription?->classe()->with(['professeurPrincipal', 'educateur'])->first();
        $precedents = $this->nomsDesDerniersConseils($entiteId);
        $signataire = trim((string) Entite::query()->whereKey($entiteId)->value('signataire_nom'));
        $actif = fn (?Personnel $personnel) => $personnel !== null && $personnel->actif ? $personnel->nomComplet() : null;
        $noms = [
            self::PRESIDENT => $this->personnelsDuRole('directeur', $entiteId)->first()?->nomComplet() ?? ($signataire !== '' ? $signataire : null),
            self::CENSEUR => $this->personnelsDuRole('censeur', $entiteId)->first()?->nomComplet(),
            self::PROFESSEUR_PRINCIPAL => $actif($classe?->professeurPrincipal),
            self::EDUCATEUR => $actif($classe?->educateur),
            self::PARENTS => $classe !== null ? $this->representantDesParents($classe) : null,
        ];

        $composition = [];
        foreach ($noms as $qualite => $nom) {
            if ($nom === null && ! in_array($qualite, [self::PROFESSEUR_PRINCIPAL, self::EDUCATEUR], true)) {
                $nom = $precedents[$this->cle($qualite)] ?? null;
            }
            $composition[] = ['nom' => (string) $nom, 'qualite' => $qualite];
        }

        return $composition;
    }

    /**
     * De quoi remplacer un nom ou une qualité : le personnel actif du campus avec sa fonction, les
     * personnes déjà convoquées à un conseil de discipline avec leur qualité, les qualités habituelles.
     *
     * @return array{noms: array<string, string>, qualites: list<string>} noms : nom => qualité proposée
     */
    public function suggestions(): array
    {
        $noms = [];
        foreach (Personnel::query()->deLEntiteCourante()->where('actif', true)->orderBy('nom')->orderBy('prenoms')->get() as $personnel) {
            $noms[$personnel->nomComplet()] ??= $personnel->fonction->libelle();
        }
        $dejaConvoques = MembreConseilDiscipline::query()->orderByDesc('id')->limit(300)->get(['nom', 'qualite']);
        foreach ($dejaConvoques as $membre) {
            $noms[$membre->nom] ??= (string) $membre->qualite;
        }
        $qualites = collect(self::QUALITES)->merge($dejaConvoques->pluck('qualite')->filter()->map(fn ($q) => (string) $q))
            ->unique(fn (string $q) => $this->cle($q))->values()->all();

        return ['noms' => $noms, 'qualites' => $qualites];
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

    /** @return Collection<int, Personnel> comptes actifs du rôle sur le campus, liés à une fiche du personnel */
    private function personnelsDuRole(string $role, int $entiteId): Collection
    {
        $comptes = DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', $role)->where('model_has_roles.entite_id', $entiteId)
            ->where('model_has_roles.model_type', (new User)->getMorphClass())->pluck('model_id');

        return Personnel::query()->where('actif', true)
            ->whereIn('id', User::query()->whereIn('id', $comptes)->where('actif', true)->whereNotNull('personnel_id')->pluck('personnel_id'))
            ->orderBy('nom')->orderBy('prenoms')->get()->toBase();
    }

    /** Le représentant des parents du dernier conseil de classe de la classe, s'il est connu. */
    private function representantDesParents(Classe $classe): ?string
    {
        $membre = MembreConseil::query()->with('tuteur')->where('qualite', QualiteMembre::RepresentantParents)->whereNotNull('tuteur_id')
            ->whereIn('conseil_classe_id', ConseilClasse::query()->where('classe_id', $classe->id)->select('id'))
            ->orderByDesc('conseil_classe_id')->orderByDesc('id')->first();

        return $membre?->tuteur?->nomComplet();
    }

    /** @return array<string, string> qualité (clé) => nom, le plus récent des cinq derniers conseils du campus */
    private function nomsDesDerniersConseils(int $entiteId): array
    {
        $conseils = ConseilDiscipline::query()->where('entite_id', $entiteId)->orderByDesc('id')->limit(5)->pluck('id');
        $noms = [];
        foreach (MembreConseilDiscipline::query()->whereIn('conseil_discipline_id', $conseils)->where('convoque', true)
            ->orderByDesc('conseil_discipline_id')->orderBy('ordre')->get(['nom', 'qualite']) as $membre) {
            $noms[$this->cle((string) $membre->qualite)] ??= $membre->nom;
        }

        return $noms;
    }

    private function cle(string $texte): string
    {
        return mb_strtolower((string) preg_replace('/\s+/u', ' ', str_replace("'", '’', trim($texte))));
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
