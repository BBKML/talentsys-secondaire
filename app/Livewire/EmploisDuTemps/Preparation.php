<?php

namespace App\Livewire\EmploisDuTemps;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\EmploisDuTemps\Enums\MomentPrefere;
use App\Domaine\EmploisDuTemps\Enums\NiveauIndisponibilite;
use App\Domaine\EmploisDuTemps\Enums\SourceVolume;
use App\Domaine\EmploisDuTemps\Modeles\CoursPlanifie;
use App\Domaine\EmploisDuTemps\Modeles\IndisponibilitePersonnel;
use App\Domaine\EmploisDuTemps\Services\Diagnostic;
use App\Domaine\EmploisDuTemps\Services\Preparation as ServicePreparation;
use App\Domaine\Pedagogie\Enums\NatureMatiere;
use App\Domaine\Pedagogie\Enums\RythmeClasse;
use App\Domaine\Pedagogie\Enums\TypeSalle;
use App\Domaine\Pedagogie\Modeles\Affectation;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Pedagogie\Modeles\Programme;
use App\Domaine\Pedagogie\Modeles\Salle;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Onglet « Génération automatique », étape Préparation (§ 5.1, lot EDT-A) : la liste d'état et le
 * diagnostic, puis les réglages du censeur (P2) : volumes à valider, règles des matières, salles,
 * rythme des classes, indisponibilités. Droit `emplois-du-temps.gerer`.
 */
class Preparation extends Component
{
    public const SECTIONS = [
        'etat' => 'État de préparation',
        'volumes' => 'Volumes horaires',
        'matieres' => 'Règles des matières',
        'salles' => 'Salles',
        'classes' => 'Rythme des classes',
        'indisponibilites' => 'Indisponibilités',
    ];

    #[Url(as: 'prep', except: 'etat')]
    public string $section = 'etat';

    /** null | matiere | salle | indisponibilite */
    public ?string $panneau = null;

    /** @var list<string> clés « p-12 » (ligne du programme) ou « a-34 » (affectation) */
    public array $coches = [];

    public string $source = '';

    public string $precision = '';

    public bool $seulementAValider = true;

    /** @var array<string, mixed> */
    public array $regles = [];

    #[Locked]
    public ?int $matiereId = null;

    /** @var array<string, mixed> */
    public array $salle = [];

    #[Locked]
    public ?int $salleId = null;

    /** @var array<string, mixed> */
    public array $indisponibilite = [];

    #[Locked]
    public ?int $indisponibiliteId = null;

    public function mount(): void
    {
        $this->authorize('emplois-du-temps.gerer');
        if (! array_key_exists($this->section, self::SECTIONS)) {
            $this->section = 'etat';
        }
    }

    public function updatedSection(): void
    {
        if (! array_key_exists($this->section, self::SECTIONS)) {
            $this->section = 'etat';
        }
        $this->panneau = null;
        $this->coches = [];
    }

    // ── Volumes ───────────────────────────────────────────────

