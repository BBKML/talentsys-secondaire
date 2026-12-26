<?php

namespace App\Http\Controllers;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Jeux\Modeles\DefiJeu;
use App\Domaine\Jeux\Modeles\PartieJeu;
use App\Domaine\Jeux\Services\DefisJeux;
use App\Domaine\Jeux\Services\JeuxEducatifs;
use App\Domaine\Jeux\Support\CatalogueJeux;
use App\Domaine\Portail\Services\Portail;
use App\Domaine\Portail\Support\MenuPortail;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Jeux éducatifs du portail élève (demande du 25/12/2026) : l'élève, depuis son propre compte (jamais un
 * parent, jamais l'aperçu du super administrateur), choisit un jeu proposé par son établissement et y
 * joue. Le jeu tourne dans le navigateur (resources/js/jeux.js, seule page du portail qui en a besoin) ;
 * la partie terminée arrive ici pour ses records. Tout jeu fermé, ou module désactivé : 404.
 * Lot 2 : heures de jeu choisies par l'établissement, et parties entre camarades de classe (défis).
 */
class PortailJeuxController extends Controller
{
    public function index(Request $requete, Portail $portail, JeuxEducatifs $jeux, DefisJeux $defis): View
    {
        [$enfants, $inscription] = $this->joueur($requete, $portail);
        $ouverts = $jeux->ouverts((int) $inscription->entite_id);
        abort_if($ouverts === [], 404);
        $records = $jeux->records($inscription);
        $familles = [];
        foreach (CatalogueJeux::FAMILLES as $famille => [$titre, $presentation]) {
            $liste = [];
            foreach ($ouverts as $cle) {
                $definition = CatalogueJeux::JEUX[$cle];
                if ($definition['famille'] === $famille) {
                    $liste[] = ['cle' => $cle, 'jeu' => $definition, 'records' => $records[$cle] ?? []];
                }
            }
            if ($liste !== []) {
                $familles[] = ['titre' => $titre, 'presentation' => $presentation, 'jeux' => $liste];
            }
        }

        $horaires = $jeux->horaires((int) $inscription->entite_id);

        return view('portail.jeux', [
            'menuPortail' => MenuPortail::pour($enfants, $inscription->eleve_id, 'jeux'),
            'familles' => $familles,
            'moi' => $inscription,
            'defis' => array_intersect($ouverts, CatalogueJeux::jeuxDeDefi()) === [] ? null : $defis->mesDefis($inscription),
            'horaires' => $horaires === null ? null : JeuxEducatifs::texteHoraires($horaires),
            'ouvert' => $jeux->ouvertMaintenant((int) $inscription->entite_id),
        ]);
    }

    public function jouer(Request $requete, string $jeu, Portail $portail, JeuxEducatifs $jeux, DefisJeux $defis): View
    {
        [$enfants, $inscription] = $this->joueur($requete, $portail);
        $definition = $this->jeuOuvert($jeu, $inscription, $jeux);
        $variante = (string) $requete->query('variante', '');
        if (! array_key_exists($variante, $definition['variantes'])) {
            $variante = $jeux->varianteConseillee($jeu, $inscription);
        }
        $records = $jeux->records($inscription)[$jeu] ?? [];
        $horaires = $jeux->horaires((int) $inscription->entite_id);

        return view('portail.jeu', [
            'adversaires' => ($definition['defi'] ?? false) ? $defis->adversaires($inscription) : null,
            'horaires' => $horaires === null ? null : JeuxEducatifs::texteHoraires($horaires),
            'ouvert' => $jeux->ouvertMaintenant((int) $inscription->entite_id),
            'menuPortail' => MenuPortail::pour($enfants, $inscription->eleve_id, 'jeux'),
            'cle' => $jeu,
            'jeu' => $definition,
            'variante' => $variante,
            'records' => $records,
            'config' => [
                'jeu' => $jeu,
                'variante' => $variante,
                'enregistrer' => route('portail.jeux.partie', ['jeu' => $jeu]),
                'jeton' => csrf_token(),
                'unite' => $definition['unite'],
                'meilleur' => $records[$variante]['meilleur'] ?? null,
                'donnees' => $jeux->donneesDuJeu($jeu, $variante),
            ],
        ]);
    }

