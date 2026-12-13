<?php

namespace App\Livewire\Bibliotheque;

use App\Domaine\Bibliotheque\Enums\CategorieRessource;
use App\Domaine\Bibliotheque\Modeles\Emprunt;
use App\Domaine\Bibliotheque\Modeles\Exemplaire;
use App\Domaine\Bibliotheque\Modeles\Ressource;
use App\Domaine\Bibliotheque\Services\Catalogue;
use App\Domaine\Bibliotheque\Services\Emprunts;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Livewire\Concerns\Pagine;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Bibliothèque, espace du personnel (décision du client du 06/12/2026) : ressources numériques à lire
 * dans la plateforme (composant Lecture), catalogue papier du CDI et ses exemplaires, prêts (bibliothécaire), et les livres
 * empruntés par la personne. Toute écriture passe par les services Catalogue et Emprunts.
 */
#[Title('Bibliothèque')]
class Bibliotheque extends Component
{
    use Pagine;
    use WithFileUploads;

    public const ONGLETS = ['numerique' => 'Ressources numériques', 'papier' => 'Livres du CDI', 'prets' => 'Prêts en cours', 'mes-emprunts' => 'Mes emprunts'];

    #[Url]
    public string $onglet = 'numerique';

    #[Url(except: '')]
    public string $q = '';

    #[Url(except: '')]
    public string $categorie = '';

    /** ressource | ouvrage | exemplaires | archiver | pret | retour | regles */
    public ?string $panneau = null;

    #[Locked]
    public ?int $cible = null;

    /** @var array<string, string> */
    public array $fiche = [];

    /** @var list<string> */
    public array $classesChoisies = [];

    public ?TemporaryUploadedFile $fichier = null;

    public string $nombre = '1';

    public string $motif = '';

    public string $exemplaireARetirer = '';

    /** @var array<string, string> */
    public array $pret = [];

    public string $rechercheEleve = '';

    public string $rechercheExemplaire = '';

    public string $etatRetour = Exemplaire::BON;

    /** @var array<string, string> */
    public array $regles = [];

    public function mount(): void
    {
        // Les familles ont leur bibliothèque dans le portail, limitée à ce qui leur est destiné.
        $utilisateur = $this->utilisateur();
        if ($utilisateur->estParentSeulement() || $utilisateur->estEleveSeulement()) {
            $this->redirectRoute('portail.bibliotheque');

            return;
        }
        if (! array_key_exists($this->onglet, $this->onglets())) {
            $this->onglet = 'numerique';
        }
    }

    public function updated(string $propriete): void
    {
        if (in_array($propriete, ['q', 'categorie', 'onglet'], true)) {
            $this->resetPage();
        }
    }

    public function changerOnglet(string $onglet): void
    {
        $this->onglet = array_key_exists($onglet, $this->onglets()) ? $onglet : 'numerique';
        $this->q = '';
        $this->categorie = '';
        $this->resetPage();
    }

    // Ressources numériques et ouvrages ------------------------------------------------------------

    public function ouvrirRessource(?int $id = null): void
    {
        $catalogue = app(Catalogue::class);
        $ressource = $id ? Ressource::query()->with('classes')->findOrFail($id) : null;
        abort_unless($ressource ? $catalogue->peutModifier($this->utilisateur(), $ressource) : $catalogue->peutPublier($this->utilisateur()), 403);
        $this->fiche = $this->ficheDe($ressource) + ['visibilite' => $ressource->visibilite ?? ($catalogue->peutGerer($this->utilisateur()) ? Ressource::VISIBLE_TOUS : Ressource::VISIBLE_CLASSES)];
        $this->classesChoisies = $ressource ? $ressource->classes->pluck('id')->map(fn ($id) => (string) $id)->all() : [];
        $this->fichier = null;
        $this->cible = $ressource?->id;
        $this->ouvrir($ressource && ! $ressource->estNumerique() ? 'ouvrage' : 'ressource');
    }

    public function ouvrirOuvrage(): void
    {
        abort_unless(app(Catalogue::class)->peutGerer($this->utilisateur()), 403);
        $this->fiche = $this->ficheDe(null) + ['visibilite' => Ressource::VISIBLE_TOUS, 'categorie' => CategorieRessource::Lecture->value];
        $this->nombre = '1';
        $this->cible = null;
        $this->ouvrir('ouvrage');
    }

