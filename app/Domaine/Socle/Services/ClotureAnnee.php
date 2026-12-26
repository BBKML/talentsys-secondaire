<?php

namespace App\Domaine\Socle\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Enums\StatutBulletin;
use App\Domaine\Evaluations\Enums\StatutConseil;
use App\Domaine\Evaluations\Modeles\Bulletin;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Modeles\DecisionConseil;
use App\Domaine\Evaluations\Modeles\ResultatExamen;
use App\Domaine\Finances\Modeles\SessionCaisse;
use App\Domaine\Finances\Services\RapportsFinanciers;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Documents\Pdf;
use App\Domaine\Socle\Enums\EtatAnnee;
use App\Domaine\Socle\Enums\StatutDemande;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\DemandeValidation;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Modeles\Periode;
use App\Domaine\Socle\Modeles\RapportCloture;
use App\Domaine\VieScolaire\Modeles\MotParent;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Clôture de l'année (SOC-16, P-ADM-2). L'année est commune au groupe : les contrôles portent
 * sur tous les établissements, et chacun reçoit son rapport de fin d'année (décision du client
 * du 04/12/2026). Un contrôle bloquant empêche la clôture ; un avertissement la laisse passer
 * mais figure dans le rapport (RG-SOC-06). Les impayés restent dus : ils deviennent les arriérés
 * de l'année suivante, visibles et payables (RG-FIN-15, FIN-11).
 */
final class ClotureAnnee
{
    public const BLOQUANT = 'bloquant';

    public const AVERTISSEMENT = 'avertissement';

    public function __construct(
        private readonly EntiteCourante $entiteCourante,
        private readonly AnneesScolaires $annees,
        private readonly JournalAudit $journal,
        private readonly RapportsFinanciers $finances,
        private readonly Pdf $pdf,
    ) {}

    /**
     * Contrôles de chaque établissement.
     *
     * @return list<array{entite: string, entite_id: int, niveau: string, code: string, message: string, lien: string}>
     */
    public function controles(AnneeScolaire $annee): array
    {
        $controles = [];
        foreach ($this->entites() as $entite) {
            foreach ($this->entiteCourante->pour($entite->id, fn () => $this->controlesDe($annee)) as $controle) {
                $controles[] = ['entite' => $entite->nom, 'entite_id' => $entite->id] + $controle;
            }
        }

        return $controles;
    }

    public function estBloquee(AnneeScolaire $annee): bool
    {
        return collect($this->controles($annee))->contains('niveau', self::BLOQUANT);
    }

    /**
     * Chiffres du rapport de fin d'année d'un établissement.
     *
     * @return array<string, mixed>
     */
    public function donnees(AnneeScolaire $annee, int $entiteId): array
    {
        return $this->entiteCourante->pour($entiteId, function () use ($annee) {
            $classes = Classe::query()->with('niveau')->where('annee_scolaire_id', $annee->id)->get()
                ->sortBy(fn (Classe $c) => [$c->niveau->ordre, $c->nom])->values();
            $inscriptions = Inscription::query()->with('eleve')->where('annee_scolaire_id', $annee->id)->get();
            $annuels = Bulletin::query()->whereNull('periode_id')->where('statut', StatutBulletin::Valide)
                ->whereIn('inscription_id', $inscriptions->modelKeys())->get()->keyBy('inscription_id');
            $decisions = DecisionConseil::query()->whereNotNull('decision_annuelle')
                ->whereIn('inscription_id', $inscriptions->modelKeys())->orderBy('id')->get()->keyBy('inscription_id');
            $recouvrement = collect($this->finances->recouvrement($annee))->keyBy(fn (array $l) => $l['classe']->id);

            $lignes = [];
            foreach ($classes as $classe) {
                $siennes = $inscriptions->where('classe_id', $classe->id);
                $actives = $siennes->filter(fn (Inscription $i) => $i->etat === EtatInscription::Active);
                $moyennes = $actives->map(fn (Inscription $i) => $annuels->get($i->id)?->moyenne)->filter(fn ($m) => $m !== null);
                $sesDecisions = $actives->map(fn (Inscription $i) => $decisions->get($i->id)?->decision_annuelle?->value)->filter();
                $finances = $recouvrement->get($classe->id);
                $lignes[] = [
                    'classe' => $classe->nom,
                    'niveau' => $classe->niveau->libelle,
                    'effectif' => $actives->count(),
                    'filles' => $actives->filter(fn (Inscription $i) => $i->eleve?->sexe === 'F')->count(),
                    'garcons' => $actives->filter(fn (Inscription $i) => $i->eleve?->sexe === 'M')->count(),
                    'departs' => $siennes->count() - $actives->count(),
                    'moyenne' => $moyennes->isEmpty() ? null : self::moyenneDeClasse($moyennes),
                    'moyenne_10' => $moyennes->filter(fn ($m) => bccomp((string) $m, '10', 2) >= 0)->count(),
                    'decisions' => $sesDecisions->countBy()->all(),
                    'attendu' => $finances['attendu'] ?? 0,
                    'encaisse' => $finances['encaisse'] ?? 0,
                    'reste' => $finances['reste'] ?? 0,
                ];
            }
            $examens = ResultatExamen::query()->whereIn('inscription_id', $inscriptions->modelKeys())->get()
                ->groupBy('examen')->map(fn (Collection $r) => $r->countBy(fn (ResultatExamen $x) => $x->resultat->value)->all())->all();
            $total = collect($lignes);
            $attendu = (int) $total->sum('attendu');
            $encaisse = (int) $total->sum('encaisse');

            return [
                'classes' => $lignes,
                'effectif' => (int) $total->sum('effectif'),
                'filles' => (int) $total->sum('filles'),
                'garcons' => (int) $total->sum('garcons'),
                'departs' => (int) $total->sum('departs'),
                'decisions' => $total->pluck('decisions')->reduce(function (array $somme, array $d) {
                    foreach ($d as $cle => $n) {
                        $somme[$cle] = ($somme[$cle] ?? 0) + $n;
                    }

                    return $somme;
                }, []),
                'examens' => $examens,
                'attendu' => $attendu,
                'encaisse' => $encaisse,
                // RG-FIN-15 : le reste dû devient l'arriéré de chaque élève l'année suivante.
                'arrieres' => (int) $total->sum('reste'),
                'taux' => $attendu > 0 ? bcdiv(bcmul((string) $encaisse, '100', 2), (string) $attendu, 1) : null,
            ];
        });
    }

