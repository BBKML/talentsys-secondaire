<?php

namespace App\Livewire\Communication;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Portail\Services\AccesEleves;
use App\Domaine\Portail\Services\AccesPortail;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Parametres;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Comptes du portail (secrétariat).
 * - Parents (SOC-07, POR-03) : ouverture en masse pour les responsables qui ont une adresse
 *   e-mail ; chacun reçoit son lien d'activation. Les familles sans adresse sont comptées à
 *   part (D21) : leur accès s'ouvre depuis la fiche de l'élève, code remis en main propre.
 * - Élèves (POR-02) : par classe, une liste imprimée donne à chacun son matricule et son code.
 */
#[Title('Comptes du portail')]
class ComptesPortail extends Component
{
    /** parents | eleves */
    public string $onglet = 'parents';

    public ?int $classe = null;

    /** @var array{ouverts: int, liens: int, deja: int, sans_adresse: int, refus: list<string>}|null */
    public ?array $bilan = null;

    /** @var array{nom: string, matricule: string, code: string}|null code d'un élève, affiché une fois */
    public ?array $codeEleve = null;

    /** S2-11 : date limite de réinscription (« jj/mm »), réglable ici. */
    public string $dateLimite = '';

    public function mount(): void
    {
        $this->authorize('portail.ouvrir');
        $this->dateLimite = (string) app(Parametres::class)->valeur('portail.date_fermeture_non_reinscrits', app(EntiteCourante::class)->principale());
    }

    public function reglerDateLimite(AccesPortail $acces, EntiteCourante $entite): void
    {
        $this->authorize('portail.ouvrir');
        try {
            $acces->reglerDateLimite($this->dateLimite, $entite->pourSaisie(), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: 'Date limite de réinscription enregistrée.');
    }

    /** S2-11 : « Fermer les accès des familles non réinscrites », après confirmation sur la liste. */
    public function fermerNonReinscrits(AccesPortail $acces): void
    {
        $this->authorize('portail.ouvrir');
        try {
            $nombre = $acces->fermerNonReinscrits($this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: $nombre.' accès au portail fermé(s). Ils se rouvrent depuis la fiche de l’élève.');
    }

    public function updatedClasse(): void
    {
        $this->bilan = null;
        $this->codeEleve = null;
    }

    public function updatedOnglet(): void
    {
        $this->bilan = null;
        $this->codeEleve = null;
    }

    public function ouvrir(AccesPortail $acces, EntiteCourante $entite): void
    {
        $this->authorize('portail.ouvrir');
        try {
            $this->bilan = $acces->ouvrirEnMasse($entite->pourSaisie(), $this->classe ?: null, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: $this->bilan['ouverts'].' accès ouvert(s) ; '.$this->bilan['liens'].' lien(s) d’activation mis en envoi.');
    }

    /** POR-02 : ouvre le portail aux élèves de la classe et télécharge la liste de leurs codes. */
    public function ouvrirEleves(AccesEleves $acces)
    {
        $this->authorize('portail.ouvrir');
        $classe = $this->classeChoisie();
        try {
            $resultat = $acces->ouvrirClasse($classe, $this->auteur());
            if ($resultat['codes'] === []) {
                throw new RegleMetierException('Tous les élèves de cette classe ont déjà leur accès. Pour un code perdu, utilisez « Nouveau code ».');
            }
            $pdf = $acces->listePdf($classe, $resultat['codes']);
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return null;
        }
        $this->dispatch('notifier', message: count($resultat['codes']).' accès ouvert(s) : remettez à chaque élève sa ligne de la liste.');

        return response()->streamDownload(fn () => print ($pdf), 'codes-portail-'.str($classe->nom)->slug().'.pdf', ['Content-Type' => 'application/pdf']);
    }

    public function nouveauCodeEleve(int $eleveId, AccesEleves $acces): void
    {
        $this->authorize('portail.ouvrir');
        $eleve = $this->eleveDeLaClasse($eleveId);
        try {
            $code = $acces->nouveauCode($eleve, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->codeEleve = ['nom' => $eleve->prenoms.' '.$eleve->nom, 'matricule' => $eleve->matricule, 'code' => $code];
    }

    public function fermerEleve(int $eleveId, AccesEleves $acces): void
    {
        $this->authorize('portail.ouvrir');
        try {
            $acces->fermer($this->eleveDeLaClasse($eleveId), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: 'Portail fermé pour cet élève.');
    }

    public function oublierCode(): void
    {
        $this->codeEleve = null;
    }

    private function classeChoisie(): Classe
    {
        $annee = AnneeScolaire::active();
        $classe = $annee && $this->classe ? Classe::query()->where('annee_scolaire_id', $annee->id)->find($this->classe) : null;
        abort_if($classe === null, 404);

        return $classe;
    }

    private function eleveDeLaClasse(int $eleveId): Eleve
    {
        $ligne = app(AccesEleves::class)->classe($this->classeChoisie())->first(fn (array $l) => $l['eleve']->id === $eleveId);
        abort_if($ligne === null, 404);

        return $ligne['eleve'];
    }

    private function auteur(): User
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }

        return $utilisateur;
    }

    public function render(AccesPortail $acces, AccesEleves $eleves, EntiteCourante $entite)
    {
        $annee = AnneeScolaire::active();
        $entiteId = $entite->principale() ?? 0;
        $classe = $annee && $this->classe ? Classe::query()->where('annee_scolaire_id', $annee->id)->find($this->classe) : null;

        return view('livewire.communication.comptes-portail', [
            'annee' => $annee,
            'classes' => $annee ? Classe::query()->where('annee_scolaire_id', $annee->id)->where('archivee', false)->orderBy('nom')->get() : collect(),
            'apercu' => $annee && $this->onglet === 'parents' ? $acces->apercuEnMasse($entiteId, $this->classe ?: null) : null,
            'eleves' => $this->onglet === 'eleves' && $classe ? $eleves->classe($classe) : collect(),
            'nonReinscrits' => $annee && $this->onglet === 'parents' ? $acces->comptesNonReinscrits($annee) : [],
            'limite' => $annee ? $acces->dateLimite($annee, $entiteId) : null,
            'resumeFermeture' => $this->onglet === 'parents' ? $acces->resumeFermeture($entiteId) : null,
        ]);
    }
}
