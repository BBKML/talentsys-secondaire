<?php

namespace App\Livewire\VieScolaire;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\VieScolaire\Modeles\Absence;
use App\Domaine\VieScolaire\Modeles\DemandeJustification;
use App\Domaine\VieScolaire\Modeles\MotifAbsence;
use App\Domaine\VieScolaire\Services\Absences;
use App\Domaine\VieScolaire\Services\AssiduiteJour;
use App\Domaine\VieScolaire\Services\JustificationsEnLigne;
use App\Domaine\VieScolaire\Services\NotificationsAbsences;
use App\Livewire\Concerns\EnvoieParWhatsApp;
use App\Livewire\Concerns\ProposeAnnulation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

/**
 * Vie scolaire, vue du jour (P-SUR-1, P-SUR-2, VIE-04) : retards à l'entrée (carte
 * scolaire ou nom), absents par classe avec le numéro du parent, appels non faits,
 * justificatifs en attente, e-mails aux parents. En lecture pour la direction et le secrétariat.
 */
#[Title('Vie scolaire')]
class VueDuJour extends Component
{
    use EnvoieParWhatsApp;
    use ProposeAnnulation;
    use WithFileUploads;

    #[Url(except: '')]
    public string $date = '';

    public string $recherche = '';

    /** Dernier retard enregistré : son billet d'entrée. */
    #[Locked]
    public ?int $dernierRetard = null;

    /** null ou « justifier » */
    public ?string $panneau = null;

    /** @var list<int> */
    public array $aJustifier = [];

    /** @var array{motif?: mixed, commentaire?: string} */
    public array $justification = [];

    public ?TemporaryUploadedFile $justificatif = null;

    /** Demande en ligne à refuser (panneau « refuser »). */
    #[Locked]
    public ?int $demandeARefuser = null;

    public string $motifRefus = '';

    public function mount(): void
    {
        $this->authorize('absences.voir');
        if ($this->date === '') {
            $this->date = CarbonImmutable::today()->toDateString();
        }
        // Depuis la fiche élève (P-SUR-3) : les absences cochées à justifier.
        $ids = array_filter(array_map('intval', explode(',', (string) request()->query('justifier', ''))));
        if ($ids !== [] && Auth::user()?->can('absences.gerer')) {
            $this->ouvrirJustification(array_values($ids));
        }
    }

    public function retard(int $inscriptionId, Absences $absences): void
    {
        $this->authorize('absences.gerer');
        $this->executer(fn () => $absences->retardEntree(Inscription::query()->findOrFail($inscriptionId), CarbonImmutable::now(), $this->auteur()));
    }

    /** VIE-10 : contenu du QR lu sur la carte scolaire. */
    public function scanner(string $contenu, Absences $absences): void
    {
        $this->authorize('absences.gerer');
        $this->executer(fn () => $absences->retardEntree($absences->eleveParCarte($contenu), CarbonImmutable::now(), $this->auteur()));
    }

    /** @param  list<int>  $ids */
    public function ouvrirJustification(array $ids): void
    {
        $this->authorize('absences.gerer');
        $this->resetErrorBag();
        // Les identifiants arrivent du navigateur : on les ramène à des entiers.
        $this->aJustifier = array_map('intval', $ids);
        $this->justification = ['motif' => MotifAbsence::query()->where('actif', true)->orderBy('libelle')->value('id'), 'commentaire' => ''];
        $this->justificatif = null;
        $this->panneau = 'justifier';
    }

