<?php

namespace App\Livewire\Parametres;

use App\Domaine\Evaluations\Enums\CategorieMesure;
use App\Domaine\Evaluations\Modeles\BanqueAppreciation;
use App\Domaine\Evaluations\Modeles\MesureConseil;
use App\Domaine\Evaluations\Modeles\TypeEvaluation;
use App\Domaine\Evaluations\Services\Appreciations;
use App\Domaine\Evaluations\Services\ReglagesEvaluations;
use App\Domaine\Evaluations\Services\SeancesConseil;
use App\Domaine\Evaluations\Services\TypesEvaluation;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Support\Nombre;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Paramètres des évaluations : types et poids (EVA-01), pas de saisie (EVA-04), calcul
 * des moyennes, conseil et bulletin (§6, EVA-10), banque d'appréciations (EVA-08).
 */
#[Title('Paramètres des évaluations')]
class Evaluations extends Component
{
    public string $pas = '0.25';

    public string $methode = 'par_type';

    public string $absence = 'zero';

    public string $decimales = '2';

    public string $arrondi = 'defaut';

    public string $generale = 'imprimees';

    public string $seuil = '50';

    public string $facultative = 'bonus';

    public string $tableauHonneur = '12';

    public string $encouragements = '14';

    public string $felicitations = '16';

    public string $avertissement = '8,5';

    public string $blame = '7';

    public bool $rangMatiere = true;

    public bool $professeurs = true;

    public string $pied = '';

    public string $annuelle = 'periodes';

    public string $admission = '10';

    public string $exclusion = '8,5';

    public string $redoublements = '1';

    public bool $retenue = false;

    /** @var array{libelle?: string, categorie?: string, visible_parents?: bool, actif?: bool} */
    public array $mesure = [];

    /** null, « type », « phrase » ou « mesure » */
    public ?string $panneau = null;

    #[Locked]
    public ?int $editeId = null;

    /** @var array{libelle?: string, poids_defaut?: string, actif?: bool} */
    public array $champs = [];

    /** @var array{texte?: string, portee?: string, moyenne_min?: string, moyenne_max?: string, actif?: bool} */
    public array $phrase = [];

    public function mount(ReglagesEvaluations $reglages, EntiteCourante $entite): void
    {
        $this->authorize('evaluations.parametrer');
        $valeurs = $reglages->lire($entite->pourSaisie());
        [$this->pas, $this->methode, $this->absence, $this->decimales, $this->seuil, $this->facultative] =
            [$valeurs['pas'], $valeurs['methode'], $valeurs['absence'], $valeurs['decimales'], $valeurs['seuil'], $valeurs['facultative']];
        [$this->arrondi, $this->generale] = [$valeurs['arrondi'], $valeurs['generale']];
        [$this->tableauHonneur, $this->encouragements, $this->felicitations, $this->avertissement, $this->blame] =
            [$valeurs['tableau_honneur'], $valeurs['encouragements'], $valeurs['felicitations'], $valeurs['avertissement'], $valeurs['blame']];
        [$this->rangMatiere, $this->professeurs, $this->pied] = [$valeurs['rang_matiere'], $valeurs['professeurs'], $valeurs['pied']];
        [$this->annuelle, $this->admission, $this->exclusion, $this->redoublements, $this->retenue] =
            [$valeurs['annuelle'], $valeurs['admission'], $valeurs['exclusion'], $valeurs['redoublements'], $valeurs['retenue']];
    }

    public function enregistrerReglages(ReglagesEvaluations $reglages, EntiteCourante $entite): void
    {
        $this->authorize('evaluations.parametrer');
        try {
            $reglages->enregistrer([
                'pas' => $this->pas, 'methode' => $this->methode, 'absence' => $this->absence, 'decimales' => $this->decimales,
                'arrondi' => $this->arrondi, 'generale' => $this->generale, 'seuil' => $this->seuil, 'facultative' => $this->facultative, 'tableau_honneur' => $this->tableauHonneur,
                'encouragements' => $this->encouragements, 'felicitations' => $this->felicitations, 'avertissement' => $this->avertissement,
                'blame' => $this->blame, 'rang_matiere' => $this->rangMatiere, 'professeurs' => $this->professeurs, 'pied' => $this->pied,
                'annuelle' => $this->annuelle, 'admission' => $this->admission, 'exclusion' => $this->exclusion,
                'redoublements' => $this->redoublements, 'retenue' => $this->retenue,
            ], $entite->pourSaisie());
        } catch (RegleMetierException $erreur) {
            $this->addError('reglages', $erreur->getMessage());

            return;
        }
        $this->resetErrorBag();
        $this->dispatch('notifier', message: 'Réglages des notes et des bulletins enregistrés.');
    }

