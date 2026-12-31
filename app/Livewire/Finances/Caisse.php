<?php

namespace App\Livewire\Finances;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Services\RechercheEleves;
use App\Domaine\Eleves\Services\Responsables;
use App\Domaine\Finances\Enums\StatutEncaissement;
use App\Domaine\Finances\Modeles\Encaissement;
use App\Domaine\Finances\Modeles\ModePaiement;
use App\Domaine\Finances\Modeles\MouvementCaisse;
use App\Domaine\Finances\Modeles\SessionCaisse;
use App\Domaine\Finances\Services\ComptesEleves;
use App\Domaine\Finances\Services\Encaissements;
use App\Domaine\Finances\Services\SessionsCaisse;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Support\Montant;
use App\Livewire\Concerns\EnvoieParWhatsApp;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Caisse')]
class Caisse extends Component
{
    use EnvoieParWhatsApp;

    public string $recherche = '';

    #[Locked]
    public ?int $inscriptionId = null;

    #[Locked]
    public string $cleIdempotence = '';

    public string $montant = '';

    public string $modePaiementId = '';

    public string $reference = '';

    public string $banque = '';

    public string $dateValeur = '';

    public string $payePar = '';

    public string $fondInitial = '';

    public string $especesComptees = '';

    public string $commentaireEcart = '';

    public bool $clotureOuverte = false;

    #[Locked]
    public ?int $recuCree = null;

    /** Répartition saisie par le caissier (D10) : echeance_id => montant ; vide = automatique. */
    public array $repartition = [];

    public bool $repartitionManuelle = false;

    #[Locked]
    public ?int $recuAAnnuler = null;

    public string $motifAnnulation = '';

    public function mount(SessionsCaisse $sessions, Encaissements $encaissements): void
    {
        $this->authorize('caisse.gerer');
        $this->authorize('encaissements.creer');
        $this->cleIdempotence = (string) Str::uuid();
        // S3-05 : tuile « Clôturer la caisse du jour » de l'accueil.
        $this->clotureOuverte = request()->boolean('cloturer');
        // « Encaisser » de la page Paiements des élèves (31/12/2026) : l'élève est déjà choisi ; caisse fermée, il attend
        // dans la recherche, affichée dès l'ouverture.
        if (($id = request()->integer('inscription')) > 0) {
            $this->recherche = $this->inscriptionChoisie($id)->eleve->matricule;
            if ($sessions->ouvertePour($this->auteur()) !== null) {
                $this->selectionner($id, $encaissements);
            }
        }
    }

    public function selectionner(int $inscriptionId, Encaissements $encaissements): void
    {
        $inscription = $this->inscriptionChoisie($inscriptionId);
        $this->inscriptionId = $inscription->id;
        $this->cleIdempotence = (string) Str::uuid();
        $this->recuCree = null;
        $this->repartitionAutomatique();
        $this->montant = $this->montantEchu($encaissements, $inscription);

        $mode = ModePaiement::query()->actifs()->firstWhere('est_especes', true);
        $this->modePaiementId = (string) ($mode->id ?? '');

        $this->resetErrorBag();
    }

    public function ouvrirCaisse(SessionsCaisse $sessions): void
    {
        $this->authorize('caisse.gerer');
        $fond = Montant::lire($this->fondInitial);
        if ($fond === null) {
            $this->addError('fondInitial', 'Saisissez un montant entier positif ou nul en FCFA, sans décimales.');

            return;
        }

        try {
            $sessions->ouvrir($this->auteur(), $fond);
            $this->fondInitial = '';
            $this->dispatch('notifier', message: 'Caisse ouverte.');
        } catch (RegleMetierException $erreur) {
            $this->addError('fondInitial', $erreur->getMessage());
        }
    }

