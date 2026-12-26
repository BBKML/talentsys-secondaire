<?php

namespace App\Livewire\Evaluations;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Enums\DecisionAnnuelle;
use App\Domaine\Evaluations\Enums\Distinction;
use App\Domaine\Evaluations\Enums\EtatGenerationBulletins;
use App\Domaine\Evaluations\Enums\Sanction;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Services\Appreciations;
use App\Domaine\Evaluations\Services\Bulletins;
use App\Domaine\Evaluations\Services\ConseilsClasse;
use App\Domaine\Evaluations\Services\ControlesConseil;
use App\Domaine\Evaluations\Services\GenerationBulletins;
use App\Domaine\Evaluations\Services\Resultats;
use App\Domaine\Evaluations\Services\ResultatsAnnuels;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Periode;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Conseil de classe d'une période (P-CEN-2) : complétude, grille de saisie au clavier
 * (conduite, distinction, sanctions, appréciation générale), validation — qui verrouille
 * la période et génère les bulletins —, publication, réouverture avec motif.
 */
class ConseilDeClasse extends Component
{
    #[Locked]
    public int $conseilId;

    /** null, « rouvrir » ou « reporter » */
    public ?string $panneau = null;

    public string $motif = '';

    /** D9 : moyenne reportée d'un élève arrivé en cours d'année. */
    #[Locked]
    public ?int $reportInscription = null;

    /** @var array{periode_id?: mixed, moyenne?: string, etablissement?: string} */
    public array $report = [];

    public function mount(int $periode, int $classe, ConseilsClasse $conseils): void
    {
        $this->authorize('conseils.gerer');
        // Le cloisonnement rend introuvables la classe et la période d'une autre entité.
        $fiche = Classe::query()->findOrFail($classe);
        $choix = Periode::query()->where('annee_scolaire_id', $fiche->annee_scolaire_id)->findOrFail($periode);
        try {
            $this->conseilId = $conseils->ouvrir($choix, $fiche)->id;
        } catch (RegleMetierException $erreur) {
            abort(409, $erreur->getMessage());
        }
    }

    /**
     * Une case de la grille, enregistrée dès qu'on la quitte.
     */
    public function enregistrer(int $inscriptionId, string $champ, string $valeur, ConseilsClasse $conseils): void
    {
        $this->authorize('conseils.gerer');
        try {
            $conseils->enregistrer($this->conseil(), Inscription::query()->findOrFail($inscriptionId), $champ, $valeur, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());
        }
    }

    /** Remplit les appréciations générales encore vides avec la phrase suggérée par la banque. */
    public function proposerAppreciations(ConseilsClasse $conseils, Resultats $resultats, Appreciations $appreciations): void
    {
        $this->authorize('conseils.gerer');
        $conseil = $this->conseil();
        $ajoutees = 0;
        try {
            foreach ($resultats->classe($conseil->classe, $conseil->periode, $conseil)['eleves'] as $ligne) {
                $suggestion = $ligne['appreciation'] === null ? $appreciations->suggestion('conseil', $ligne['moyenne']) : null;
                if ($suggestion !== null) {
                    $conseils->enregistrer($conseil, $ligne['inscription'], 'appreciation', $suggestion, $this->auteur());
                    $ajoutees++;
                }
            }
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: $ajoutees > 0 ? "$ajoutees appréciation(s) proposée(s) : relisez-les et modifiez-les au besoin." : 'Aucune appréciation à proposer.');
    }

