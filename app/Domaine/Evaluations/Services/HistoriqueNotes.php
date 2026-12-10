<?php

namespace App\Domaine\Evaluations\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Enums\EtatNote;
use App\Domaine\Evaluations\Enums\SourceNote;
use App\Domaine\Evaluations\Modeles\Evaluation;
use App\Domaine\Evaluations\Modeles\HistoriqueNote;
use App\Domaine\Socle\Support\Nombre;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Historique des notes (S1-02) : chaque modification ou effacement d'une note existante,
 * quelle qu'en soit la source. Le censeur, le directeur et le super administrateur
 * (`notes.historique`) voient tout ; un enseignant ne voit que ses propres modifications.
 */
final class HistoriqueNotes
{
    /**
     * Appelé par Notes::saisir, dans sa transaction. Ni la première saisie,
     * ni une saisie identique ne passent ici.
     */
    public function enregistrer(Evaluation $evaluation, Inscription $inscription, ?int $noteId, ?EtatNote $ancienEtat, ?string $ancienneValeur,
        ?EtatNote $nouvelEtat, ?string $nouvelleValeur, User $auteur, SourceNote $source, ?string $motif): void
    {
        HistoriqueNote::query()->create([
            'entite_id' => $evaluation->entite_id,
            'note_id' => $noteId,
            'evaluation_id' => $evaluation->id,
            'inscription_id' => $inscription->id,
            'ancien_etat' => $ancienEtat,
            'ancienne_valeur' => $ancienneValeur,
            'nouvel_etat' => $nouvelEtat,
            'nouvelle_valeur' => $nouvelleValeur,
            'source' => $source,
            'motif' => $motif === null || trim($motif) === '' ? null : trim($motif),
            'auteur_id' => $auteur->id,
        ]);
    }

    /**
     * Élèves de l'évaluation dont la note a un historique visible par ce lecteur.
     *
     * @return list<int> inscriptions
     */
    public function inscriptionsModifiees(Evaluation $evaluation, User $lecteur): array
    {
        return $this->visibles($evaluation, $lecteur)->distinct()->pluck('inscription_id')->map(fn ($id) => (int) $id)->values()->all();
    }

    public function aUnHistoriqueVisible(Evaluation $evaluation, int $inscriptionId, User $lecteur): bool
    {
        return $this->visibles($evaluation, $lecteur)->where('inscription_id', $inscriptionId)->exists();
    }

    /**
     * Phrases de l'historique d'une note, du plus ancien au plus récent.
     *
     * @return Collection<int, string>
     */
    public function phrases(Evaluation $evaluation, int $inscriptionId, User $lecteur): Collection
    {
        return $this->visibles($evaluation, $lecteur)->with('auteur')->where('inscription_id', $inscriptionId)
            ->orderBy('cree_le')->orderBy('id')->get()->map(fn (HistoriqueNote $ligne) => $this->phrase($ligne))->values()->toBase();
    }

    /** « Le 12/12/2026 à 10 h 41, KOUAMÉ Yao a changé la note de 8 à 14 (écran de saisie). » */
    public function phrase(HistoriqueNote $ligne): string
    {
        $avant = $this->lisible($ligne->ancien_etat, $ligne->ancienne_valeur);
        $action = $ligne->nouvel_etat === null
            ? "a effacé la note $avant"
            : "a changé la note de $avant à ".$this->lisible($ligne->nouvel_etat, $ligne->nouvelle_valeur);
        $motif = $ligne->motif !== null ? ' Motif : '.$ligne->motif.'.' : '';

        return 'Le '.$ligne->cree_le->format('d/m/Y').' à '.$ligne->cree_le->format('G \h i').', '.$ligne->auteur->nomComplet()
            .' '.$action.' ('.$ligne->source->libelle().').'.$motif;
    }

    /** @return Builder<HistoriqueNote> */
    private function visibles(Evaluation $evaluation, User $lecteur): Builder
    {
        return HistoriqueNote::query()->where('evaluation_id', $evaluation->id)
            ->when(! $lecteur->can('notes.historique'), fn (Builder $q) => $q->where('auteur_id', $lecteur->id));
    }

    private function lisible(?EtatNote $etat, ?string $valeur): string
    {
        return match ($etat) {
            EtatNote::Notee => Nombre::decimal((string) $valeur),
            EtatNote::Absent => '« absent »',
            EtatNote::AbsentJustifie => '« absent justifié »',
            EtatNote::Dispense => '« dispensé »',
            null => '(vide)',
        };
    }
}
