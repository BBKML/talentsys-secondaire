<?php

namespace App\Domaine\Evaluations\Services;

use App\Domaine\Communication\Notifications\NotificationInterne;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Eleves\Modeles\Tuteur;
use App\Domaine\Evaluations\Enums\QualiteMembre;
use App\Domaine\Evaluations\Enums\StatutConseil;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Modeles\MembreConseil;
use App\Domaine\Pedagogie\Enums\FonctionPersonnel;
use App\Domaine\Pedagogie\Modeles\Affectation;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Periode;
use App\Domaine\Socle\Services\JournalAudit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Programmation d'un conseil de classe (CC-1) : date, lieu, ordre du jour, composition et
 * convocation des membres. La composition habituelle (chef d'établissement, censeur, professeur
 * principal, professeurs de la classe, éducateur de niveau) se propose en un clic à partir des
 * rôles et des affectations ; l'administration l'ajuste.
 */
final class ProgrammationConseils
{
    public const ORDRE_DU_JOUR = "1. Ouverture de la séance et vérification des présences\n2. Bilan général de la classe : résultats et analyse par discipline\n3. Examen des résultats et du comportement de chaque élève\n4. Synthèse, mesures d’accompagnement et recommandations\n5. Clôture et lecture des décisions";

    public function __construct(
        private readonly ConseilsClasse $conseils,
        private readonly JournalAudit $journal,
    ) {}

    /**
     * Crée (en brouillon) ou modifie la programmation du conseil d'une classe pour une période.
     *
     * @param  array<string, mixed>  $donnees  date (Y-m-d), heure (H:i), lieu, ordre_du_jour
     * @return array{conseil: ConseilClasse, reconvoquer: bool}
     */
    public function programmer(Periode $periode, Classe $classe, array $donnees, User $auteur): array
    {
        $this->exigerDroit($auteur);
        if ($periode->annee_scolaire_id !== $classe->annee_scolaire_id) {
            throw new RegleMetierException('Cette période n’est pas de l’année de la classe.');
        }
        $date = $this->dateHeure($donnees['date'] ?? null, $donnees['heure'] ?? null)
            ?? throw new RegleMetierException('Indiquez la date et l’heure du conseil (par exemple 15:00).');
        if ($date->lt($periode->date_debut)) {
            throw new RegleMetierException("Le conseil du {$periode->libelle} se tient après le début de la période ({$periode->date_debut->format('d/m/Y')}).");
        }
        $lieu = trim((string) ($donnees['lieu'] ?? '')) ?: null;
        if ($lieu !== null && mb_strlen($lieu) > 100) {
            throw new RegleMetierException('Le lieu tient en 100 caractères.');
        }
        $ordre = trim((string) ($donnees['ordre_du_jour'] ?? '')) ?: self::ORDRE_DU_JOUR;

        return DB::transaction(function () use ($periode, $classe, $date, $lieu, $ordre, $auteur) {
            $conseil = ConseilClasse::query()->where('periode_id', $periode->id)->where('classe_id', $classe->id)->lockForUpdate()->first();
            if ($conseil === null) {
                $conseil = $this->conseils->ouvrir($periode, $classe);
                $conseil->update(['statut' => StatutConseil::Brouillon]);
            }
            $this->exigerModifiable($conseil);
            $dateChangee = $conseil->convoque_le !== null && ($conseil->date_prevue?->ne($date) || $conseil->lieu !== $lieu);
            $conseil->update(['date_prevue' => $date, 'lieu' => $lieu, 'ordre_du_jour' => $ordre, 'programme_par' => $auteur->id]);

            return ['conseil' => $conseil, 'reconvoquer' => $dateChangee];
        });
    }

