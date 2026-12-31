<?php

namespace App\Livewire\Evaluations;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Enums\Distinction;
use App\Domaine\Evaluations\Enums\Sanction;
use App\Domaine\Evaluations\Enums\StatutConseil;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Modeles\DecisionConseil;
use App\Domaine\Evaluations\Modeles\MembreConseil;
use App\Domaine\Evaluations\Modeles\MesureEleveConseil;
use App\Domaine\Evaluations\Services\GenerationBulletins;
use App\Domaine\Evaluations\Services\ImportConseil;
use App\Domaine\Evaluations\Services\PreparationConseils;
use App\Domaine\Evaluations\Services\ProcesVerbaux;
use App\Domaine\Evaluations\Services\SeancesConseil;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Séance du conseil de classe (CC-3) : cinq étapes, navigation libre une fois la séance ouverte.
 * Le président (ou son adjoint) décide ; le secrétaire de séance pointe et rédige.
 * Conseil tenu sur papier : fiche Excel imprimée, remplie, puis déposée à l'examen individuel (ImportConseil).
 */
class SeanceConseil extends Component
{
    use WithFileUploads;

    /** Fiche du conseil remplie sur papier puis recopiée dans Excel. */
    public mixed $fichier = null;

    /** @var list<array{inscription_id: ?int, ligne: int, eleve: string, valeurs: array<string, string>, libelles: list<string>, erreurs: list<string>}>|null */
    #[Locked]
    public ?array $apercu = null;

    #[Locked]
    public int $conseilId;

    #[Locked]
    public int $etape = 1;

    #[Locked]
    public ?int $eleveId = null;

    /** @var array<int, string> motif d'absence par membre */
    public array $motifs = [];

    /** @var array<string, string> */
    public array $textes = [];

    /** @var array{mesure_conseil_id?: string, motif?: string, recommandation?: string, visible_parents?: bool} */
    public array $mesure = [];

    public string $observation = '';

    public string $appreciation = '';

    /** Moyenne générale retenue par le conseil, et son motif (vide : moyenne calculée). */
    public string $moyenne = '';

    public string $motifMoyenne = '';

    /** Renvoi du procès-verbal au secrétaire : ce qu'il faut reprendre. */
    public string $motifRetour = '';

    public bool $correctionOuverte = false;

    /** Procès-verbal refusé faute de bilan général : l'écran mène à la case, puis revient à la clôture. */
    #[Locked]
    public bool $bilanManquant = false;

    /** @var array{motif: string, textes: array<string, string>} correction exceptionnelle après validation */
    public array $correction = ['motif' => '', 'textes' => []];

    /** Identifiant et non modèle lié : la liaison de route passerait avant le cloisonnement par entité. */
    public function mount(int $conseil, SeancesConseil $seances): void
    {
        $conseil = ConseilClasse::query()->findOrFail($conseil);
        abort_unless($seances->peutTenir($this->auteur()) || $seances->peutRediger($conseil, $this->auteur()) || $this->auteur()->can('conseils.valider'), 403);
        $this->conseilId = $conseil->id;
        $this->etape = match (true) {
            $conseil->statut === StatutConseil::EnCours => $conseil->etape,
            $conseil->statut->estModifiable() => 1,
            default => 5,
        };
        $this->chargerTextes($conseil);
    }

    public function aller(int $etape, SeancesConseil $seances): void
    {
        // Avant l'ouverture, les étapes se consultent ; pendant la séance, l'étape est partagée.
        if ($this->executer(fn () => $seances->allerA($this->conseil(), $etape, $this->auteur()))) {
            $this->etape = $etape;
            $this->bilanManquant = false;
        }
    }

    public function pointer(int $membreId, bool $present, SeancesConseil $seances): void
    {
        $membre = MembreConseil::query()->where('conseil_classe_id', $this->conseilId)->findOrFail($membreId);
        $this->executer(fn () => $seances->pointer($membre, $present, $this->motifs[$membreId] ?? null, $this->auteur()));
    }

    public function ouvrir(SeancesConseil $seances): void
    {
        if ($this->executer(fn () => $seances->ouvrir($this->conseil(), $this->auteur()))) {
            $this->etape = 2;
            $this->dispatch('notifier', message: 'Séance ouverte à '.now()->format('H\hi').'.');
        }
    }

