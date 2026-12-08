<?php

namespace App\Livewire\Classes;

use App\Domaine\Pedagogie\Modeles\Cycle;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Option;
use App\Domaine\Pedagogie\Modeles\Programme as LigneProgramme;
use App\Domaine\Pedagogie\Modeles\Serie;
use App\Domaine\Pedagogie\Services\GrilleOfficielle;
use App\Domaine\Pedagogie\Services\Programmes;
use App\Domaine\Pedagogie\Services\RepriseStructure;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Livewire\Concerns\ChoisitUneAnnee;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Programme annuel (STR-05) : grille matières × niveaux et séries. Chaque cellule
 * est enregistrée dès qu'on la quitte ; Entrée passe à la ligne suivante.
 */
#[Title('Programme')]
class Programme extends Component
{
    use ChoisitUneAnnee;

    #[Url(except: null)]
    public ?int $cycle = null;

    /** coefficients, heures ou options */
    #[Url(except: 'coefficients')]
    public string $mode = 'coefficients';

    /** @var array<string, string> « matière:colonne » => message d'erreur */
    public array $erreurs = [];

    public bool $panneauCopie = false;

    public string $source = '';

    public string $cible = '';

    /** Colonne dont on affiche le régime pédagogique (« niveau-série »), vide : la première du cycle. */
    public string $colonneRegime = '';

    /** Semaines de cours pour le calcul des heures par an. */
    public ?int $semaines = null;

    public function mount(): void
    {
        $this->cycle ??= Cycle::query()->orderBy('ordre')->value('id');
        $this->semaines = (int) config('talensys.grille-officielle.semaines', 32);
    }

    /** Remplit les heures vides avec la grille officielle (décision du client du 08/12/2026). */
    public function remplirGrille(GrilleOfficielle $grille): void
    {
        $this->authorize('programme.modifier');

        try {
            $resultat = $grille->remplir($this->anneeExistante());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }

        $restent = count($resultat['sans_valeur']);
        $this->dispatch('notifier', message: $resultat['remplis'].' volume'.($resultat['remplis'] > 1 ? 's remplis' : ' rempli').' avec la grille officielle, à faire valider par le censeur'
            .($restent > 0 ? ' ; '.$restent.' case'.($restent > 1 ? 's restent' : ' reste').' à saisir (absentes de la grille).' : '.'));
    }

    public function enregistrerCellule(int $matiereId, string $colonne, ?string $valeur, Programmes $programmes): void
    {
        $this->authorize('programme.modifier');
        [$niveau, $serie] = $this->colonne($colonne);
        $matiere = Matiere::query()->findOrFail($matiereId);
        $cellule = "$matiereId:$colonne";

        try {
            $this->mode === 'heures'
                ? $programmes->definirVolume($this->anneeExistante(), $matiere, $niveau, $serie, $valeur)
                : $programmes->definirCoefficient($this->anneeExistante(), $matiere, $niveau, $serie, $valeur);
            unset($this->erreurs[$cellule]);
        } catch (RegleMetierException $erreur) {
            $this->erreurs[$cellule] = $erreur->getMessage();
        }
    }

    public function choisirOption(int $matiereId, ?string $optionId, Programmes $programmes): void
    {
        $this->authorize('programme.modifier');

        try {
            $programmes->definirOption($this->anneeExistante(), Matiere::query()->findOrFail($matiereId), $optionId ? Option::query()->findOrFail((int) $optionId) : null);
            unset($this->erreurs["option:$matiereId"]);
        } catch (RegleMetierException $erreur) {
            $this->erreurs["option:$matiereId"] = $erreur->getMessage();
        }
    }

    public function ouvrirCopie(): void
    {
        $this->authorize('programme.modifier');
        $this->resetErrorBag();
        $this->reset(['source', 'cible']);
        $this->panneauCopie = true;
    }

