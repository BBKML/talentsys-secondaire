<?php

namespace App\Livewire\Classes;

use App\Domaine\Pedagogie\Modeles\Affectation;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Pedagogie\Modeles\Programme;
use App\Domaine\Pedagogie\Services\Affectations as ServiceAffectations;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Livewire\Concerns\ChoisitUneAnnee;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Affectations (STR-07) : grille classes × matières d'un niveau, un enseignant
 * par case ; charges des enseignants (CA-STR-03) ; remplacements (RG-STR-05).
 */
#[Title('Affectations')]
class Affectations extends Component
{
    use ChoisitUneAnnee;

    #[Url(except: null)]
    public ?int $niveau = null;

    /** @var array<string, string> « classe:matière » => message */
    public array $erreurs = [];

    public bool $panneauRemplacement = false;

    public ?int $classeRemplacement = null;

    public ?int $matiereRemplacement = null;

    public ?int $remplacant = null;

    public string $debutRemplacement = '';

    public string $finRemplacement = '';

    public function affecter(int $classeId, int $matiereId, ?string $personnelId, ServiceAffectations $affectations): void
    {
        $this->authorize('affectations.modifier');
        $classe = Classe::query()->findOrFail($classeId);
        $matiere = Matiere::query()->findOrFail($matiereId);
        $cellule = "$classeId:$matiereId";

        try {
            $enseignant = $personnelId ? Personnel::query()->findOrFail((int) $personnelId) : null;
            $enseignant
                ? $affectations->affecter($classe, $matiere, $enseignant)
                : $affectations->retirer($classe, $matiere);
            unset($this->erreurs[$cellule]);
            // Le choix s'enregistre dès qu'il est fait : le dire (D-22).
            $this->dispatch('notifier', message: "Enregistré : {$matiere->libelle} en {$classe->nom}, ".($enseignant ? $enseignant->nomComplet() : 'à pourvoir').'.');
        } catch (RegleMetierException $erreur) {
            $this->erreurs[$cellule] = $erreur->getMessage();
        }
    }

    public function ouvrirRemplacement(): void
    {
        $this->authorize('affectations.modifier');
        $this->resetErrorBag();
        $this->reset(['classeRemplacement', 'matiereRemplacement', 'remplacant']);
        $this->debutRemplacement = CarbonImmutable::today()->toDateString();
        $this->finRemplacement = CarbonImmutable::today()->addWeeks(2)->toDateString();
        $this->panneauRemplacement = true;
    }

    public function updatedClasseRemplacement(): void
    {
        $this->matiereRemplacement = null;
    }

    public function enregistrerRemplacement(ServiceAffectations $affectations): void
    {
        $this->authorize('affectations.modifier');

        try {
            if (! $this->classeRemplacement || ! $this->matiereRemplacement || ! $this->remplacant || $this->debutRemplacement === '' || $this->finRemplacement === '') {
                throw new RegleMetierException('Choisissez la classe, la matière, le remplaçant et les dates.');
            }
            $affectations->remplacer(
                Classe::query()->findOrFail($this->classeRemplacement),
                Matiere::query()->findOrFail($this->matiereRemplacement),
                Personnel::query()->findOrFail($this->remplacant),
                CarbonImmutable::parse($this->debutRemplacement),
                CarbonImmutable::parse($this->finRemplacement),
            );
        } catch (RegleMetierException $erreur) {
            $this->addError('remplacement', $erreur->getMessage());

            return;
        }

        $this->panneauRemplacement = false;
        $this->dispatch('notifier', message: 'Remplacement enregistré.');
    }

    public function annulerRemplacement(int $id, ServiceAffectations $affectations): void
    {
        $this->authorize('affectations.modifier');

        try {
            $affectations->annulerRemplacement(Affectation::query()->findOrFail($id));
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }

        $this->dispatch('notifier', message: 'Remplacement annulé.');
    }

    public function fermerPanneau(): void
    {
        $this->panneauRemplacement = false;
    }

    public function render(ServiceAffectations $affectations)
    {
        $annee = $this->annee();
        $classesAnnee = $annee
            ? Classe::query()->enService()->with(['niveau', 'serie'])->where('annee_scolaire_id', $annee->id)->orderBy('nom')->get()
            : collect();
        $niveaux = Niveau::query()->whereIn('id', $classesAnnee->pluck('niveau_id')->unique())->orderBy('ordre')->get();

        if ($this->niveau === null || ! $niveaux->contains('id', $this->niveau)) {
            $this->niveau = $niveaux->first()?->id;
        }

        // Programme de l'année : matières suivies par niveau et série.
        $programme = $annee
            ? Programme::query()->where('annee_scolaire_id', $annee->id)->get(['niveau_id', 'serie_id', 'matiere_id'])
                ->groupBy(fn (Programme $ligne) => $ligne->niveau_id.'-'.($ligne->serie_id ?? 0))
                ->map(fn ($lignes) => $lignes->pluck('matiere_id')->map(fn ($id) => (int) $id)->all())
            : collect();
        $matieresDe = fn (Classe $classe) => $programme->get($classe->niveau_id.'-'.($classe->serie_id ?? 0), []);

        $enCours = $annee ? $affectations->affectationsEnCours($annee) : new EloquentCollection;
        $titulaires = $enCours->where('est_remplacement', false)->whereNull('date_fin')->keyBy(fn (Affectation $a) => $a->classe_id.':'.$a->matiere_id);
        $remplacements = $enCours->where('est_remplacement', true);

        $classes = $classesAnnee->where('niveau_id', $this->niveau)->values();
        $matiereIds = $classes->flatMap($matieresDe)->unique();
        $sansEnseignant = $classesAnnee->sum(fn (Classe $classe) => collect($matieresDe($classe))->reject(fn ($m) => $titulaires->has($classe->id.':'.$m))->count());

        return view('livewire.classes.affectations', [
            'annee' => $annee,
            'annees' => $this->anneesProposees(),
            'niveaux' => $niveaux,
            'classes' => $classes,
            'matieres' => Matiere::query()->whereIn('id', $matiereIds)->ordreBulletin()->get(),
            'matieresDe' => $matieresDe,
            'titulaires' => $titulaires,
            'remplacements' => $remplacements->load(['classe', 'matiere']),
            'remplacementsParCellule' => $remplacements->keyBy(fn (Affectation $a) => $a->classe_id.':'.$a->matiere_id),
            'sansEnseignant' => $sansEnseignant,
            'enseignants' => Personnel::query()->deLEntiteCourante()->where('actif', true)->with('matieres')->orderBy('nom')->orderBy('prenoms')->get(),
            'charges' => $annee ? $affectations->charges($annee) : collect(),
            'classesAnnee' => $classesAnnee,
            'matieresRemplacement' => ($classeChoisie = $classesAnnee->firstWhere('id', $this->classeRemplacement))
                ? Matiere::query()->whereIn('id', collect($matieresDe($classeChoisie))->filter(fn ($m) => $titulaires->has($classeChoisie->id.':'.$m)))->ordreBulletin()->get()
                : collect(),
            'modifiable' => $annee !== null && ! $annee->estCloturee() && auth()->user()->can('affectations.modifier'),
        ]);
    }
}
