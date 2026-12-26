<?php

namespace App\Livewire\Parametres;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Jeux\Services\DefisJeux;
use App\Domaine\Jeux\Services\JeuxEducatifs;
use App\Domaine\Jeux\Support\CatalogueJeux;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Modules;
use App\Livewire\Concerns\Pagine;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Paramètres › Jeux éducatifs (demande du 25/12/2026) : le super administrateur choisit d'ouvrir ou non
 * les jeux dans l'établissement ouvert (module « sur demande », désactivé tant qu'il ne l'a pas activé).
 * Aucun contenu à préparer : la direction choisit seulement les jeux proposés aux élèves. Visible avec
 * « jeux.suivre » (direction et administrateur) ; la direction (« modules.gerer ») choisit les jeux et les
 * heures ; seul « jeux.activer » (super administrateur, clé réservée) active ou désactive.
 * Lot 2 : les heures où les élèves jouent (par exemple après les cours).
 * Demande du 25/12/2026 : le classement des élèves par jeu et l'historique des parties, pour
 * l'administration seulement (les élèves ne voient que leurs records).
 */
#[Title('Paramètres')]
class Jeux extends Component
{
    use Pagine;

    /** reglages | classement | historique */
    #[Url(except: 'reglages')]
    public string $onglet = 'reglages';

    /** Classement : jeu et variante (clés de CatalogueJeux), choisis dans la page. */
    #[Url(except: '')]
    public string $jeu = '';

    #[Url(except: '')]
    public string $variante = '';

    /** Historique : un jeu, ou tous (''). */
    #[Url(except: '')]
    public string $filtreJeu = '';

    /** Classe de l'année ouverte, ou toutes (null) ; revérifiée à chaque affichage. */
    #[Url(except: null)]
    public ?int $classe = null;

    /** Clé de JeuxEducatifs::PERIODES. */
    #[Url(except: 'annee')]
    public string $periode = 'annee';

    #[Url(except: '')]
    public string $recherche = '';

    /** @var array<string, bool> jeu (clé de CatalogueJeux) => proposé aux élèves */
    public array $proposes = [];

    /** Heures de jeu : limitées ou non, de « debut » à « fin », le week-end toute la journée ou non. */
    public bool $limiterHeures = false;

    public string $debut = '16:00';

    public string $fin = '21:00';

    public bool $weekEnd = true;

    public function mount(JeuxEducatifs $jeux, EntiteCourante $entite): void
    {
        $this->authorize('jeux.suivre');
        $entiteId = (int) $entite->principale();
        $this->proposes = $jeux->choix($entiteId);
        $horaires = $jeux->horaires($entiteId);
        if ($horaires !== null) {
            [$this->limiterHeures, $this->debut, $this->fin, $this->weekEnd] = [true, $horaires['debut'], $horaires['fin'], $horaires['week_end']];
        }
    }

    /** Un filtre change : chaque liste repart de sa première page ; un autre jeu repart de sa première variante. */
    public function updated(string $propriete): void
    {
        if ($propriete === 'jeu') {
            $this->variante = '';
        }
        if (in_array($propriete, ['onglet', 'jeu', 'variante', 'filtreJeu', 'classe', 'periode', 'recherche'], true)) {
            $this->resetPage('classement');
            $this->resetPage('historique');
            $this->resetPage('defis');
        }
    }

    public function enregistrerHeures(JeuxEducatifs $jeux, EntiteCourante $entite): void
    {
        $this->authorize('modules.gerer');
        $this->resetErrorBag();
        // Le champ « time » du navigateur peut envoyer les secondes (16:00:00).
        [$debut, $fin] = [substr(trim($this->debut), 0, 5), substr(trim($this->fin), 0, 5)];
        try {
            $jeux->modifierHoraires($entite->pourSaisie(), $this->limiterHeures ? ['debut' => $debut, 'fin' => $fin, 'week_end' => $this->weekEnd] : null);
        } catch (RegleMetierException $erreur) {
            $this->addError('fin', $erreur->getMessage());

            return;
        }
        $horaires = $jeux->horaires($entite->pourSaisie());
        $this->dispatch('notifier', message: $horaires === null
            ? 'Heures enregistrées : les élèves jouent à toute heure.'
            : 'Heures enregistrées : les élèves jouent '.JeuxEducatifs::texteHoraires($horaires).'.');
    }

