<?php

namespace App\Livewire\Parametres;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EnteteDocuments as ServiceEntete;
use App\Domaine\Socle\Services\EntiteCourante;
use Livewire\Attributes\Title;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * S2-04 : Paramètres › En-tête des documents. DRENA, IEPP, code MENA, n° d'autorisation et
 * 3 à 5 lignes d'en-tête, avec un aperçu qui suit la saisie et un bulletin d'essai en PDF.
 * Directeur et administrateur (`etablissement.entete`).
 */
#[Title('Paramètres')]
class EnteteDocuments extends Component
{
    public string $drena = '';

    public string $iepp = '';

    public string $codeMena = '';

    public string $autorisation = '';

    /** @var list<string> 4 ou 5 cases (une vide pour ajouter une ligne) ; les vides ne s'impriment pas */
    public array $lignes = [];

    public function mount(ServiceEntete $entetes): void
    {
        $this->authorize('etablissement.entete');
        $entite = $this->entite();
        $this->drena = (string) $entite->drena;
        $this->iepp = (string) $entite->iepp;
        $this->codeMena = (string) $entite->code_mena;
        $this->autorisation = (string) $entite->numero_autorisation;
        $this->lignes = $this->cases($entetes->lignes($entite));
    }

    /** « Remettre l'en-tête officiel » : les lignes par défaut, avec la DRENA saisie. */
    public function parDefaut(ServiceEntete $entetes): void
    {
        $this->lignes = $this->cases($entetes->lignesParDefaut($this->drena));
    }

    public function enregistrer(ServiceEntete $entetes): void
    {
        $this->authorize('etablissement.entete');
        $this->resetErrorBag();
        try {
            $entetes->enregistrer($this->entite(), $this->reglages(), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('lignes', $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: 'En-tête enregistré : les prochains documents l’utilisent. Les bulletins déjà validés gardent le leur.');
    }

    public function bulletinEssai(ServiceEntete $entetes): StreamedResponse
    {
        $this->authorize('etablissement.entete');
        $pdf = $entetes->bulletinEssai($this->entite(), $this->apercu($entetes));

        return response()->streamDownload(fn () => print ($pdf), 'bulletin-essai.pdf', ['Content-Type' => 'application/pdf']);
    }

    /** @return array{lignes: list<string>, etablissement: array<string, ?string>} */
    private function apercu(ServiceEntete $entetes): array
    {
        $entete = $entetes->pour($this->entite());
        $lignes = array_values(array_filter(array_map('trim', $this->lignes), fn (string $l) => $l !== ''));

        return [
            'lignes' => $lignes,
            'etablissement' => ['iepp' => trim($this->iepp) ?: null, 'code_mena' => trim($this->codeMena) ?: null, 'autorisation' => trim($this->autorisation) ?: null] + $entete['etablissement'],
        ];
    }

    /** @return array{drena: string, iepp: string, code_mena: string, numero_autorisation: string, lignes: list<string>} */
    private function reglages(): array
    {
        return ['drena' => $this->drena, 'iepp' => $this->iepp, 'code_mena' => $this->codeMena, 'numero_autorisation' => $this->autorisation, 'lignes' => $this->lignes];
    }

    /**
     * @param  list<string>  $lignes
     * @return list<string>
     */
    private function cases(array $lignes): array
    {
        return array_pad(array_slice($lignes, 0, ServiceEntete::MAX_LIGNES), min(ServiceEntete::MAX_LIGNES, max(count($lignes) + 1, ServiceEntete::MIN_LIGNES + 1)), '');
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

    public function render(ServiceEntete $entetes)
    {
        return view('livewire.parametres.entete', [
            'entite' => $this->entite(),
            'apercu' => $this->apercu($entetes),
        ]);
    }
}
