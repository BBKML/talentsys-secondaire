<?php

namespace App\Domaine\Gestion\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Gestion\Enums\TypeMouvementStock;
use App\Domaine\Gestion\Modeles\Article;
use App\Domaine\Gestion\Modeles\LignePret;
use App\Domaine\Gestion\Modeles\Magasin;
use App\Domaine\Gestion\Modeles\Pret;
use App\Domaine\Pedagogie\Enums\FonctionPersonnel;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\EntiteCourante;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Prêts de matériel non vendu (GES-04). Chaque ligne sort du stock par un mouvement « prêt » contrôlé
 * comme toute sortie (RG-GES-01, CA-GES-01). Au retour, le rendu (bon ou abîmé) revient en stock ;
 * le perdu revient puis sort en perte avec son motif, pour qu'il apparaisse dans les pertes.
 * RG-GES-02 : un enseignant responsable toujours ; RG-GES-03 : clôture quand tout est rendu ou perdu.
 * Le magasinier gère tous les prêts ; un enseignant, seulement les siens (emprunteur ou responsable).
 */
final class Prets
{
    public function __construct(
        private readonly EntiteCourante $entiteCourante,
        private readonly Stock $stock,
    ) {}

    public function peutGerer(User $utilisateur, ?Pret $pret = null): bool
    {
        if ($utilisateur->can('prets.gerer')) {
            return true;
        }
        if (! $utilisateur->can('prets.siens') || $utilisateur->personnel_id === null) {
            return false;
        }

        return $pret === null || in_array($utilisateur->personnel_id, [$pret->personnel_id, $pret->enseignant_responsable_id], true);
    }

    /**
     * @param  array<string, mixed>  $donnees  emprunteur_type, personnel_id, inscription_id, enseignant_responsable_id, retour_prevu_le, observation
     * @param  array<int|string, mixed>  $quantites  [article_id => quantité]
     */
    public function preter(Magasin $magasin, array $donnees, array $quantites, User $auteur): Pret
    {
        if (! $this->peutGerer($auteur)) {
            throw new RegleMetierException('Seuls le magasinier et les enseignants enregistrent un prêt.');
        }
        $type = (string) ($donnees['emprunteur_type'] ?? '');
        $personnel = null;
        $inscription = null;
        if ($type === Pret::PERSONNEL) {
            $personnel = $this->enseignant((int) ($donnees['personnel_id'] ?? 0)) ?? throw new RegleMetierException('Choisissez l’enseignant qui emprunte.');
            $responsable = (int) ($donnees['enseignant_responsable_id'] ?? 0) ? $this->enseignant((int) $donnees['enseignant_responsable_id']) : $personnel;
        } elseif ($type === Pret::ELEVE) {
            $inscription = Inscription::query()->with('eleve')->where('etat', EtatInscription::Active)->find((int) ($donnees['inscription_id'] ?? 0))
                ?? throw new RegleMetierException('Choisissez l’élève qui emprunte.');
            $responsable = $this->enseignant((int) ($donnees['enseignant_responsable_id'] ?? 0));
        } else {
            throw new RegleMetierException('Indiquez si l’emprunteur est un enseignant ou un élève.');
        }
        if ($responsable === null) {
            throw new RegleMetierException('Un prêt à un élève se fait toujours sous la responsabilité d’un enseignant : choisissez-le.');
        }
        if (! $auteur->can('prets.gerer') && $responsable->id !== $auteur->personnel_id && $personnel?->id !== $auteur->personnel_id) {
            throw new RegleMetierException('Vous enregistrez seulement les prêts dont vous êtes l’emprunteur ou l’enseignant responsable.');
        }
        $retour = $this->dateHeure($donnees['retour_prevu_le'] ?? null) ?? throw new RegleMetierException('Indiquez la date et l’heure de retour prévues.');
        if ($retour->lte(now())) {
            throw new RegleMetierException('Le retour prévu doit être après la sortie.');
        }
        $lignes = collect($quantites)->map(fn ($q) => trim((string) $q))->filter(fn (string $q) => $q !== '' && $q !== '0');
        if ($lignes->isEmpty()) {
            throw new RegleMetierException('Indiquez au moins un article et sa quantité.');
        }
        $articles = Article::query()->whereIn('id', $lignes->keys()->map(fn ($id) => (int) $id))->get()->keyBy('id');
        foreach ($lignes as $articleId => $quantite) {
            $article = $articles->get((int) $articleId) ?? throw new RegleMetierException('Un article choisi n’existe plus.');
            if (! $article->pretable || ! $article->actif) {
                throw new RegleMetierException("« {$article->designation()} » ne se prête pas.");
            }
            if (! ctype_digit($quantite)) {
                throw new RegleMetierException('Une quantité prêtée est un nombre entier supérieur à zéro.');
            }
        }

        return DB::transaction(function () use ($magasin, $type, $personnel, $inscription, $responsable, $retour, $lignes, $articles, $donnees, $auteur) {
            $pret = Pret::query()->create([
                'entite_id' => $this->entiteCourante->pourSaisie(), 'magasin_id' => $magasin->id, 'emprunteur_type' => $type,
                'personnel_id' => $personnel?->id, 'inscription_id' => $inscription?->id, 'enseignant_responsable_id' => $responsable->id,
                'sorti_le' => now(), 'retour_prevu_le' => $retour, 'statut' => Pret::EN_COURS,
                'observation' => mb_substr(trim((string) ($donnees['observation'] ?? '')), 0, 255) ?: null, 'saisi_par' => $auteur->id,
            ]);
            foreach ($lignes as $articleId => $quantite) {
                $ligne = LignePret::query()->create(['pret_id' => $pret->id, 'article_id' => (int) $articleId, 'quantite' => (int) $quantite]);
                $this->stock->sortir($magasin, $articles->get((int) $articleId), TypeMouvementStock::Pret, (int) $quantite, $auteur,
                    ['pret_ligne_id' => $ligne->id, 'inscription_id' => $inscription?->id]);
            }

            return $pret;
        });
    }

