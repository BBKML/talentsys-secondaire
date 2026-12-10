<?php

namespace App\Livewire\Inscriptions;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Services\Inscriptions;
use App\Domaine\Eleves\Services\Reinscriptions as ServiceReinscriptions;
use App\Domaine\Evaluations\Enums\DecisionAnnuelle;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Livewire\Concerns\ChoisitUneAnnee;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Réinscriptions (P-SEC-2) : les élèves de l'an dernier, une classe à la fois.
 * Une seule correction possible par élève, dans sa ligne : décision et classe.
 */
#[Title('Réinscriptions')]
class Reinscriptions extends Component
{
    use ChoisitUneAnnee;

    #[Url(as: 'classe', except: null)]
    public ?int $classeSource = null;

    /** @var array<int|string, array{coche?: bool, redouble?: bool, classe?: ?int}> inscription source => choix (venu du navigateur : clés non garanties) */
    public array $choix = [];

    /**
     * S2-11 : numéro de chaque responsable, par élève : confirme, modifie (avec le nouveau numéro) ou a_verifier.
     *
     * @var array<int|string, array<int|string, array{etat?: ?string, telephone?: ?string}>>
     */
    public array $numeros = [];

    /** @var list<string> */
    public array $erreurs = [];

    public function mount(): void
    {
        $this->authorize('inscriptions.creer');
        // L'année de travail par défaut est celle que l'on prépare.
        $preparation = $this->anneesProposees()->first(fn ($annee) => $annee->etat->value === 'preparation');
        if ($preparation !== null && request()->query('annee') === null) {
            $this->anneeId = $preparation->id;
        }
    }

    public function updatedClasseSource(): void
    {
        $this->reset(['choix', 'numeros', 'erreurs']);
    }

    public function updatedAnneeId(): void
    {
        $this->reset(['choix', 'numeros', 'erreurs', 'classeSource']);
    }

    public function basculerDecision(int $inscriptionId): void
    {
        $this->choix[$inscriptionId]['redouble'] = ! ($this->choix[$inscriptionId]['redouble'] ?? false);
        $this->choix[$inscriptionId]['classe'] = null;
    }

    public function reinscrire(ServiceReinscriptions $reinscriptions): void
    {
        $this->authorize('inscriptions.creer');
        $auteur = Auth::user();
        if (! $auteur instanceof User) {
            abort(403);
        }
        $this->erreurs = [];
        $reussies = 0;

        foreach ($this->choix as $inscriptionId => $choix) {
            if (! ($choix['coche'] ?? false)) {
                continue;
            }

            $source = Inscription::query()->with('eleve')->find($inscriptionId);
            if ($source === null) {
                continue;
            }

            try {
                $classe = Classe::query()->find($choix['classe'] ?? 0)
                    ?? throw new RegleMetierException('choisissez sa classe.');
                $reinscriptions->reinscrire($source, $classe, (bool) ($choix['redouble'] ?? false), $auteur, $this->numeros[$inscriptionId] ?? []);
                $reussies++;
                unset($this->choix[$inscriptionId], $this->numeros[$inscriptionId]);
            } catch (RegleMetierException $erreur) {
                $this->erreurs[] = $source->eleve->nom.' '.$source->eleve->prenoms.' : '.$erreur->getMessage();
            }
        }

        if ($reussies > 0) {
            $this->dispatch('notifier', message: $reussies === 1 ? '1 élève réinscrit.' : "$reussies élèves réinscrits.");
        }
    }

    public function render(ServiceReinscriptions $reinscriptions, Inscriptions $inscriptions)
    {
        $cible = $this->annee();
        $source = $cible ? $reinscriptions->anneeSource($cible) : null;
        $classesSource = $source ? Classe::query()->where('annee_scolaire_id', $source->id)->orderBy('nom')->get() : collect();
        if ($classesSource->isNotEmpty() && ! $classesSource->contains('id', $this->classeSource)) {
            $this->classeSource = $classesSource->first()->id;
        }

        $lignes = $source && $this->classeSource ? $reinscriptions->propositions($source, $cible, $this->classeSource) : collect();

        // Choix proposés : la décision du conseil (admis ou redouble), sinon admis ; classe la moins
        // chargée ; à cocher si rien ne manque. Un élève exclu ou réorienté n'est pas coché.
        foreach ($lignes as $ligne) {
            $id = $ligne['source']->id;
            foreach ($ligne['source']->eleve->tuteurs as $tuteur) {
                $this->numeros[$id][$tuteur->id] ??= ['etat' => 'a_verifier', 'telephone' => null];
            }
            $this->choix[$id] ??= ['coche' => false, 'redouble' => $ligne['decision']?->redouble() ?? false, 'classe' => null];
            $proposee = ($this->choix[$id]['redouble'] ?? false) ? $ligne['classeRedoublement'] : $ligne['classeAdmis'];
            if (($this->choix[$id]['classe'] ?? null) === null && $proposee !== null) {
                $this->choix[$id]['classe'] = $proposee->id;
                $this->choix[$id]['coche'] = $ligne['deja'] === null && ! in_array($ligne['decision'], [DecisionAnnuelle::Exclu, DecisionAnnuelle::Reoriente], true);
            }
        }

        $classesCible = $cible ? Classe::query()->enService()->where('annee_scolaire_id', $cible->id)->orderBy('nom')->get() : collect();

        return view('livewire.inscriptions.reinscriptions', [
            'cible' => $cible,
            'source' => $source,
            'annees' => $this->anneesProposees()->reject->estCloturee(),
            'classesSource' => $classesSource,
            'lignes' => $lignes,
            'classesCible' => $classesCible,
            'effectifs' => $cible ? $inscriptions->effectifs($cible) : collect(),
            'aReinscrire' => collect($this->choix)->filter(fn ($c) => $c['coche'] ?? false)->count(),
        ]);
    }
}
