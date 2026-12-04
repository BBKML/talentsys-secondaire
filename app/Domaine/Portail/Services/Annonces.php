<?php

namespace App\Domaine\Portail\Services;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Communication\Services\MessagesFamilles;
use App\Domaine\Communication\Services\ModelesMessages;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Portail\Modeles\Annonce;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Annonces aux familles (POR-04) : tout l'établissement, un niveau ou une classe de
 * l'année active ; affichées sur le portail et, au choix, envoyées par SMS au contact
 * prioritaire de chaque élève visé (un SMS par numéro, même pour plusieurs enfants).
 */
final class Annonces
{
    public function __construct(
        private readonly ModelesMessages $modeles,
        private readonly MessagesFamilles $familles,
    ) {}

    /**
     * @param  array<string, mixed>  $donnees  titre, contenu, cible, niveau_id, classe_id, par_sms
     */
    public function publier(array $donnees, int $entiteId, User $auteur): Annonce
    {
        if (! $auteur->can('annonces.publier')) {
            throw new RegleMetierException('Votre rôle ne permet pas de publier une annonce.');
        }
        $annee = AnneeScolaire::active() ?? throw new RegleMetierException('Aucune année active : activez l’année avant de publier.');
        $titre = trim((string) ($donnees['titre'] ?? ''));
        $contenu = trim((string) ($donnees['contenu'] ?? ''));
        if (mb_strlen($titre) < 3 || mb_strlen($titre) > 120) {
            throw new RegleMetierException('Donnez un titre de 3 à 120 caractères.');
        }
        if (mb_strlen($contenu) < 5 || mb_strlen($contenu) > 2000) {
            throw new RegleMetierException('Écrivez le texte de l’annonce (2 000 caractères au plus).');
        }
        [$cible, $niveauId, $classeId] = $this->cible($donnees, $annee, $entiteId);

        return DB::transaction(function () use ($entiteId, $annee, $titre, $contenu, $cible, $niveauId, $classeId, $donnees, $auteur) {
            $annonce = Annonce::query()->create([
                'entite_id' => $entiteId, 'annee_scolaire_id' => $annee->id, 'titre' => $titre, 'contenu' => $contenu,
                'cible' => $cible, 'niveau_id' => $niveauId, 'classe_id' => $classeId, 'par_sms' => (bool) ($donnees['par_sms'] ?? false), 'sms_envoyes' => 0,
                'publiee_par' => $auteur->id, 'publiee_le' => now(),
            ]);
            if ($annonce->par_sms) {
                $annonce->update(['sms_envoyes' => $this->envoyer($annonce)]);
            }

            return $annonce;
        });
    }

    public function retirer(Annonce $annonce, User $auteur): void
    {
        if (! $auteur->can('annonces.publier')) {
            throw new RegleMetierException('Votre rôle ne permet pas de retirer une annonce.');
        }
        if ($annonce->retiree_le !== null) {
            throw new RegleMetierException('Cette annonce est déjà retirée.');
        }
        $annonce->update(['retiree_par' => $auteur->id, 'retiree_le' => now()]);
    }

    /**
     * Numéros qui recevront le SMS (aperçu avant publication et envoi).
     *
     * @param  array<string, mixed>  $donnees
     * @return list<string>
     */
    public function numeros(array $donnees, int $entiteId): array
    {
        $annee = AnneeScolaire::active();
        if ($annee === null) {
            return [];
        }
        try {
            [$cible, $niveauId, $classeId] = $this->cible($donnees, $annee, $entiteId);
        } catch (RegleMetierException) {
            return [];
        }

        return $this->numerosPour($this->eleves($entiteId, $annee->id, $cible, $niveauId, $classeId));
    }

