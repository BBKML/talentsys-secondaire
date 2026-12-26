<?php

namespace App\Livewire\Inscriptions;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Services\ImportEleves;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Portail\Services\AccesEleves;
use App\Domaine\Portail\Services\AccesInscription;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Livewire\Concerns\ChoisitUneAnnee;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Import initial (ELV-12, CA-ELV-04) : modèle, aperçu complet avec rapport
 * d'erreurs, puis import ; photos par lot. L'analyse est gardée côté serveur.
 * Portail (25/12/2026) : un import n'ouvre rien (des centaines de comptes d'un coup) ; il s'ouvre
 * ensuite classe par classe ici même (coupons des élèves, liens des parents qui ont un e-mail).
 */
#[Title('Import des élèves')]
class Import extends Component
{
    use ChoisitUneAnnee;
    use WithFileUploads;

    public mixed $fichier = null;

    public mixed $archive = null;

    /** Clé de l'analyse en cache : rien n'est importé tant qu'on n'a pas confirmé. */
    #[Locked]
    public ?string $analyse = null;

    #[Locked]
    public ?int $importes = null;

    /** @var array{importees: int, inconnues: list<string>}|null */
    #[Locked]
    public ?array $photos = null;

    /** @var list<string> ce que l'ouverture du portail d'une classe n'a pas pu faire */
    #[Locked]
    public array $notesPortail = [];

    public function mount(): void
    {
        $this->authorize('inscriptions.creer');
    }

    public function analyser(ImportEleves $import): void
    {
        $this->authorize('inscriptions.creer');
        $this->validate(['fichier' => ['required', 'file', 'extensions:xlsx', 'max:20480']], attributes: ['fichier' => 'fichier Excel']);
        $this->importes = null;

        try {
            $annee = $this->annee() ?? throw new RegleMetierException("Choisissez l'année des inscriptions.");
            $annee->exigerModifiable();
            $resultat = $import->analyser($this->fichier->getRealPath(), $annee);
        } catch (RegleMetierException $erreur) {
            $this->addError('fichier', $erreur->getMessage());

            return;
        }

        $this->annulerAnalyse();
        $this->analyse = (string) Str::uuid();
        Cache::put($this->cle(), $resultat + ['annee_id' => $annee->id], now()->addHour());
        $this->fichier = null;
    }

    public function importer(ImportEleves $import): void
    {
        $this->authorize('inscriptions.creer');
        $resultat = $this->resultat();
        $auteur = Auth::user();
        if (! $auteur instanceof User) {
            abort(403);
        }

        if ($resultat === null || $resultat['annee_id'] !== $this->annee()?->id) {
            $this->addError('fichier', "L'aperçu a expiré : déposez à nouveau le fichier.");
            $this->analyse = null;

            return;
        }

        try {
            $this->importes = $import->importer($resultat['lignes'], $auteur);
        } catch (RegleMetierException $erreur) {
            $this->addError('fichier', $erreur->getMessage());

            return;
        }

        $this->annulerAnalyse();
    }

    public function annulerAnalyse(): void
    {
        if ($this->analyse !== null) {
            Cache::forget($this->cle());
        }
        $this->analyse = null;
    }

    public function importerPhotos(ImportEleves $import): void
    {
        $this->authorize('eleves.modifier');
        $this->validate(['archive' => ['required', 'file', 'extensions:zip', 'max:102400']], attributes: ['archive' => 'archive des photos']);

        try {
            $this->photos = $import->photos($this->archive->getRealPath());
        } catch (RegleMetierException $erreur) {
            $this->addError('archive', $erreur->getMessage());

            return;
        }

        $this->archive = null;
    }

    /** Ouvre le portail d'une classe de l'année active et télécharge les coupons des élèves. */
    public function ouvrirPortailClasse(int $classeId, AccesInscription $acces, AccesEleves $eleves)
    {
        $this->authorize('portail.ouvrir');
        $auteur = Auth::user();
        if (! $auteur instanceof User) {
            abort(403);
        }
        $annee = AnneeScolaire::active();
        $classe = $annee ? Classe::query()->where('annee_scolaire_id', $annee->id)->find($classeId) : null;
        abort_if($classe === null, 404);
        $inscriptions = Inscription::query()->with('eleve')->where('classe_id', $classe->id)->where('etat', EtatInscription::Active)->get();

        $bilan = $acces->ouvrirPlusieurs($inscriptions, $auteur);
        $this->notesPortail = $bilan['notes'];
        $resume = trim(AccesInscription::resume($bilan));
        $this->dispatch('notifier', message: $classe->nom.' : '.($resume !== '' ? $resume : 'rien de plus à ouvrir.'));
        if ($bilan['coupons'] === []) {
            return null;
        }
        $pdf = $eleves->couponsPdf(
            'Accès au portail · '.$classe->nom,
            'Élèves de '.$classe->nom.' qui n’avaient pas encore de compte. Découpez et remettez à chaque élève son coupon.',
            $bilan['coupons'],
            Entite::query()->findOrFail($classe->entite_id),
            $annee,
        );

        return response()->streamDownload(fn () => print ($pdf), 'codes-portail-'.Str::slug($classe->nom).'.pdf', ['Content-Type' => 'application/pdf']);
    }

    private function cle(): string
    {
        return 'import-eleves:'.Auth::id().':'.$this->analyse;
    }

    /** @return array{lignes: list<array{ligne: int, donnees: array<string, mixed>, erreurs: list<string>}>, valides: int, erreurs: int, annee_id: int}|null */
    private function resultat(): ?array
    {
        return $this->analyse ? Cache::get($this->cle()) : null;
    }

    public function render()
    {
        $resultat = $this->resultat();
        $lignes = collect($resultat['lignes'] ?? []);

        return view('livewire.inscriptions.import', [
            'annee' => $this->annee(),
            'annees' => $this->anneesProposees()->reject->estCloturee(),
            'resultat' => $resultat,
            'enErreur' => $lignes->filter(fn (array $l) => $l['erreurs'] !== [])->values(),
            'apercu' => $lignes->filter(fn (array $l) => $l['erreurs'] === [])->take(20)->values(),
            'classesAOuvrir' => ! $resultat && Auth::user()?->can('portail.ouvrir')
                ? app(AccesInscription::class)->classesAOuvrir(app(EntiteCourante::class)->principale() ?? 0) : [],
        ]);
    }
}
