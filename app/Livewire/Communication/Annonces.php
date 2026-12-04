<?php

namespace App\Livewire\Communication;

use App\Domaine\Communication\Services\MessagesFamilles;
use App\Domaine\Communication\Sms\CompteurSms;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Portail\Modeles\Annonce;
use App\Domaine\Portail\Services\Annonces as ServiceAnnonces;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Annonces aux familles (POR-04) : publier pour tout l'établissement, un niveau ou une
 * classe, sur le portail et, au choix, par e-mail ou SMS (canal de l'établissement) ; retirer une annonce dépassée.
 */
#[Title('Annonces')]
class Annonces extends Component
{
    /** null ou « publier » */
    public ?string $panneau = null;

    /** @var array<string, mixed> */
    public array $annonce = [];

    public function mount(): void
    {
        $this->authorize('annonces.publier');
    }

    public function ouvrir(): void
    {
        $this->authorize('annonces.publier');
        $this->resetErrorBag();
        $this->annonce = ['titre' => '', 'contenu' => '', 'cible' => Annonce::ETABLISSEMENT, 'niveau_id' => null, 'classe_id' => null, 'par_sms' => false];
        $this->panneau = 'publier';
    }

    public function publier(ServiceAnnonces $annonces, EntiteCourante $entite): void
    {
        $this->authorize('annonces.publier');
        $this->resetErrorBag();
        try {
            $publiee = $annonces->publier($this->annonce, $entite->pourSaisie(), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('annonce', $erreur->getMessage());

            return;
        }
        $this->panneau = null;
        $this->dispatch('notifier', message: 'Annonce publiée sur le portail'.($publiee->par_sms ? ' ; '.$publiee->sms_envoyes.' message(s) mis en envoi.' : '.'));
    }

    public function retirer(int $annonceId, ServiceAnnonces $annonces): void
    {
        $this->authorize('annonces.publier');
        try {
            $annonces->retirer(Annonce::query()->findOrFail($annonceId), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: 'Annonce retirée du portail.');
    }

    public function fermerPanneau(): void
    {
        $this->panneau = null;
    }

    private function auteur(): User
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }

        return $utilisateur;
    }

    public function render(ServiceAnnonces $annonces, EntiteCourante $entite, CompteurSms $compteur, MessagesFamilles $familles)
    {
        $annee = AnneeScolaire::active();
        $entiteId = $entite->principale() ?? 0;
        $apercu = null;
        if ($this->panneau === 'publier' && ($this->annonce['par_sms'] ?? false)) {
            $texte = $annonces->texteSms((string) ($this->annonce['titre'] ?? ''), (string) ($this->annonce['contenu'] ?? ''), $entiteId);
            $destinataires = ['destinataires' => count($annonces->numeros($this->annonce, $entiteId))];
            // RG-POR-03 : caractères et SMS facturés, avant l'envoi.
            $apercu = $familles->canal($entiteId) === MessagesFamilles::SMS
                ? $compteur->compter(config('talensys.general.sms.simplifier') ? $compteur->simplifier($texte) : $texte) + $destinataires
                : $destinataires;
        }

        return view('livewire.communication.annonces', [
            'liste' => Annonce::query()->with(['niveau', 'classe', 'auteur'])->when($annee, fn ($q) => $q->where('annee_scolaire_id', $annee->id))
                ->orderByDesc('publiee_le')->orderByDesc('id')->limit(100)->get(),
            'niveaux' => Niveau::query()->orderBy('ordre')->get(),
            'classes' => $annee ? Classe::query()->where('annee_scolaire_id', $annee->id)->where('archivee', false)->orderBy('nom')->get() : collect(),
            'apercu' => $apercu,
            'canal' => $familles->libelleCanal($entiteId),
        ]);
    }
}
