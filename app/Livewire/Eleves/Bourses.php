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
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Registre des bourses de l'année (ELV-16) : saisie, suivi du dossier et du versement, export. */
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

    public string $motifAnnulation = '';

    public function mount(): void
    {
        $this->authorize('bourses.voir');
    }

    public function ouvrirSaisie(): void
    {
        $this->authorize('bourses.gerer');
        $this->resetErrorBag();
        $this->saisie = ['classe' => $this->classe, 'inscription' => null, 'type' => TypeBourse::EtatEntiere->value, 'organisme' => '', 'montant' => '', 'dossier_complet' => false, 'versement_attendu_le' => ''];
        $this->panneauSaisie = true;
    }

    public function enregistrer(RegistreBourses $bourses): void
    {
        $this->authorize('bourses.gerer');

        try {
            $inscription = Inscription::query()->with('eleve')->find($this->saisie['inscription'] ?? 0) ?? throw new RegleMetierException('Choisissez l’élève.');
            $bourse = $bourses->enregistrer($inscription, $this->saisie, $this->utilisateur());
        } catch (RegleMetierException $erreur) {
            $this->addError('saisie', $erreur->getMessage());

            return;
        }

        $this->panneauSaisie = false;
        $message = "{$bourse->type->libelle()} enregistrée pour {$inscription->eleve->nomComplet()}.";
        if ($bourse->remise_id !== null) {
            $message .= $bourse->remise?->statut->value === 'demandee' ? ' La remise attend la validation de la direction.' : ' La remise est appliquée sur la scolarité.';
        }
        $this->dispatch('notifier', message: $message);
    }

    public function ouvrirSuivi(int $id): void
    {
        $this->authorize('bourses.gerer');
        $this->resetErrorBag();
        $bourse = Bourse::query()->findOrFail($id);
        $this->bourseSuivie = $bourse->id;
        $this->motifAnnulation = '';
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

    public function annuler(RegistreBourses $bourses): void
    {
        $this->authorize('bourses.gerer');

        try {
            $bourses->annuler(Bourse::query()->findOrFail($this->bourseSuivie), $this->motifAnnulation, $this->utilisateur());
        } catch (RegleMetierException $erreur) {
            $this->addError('suivi', $erreur->getMessage());

            return;
        }

        $this->bourseSuivie = null;
        $this->dispatch('notifier', message: 'Bourse annulée. Une remise déjà accordée s’annule dans la fiche financière de l’élève.');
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

        return view('livewire.eleves.bourses', [
            'annee' => $annee,
            'classes' => $classes,
            'types' => TypeBourse::cases(),
            'bourses' => $liste,
            'elevesSaisie' => $this->panneauSaisie && ($this->saisie['classe'] ?? null)
                ? Inscription::query()->with('eleve')->where('classe_id', $this->saisie['classe'])->where('etat', EtatInscription::Active)->get()
                    ->sortBy(fn (Inscription $i) => mb_strtoupper($i->eleve->nom.' '.$i->eleve->prenoms))->values()
                : collect(),
            'bourseSuivieModele' => $this->bourseSuivie ? Bourse::query()->with('inscription.eleve')->find($this->bourseSuivie) : null,
        ]);
    }
}