    public function publier(ConseilsClasse $conseils): void
    {
        $this->authorize('conseils.gerer');
        try {
            $compte = $conseils->publier($this->conseil(), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: $compte['publies'].' bulletin(s) publié(s)'
            .($compte['retenus'] > 0 ? ', '.$compte['retenus'].' élève(s) retenu(s) pour impayé : publiez de nouveau après règlement.' : '.'));
    }

    /** S2-09 : après un échec, ou une génération qui ne progresse plus. */
    /** Après la génération lancée par l'écran (GenerateurBulletins) : la progression s'affiche aussitôt. */
    #[On('bulletins-avancent')]
    public function actualiser(): void {}

    public function relancerGeneration(GenerationBulletins $generation): void
    {
        $this->authorize('conseils.gerer');
        try {
            $generation->relancer($this->conseil(), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: 'Génération des bulletins relancée.');
    }

    public function ouvrirReport(int $inscriptionId): void
    {
        $this->authorize('conseils.gerer');
        $this->resetErrorBag();
        $this->reportInscription = $inscriptionId;
        $this->report = ['periode_id' => '', 'moyenne' => '', 'etablissement' => ''];
        $this->panneau = 'reporter';
    }

    public function reporter(ConseilsClasse $conseils): void
    {
        $this->authorize('conseils.gerer');
        try {
            $conseil = $this->conseil();
            $periode = Periode::query()->where('annee_scolaire_id', $conseil->classe->annee_scolaire_id)->find((int) ($this->report['periode_id'] ?? 0))
                ?? throw new RegleMetierException('Choisissez la période.');
            $conseils->reporterMoyenne($conseil, Inscription::query()->findOrFail((int) $this->reportInscription), $periode,
                (string) ($this->report['moyenne'] ?? ''), (string) ($this->report['etablissement'] ?? ''), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('report', $erreur->getMessage());

            return;
        }
        $this->panneau = null;
        $this->dispatch('notifier', message: 'Moyenne reportée : elle compte dans la moyenne annuelle.');
    }

    public function ouvrirReouverture(): void
    {
        $this->authorize('conseils.gerer');
        $this->resetErrorBag();
        $this->motif = '';
        $this->panneau = 'rouvrir';
    }

    public function rouvrir(ConseilsClasse $conseils): void
    {
        $this->authorize('conseils.gerer');
        try {
            $conseils->rouvrir($this->conseil(), $this->motif, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('motif', $erreur->getMessage());

            return;
        }
        $this->panneau = null;
        $this->dispatch('notifier', message: 'Conseil rouvert : les notes de la classe sont de nouveau modifiables. Les bulletins corrigés seront des versions rectificatives.');
    }

    public function fermerPanneau(): void
    {
        $this->panneau = null;
    }

    private function conseil(): ConseilClasse
    {
        return ConseilClasse::query()->with(['classe.niveau', 'periode'])->findOrFail($this->conseilId);
    }

    private function auteur(): User
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }

        return $utilisateur;
    }

    public function render(Resultats $resultats, ConseilsClasse $conseils, Bulletins $bulletins, Appreciations $appreciations, ResultatsAnnuels $annuels, GenerationBulletins $generation)
    {
        $conseil = $this->conseil();
        $enPreparation = $conseil->statut->estModifiable();
        $donnees = $enPreparation ? $resultats->classe($conseil->classe, $conseil->periode, $conseil) : null;
        $suivi = $enPreparation ? null : $generation->suivi($conseil);
        // Pendant la génération, on n'affiche pas les bulletins de la version précédente.
        $prets = $suivi !== null && ($suivi['etat'] === null || $suivi['etat'] === EtatGenerationBulletins::Terminee);
        $enVigueur = $prets ? $bulletins->enVigueur($conseil) : collect();

        return view('livewire.evaluations.conseil', [
            'conseil' => $conseil,
            'enPreparation' => $enPreparation,
            'generation' => $suivi,
            'bulletinsPrets' => $prets,
            'resultats' => $donnees,
            'completude' => $donnees ? $conseils->completude($donnees) : null,
            // S3-03 : contrôles de cohérence avant la validation, avec un lien pour corriger.
            'controles' => $donnees ? app(ControlesConseil::class)->controles($conseil, $donnees) : [],
            'bulletins' => $enVigueur,
            'annuels' => $enPreparation && $conseil->avec_decisions_annuelles ? $annuels->classe($conseil->classe, $conseil) : null,
            'retenus' => $enPreparation ? [] : $bulletins->retenus($enVigueur->pluck('inscription')),
            'decisionsPossibles' => DecisionAnnuelle::cases(),
            'eleveReport' => $this->panneau === 'reporter' && $this->reportInscription ? Inscription::query()->with('eleve')->find($this->reportInscription) : null,
            'phrases' => $appreciations->banque('conseil'),
            'distinctions' => Distinction::cases(),
            'sanctions' => Sanction::cases(),
        ])->title('Conseil · '.$conseil->classe->nom.' · '.$conseil->periode->libelle);
    }
}
