<?php

namespace App\Livewire\Groupe;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\EmploisDuTemps\Services\Trajets;
use App\Domaine\Socle\Enums\TypeEntite;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\ChoixCampus;
use App\Domaine\Socle\Services\Entites;
use App\Livewire\Concerns\GereLesCampus;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Liste des campus du super administrateur, page détachée du tableau de bord (décision du client du
 * 09/12/2026) : il en choisit un et entre dans son tableau de bord, en ajoute un, en désactive ou en
 * réactive un, désigne le siège et saisit les temps de trajet entre campus (déplacés ici de
 * Paramètres › Établissement le 15/12/2026, qui ne montre plus que le campus ouvert). Tout se fait
 * ici : tant qu'il n'est entré dans aucun campus, les autres pages le renvoient à celle-ci.
 */
#[Layout('layouts::choix')]
#[Title('Campus')]
class Campus extends Component
{
    use GereLesCampus;

    /** Au-delà, un champ de recherche filtre les cartes. */
    public const RECHERCHE_AU_DELA = 6;

    /** Panneau « Nouveau campus ». */
    public bool $panneau = false;

    public string $motifDesactivation = '';

    /** Campus choisi pour devenir le siège du groupe (vide : aucun choix). */
    public string $nouveauSiege = '';

    /** Temps de trajet entre campus, en minutes, par paire « a-b » (D-EDT-16). @var array<string, string> */
    public array $trajets = [];

    /** À l'affichage comme à chaque action : la page n'appartient qu'au super administrateur. */
    public function boot(): void
    {
        /** @var User $utilisateur */
        $utilisateur = auth()->user();
        abort_unless(app(ChoixCampus::class)->estSuperAdministrateur($utilisateur), 403);
    }

    public function creer(): void
    {
        $this->authorize('entites.creer');
        $this->viderFormulaireCampus();
        $this->panneau = true;
    }

    public function enregistrer(Entites $entites): void
    {
        $this->authorize('entites.creer');

        $donnees = $this->donneesCampus(creation: true);
        if ($donnees === null) {
            return;
        }

        try {
            $entite = $entites->creer($donnees, $this->demarragePilote);
        } catch (RegleMetierException $erreur) {
            $this->addError('form.code', $erreur->getMessage());

            return;
        }

        $this->fermerPanneau();
        $this->dispatch('notifier', message: 'Campus « '.$entite->nom.' » créé. Entrez-y pour ajouter son logo et nommer son responsable dans Paramètres.'
            .($this->demarragePilote ? ' Démarrage pilote : les autres modules s’activent dans Paramètres › Modules.' : ''));
    }

    public function desactiver(int $id, Entites $entites): void
    {
        $this->authorize('entites.administrer');
        $this->agir(fn () => $entites->desactiver(Entite::query()->findOrFail($id), $this->motifDesactivation, $this->auteur()), 'Campus désactivé : rien n’est effacé, il pourra être réactivé.');
        $this->motifDesactivation = '';
    }

    public function reactiver(int $id, Entites $entites): void
    {
        $this->authorize('entites.administrer');
        $this->agir(fn () => $entites->reactiver(Entite::query()->findOrFail($id), $this->auteur()), 'Campus réactivé.');
    }

    /** Le siège porte le tableau de bord du groupe ; l'ancien redevient un campus ordinaire. */
    public function designerSiege(Entites $entites): void
    {
        $this->authorize('entites.administrer');
        $entite = ctype_digit($this->nouveauSiege) ? Entite::query()->find((int) $this->nouveauSiege) : null;
        if ($entite === null) {
            $this->dispatch('notifier', ton: 'erreur', message: 'Choisissez le campus qui devient le siège du groupe.');

            return;
        }
        $this->agir(fn () => $entites->designerSiege($entite, $this->auteur()), $entite->nom.' est maintenant le siège du groupe.');
        $this->nouveauSiege = '';
    }

    /** D-EDT-16 : le super administrateur seul saisit les temps de trajet ; vide, la paire n'en a pas. */
    public function enregistrerTrajets(Trajets $service): void
    {
        $this->agir(function () use ($service) {
            foreach ($this->trajets as $paire => $minutes) {
                [$a, $b] = array_map('intval', explode('-', (string) $paire, 2) + [1 => 0]);
                $service->enregistrer($a, $b, trim((string) $minutes), $this->auteur());
            }
        }, 'Temps de trajet enregistrés.');
    }

    public function fermerPanneau(): void
    {
        $this->panneau = false;
    }

    public function render(ChoixCampus $choix, Entites $entites)
    {
        $liste = $choix->liste($this->auteur());
        $ids = array_map(fn (array $ligne) => $ligne['entite']->id, $liste['campus']);

        // Une paire par couple de campus actifs, remplie avec ce qui est déjà saisi.
        $actifs = collect($liste['campus'])->pluck('entite')->sortBy('id')->values();
        $saisis = app(Trajets::class)->tous();
        $paires = [];
        foreach ($actifs as $i => $a) {
            foreach ($actifs->slice($i + 1) as $b) {
                $cle = $a->id.'-'.$b->id;
                $paires[$cle] = $a->nom.' ↔ '.$b->nom;
                if (! array_key_exists($cle, $this->trajets)) {
                    $this->trajets[$cle] = isset($saisis[$cle]) ? (string) $saisis[$cle] : '';
                }
            }
        }

        return view('livewire.groupe.campus', [
            'campus' => $liste['campus'],
            'totaux' => $liste['totaux'],
            'recherche' => count($liste['campus']) > self::RECHERCHE_AU_DELA,
            'desactives' => $choix->desactives(),
            // Comptes qui ne travaillent que dans ce campus : la désactivation leur ferme l'application.
            'seulementIci' => array_map(fn (array $effectif) => $effectif['seulement_ici'], $entites->effectifs($ids)),
            'types' => TypeEntite::options(),
            'actuel' => (int) session('entite_id'),
            'siege' => $actifs->first(fn (Entite $entite) => $entite->estSiege()),
            'paires' => $paires,
        ]);
    }
}