    public function enregistrerRessource(Catalogue $catalogue): void
    {
        // Plafond commun ici (50 Mo) ; le catalogue applique ensuite 10 Mo aux documents.
        $this->validate(['fichier' => ['nullable', 'file', 'max:'.intdiv(Catalogue::POIDS_MAXIMUM_MEDIA, 1024)]], [
            'fichier.max' => 'Fichier trop lourd : 50 Mo au plus pour une vidéo ou un son, 10 Mo pour un document.',
            'fichier.uploaded' => 'Le fichier n’a pas pu être envoyé : 50 Mo au plus pour une vidéo ou un son, 10 Mo pour un document.',
        ]);
        $this->executer(function () use ($catalogue) {
            $donnees = $this->fiche + ['classes' => $this->classesChoisies];
            if ($this->cible) {
                $catalogue->modifier(Ressource::query()->findOrFail($this->cible), $donnees, $this->fichier, $this->utilisateur());
            } else {
                $catalogue->publier($donnees, $this->fichier, $this->utilisateur());
            }
        }, $this->cible ? 'Ressource modifiée.' : 'Ressource publiée.');
    }

    public function enregistrerOuvrage(Catalogue $catalogue): void
    {
        $this->executer(function () use ($catalogue) {
            if ($this->cible) {
                $catalogue->modifier(Ressource::query()->findOrFail($this->cible), $this->fiche, null, $this->utilisateur());
            } else {
                $catalogue->ajouterOuvrage($this->fiche, ctype_digit($this->nombre) ? (int) $this->nombre : 0, $this->utilisateur());
            }
        }, $this->cible ? 'Ouvrage modifié.' : 'Ouvrage ajouté au catalogue, avec ses exemplaires.');
    }

    public function ouvrirArchivage(int $id): void
    {
        $ressource = Ressource::query()->findOrFail($id);
        abort_unless(app(Catalogue::class)->peutModifier($this->utilisateur(), $ressource), 403);
        $this->cible = $ressource->id;
        $this->motif = '';
        $this->ouvrir('archiver');
    }

    public function archiver(Catalogue $catalogue): void
    {
        $this->executer(fn () => $catalogue->archiver(Ressource::query()->findOrFail($this->cible), $this->motif, $this->utilisateur()), 'Ressource archivée : elle n’est plus proposée.');
    }

    public function ouvrirExemplaires(int $id): void
    {
        abort_unless(app(Catalogue::class)->peutGerer($this->utilisateur()), 403);
        $this->cible = Ressource::query()->where('nature', Ressource::PAPIER)->findOrFail($id)->id;
        $this->nombre = '1';
        $this->motif = '';
        $this->exemplaireARetirer = '';
        $this->ouvrir('exemplaires');
    }

    public function ajouterExemplaires(Catalogue $catalogue): void
    {
        try {
            $nouveaux = $catalogue->ajouterExemplaires(Ressource::query()->findOrFail($this->cible), ctype_digit($this->nombre) ? (int) $this->nombre : 0, $this->utilisateur());
        } catch (RegleMetierException $erreur) {
            $this->addError('panneau', $erreur->getMessage());

            return;
        }
        $this->resetErrorBag();
        $this->nombre = '1';
        $this->dispatch('notifier', message: $nouveaux->count() > 1 ? $nouveaux->count().' exemplaires ajoutés : '.$nouveaux->first()->code.' à '.$nouveaux->last()->code.'.' : 'Exemplaire '.$nouveaux->first()->code.' ajouté.');
    }

    public function retirerExemplaire(Catalogue $catalogue): void
    {
        try {
            $exemplaire = Exemplaire::query()->where('ressource_id', $this->cible)->find((int) $this->exemplaireARetirer)
                ?? throw new RegleMetierException('Choisissez l’exemplaire à retirer.');
            $catalogue->retirerExemplaire($exemplaire, $this->motif, $this->utilisateur());
        } catch (RegleMetierException $erreur) {
            $this->addError('panneau', $erreur->getMessage());

            return;
        }
        $this->resetErrorBag();
        $this->motif = '';
        $this->exemplaireARetirer = '';
        $this->dispatch('notifier', message: 'Exemplaire '.$exemplaire->code.' retiré du prêt.');
    }

    // Prêts ----------------------------------------------------------------------------------------

    public function ouvrirPret(?int $ressource = null): void
    {
        abort_unless(app(Catalogue::class)->peutGerer($this->utilisateur()), 403);
        $libre = $ressource ? Exemplaire::query()->where('ressource_id', $ressource)->whereNull('retire_le')->whereDoesntHave('empruntEnCours')->orderBy('id')->value('id') : null;
        $this->pret = ['type' => Emprunt::ELEVE, 'inscription_id' => '', 'personnel_id' => '', 'exemplaire_id' => (string) ($libre ?? ''), 'observation' => ''];
        $this->rechercheEleve = '';
        $this->rechercheExemplaire = '';
        $this->ouvrir('pret');
    }