    /**
     * Retour, en une ou plusieurs fois.
     *
     * @param  array<int|string, array<string, mixed>>  $retours  [ligne_id => [bon, abime, perdu]]
     */
    public function rendre(Pret $pret, array $retours, ?string $motifPerte, User $auteur): Pret
    {
        if (! $this->peutGerer($auteur, $pret)) {
            throw new RegleMetierException('Vous enregistrez seulement le retour de vos prêts.');
        }

        return DB::transaction(function () use ($pret, $retours, $motifPerte, $auteur) {
            $pret = Pret::query()->with(['lignes.article', 'magasin'])->lockForUpdate()->findOrFail($pret->id);
            if ($pret->statut !== Pret::EN_COURS) {
                throw new RegleMetierException('Ce prêt est déjà clôturé.');
            }
            $saisi = false;
            foreach ($pret->lignes as $ligne) {
                $retour = $retours[$ligne->id] ?? [];
                $nombres = [];
                foreach (['bon', 'abime', 'perdu'] as $etat) {
                    $saisie = trim((string) ($retour[$etat] ?? ''));
                    if ($saisie !== '' && ! ctype_digit($saisie)) {
                        throw new RegleMetierException('Une quantité rendue est un nombre entier positif.');
                    }
                    $nombres[$etat] = (int) $saisie;
                }
                $total = array_sum($nombres);
                if ($total === 0) {
                    continue;
                }
                if ($total > $ligne->enCours()) {
                    throw new RegleMetierException("« {$ligne->article->designation()} » : {$ligne->enCours()} encore en prêt, vous en déclarez $total.");
                }
                if ($nombres['perdu'] > 0 && mb_strlen(trim((string) $motifPerte)) < 3) {
                    throw new RegleMetierException('Indiquez le motif de la perte (par exemple : ballon crevé, poids non retrouvé).');
                }
                $saisi = true;
                $champs = ['pret_ligne_id' => $ligne->id, 'inscription_id' => $pret->inscription_id];
                $this->stock->reintegrer($pret->magasin, $ligne->article, TypeMouvementStock::RetourPret, $total, $auteur, $champs);
                if ($nombres['perdu'] > 0) {
                    $this->stock->sortir($pret->magasin, $ligne->article, TypeMouvementStock::Perte, $nombres['perdu'], $auteur,
                        $champs + ['motif' => mb_substr('Perdu pendant un prêt : '.trim((string) $motifPerte), 0, 255)]);
                }
                $ligne->update([
                    'rendu_bon' => $ligne->rendu_bon + $nombres['bon'], 'rendu_abime' => $ligne->rendu_abime + $nombres['abime'],
                    'perdu' => $ligne->perdu + $nombres['perdu'], 'rendu_le' => now(), 'recu_par' => $auteur->id,
                ]);
            }
            if (! $saisi) {
                throw new RegleMetierException('Indiquez ce qui est rendu ou perdu.');
            }
            if ($pret->lignes->every(fn (LignePret $l) => $l->enCours() === 0)) {
                $pret->update(['statut' => Pret::CLOTURE, 'cloture_le' => now()]);
            }

            return $pret->refresh();
        });
    }

