<?php

namespace App\Livewire\VieScolaire;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Pedagogie\Modeles\Affectation;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\VieScolaire\Enums\StatutConseilDiscipline;
use App\Domaine\VieScolaire\Enums\StatutSanction;
use App\Domaine\VieScolaire\Modeles\ConseilDiscipline;
use App\Domaine\VieScolaire\Modeles\MotifDisciplinaire;
use App\Domaine\VieScolaire\Modeles\Sanction;
use App\Domaine\VieScolaire\Modeles\TypeSanction;
use App\Domaine\VieScolaire\Services\ConseilsDiscipline;
use App\Domaine\VieScolaire\Services\ElevesARisque;
use App\Domaine\VieScolaire\Services\Sanctions;
use App\Livewire\Concerns\EnvoieParWhatsApp;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Throwable;

/**
 * Discipline (P-SUR-4, P-SUR-5, VIE-06 à VIE-08) : sanctions, propositions des enseignants,
 * élèves à risque et conseils de discipline. L'enseignant n'y voit que ses propositions.
 */
#[Title('Discipline')]
class Discipline extends Component
{
    use EnvoieParWhatsApp;

    /** sanctions | propositions | risque | conseils */
    #[Url(except: 'sanctions')]
    public string $onglet = 'sanctions';

    /** Depuis la fiche élève : ouvre la sanction pour cet élève. */
    #[Url(as: 'eleve', except: null)]
    public ?int $eleveDemande = null;

    /** null | sanction | ecarter | annuler | convoquer | tenir | annuler_conseil */
    public ?string $panneau = null;

    public string $recherche = '';

    public ?int $inscriptionId = null;

    #[Locked]
    public ?int $propositionId = null;

    #[Locked]
    public ?int $cibleId = null;

    /** @var array<string, mixed> */
    public array $sanction = [];

    public string $raison = '';

    /** @var array<string, mixed> */
    public array $convocation = [];

    /** @var list<array{nom: string, qualite: string}> */
    public array $membres = [];

    /** @var array<string, string> qualité => nom proposé, pour savoir quel nom l'utilisateur a remplacé */
    #[Locked]
    public array $nomsProposes = [];

    public string $decision = '';

    public bool $avecSanction = false;

    /** @var array<string, mixed> */
    public array $sanctionConseil = [];

    public function mount(): void
    {
        $utilisateur = $this->auteur();
        abort_unless($utilisateur->can('sanctions.voir') || $utilisateur->can('sanctions.proposer'), 403);
        if (! $utilisateur->can('sanctions.voir')) {
            $this->onglet = 'sanctions';
        }
        if ($this->eleveDemande !== null && ($utilisateur->can('sanctions.prononcer') || $utilisateur->can('sanctions.proposer'))) {
            $this->ouvrirSanction($this->eleveDemande);
        }
    }

    public function choisirOnglet(string $onglet): void
    {
        $permis = $this->auteur()->can('sanctions.voir') ? ['sanctions', 'propositions', 'risque', 'conseils'] : ['sanctions'];
        $this->onglet = in_array($onglet, $permis, true) ? $onglet : 'sanctions';
    }

    public function ouvrirSanction(?int $inscriptionId = null): void
    {
        $this->exigerSaisie();
        $this->resetErrorBag();
        $this->propositionId = null;
        $this->recherche = '';
        $this->inscriptionId = $inscriptionId !== null && $this->elevesPermis()->whereKey($inscriptionId)->exists() ? $inscriptionId : null;
        $this->sanction = [
            'type_sanction_id' => TypeSanction::query()->where('actif', true)->where('code', '!=', TypeSanction::EXCLUSION_DEFINITIVE)->orderBy('gravite')->value('id'),
            'motif_disciplinaire_id' => MotifDisciplinaire::query()->where('actif', true)->orderBy('libelle')->value('id'),
            'date_faits' => CarbonImmutable::today()->toDateString(), 'description' => '', 'date_debut' => '', 'date_fin' => '',
        ];
        $this->panneau = 'sanction';
    }

    /** Reprendre la proposition d'un enseignant : la vie scolaire ajuste et prononce. */
    public function reprendre(int $propositionId): void
    {
        $this->authorize('sanctions.prononcer');
        $proposition = Sanction::query()->where('statut', StatutSanction::Proposee)->findOrFail($propositionId);
        $this->ouvrirSanction($proposition->inscription_id);
        $this->inscriptionId = $proposition->inscription_id;
        $this->propositionId = $proposition->id;
        $this->sanction = array_merge($this->sanction, [
            'type_sanction_id' => $proposition->type_sanction_id, 'motif_disciplinaire_id' => $proposition->motif_disciplinaire_id,
            'date_faits' => $proposition->date_faits->toDateString(), 'description' => (string) $proposition->description,
        ]);
    }

