<?php

namespace App\Livewire\EmploisDuTemps;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\EmploisDuTemps\Modeles\EmploiDuTemps;
use App\Domaine\EmploisDuTemps\Modeles\Generation;
use App\Domaine\EmploisDuTemps\Services\ConstructeurProbleme;
use App\Domaine\EmploisDuTemps\Services\Generations;
use App\Domaine\EmploisDuTemps\Services\Publication;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\SurveillanceTaches;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Onglet « Génération automatique » (§ 5.1, lots EDT-C et EDT-D) : cinq étapes — préparation et
 * diagnostic, génération, vérification, publication, historique. Droit `emplois-du-temps.gerer`.
 * L'écran n'écrit jamais : il appelle les services Generations et Publication.
 */
class Calcul extends Component
{
    public const ETAPES = [
        'preparation' => '1. Préparation',
        'generation' => '2. Génération',
        'verification' => '3. Vérification',
        'publication' => '4. Publication',
        'historique' => '5. Historique',
    ];

    public const REGLES = [
        'C1' => 'Pas de trou dans la demi-journée d’une classe',
        'C2' => 'Une matière n’est pas vue deux fois le même jour, sauf en bloc',
        'C3' => 'Les séances d’une matière sont réparties sur la semaine',
        'C4' => 'Peu de trous pour les enseignants ; « à éviter » respecté',
        'C5' => 'Journée de 6 h au plus, classe et enseignant',
        'C6' => 'Moment préféré des matières (le matin, l’après-midi…)',
        'C7' => 'Matières à fort coefficient plutôt le matin',
        'C8' => 'Modification exceptionnelle : garder les places actuelles',
        'C9' => 'EPS aux heures fraîches : fin d’après-midi, puis tôt le matin',
    ];

    public const IMPORTANCES = [9 => 'Très importante', 3 => 'Importante', 1 => 'Peu importante'];

    #[Url(as: 'etape', except: 'preparation')]
    public string $etape = 'preparation';

    /** @var array<string, mixed> */
    public array $reglages = [];

    /** @var list<int|string> */
    public array $classesCochees = [];

    #[Locked]
    public ?int $generationId = null;

    public ?int $brouillonId = null;

    public string $motifPublication = '';

    public function mount(): void
    {
        $this->authorize('emplois-du-temps.gerer');
        if (! array_key_exists($this->etape, self::ETAPES)) {
            $this->etape = 'preparation';
        }
        $this->reglages = [
            'type' => Generation::GLOBALE, 'valide_du' => '', 'garder_epingles' => true, 'ecarter_bloquees' => false,
            'duree_minutes' => (int) config('talensys.edt.duree_minutes', 5), 'motif' => '', 'motif_detail' => '',
            'poids' => ConstructeurProbleme::POIDS_DEFAUT,
        ];
        $derniere = $this->generations()->first();
        $this->generationId = $derniere?->id;
        $this->brouillonId = $derniere?->emploi_produit_id;
    }

    public function lancer(Generations $service): void
    {
        $this->authorize('emplois-du-temps.gerer');
        $donnees = $this->reglages + ['classes' => array_map('intval', $this->classesCochees)];
        $this->executer(function () use ($service, $donnees) {
            $generation = $service->lancer($donnees, app(EntiteCourante::class)->pourSaisie(), $this->auteur());
            $this->generationId = $generation->id;
            $this->etape = 'generation';
        }, 'Calcul lancé.');
    }

    /** « Autre proposition » : mêmes réglages, autre graine. */
    public function autreProposition(Generations $service): void
    {
        $this->authorize('emplois-du-temps.gerer');
        $precedente = $this->generation() ?? abort(404);
        $this->executer(function () use ($service, $precedente) {
            if ($precedente->statut === Generation::TERMINEE) {
                $service->abandonner($precedente, $this->auteur());
            }
            $generation = $service->lancer($this->donneesDe($precedente), $this->entite(), $this->auteur());
            $this->generationId = $generation->id;
        }, 'Nouvelle proposition en calcul.');
    }

    /** « Recalculer en gardant les corrections » : nouveau brouillon, les cours épinglés du brouillon actuel restent en place. */
    public function recalculer(Generations $service): void
    {
        $this->authorize('emplois-du-temps.gerer');
        $precedente = $this->generation() ?? abort(404);
        $this->executer(function () use ($service, $precedente) {
            $donnees = $this->donneesDe($precedente);
            if ($precedente->type === Generation::GLOBALE) {
                $donnees['base_id'] = $precedente->emploi_produit_id;
            }
            $donnees['garder_epingles'] = true;
            $generation = $service->lancer($donnees, $this->entite(), $this->auteur());
            $this->generationId = $generation->id;
            $this->etape = 'generation';
        }, 'Recalcul lancé : un nouveau brouillon sera produit, l’actuel reste intact.');
    }

    public function arreter(Generations $service): void
    {
        $this->authorize('emplois-du-temps.gerer');
        $this->executer(fn () => $service->arreter($this->generation() ?? abort(404), $this->auteur()), 'Arrêt demandé : le meilleur résultat trouvé est gardé.');
    }

    public function abandonner(Generations $service): void
    {
        $this->authorize('emplois-du-temps.gerer');
        $this->executer(function () use ($service) {
            $service->abandonner($this->generation() ?? abort(404), $this->auteur());
            $this->brouillonId = null;
        }, 'Génération abandonnée : le brouillon est supprimé, la génération reste au journal.');
    }