    /**
     * Clôture l'année pour tout le groupe et produit le rapport de chaque établissement.
     *
     * @return list<RapportCloture>
     */
    /**
     * Moyenne des moyennes annuelles imprimées d'une classe, en décimal exact (audit du 26/12/2026 : jamais
     * de `float` pour une note), arrondie au centième le plus proche comme avant (« 11,57 »).
     *
     * @param  Collection<int, mixed>  $moyennes
     */
    public static function moyenneDeClasse(Collection $moyennes): string
    {
        $somme = $moyennes->reduce(fn (string $total, mixed $moyenne) => bcadd($total, (string) $moyenne, 6), '0');

        // Les moyennes vont de 0 à 20 : ajouter un demi-centième puis tronquer arrondit au plus proche.
        return str_replace('.', ',', bcadd(bcdiv($somme, (string) $moyennes->count(), 6), '0.005', 2));
    }

    public function cloturer(AnneeScolaire $annee, User $auteur, ?string $motif = null): array
    {
        if (! $auteur->can('annees.cloturer')) {
            throw new RegleMetierException('Seul l’administrateur clôture l’année.');
        }
        if ($annee->etat !== EtatAnnee::Active) {
            throw new RegleMetierException('Seule une année active peut être clôturée.');
        }
        $controles = $this->controles($annee);
        $bloquants = collect($controles)->where('niveau', self::BLOQUANT);
        if ($bloquants->isNotEmpty()) {
            throw new RegleMetierException('Clôture impossible, à lever d’abord : '.$bloquants->map(fn (array $c) => '« '.$c['message'].' »')->implode(' ; ').'.');
        }
        $motif = trim((string) $motif) ?: null;

        return DB::transaction(function () use ($annee, $auteur, $motif, $controles) {
            $rapports = [];
            foreach ($this->entites() as $entite) {
                $rapports[] = $this->rapport($annee, $entite, $auteur, $motif, array_values(array_filter($controles, fn ($c) => $c['entite_id'] === $entite->id)));
            }
            $this->annees->cloturer($annee, $auteur);
            $this->journal->noter($annee, 'cloture', $motif, ['rapports' => count($rapports)]);

            return $rapports;
        });
    }

    /** @return Collection<int, RapportCloture> rapports de l'année, dernière version d'abord */
    public function rapports(AnneeScolaire $annee): Collection
    {
        return $this->entiteCourante->sansCloisonnement(fn () => RapportCloture::query()->with('entite')->where('annee_scolaire_id', $annee->id)
            ->orderBy('entite_id')->orderByDesc('version')->get()->toBase());
    }

    public function contenuPdf(RapportCloture $rapport): string
    {
        $contenu = Storage::disk('local')->get($rapport->pdf_chemin);
        if ($contenu === null || hash('sha256', $contenu) !== $rapport->empreinte_sha256) {
            throw new RegleMetierException('Le fichier du rapport est introuvable ou a été modifié : demandez à votre technicien de le restaurer depuis la sauvegarde de l’hébergement.');
        }

        return $contenu;
    }

