<?php

namespace App\Domaine\Evaluations\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Modeles\Appreciation;
use App\Domaine\Evaluations\Modeles\BanqueAppreciation;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Periode;
use Illuminate\Database\Eloquent\Collection;

/**
 * Appréciations (EVA-08) : par matière, par l'enseignant (P-ENS-4) ; générale, par le
 * conseil de classe (P-CEN-2). Une phrase de la banque est suggérée selon la moyenne.
 * Figées avec la période à la validation du conseil.
 */
final class Appreciations
{
    /** Appréciation par matière, et phrase de la banque. */
    public const LONGUEUR_MAX = 255;

    /** Appréciation générale du conseil de classe (tient sur le bulletin d'une page). */
    public const LONGUEUR_MAX_GENERALE = 300;

    /** @var array<string, Collection<int, BanqueAppreciation>> phrases lues une fois par requête */
    private array $banques = [];

    public function __construct(
        private readonly Evaluations $evaluations,
        private readonly Verrouillages $verrouillages,
        private readonly Resultats $resultats,
    ) {}

    /** @return Collection<int, BanqueAppreciation> */
    public function banque(string $portee): Collection
    {
        return $this->banques[$portee] ??= BanqueAppreciation::query()->where('portee', $portee)->where('actif', true)
            ->orderByRaw('moyenne_min IS NULL')->orderByDesc('moyenne_min')->get();
    }

    /** Phrase de la banque dont la fourchette contient cette moyenne (imprimée). */
    public function suggestion(string $portee, ?string $moyenne): ?string
    {
        if ($moyenne === null) {
            return null;
        }

        return $this->banque($portee)->first(fn (BanqueAppreciation $p) => ($p->moyenne_min === null || bccomp($moyenne, (string) $p->moyenne_min, 2) >= 0)
            && ($p->moyenne_max === null || bccomp($moyenne, (string) $p->moyenne_max, 2) <= 0))?->texte;
    }

    /** L'enseignant de la matière dans la classe pendant la période, le super administrateur ou le censeur. */
    public function peutApprecier(User $auteur, Classe $classe, Matiere $matiere, Periode $periode): bool
    {
        return $this->evaluations->affecteSurPeriode($auteur, $classe, $matiere->id, $periode)
            || $this->evaluations->noteCommeEnseignant($auteur, $classe, $matiere->id, $this->resultats->jour($periode))
            || $auteur->can('notes.corriger');
    }

    /** Appréciation générale : le censeur ou celui qui conduit le conseil, ou le professeur principal de la classe. */
    public function peutApprecierConseil(User $auteur, Classe $classe): bool
    {
        return $auteur->can('conseils.gerer') || $auteur->can('conseils.tenir')
            || ($auteur->can('conseils.apprecier') && $auteur->personnel_id !== null && $classe->professeur_principal_id === $auteur->personnel_id);
    }

    /**
     * Enregistre (ou efface, si le texte est vide) l'appréciation d'un élève : pour une
     * matière, ou du conseil si la matière est vide.
     */
    public function saisir(Periode $periode, Classe $classe, Inscription $inscription, ?Matiere $matiere, string $texte, User $auteur): ?Appreciation
    {
        $this->verrouillages->exigerOuverte($periode, $classe);
        if ($matiere === null ? ! $this->peutApprecierConseil($auteur, $classe) : ! $this->peutApprecier($auteur, $classe, $matiere, $periode)) {
            throw new RegleMetierException($matiere === null
                ? 'Seuls le conseil de classe et le professeur principal saisissent l’appréciation générale.'
                : "Vous n’enseignez pas {$matiere->libelle} dans la {$classe->nom} : seules vos matières s’apprécient.");
        }
        if (! $this->evaluations->elevesDeLaClasse($classe, $this->resultats->jour($periode))->contains('id', $inscription->id)) {
            throw new RegleMetierException("Cet élève n’est pas dans la {$classe->nom}.");
        }
        $texte = trim(preg_replace('/\s+/u', ' ', $texte) ?? '');
        $maximum = $matiere === null ? self::LONGUEUR_MAX_GENERALE : self::LONGUEUR_MAX;
        if (mb_strlen($texte) > $maximum) {
            throw new RegleMetierException(($matiere === null ? 'L’appréciation générale' : 'L’appréciation').' dépasse '.$maximum.' caractères : raccourcissez-la.');
        }

        $existante = Appreciation::query()->where('periode_id', $periode->id)->where('inscription_id', $inscription->id)
            ->where('matiere_id', $matiere?->id)->first();
        if ($texte === '') {
            $existante?->delete();

            return null;
        }
        if ($existante !== null) {
            $existante->update(['texte' => $texte, 'auteur_id' => $auteur->id]);

            return $existante;
        }

        return Appreciation::query()->create([
            'entite_id' => $classe->entite_id, 'periode_id' => $periode->id, 'inscription_id' => $inscription->id,
            'matiere_id' => $matiere?->id, 'texte' => $texte, 'auteur_id' => $auteur->id,
        ]);
    }

    /**
     * Ajoute ou modifie une phrase de la banque (Paramètres › Évaluations).
     *
     * @param  array{texte?: mixed, portee?: mixed, moyenne_min?: mixed, moyenne_max?: mixed, actif?: mixed}  $champs
     */
    public function enregistrerPhrase(?BanqueAppreciation $phrase, array $champs): BanqueAppreciation
    {
        $texte = trim((string) ($champs['texte'] ?? ''));
        if ($texte === '' || mb_strlen($texte) > self::LONGUEUR_MAX) {
            throw new RegleMetierException('Écrivez la phrase (255 caractères au plus).');
        }
        $portee = (string) ($champs['portee'] ?? '');
        if (! in_array($portee, ['matiere', 'conseil'], true)) {
            throw new RegleMetierException('Choisissez si la phrase sert pour une matière ou pour le conseil.');
        }
        $borne = function (mixed $valeur): ?string {
            $valeur = str_replace(',', '.', trim((string) $valeur));
            if ($valeur === '') {
                return null;
            }
            if (! preg_match('/^\d{1,2}(\.\d{1,2})?$/', $valeur) || bccomp($valeur, '20', 2) > 0) {
                throw new RegleMetierException('Une moyenne s’écrit entre 0 et 20, par exemple 12 ou 13,99.');
            }

            return bcadd($valeur, '0', 2);
        };
        $min = $borne($champs['moyenne_min'] ?? '');
        $max = $borne($champs['moyenne_max'] ?? '');
        if ($min !== null && $max !== null && bccomp($min, $max, 2) > 0) {
            throw new RegleMetierException('La moyenne minimale dépasse la maximale.');
        }

        $valeurs = ['texte' => $texte, 'portee' => $portee, 'moyenne_min' => $min, 'moyenne_max' => $max, 'actif' => (bool) ($champs['actif'] ?? true)];
        $this->banques = [];
        if ($phrase === null) {
            return BanqueAppreciation::query()->create($valeurs);
        }
        $phrase->update($valeurs);

        return $phrase;
    }
}