    /**
     * Annonces visibles par la famille de ces élèves (portail), les plus récentes d'abord.
     *
     * @param  Collection<int, Inscription>  $inscriptions
     * @return Collection<int, Annonce>
     */
    public function pour(Collection $inscriptions, int $limite = 20): Collection
    {
        if ($inscriptions->isEmpty()) {
            return new Collection;
        }

        return Annonce::query()->whereNull('retiree_le')
            ->where(function (Builder $q) use ($inscriptions) {
                foreach ($inscriptions as $inscription) {
                    $q->orWhere(fn (Builder $a) => $a->where('entite_id', $inscription->entite_id)->where('annee_scolaire_id', $inscription->annee_scolaire_id)
                        ->where(fn (Builder $c) => $c->where('cible', Annonce::ETABLISSEMENT)
                            ->orWhere(fn (Builder $n) => $n->where('cible', Annonce::NIVEAU)->where('niveau_id', $inscription->classe->niveau_id))
                            ->orWhere(fn (Builder $k) => $k->where('cible', Annonce::CLASSE)->where('classe_id', $inscription->classe_id))));
                }
            })
            ->orderByDesc('publiee_le')->orderByDesc('id')->limit($limite)->get()->toBase();
    }

    /** Le message tel que les parents le recevront (aperçu RG-POR-03 et envoi). */
    public function texteSms(string $titre, string $contenu, int $entiteId): string
    {
        return $this->modeles->rendre('annonce', $this->variables($titre, $contenu, $entiteId), $entiteId);
    }

    /** @return array<string, string> */
    private function variables(string $titre, string $contenu, int $entiteId): array
    {
        return [
            'titre' => trim($titre),
            'contenu' => trim($contenu),
            'etablissement' => (string) Entite::query()->whereKey($entiteId)->value('nom'),
        ];
    }

    private function envoyer(Annonce $annonce): int
    {
        $numeros = $this->numerosPour($this->eleves($annonce->entite_id, $annonce->annee_scolaire_id, $annonce->cible, $annonce->niveau_id, $annonce->classe_id));
        $variables = $this->variables($annonce->titre, $annonce->contenu, $annonce->entite_id);
        $envoyes = 0;
        foreach ($numeros as $numero) {
            try {
                if ($this->familles->envoyer($numero, 'annonce', $variables, $annonce, $annonce->entite_id)->statut !== MessageSortant::PLAFOND) {
                    $envoyes++;
                }
            } catch (RegleMetierException) {
                // Numéro refusé : les autres familles sont prévenues.
            }
        }

        return $envoyes;
    }

    /**
     * @param  array<string, mixed>  $donnees
     * @return array{0: string, 1: ?int, 2: ?int}
     */
    private function cible(array $donnees, AnneeScolaire $annee, int $entiteId): array
    {
        $cible = (string) ($donnees['cible'] ?? Annonce::ETABLISSEMENT);

        return match ($cible) {
            Annonce::ETABLISSEMENT => [$cible, null, null],
            Annonce::NIVEAU => [$cible, (Niveau::query()->find((int) ($donnees['niveau_id'] ?? 0)) ?? throw new RegleMetierException('Choisissez le niveau.'))->id, null],
            Annonce::CLASSE => [$cible, null, (Classe::query()->where('annee_scolaire_id', $annee->id)->where('entite_id', $entiteId)
                ->find((int) ($donnees['classe_id'] ?? 0)) ?? throw new RegleMetierException('Choisissez la classe.'))->id],
            default => throw new RegleMetierException('Choisissez à qui s’adresse l’annonce.'),
        };
    }

    /** @return Collection<int, Inscription> */
    private function eleves(int $entiteId, int $anneeId, string $cible, ?int $niveauId, ?int $classeId): Collection
    {
        return Inscription::query()->actives()->with('eleve.responsabilites.tuteur')
            ->where('entite_id', $entiteId)->where('annee_scolaire_id', $anneeId)
            ->when($cible === Annonce::CLASSE, fn ($q) => $q->where('classe_id', $classeId))
            ->when($cible === Annonce::NIVEAU, fn ($q) => $q->whereHas('classe', fn ($c) => $c->where('niveau_id', $niveauId)))
            ->get()->toBase();
    }

    /**
     * @param  Collection<int, Inscription>  $inscriptions
     * @return list<string>
     */
    private function numerosPour(Collection $inscriptions): array
    {
        return $inscriptions->map(fn (Inscription $i) => $this->familles->destinataire($i->eleve->responsabilites, $i->entite_id))
            ->filter()->unique()->values()->all();
    }
}