    public function basculer(bool $actif, Modules $modules, EntiteCourante $entite): void
    {
        $this->authorize('jeux.activer');
        $auteur = Auth::user();
        if (! $auteur instanceof User) {
            abort(403);
        }
        try {
            $modules->basculer(JeuxEducatifs::MODULE, $actif, $auteur, $entite->pourSaisie());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: $actif
            ? 'Les jeux éducatifs sont activés : les élèves les trouvent sur leur portail, rubrique « Jeux ».'
            : 'Les jeux éducatifs sont désactivés : la rubrique disparaît du portail, les records des élèves sont conservés.');
    }

    public function enregistrer(JeuxEducatifs $jeux, EntiteCourante $entite): void
    {
        $this->authorize('modules.gerer');
        $choix = array_map(fn ($valeur) => (bool) $valeur, array_intersect_key($this->proposes, CatalogueJeux::JEUX));
        $jeux->modifierChoix($entite->pourSaisie(), $choix);
        $this->proposes = $jeux->choix($entite->pourSaisie());
        $nombre = count(array_filter($this->proposes));
        $this->dispatch('notifier', message: $nombre === 0
            ? 'Jeux enregistrés : aucun jeu n’est proposé, la rubrique « Jeux » n’apparaît plus sur le portail.'
            : 'Jeux enregistrés : '.$nombre.' jeu'.($nombre > 1 ? 'x' : '').' proposé'.($nombre > 1 ? 's' : '').' aux élèves.');
    }

    public function render(Modules $modules, EntiteCourante $entite, JeuxEducatifs $jeux, DefisJeux $defis)
    {
        $entiteId = (int) $entite->principale();
        $this->corrigerFiltres($jeux->ouverts($entiteId));
        $annee = AnneeScolaire::active();
        $classes = Classe::query()->with('niveau')->where('annee_scolaire_id', $annee->id ?? 0)->where('archivee', false)->get()
            ->sortBy(fn (Classe $c) => [$c->niveau->ordre, $c->nom])->values();
        if ($this->classe !== null && ! $classes->contains('id', $this->classe)) {
            $this->classe = null;
        }
        $filtreJeu = $this->filtreJeu === '' ? null : $this->filtreJeu;

        return view('livewire.parametres.jeux', [
            'etablissement' => Entite::query()->find($entiteId),
            'actif' => $modules->actif(JeuxEducatifs::MODULE, $entiteId),
            'portailActif' => $modules->actif('portail', $entiteId),
            'derniere' => $modules->derniereBascule(JeuxEducatifs::MODULE, $entiteId),
            'chiffres' => $jeux->chiffres($entiteId),
            'horaires' => $jeux->horaires($entiteId),
            'annee' => $annee,
            'classes' => $classes,
            'classement' => $this->onglet === 'classement' && $annee !== null
                ? $jeux->classement($annee->id, $this->jeu, $this->variante, $this->classe, $this->periode) : null,
            'historique' => $this->onglet === 'historique' && $annee !== null
                ? $jeux->historique($annee->id, $filtreJeu, $this->classe, $this->periode, $this->recherche) : null,
            'defis' => $this->onglet === 'historique' && $annee !== null && ($filtreJeu === null || in_array($filtreJeu, CatalogueJeux::jeuxDeDefi(), true))
                ? $defis->historique($annee->id, $filtreJeu, $this->classe, $this->periode, $this->recherche) : null,
        ]);
    }

    /**
     * Valeurs reçues de l'adresse ou de la page ramenées à des choix permis : le classement porte toujours
     * sur un jeu et une de ses variantes (par défaut le premier jeu proposé aux élèves).
     *
     * @param  list<string>  $ouverts
     */
    private function corrigerFiltres(array $ouverts): void
    {
        if (! in_array($this->onglet, ['reglages', 'classement', 'historique'], true)) {
            $this->onglet = 'reglages';
        }
        if (CatalogueJeux::jeu($this->jeu) === null) {
            $this->jeu = $ouverts[0] ?? array_key_first(CatalogueJeux::JEUX);
        }
        $variantes = CatalogueJeux::JEUX[$this->jeu]['variantes'];
        if (! array_key_exists($this->variante, $variantes)) {
            $this->variante = (string) array_key_first($variantes);
        }
        if ($this->filtreJeu !== '' && CatalogueJeux::jeu($this->filtreJeu) === null) {
            $this->filtreJeu = '';
        }
        if (! array_key_exists($this->periode, JeuxEducatifs::PERIODES)) {
            $this->periode = 'annee';
        }
        $this->recherche = mb_substr($this->recherche, 0, 60);
    }
}