    public function validerVolumes(ServicePreparation $service): void
    {
        $this->authorize('emplois-du-temps.gerer');
        $this->resetErrorBag();
        $programmes = [];
        $affectations = [];
        foreach ($this->coches as $cle) {
            [$type, $id] = array_pad(explode('-', (string) $cle, 2), 2, '0');
            if ($type === 'p') {
                $programmes[] = (int) $id;
            } elseif ($type === 'a') {
                $affectations[] = (int) $id;
            }
        }
        try {
            $nombre = $service->validerVolumes($programmes, $affectations, $this->source ?: null, $this->precision, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('volumes', $erreur->getMessage());

            return;
        }
        $this->coches = [];
        $this->dispatch('notifier', message: $nombre.' volume(s) validé(s).');
    }

    // ── Règles des matières ───────────────────────────────────

    public function editerMatiere(int $id): void
    {
        $this->authorize('emplois-du-temps.gerer');
        $this->resetErrorBag();
        $ligne = Programme::query()->where('annee_scolaire_id', $this->annee()->id)->where('matiere_id', $id)->orderBy('id')->firstOrFail();
        $this->matiereId = $id;
        $decoupage = $ligne->decoupage;
        $this->regles = [
            'decoupage' => $decoupage === null || isset(ServicePreparation::DECOUPAGES[$decoupage]) ? ($decoupage ?? '') : 'precis',
            'precis' => $decoupage !== null && ! isset(ServicePreparation::DECOUPAGES[$decoupage]) ? $decoupage : '',
            'heures_max_jour' => $ligne->heures_max_jour ?? '',
            'type_salle' => $ligne->type_salle ?? '', 'moment_prefere' => $ligne->moment_prefere ?? '',
        ];
        $this->panneau = 'matiere';
    }

    public function appliquerProposition(): void
    {
        $this->authorize('emplois-du-temps.gerer');
        $code = Matiere::query()->whereKey($this->matiereId)->value('code');
        $proposition = ServicePreparation::PROPOSITIONS[$code] ?? null;
        if ($proposition !== null) {
            $this->regles = ['decoupage' => $proposition['decoupage'], 'precis' => '', 'heures_max_jour' => $this->regles['heures_max_jour'] ?? '',
                'type_salle' => $proposition['type_salle'], 'moment_prefere' => $this->regles['moment_prefere'] ?? ''];
        }
    }

    public function enregistrerMatiere(ServicePreparation $service): void
    {
        $this->authorize('emplois-du-temps.gerer');
        $this->resetErrorBag();
        $regles = $this->regles;
        $regles['decoupage'] = ($regles['decoupage'] ?? '') === 'precis' ? ($regles['precis'] ?? '') : ($regles['decoupage'] ?? '');
        if (($this->regles['decoupage'] ?? '') === 'precis' && trim((string) $regles['decoupage']) === '') {
            $this->addError('matiere', 'Écrivez le découpage précis (par exemple 2+2+1).');

            return;
        }
        try {
            $nombre = $service->reglerMatiere($this->annee(), (int) $this->matiereId, $regles, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('matiere', $erreur->getMessage());

            return;
        }
        $this->panneau = null;
        $this->dispatch('notifier', message: 'Règles appliquées à '.$nombre.' ligne(s) du programme.');
    }

    // ── Salles ────────────────────────────────────────────────

    public function editerSalle(int $id): void
    {
        $this->authorize('emplois-du-temps.gerer');
        $this->resetErrorBag();
        $salle = Salle::query()->findOrFail($id);
        $this->salleId = $salle->id;
        $this->salle = ['type' => TypeSalle::tryFrom((string) $salle->type)->value ?? '', 'classes_simultanees' => $salle->classes_simultanees];
        $this->panneau = 'salle';
    }

    public function enregistrerSalle(ServicePreparation $service): void
    {
        $this->authorize('emplois-du-temps.gerer');
        $this->resetErrorBag();
        try {
            $service->reglerSalle(Salle::query()->findOrFail($this->salleId), (string) ($this->salle['type'] ?? ''), (int) ($this->salle['classes_simultanees'] ?? 0), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('salle', $erreur->getMessage());

            return;
        }
        $this->panneau = null;
        $this->dispatch('notifier', message: 'Salle enregistrée.');
    }

    // ── Rythme des classes ────────────────────────────────────

    public function reglerRythme(int $classeId, string $rythme, ServicePreparation $service): void
    {
        $this->authorize('emplois-du-temps.gerer');
        try {
            $service->reglerRythme(Classe::query()->findOrFail($classeId), $rythme, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: 'Rythme enregistré.');
    }

    // ── Indisponibilités ──────────────────────────────────────

    public function editerIndisponibilite(?int $id = null): void
    {
        $this->authorize('emplois-du-temps.gerer');
        $this->resetErrorBag();
        $existante = $id ? IndisponibilitePersonnel::query()->findOrFail($id) : null;
        $this->indisponibiliteId = $existante?->id;
        $this->indisponibilite = [
            'personnel_id' => $existante->personnel_id ?? '', 'jour' => $existante->jour ?? 1,
            'heure_debut' => $existante ? substr($existante->heure_debut, 0, 5) : '', 'heure_fin' => $existante ? substr($existante->heure_fin, 0, 5) : '',
            'niveau' => $existante?->niveau->value ?? NiveauIndisponibilite::Impossible->value, 'motif' => $existante->motif ?? '',
        ];
        $this->panneau = 'indisponibilite';
    }

    public function enregistrerIndisponibilite(ServicePreparation $service): void
    {
        $this->authorize('emplois-du-temps.gerer');
        $this->resetErrorBag();
        try {
            $service->enregistrerIndisponibilite($this->indisponibilite, $this->auteur(),
                $this->indisponibiliteId ? IndisponibilitePersonnel::query()->findOrFail($this->indisponibiliteId) : null);
        } catch (RegleMetierException $erreur) {
            $this->addError('indisponibilite', $erreur->getMessage());

            return;
        }
        $this->panneau = null;
        $this->dispatch('notifier', message: 'Indisponibilité enregistrée.');
    }

    public function supprimerIndisponibilite(ServicePreparation $service): void
    {
        $this->authorize('emplois-du-temps.gerer');
        try {
            $service->supprimerIndisponibilite(IndisponibilitePersonnel::query()->findOrFail($this->indisponibiliteId), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->panneau = null;
        $this->dispatch('notifier', message: 'Indisponibilité supprimée.');
    }

    public function fermerPanneau(): void
    {
        $this->panneau = null;
    }

    private function annee(): AnneeScolaire
    {
        return AnneeScolaire::active() ?? abort(404);
    }

    private function auteur(): User
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }

        return $utilisateur;
    }

    public function render(Diagnostic $diagnostic, EntiteCourante $entite)
    {
        $this->authorize('emplois-du-temps.gerer');
        $annee = AnneeScolaire::active();
        $anneeId = $annee->id ?? 0;
        $donnees = ['annee' => $annee];

        switch ($this->section) {
            case 'etat':
                $donnees['resultat'] = $diagnostic->analyser((int) $entite->principale());
                $donnees['nomsClasses'] = Classe::query()->whereKey(array_keys($donnees['resultat']['classes_bloquees']))->pluck('nom', 'id');
                break;
            case 'volumes':
                $donnees['lignes'] = Programme::query()->with(['matiere', 'option'])->where('programmes.annee_scolaire_id', $anneeId)->whereNotNull('programmes.volume_horaire')
                    ->whereHas('matiere', fn ($q) => $q->where('nature', '!=', NatureMatiere::Conduite->value))
                    ->when($this->seulementAValider, fn ($q) => $q->where('programmes.volume_statut', Programme::VOLUME_A_VALIDER))
                    ->join('niveaux', 'niveaux.id', '=', 'programmes.niveau_id')->leftJoin('series', 'series.id', '=', 'programmes.serie_id')
                    ->select('programmes.*', 'niveaux.libelle as niveau_libelle', 'niveaux.ordre as niveau_ordre', 'series.code as serie_code')
                    ->orderBy('niveaux.ordre')->orderBy('series.code')->get();
                $donnees['propres'] = Affectation::query()->with(['matiere', 'classe'])->where('annee_scolaire_id', $anneeId)->whereNotNull('volume_horaire')
                    ->where('est_remplacement', false)->whereNull('date_fin')
                    ->when($this->seulementAValider, fn ($q) => $q->where('volume_statut', Affectation::VOLUME_A_VALIDER))->get();
                $donnees['sources'] = SourceVolume::cases();
                break;
            case 'matieres':
                $donnees['matieres'] = Programme::query()->with('matiere')->where('annee_scolaire_id', $anneeId)->get()
                    ->filter(fn (Programme $p) => $p->matiere->nature !== NatureMatiere::Conduite)
                    ->groupBy('matiere_id')->map(fn ($lignes) => ['matiere' => $lignes->first()->matiere, 'lignes' => $lignes])
                    ->sortBy(fn (array $m) => [$m['matiere']->ordre_bulletin, $m['matiere']->libelle])->values();
                break;
            case 'salles':
                $donnees['salles'] = Salle::query()->orderBy('nom')->get();
                break;
            case 'classes':
                $donnees['classes'] = Classe::query()->with(['niveau', 'salle'])->enService()->where('annee_scolaire_id', $anneeId)->get()
                    ->sortBy(fn (Classe $c) => [$c->niveau->ordre, $c->nom])->values();
                break;
            case 'indisponibilites':
                $donnees['indisponibilites'] = IndisponibilitePersonnel::query()->with('personnel')->where('annee_scolaire_id', $anneeId)
                    ->whereIn('personnel_id', Personnel::query()->deLEntiteCourante()->select('id'))
                    ->orderBy('personnel_id')->orderBy('jour')->orderBy('heure_debut')->get();
                break;
        }
        if ($this->panneau === 'indisponibilite') {
            $donnees['personnels'] = Personnel::query()->deLEntiteCourante()->where('actif', true)->orderBy('nom')->orderBy('prenoms')->get();
        }
        if ($this->panneau === 'matiere') {
            $donnees['matiereEnCours'] = Matiere::query()->find($this->matiereId);
        }

        return view('livewire.emplois-du-temps.preparation', $donnees + [
            'sections' => self::SECTIONS,
            'typesSalle' => TypeSalle::choix(),
            'rythmes' => RythmeClasse::cases(),
            'moments' => MomentPrefere::cases(),
            'niveaux' => NiveauIndisponibilite::cases(),
            'decoupages' => ServicePreparation::DECOUPAGES,
            'jours' => array_slice(CoursPlanifie::JOURS, 0, 5, true),
        ]);
    }
}
