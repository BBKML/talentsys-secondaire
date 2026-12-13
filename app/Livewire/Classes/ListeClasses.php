<?php

namespace App\Livewire\Classes;

use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Pedagogie\Modeles\Salle;
use App\Domaine\Pedagogie\Modeles\Serie;
use App\Domaine\Pedagogie\Services\Classes;
use App\Domaine\Pedagogie\Services\RepriseStructure;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Livewire\Concerns\ChoisitUneAnnee;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Classes de l'année (STR-03) : création groupée, nom proposé, archivage. */
#[Title('Classes')]
class ListeClasses extends Component
{
    use ChoisitUneAnnee;

    /** Panneau ouvert : creation ou classe. */
    public ?string $panneau = null;

    public bool $afficherArchivees = false;

    // Création groupée
    public ?int $niveauId = null;

    public ?int $serieId = null;

    public int $nombre = 1;

    public int $capaciteCreation = Classes::CAPACITE_PAR_DEFAUT;

    // Modification
    #[Locked]
    public ?int $editeId = null;

    public string $nom = '';

    public int $capacite = Classes::CAPACITE_PAR_DEFAUT;

    public ?int $salleId = null;

    public ?int $professeurPrincipalId = null;

    public ?int $educateurId = null;

    public function ouvrirCreation(): void
    {
        $this->authorize('classes.creer');
        $this->resetErrorBag();
        $this->reset(['niveauId', 'serieId', 'nombre', 'capaciteCreation']);
        $this->panneau = 'creation';
    }

    public function updatedNiveauId(): void
    {
        $this->serieId = null;
    }

    public function creer(Classes $classes): void
    {
        $this->authorize('classes.creer');
        $this->validate([
            'niveauId' => ['required', 'integer'],
            'nombre' => ['required', 'integer'],
            'capaciteCreation' => ['required', 'integer'],
        ], attributes: ['niveauId' => 'niveau', 'capaciteCreation' => 'capacité']);

        try {
            $crees = $classes->creerGroupe(
                $this->anneeExistante(),
                Niveau::query()->findOrFail($this->niveauId),
                $this->serieId ? Serie::query()->findOrFail($this->serieId) : null,
                $this->nombre,
                $this->capaciteCreation,
            );
        } catch (RegleMetierException $erreur) {
            $this->addError('classes', $erreur->getMessage());

            return;
        }

        $this->dispatch('notifier', message: $crees->count() === 1
            ? 'Classe '.$crees->first()?->nom.' créée.'
            : $crees->count().' classes créées : '.$crees->pluck('nom')->implode(', ').'.');
        $this->fermerPanneau();
    }

    public function editer(int $id): void
    {
        $this->authorize('classes.modifier');
        $this->resetErrorBag();
        $classe = Classe::query()->findOrFail($id);

        $this->editeId = $classe->id;
        $this->nom = $classe->nom;
        $this->capacite = $classe->capacite;
        $this->salleId = $classe->salle_id;
        $this->professeurPrincipalId = $classe->professeur_principal_id;
        $this->educateurId = $classe->educateur_id;
        $this->panneau = 'classe';
    }

    public function enregistrer(Classes $classes): void
    {
        $this->authorize('classes.modifier');
        $this->validate(['capacite' => ['required', 'integer']], attributes: ['capacite' => 'capacité']);

        try {
            $classes->modifier($this->classeEditee(), [
                'nom' => $this->nom,
                'capacite' => $this->capacite,
                'salle_id' => $this->salleId ?: null,
                'professeur_principal_id' => $this->professeurPrincipalId ?: null,
                'educateur_id' => $this->educateurId ?: null,
            ]);
        } catch (RegleMetierException $erreur) {
            $this->addError('classes', $erreur->getMessage());

            return;
        }

        $this->dispatch('notifier', message: 'Classe modifiée.');
        $this->fermerPanneau();
    }