    public function encaisser(Encaissements $encaissements): void
    {
        $this->authorize('encaissements.creer');
        if ($this->inscriptionId === null) {
            $this->addError('paiement', 'Choisissez un élève avant de saisir un paiement.');

            return;
        }
        $montant = Montant::lire($this->montant);
        if ($montant === null || $montant < 1) {
            $this->addError('montant', 'Saisissez un montant entier supérieur à zéro FCFA, sans décimales.');

            return;
        }
        $this->validate([
            'modePaiementId' => ['required', 'integer'],
            'dateValeur' => ['nullable', 'date_format:Y-m-d'],
        ], [
            'modePaiementId.required' => 'Choisissez un mode de paiement.',
            'dateValeur.date_format' => 'Saisissez une date de valeur valide.',
        ]);

        try {
            $recu = $encaissements->encaisser(
                $this->inscriptionChoisie($this->inscriptionId),
                ModePaiement::query()->actifs()->findOrFail((int) $this->modePaiementId),
                $montant,
                $this->cleIdempotence,
                $this->auteur(),
                repartition: $this->repartitionManuelle
                    ? array_filter($this->repartition, fn ($part) => (int) Montant::lire($part) > 0)
                    : [],
                reference: $this->reference,
                banque: $this->banque,
                dateValeur: $this->dateValeur !== '' ? CarbonImmutable::createFromFormat('Y-m-d', $this->dateValeur) : null,
                payePar: $this->payePar,
            );
        } catch (RegleMetierException $erreur) {
            $this->addError('paiement', $erreur->getMessage());

            return;
        }

        $this->recuCree = $recu->id;
        $this->repartitionAutomatique();
        $this->cleIdempotence = (string) Str::uuid();
        $this->reference = '';
        $this->banque = '';
        $this->dateValeur = '';
        $this->montant = $this->montantEchu($encaissements, $this->inscriptionChoisie($this->inscriptionId));
        $this->dispatch('notifier', message: "Paiement enregistré, reçu {$recu->numero_recu}.");
    }

    /** D10 : le caissier reprend la répartition proposée et la modifie avant de valider. */
    public function modifierRepartition(Encaissements $encaissements): void
    {
        $this->authorize('encaissements.creer');
        $inscription = $this->inscriptionId !== null ? $this->inscriptionChoisie($this->inscriptionId) : null;
        if ($inscription === null) {
            return;
        }
        $parts = collect($encaissements->apercuRepartition($inscription, (int) Montant::lire($this->montant)))
            ->mapWithKeys(fn (array $ligne) => [$ligne['echeance']->id => (string) $ligne['part']]);
        $this->repartition = $encaissements->echeancesDisponibles($inscription)
            ->mapWithKeys(fn ($echeance) => [$echeance->id => $parts->get($echeance->id, '')])->all();
        $this->repartitionManuelle = true;
    }

    public function repartitionAutomatique(): void
    {
        $this->repartition = [];
        $this->repartitionManuelle = false;
    }

    /** P-CPT-3 : annulation immédiate sous 30 minutes dans sa caisse ouverte, sinon demande à la direction (D6). */
    public function demanderAnnulation(int $id): void
    {
        $this->authorize('encaissements.annuler');
        $this->resetErrorBag('annulation');
        $this->recuAAnnuler = $id;
        $this->motifAnnulation = '';
    }

