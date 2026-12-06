<?php

namespace App\Domaine\Bibliotheque\Services;

use App\Domaine\Bibliotheque\Modeles\Emprunt;
use App\Domaine\Bibliotheque\Modeles\Exemplaire;
use App\Domaine\Bibliotheque\Modeles\Ressource;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\JournalAudit;
use App\Domaine\Socle\Services\Parametres;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Emprunts des ouvrages papier du CDI, tenus par le bibliothécaire (bibliotheque.gerer).
 * Règles réglables par établissement : durée d'un prêt, nombre d'emprunts simultanés d'un élève et
 * d'un membre du personnel. Un emprunteur qui a un livre en retard le rend avant d'en emprunter un
 * autre ; un prêt se prolonge une fois. Un livre perdu clôt l'emprunt et retire l'exemplaire.
 */
final class Emprunts
{
    public const PROLONGATIONS_MAXIMUM = 1;

    /** Bornes des règles réglables : clé du paramètre => [minimum, maximum, libellé]. */
    public const REGLES = [
        'bibliotheque.duree_pret_jours' => [1, 90, 'La durée d’un prêt'],
        'bibliotheque.emprunts_max_eleve' => [1, 10, 'Le nombre d’emprunts d’un élève'],
        'bibliotheque.emprunts_max_personnel' => [1, 20, 'Le nombre d’emprunts d’un membre du personnel'],
    ];

    public function __construct(
        private readonly EntiteCourante $entiteCourante,
        private readonly Parametres $parametres,
        private readonly JournalAudit $journal,
    ) {}

    /** @return array{duree: int, eleve: int, personnel: int} */
    public function regles(): array
    {
        $entite = $this->entiteCourante->principale();

        return [
            'duree' => $this->parametres->entier('bibliotheque.duree_pret_jours', $entite),
            'eleve' => $this->parametres->entier('bibliotheque.emprunts_max_eleve', $entite),
            'personnel' => $this->parametres->entier('bibliotheque.emprunts_max_personnel', $entite),
        ];
    }

    /** @param  array<string, mixed>  $valeurs  duree, eleve, personnel */
    public function reglerRegles(array $valeurs, User $auteur): void
    {
        $this->exigerGestion($auteur);
        $cles = ['duree' => 'bibliotheque.duree_pret_jours', 'eleve' => 'bibliotheque.emprunts_max_eleve', 'personnel' => 'bibliotheque.emprunts_max_personnel'];
        $nouvelles = [];
        foreach ($cles as $champ => $cle) {
            [$min, $max, $libelle] = self::REGLES[$cle];
            $saisie = trim((string) ($valeurs[$champ] ?? ''));
            if (! ctype_digit($saisie) || (int) $saisie < $min || (int) $saisie > $max) {
                throw new RegleMetierException("$libelle est un nombre entre $min et $max.");
            }
            $nouvelles[$cle] = (int) $saisie;
        }
        $entite = $this->entiteCourante->pourSaisie();
        $avant = $this->regles();
        DB::transaction(function () use ($nouvelles, $entite, $avant) {
            foreach ($nouvelles as $cle => $valeur) {
                $this->parametres->definir($cle, $valeur, $entite);
            }
            $this->journal->noter(Entite::query()->findOrFail($entite), 'biblio_regles', 'Règles de prêt de la bibliothèque', ['avant' => $avant, 'apres' => $nouvelles]);
        });
    }

