<?php

namespace App\Livewire\CahierTextes;

use App\Domaine\CahierTextes\Modeles\Chapitre;
use App\Domaine\CahierTextes\Modeles\PageCahier;
use App\Domaine\CahierTextes\Services\CahierEnseignant;
use App\Domaine\CahierTextes\Services\CahierTextes;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Evaluations\Services\Evaluations;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\EntiteCourante;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Throwable;

/**
 * Cahier de textes de l'enseignant (P-ENS-3, ENS-02) : ses séances du jour, la page de chacune
 * (leçon suivante proposée), écrite d'un coup pour ses autres classes du niveau ; sa progression
 * par compétence, thème et leçon (ENS-03) ; son cahier complet, avec les observations, à imprimer.
 */
#[Title('Cahier de textes')]
class MonCahier extends Component
{
    #[Url(except: '')]
    public string $jour = '';

    /** seances | progression | cahier */
    #[Url(except: 'seances')]
    public string $onglet = 'seances';

    /** Matière du cahier complet (onglet « Mon cahier »). */
    #[Url(except: null)]
    public ?int $matiereCahier = null;

    /** Période du cahier complet : son identifiant, « annee », ou vide pour la période en cours. */
    #[Url(except: '')]
    public string $periodeCahier = '';

    /** « niveau-matière » de la progression affichée */
    #[Url(except: '')]
    public string $progression = '';

    /** null | page | chapitre */
    public ?string $panneau = null;

    /** @var array<string, mixed> */
    public array $page = [];

    #[Locked]
    public ?int $pageId = null;

    /** @var list<int> */
    public array $copierVers = [];

    /** @var array<string, mixed> */
    public array $chapitre = [];

    #[Locked]
    public ?int $chapitreId = null;

    public function mount(): void
    {
        $this->authorize('cahier-textes.remplir');
        if ($this->jour === '' || $this->jourChoisi()->isAfter(CarbonImmutable::today())) {
            $this->jour = CarbonImmutable::today()->toDateString();
        }
    }

    public function decaler(int $jours): void
    {
        $nouveau = $this->jourChoisi()->addDays($jours);
        $this->jour = $nouveau->isAfter(CarbonImmutable::today()) ? CarbonImmutable::today()->toDateString() : $nouveau->toDateString();
        $this->panneau = null;
    }

    // ── Pages ─────────────────────────────────────────────────

    /** Ouvre la page d'une séance (existante, de l'emploi du temps, ou hors emploi du temps). */
    public function ouvrirPage(?int $pageId = null, ?int $classeId = null, ?int $matiereId = null, ?string $heure = null, ?int $minutes = null): void
    {
        $this->authorize('cahier-textes.remplir');
        $this->resetErrorBag();
        $this->copierVers = [];
        $existante = $pageId ? PageCahier::query()->findOrFail($pageId) : null;
        // Audit de sécurité S-03 : seulement une page de ses classes et de ses matières.
        abort_if($existante !== null && ! app(CahierTextes::class)->peutModifier($this->auteur(), $existante), 404);
        $this->pageId = $existante?->id;
        $classe = Classe::query()->find($existante->classe_id ?? $classeId);
        $matiereId = $existante->matiere_id ?? $matiereId;
        $propose = $existante === null && $classe !== null && $matiereId ? app(CahierTextes::class)->chapitreSuivant($classe, $matiereId) : null;
        // « affectation » existe dès l'ouverture (D-24) : une clé nouvelle ferait renvoyer tout le
        // tableau par le navigateur, sans appeler updatedPageAffectation, et le premier choix serait perdu.
        $this->page = [
            'affectation' => $classe !== null && $matiereId ? $classe->id.'-'.$matiereId : '',
            'classe_id' => $classe?->id, 'matiere_id' => $matiereId, 'date_seance' => $existante?->date_seance->toDateString() ?? $this->jour,
            'heure_debut' => $existante?->heure() ?? $heure ?? '', 'minutes' => $existante->minutes ?? $minutes,
            'chapitre_id' => $existante->chapitre_id ?? $propose?->id, 'activite' => $existante->activite ?? '', 'titre' => $existante->titre ?? $propose->titre ?? '',
            'objectifs' => $existante->objectifs ?? '', 'support' => $existante->support ?? '', 'contenu' => $existante->contenu ?? '', 'travail' => $existante->travail ?? '', 'travail_pour' => $existante?->travail_pour?->toDateString() ?? '',
            'libre' => $existante === null && $classeId === null,
        ];
        $this->panneau = 'page';
    }