    /**
     * Composition habituelle, ajoutée sans doublon : chef d'établissement (président), censeur(s),
     * professeur principal, professeurs de la classe avec leur matière, éducateur de niveau.
     */
    public function composerParDefaut(ConseilClasse $conseil, User $auteur): int
    {
        $this->exigerDroit($auteur);
        $this->exigerModifiable($conseil);
        $conseil->loadMissing(['classe', 'periode', 'membres']);
        $classe = $conseil->classe;
        $ajouts = 0;

        DB::transaction(function () use ($conseil, $classe, $auteur, &$ajouts) {
            $president = $this->personnelsDuRole('directeur', $conseil->entite_id)->first();
            if ($president !== null && ! $this->aQualite($conseil, QualiteMembre::President)) {
                $ajouts += $this->creer($conseil, QualiteMembre::President, ['personnel_id' => $president->id], $auteur) ? 1 : 0;
            }
            foreach ($this->personnelsDuRole('censeur', $conseil->entite_id) as $censeur) {
                $ajouts += $this->creer($conseil, QualiteMembre::Adjoint, ['personnel_id' => $censeur->id], $auteur) ? 1 : 0;
            }
            $affectations = Affectation::query()->with('matiere')->where('classe_id', $classe->id)
                ->enCoursOuAVenir($this->jourReference($conseil))->get()
                ->sortBy(fn (Affectation $a) => $a->matiere->ordre_bulletin ?? 0);
            if ($classe->professeur_principal_id !== null && ! $this->aQualite($conseil, QualiteMembre::ProfesseurPrincipal)) {
                $matierePP = $affectations->firstWhere('personnel_id', $classe->professeur_principal_id)?->matiere_id;
                $ajouts += $this->creer($conseil, QualiteMembre::ProfesseurPrincipal, ['personnel_id' => $classe->professeur_principal_id, 'matiere_id' => $matierePP], $auteur) ? 1 : 0;
            }
            foreach ($affectations as $affectation) {
                if ($affectation->personnel_id === $classe->professeur_principal_id) {
                    continue; // représenté comme professeur principal
                }
                $ajouts += $this->creer($conseil, QualiteMembre::Enseignant, ['personnel_id' => $affectation->personnel_id, 'matiere_id' => $affectation->matiere_id], $auteur) ? 1 : 0;
            }
            if ($classe->educateur_id !== null) {
                $ajouts += $this->creer($conseil, QualiteMembre::Educateur, ['personnel_id' => $classe->educateur_id], $auteur) ? 1 : 0;
            }
        });

        return $ajouts;
    }

    /**
     * Ajoute un membre. Les personnes viennent des données existantes : une fiche du personnel,
     * un élève de la classe (délégué) ou un responsable d'un élève de la classe (parents).
     *
     * @param  array<string, mixed>  $donnees  qualite, personnel_id | inscription_id | tuteur_id, matiere_id
     */
    public function ajouterMembre(ConseilClasse $conseil, array $donnees, User $auteur): MembreConseil
    {
        $this->exigerDroit($auteur);
        $this->exigerModifiable($conseil);
        $conseil->loadMissing(['classe', 'periode']);
        $qualite = QualiteMembre::tryFrom((string) ($donnees['qualite'] ?? '')) ?? throw new RegleMetierException('Choisissez la qualité du membre.');
        if ($qualite->estUnique() && $this->aQualite($conseil, $qualite)) {
            throw new RegleMetierException('Le conseil a déjà son '.mb_strtolower($qualite->libelle()).' : retirez-le d’abord pour le remplacer.');
        }

        $personne = match ($qualite->source()) {
            'eleve' => ['inscription_id' => $this->eleveDeLaClasse($conseil, (int) ($donnees['inscription_id'] ?? 0))->id],
            'tuteur' => ['tuteur_id' => $this->parentDeLaClasse($conseil, (int) ($donnees['tuteur_id'] ?? 0))->id],
            default => ['personnel_id' => $this->personnel($qualite, (int) ($donnees['personnel_id'] ?? 0))->id],
        };
        $matiereId = $qualite === QualiteMembre::Enseignant ? ((int) ($donnees['matiere_id'] ?? 0) ?: null) : null;

        $membre = $this->creer($conseil, $qualite, $personne + ['matiere_id' => $matiereId], $auteur)
            ?? throw new RegleMetierException('Cette personne figure déjà au conseil avec cette qualité.');
        // Conseil déjà convoqué : le nouveau membre l'est aussi.
        if ($conseil->convoque_le !== null) {
            $membre->update(['convoque_le' => now()]);
            $this->notifierMembres(collect([$membre]), $conseil, 'Convocation au conseil de classe');
        }

        return $membre;
    }

    public function retirerMembre(MembreConseil $membre, User $auteur): void
    {
        $this->exigerDroit($auteur);
        $membre->loadMissing('conseil');
        $this->exigerModifiable($membre->conseil);
        if ($membre->conseil->statut === StatutConseil::EnCours) {
            throw new RegleMetierException('La séance est ouverte : notez plutôt ce membre absent, avec le motif.');
        }
        $membre->delete();
    }

