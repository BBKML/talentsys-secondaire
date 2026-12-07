<?php

namespace App\Http\Controllers;

use App\Domaine\Bibliotheque\Enums\CategorieRessource;
use App\Domaine\Bibliotheque\Modeles\Ressource;
use App\Domaine\Bibliotheque\Services\Catalogue;
use App\Domaine\Bibliotheque\Services\Emprunts;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Portail\Services\Portail;
use App\Domaine\Portail\Support\MenuPortail;
use App\Http\Controllers\Concerns\SertUnFichierDeBibliotheque;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Bibliothèque dans le portail des familles (décision du client du 06/12/2026) : ressources numériques
 * publiées pour tous ou pour la classe d'un enfant, catalogue papier du CDI avec ses disponibilités, et
 * les livres empruntés par les enfants, retards compris. Pages sans JavaScript (CA-POR-02).
 */
class PortailBibliothequeController extends Controller
{
    use SertUnFichierDeBibliotheque;

    public const ONGLETS = ['numerique' => 'Ressources numériques', 'papier' => 'Livres du CDI', 'emprunts' => 'Livres empruntés'];

    public function index(Request $requete, Portail $portail, Catalogue $catalogue, Emprunts $emprunts): View
    {
        $parent = $this->parent($requete);
        $enfants = $portail->enfants($parent);
        // Paramètres d'adresse : texte seulement (un tableau « ?q[]= » est ignoré).
        $texte = fn (string $cle): string => is_string($valeur = $requete->query($cle)) ? mb_substr($valeur, 0, 100) : '';
        $onglet = array_key_exists($texte('onglet'), self::ONGLETS) ? $texte('onglet') : 'numerique';
        $filtres = ['q' => $texte('q'), 'categorie' => $texte('categorie')];
        $classes = $this->classes($enfants);

        $ressources = $onglet === 'emprunts' ? null : $catalogue->pourFamille($classes, $filtres + ['nature' => $onglet])
            ->with(['matiere', 'niveau'])
            ->when($onglet === 'papier', fn (Builder $q) => $q->withCount(['exemplaires as exemplaires_en_rayon' => fn (Builder $e) => $e->whereNull('retire_le')]))
            ->when($onglet === 'papier', fn (Builder $q) => $q->orderBy('titre'), fn (Builder $q) => $q->orderByDesc('created_at'))
            ->simplePaginate(20)->withQueryString();

        return view('portail.bibliotheque', [
            'parent' => $parent,
            'pourEleve' => $portail->estEleve($parent),
            'menuPortail' => MenuPortail::pour($enfants, null, 'bibliotheque'),
            'onglets' => self::ONGLETS,
            'onglet' => $onglet,
            'filtres' => $filtres,
            'categories' => CategorieRessource::cases(),
            'ressources' => $ressources,
            'disponibles' => $ressources && $onglet === 'papier' ? $emprunts->disponibles(collect($ressources->items())->pluck('id')->all()) : [],
            'emprunts' => $onglet === 'emprunts' ? $emprunts->desEleves(collect($enfants)->map(fn (array $e) => $e['eleve']->id)->all()) : collect(),
            'plusieursEnfants' => count($enfants) > 1,
        ]);
    }

    /**
     * Lecteur d'une ressource numérique (décision du client du 06/12/2026 : vidéos et fichiers se lisent
     * dans la plateforme). Seule page du portail qui charge du JavaScript, et seulement pour un PDF.
     */
    public function lire(Request $requete, int $ressource, Portail $portail, Catalogue $catalogue): View
    {
        $parent = $this->parent($requete);
        $enfants = $portail->enfants($parent);
        $modele = $this->ressourceVisible($ressource, $enfants, $catalogue);
        $modele->loadMissing(['matiere', 'niveau']);

        return view('portail.bibliotheque-lecture', [
            'parent' => $parent,
            'menuPortail' => MenuPortail::pour($enfants, null, 'bibliotheque'),
            'ressource' => $modele,
            'urlFichier' => $catalogue->cheminFichier($modele) ? route('portail.bibliotheque.fichier', $modele->id) : null,
            'texte' => $catalogue->texte($modele),
        ]);
    }

    public function fichier(Request $requete, int $ressource, Portail $portail, Catalogue $catalogue): BinaryFileResponse
    {
        $modele = $this->ressourceVisible($ressource, $portail->enfants($this->parent($requete)), $catalogue);

        return $this->servirFichier($requete, $modele, $catalogue);
    }

    /**
     * Ressource numérique en rayon publiée pour tous ou pour la classe d'un enfant ; 404 sinon, sans
     * dire si elle existe.
     *
     * @param  list<array<string, mixed>>  $enfants
     */
    private function ressourceVisible(int $id, array $enfants, Catalogue $catalogue): Ressource
    {
        $modele = Ressource::query()->enRayon()->where('nature', Ressource::NUMERIQUE)->findOrFail($id);
        abort_unless($catalogue->visiblePourFamille($modele, $this->classes($enfants)), 404);

        return $modele;
    }

    /**
     * Classes actuelles des enfants.
     *
     * @param  list<array<string, mixed>>  $enfants
     * @return list<int>
     */
    private function classes(array $enfants): array
    {
        return collect($enfants)->map(fn (array $e) => (int) $e['inscription']->classe_id)->unique()->values()->all();
    }

    private function parent(Request $requete): User
    {
        $parent = $requete->attributes->get('parent_portail');
        abort_unless($parent instanceof User, 403);

        return $parent;
    }
}