    /**
     * Prêts non rendus, retards en tête.
     *
     * @return Collection<int, Pret>
     */
    public function enCours(User $utilisateur): Collection
    {
        return $this->requete($utilisateur)->where('statut', Pret::EN_COURS)->orderBy('retour_prevu_le')->get();
    }

    /**
     * Historique, filtré par article, enseignant (emprunteur ou responsable) ou élève.
     *
     * @param  array<string, mixed>  $filtres  article_id, personnel_id, inscription_id
     * @return Collection<int, Pret>
     */
    public function historique(User $utilisateur, array $filtres = []): Collection
    {
        return $this->requete($utilisateur)
            ->when((int) ($filtres['article_id'] ?? 0), fn (Builder $q, int $id) => $q->whereHas('lignes', fn (Builder $l) => $l->where('article_id', $id)))
            ->when((int) ($filtres['personnel_id'] ?? 0), fn (Builder $q, int $id) => $q->where(fn (Builder $w) => $w->where('personnel_id', $id)->orWhere('enseignant_responsable_id', $id)))
            ->when((int) ($filtres['inscription_id'] ?? 0), fn (Builder $q, int $id) => $q->where('inscription_id', $id))
            ->latest('sorti_le')->latest('id')->limit(200)->get();
    }

    /** @return Collection<int, Pret> */
    public function enCoursDe(Inscription $inscription): Collection
    {
        return Pret::query()->with('lignes.article')->where('inscription_id', $inscription->id)->where('statut', Pret::EN_COURS)->orderBy('retour_prevu_le')->get();
    }

    /** @return Builder<Pret> */
    private function requete(User $utilisateur): Builder
    {
        return Pret::query()->with(['lignes.article', 'personnel', 'inscription.eleve', 'inscription.classe', 'responsable', 'magasin'])
            ->when(! $utilisateur->can('prets.voir'), fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('personnel_id', $utilisateur->personnel_id ?? 0)->orWhere('enseignant_responsable_id', $utilisateur->personnel_id ?? 0)));
    }

    private function enseignant(int $id): ?Personnel
    {
        return $id ? Personnel::query()->deLEntiteCourante()->where('actif', true)->where('fonction', FonctionPersonnel::Enseignant)->find($id) : null;
    }

    private function dateHeure(mixed $saisie): ?CarbonImmutable
    {
        $saisie = trim((string) $saisie);
        if ($saisie === '') {
            return null;
        }
        try {
            return CarbonImmutable::parse($saisie);
        } catch (\Throwable) {
            return null;
        }
    }
}