    public function annulerRecu(Encaissements $encaissements): void
    {
        $this->authorize('encaissements.annuler');
        try {
            $demande = $encaissements->annuler(Encaissement::query()->findOrFail($this->recuAAnnuler), $this->motifAnnulation, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('annulation', $erreur->getMessage());

            return;
        }

        $this->recuAAnnuler = null;
        $this->dispatch('notifier', message: $demande === null
            ? 'Reçu annulé : il garde son numéro et la somme sort de votre caisse.'
            : 'Demande d’annulation envoyée à la direction : le reçu reste valable jusqu’à sa décision.');
    }

    public function fermerAnnulation(): void
    {
        $this->recuAAnnuler = null;
    }

    public function cloturer(SessionsCaisse $sessions): void
    {
        $this->authorize('caisse.gerer');
        $montant = Montant::lire($this->especesComptees);
        if ($montant === null) {
            $this->addError('cloture', 'Saisissez le montant des espèces comptées en FCFA, sans décimales.');

            return;
        }

        try {
            $sessions->cloturer($this->sessionOuverte(), $this->auteur(), $montant, $this->commentaireEcart);
        } catch (RegleMetierException $erreur) {
            $this->addError('cloture', $erreur->getMessage());

            return;
        }

        $this->especesComptees = '';
        $this->commentaireEcart = '';
        $this->dispatch('notifier', message: 'Caisse fermée.');
    }

    public function ouvrirCloture(): void
    {
        $this->authorize('caisse.gerer');
        $this->clotureOuverte = true;
        $this->resetErrorBag();
    }

    public function fermerCloture(): void
    {
        $this->clotureOuverte = false;
        $this->resetErrorBag();
    }

    public function fermerEncaissement(): void
    {
        $this->inscriptionId = null;
        $this->recuCree = null;
        $this->reset('montant', 'reference', 'banque', 'dateValeur', 'payePar');
        $this->resetErrorBag();
    }

    public function render(RechercheEleves $rechercheEleves, SessionsCaisse $sessions, Encaissements $encaissements, ComptesEleves $comptes, Responsables $responsables)
    {
        $utilisateur = $this->auteur();
        $session = $sessions->ouvertePour($utilisateur);
        $annee = AnneeScolaire::active();
        $resultats = $this->resultats($rechercheEleves, $encaissements, $annee)->map(function (array $trouve) use ($encaissements) {
            $dues = $encaissements->echeancesDisponibles($trouve['inscription']);

            return $trouve + [
                'sansFrais' => ! $trouve['ancien'] && ! $trouve['inscription']->obligations()->exists(),
                'reste' => (int) $dues->sum(fn ($echeance) => $echeance->reste()),
                'echu' => (int) $dues->filter(fn ($echeance) => $echeance->estEchue())->sum(fn ($echeance) => $echeance->reste()),
            ];
        });
        $inscription = $this->inscriptionId !== null ? $this->inscriptionChoisie($this->inscriptionId) : null;
        $echeances = $inscription ? $encaissements->echeancesDisponibles($inscription) : collect();
        $situation = $inscription ? $comptes->situation($inscription) : null;
        $idsEspeces = ModePaiement::query()->where('est_especes', true)->pluck('id');
        $especesAttendu = $session === null ? 0 : $session->fond_initial + (int) MouvementCaisse::query()
            ->where('session_caisse_id', $session->id)->whereIn('mode_paiement_id', $idsEspeces)->sum('montant');
        $montantSaisi = Montant::lire($this->montant);
        // Frères et sœurs inscrits cette année : un parent paie souvent pour plusieurs enfants (un reçu par élève).
        $fratrie = collect();
        if ($inscription !== null && $annee !== null) {
            $ids = $inscription->eleve->responsabilites()->with('tuteur')->get()
                ->flatMap(fn ($r) => $responsables->enfants($r->tuteur)['visibles']->pluck('id'))
                ->unique()->reject(fn ($id) => $id === $inscription->eleve_id);
            $fratrie = Inscription::query()->actives()->where('annee_scolaire_id', $annee->id)->whereIn('eleve_id', $ids)
                ->with(['eleve', 'classe'])->get()
                ->map(fn (Inscription $soeur) => ['inscription' => $soeur, 'echu' => $encaissements->echeancesDisponibles($soeur)
                    ->filter(fn ($e) => $e->estEchue())->sum(fn ($e) => $e->reste())]);
        }
        $valides = Encaissement::query()->where('encaisse_le', '>=', today())->where('encaisse_le', '<', today()->addDay())->where('statut', StatutEncaissement::Valide);
        $total = (int) (clone $valides)->sum('montant');
        $especes = (int) (clone $valides)->whereHas('modePaiement', fn ($q) => $q->where('est_especes', true))->sum('montant');

        return view('livewire.finances.caisse', [
            'session' => $session,
            'especesAttendu' => $especesAttendu,
            'annee' => $annee,
            'resultats' => $resultats,
            'inscription' => $inscription,
            'ancien' => $inscription !== null && ($inscription->etat !== EtatInscription::Active || ($annee !== null && $inscription->anneeScolaire->date_debut->lt($annee->date_debut))),
            'echeances' => $echeances,
            'situation' => $situation,
            'modes' => ModePaiement::query()->actifs()->get(),
            'recus' => Encaissement::query()->with(['inscription.eleve', 'inscription.classe', 'modePaiement'])
                ->where('encaisse_le', '>=', today())->where('encaisse_le', '<', today()->addDay())->orderByDesc('id')->limit(8)->get(),
            'totalJour' => $total,
            'especesJour' => $especes,
            'horsEspecesJour' => $total - $especes,
            'apercu' => $inscription && $montantSaisi ? $encaissements->apercuRepartition($inscription, $montantSaisi) : [],
            'totalManuel' => collect($this->repartition)->sum(fn ($part) => (int) Montant::lire($part)),
            'fratrie' => $fratrie,
            'recuAnnule' => $this->recuAAnnuler ? Encaissement::query()->with('inscription.eleve')->find($this->recuAAnnuler) : null,
            'derniereSession' => $session === null
                ? SessionCaisse::query()->where('caissier_id', $utilisateur->id)->whereNotNull('cloturee_le')->orderByDesc('cloturee_le')->first()
                : null,
        ]);
    }

    /** @return SupportCollection<int, array{inscription: Inscription, suggestion: bool, ancien: bool}> */
    private function resultats(RechercheEleves $rechercheEleves, Encaissements $encaissements, ?AnneeScolaire $annee): SupportCollection
    {
        if ($annee === null || mb_strlen(trim($this->recherche)) < 2) {
            return collect();
        }

        $eleves = tap(Eleve::query()->visibles(), fn ($requete) => $rechercheEleves->filtrer($requete, $this->recherche))
            ->orderBy('nom')->orderBy('prenoms')->limit(10)->pluck('id');

        $trouvees = Inscription::query()->actives()
            ->where('annee_scolaire_id', $annee->id)
            ->whereIn('eleve_id', $eleves)
            ->with(['eleve', 'classe'])
            ->orderBy('classe_id')->get();

        $exactes = $trouvees->map(fn (Inscription $inscription) => ['inscription' => $inscription, 'suggestion' => false, 'ancien' => false])->toBase()
            // Partis ou non réinscrits qui doivent encore de l'argent : ils peuvent venir payer (31/12/2026).
            ->concat($encaissements->anciensDebiteurs($eleves->all(), $annee)
                ->map(fn (Inscription $inscription) => ['inscription' => $inscription, 'suggestion' => false, 'ancien' => true])->toBase());
        if ($exactes->count() >= RechercheEleves::SEUIL_SUGGESTIONS) {
            return $exactes;
        }

        // S3-06 : « Vous cherchiez peut-être : » noms proches parmi les inscrits de l'année.
        $proches = $rechercheEleves->suggestions(
            Eleve::query()->whereHas('inscriptions', fn ($q) => $q->actives()->where('annee_scolaire_id', $annee->id)),
            $this->recherche,
            $trouvees->pluck('eleve_id')->all(),
        )->modelKeys();
        $suggestions = $proches === [] ? new Collection : Inscription::query()->actives()
            ->where('annee_scolaire_id', $annee->id)
            ->whereIn('eleve_id', $proches)
            ->with(['eleve', 'classe'])->get()
            ->sortBy(fn (Inscription $inscription) => array_search($inscription->eleve_id, $proches, true));

        return $exactes->concat($suggestions->map(fn (Inscription $inscription) => ['inscription' => $inscription, 'suggestion' => true, 'ancien' => false]))->values();
    }

    /** L'inscription de l'année ou, pour un élève parti ou non réinscrit, sa dernière (31/12/2026). */
    private function inscriptionChoisie(int $id): Inscription
    {
        return app(Encaissements::class)->inscriptionAEncaisser(
            Inscription::query()->with(['eleve', 'classe', 'anneeScolaire'])->findOrFail($id),
        );
    }

    /** Montant proposé : tout ce qui est échu, dettes des années passées comprises. */
    private function montantEchu(Encaissements $encaissements, Inscription $inscription): string
    {
        return (string) $encaissements->echeancesDisponibles($inscription)
            ->filter(fn ($echeance) => $echeance->estEchue())
            ->sum(fn ($echeance) => $echeance->reste());
    }

    private function sessionOuverte(): SessionCaisse
    {
        $session = app(SessionsCaisse::class)->ouvertePour($this->auteur());
        abort_if($session === null, 404);

        return $session;
    }

    private function auteur(): User
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }

        return $utilisateur;
    }
}
