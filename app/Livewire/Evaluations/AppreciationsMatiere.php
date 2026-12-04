<?php

namespace App\Livewire\Evaluations;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Modeles\Appreciation;
use App\Domaine\Evaluations\Services\Appreciations;
use App\Domaine\Evaluations\Services\RelevesNotes;
use App\Domaine\Evaluations\Services\Verrouillages;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Periode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Appréciations de fin de période d'une matière (P-ENS-4) : la grille des élèves avec
 * leur moyenne ; une phrase est suggérée selon la moyenne, puis modifiable au clavier.
 */
class AppreciationsMatiere extends Component
{
    #[Locked]
    public int $classeId;

    #[Locked]
    public int $matiereId;

    #[Locked]
    public int $periodeId;

    public function mount(int $classe, int $matiere, int $periode, Appreciations $appreciations): void
    {
        $fiche = Classe::query()->findOrFail($classe);
        $discipline = Matiere::query()->findOrFail($matiere);
        $choix = Periode::query()->where('annee_scolaire_id', $fiche->annee_scolaire_id)->findOrFail($periode);
        // CA-ROL-01 : un enseignant n'ouvre que ses matières.
        if (! $appreciations->peutApprecier($this->auteur(), $fiche, $discipline, $choix)) {
            abort(403);
        }
        [$this->classeId, $this->matiereId, $this->periodeId] = [$fiche->id, $discipline->id, $choix->id];
    }

    public function enregistrer(int $inscriptionId, string $texte, Appreciations $appreciations): void
    {
        try {
            $appreciations->saisir($this->periode(), $this->classe(), Inscription::query()->findOrFail($inscriptionId), $this->matiere(), $texte, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());
        }
    }

    /** Remplit les appréciations encore vides avec la phrase suggérée selon la moyenne. */
    public function proposer(Appreciations $appreciations, RelevesNotes $releves): void
    {
        $existantes = $this->existantes();
        $ajoutees = 0;
        try {
            foreach ($releves->releve($this->classe(), $this->matiere(), $this->periode())['lignes'] as $ligne) {
                $suggestion = $appreciations->suggestion('matiere', $ligne['moyenne']);
                if ($suggestion !== null && ! $existantes->has($ligne['inscription']->id)) {
                    $appreciations->saisir($this->periode(), $this->classe(), $ligne['inscription'], $this->matiere(), $suggestion, $this->auteur());
                    $ajoutees++;
                }
            }
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: $ajoutees > 0 ? "$ajoutees appréciation(s) proposée(s) : relisez-les et modifiez-les au besoin." : 'Aucune appréciation à proposer.');
    }

    /** @return Collection<int, string> texte par inscription */
    private function existantes()
    {
        return Appreciation::query()->where('periode_id', $this->periodeId)->where('matiere_id', $this->matiereId)->pluck('texte', 'inscription_id');
    }

    private function classe(): Classe
    {
        return Classe::query()->findOrFail($this->classeId);
    }

    private function matiere(): Matiere
    {
        return Matiere::query()->findOrFail($this->matiereId);
    }

    private function periode(): Periode
    {
        return Periode::query()->findOrFail($this->periodeId);
    }

    private function auteur(): User
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }

        return $utilisateur;
    }

    public function render(RelevesNotes $releves, Appreciations $appreciations, Verrouillages $verrouillages)
    {
        $classe = $this->classe();
        $matiere = $this->matiere();
        $periode = $this->periode();

        return view('livewire.evaluations.appreciations', [
            'classe' => $classe,
            'matiere' => $matiere,
            'periode' => $periode,
            'lignes' => $releves->releve($classe, $matiere, $periode)['lignes'],
            'existantes' => $this->existantes(),
            'phrases' => $appreciations->banque('matiere'),
            'appreciations' => $appreciations,
            'verrouillee' => $verrouillages->estVerrouillee($periode, $classe),
        ])->title('Appréciations · '.$classe->nom.' · '.$matiere->libelle);
    }
}
