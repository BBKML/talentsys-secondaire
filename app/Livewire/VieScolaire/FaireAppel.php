<?php

namespace App\Livewire\VieScolaire;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\EmploisDuTemps\Modeles\CoursPlanifie;
use App\Domaine\EmploisDuTemps\Services\EmploisDuTemps;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\Calendrier;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\VieScolaire\Enums\DemiJournee;
use App\Domaine\VieScolaire\Modeles\Appel;
use App\Domaine\VieScolaire\Services\Absences;
use App\Domaine\VieScolaire\Services\Appels;
use App\Livewire\Concerns\ProposeAnnulation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Throwable;

/**
 * Appel (P-ENS-2, VIE-01) : la classe, le créneau, puis la liste des élèves, tous
 * présents par défaut ; un seul envoi à la validation. L'enseignant fait l'appel de
 * ses classes le jour même ou en retard (délai réglable, appel papier recopié) ; la vie
 * scolaire, de toute classe et à toute date passée.
 */
#[Title('Appel')]
class FaireAppel extends Component
{
    use ProposeAnnulation;

    #[Url(except: null)]
    public ?int $classe = null;

    #[Url(except: '')]
    public string $creneau = '';

    #[Url(except: '')]
    public string $date = '';

    #[Locked]
    public ?int $appelId = null;

    /** Séance de l'emploi du temps choisie (L6). */
    #[Url(except: null)]
    public ?int $seance = null;

    /** Durée du cours, en minutes, quand l'emploi du temps ne la donne pas. */
    public ?int $dureeCours = null;

    public function mount(Absences $absences, Appels $appels, EntiteCourante $entite): void
    {
        $this->autoriser();
        $this->date = $this->date !== '' && ($appels->toutesDates($this->auteur()) || $appels->joursDeRetard($entite->principale()) > 0) ? $this->date : CarbonImmutable::today()->toDateString();
        if ($this->creneau === '') {
            $maintenant = CarbonImmutable::now()->format('H:i');
            $entiteId = $entite->principale();
            $this->creneau = $appels->mode($entiteId) === 'seance' ? $maintenant : $absences->demiJourneeA($maintenant, $entiteId)->value;
        }
        // P-ENS-2 : « la séance en cours » de l'emploi du temps publié, si elle existe.
        if ($this->seance === null && $appels->mode($entite->principale()) === 'seance') {
            $maintenant = CarbonImmutable::now()->format('H:i:s');
            $enCours = $this->seancesDuJour()->first(fn (CoursPlanifie $c) => $c->creneau->heure_debut <= $maintenant && $c->creneau->heure_fin > $maintenant);
            if ($enCours !== null) {
                $this->choisirSeance($enCours->id);
            }
        }
    }

    public function choisirSeance(int $id): void
    {
        $seance = $this->seancesDuJour()->firstWhere('id', $id);
        if ($seance === null) {
            return;
        }
        $this->seance = $seance->id;
        $this->classe = $seance->classe_id;
        $this->creneau = $seance->creneau->debut();
    }

    public function ouvrir(Appels $appels): void
    {
        $this->autoriser();
        try {
            $classe = Classe::query()->find($this->classe) ?? throw new RegleMetierException('Choisissez la classe.');
            $seance = $this->seance !== null ? $this->seancesDuJour()->firstWhere('id', $this->seance) : null;
            if ($seance !== null && ($seance->classe_id !== $classe->id || $seance->creneau->debut() !== $this->creneau)) {
                $seance = null;
            }
            $appel = $appels->ouvrir($classe, $this->jour(), $this->creneau, $this->auteur(), $seance);
            $this->appelId = $appel->id;
            $this->dureeCours = $appel->minutes;
        } catch (RegleMetierException $erreur) {
            $this->addError('appel', $erreur->getMessage());
        }
    }