    /**
     * Convoque tous les membres (notification interne pour ceux qui ont un compte) ; le brouillon
     * devient « Programmé ». Une seconde convocation (date ou lieu changés) prévient de nouveau.
     *
     * @return array{membres: int, notifies: int}
     */
    public function convoquer(ConseilClasse $conseil, User $auteur): array
    {
        $this->exigerDroit($auteur);
        $this->exigerModifiable($conseil);
        $conseil->loadMissing(['classe', 'periode', 'membres.personnel.compte']);
        if ($conseil->date_prevue === null) {
            throw new RegleMetierException('Fixez d’abord la date, l’heure et le lieu du conseil.');
        }
        if ($conseil->date_prevue->isPast()) {
            throw new RegleMetierException('La date du conseil est passée : reprogrammez-le avant de convoquer.');
        }
        foreach ([QualiteMembre::President, QualiteMembre::Secretaire] as $requise) {
            if (! $this->aQualite($conseil, $requise)) {
                throw new RegleMetierException('Désignez le '.mb_strtolower($requise->libelle()).' avant de convoquer.');
            }
        }

        return DB::transaction(function () use ($conseil, $auteur) {
            $maintenant = now();
            MembreConseil::query()->where('conseil_classe_id', $conseil->id)->update(['convoque_le' => $maintenant]);
            $conseil->update([
                'convoque_le' => $maintenant,
                'statut' => $conseil->statut === StatutConseil::Brouillon ? StatutConseil::Programme : $conseil->statut,
            ]);
            $notifies = $this->notifierMembres($conseil->membres, $conseil, 'Convocation au conseil de classe');
            $this->journal->noter($conseil, 'convocation', null, ['membres' => $conseil->membres->count(), 'par' => $auteur->id]);

            return ['membres' => $conseil->membres->count(), 'notifies' => $notifies];
        });
    }

    /**
     * « Lancer la préparation » : les professeurs et l'éducateur sont invités à compléter notes,
     * appréciations et observations avant la séance.
     */
    public function lancerPreparation(ConseilClasse $conseil, User $auteur): int
    {
        $this->exigerDroit($auteur);
        if ($conseil->statut !== StatutConseil::Programme) {
            throw new RegleMetierException('Convoquez d’abord le conseil : la préparation suit la convocation.');
        }
        $conseil->loadMissing(['classe', 'periode', 'membres.personnel.compte']);
        $conseil->update(['statut' => StatutConseil::Preparation]);
        $concernes = $conseil->membres->filter(fn (MembreConseil $m) => in_array($m->qualite, [QualiteMembre::ProfesseurPrincipal, QualiteMembre::Enseignant, QualiteMembre::Educateur], true));

        return $this->notifierMembres($concernes, $conseil, 'Préparation du conseil de classe',
            'Complétez vos notes, appréciations et observations avant la séance.');
    }

    /**
     * Les membres convocables d'une qualité : fiches actives du personnel de l'établissement
     * (la direction seule peut présider).
     *
     * @return Collection<int, Personnel>
     */
    public function personnelsPour(QualiteMembre $qualite): Collection
    {
        return Personnel::query()->deLEntiteCourante()->where('actif', true)
            ->when($qualite === QualiteMembre::President, fn ($q) => $q->where('fonction', FonctionPersonnel::Direction))
            ->orderBy('nom')->orderBy('prenoms')->get()->toBase();
    }

    /** @return Collection<int, Inscription> */
    public function elevesPour(ConseilClasse $conseil): Collection
    {
        return Inscription::query()->with('eleve')->actives()->where('classe_id', $conseil->classe_id)->get()
            ->sortBy(fn (Inscription $i) => [$i->eleve->nom, $i->eleve->prenoms])->values()->toBase();
    }

    /** @return Collection<int, Tuteur> */
    public function parentsPour(ConseilClasse $conseil): Collection
    {
        $eleves = Inscription::query()->actives()->where('classe_id', $conseil->classe_id)->pluck('eleve_id');

        return Tuteur::query()->whereIn('id', Responsabilite::query()->whereIn('eleve_id', $eleves)->pluck('tuteur_id'))
            ->orderBy('nom')->orderBy('prenoms')->get()->toBase();
    }

    // ── Interne ───────────────────────────────────────────────

    /** @param  array<string, int|null>  $personne */
    private function creer(ConseilClasse $conseil, QualiteMembre $qualite, array $personne, User $auteur): ?MembreConseil
    {
        $existe = MembreConseil::query()->where('conseil_classe_id', $conseil->id)->where('qualite', $qualite)
            ->where(fn ($q) => $q->where('personnel_id', $personne['personnel_id'] ?? 0)->orWhere('inscription_id', $personne['inscription_id'] ?? 0)->orWhere('tuteur_id', $personne['tuteur_id'] ?? 0))
            ->when($qualite === QualiteMembre::Enseignant, fn ($q) => $q->where('matiere_id', $personne['matiere_id'] ?? null))
            ->exists();
        if ($existe) {
            return null;
        }

        return MembreConseil::query()->create($personne + [
            'entite_id' => $conseil->entite_id, 'conseil_classe_id' => $conseil->id, 'qualite' => $qualite, 'ajoute_par' => $auteur->id,
        ]);
    }