    /** Séance hors emploi du temps : « classe-matière » choisi parmi ses affectations. */
    public function updatedPageAffectation(mixed $valeur): void
    {
        [$classeId, $matiereId] = array_map('intval', explode('-', ((string) $valeur).'-0'));
        $this->page['classe_id'] = $classeId ?: null;
        $this->page['matiere_id'] = $matiereId ?: null;
        $classe = Classe::query()->find($classeId);
        $propose = $classe && $matiereId ? app(CahierTextes::class)->chapitreSuivant($classe, $matiereId) : null;
        $this->page['chapitre_id'] = $propose?->id;
        if (trim((string) ($this->page['titre'] ?? '')) === '') {
            $this->page['titre'] = $propose->titre ?? '';
        }
    }

    public function updatedPageChapitreId(mixed $valeur): void
    {
        $chapitre = Chapitre::query()->find((int) $valeur);
        if ($chapitre !== null && trim((string) ($this->page['titre'] ?? '')) === '') {
            $this->page['titre'] = $chapitre->titre;
        }
    }

    public function enregistrerPage(CahierTextes $cahier): void
    {
        $this->authorize('cahier-textes.remplir');
        $this->resetErrorBag();
        try {
            $page = $cahier->enregistrer($this->page, $this->auteur(), $this->pageId ? PageCahier::query()->findOrFail($this->pageId) : null);
        } catch (RegleMetierException $erreur) {
            $this->addError('page', $erreur->getMessage());

            return;
        }
        $this->pageId = $page->id;
        $this->page['libre'] = false;
        if ($this->copierVers === []) {
            $this->panneau = null;
            $this->dispatch('notifier', message: 'Cahier de textes enregistré.');

            return;
        }
        // La même leçon, écrite une fois, va aussi à la prochaine séance des autres classes cochées.
        try {
            $resultat = $cahier->copierVers($page, array_map('intval', $this->copierVers), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('page', 'Page enregistrée, mais pas pour les autres classes : '.$erreur->getMessage());

            return;
        }
        $this->copierVers = [];
        $this->panneau = null;
        $this->dispatch('notifier', ton: $resultat['sans_seance'] === [] ? 'succes' : 'erreur', message: 'Cahier de textes enregistré'
            .($resultat['copiees'] !== [] ? ', et pour '.implode(', ', $resultat['copiees']) : '').'.'
            .($resultat['sans_seance'] !== [] ? ' Aucune séance libre d’ici 14 jours pour '.implode(', ', $resultat['sans_seance']).' (ou séance encore à venir).' : ''));
    }

    // ── Progression ───────────────────────────────────────────

    public function editerChapitre(?int $id = null): void
    {
        $this->authorize('progressions.modifier');
        $this->resetErrorBag();
        $existant = $id ? Chapitre::query()->findOrFail($id) : null;
        $this->chapitreId = $existant?->id;
        // Une nouvelle leçon reprend la compétence et le thème de la dernière : on les saisit dans l'ordre du programme.
        $modele = $existant ?? $this->derniereLecon();
        $this->chapitre = [
            'competence' => $modele->competence ?? '', 'theme' => $modele->theme ?? '',
            'titre' => $existant->titre ?? '', 'seances_prevues' => (string) ($existant->seances_prevues ?? ''),
        ];
        $this->panneau = 'chapitre';
    }

    public function enregistrerChapitre(CahierTextes $cahier, EntiteCourante $entite): void
    {
        $this->authorize('progressions.modifier');
        $this->resetErrorBag();
        [$niveauId, $matiereId] = array_map('intval', explode('-', $this->progression.'-0'));
        try {
            if ($this->chapitreId) {
                $cahier->modifierChapitre(Chapitre::query()->findOrFail($this->chapitreId), $this->chapitre, $this->auteur());
            } else {
                $cahier->ajouterChapitre($this->chapitre + ['niveau_id' => $niveauId, 'matiere_id' => $matiereId], $entite->pourSaisie(), $this->auteur());
            }
        } catch (RegleMetierException $erreur) {
            $this->addError('chapitre', $erreur->getMessage());

            return;
        }
        // Ajout : le panneau reste ouvert pour enchaîner les leçons du même thème.
        if ($this->chapitreId) {
            $this->panneau = null;
        } else {
            $this->chapitre = ['titre' => '', 'seances_prevues' => ''] + $this->chapitre;
        }
        $this->dispatch('notifier', message: 'Progression enregistrée.');
    }

    public function deplacer(int $id, int $sens, CahierTextes $cahier): void
    {
        $this->authorize('progressions.modifier');
        $this->executer(fn () => $cahier->deplacer(Chapitre::query()->findOrFail($id), $sens, $this->auteur()));
    }

    public function supprimerChapitre(CahierTextes $cahier): void
    {
        $this->authorize('progressions.modifier');
        if ($this->executer(fn () => $cahier->supprimerChapitre(Chapitre::query()->findOrFail($this->chapitreId), $this->auteur()), 'Leçon retirée de la progression.')) {
            $this->panneau = null;
        }
    }

    public function fermerPanneau(): void
    {
        $this->panneau = null;
    }

    private function executer(callable $action, ?string $succes = null): bool
    {
        try {
            $action();
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return false;
        }
        if ($succes !== null) {
            $this->dispatch('notifier', message: $succes);
        }

        return true;
    }

    private function derniereLecon(): ?Chapitre
    {
        $annee = AnneeScolaire::active();
        [$niveauId, $matiereId] = array_map('intval', explode('-', $this->progression.'-0'));

        return $annee && $niveauId ? app(CahierTextes::class)->progression($annee->id, $niveauId, $matiereId)->last() : null;
    }

    private function jourChoisi(?string $jour = null): CarbonImmutable
    {
        try {
            return CarbonImmutable::createFromFormat('!Y-m-d', $jour ?? $this->jour) ?: CarbonImmutable::today();
        } catch (Throwable) {
            return CarbonImmutable::today();
        }
    }

    private function auteur(): User
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }

        return $utilisateur;
    }

    public function render(CahierTextes $cahier, Evaluations $evaluations, CahierEnseignant $cahiers)
    {
        $annee = AnneeScolaire::active();
        $utilisateur = $this->auteur();
        $progressions = $annee ? $cahier->progressionsDe($utilisateur, $annee) : [];
        $cles = array_map(fn (array $p) => $p['niveau_id'].'-'.$p['matiere_id'], $progressions);
        if ($progressions !== [] && ! in_array($this->progression, $cles, true)) {
            $this->progression = $cles[0];
        }
        [$niveauId, $matiereId] = array_map('intval', explode('-', $this->progression.'-0'));
        $classePage = $this->panneau === 'page' ? Classe::query()->find($this->page['classe_id'] ?? 0) : null;
        $pageOuverte = $this->panneau === 'page' && $this->pageId ? PageCahier::query()->find($this->pageId) : null;
        $jourPage = $this->jourChoisi((string) ($this->page['date_seance'] ?? $this->jour));

        return view('livewire.cahier-textes.mon-cahier', [
            'jourChoisi' => $this->jourChoisi(),
            'seances' => $cahier->seances($utilisateur, $this->jourChoisi()),
            'affectations' => $annee ? $evaluations->affectationsDe($utilisateur, $annee) : collect(),
            'progressions' => $progressions,
            'chapitres' => $annee && $niveauId ? $cahier->progression($annee->id, $niveauId, $matiereId) : collect(),
            'chapitresPage' => $classePage && ($this->page['matiere_id'] ?? null) ? $cahier->progression($classePage->annee_scolaire_id, $classePage->niveau_id, (int) $this->page['matiere_id']) : collect(),
            'pageOuverte' => $pageOuverte,
            'autresClasses' => $classePage && ($this->page['matiere_id'] ?? null) ? $cahier->autresClassesDe($classePage, (int) $this->page['matiere_id'], $jourPage, $utilisateur) : collect(),
        ] + ($this->onglet === 'cahier' ? $this->cahierComplet($cahiers, $annee, $utilisateur) : []));
    }

    /**
     * Onglet « Mon cahier » : le cahier d'une de ses matières, période par période, avec les
     * observations de l'inspection et de la direction.
     *
     * @return array<string, mixed>
     */
    private function cahierComplet(CahierEnseignant $cahiers, ?AnneeScolaire $annee, User $utilisateur): array
    {
        $matieres = $annee && $utilisateur->personnel_id ? $cahiers->enseignements($annee, $utilisateur->personnel_id) : [];
        if ($matieres !== [] && ! in_array($this->matiereCahier, array_column($matieres, 'matiere_id'), true)) {
            $this->matiereCahier = $matieres[0]['matiere_id'];
        }
        $periodes = $annee ? $cahiers->periodes($annee) : collect();
        $seule = $this->periodeCahier === 'annee' ? null : ($periodes->firstWhere('id', (int) $this->periodeCahier) ?? $cahiers->periodeCourante($periodes));
        $this->periodeCahier = $seule === null ? 'annee' : (string) $seule->id;
        $personnel = $utilisateur->personnel;
        $matiere = $this->matiereCahier ? Matiere::query()->find($this->matiereCahier) : null;

        return [
            'matieresCahier' => $matieres,
            'periodesCahier' => $periodes,
            'cahierComplet' => $annee && $personnel && $matiere ? $cahiers->cahier($personnel, $matiere, $annee, $seule) : null,
        ];
    }
}