    /** Partie terminée, envoyée par le jeu : record ou non, et le texte des records de cette variante. */
    public function enregistrer(Request $requete, string $jeu, Portail $portail, JeuxEducatifs $jeux): JsonResponse
    {
        [, $inscription] = $this->joueur($requete, $portail);
        $definition = $this->jeuOuvert($jeu, $inscription, $jeux);
        $donnees = $requete->validate([
            'variante' => ['required', 'string', 'max:30'],
            'score' => ['required', 'integer', 'min:0', 'max:1000000'],
            'duree' => ['required', 'integer', 'min:0', 'max:1000000'],
            'resultat' => ['nullable', 'string', 'in:victoire,nul,defaite'],
        ]);
        try {
            $resultat = $jeux->enregistrer($inscription, $jeu, (string) $donnees['variante'], (int) $donnees['score'], (int) $donnees['duree'],
                isset($donnees['resultat']) ? (string) $donnees['resultat'] : null);
        } catch (RegleMetierException $erreur) {
            return response()->json(['message' => $erreur->getMessage()], 422);
        }
        $record = $jeux->records($inscription)[$jeu][$resultat['partie']->variante];
        // Dames et échecs : ce qui compte, c'est la partie gagnée, pas le nombre de pièces prises.
        $transmis = ($definition['resultat'] ?? null) === 'transmis';
        $message = match (true) {
            $transmis => match ($resultat['partie']->resultat) {
                PartieJeu::VICTOIRE => 'Victoire enregistrée !',
                PartieJeu::NUL => 'Match nul enregistré.',
                default => 'Partie enregistrée : la revanche vous attend.',
            },
            $resultat['record'] => 'Nouveau record : '.CatalogueJeux::score($jeu, $resultat['meilleur']).' !',
            default => 'Votre record : '.CatalogueJeux::score($jeu, $resultat['meilleur']).'.',
        };

        return response()->json([
            'record' => $transmis ? $resultat['partie']->resultat === PartieJeu::VICTOIRE : $resultat['record'],
            'meilleur' => $resultat['meilleur'],
            'message' => $message,
            'records' => JeuxEducatifs::texteRecord($jeu, $record),
        ]);
    }

    /** Proposer un défi à un camarade de la classe, depuis la page du jeu. */
    public function proposerDefi(Request $requete, Portail $portail, JeuxEducatifs $jeux, DefisJeux $defis): RedirectResponse
    {
        [, $inscription] = $this->joueur($requete, $portail);
        $donnees = $requete->validate(['jeu' => ['required', 'string', 'max:30'], 'adversaire' => ['required', 'integer']],
            ['adversaire.required' => 'Choisissez le camarade à défier.']);
        $jeu = (string) $donnees['jeu'];
        $this->jeuOuvert($jeu, $inscription, $jeux);
        try {
            $defi = $defis->proposer($inscription, $jeu, (int) $donnees['adversaire']);
        } catch (RegleMetierException $erreur) {
            return redirect()->route('portail.jeux.jouer', ['jeu' => $jeu])->with('erreur', $erreur->getMessage());
        }

        return redirect()->route('portail.jeux.defi', ['defi' => $defi->id])
            ->with('succes', 'Défi envoyé à '.DefisJeux::nom($defi->adversaire).' : la partie commence dès qu’il l’accepte depuis sa rubrique « Jeux ».');
    }

    /** Page d'une partie entre camarades : le plateau, à jour des coups, et ce que l'élève peut y faire. */
    public function defi(Request $requete, int $defi, Portail $portail, JeuxEducatifs $jeux, DefisJeux $defis): View
    {
        [$enfants, $inscription] = $this->joueur($requete, $portail);
        $partie = $defis->trouver($inscription, $defi) ?? abort(404);
        $definition = $this->jeuOuvert($partie->jeu, $inscription, $jeux);
        $autre = DefisJeux::autre($partie, $inscription);
        $horaires = $jeux->horaires((int) $inscription->entite_id);

        return view('portail.jeu-defi', [
            'menuPortail' => MenuPortail::pour($enfants, $inscription->eleve_id, 'jeux'),
            'defi' => $partie,
            'jeu' => $definition,
            'adversaire' => DefisJeux::nom($autre),
            'issue' => DefisJeux::issue($partie, $inscription),
            'moiPremier' => $partie->inscription_id === $inscription->id,
            'horaires' => $horaires === null ? null : JeuxEducatifs::texteHoraires($horaires),
            'ouvert' => $jeux->ouvertMaintenant((int) $inscription->entite_id, null, JeuxEducatifs::GRACE_MINUTES),
            'config' => [
                'jeu' => $partie->jeu,
                'jeton' => csrf_token(),
                'defi' => [
                    'moi' => $partie->joueurDe($inscription->id),
                    'adversaire' => DefisJeux::nom($autre),
                    'statut' => $partie->statut,
                    'coups' => $defis->coupsDepuis($partie),
                    'etat' => route('portail.jeux.defi.etat', ['defi' => $partie->id]),
                    'jouer' => route('portail.jeux.defi.coups', ['defi' => $partie->id]),
                ],
            ],
        ]);
    }

    /** Ce que la page du défi demande toutes les 4 secondes : les coups joués depuis « depuis » et le statut. */
    public function etatDefi(Request $requete, int $defi, Portail $portail, JeuxEducatifs $jeux, DefisJeux $defis): JsonResponse
    {
        [, $inscription] = $this->joueur($requete, $portail);
        $partie = $defis->trouver($inscription, $defi) ?? abort(404);
        $this->jeuOuvert($partie->jeu, $inscription, $jeux);

        return response()->json([
            'statut' => $partie->statut,
            'trait' => $partie->trait,
            'nombre' => $partie->nombre_coups,
            'coups' => $defis->coupsDepuis($partie, max(0, (int) $requete->query('depuis', 0))),
        ]);
    }