    public function choisirEleve(int $inscription): void
    {
        $this->pret['inscription_id'] = (string) Inscription::query()->actives()->findOrFail($inscription)->id;
        $this->rechercheEleve = '';
    }

    public function choisirExemplaire(int $exemplaire): void
    {
        $this->pret['exemplaire_id'] = (string) Exemplaire::query()->findOrFail($exemplaire)->id;
        $this->rechercheExemplaire = '';
    }

    public function preter(Emprunts $emprunts): void
    {
        $this->executer(function () use ($emprunts) {
            $exemplaire = Exemplaire::query()->find((int) ($this->pret['exemplaire_id'] ?? 0)) ?? throw new RegleMetierException('Choisissez l’exemplaire prêté.');
            $emprunt = $emprunts->preter($exemplaire, $this->pret, $this->utilisateur(), $this->pret['observation'] ?? null);
            $this->dispatch('notifier', message: 'Prêt enregistré : retour prévu le '.$emprunt->retour_prevu_le->translatedFormat('d F Y').'.');
        });
    }

    public function ouvrirRetour(int $id): void
    {
        abort_unless(app(Catalogue::class)->peutGerer($this->utilisateur()), 403);
        $this->cible = Emprunt::query()->nonRendus()->findOrFail($id)->id;
        $this->etatRetour = Exemplaire::BON;
        $this->motif = '';
        $this->ouvrir('retour');
    }

    public function rendre(Emprunts $emprunts): void
    {
        $this->executer(fn () => $emprunts->rendre(Emprunt::query()->findOrFail($this->cible), $this->etatRetour, $this->utilisateur()), 'Retour enregistré : le livre est de nouveau disponible.');
    }

    public function declarerPerdu(Emprunts $emprunts): void
    {
        $this->executer(fn () => $emprunts->declarerPerdu(Emprunt::query()->findOrFail($this->cible), $this->motif, $this->utilisateur()), 'Livre déclaré perdu : l’exemplaire est retiré du catalogue.');
    }