    public function enregistrerTextes(SeancesConseil $seances): void
    {
        $champs = SeancesConseil::TEXTES[$this->etape] ?? [];
        $valeurs = array_intersect_key($this->textes, array_flip($champs));
        if ($this->executer(fn () => $seances->rediger($this->conseil(), $valeurs, $this->auteur()))) {
            if ($this->bilanManquant && trim($valeurs['bilan_general'] ?? '') !== '') {
                $this->aller(5, $seances);
                $this->dispatch('notifier', message: 'Bilan enregistré : vous pouvez soumettre le procès-verbal au président.');

                return;
            }
            $this->dispatch('notifier', message: 'Texte enregistré.');
        }
    }

    /** Remplit la case sans rien enregistrer ; un texte déjà écrit n'est jamais remplacé. */
    public function proposerBilan(PreparationConseils $preparation, SeancesConseil $seances): void
    {
        abort_unless($seances->peutRediger($this->conseil(), $this->auteur()), 403);
        if (trim($this->textes['bilan_general'] ?? '') !== '') {
            $this->dispatch('notifier', ton: 'erreur', message: 'Un texte est déjà écrit : effacez-le d’abord pour recevoir une proposition.');

            return;
        }
        if ($this->executer(function () use ($preparation) {
            $this->textes['bilan_general'] = $preparation->bilanPropose($this->conseil());
        })) {
            $this->dispatch('notifier', message: 'Texte proposé d’après les chiffres de la classe : relisez-le, corrigez-le, puis enregistrez.');
        }
    }

    public function choisirEleve(int $inscriptionId): void
    {
        $this->resetErrorBag();
        $this->eleveId = $inscriptionId;
        $decision = DecisionConseil::query()->where('conseil_classe_id', $this->conseilId)->where('inscription_id', $inscriptionId)->first();
        $this->observation = (string) $decision?->observation_conseil;
        $this->moyenne = str_replace('.', ',', (string) $decision?->moyenne_retenue);
        $this->motifMoyenne = (string) $decision?->motif_moyenne;
        $this->appreciation = '';
        $this->mesure = ['mesure_conseil_id' => '', 'motif' => '', 'recommandation' => '', 'visible_parents' => true];
    }

    public function decider(string $champ, string $valeur, SeancesConseil $seances): void
    {
        $this->executer(fn () => $seances->decider($this->conseil(), $this->eleve(), $champ, $valeur, $this->auteur()));
    }

    public function enregistrerMoyenne(SeancesConseil $seances): void
    {
        if ($this->executer(fn () => $seances->retenirMoyenne($this->conseil(), $this->eleve(), $this->moyenne, $this->motifMoyenne, $this->auteur()))) {
            $this->choisirEleve((int) $this->eleveId);
            $this->dispatch('notifier', message: $this->moyenne === '' ? 'La moyenne calculée s’applique.' : 'Moyenne retenue : '.$this->moyenne.'. Le rang et les propositions sont recalculés.');
        }
    }

    public function enregistrerObservation(SeancesConseil $seances): void
    {
        if ($this->executer(fn () => $seances->decider($this->conseil(), $this->eleve(), 'observation_conseil', $this->observation, $this->auteur()))) {
            $this->dispatch('notifier', message: 'Observation confidentielle enregistrée.');
        }
    }

    public function enregistrerAppreciation(SeancesConseil $seances): void
    {
        if ($this->executer(fn () => $seances->decider($this->conseil(), $this->eleve(), 'appreciation', $this->appreciation, $this->auteur()))) {
            $this->appreciation = '';
            $this->dispatch('notifier', message: 'Appréciation générale enregistrée.');
        }
    }

    public function retenirProposition(SeancesConseil $seances): void
    {
        $this->executer(fn () => $seances->retenirPropositions($this->conseil(), $this->eleve(), $this->auteur()));
    }

    public function examinerClasse(SeancesConseil $seances): void
    {
        $compte = [];
        if ($this->executer(function () use ($seances, &$compte) {
            $compte = $seances->examinerClasse($this->conseil(), $this->auteur());
        })) {
            $this->dispatch('notifier', message: 'Classe examinée d’après les moyennes. Cliquez sur un élève pour modifier.'
                .($compte['sans_moyenne'] > 0 ? ' Sans moyenne, donc sans appréciation ni distinction : '.$compte['sans_moyenne'].' élève(s).' : ''));
        }
    }

    public function ajouterMesure(SeancesConseil $seances): void
    {
        if ($this->executer(fn () => $seances->ajouterMesure($this->conseil(), $this->eleve(), $this->mesure, $this->auteur()))) {
            $this->mesure = ['mesure_conseil_id' => '', 'motif' => '', 'recommandation' => '', 'visible_parents' => true];
        }
    }

    public function updatedMesureMesureConseilId(SeancesConseil $seances): void
    {
        $choix = $seances->catalogue()->firstWhere('id', (int) ($this->mesure['mesure_conseil_id'] ?? 0));
        $this->mesure['visible_parents'] = $choix->visible_parents ?? true;
    }