    /** @param  list<array<string, mixed>>  $controles */
    private function rapport(AnneeScolaire $annee, Entite $entite, User $auteur, ?string $motif, array $controles): RapportCloture
    {
        return $this->entiteCourante->pour($entite->id, function () use ($annee, $entite, $auteur, $motif, $controles) {
            $donnees = $this->donnees($annee, $entite->id);
            $version = (int) RapportCloture::query()->where('annee_scolaire_id', $annee->id)->max('version') + 1;
            $pdf = $this->pdf->depuisVue('pdf.socle.rapport-cloture', [
                'entite' => $entite, 'annee' => $annee, 'donnees' => $donnees, 'controles' => $controles,
                'version' => $version, 'motif' => $motif, 'auteur' => $auteur, 'date' => now(),
            ]);
            $chemin = 'clotures/'.$entite->id.'/rapport-'.str($annee->libelle)->slug().'-v'.$version.'.pdf';
            Storage::disk('local')->put($chemin, $pdf);

            return RapportCloture::query()->create([
                'entite_id' => $entite->id, 'annee_scolaire_id' => $annee->id, 'version' => $version,
                'controles' => $controles, 'donnees' => $donnees, 'pdf_chemin' => $chemin,
                'empreinte_sha256' => hash('sha256', $pdf), 'motif' => $motif, 'cloture_par' => $auteur->id,
            ]);
        });
    }

    /**
     * Contrôles de l'établissement actif (P-ADM-2).
     *
     * @return list<array{niveau: string, code: string, message: string, lien: string}>
     */
    private function controlesDe(AnneeScolaire $annee): array
    {
        $controles = [];
        $derniere = Periode::query()->where('annee_scolaire_id', $annee->id)->orderByDesc('ordre')->first();
        $classes = Classe::query()->where('annee_scolaire_id', $annee->id)->where('archivee', false)
            ->whereIn('id', Inscription::query()->where('annee_scolaire_id', $annee->id)->where('etat', EtatInscription::Active)->select('classe_id'))
            ->orderBy('nom')->get();
        if ($derniere !== null) {
            $tenus = ConseilClasse::query()->where('periode_id', $derniere->id)
                ->whereIn('statut', [StatutConseil::Valide, StatutConseil::Publie, StatutConseil::Archive])->pluck('classe_id')->all();
            $manquants = $classes->reject(fn (Classe $c) => in_array($c->id, $tenus, true));
            if ($manquants->isNotEmpty()) {
                $controles[] = ['niveau' => self::BLOQUANT, 'code' => 'conseils', 'lien' => 'conseils',
                    'message' => 'Conseil du '.mb_strtolower($derniere->libelle).' non validé : '.$manquants->pluck('nom')->implode(', ').'.'];
            }
        }
        // CA-SOC-06 : le message nomme chaque caissier et sa session.
        $sessions = SessionCaisse::query()->whereNull('cloturee_le')->with('caissier')->orderBy('ouverte_le')->get();
        if ($sessions->isNotEmpty()) {
            $detail = $sessions->map(fn (SessionCaisse $s) => 'session n° '.$s->id.' de '.$s->caissier->nomComplet()
                .', ouverte le '.$s->ouverte_le->translatedFormat('j F Y à H:i'))->implode(' ; ');
            $controles[] = ['niveau' => self::BLOQUANT, 'code' => 'caisse', 'lien' => 'caisse',
                'message' => 'Caisse encore ouverte ('.$detail.') : le caissier doit clôturer sa session.'];
        }
        $demandes = DemandeValidation::query()->where('statut', StatutDemande::EnAttente)->count();
        if ($demandes > 0) {
            $controles[] = ['niveau' => self::BLOQUANT, 'code' => 'validations', 'lien' => 'validations',
                'message' => $demandes.' demande(s) en attente dans « À valider » : acceptez-les ou refusez-les.'];
        }
        $candidats = Inscription::query()->where('annee_scolaire_id', $annee->id)->where('etat', EtatInscription::Active)
            ->whereHas('classe.niveau', fn ($q) => $q->where('est_niveau_examen', true))->pluck('id');
        $sansResultat = $candidats->diff(ResultatExamen::query()->whereIn('inscription_id', $candidats)->pluck('inscription_id'))->count();
        if ($sansResultat > 0) {
            $controles[] = ['niveau' => self::AVERTISSEMENT, 'code' => 'examens', 'lien' => 'resultats',
                'message' => $sansResultat.' candidat(s) au BEPC ou au BAC sans résultat saisi.'];
        }
        $nonLus = MotParent::query()->whereNull('lu_le')
            ->whereHas('inscription', fn ($q) => $q->where('annee_scolaire_id', $annee->id))->count();
        if ($nonLus > 0) {
            $controles[] = ['niveau' => self::AVERTISSEMENT, 'code' => 'mots', 'lien' => 'vie-scolaire',
                'message' => $nonLus.' mot(s) aux parents non lu(s).'];
        }

        return $controles;
    }

    /** @return Collection<int, Entite> */
    private function entites(): Collection
    {
        return $this->entiteCourante->sansCloisonnement(fn () => Entite::query()->actives()->orderBy('id')->get()->toBase());
    }
}