    public function copier(Programmes $programmes): void
    {
        $this->authorize('programme.modifier');

        if ($this->source === '' || $this->cible === '') {
            $this->addError('copie', 'Choisissez la colonne à copier et la colonne à remplir.');

            return;
        }

        try {
            [$niveauSource, $serieSource] = $this->colonne($this->source);
            [$niveauCible, $serieCible] = $this->colonne($this->cible);
            $nombre = $programmes->copierColonne($this->anneeExistante(), $niveauSource, $serieSource, $niveauCible, $serieCible);
        } catch (RegleMetierException $erreur) {
            $this->addError('copie', $erreur->getMessage());

            return;
        }

        $this->cycle = $niveauCible->cycle_id;
        $this->panneauCopie = false;
        $this->dispatch('notifier', message: "$nombre matière".($nombre > 1 ? 's copiées' : ' copiée').' vers '.trim($niveauCible->code.' '.$serieCible?->code).'.');
    }

    public function reprendre(RepriseStructure $reprise): void
    {
        $this->authorize('programme.modifier');
        $annee = $this->anneeExistante();

        try {
            $source = $reprise->anneeSource($annee) ?? throw new RegleMetierException('Aucune année précédente n’a de programme à reprendre.');
            $copie = $reprise->reprendre($source, $annee, avecClasses: false);
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }

        $this->dispatch('notifier', message: "Programme de {$source->libelle} repris : {$copie['programme']} lignes.");
    }

    public function fermerPanneau(): void
    {
        $this->panneauCopie = false;
    }

    /** @return array{0: Niveau, 1: ?Serie} */
    private function colonne(string $cle): array
    {
        if (! preg_match('/^(\d+)-(\d+)$/', $cle, $m)) {
            throw new RegleMetierException('Colonne inconnue.');
        }

        return [Niveau::query()->findOrFail((int) $m[1]), (int) $m[2] > 0 ? Serie::query()->findOrFail((int) $m[2]) : null];
    }

    private function anneeExistante(): AnneeScolaire
    {
        return $this->annee() ?? throw new RegleMetierException('Aucune année scolaire : créez-la d’abord dans Paramètres › Années scolaires.');
    }

    public function render(Programmes $programmes, RepriseStructure $reprise, GrilleOfficielle $grille)
    {
        $annee = $this->annee();
        $toutesColonnes = $programmes->colonnes($annee);
        $lignes = $annee
            ? LigneProgramme::query()->with('option')->where('annee_scolaire_id', $annee->id)->get()
                ->keyBy(fn (LigneProgramme $ligne) => $ligne->matiere_id.':'.$ligne->cleColonne())
            : collect();
        $matieresSuivies = $lignes->pluck('matiere_id')->unique();
        $colonnesCycle = $toutesColonnes->where('cycle_id', $this->cycle)->values();
        $regime = null;
        $colonneRegime = $colonnesCycle->firstWhere('cle', $this->colonneRegime) ?? $colonnesCycle->first();
        if ($annee && $this->mode === 'heures' && $colonneRegime) {
            try {
                $regime = $grille->regime($annee, $colonneRegime['niveau'], $colonneRegime['serie'], $this->semaines ?? 0);
            } catch (RegleMetierException $erreur) {
                $this->addError('semaines', $erreur->getMessage());
            }
        }

        return view('livewire.classes.programme', [
            'annee' => $annee,
            'annees' => $this->anneesProposees(),
            'cycles' => Cycle::query()->orderBy('ordre')->get(),
            'colonnes' => $colonnesCycle,
            'regime' => $regime,
            'colonneRegimeCourante' => $colonneRegime,
            'videsAuProgramme' => $lignes->whereNull('volume_horaire')->count(),
            'toutesColonnes' => $toutesColonnes,
            'colonnesRemplies' => $toutesColonnes->filter(fn (array $colonne) => $lignes->contains(fn (LigneProgramme $l) => $l->cleColonne() === $colonne['cle']))->values(),
            'matieres' => Matiere::query()->ordreBulletin()->get()
                ->filter(fn (Matiere $matiere) => $matiere->actif || $matieresSuivies->contains($matiere->id))->values(),
            'lignes' => $lignes,
            'options' => Option::query()->actives()->orderBy('libelle')->get(),
            'anneeSource' => $annee && $lignes->isEmpty() && ! $annee->estCloturee() ? $reprise->anneeSource($annee) : null,
            'modifiable' => $annee !== null && ! $annee->estCloturee() && auth()->user()->can('programme.modifier'),
        ]);
    }
}