    public function retirerMesure(int $id, SeancesConseil $seances): void
    {
        $ligne = MesureEleveConseil::query()->where('conseil_classe_id', $this->conseilId)->findOrFail($id);
        $this->executer(fn () => $seances->retirerMesure($ligne, $this->auteur()));
    }

    public function examineSuivant(SeancesConseil $seances, PreparationConseils $preparation): void
    {
        // Second clic d'un double clic sur le dernier élève : le panneau se ferme déjà (D-31).
        if ($this->eleveId === null) {
            return;
        }
        if (! $this->executer(fn () => $seances->examiner($this->conseil(), $this->eleve(), $this->auteur()))) {
            return;
        }
        $ids = collect($preparation->synthese($this->conseil())['resultats']['eleves'])->map(fn (array $l) => $l['inscription']->id)->values();
        $suivant = $ids->get($ids->search($this->eleveId) + 1);
        $suivant === null ? $this->eleveId = null : $this->choisirEleve($suivant);
    }

    public function cloturer(SeancesConseil $seances): void
    {
        $compte = [];
        if ($this->executer(function () use ($seances, &$compte) {
            $compte = $seances->cloturer($this->conseil(), $this->auteur());
        })) {
            $this->dispatch('notifier', message: 'Séance close : décisions arrêtées. Génération de '.$compte['a_generer'].' bulletin(s) en cours. Le procès-verbal attend la validation du président.');
        }
    }

    /** Après la génération lancée par l'écran (GenerateurBulletins) : la progression s'affiche aussitôt. */
    #[On('bulletins-avancent')]
    public function actualiser(): void {}

    // ── Procès-verbal (CC-4) ──────────────────────────────────

    public function soumettrePv(ProcesVerbaux $pv, SeancesConseil $seances): void
    {
        $conseil = $this->conseil();
        if ($pv->estRedigeable($conseil) && $seances->peutRediger($conseil, $this->auteur()) && trim((string) $conseil->bilan_general) === '') {
            $this->aller(2, $seances);
            $this->bilanManquant = true;
            $this->dispatch('notifier', ton: 'erreur', message: 'Il manque le bilan général de la classe : écrivez-le ici, puis enregistrez.');

            return;
        }
        if ($this->executer(fn () => $pv->soumettre($this->conseil(), $this->auteur()))) {
            $this->dispatch('notifier', message: 'Procès-verbal soumis au président.');
        }
    }

    public function renvoyerPv(ProcesVerbaux $pv): void
    {
        if ($this->executer(fn () => $pv->renvoyer($this->conseil(), $this->motifRetour, $this->auteur()))) {
            $this->motifRetour = '';
            $this->dispatch('notifier', message: 'Procès-verbal renvoyé au secrétaire de séance.');
        }
    }

    public function validerPv(ProcesVerbaux $pv): void
    {
        if ($this->executer(fn () => $pv->valider($this->conseil(), $this->auteur()))) {
            $this->dispatch('notifier', message: 'Procès-verbal validé : les bulletins peuvent être publiés.');
        }
    }

    public function archiverPv(ProcesVerbaux $pv): void
    {
        if ($this->executer(fn () => $pv->archiver($this->conseil(), $this->auteur()))) {
            $this->dispatch('notifier', message: 'Conseil archivé.');
        }
    }

    public function ouvrirCorrection(): void
    {
        $this->resetErrorBag();
        $this->correction = ['motif' => '', 'textes' => $this->textesDe($this->conseil())];
        $this->correctionOuverte = true;
    }

    public function corrigerPv(ProcesVerbaux $pv): void
    {
        $version = 0;
        if ($this->executer(function () use ($pv, &$version) {
            $version = $pv->corriger($this->conseil(), $this->correction['textes'], $this->correction['motif'], $this->auteur());
        })) {
            $this->correctionOuverte = false;
            $this->chargerTextes($this->conseil());
            $this->dispatch('notifier', message: "Correction enregistrée : procès-verbal en version $version.");
        }
    }