    /** @param  bool  $demain  la date d'effet annoncée (demain) a été confirmée dans la fenêtre */
    public function publier(Publication $service, bool $demain = false): void
    {
        $this->authorize('emplois-du-temps.gerer');
        $brouillon = $this->brouillon() ?? abort(404);
        $this->executer(function () use ($service, $brouillon, $demain) {
            $service->publier($brouillon, $this->auteur(), $this->motifPublication, $demain);
            $this->motifPublication = '';
            $this->etape = 'historique';
        }, 'Emploi du temps publié : les enseignants concernés sont prévenus.');
    }

    public function voirRapport(int $id): void
    {
        $this->authorize('emplois-du-temps.gerer');
        $generation = $this->generations()->findOrFail($id);
        $this->generationId = $generation->id;
        $this->brouillonId = $generation->emploi_produit_id;
        $this->etape = 'verification';
    }

    /** Rafraîchissement par wire:poll pendant le calcul, et après chaque tranche demandée par l'écran (Calculateur). */
    #[On('edt-calcul-avance')]
    public function verifierAvancement(): void {}

    public function render(Generations $generations, Publication $publication)
    {
        $annee = AnneeScolaire::active();
        $generation = $this->generation();
        $brouillon = $this->brouillon();
        $brouillons = EmploiDuTemps::query()->where('annee_scolaire_id', $annee->id ?? 0)->whereNull('publie_le')->orderByDesc('id')->get();
        $classes = Classe::query()->where('annee_scolaire_id', $annee->id ?? 0)->enService()->with('niveau')->get()
            ->sortBy(fn (Classe $c) => [$c->niveau->ordre, $c->nom])->values();

        return view('livewire.emplois-du-temps.calcul', [
            'etapes' => self::ETAPES,
            'regles' => self::REGLES,
            'importances' => self::IMPORTANCES,
            'motifs' => Generation::MOTIFS,
            'annee' => $annee,
            'generation' => $generation,
            'estimation' => $generation?->estEnCours() ? $this->estimation($generation) : null,
            // Un ouvrier de file d'attente tourne (tâche planifiée) : le calcul continue écran fermé.
            'serveurCalcule' => $generation?->estEnCours() && $this->ouvrierActif(),
            'classes' => $classes,
            'nomsClasses' => $classes->pluck('nom', 'id')->all(),
            'suggestions' => $this->etape === 'generation' && ($this->reglages['type'] ?? '') === Generation::EXCEPTIONNELLE
                ? $generations->classesSuggerees($this->entite(), $this->dateSaisie()) : [],
            'brouillon' => $brouillon,
            'brouillons' => $brouillons,
            'apercu' => $this->etape === 'publication' && $brouillon !== null ? $publication->apercu($brouillon, $this->auteur()) : null,
            'dateEffet' => $this->etape === 'publication' && $brouillon !== null ? $publication->dateEffective($brouillon) : null,
            'historique' => $this->etape === 'historique' ? $this->generations()->with(['auteur', 'emploiProduit'])->limit(30)->get() : collect(),
            'publications' => $this->etape === 'historique' ? DB::table('journal_audit')->where('sujet_type', 'emploi_du_temps')
                ->whereIn('action', ['edt_publication', 'edt_cloture', 'edt_confirmation'])->where('entite_id', $this->entite())
                ->orderByDesc('cree_le')->limit(30)->get() : collect(),
        ]);
    }

    /**
     * Heure de fin estimée : temps écoulé rapporté à la progression (§ 2.6, l'attente réelle compte).
     */
    private function estimation(Generation $generation): ?string
    {
        if ($generation->progression <= 0 || $generation->demarree_le === null) {
            return null;
        }
        $ecoule = $generation->demarree_le->diffInSeconds(now());
        $reste = (int) ($ecoule * (100 - $generation->progression) / $generation->progression);

        return now()->addSeconds($reste)->format('H \h i');
    }

    /** Un ouvrier traite la file (battement récent) ; en mode « sync », aucun : rien ne tourne hors de l'écran. */
    private function ouvrierActif(): bool
    {
        $releve = app(SurveillanceTaches::class)->releve();

        return ! $releve['synchrone'] && ! $releve['file_arretee'];
    }

    /** @return array<string, mixed> */
    private function donneesDe(Generation $generation): array
    {
        return [
            'type' => $generation->type, 'valide_du' => $generation->valide_du->toDateString(), 'classes' => $generation->classes,
            'ecarter_bloquees' => $generation->classes_ecartees !== null, 'motif' => $generation->motif, 'motif_detail' => $generation->motif_detail,
            'poids' => $generation->reglages['poids'] ?? [], 'garder_epingles' => $generation->reglages['garder_epingles'] ?? true,
            'duree_minutes' => $generation->reglages['duree_minutes'] ?? 5,
        ];
    }

    private function dateSaisie(): ?CarbonImmutable
    {
        $saisie = (string) ($this->reglages['valide_du'] ?? '');

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $saisie) === 1 ? CarbonImmutable::parse($saisie) : null;
    }

    /** @return Builder<Generation> */
    private function generations()
    {
        return Generation::query()->where('entite_id', $this->entite())->orderByDesc('id');
    }

    private function generation(): ?Generation
    {
        return $this->generationId !== null ? $this->generations()->find($this->generationId) : null;
    }

    private function brouillon(): ?EmploiDuTemps
    {
        $id = $this->brouillonId ?? $this->generation()?->emploi_produit_id;

        return $id !== null ? EmploiDuTemps::query()->whereNull('publie_le')->find($id) : null;
    }

    private function executer(callable $action, string $succes): void
    {
        try {
            $action();
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->brouillonId = $this->generation()->emploi_produit_id ?? $this->brouillonId;
        $this->dispatch('notifier', message: $succes);
    }

    private function entite(): int
    {
        return app(EntiteCourante::class)->principale() ?? 0;
    }

    private function auteur(): User
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }

        return $utilisateur;
    }
}