    public function jouerDefi(Request $requete, int $defi, Portail $portail, JeuxEducatifs $jeux, DefisJeux $defis): JsonResponse
    {
        [, $inscription] = $this->joueur($requete, $portail);
        $partie = $defis->trouver($inscription, $defi) ?? abort(404);
        $this->jeuOuvert($partie->jeu, $inscription, $jeux);
        $donnees = $requete->validate([
            'numero' => ['required', 'integer', 'min:1', 'max:65000'],
            'coup' => ['required', 'string', 'max:80'],
            'fin' => ['nullable', 'string', 'in:premier,second,nul'],
        ]);
        try {
            $partie = $defis->jouer($inscription, $partie->id, (int) $donnees['numero'], (string) $donnees['coup'], isset($donnees['fin']) ? (string) $donnees['fin'] : null);
        } catch (RegleMetierException $erreur) {
            return response()->json(['message' => $erreur->getMessage()], 422);
        }

        return response()->json(['statut' => $partie->statut, 'nombre' => $partie->nombre_coups]);
    }

    public function accepterDefi(Request $requete, int $defi, Portail $portail, DefisJeux $defis): RedirectResponse
    {
        return $this->actionDefi($requete, $defi, $portail, fn (Inscription $moi) => $defis->accepter($moi, $defi), 'Défi accepté : votre camarade joue le premier coup, puis ce sera à vous.', true);
    }

    public function refuserDefi(Request $requete, int $defi, Portail $portail, DefisJeux $defis): RedirectResponse
    {
        return $this->actionDefi($requete, $defi, $portail, fn (Inscription $moi) => $defis->refuser($moi, $defi), 'Défi refusé.', false);
    }

    public function annulerDefi(Request $requete, int $defi, Portail $portail, DefisJeux $defis): RedirectResponse
    {
        return $this->actionDefi($requete, $defi, $portail, fn (Inscription $moi) => $defis->annuler($moi, $defi), 'Défi annulé.', false);
    }

    public function abandonnerDefi(Request $requete, int $defi, Portail $portail, DefisJeux $defis): RedirectResponse
    {
        return $this->actionDefi($requete, $defi, $portail, fn (Inscription $moi) => $defis->abandonner($moi, $defi), 'Partie abandonnée.', true);
    }

    /**
     * Accepter, refuser, annuler, abandonner : la même conduite (défi de l'élève, sinon 404 ; règle refusée :
     * le message sur la page d'où il vient).
     *
     * @param  callable(Inscription): DefiJeu  $action
     */
    private function actionDefi(Request $requete, int $defi, Portail $portail, callable $action, string $succes, bool $versLeDefi): RedirectResponse
    {
        [, $inscription] = $this->joueur($requete, $portail);
        abort_if(app(DefisJeux::class)->trouver($inscription, $defi) === null, 404);
        $retour = $versLeDefi ? redirect()->route('portail.jeux.defi', ['defi' => $defi]) : redirect()->route('portail.jeux');
        try {
            $action($inscription);
        } catch (RegleMetierException $erreur) {
            return redirect()->route('portail.jeux.defi', ['defi' => $defi])->with('erreur', $erreur->getMessage());
        }

        return $retour->with('succes', $succes);
    }

    /**
     * L'élève connecté avec son propre compte, et son inscription de l'année : sinon 404.
     *
     * @return array{0: list<array{eleve: Eleve, inscription: Inscription, financier: bool}>, 1: Inscription}
     */
    private function joueur(Request $requete, Portail $portail): array
    {
        $compte = $requete->attributes->get('parent_portail');
        abort_unless($compte instanceof User && $compte->exists && $portail->estEleve($compte), 404);
        $enfants = $portail->enfants($compte);
        $inscription = $enfants[0]['inscription'] ?? abort(404);
        $portail->exigerModule($inscription, JeuxEducatifs::MODULE);

        return [$enfants, $inscription];
    }

    /** @return array{libelle: string, famille: string, matiere: ?string, couleur: string, resume: string, consigne: string, variantes: array<string, string>, record: string, unite: array{0: string, 1: string}, score_min: int, score_max: int, duree_min: int, duree_max: int, contre_ordinateur?: bool, resultat?: string, defi?: bool} */
    private function jeuOuvert(string $jeu, Inscription $inscription, JeuxEducatifs $jeux): array
    {
        $definition = CatalogueJeux::jeu($jeu);
        abort_if($definition === null || ! in_array($jeu, $jeux->ouverts((int) $inscription->entite_id), true), 404);

        return $definition;
    }
}
