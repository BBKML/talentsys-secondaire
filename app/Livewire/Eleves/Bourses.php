<?php

namespace App\Livewire\Eleves;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Enums\TypeBourse;
use App\Domaine\Eleves\Modeles\Bourse;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Services\Bourses as RegistreBourses;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Support\Montant;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Registre des bourses de l'année (ELV-16) : attribution, suivi du dossier et du versement, export.
 * Une bourse de l'établissement (créée par la direction dans l'onglet voisin) devient une remise
 * sur la scolarité, appliquée tout de suite (demande du 25/12/2026).
 */
#[Title('Bourses')]
class Bourses extends Component
{
    #[Url]
    public string $type = '';

    #[Url]
    public ?int $classe = null;

    #[Url]
    public string $dossier = '';

    public bool $panneauSaisie = false;

    /** @var array<string, mixed> */
    public array $saisie = [];

    #[Locked]
    public ?int $bourseSuivie = null;

    /** @var array<string, mixed> */
    public array $suivi = [];

    public function mount(): void
    {
        $this->authorize('bourses.voir');
    }

    public function ouvrirSaisie(RegistreBourses $bourses): void
    {
        $this->authorize('bourses.gerer');
        $this->resetErrorBag();
        $premiere = $this->utilisateur()->can('remises.demander') ? $bourses->boursesEtablissement(activesSeulement: true)->first() : null;
        $this->saisie = [
            'classe' => $this->classe, 'inscription' => null,
            'choix' => $premiere ? 'etablissement:'.$premiere->id : TypeBourse::EtatEntiere->value,
            'organisme' => '', 'montant' => '', 'dossier_complet' => false, 'versement_attendu_le' => '',
        ];
        $this->panneauSaisie = true;
    }

    public function enregistrer(RegistreBourses $bourses): void
    {
        $this->authorize('bourses.gerer');

        try {
            $inscription = Inscription::query()->with('eleve')->find($this->saisie['inscription'] ?? 0) ?? throw new RegleMetierException('Choisissez l’élève.');
            // « etablissement:12 » : la bourse de l'établissement n° 12 ; sinon un type de bourse versée à la famille.
            $choix = (string) ($this->saisie['choix'] ?? '');
            $donnees = str_starts_with($choix, 'etablissement:')
                ? ['type' => TypeBourse::Etablissement->value, 'bourse_etablissement_id' => (int) substr($choix, 14)] + $this->saisie
                : ['type' => $choix] + $this->saisie;
            $bourse = $bourses->enregistrer($inscription, $donnees, $this->utilisateur());
        } catch (RegleMetierException $erreur) {
            $this->addError('saisie', $erreur->getMessage());

            return;
        }

        $this->panneauSaisie = false;
        $message = "« {$bourse->libelle()} » attribuée à {$inscription->eleve->nomComplet()}.";
        if ($bourse->remise_id !== null) {
            $message .= ' '.Montant::formater($bourse->montant).' retirés de sa scolarité.';
        }
        $this->dispatch('notifier', message: $message);
    }

    public function ouvrirSuivi(int $id): void
    {
        $this->authorize('bourses.gerer');
        $this->resetErrorBag();
        $bourse = Bourse::query()->findOrFail($id);
        $this->bourseSuivie = $bourse->id;
        $this->suivi = [
            'dossier_complet' => $bourse->dossier_complet,
            'versement_attendu_le' => $bourse->versement_attendu_le?->toDateString() ?? '',
            'montant_recu' => $bourse->montant_recu === null ? '' : (string) $bourse->montant_recu,
            'recu_le' => $bourse->recu_le?->toDateString() ?? '',
        ];
    }

    public function enregistrerSuivi(RegistreBourses $bourses): void
    {
        $this->authorize('bourses.gerer');

        try {
            $bourses->suivre(Bourse::query()->findOrFail($this->bourseSuivie), $this->suivi, $this->utilisateur());
        } catch (RegleMetierException $erreur) {
            $this->addError('suivi', $erreur->getMessage());

            return;
        }

        $this->bourseSuivie = null;
        $this->dispatch('notifier', message: 'Bourse mise à jour.');
    }

    /** Bouton « Retirer » de la ligne, après confirmation. Bourse de l'entité ouverte seulement (cloisonnement). */
    public function retirer(int $id, RegistreBourses $bourses): void
    {
        $this->authorize('bourses.gerer');
        $bourse = Bourse::query()->with(['inscription.eleve', 'bourseEtablissement'])->findOrFail($id);

        try {
            $bourses->retirer($bourse, $this->utilisateur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', message: $erreur->getMessage(), ton: 'erreur');

            return;
        }

        if ($this->bourseSuivie === $bourse->id) {
            $this->bourseSuivie = null;
        }
        $message = "« {$bourse->libelle()} » retirée à {$bourse->inscription->eleve->nomComplet()}.";
        if ($bourse->remise_id !== null) {
            $message .= ' Sa scolarité revient à son montant.';
        }
        $this->dispatch('notifier', message: $message);
    }

    public function fermerPanneau(): void
    {
        $this->panneauSaisie = false;
        $this->bourseSuivie = null;
    }

    private function utilisateur(): User
    {
        $utilisateur = Auth::user();
        abort_unless($utilisateur instanceof User, 403);

        return $utilisateur;
    }

    public function render(RegistreBourses $bourses)
    {
        $annee = AnneeScolaire::active();
        $classes = $annee ? Classe::query()->with('niveau')->where('annee_scolaire_id', $annee->id)->where('archivee', false)->get()
            ->sortBy(fn (Classe $c) => [$c->niveau->ordre, $c->nom])->values() : collect();
        $liste = $annee ? $bourses->liste($annee, ['type' => $this->type ?: null, 'classe' => $this->classe, 'dossier' => $this->dossier ?: null]) : collect();

        $catalogue = $bourses->boursesEtablissement();

        return view('livewire.eleves.bourses', [
            'annee' => $annee,
            'classes' => $classes,
            'types' => TypeBourse::cases(),
            'catalogue' => $catalogue,
            'boursesActives' => $catalogue->where('actif', true)->values(),
            'bourses' => $liste,
            'remisesHorsRegistre' => $annee ? $bourses->remisesHorsRegistre($annee) : collect(),
            'elevesSaisie' => $this->panneauSaisie && ($this->saisie['classe'] ?? null)
                ? Inscription::query()->with('eleve')->where('classe_id', $this->saisie['classe'])->where('etat', EtatInscription::Active)->get()
                    ->sortBy(fn (Inscription $i) => mb_strtoupper($i->eleve->nom.' '.$i->eleve->prenoms))->values()
                : collect(),
            'bourseSuivieModele' => $this->bourseSuivie ? Bourse::query()->with(['inscription.eleve', 'remise', 'bourseEtablissement', 'auteur'])->find($this->bourseSuivie) : null,
        ]);
    }
}