    public function archiver(bool $archivee, Classes $classes): void
    {
        $this->authorize('classes.modifier');

        try {
            $classes->archiver($this->classeEditee(), $archivee);
        } catch (RegleMetierException $erreur) {
            $this->addError('classes', $erreur->getMessage());

            return;
        }

        $this->dispatch('notifier', message: $archivee ? 'Classe archivée : elle n’est plus proposée.' : 'Classe rétablie.');
        $this->fermerPanneau();
    }

    public function supprimer(Classes $classes): void
    {
        $this->authorize('classes.modifier');

        try {
            $classes->supprimer($this->classeEditee());
        } catch (RegleMetierException $erreur) {
            $this->addError('classes', $erreur->getMessage());

            return;
        }

        $this->dispatch('notifier', message: 'Classe supprimée.');
        $this->fermerPanneau();
    }

    /** CA-STR-04 : reprendre les classes (et le programme) de l'année précédente. */
    public function reprendre(RepriseStructure $reprise): void
    {
        $this->authorize('classes.creer');
        $annee = $this->anneeExistante();

        try {
            $source = $reprise->anneeSource($annee) ?? throw new RegleMetierException('Aucune année précédente n’a de classes à reprendre.');
            $copie = $reprise->reprendre($source, $annee, avecProgramme: (bool) auth()->user()?->can('programme.modifier'));
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }

        $this->dispatch('notifier', message: "Structure de {$source->libelle} reprise : {$copie['classes']} classes"
            .($copie['programme'] > 0 ? " et {$copie['programme']} lignes de programme." : '.'));
    }

    public function fermerPanneau(): void
    {
        $this->panneau = null;
        $this->editeId = null;
    }

    private function classeEditee(): Classe
    {
        return Classe::query()->findOrFail($this->editeId);
    }

    private function anneeExistante(): AnneeScolaire
    {
        return $this->annee() ?? throw new RegleMetierException('Aucune année scolaire : créez-la d’abord dans Paramètres › Années scolaires.');
    }

    public function render(Classes $classes, RepriseStructure $reprise)
    {
        $annee = $this->annee();
        $niveaux = Niveau::query()->with(['series' => fn ($q) => $q->where('actif', true)])->orderBy('ordre')->get();

        $toutes = $annee
            ? Classe::query()->with(['serie', 'salle', 'professeurPrincipal'])->where('annee_scolaire_id', $annee->id)->orderBy('nom')->get()
            : collect();
        $visibles = $this->afficherArchivees ? $toutes : $toutes->where('archivee', false);

        // Aperçu des noms pendant la création groupée (« Seront créées : 6e 3, 6e 4 »).
        $niveauChoisi = $niveaux->firstWhere('id', $this->niveauId);
        $apercu = [];
        if ($this->panneau === 'creation' && $annee && $niveauChoisi && ($this->serieId || ! $niveauChoisi->avec_serie) && $this->nombre >= 1 && $this->nombre <= Classes::NOMBRE_MAXIMUM) {
            $apercu = $classes->proposerNoms($annee, $niveauChoisi, $this->serieId ? Serie::query()->find($this->serieId) : null, $this->nombre);
        }

        return view('livewire.classes.liste', [
            'annee' => $annee,
            'annees' => $this->anneesProposees(),
            'niveaux' => $niveaux,
            'classesParNiveau' => $visibles->groupBy('niveau_id'),
            'nombreClasses' => $toutes->where('archivee', false)->count(),
            'places' => $toutes->where('archivee', false)->sum('capacite'),
            'nombreArchivees' => $toutes->where('archivee', true)->count(),
            'niveauChoisi' => $niveauChoisi,
            'apercu' => $apercu,
            'classeEditee' => $this->panneau === 'classe' ? $toutes->firstWhere('id', $this->editeId) : null,
            'salles' => $this->panneau === 'classe' ? Salle::query()->orderBy('nom')->get() : collect(),
            'personnel' => $this->panneau === 'classe' ? Personnel::query()->deLEntiteCourante()->where('actif', true)->orderBy('nom')->orderBy('prenoms')->get() : collect(),
            'modifiable' => $annee !== null && ! $annee->estCloturee(),
            'anneeSource' => $annee && $toutes->isEmpty() && ! $annee->estCloturee() ? $reprise->anneeSource($annee) : null,
        ]);
    }
}