    /**
     * Prête un exemplaire.
     *
     * @param  array<string, mixed>  $emprunteur  type (eleve|personnel), inscription_id ou personnel_id
     */
    public function preter(Exemplaire $exemplaire, array $emprunteur, User $auteur, ?string $observation = null): Emprunt
    {
        $this->exigerGestion($auteur);
        $type = (string) ($emprunteur['type'] ?? '');
        $inscription = null;
        $personnel = null;
        if ($type === Emprunt::ELEVE) {
            $inscription = Inscription::query()->actives()->with('eleve')->find((int) ($emprunteur['inscription_id'] ?? 0))
                ?? throw new RegleMetierException('Choisissez l’élève qui emprunte : il doit être inscrit cette année.');
        } elseif ($type === Emprunt::PERSONNEL) {
            $personnel = Personnel::query()->deLEntiteCourante()->where('actif', true)->find((int) ($emprunteur['personnel_id'] ?? 0))
                ?? throw new RegleMetierException('Choisissez le membre du personnel qui emprunte.');
        } else {
            throw new RegleMetierException('Indiquez si l’emprunteur est un élève ou un membre du personnel.');
        }
        $regles = $this->regles();

        try {
            return DB::transaction(function () use ($exemplaire, $type, $inscription, $personnel, $regles, $auteur, $observation) {
                $exemplaire = Exemplaire::query()->with('ressource')->lockForUpdate()->findOrFail($exemplaire->id);
                if ($exemplaire->retire_le !== null || $exemplaire->ressource->archivee_le !== null || $exemplaire->ressource->nature !== Ressource::PAPIER) {
                    throw new RegleMetierException("L’exemplaire {$exemplaire->code} n’est plus en rayon.");
                }
                if ($exemplaire->empruntEnCours()->exists()) {
                    throw new RegleMetierException("L’exemplaire {$exemplaire->code} est déjà prêté : enregistrez d’abord son retour.");
                }
                $siens = Emprunt::query()->nonRendus()
                    ->when($inscription, fn (Builder $q) => $q->where('inscription_id', $inscription->id))
                    ->when($personnel, fn (Builder $q) => $q->where('personnel_id', $personnel->id))
                    ->get();
                $nom = $inscription ? $inscription->eleve->nomComplet() : $personnel->nomComplet();
                if ($siens->contains(fn (Emprunt $e) => $e->enRetard())) {
                    throw new RegleMetierException("$nom a un livre en retard : il le rend avant d’en emprunter un autre.");
                }
                $maximum = $inscription ? $regles['eleve'] : $regles['personnel'];
                if ($siens->count() >= $maximum) {
                    throw new RegleMetierException("$nom a déjà $maximum livre(s) emprunté(s), le maximum : il en rend un avant d’en emprunter un autre.");
                }

                return Emprunt::query()->create([
                    'entite_id' => $exemplaire->entite_id, 'exemplaire_id' => $exemplaire->id, 'emprunteur_type' => $type,
                    'inscription_id' => $inscription?->id, 'personnel_id' => $personnel?->id,
                    'emprunte_le' => now(), 'retour_prevu_le' => CarbonImmutable::today()->addDays($regles['duree']),
                    'prete_par' => $auteur->id, 'observation' => mb_substr(trim((string) $observation), 0, 255) ?: null,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            throw new RegleMetierException("L’exemplaire {$exemplaire->code} vient d’être prêté par ailleurs.");
        }
    }

    /** Retour d'un exemplaire, en bon état ou abîmé. */
    public function rendre(Emprunt $emprunt, string $etat, User $auteur): Emprunt
    {
        $this->exigerGestion($auteur);
        if (! in_array($etat, [Exemplaire::BON, Exemplaire::ABIME], true)) {
            throw new RegleMetierException('Indiquez l’état du livre rendu : bon ou abîmé.');
        }

        return DB::transaction(function () use ($emprunt, $etat, $auteur) {
            $emprunt = $this->enCours($emprunt);
            $emprunt->update(['rendu_le' => now(), 'issue' => Emprunt::RENDU, 'etat_retour' => $etat, 'recu_par' => $auteur->id]);
            if ($etat === Exemplaire::ABIME) {
                $emprunt->exemplaire->update(['etat' => Exemplaire::ABIME]);
            }

            return $emprunt;
        });
    }

    /** Prolonge un emprunt d'une durée de prêt, une fois ; depuis aujourd'hui s'il est en retard. */
    public function prolonger(Emprunt $emprunt, User $auteur): Emprunt
    {
        $this->exigerGestion($auteur);
        $duree = $this->regles()['duree'];

        return DB::transaction(function () use ($emprunt, $duree) {
            $emprunt = $this->enCours($emprunt);
            if ($emprunt->prolongations >= self::PROLONGATIONS_MAXIMUM) {
                throw new RegleMetierException('Ce prêt a déjà été prolongé : le livre doit être rendu.');
            }
            $depart = $emprunt->retour_prevu_le->max(CarbonImmutable::today());
            $emprunt->update(['retour_prevu_le' => $depart->addDays($duree), 'prolongations' => $emprunt->prolongations + 1]);

            return $emprunt;
        });
    }

    /** Livre perdu : l'emprunt est clos et l'exemplaire retiré du catalogue, avec le motif. */
    public function declarerPerdu(Emprunt $emprunt, string $motif, User $auteur): Emprunt
    {
        $this->exigerGestion($auteur);
        if (mb_strlen(trim($motif)) < 3) {
            throw new RegleMetierException('Indiquez ce qui est arrivé au livre (par exemple : perdu, remboursé par la famille).');
        }

        return DB::transaction(function () use ($emprunt, $motif, $auteur) {
            $emprunt = $this->enCours($emprunt);
            $emprunt->update(['rendu_le' => now(), 'issue' => Emprunt::PERDU, 'recu_par' => $auteur->id, 'observation' => mb_substr(trim($motif), 0, 255)]);
            $emprunt->exemplaire->update(['retire_le' => now(), 'retire_par' => $auteur->id, 'motif_retrait' => mb_substr('Perdu : '.trim($motif), 0, 255)]);

            return $emprunt;
        });
    }

    /**
     * Emprunts en cours de l'établissement, les retards en tête.
     *
     * @return Collection<int, Emprunt>
     */
    public function nonRendus(string $recherche = ''): Collection
    {
        $recherche = addcslashes(trim($recherche), '%_\\');

        return Emprunt::query()->nonRendus()->with(['exemplaire.ressource', 'inscription.eleve', 'inscription.classe', 'personnel'])
            ->when(mb_strlen($recherche) >= 2, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->whereHas('exemplaire', fn (Builder $e) => $e->where('code', 'like', "%$recherche%")
                    ->orWhereHas('ressource', fn (Builder $r) => $r->where('titre', 'like', "%$recherche%")))
                ->orWhereHas('inscription.eleve', fn (Builder $e) => $e->where('nom', 'like', "%$recherche%")->orWhere('prenoms', 'like', "%$recherche%")->orWhere('matricule', 'like', "%$recherche%"))
                ->orWhereHas('personnel', fn (Builder $p) => $p->where('nom', 'like', "%$recherche%")->orWhere('prenoms', 'like', "%$recherche%"))))
            ->orderBy('retour_prevu_le')->limit(300)->get();
    }

    /**
     * Emprunts d'élèves (en cours, puis les derniers rendus) : ce que voit leur famille.
     *
     * @param  list<int>  $eleves
     * @return Collection<int, Emprunt>
     */
    public function desEleves(array $eleves): Collection
    {
        $inscriptions = Inscription::query()->whereIn('eleve_id', $eleves)->pluck('id');

        return $this->historique(Emprunt::query()->whereIn('inscription_id', $inscriptions)->with(['inscription.eleve', 'inscription.classe']));
    }

    /** @return Collection<int, Emprunt> */
    public function duPersonnel(int $personnel): Collection
    {
        return $this->historique(Emprunt::query()->where('personnel_id', $personnel));
    }

    /** Exemplaires en rayon et libres, par ressource. @param  list<int>  $ressources  @return array<int, int> */
    public function disponibles(array $ressources): array
    {
        return Exemplaire::query()->whereIn('ressource_id', $ressources)->whereNull('retire_le')->whereDoesntHave('empruntEnCours')
            ->selectRaw('ressource_id, count(*) as nombre')->groupBy('ressource_id')->pluck('nombre', 'ressource_id')
            ->map(fn ($n) => (int) $n)->all();
    }

    /**
     * @param  Builder<Emprunt>  $requete
     * @return Collection<int, Emprunt>
     */
    private function historique(Builder $requete): Collection
    {
        $requete->with('exemplaire.ressource');
        $enCours = (clone $requete)->nonRendus()->orderBy('retour_prevu_le')->get();
        $rendus = (clone $requete)->whereNotNull('rendu_le')->orderByDesc('rendu_le')->limit(10)->get();

        return $enCours->concat($rendus)->values();
    }

    private function enCours(Emprunt $emprunt): Emprunt
    {
        $emprunt = Emprunt::query()->with('exemplaire')->lockForUpdate()->findOrFail($emprunt->id);
        if (! $emprunt->enCours()) {
            throw new RegleMetierException('Cet emprunt est déjà clos.');
        }

        return $emprunt;
    }

    private function exigerGestion(User $auteur): void
    {
        if (! $auteur->can('bibliotheque.gerer')) {
            throw new RegleMetierException('Les prêts de la bibliothèque sont tenus par le bibliothécaire.');
        }
    }
}