    public function choisirEleve(int $inscriptionId): void
    {
        $this->exigerSaisie();
        abort_unless($this->elevesPermis()->whereKey($inscriptionId)->exists(), 404);
        $this->inscriptionId = $inscriptionId;
        $this->recherche = '';
        if ($this->panneau === 'convoquer') {
            $this->reproposer();
        }
    }

    public function enregistrerSanction(Sanctions $sanctions): void
    {
        $this->exigerSaisie();
        $auteur = $this->auteur();
        try {
            $inscription = $this->inscriptionId ? $this->elevesPermis()->find($this->inscriptionId) : null;
            if ($inscription === null) {
                throw new RegleMetierException('Choisissez l’élève.');
            }
            if ($auteur->can('sanctions.prononcer')) {
                $proposition = $this->propositionId ? Sanction::query()->find($this->propositionId) : null;
                $resultat = $sanctions->prononcer($inscription, $this->sanction, $auteur, null, $proposition);
                $message = $resultat->statut === StatutSanction::EnAttente
                    ? 'Exclusion transmise au directeur : elle prendra effet après sa validation.'
                    : 'Sanction prononcée'.($resultat->parent_notifie_le ? ' ; le parent est prévenu par message.' : '.');
            } else {
                $sanctions->proposer($inscription, $this->sanction, $auteur);
                $message = 'Proposition transmise à la vie scolaire.';
            }
        } catch (RegleMetierException $erreur) {
            $this->addError('sanction', $erreur->getMessage());

            return;
        }
        $this->fermerPanneau();
        $this->dispatch('notifier', message: $message);
    }

    public function ouvrirRaison(string $panneau, int $cibleId): void
    {
        $this->authorize('sanctions.prononcer');
        abort_unless(in_array($panneau, ['ecarter', 'annuler', 'annuler_conseil'], true), 404);
        $this->resetErrorBag();
        $this->panneau = $panneau;
        $this->cibleId = $cibleId;
        $this->raison = '';
    }

    public function confirmerRaison(Sanctions $sanctions, ConseilsDiscipline $conseils): void
    {
        $this->authorize('sanctions.prononcer');
        try {
            match ($this->panneau) {
                'ecarter' => $sanctions->ecarter(Sanction::query()->findOrFail($this->cibleId), $this->raison, $this->auteur()),
                'annuler' => $sanctions->annuler(Sanction::query()->findOrFail($this->cibleId), $this->raison, $this->auteur()),
                'annuler_conseil' => $conseils->annuler(ConseilDiscipline::query()->findOrFail($this->cibleId), $this->raison, $this->auteur()),
                default => abort(404),
            };
        } catch (RegleMetierException $erreur) {
            $this->addError('raison', $erreur->getMessage());

            return;
        }
        $message = ['ecarter' => 'Proposition écartée.', 'annuler' => 'Sanction annulée.', 'annuler_conseil' => 'Conseil de discipline annulé.'][$this->panneau];
        $this->fermerPanneau();
        $this->dispatch('notifier', message: $message);
    }

    public function ouvrirConvocation(?int $inscriptionId = null): void
    {
        $this->authorize('sanctions.prononcer');
        $this->resetErrorBag();
        $this->recherche = '';
        $this->inscriptionId = $inscriptionId !== null && $this->elevesPermis()->whereKey($inscriptionId)->exists() ? $inscriptionId : null;
        $this->convocation = [
            'motif_disciplinaire_id' => MotifDisciplinaire::query()->where('actif', true)->orderBy('libelle')->value('id'),
            'faits' => '', 'date' => CarbonImmutable::today()->addWeek()->toDateString(), 'heure' => '10:00',
        ];
        $this->membres = $this->compositionProposee();
        $this->nomsProposes = array_column($this->membres, 'nom', 'qualite');
        $this->panneau = 'convoquer';
    }

    public function ajouterMembre(): void
    {
        $this->membres[] = ['nom' => '', 'qualite' => ''];
    }

    public function retirerMembre(int $rang): void
    {
        unset($this->membres[$rang]);
        $this->membres = array_values($this->membres);
    }