    public function telechargerFiche(ImportConseil $import): StreamedResponse
    {
        $conseil = $this->conseil();
        $contenu = $import->modele($conseil);

        return response()->streamDownload(fn () => print ($contenu), Str::slug('conseil '.$conseil->classe->nom.' '.$conseil->periode->libelle).'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function analyserFiche(ImportConseil $import): void
    {
        $this->validate(['fichier' => ['required', 'file', 'extensions:xlsx', 'max:5120']], attributes: ['fichier' => 'fichier Excel']);
        try {
            $this->apercu = $import->analyser($this->conseil(), $this->fichier->getRealPath());
        } catch (RegleMetierException $erreur) {
            $this->addError('fichier', $erreur->getMessage());

            return;
        }
        $this->fichier = null;
    }

    public function importerFiche(ImportConseil $import): void
    {
        if ($this->apercu === null) {
            return;
        }
        $nombre = 0;
        if ($this->executer(function () use ($import, &$nombre) {
            $nombre = $import->importer($this->conseil(), $this->apercu, $this->auteur());
        })) {
            $this->apercu = null;
            $this->dispatch('notifier', message: "Décisions enregistrées pour $nombre élève(s), notés « examinés ».");
        }
    }

    public function annulerImport(): void
    {
        $this->apercu = null;
        $this->fichier = null;
        $this->resetErrorBag('fichier');
    }

    public function fermerPanneau(): void
    {
        $this->eleveId = null;
        $this->correctionOuverte = false;
    }

    private function executer(callable $action): bool
    {
        $this->resetErrorBag();
        try {
            $action();
        } catch (RegleMetierException $erreur) {
            $this->addError('seance', $erreur->getMessage());
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return false;
        }

        return true;
    }

    private function chargerTextes(ConseilClasse $conseil): void
    {
        $this->textes = $this->textesDe($conseil);
        $this->correction['textes'] = $this->textes;
    }

    /** @return array<string, string> */
    private function textesDe(ConseilClasse $conseil): array
    {
        $textes = [];
        foreach (array_merge(...array_values(SeancesConseil::TEXTES)) as $champ) {
            $textes[$champ] = (string) $conseil->getAttribute($champ);
        }

        return $textes;
    }

    private function conseil(): ConseilClasse
    {
        return ConseilClasse::query()->with(['classe.niveau', 'periode'])->findOrFail($this->conseilId);
    }

    private function eleve(): Inscription
    {
        return Inscription::query()->findOrFail((int) $this->eleveId);
    }

    private function auteur(): User
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }

        return $utilisateur;
    }

    public function render(SeancesConseil $seances, PreparationConseils $preparation, ProcesVerbaux $pv, GenerationBulletins $generation)
    {
        $conseil = $this->conseil();
        $utilisateur = $this->auteur();
        $synthese = in_array($this->etape, [2, 3], true) ? $preparation->synthese($conseil) : null;

        return view('livewire.evaluations.seance-conseil', [
            'conseil' => $conseil,
            'etapes' => SeancesConseil::ETAPES,
            'enCours' => $conseil->statut === StatutConseil::EnCours,
            'close' => ! $conseil->statut->estModifiable(),
            'peutTenir' => $seances->peutTenir($utilisateur),
            'peutRediger' => $seances->peutRediger($conseil, $utilisateur),
            'peutValider' => $pv->peutValider($utilisateur),
            'redigeable' => $pv->estRedigeable($conseil),
            // Textes modifiables : pendant la séance, puis pendant la rédaction du procès-verbal.
            'editable' => ($conseil->statut === StatutConseil::EnCours || $pv->estRedigeable($conseil)) && $seances->peutRediger($conseil, $utilisateur),
            'membres' => $this->etape === 1 ? $conseil->membres()->with(['personnel', 'inscription.eleve', 'tuteur', 'matiere'])->get()->sortBy(fn (MembreConseil $m) => $m->qualite->rang())->values() : collect(),
            'synthese' => $synthese,
            'suivi' => $this->etape === 2 ? $preparation->suiviContributions($conseil) : [],
            'decisions' => $this->etape === 3 ? DecisionConseil::query()->where('conseil_classe_id', $conseil->id)->get()->keyBy('inscription_id') : collect(),
            'fiche' => $this->etape === 3 && $this->eleveId !== null && $synthese !== null ? $preparation->fiche($conseil, $this->eleveId, $synthese) : null,
            'mesuresEleve' => $this->etape === 3 && $this->eleveId !== null ? $seances->mesures($conseil, $this->eleveId) : collect(),
            'catalogue' => $this->etape === 3 ? $seances->catalogue() : collect(),
            'bilan' => $this->etape === 5 ? $seances->bilan($conseil) : null,
            // 22/12/2026 : séance close, l'écran lance la génération des bulletins et la suit.
            'generation' => ! $conseil->statut->estModifiable() ? $generation->suivi($conseil) : null,
            'peutGenerer' => $generation->peutGenerer($utilisateur),
            'distinctions' => Distinction::cases(),
            'sanctions' => Sanction::cases(),
        ])->title('Séance · '.$conseil->classe->nom.' · '.$conseil->periode->libelle);
    }
}
