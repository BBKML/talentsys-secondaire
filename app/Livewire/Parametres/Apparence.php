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
use Livewire\Attributes\Url;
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

    /** Espace dont on règle la couleur (Apparence::ESPACES). */
    #[Url(except: 'administration')]
    public string $espace = 'administration';

    public mixed $logo = null;

    /** @var array{titre: string, accroche: string, phrase: string} */
    public array $accueil = ['titre' => '', 'accroche' => '', 'phrase' => ''];

    public mixed $photoAccueil = null;

    public function mount(ServiceApparence $apparence, PageAccueil $pageAccueil): void
    {
        $this->authorize('apparence.modifier');
        if (! array_key_exists($this->espace, ServiceApparence::ESPACES)) {
            $this->espace = 'administration';
        }
        $this->couleur = $apparence->couleurEspace($this->entite()->id, $this->espace);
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

    public function choisirEspace(string $espace, ServiceApparence $apparence): void
    {
        if (! array_key_exists($espace, ServiceApparence::ESPACES)) {
            return;
        }
        $this->espace = $espace;
        $this->couleur = $apparence->couleurEspace($this->entite()->id, $espace);
        $this->resetErrorBag();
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
            $apparence->definirCouleur($this->entite(), $this->couleur, $this->auteur(), $this->espace);
        } catch (RegleMetierException $erreur) {
            $this->addError('couleur', $erreur->getMessage());

            return null;
        }
        session()->flash('succes', $this->espace === 'administration'
            ? 'Couleur principale enregistrée : l’administration et les espaces qui la suivent l’utilisent désormais.'
            : 'Couleur enregistrée pour « '.ServiceApparence::ESPACES[$this->espace].' ».');

        return $this->redirectRoute('parametres.apparence', $this->espace === 'administration' ? [] : ['espace' => $this->espace]);
    }

    public function retablir(ServiceApparence $apparence)
    {
        $this->authorize('apparence.modifier');
        $apparence->definirCouleur($this->entite(), null, $this->auteur(), $this->espace);
        session()->flash('succes', $this->espace === 'administration'
            ? 'Couleur d’origine rétablie.'
            : '« '.ServiceApparence::ESPACES[$this->espace].' » reprend la couleur principale.');

        return $this->redirectRoute('parametres.apparence', $this->espace === 'administration' ? [] : ['espace' => $this->espace]);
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
        // Famille => [nuance => nom lu par les lecteurs d'écran].
        $nuancier = collect(ServiceApparence::NUANCIER)->map(fn (array $nuances, string $famille) => collect($nuances)
            ->mapWithKeys(fn (string $hex, int $rang) => [$hex => ServiceApparence::nomNuance($famille, $rang, $hex)])->all())->all();

        return view('livewire.parametres.apparence', [
            'entite' => $this->entite(),
            'nuancier' => $nuancier,
            // Les noms des familles ne sont plus écrits sur la grille : celui de la nuance choisie l'est dessous.
            'nomChoisi' => $normalisee === null ? null : (array_merge(...array_values($nuancier))[$normalisee] ?? null),
            'espaces' => ServiceApparence::ESPACES,
            'suitPrincipale' => $this->espace !== 'administration' && app(ServiceApparence::class)->propre($this->entite()->id, $this->espace) === null,
            'apercu' => $normalisee,
            'contraste' => $normalisee ? round(ServiceApparence::contraste($normalisee, '#ffffff'), 1) : null,
            'teintes' => $normalisee ? ServiceApparence::palette($normalisee) : null,
            'photoAccueilUrl' => app(PageAccueil::class)->photo(),
            'photoAccueilPerso' => app(PageAccueil::class)->chemin() !== null,
        ]);
    }
}