    /** Un nom choisi dans la liste remplit la qualité restée vide (fonction de la personne, ou qualité au dernier conseil). */
    public function updatedMembres(mixed $valeur, string $cle): void
    {
        if (! preg_match('/^(\d+)\.nom$/', $cle, $trouve) || trim((string) ($this->membres[(int) $trouve[1]]['qualite'] ?? 'x')) !== '') {
            return;
        }
        $qualite = app(ConseilsDiscipline::class)->suggestions()['noms'][trim((string) $valeur)] ?? null;
        if ($qualite !== null) {
            $this->membres[(int) $trouve[1]]['qualite'] = $qualite;
        }
    }

    public function convoquer(ConseilsDiscipline $conseils): void
    {
        $this->authorize('sanctions.prononcer');
        try {
            $inscription = $this->inscriptionId ? Inscription::query()->find($this->inscriptionId) : null;
            if ($inscription === null) {
                throw new RegleMetierException('Choisissez l’élève.');
            }
            $seance = $this->dateHeure((string) ($this->convocation['date'] ?? ''), (string) ($this->convocation['heure'] ?? ''))
                ?? throw new RegleMetierException('Indiquez la date et l’heure de la séance.');
            $conseils->convoquer($inscription, (int) ($this->convocation['motif_disciplinaire_id'] ?? 0), (string) ($this->convocation['faits'] ?? ''), $seance, $this->membres, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('convocation', $erreur->getMessage());

            return;
        }
        $this->fermerPanneau();
        $this->onglet = 'conseils';
        $this->dispatch('notifier', message: 'Conseil de discipline convoqué. Imprimez la lettre de convocation pour la famille.');
    }

    public function ouvrirDecision(int $conseilId): void
    {
        $this->authorize('sanctions.prononcer');
        $conseil = ConseilDiscipline::query()->where('statut', StatutConseilDiscipline::Convoque)->findOrFail($conseilId);
        $this->resetErrorBag();
        $this->cibleId = $conseil->id;
        $this->decision = '';
        $this->membres = app(ConseilsDiscipline::class)->convoques($conseil);
        $this->avecSanction = true;
        $this->sanctionConseil = [
            'type_sanction_id' => TypeSanction::query()->where('actif', true)->where('code', TypeSanction::EXCLUSION_TEMPORAIRE)->value('id'),
            'date_debut' => '', 'date_fin' => '',
        ];
        $this->panneau = 'tenir';
    }

    public function tenir(ConseilsDiscipline $conseils): void
    {
        $this->authorize('sanctions.prononcer');
        try {
            $conseil = ConseilDiscipline::query()->with('inscription')->findOrFail($this->cibleId);
            $conseils->tenir($conseil, $this->decision, $this->membres, $this->avecSanction ? $this->sanctionConseil : null, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('decision', $erreur->getMessage());

            return;
        }
        $this->fermerPanneau();
        $this->dispatch('notifier', message: $this->avecSanction ? 'Décision enregistrée. Une exclusion attend la validation du directeur.' : 'Décision enregistrée.');
    }

    public function fermerPanneau(): void
    {
        $this->panneau = null;
        $this->eleveDemande = null;
        $this->propositionId = null;
        $this->cibleId = null;
    }

    private function exigerSaisie(): void
    {
        $utilisateur = $this->auteur();
        abort_unless($utilisateur->can('sanctions.prononcer') || $utilisateur->can('sanctions.proposer'), 403);
    }

    /**
     * Élèves que ce compte peut sanctionner : tous pour la vie scolaire, ceux de ses classes pour l'enseignant.
     *
     * @return Builder<Inscription>
     */
    private function elevesPermis(): Builder
    {
        $requete = Inscription::query()->actives()->where('annee_scolaire_id', AnneeScolaire::active()->id ?? 0);
        $utilisateur = $this->auteur();
        if (! $utilisateur->can('sanctions.prononcer')) {
            $jour = CarbonImmutable::today()->toDateString();
            $requete->whereIn('classe_id', Affectation::query()->where('personnel_id', $utilisateur->personnel_id ?? 0)
                ->where('date_debut', '<=', $jour)->where(fn ($q) => $q->whereNull('date_fin')->orWhere('date_fin', '>=', $jour))->select('classe_id'));
        }

        return $requete;
    }

    /** @return list<array{nom: string, qualite: string}> */
    private function compositionProposee(): array
    {
        $inscription = $this->inscriptionId ? Inscription::query()->find($this->inscriptionId) : null;

        return app(ConseilsDiscipline::class)->compositionProposee(app(EntiteCourante::class)->principale(), $inscription);
    }

    /**
     * L'élève choisi après l'ouverture : les noms propres à sa classe (professeur principal, éducateur,
     * représentant des parents) remplacent ceux proposés, jamais un nom que l'utilisateur a changé.
     */
    private function reproposer(): void
    {
        $proposition = $this->compositionProposee();
        foreach ($proposition as $propose) {
            foreach ($this->membres as $rang => $membre) {
                if ($membre['qualite'] !== $propose['qualite']) {
                    continue;
                }
                $actuel = trim($membre['nom']);
                if ($actuel === '' || $actuel === ($this->nomsProposes[$propose['qualite']] ?? null)) {
                    $this->membres[$rang]['nom'] = $propose['nom'];
                }
                break;
            }
        }
        $this->nomsProposes = array_column($proposition, 'nom', 'qualite');
    }

    private function dateHeure(string $date, string $heure): ?CarbonImmutable
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || ! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $heure)) {
            return null;
        }
        try {
            return CarbonImmutable::createFromFormat('Y-m-d H:i', $date.' '.$heure) ?: null;
        } catch (Throwable) {
            return null;
        }
    }

    private function auteur(): User
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }

        return $utilisateur;
    }

    public function render(ElevesARisque $risque, EntiteCourante $entite)
    {
        $utilisateur = $this->auteur();
        $annee = AnneeScolaire::active();
        $voit = $utilisateur->can('sanctions.voir');
        $terme = trim($this->recherche);
        $saisie = in_array($this->panneau, ['sanction', 'convoquer'], true);

        $sanctions = Sanction::query()->with(['type', 'motifDisciplinaire', 'inscription.eleve', 'inscription.classe', 'proposant'])
            ->when($annee, fn ($q) => $q->whereHas('inscription', fn ($i) => $i->where('annee_scolaire_id', $annee->id)))
            ->when(! $voit, fn ($q) => $q->where('proposee_par', $utilisateur->id))
            ->when($voit && $this->onglet === 'sanctions', fn ($q) => $q->where('statut', '!=', StatutSanction::Proposee))
            ->orderByDesc('date_faits')->orderByDesc('id')->limit(100)->get();

        return view('livewire.vie-scolaire.discipline', [
            'annee' => $annee,
            'voit' => $voit,
            'prononce' => $utilisateur->can('sanctions.prononcer'),
            'sanctions' => $sanctions,
            'propositions' => $voit && $this->onglet === 'propositions'
                ? Sanction::query()->with(['type', 'motifDisciplinaire', 'inscription.eleve', 'inscription.classe', 'proposant'])->where('statut', StatutSanction::Proposee)->orderBy('created_at')->get()
                : collect(),
            'nombrePropositions' => $voit ? Sanction::query()->where('statut', StatutSanction::Proposee)->count() : 0,
            'risque' => $voit && $this->onglet === 'risque' && $annee ? $risque->liste($annee, $entite->pourSaisie()) : [],
            'seuils' => $risque->seuils($entite->principale()),
            'conseils' => $voit && $this->onglet === 'conseils'
                ? ConseilDiscipline::query()->with(['inscription.eleve', 'inscription.classe', 'motifDisciplinaire', 'sanction.type'])->orderByDesc('date_seance')->limit(50)->get()
                : collect(),
            'trouves' => $saisie && $this->inscriptionId === null && mb_strlen($terme) >= 2
                ? $this->elevesPermis()->with(['eleve', 'classe'])
                    ->whereHas('eleve', fn ($q) => $q->where('nom', 'like', "%$terme%")->orWhere('prenoms', 'like', "%$terme%")->orWhere('matricule', 'like', "%$terme%"))
                    ->limit(8)->get()
                : collect(),
            'eleveChoisi' => $this->inscriptionId ? Inscription::query()->with(['eleve', 'classe'])->find($this->inscriptionId) : null,
            'types' => TypeSanction::query()->where('actif', true)->where('code', '!=', TypeSanction::EXCLUSION_DEFINITIVE)->orderBy('gravite')->get(),
            'typesConseil' => TypeSanction::query()->where('actif', true)->orderBy('gravite')->get(),
            'motifs' => MotifDisciplinaire::query()->where('actif', true)->orderBy('libelle')->get(),
            'exclusionTemporaire' => TypeSanction::query()->where('code', TypeSanction::EXCLUSION_TEMPORAIRE)->value('id'),
            'suggestionsMembres' => in_array($this->panneau, ['convoquer', 'tenir'], true) ? app(ConseilsDiscipline::class)->suggestions() : ['noms' => [], 'qualites' => []],
        ]);
    }
}
