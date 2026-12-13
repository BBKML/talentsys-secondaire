<?php

namespace App\Livewire\VieEtablissement;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\VieEtablissement\Modeles\Activite;
use App\Domaine\VieEtablissement\Modeles\Club;
use App\Domaine\VieEtablissement\Modeles\DemandeClub;
use App\Domaine\VieEtablissement\Modeles\MembreClub;
use App\Domaine\VieEtablissement\Services\AdhesionsClub;
use App\Domaine\VieEtablissement\Services\ClubsEtActivites;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Un club (ETB-03) : encadreur, membres de l'année, cotisation, activités. */
#[Title('Club')]
class FicheClub extends Component
{
    #[Locked]
    public int $clubId;

    /** membre | modifier | refus */
    public ?string $panneau = null;

    public ?int $classe = null;

    public ?int $eleve = null;

    public bool $cotisation = true;

    /** @var array<string, mixed> */
    public array $saisie = [];

    /** Demande d'entrée envoyée depuis le portail, à refuser avec un motif lu par l'élève. */
    #[Locked]
    public ?int $demandeARefuser = null;

    public string $motifRefus = '';

    public function mount(int $club): void
    {
        $this->authorize('clubs.voir');
        $this->clubId = Club::query()->findOrFail($club)->id;
    }

    public function ouvrirMembre(): void
    {
        $this->exigerGestion();
        $this->classe = null;
        $this->eleve = null;
        $this->cotisation = true;
        $this->ouvrir('membre');
    }

    public function ajouterMembre(ClubsEtActivites $service): void
    {
        $this->exigerGestion();
        try {
            $inscription = Inscription::query()->with('eleve')->find((int) $this->eleve) ?? throw new RegleMetierException('Choisissez l’élève.');
            $service->ajouterMembre($this->club(), $inscription, $this->utilisateur(), $this->cotisation);
        } catch (RegleMetierException $erreur) {
            $this->addError('panneau', $erreur->getMessage());

            return;
        }
        $this->eleve = null;
        $this->dispatch('notifier', message: "{$inscription->eleve->nomComplet()} rejoint le club.");
    }

    public function retirer(int $membre, ClubsEtActivites $service): void
    {
        $this->exigerGestion();
        try {
            $service->retirerMembre(MembreClub::query()->where('club_id', $this->clubId)->findOrFail($membre), $this->utilisateur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: 'L’élève quitte le club ; une cotisation non payée est annulée.');
    }

    /** L'élève devient membre ; la cotisation du club, s'il en a une, devient due. */
    public function accepterDemande(int $demande, AdhesionsClub $adhesions): void
    {
        $this->exigerGestion();
        try {
            $membre = $adhesions->accepter($this->demande($demande), $this->utilisateur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $membre->loadMissing('inscription.eleve');
        $this->dispatch('notifier', message: "{$membre->inscription->eleve->nomComplet()} rejoint le club.");
    }

    public function ouvrirRefus(int $demande): void
    {
        $this->exigerGestion();
        $this->demandeARefuser = $this->demande($demande)->id;
        $this->motifRefus = '';
        $this->ouvrir('refus');
    }

    public function refuserDemande(AdhesionsClub $adhesions): void
    {
        $this->exigerGestion();
        $this->resetErrorBag();
        try {
            $adhesions->refuser($this->demande((int) $this->demandeARefuser), $this->motifRefus, $this->utilisateur());
        } catch (RegleMetierException $erreur) {
            $this->addError('motifRefus', $erreur->getMessage());

            return;
        }
        $this->fermerPanneau();
        $this->dispatch('notifier', message: 'Demande refusée : l’élève et ses parents lisent votre réponse sur le portail.');
    }

    public function ouvrirModification(): void
    {
        $this->authorize('clubs.gerer');
        $club = $this->club();
        $this->saisie = ['nom' => $club->nom, 'description' => (string) $club->description, 'encadreur_id' => (string) $club->encadreur_id, 'type_frais_id' => (string) $club->type_frais_id];
        $this->ouvrir('modifier');
    }

    public function modifier(ClubsEtActivites $service): void
    {
        $this->authorize('clubs.gerer');
        try {
            $service->enregistrerClub($this->club(), $this->saisie, $this->utilisateur());
        } catch (RegleMetierException $erreur) {
            $this->addError('panneau', $erreur->getMessage());

            return;
        }
        $this->panneau = null;
        $this->dispatch('notifier', message: 'Club modifié.');
    }

    public function archiver(bool $actif = false): void
    {
        $this->authorize('clubs.gerer');
        app(ClubsEtActivites::class)->archiverClub($this->club(), $actif, $this->utilisateur());
        $this->dispatch('notifier', message: $actif ? 'Club réactivé.' : 'Club archivé : ses membres et son historique restent.');
    }

    public function fermerPanneau(): void
    {
        $this->panneau = null;
        $this->demandeARefuser = null;
    }

    public function render(ClubsEtActivites $service)
    {
        $club = $this->club()->load(['encadreur', 'typeFrais']);
        $annee = AnneeScolaire::active();
        $membres = $service->membres($club);
        $gerer = $service->peutGererClub($this->utilisateur(), $club);

        return view('livewire.vie-etablissement.fiche-club', [
            'club' => $club,
            'membres' => $membres,
            'gerer' => $gerer,
            'demandes' => $gerer ? app(AdhesionsClub::class)->enAttente($club) : collect(),
            'demandeARefuserFiche' => $this->panneau === 'refus' && $this->demandeARefuser
                ? DemandeClub::query()->with('inscription.eleve')->where('club_id', $club->id)->find($this->demandeARefuser) : null,
            'activites' => Activite::query()->where('club_id', $club->id)->orderByDesc('date_debut')->get(),
            'classes' => $this->panneau === 'membre' && $annee ? Classe::query()->with('niveau')->where('annee_scolaire_id', $annee->id)->where('archivee', false)->get()
                ->sortBy(fn (Classe $c) => [$c->niveau->ordre, $c->nom])->values() : collect(),
            'eleves' => $this->panneau === 'membre' && $this->classe
                ? Inscription::query()->with('eleve')->where('classe_id', $this->classe)->where('etat', EtatInscription::Active)
                    ->whereNotIn('id', $membres->pluck('inscription_id'))->get()
                    ->sortBy(fn (Inscription $i) => mb_strtoupper($i->eleve->nom.' '.$i->eleve->prenoms))->values()
                : collect(),
            'personnels' => $this->panneau === 'modifier' ? Personnel::query()->deLEntiteCourante()->where('actif', true)->orderBy('nom')->orderBy('prenoms')->get() : collect(),
            'typesFrais' => $this->panneau === 'modifier' ? $service->typesFraisActivites() : collect(),
        ])->title($club->nom);
    }

    private function ouvrir(string $panneau): void
    {
        $this->resetErrorBag();
        $this->panneau = $panneau;
    }

    private function exigerGestion(): void
    {
        abort_unless(app(ClubsEtActivites::class)->peutGererClub($this->utilisateur(), $this->club()), 403);
    }

    private function demande(int $id): DemandeClub
    {
        return DemandeClub::query()->where('club_id', $this->clubId)->findOrFail($id);
    }

    private function club(): Club
    {
        return Club::query()->findOrFail($this->clubId);
    }

    private function utilisateur(): User
    {
        $utilisateur = Auth::user();
        abort_unless($utilisateur instanceof User, 403);

        return $utilisateur;
    }
}
