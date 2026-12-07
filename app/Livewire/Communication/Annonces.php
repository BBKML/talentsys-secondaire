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
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Annonces aux familles (POR-04) : publier pour tout l'établissement, un niveau ou une
 * classe, sur le portail et, au choix, par e-mail ; retirer une annonce dépassée. Pièces jointes
 * de toute sorte (demande du client du 07/12/2026), contrôlées par le service.
 */
#[Title('Annonces')]
class Annonces extends Component
{
    use WithFileUploads;

    /** null ou « publier » */
    public ?string $panneau = null;

    /** @var array<string, mixed> */
    public array $annonce = [];

    /** @var list<TemporaryUploadedFile> pièces jointes choisies */
    public array $fichiers = [];

    /** @var list<TemporaryUploadedFile> derniers fichiers choisis, ajoutés à la liste */
    public array $ajout = [];

    public function mount(): void
    {
        $this->authorize('annonces.publier');
    }

    public function ouvrir(): void
    {
        $this->authorize('annonces.publier');
        $this->resetErrorBag();
        $this->annonce = ['titre' => '', 'contenu' => '', 'cible' => Annonce::ETABLISSEMENT, 'niveau_id' => null, 'classe_id' => null, 'par_email' => false];
        $this->fichiers = [];
        $this->ajout = [];
        $this->panneau = 'publier';
    }

    /** Les fichiers choisis s'ajoutent à ceux déjà joints (on peut en choisir en plusieurs fois). */
    public function updatedAjout(): void
    {
        $this->fichiers = array_merge($this->fichiers, $this->ajout);
        $this->ajout = [];
    }

    public function retirerFichier(int $position): void
    {
        unset($this->fichiers[$position]);
        $this->fichiers = array_values($this->fichiers);
    }

    public function publier(ServiceAnnonces $annonces, EntiteCourante $entite): void
    {
        $this->authorize('annonces.publier');
        $this->resetErrorBag();
        try {
            $publiee = $annonces->publier($this->annonce, $entite->pourSaisie(), $this->auteur(), $this->fichiers);
        } catch (RegleMetierException $erreur) {
            $this->addError('annonce', $erreur->getMessage());

            return;
        }
        $this->panneau = null;
        $this->fichiers = [];
        $this->dispatch('notifier', message: 'Annonce publiée sur le portail'.($publiee->par_email ? ' ; '.$publiee->emails_envoyes.' message(s) mis en envoi.' : '.'));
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
        if ($this->panneau === 'publier' && ($this->annonce['par_email'] ?? false)) {
            $titre = (string) ($this->annonce['titre'] ?? '');
            $contenu = (string) ($this->annonce['contenu'] ?? '');
            $noms = array_map(fn (TemporaryUploadedFile $f) => $f->getClientOriginalName(), $this->fichiers);
            $texte = $annonces->texte($titre, $contenu.($noms === [] ? '' : "\n\nPièces jointes, à ouvrir sur le portail : ".implode(', ', $noms).'.'), $entiteId);
            // RG-POR-03 : aperçu du message, champs remplis, et nombre de familles avant l'envoi.
            $apercu = ['destinataires' => count($annonces->destinataires($this->annonce, $entiteId)), 'sujet' => $annonces->sujet($titre, $contenu, $entiteId), 'texte' => $texte];
            if ($familles->canal($entiteId) === MessagesFamilles::SMS) {
                // Passerelle SMS réactivée (D18) : caractères et SMS facturés.
                $apercu += $compteur->compter(config('talensys.general.sms.simplifier') ? $compteur->simplifier($texte) : $texte);
            }
        }

        return view('livewire.communication.annonces', [
            'liste' => Annonce::query()->with(['niveau', 'classe', 'auteur', 'fichiers'])->when($annee, fn ($q) => $q->where('annee_scolaire_id', $annee->id))
                ->orderByDesc('publiee_le')->orderByDesc('id')->limit(100)->get(),
            'niveaux' => Niveau::query()->orderBy('ordre')->get(),
            'classes' => $annee ? Classe::query()->where('annee_scolaire_id', $annee->id)->where('archivee', false)->orderBy('nom')->get() : collect(),
            'apercu' => $apercu,
            'canal' => $familles->libelleCanal($entiteId),
        ]);
    }
}