    public function prolonger(int $id, Emprunts $emprunts): void
    {
        try {
            $emprunt = $emprunts->prolonger(Emprunt::query()->findOrFail($id), $this->utilisateur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', message: $erreur->getMessage(), ton: 'erreur');

            return;
        }
        $this->dispatch('notifier', message: 'Prêt prolongé jusqu’au '.$emprunt->retour_prevu_le->translatedFormat('d F Y').'.');
    }

    public function ouvrirRegles(Emprunts $emprunts): void
    {
        abort_unless(app(Catalogue::class)->peutGerer($this->utilisateur()), 403);
        $this->regles = array_map(fn (int $valeur) => (string) $valeur, $emprunts->regles());
        $this->ouvrir('regles');
    }

    public function enregistrerRegles(Emprunts $emprunts): void
    {
        $this->executer(fn () => $emprunts->reglerRegles($this->regles, $this->utilisateur()), 'Règles de prêt enregistrées.');
    }

    public function fermerPanneau(): void
    {
        $this->panneau = null;
        $this->cible = null;
        $this->fichier = null;
        $this->resetErrorBag();
    }

    public function render(Catalogue $catalogue, Emprunts $emprunts)
    {
        $utilisateur = $this->utilisateur();
        $filtres = ['q' => $this->q, 'categorie' => $this->categorie];
        $ressources = in_array($this->onglet, ['numerique', 'papier'], true)
            ? $catalogue->pourPersonnel($filtres + ['nature' => $this->onglet])
                ->with(['matiere', 'niveau', 'classes', 'auteur'])->withCount(['exemplaires as exemplaires_en_rayon' => fn (Builder $q) => $q->whereNull('retire_le')])
                ->orderBy('titre')->paginate(25)
            : null;
        $cibleRessource = in_array($this->panneau, ['exemplaires', 'archiver'], true) && $this->cible
            ? Ressource::query()->with(['exemplaires' => fn ($q) => $q->orderBy('id'), 'exemplaires.empruntEnCours.inscription.eleve', 'exemplaires.empruntEnCours.personnel'])->find($this->cible) : null;
        $rechercheEleve = addcslashes(trim($this->rechercheEleve), '%_\\');
        $rechercheExemplaire = addcslashes(trim($this->rechercheExemplaire), '%_\\');

        return view('livewire.bibliotheque.bibliotheque', [
            'onglets' => $this->onglets(),
            'peutGerer' => $catalogue->peutGerer($utilisateur),
            'peutPublier' => $catalogue->peutPublier($utilisateur),
            'categories' => CategorieRessource::cases(),
            'ressources' => $ressources,
            'disponibles' => $ressources && $this->onglet === 'papier' ? $emprunts->disponibles($ressources->pluck('id')->all()) : [],
            'emprunts' => $this->onglet === 'prets' && $catalogue->peutGerer($utilisateur) ? $emprunts->nonRendus($this->q) : collect(),
            'mesEmprunts' => $this->onglet === 'mes-emprunts' && $utilisateur->personnel_id ? $emprunts->duPersonnel($utilisateur->personnel_id) : collect(),
            'regleActuelles' => $emprunts->regles(),
            'matieres' => in_array($this->panneau, ['ressource', 'ouvrage'], true) ? Matiere::query()->orderBy('libelle')->get() : collect(),
            'niveaux' => in_array($this->panneau, ['ressource', 'ouvrage'], true) ? Niveau::query()->orderBy('ordre')->get() : collect(),
            'classes' => $this->panneau === 'ressource' ? $catalogue->classesProposees($utilisateur) : collect(),
            'cibleRessource' => $cibleRessource,
            'cibleEmprunt' => $this->panneau === 'retour' && $this->cible ? Emprunt::query()->with(['exemplaire.ressource', 'inscription.eleve', 'inscription.classe', 'personnel'])->find($this->cible) : null,
            'eleveChoisi' => $this->panneau === 'pret' && ($id = (int) ($this->pret['inscription_id'] ?? 0)) ? Inscription::query()->with(['eleve', 'classe'])->find($id) : null,
            'eleves' => $this->panneau === 'pret' && mb_strlen($rechercheEleve) >= 2
                ? Inscription::query()->actives()->with(['eleve', 'classe'])
                    ->whereHas('eleve', fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('nom', 'like', "%$rechercheEleve%")->orWhere('prenoms', 'like', "%$rechercheEleve%")->orWhere('matricule', 'like', "%$rechercheEleve%")))
                    ->limit(8)->get()
                : collect(),
            'personnels' => $this->panneau === 'pret' ? Personnel::query()->deLEntiteCourante()->where('actif', true)->orderBy('nom')->orderBy('prenoms')->get() : collect(),
            'exemplaireChoisi' => $this->panneau === 'pret' && ($id = (int) ($this->pret['exemplaire_id'] ?? 0)) ? Exemplaire::query()->with('ressource')->find($id) : null,
            'exemplairesLibres' => $this->panneau === 'pret' && mb_strlen($rechercheExemplaire) >= 2
                ? Exemplaire::query()->with('ressource')->whereNull('retire_le')->whereDoesntHave('empruntEnCours')
                    ->whereHas('ressource', fn (Builder $r) => $r->enRayon()->where('nature', Ressource::PAPIER))
                    ->where(fn (Builder $w) => $w->where('code', 'like', "%$rechercheExemplaire%")->orWhereHas('ressource', fn (Builder $r) => $r->where('titre', 'like', "%$rechercheExemplaire%")))
                    ->orderBy('code')->limit(8)->get()
                : collect(),
        ]);
    }

    /** Onglets ouverts au compte : les prêts au bibliothécaire, « Mes emprunts » au personnel. @return array<string, string> */
    private function onglets(): array
    {
        $utilisateur = $this->utilisateur();

        return array_filter(self::ONGLETS, fn (string $cle) => match ($cle) {
            'prets' => $utilisateur->can('bibliotheque.gerer'),
            'mes-emprunts' => $utilisateur->personnel_id !== null,
            default => true,
        }, ARRAY_FILTER_USE_KEY);
    }

    /** @return array<string, string> */
    private function ficheDe(?Ressource $ressource): array
    {
        return [
            'titre' => (string) $ressource?->titre, 'auteurs' => (string) $ressource?->auteurs, 'categorie' => (string) $ressource?->categorie->value,
            'matiere_id' => (string) $ressource?->matiere_id, 'niveau_id' => (string) $ressource?->niveau_id, 'description' => (string) $ressource?->description,
            'lien' => (string) $ressource?->lien, 'editeur' => (string) $ressource?->editeur, 'annee_parution' => (string) $ressource?->annee_parution,
            'isbn' => (string) $ressource?->isbn, 'cote' => (string) $ressource?->cote,
        ];
    }

    private function ouvrir(string $panneau): void
    {
        $this->resetErrorBag();
        $this->panneau = $panneau;
    }

    private function executer(callable $action, ?string $message = null): void
    {
        try {
            $action();
        } catch (RegleMetierException $erreur) {
            $this->addError('panneau', $erreur->getMessage());

            return;
        }
        $this->fermerPanneau();
        if ($message !== null) {
            $this->dispatch('notifier', message: $message);
        }
    }

    private function utilisateur(): User
    {
        $utilisateur = Auth::user();
        abort_unless($utilisateur instanceof User, 403);

        return $utilisateur;
    }
}
