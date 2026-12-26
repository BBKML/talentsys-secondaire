<?php

namespace App\Livewire\Inscriptions;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Services\Inscriptions;
use App\Domaine\Eleves\Services\Reinscriptions as ServiceReinscriptions;
use App\Domaine\Evaluations\Enums\DecisionAnnuelle;
use App\Domaine\Finances\Services\ComptesEleves;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Portail\Services\AccesEleves;
use App\Domaine\Portail\Services\AccesInscription;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Livewire\Concerns\ChoisitUneAnnee;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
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
     * Rien n'est présélectionné : la secrétaire choisit pour chaque numéro.
     *
     * @var array<int|string, array<int|string, array{etat?: ?string, telephone?: ?string}>>
     */
    public array $numeros = [];

    /** @var list<string> */
    public array $erreurs = [];

    /** @var list<string> accès au portail qui n'ont pas pu s'ouvrir à la réinscription, et pourquoi */
    #[Locked]
    public array $notesPortail = [];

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

    /** Le parent est présent : tous les numéros de sa famille sont confirmés (dans chaque ligne où ils figurent). */
    public function confirmerFamille(int $inscriptionId): void
    {
        $source = Inscription::query()->with('eleve.tuteurs')->find($inscriptionId);
        if ($source === null) {
            return;
        }
        $tuteurs = $source->eleve->tuteurs->pluck('id')->all();
        foreach ($this->numeros as $ligne => $parTuteur) {
            foreach (array_keys($parTuteur) as $tuteurId) {
                if (in_array((int) $tuteurId, $tuteurs, true)) {
                    $this->numeros[$ligne][$tuteurId] = ['etat' => 'confirme', 'telephone' => null];
                }
            }
        }
        foreach ($tuteurs as $tuteurId) {
            $this->numeros[$inscriptionId][$tuteurId] = ['etat' => 'confirme', 'telephone' => null];
        }
    }

    /**
     * Réinscrit les élèves cochés, puis ouvre leur portail (25/12/2026) : un élève sans compte reçoit
     * un code, sur une feuille de coupons téléchargée tout de suite ; ses parents avec une adresse
     * e-mail reçoivent leur lien. Un compte déjà utilisé garde son mot de passe.
     */
    public function reinscrire(ServiceReinscriptions $reinscriptions, ComptesEleves $comptes, AccesInscription $acces, AccesEleves $eleves)
    {
        $this->authorize('inscriptions.creer');
        $auteur = Auth::user();
        if (! $auteur instanceof User) {
            abort(403);
        }
        $this->erreurs = [];
        $this->notesPortail = [];
        $reussies = 0;
        $reinscrits = [];
        $nouvelles = [];

        foreach ($this->choix as $inscriptionId => $choix) {
            if (! ($choix['coche'] ?? false)) {
                continue;
            }

            $source = Inscription::query()->with('eleve')->find($inscriptionId);
            if ($source === null) {
                continue;
            }

            try {
                $sansChoix = $reinscriptions->numerosSansChoix($source, $this->numeros[$inscriptionId] ?? []);
                if ($sansChoix !== []) {
                    throw new RegleMetierException('indiquez pour le numéro de '.implode(' et de ', $sansChoix).' : « Confirmé », « Modifié » ou « À vérifier plus tard ».');
                }
                $classe = Classe::query()->find($choix['classe'] ?? 0)
                    ?? throw new RegleMetierException('choisissez sa classe.');
                $nouvelles[] = $reinscriptions->reinscrire($source, $classe, (bool) ($choix['redouble'] ?? false), $auteur, $this->numeros[$inscriptionId] ?? []);
                $reussies++;
                $reinscrits[] = $source->eleve_id;
                unset($this->choix[$inscriptionId], $this->numeros[$inscriptionId]);
            } catch (RegleMetierException $erreur) {
                $this->erreurs[] = $source->eleve->nom.' '.$source->eleve->prenoms.' : '.$erreur->getMessage();
            }
        }

        if ($reussies > 0) {
            // Dette des années passées : on avertit, on ne bloque pas (décision du 25/12/2026).
            $cible = $this->annee();
            $avecDette = $cible ? count($comptes->dettesAnterieures($reinscrits, $cible)) : 0;
            $message = $reussies === 1 ? '1 élève réinscrit.' : "$reussies élèves réinscrits.";
            if ($avecDette > 0) {
                $message .= $avecDette === 1
                    ? ' 1 doit encore de l’argent des années passées : le guichet l’encaisse juste après le frais d’inscription.'
                    : " $avecDette doivent encore de l’argent des années passées : le guichet l’encaisse juste après le frais d’inscription.";
            }
            $portail = $acces->ouvrirPlusieurs($nouvelles, $auteur);
            $this->notesPortail = $portail['notes'];
            $this->dispatch('notifier', message: $message.AccesInscription::resume($portail));

            if ($portail['coupons'] !== []) {
                $classe = Classe::query()->findOrFail($this->classeSource);
                $pdf = $eleves->couponsPdf(
                    'Accès au portail · réinscrits de '.$classe->nom,
                    'Élèves réinscrits depuis la classe de '.$classe->nom.' qui n’avaient pas encore de compte. Découpez et remettez à chaque élève son coupon.',
                    $portail['coupons'],
                    Entite::query()->findOrFail($nouvelles[0]->entite_id),
                    $nouvelles[0]->anneeScolaire,
                );

                return response()->streamDownload(fn () => print ($pdf), 'codes-portail-'.Str::slug($classe->nom).'.pdf', ['Content-Type' => 'application/pdf']);
            }
        }

        return null;
    }

    public function render(ServiceReinscriptions $reinscriptions, Inscriptions $inscriptions, ComptesEleves $comptes)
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
                $this->numeros[$id][$tuteur->id] ??= ['etat' => null, 'telephone' => null];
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
            // Ce que chaque élève doit encore des années passées : affiché, pas bloquant (25/12/2026).
            'dettes' => $cible ? $comptes->dettesAnterieures($lignes->map(fn (array $l) => $l['source']->eleve_id)->values()->all(), $cible) : [],
            'classesCible' => $classesCible,
            'effectifs' => $cible ? $inscriptions->effectifs($cible) : collect(),
            'aReinscrire' => collect($this->choix)->filter(fn ($c) => $c['coche'] ?? false)->count(),
        ]);
    }
}
