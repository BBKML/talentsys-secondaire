<?php

namespace App\Livewire\Parametres;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\Apparence as ServiceApparence;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Entites;
use App\Domaine\Socle\Services\PageAccueil;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Logo et couleur du campus de travail (Phase 2, module 6). Après un enregistrement, la page se
 * recharge : toute l'interface prend aussitôt la nouvelle couleur.
 */
#[Title('Paramètres')]
class Apparence extends Component
{
    use WithFileUploads;

    public string $couleur = '';

    public mixed $logo = null;

    /** @var array{titre: string, accroche: string, phrase: string} */
    public array $accueil = ['titre' => '', 'accroche' => '', 'phrase' => ''];

    public mixed $photoAccueil = null;

    public function mount(ServiceApparence $apparence, PageAccueil $pageAccueil): void
    {
        $this->authorize('apparence.modifier');
        $this->couleur = $apparence->couleur($this->entite()->id);
        $this->accueil = $pageAccueil->textes();
    }

    public function enregistrerAccueil(PageAccueil $pageAccueil)
    {
        $this->authorize('apparence.modifier');
        $this->resetErrorBag('accueil');
        try {
            $pageAccueil->definirTextes($this->accueil, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('accueil', $erreur->getMessage());

            return null;
        }
        session()->flash('succes', 'Textes de la page d’accueil enregistrés.');

        return $this->redirectRoute('parametres.apparence');
    }

    public function updatedPhotoAccueil(PageAccueil $pageAccueil)
    {
        $this->authorize('apparence.modifier');
        $this->validate(['photoAccueil' => ['image', 'mimes:png,jpg,jpeg', 'max:8192']]);
        try {
            $pageAccueil->enregistrerPhoto((string) file_get_contents($this->photoAccueil->getRealPath()), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('photoAccueil', $erreur->getMessage());

            return null;
        }
        $this->photoAccueil = null;
        session()->flash('succes', 'Photo de la page d’accueil enregistrée.');

        return $this->redirectRoute('parametres.apparence');
    }

    public function retirerPhotoAccueil(PageAccueil $pageAccueil)
    {
        $this->authorize('apparence.modifier');
        $pageAccueil->retirerPhoto($this->auteur());
        session()->flash('succes', 'Photo d’origine remise sur la page d’accueil.');

        return $this->redirectRoute('parametres.apparence');
    }

    public function choisir(string $couleur): void
    {
        $this->couleur = $couleur;
        $this->resetErrorBag();
    }

    public function enregistrer(ServiceApparence $apparence)
    {
        $this->authorize('apparence.modifier');
        try {
            $apparence->definirCouleur($this->entite(), $this->couleur, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('couleur', $erreur->getMessage());

            return null;
        }
        session()->flash('succes', 'Couleur enregistrée : toute l’interface du campus l’utilise désormais.');

        return $this->redirectRoute('parametres.apparence');
    }

    public function retablir(ServiceApparence $apparence)
    {
        $this->authorize('apparence.modifier');
        $apparence->definirCouleur($this->entite(), null, $this->auteur());
        session()->flash('succes', 'Couleur d’origine rétablie.');

        return $this->redirectRoute('parametres.apparence');
    }

    public function updatedLogo(Entites $entites)
    {
        $this->authorize('apparence.modifier');
        $this->validate(['logo' => ['image', 'mimes:png,jpg,jpeg', 'max:4096']]);
        try {
            $entites->enregistrerImage($this->entite(), 'logo', (string) file_get_contents($this->logo->getRealPath()));
        } catch (RegleMetierException $erreur) {
            $this->addError('logo', $erreur->getMessage());

            return null;
        }
        $this->logo = null;
        session()->flash('succes', 'Logo enregistré : il figure dans le menu, sur les listes imprimées et sur les documents officiels.');

        return $this->redirectRoute('parametres.apparence');
    }

    public function retirerLogo(Entites $entites)
    {
        $this->authorize('apparence.modifier');
        $entites->retirerImage($this->entite(), 'logo');
        session()->flash('succes', 'Logo retiré.');

        return $this->redirectRoute('parametres.apparence');
    }

    private function entite(): Entite
    {
        return Entite::query()->findOrFail(app(EntiteCourante::class)->principale());
    }

    private function auteur(): User
    {
        /** @var User */
        return auth()->user();
    }

    public function render()
    {
        $normalisee = ServiceApparence::normaliser($this->couleur);

        return view('livewire.parametres.apparence', [
            'entite' => $this->entite(),
            'proposees' => ServiceApparence::PROPOSEES,
            'apercu' => $normalisee,
            'contraste' => $normalisee ? round(ServiceApparence::contraste($normalisee, '#ffffff'), 1) : null,
            'teintes' => $normalisee ? ServiceApparence::palette($normalisee) : null,
            'photoAccueilUrl' => app(PageAccueil::class)->photo(),
            'photoAccueilPerso' => app(PageAccueil::class)->chemin() !== null,
        ]);
    }
}
