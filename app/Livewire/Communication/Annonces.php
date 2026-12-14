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
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Annonces aux familles (POR-04) : publier pour tout l'établissement, un niveau ou une
 * classe, sur le portail et, au choix, par e-mail. Pièces jointes de toute sorte (demande du
 * client du 07/12/2026), contrôlées par le service. Demande du client du 14/12/2026 : modifier
 * une annonce, la désactiver (elle disparaît du portail) et l'activer de nouveau ; cible « les
 * enseignants seulement », lue dans l'écran « Annonces » de leur menu (LectureAnnonces).
 */
#[Title('Annonces')]
class Annonces extends Component
{
    use WithFileUploads;

    /** null, « publier » ou « modifier » */
    public ?string $panneau = null;

    /** Annonce ouverte dans le panneau « modifier ». */
    #[Locked]
    public ?int $annonceId = null;

    /** @var list<int> pièces jointes de l'annonce modifiée à enlever à l'enregistrement */
    #[Locked]
    public array $retraits = [];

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
        $this->annonceId = null;
        $this->retraits = [];
        $this->panneau = 'publier';
    }

    /** Ouvre une annonce de l'établissement courant (404 sinon) dans le panneau « modifier ». */
    public function ouvrirModification(int $annonceId): void
    {
        $this->authorize('annonces.publier');
        $annonce = Annonce::query()->findOrFail($annonceId);
        $this->resetErrorBag();
        $this->annonce = ['titre' => $annonce->titre, 'contenu' => $annonce->contenu, 'cible' => $annonce->cible,
            'niveau_id' => $annonce->niveau_id, 'classe_id' => $annonce->classe_id, 'par_email' => false];
        $this->fichiers = [];
        $this->ajout = [];
        $this->annonceId = $annonce->id;
        $this->retraits = [];
        $this->panneau = 'modifier';
    }

    /** Pièce jointe déjà publiée, enlevée à l'enregistrement (le service ignore celles d'une autre annonce). */
    public function enleverPieceJointe(int $fichierId): void
    {
        $this->retraits = array_values(array_unique([...$this->retraits, $fichierId]));
    }

    public function modifier(ServiceAnnonces $annonces): void
    {
        $this->authorize('annonces.publier');
        $this->resetErrorBag();
        $annonce = Annonce::query()->findOrFail((int) $this->annonceId);
        try {
            $annonces->modifier($annonce, $this->annonce, $this->auteur(), $this->fichiers, $this->retraits);
        } catch (RegleMetierException $erreur) {
            $this->addError('annonce', $erreur->getMessage());

            return;
        }
        $this->fermerPanneau();
        $this->dispatch('notifier', message: 'Annonce modifiée.');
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
        $this->dispatch('notifier', message: 'Annonce désactivée : elle n’est plus visible.');
    }

    public function reactiver(int $annonceId, ServiceAnnonces $annonces): void
    {
        $this->authorize('annonces.publier');
        try {
            $annonces->reactiver(Annonce::query()->findOrFail($annonceId), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: 'Annonce activée : elle est de nouveau visible.');
    }

    public function fermerPanneau(): void
    {
        $this->panneau = null;
        $this->annonceId = null;
        $this->retraits = [];
        $this->fichiers = [];
        $this->ajout = [];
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
        // Une annonce réservée aux enseignants ne part pas aux parents : pas d'aperçu d'e-mail.
        if ($this->panneau === 'publier' && ($this->annonce['par_email'] ?? false) && ($this->annonce['cible'] ?? '') !== Annonce::ENSEIGNANTS) {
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

        $liste = Annonce::query()->with(['niveau', 'classe', 'auteur', 'fichiers'])->when($annee, fn ($q) => $q->where('annee_scolaire_id', $annee->id))
            ->orderByDesc('publiee_le')->orderByDesc('id')->limit(100)->get();
        // Comme sur le portail : les annonces en ligne, la plus récente à la une ; puis les retirées.
        [$enLigne, $retirees] = $liste->partition(fn (Annonce $annonce) => $annonce->retiree_le === null);

        // Panneau « modifier » : l'annonce ouverte et ses pièces jointes encore gardées.
        $modifiee = $this->panneau === 'modifier' ? Annonce::query()->with('fichiers')->find($this->annonceId) : null;

        return view('livewire.communication.annonces', [
            'enLigne' => $enLigne->values(),
            'retirees' => $retirees->values(),
            'modifiee' => $modifiee,
            'piecesGardees' => $modifiee ? $modifiee->fichiers->whereNotIn('id', $this->retraits)->values() : collect(),
            'niveaux' => Niveau::query()->orderBy('ordre')->get(),
            'classes' => $annee ? Classe::query()->where('annee_scolaire_id', $annee->id)->where('archivee', false)->orderBy('nom')->get() : collect(),
            'apercu' => $apercu,
            'canal' => $familles->libelleCanal($entiteId),
        ]);
    }
}