    public function justifier(Absences $absences): void
    {
        $this->authorize('absences.gerer');
        $this->validate(
            ['justificatif' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120']],
            ['justificatif.mimes' => 'Joignez une photo JPG, PNG ou un PDF.', 'justificatif.max' => 'Le justificatif ne doit pas dépasser 5 Mo.'],
        );
        try {
            $avant = $absences->instantaneJustification($this->aJustifier);
            $chemin = $this->justificatif?->store('vie-scolaire/justificatifs', 'local');
            $nombre = $absences->justifier($this->aJustifier, (int) ($this->justification['motif'] ?? 0), $this->justification['commentaire'] ?? null,
                is_string($chemin) ? $chemin : null, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('justification', $erreur->getMessage());

            return;
        }
        $this->panneau = null;
        $this->proposerAnnulation("$nombre absence(s) ou retard(s) justifié(s).", 'justification', ['avant' => $avant]);
    }

    /**
     * UX-07 : les absences retrouvent leur état d'avant la justification.
     *
     * @param  array{avant: list<array<string, mixed>>}  $donnees
     */
    protected function annulationJustification(array $donnees): void
    {
        app(Absences::class)->restaurerJustification($donnees['avant'], $this->auteur());
        $this->dispatch('notifier', message: 'Justification annulée.');
    }

    /**
     * UX-07 : retrait du retard qui vient d'être enregistré.
     *
     * @param  array{absence: int}  $donnees
     */
    protected function annulationRetard(array $donnees): void
    {
        try {
            app(Absences::class)->annulerRetard(Absence::query()->findOrFail($donnees['absence']), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dernierRetard = null;
        $this->dispatch('notifier', message: 'Retard annulé.');
    }

    public function prevenir(int $inscriptionId, NotificationsAbsences $notifications, EntiteCourante $entite): void
    {
        $this->authorize('absences.gerer');
        $this->compteRendu($notifications->notifier($entite->pourSaisie(), $this->jour(), [$inscriptionId]));
    }

    public function prevenirTous(NotificationsAbsences $notifications, EntiteCourante $entite): void
    {
        $this->authorize('absences.gerer');
        $this->compteRendu($notifications->notifier($entite->pourSaisie(), $this->jour()));
    }

    /** Justification envoyée par la famille depuis le portail : acceptée, l'absence devient justifiée. */
    public function accepterDemande(int $demande, JustificationsEnLigne $justifications): void
    {
        $this->authorize('absences.gerer');
        try {
            $nombre = $justifications->accepter(DemandeJustification::query()->findOrFail($demande), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: "Justification acceptée : $nombre absence(s) ou retard(s) justifié(s).");
    }

    public function ouvrirRefus(int $demande): void
    {
        $this->authorize('absences.gerer');
        $this->resetErrorBag();
        $this->demandeARefuser = $demande;
        $this->motifRefus = '';
        $this->panneau = 'refuser';
    }

    public function refuserDemande(JustificationsEnLigne $justifications): void
    {
        $this->authorize('absences.gerer');
        $this->resetErrorBag();
        try {
            $justifications->refuser(DemandeJustification::query()->findOrFail((int) $this->demandeARefuser), $this->motifRefus, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('motifRefus', $erreur->getMessage());

            return;
        }
        $this->panneau = null;
        $this->demandeARefuser = null;
        $this->dispatch('notifier', message: 'Justification refusée : la famille voit votre réponse sur le portail.');
    }

    public function fermerPanneau(): void
    {
        $this->panneau = null;
    }

    /** @param  array{envoyes: int, deja: int, sans_contact: list<string>}  $resultat */
    private function compteRendu(array $resultat): void
    {
        $this->dispatch('notifier', ton: $resultat['sans_contact'] === [] ? 'succes' : 'attention', message: $resultat['envoyes'].' message(s) mis en envoi'
            .($resultat['deja'] > 0 ? ', '.$resultat['deja'].' parent(s) déjà prévenu(s) aujourd’hui' : '')
            .($resultat['sans_contact'] !== [] ? '. Sans adresse ni numéro joignable : '.implode(', ', $resultat['sans_contact']) : '').'.');
    }

    private function executer(callable $action): void
    {
        try {
            $absence = $action();
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dernierRetard = $absence->id;
        $this->recherche = '';
        $this->proposerAnnulation('Retard de '.$absence->minutes.' min enregistré.', 'retard', ['absence' => $absence->id]);
    }

    private function jour(): CarbonImmutable
    {
        try {
            return CarbonImmutable::createFromFormat('!Y-m-d', $this->date) ?: CarbonImmutable::today();
        } catch (Throwable) {
            return CarbonImmutable::today();
        }
    }

    private function auteur(): User
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }

        return $utilisateur;
    }

    public function render(AssiduiteJour $assiduite, EntiteCourante $entite)
    {
        $annee = AnneeScolaire::active();
        $terme = trim($this->recherche);
        $gestion = $this->auteur()->can('absences.gerer');

        return view('livewire.vie-scolaire.vue-du-jour', [
            'annee' => $annee,
            'vue' => $annee ? $assiduite->vue($annee, $this->jour(), $entite->pourSaisie()) : null,
            'gestion' => $gestion,
            'trouves' => $gestion && mb_strlen($terme) >= 2 && $annee
                ? Inscription::query()->actives()->with(['eleve', 'classe'])->where('annee_scolaire_id', $annee->id)
                    ->whereHas('eleve', fn ($q) => $q->where('nom', 'like', "%$terme%")->orWhere('prenoms', 'like', "%$terme%")->orWhere('matricule', 'like', "%$terme%"))
                    ->limit(8)->get()
                : collect(),
            'motifs' => MotifAbsence::query()->where('actif', true)->orderBy('libelle')->get(),
            'aujourdhui' => $this->jour()->isToday(),
            // Justifications déposées en ligne par les familles (portail).
            'demandesEnLigne' => app(JustificationsEnLigne::class)->enAttente(),
        ]);
    }
}