    public function editer(?int $id = null): void
    {
        $this->authorize('evaluations.parametrer');
        $this->resetErrorBag();
        $type = $id ? TypeEvaluation::query()->findOrFail($id) : null;
        $this->editeId = $type?->id;
        $this->champs = ['libelle' => $type->libelle ?? '', 'poids_defaut' => $type ? rtrim(rtrim($type->poids_defaut, '0'), '.') : '1', 'actif' => $type->actif ?? true];
        $this->panneau = 'type';
    }

    public function enregistrer(TypesEvaluation $types): void
    {
        $this->authorize('evaluations.parametrer');
        try {
            $types->enregistrer($this->editeId ? TypeEvaluation::query()->findOrFail($this->editeId) : null, $this->champs);
        } catch (RegleMetierException $erreur) {
            $this->addError('champs', $erreur->getMessage());

            return;
        }
        $this->panneau = null;
        $this->dispatch('notifier', message: 'Type d’évaluation enregistré.');
    }

    public function editerPhrase(?int $id = null): void
    {
        $this->authorize('evaluations.parametrer');
        $this->resetErrorBag();
        $existante = $id ? BanqueAppreciation::query()->findOrFail($id) : null;
        $this->editeId = $existante?->id;
        $this->phrase = [
            'texte' => $existante->texte ?? '', 'portee' => $existante->portee ?? 'matiere',
            'moyenne_min' => Nombre::decimal($existante?->moyenne_min), 'moyenne_max' => Nombre::decimal($existante?->moyenne_max),
            'actif' => $existante->actif ?? true,
        ];
        $this->panneau = 'phrase';
    }

    public function enregistrerPhrase(Appreciations $appreciations): void
    {
        $this->authorize('evaluations.parametrer');
        try {
            $appreciations->enregistrerPhrase($this->editeId ? BanqueAppreciation::query()->findOrFail($this->editeId) : null, $this->phrase);
        } catch (RegleMetierException $erreur) {
            $this->addError('phrase', $erreur->getMessage());

            return;
        }
        $this->panneau = null;
        $this->dispatch('notifier', message: 'Phrase enregistrée.');
    }

    public function editerMesure(?int $id = null): void
    {
        $this->authorize('evaluations.parametrer');
        $this->resetErrorBag();
        $existante = $id ? MesureConseil::query()->findOrFail($id) : null;
        $this->editeId = $existante?->id;
        $this->mesure = [
            'libelle' => $existante->libelle ?? '', 'categorie' => $existante?->categorie->value ?? 'accompagnement',
            'visible_parents' => $existante->visible_parents ?? true, 'actif' => $existante->actif ?? true,
        ];
        $this->panneau = 'mesure';
    }

    public function enregistrerMesure(SeancesConseil $seances): void
    {
        $this->authorize('evaluations.parametrer');
        try {
            $seances->enregistrerMesureCatalogue($this->editeId ? MesureConseil::query()->findOrFail($this->editeId) : null, $this->mesure);
        } catch (RegleMetierException $erreur) {
            $this->addError('mesure', $erreur->getMessage());

            return;
        }
        $this->panneau = null;
        $this->dispatch('notifier', message: 'Mesure enregistrée.');
    }

    public function fermerPanneau(): void
    {
        $this->panneau = null;
    }

    public function render()
    {
        return view('livewire.parametres.evaluations', [
            'types' => TypeEvaluation::query()->orderByDesc('actif')->orderBy('ordre')->get(),
            'phrases' => BanqueAppreciation::query()->orderBy('portee', 'desc')->orderByDesc('actif')
                ->orderByRaw('moyenne_min IS NULL')->orderByDesc('moyenne_min')->get(),
            'mesures' => MesureConseil::query()->orderByDesc('actif')->orderBy('categorie')->orderBy('ordre')->get(),
            'categories' => CategorieMesure::cases(),
            // L'exemple suit le pas choisi, avant même l'enregistrement.
            'aidePas' => match ($this->pas) {
                '1' => '12 accepté ; 12,5 refusé.',
                '0.5' => '12,5 accepté ; 12,25 refusé.',
                default => '12,25 accepté ; 12,3 refusé.',
            },
        ]);
    }
}