    private function aQualite(ConseilClasse $conseil, QualiteMembre $qualite): bool
    {
        return MembreConseil::query()->where('conseil_classe_id', $conseil->id)->where('qualite', $qualite)->exists();
    }

    private function personnel(QualiteMembre $qualite, int $id): Personnel
    {
        $personnel = $this->personnelsPour($qualite)->firstWhere('id', $id);
        if ($personnel === null) {
            throw new RegleMetierException($qualite === QualiteMembre::President
                ? 'Le président est le chef d’établissement ou son adjoint : choisissez une fiche du personnel de direction.'
                : 'Choisissez une personne du personnel de l’établissement (un intervenant extérieur s’enregistre d’abord dans Personnel, sans compte).');
        }

        return $personnel;
    }

    private function eleveDeLaClasse(ConseilClasse $conseil, int $id): Inscription
    {
        return $this->elevesPour($conseil)->firstWhere('id', $id)
            ?? throw new RegleMetierException('Le délégué est un élève de la '.$conseil->classe->nom.'.');
    }

    private function parentDeLaClasse(ConseilClasse $conseil, int $id): Tuteur
    {
        return $this->parentsPour($conseil)->firstWhere('id', $id)
            ?? throw new RegleMetierException('Le représentant des parents est le responsable d’un élève de la '.$conseil->classe->nom.'.');
    }

    /** @return Collection<int, Personnel> */
    private function personnelsDuRole(string $role, int $entiteId): Collection
    {
        $comptes = DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', $role)->where('model_has_roles.entite_id', $entiteId)
            ->where('model_has_roles.model_type', (new User)->getMorphClass())->pluck('model_id');

        return Personnel::query()->where('actif', true)
            ->whereIn('id', User::query()->whereIn('id', $comptes)->where('actif', true)->whereNotNull('personnel_id')->pluck('personnel_id'))
            ->orderBy('nom')->get()->toBase();
    }

    /**
     * @param  Collection<int, MembreConseil>  $membres
     */
    public function notifierMembres(Collection $membres, ConseilClasse $conseil, string $titre, ?string $complement = null): int
    {
        $texte = $conseil->classe->nom.' · '.$conseil->periode->libelle.' : le '.$conseil->date_prevue?->translatedFormat('l j F').' à '.$conseil->date_prevue?->format('H\hi')
            .($conseil->lieu ? ', '.$conseil->lieu : '').'.'.($complement ? ' '.$complement : '');
        $envoyes = 0;
        foreach ($membres as $membre) {
            $membre->loadMissing('personnel.compte');
            $compte = $membre->personnel?->compte;
            if ($compte !== null && $compte->actif) {
                // Les contributeurs vont à « Mes conseils », les autres membres au tableau des conseils.
                $route = in_array($membre->qualite, PreparationConseils::CONTRIBUTEURS, true) ? 'mes-conseils' : 'conseils';
                $compte->notify(new NotificationInterne($titre, $texte, $route));
                $envoyes++;
            }
        }

        return $envoyes;
    }

    private function exigerDroit(User $auteur): void
    {
        if (! $auteur->can('conseils.programmer')) {
            throw new RegleMetierException('Votre rôle ne permet pas de programmer les conseils de classe.');
        }
    }

    private function exigerModifiable(ConseilClasse $conseil): void
    {
        if (! $conseil->statut->estModifiable()) {
            throw new RegleMetierException('Ce conseil est terminé : sa programmation et sa composition ne changent plus.');
        }
    }

    private function jourReference(ConseilClasse $conseil): CarbonImmutable
    {
        $conseil->loadMissing('periode');

        return CarbonImmutable::today()->max($conseil->periode->date_debut)->min($conseil->periode->date_fin);
    }

    private function dateHeure(mixed $date, mixed $heure): ?CarbonImmutable
    {
        $heure = str_replace(['h', 'H', ' '], [':', ':', ''], trim((string) $heure));
        if (! is_string($date) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1 || preg_match('/^(\d{1,2}):(\d{2})$/', $heure, $m) !== 1 || (int) $m[1] > 23 || (int) $m[2] > 59) {
            return null;
        }
        try {
            return CarbonImmutable::createFromFormat('Y-m-d H:i', $date.' '.sprintf('%02d:%02d', (int) $m[1], (int) $m[2])) ?: null;
        } catch (Throwable) {
            return null;
        }
    }
}