    /** La durée choisie en haut de la feuille s'applique tout de suite, même à un appel déjà validé. */
    public function updatedDureeCours(): void
    {
        $this->autoriser();
        $appels = app(Appels::class);
        $appel = Appel::query()->findOrFail($this->appelId);
        try {
            $appels->changerDuree($appel, (int) $this->dureeCours, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dureeCours = Appel::query()->findOrFail($this->appelId)->minutes;
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: 'Durée du cours : '.$appels->durees($appel->entite_id)[$appel->minutes].'.'
            .($appel->valide_le !== null ? ' Les absences déjà notées sont recalculées.' : ''));
    }

    /** @param  array<int|string, array{statut?: mixed, minutes?: mixed}>  $saisies */
    public function valider(array $saisies, Appels $appels): void
    {
        $this->autoriser();
        try {
            $appel = Appel::query()->findOrFail($this->appelId);
            $avant = $appels->instantane($appel);
            $compte = $appels->valider($appel, $saisies, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->proposerAnnulation('Appel validé : '.$compte['absents'].' absent(s), '.$compte['retards'].' retard(s).', 'appel', ['appel' => $appel->id, 'avant' => $avant]);
    }

    /**
     * UX-07 : l'appel retrouve son état d'avant la validation.
     *
     * @param  array{appel: int, avant: array{valide_le: string|null, fait_par: int|null, minutes: int, absences: list<array<string, mixed>>}}  $donnees
     */
    protected function annulationAppel(array $donnees): void
    {
        try {
            app(Appels::class)->restaurer(Appel::query()->findOrFail($donnees['appel']), $donnees['avant'], $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dureeCours = $donnees['avant']['minutes'];
        $this->dispatch('notifier', message: 'Validation annulée : l’appel est revenu à son état précédent.');
    }

    public function changer(): void
    {
        $this->appelId = null;
        $this->resetErrorBag();
    }

    /**
     * Les séances de l'enseignant aujourd'hui, d'après l'emploi du temps publié.
     *
     * @return Collection<int, CoursPlanifie>
     */
    private function seancesDuJour()
    {
        $personnel = $this->auteur()->personnel_id;
        if ($personnel === null || ! $this->jour()->isToday()) {
            return collect();
        }

        return app(EmploisDuTemps::class)->seancesDuJour($personnel, $this->jour());
    }

    private function jour(): CarbonImmutable
    {
        try {
            return CarbonImmutable::createFromFormat('!Y-m-d', $this->date) ?: CarbonImmutable::today();
        } catch (Throwable) {
            return CarbonImmutable::today();
        }
    }

    /** L'enseignant (ses classes) ou qui recopie les appels passés (« appels.rattraper »). */
    private function autoriser(): void
    {
        if (! $this->auteur()->can('appels.faire') && ! $this->auteur()->can('appels.rattraper')) {
            abort(403);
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

    public function render(Appels $appels, EntiteCourante $entite, Calendrier $calendrier)
    {
        $annee = AnneeScolaire::active();
        $classes = $annee ? $appels->classesPour($this->auteur(), $annee, $this->jour()) : collect();
        if ($classes->isNotEmpty() && ! $classes->contains('id', $this->classe)) {
            $this->classe = $classes->first()->id;
        }
        $appel = $this->appelId ? Appel::query()->with('classe')->find($this->appelId) : null;
        $feuille = $appel ? $appels->feuille($appel) : [];

        $durees = $appel !== null && $appels->dureeAuChoix($appel) ? $appels->durees($appel->entite_id) : [];
        if ($appel !== null && $durees !== [] && ! isset($durees[$appel->minutes])) {
            // L'heure de cours a changé dans les réglages depuis cet appel : sa durée reste affichée.
            $durees = [$appel->minutes => 'Durée actuelle ('.Absences::dureeEnClair($appel->minutes).')'] + $durees;
        }

        return view('livewire.vie-scolaire.appel', [
            'annee' => $annee,
            'classes' => $classes,
            'mode' => $appels->mode($entite->principale()),
            'demiJournees' => DemiJournee::cases(),
            'appel' => $appel,
            'feuille' => $feuille,
            'durees' => $durees,
            'dureeComptee' => $appel !== null ? Absences::dureeEnClair($appel->minutes) : null,
            'appelEnDouble' => $appel !== null ? $appels->appelEnDouble($appel) : null,
            'etatsInitiaux' => [
                'etats' => (object) collect($feuille)->mapWithKeys(fn (array $l) => [$l['inscription']->id => $l['statut']])->all(),
                'minutes' => (object) collect($feuille)->mapWithKeys(fn (array $l) => [$l['inscription']->id => $l['minutes']])->all(),
            ],
            'choixDate' => $appels->toutesDates($this->auteur()) || $appels->joursDeRetard($entite->principale()) > 0,
            'joursDeRetard' => $appels->toutesDates($this->auteur()) ? null : $appels->joursDeRetard($entite->principale()),
            'enRetard' => ! $this->jour()->isToday(),
            // SOC-15 : avertissement non bloquant, un appel reste possible (sortie, rattrapage).
            'fermeture' => $entite->estDefinie() ? $calendrier->raisonFermeture($entite->principale(), $this->jour()) : null,
            'seances' => $appels->mode($entite->principale()) === 'seance' ? $this->seancesDuJour() : collect(),
        ]);
    }
}
