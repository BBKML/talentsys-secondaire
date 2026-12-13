<?php

namespace App\Domaine\VieEtablissement\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Eleves\Services\Responsables;
use App\Domaine\Finances\Enums\EtatObligation;
use App\Domaine\Finances\Enums\NatureFrais;
use App\Domaine\Finances\Modeles\Obligation;
use App\Domaine\Finances\Modeles\TypeFrais;
use App\Domaine\Finances\Services\Obligations;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\JournalAudit;
use App\Domaine\Socle\Services\Modules;
use App\Domaine\Socle\Support\Montant;
use App\Domaine\VieEtablissement\Enums\StatutReunion;
use App\Domaine\VieEtablissement\Enums\TypeActivite;
use App\Domaine\VieEtablissement\Modeles\Activite;
use App\Domaine\VieEtablissement\Modeles\Club;
use App\Domaine\VieEtablissement\Modeles\DemandeClub;
use App\Domaine\VieEtablissement\Modeles\MembreClub;
use App\Domaine\VieEtablissement\Modeles\ParticipantActivite;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Clubs (ETB-03) et activités scolaires (ETB-04). La vie scolaire et le censeur gèrent tous les
 * clubs ; un enseignant gère les clubs qu'il encadre et leurs activités ; le directeur valide les
 * activités. Cotisation et frais passent par un type de frais « Activités » de la grille tarifaire,
 * fixé par la comptabilité. RG-ETB-04 : un élève ne part que si l'autorisation de son responsable
 * est enregistrée (portail, ou coupon signé saisi par le personnel).
 */
final class ClubsEtActivites
{
    public function __construct(
        private readonly EntiteCourante $entiteCourante,
        private readonly Obligations $obligations,
        private readonly JournalAudit $journal,
    ) {}

    // --- Droits -----------------------------------------------------------------------------------

    public function peutGererClub(User $utilisateur, ?Club $club): bool
    {
        if ($utilisateur->can('clubs.gerer')) {
            return true;
        }

        return $club !== null && $utilisateur->can('clubs.encadrer') && $utilisateur->personnel_id !== null
            && $club->encadreur_id === $utilisateur->personnel_id;
    }

    public function peutGererActivite(User $utilisateur, Activite $activite): bool
    {
        return $utilisateur->can('clubs.gerer') || $this->peutGererClub($utilisateur, $activite->club);
    }

    // --- Clubs ------------------------------------------------------------------------------------

    /** @return Collection<int, Club> */
    public function clubs(bool $avecArchives = false): Collection
    {
        return Club::query()->with(['encadreur', 'typeFrais'])->withCount(['membres' => fn ($q) => $q->enCours()])
            ->when(! $avecArchives, fn ($q) => $q->where('actif', true))->orderBy('nom')->get()->toBase();
    }

    /** @param  array<string, mixed>  $donnees  nom, description, encadreur_id, type_frais_id */
    public function enregistrerClub(?Club $club, array $donnees, User $auteur): Club
    {
        if (! $auteur->can('clubs.gerer')) {
            throw new RegleMetierException('Seuls la vie scolaire et le censeur créent ou modifient les clubs.');
        }
        $nom = trim((string) ($donnees['nom'] ?? ''));
        if ($nom === '') {
            throw new RegleMetierException('Indiquez le nom du club.');
        }
        if (Club::query()->where('nom', $nom)->when($club, fn ($q) => $q->whereKeyNot($club->id))->exists()) {
            throw new RegleMetierException("Un club « $nom » existe déjà.");
        }
        $valeurs = [
            'nom' => mb_substr($nom, 0, 100),
            'description' => trim((string) ($donnees['description'] ?? '')) ?: null,
            'encadreur_id' => ((int) ($donnees['encadreur_id'] ?? 0)) ?: null,
            'type_frais_id' => $this->typeFrais($donnees['type_frais_id'] ?? null)?->id,
        ];
        if ($club === null) {
            return Club::query()->create($valeurs + ['entite_id' => $this->entiteCourante->pourSaisie(), 'actif' => true]);
        }
        $club->update($valeurs);

        return $club->refresh();
    }

    public function archiverClub(Club $club, bool $actif, User $auteur): void
    {
        if (! $auteur->can('clubs.gerer')) {
            throw new RegleMetierException('Seuls la vie scolaire et le censeur archivent un club.');
        }
        $club->update(['actif' => $actif]);
    }

    /** @return Collection<int, MembreClub> membres de l'année en cours */
    public function membres(Club $club): Collection
    {
        return MembreClub::query()->with(['inscription.eleve', 'inscription.classe', 'obligation'])->enCours()->where('club_id', $club->id)->get()
            ->sortBy(fn (MembreClub $m) => mb_strtoupper($m->inscription->eleve->nom.' '.$m->inscription->eleve->prenoms))->values()->toBase();
    }

    /** Ajoute un élève ; la cotisation du club, s'il en a une, devient un frais dû (sauf si elle n'est pas demandée). */
    public function ajouterMembre(Club $club, Inscription $inscription, User $auteur, bool $cotisation = true): MembreClub
    {
        $this->exigerClub($auteur, $club);
        if (! $club->actif) {
            throw new RegleMetierException('Ce club est archivé.');
        }
        $inscription->loadMissing(['eleve', 'anneeScolaire']);
        $inscription->anneeScolaire->exigerModifiable();
        if ($inscription->etat !== EtatInscription::Active) {
            throw new RegleMetierException("{$inscription->eleve->prenoms} a quitté l’établissement.");
        }
        if (MembreClub::query()->enCours()->where('club_id', $club->id)->where('inscription_id', $inscription->id)->exists()) {
            throw new RegleMetierException("{$inscription->eleve->nomComplet()} est déjà membre du club.");
        }

        return DB::transaction(function () use ($club, $inscription, $auteur, $cotisation) {
            // Ajouté à la main alors qu'il l'avait demandé au portail : sa demande reçoit sa réponse.
            DemandeClub::query()->where('club_id', $club->id)->where('inscription_id', $inscription->id)->where('statut', DemandeClub::EN_ATTENTE)->get()
                ->each(fn (DemandeClub $demande) => $demande->update(['statut' => DemandeClub::ACCEPTEE, 'traitee_par' => $auteur->id, 'traitee_le' => now()]));
            // Sprint 2.1 : sans le module « Frais scolaires », aucune cotisation n'est demandée.
            $obligation = $club->type_frais_id !== null && $cotisation && app(Modules::class)->actif('frais', $inscription->entite_id)
                ? $this->obligations->ajouterFrais($inscription, TypeFrais::query()->findOrFail($club->type_frais_id), $auteur)
                : null;
            $existant = MembreClub::query()->where('club_id', $club->id)->where('inscription_id', $inscription->id)->first();
            if ($existant !== null) {
                // Retour dans le club la même année : la ligne reprend (unicité club + inscription).
                $existant->update(['jusqu_au' => null, 'obligation_id' => $obligation->id ?? $existant->obligation_id]);

                return $existant->refresh();
            }

            return MembreClub::query()->create([
                'club_id' => $club->id, 'inscription_id' => $inscription->id, 'depuis' => CarbonImmutable::today()->toDateString(), 'obligation_id' => $obligation?->id,
            ]);
        });
    }

    /** L'élève quitte le club ; sa cotisation est annulée si rien n'a encore été payé. */
    public function retirerMembre(MembreClub $membre, User $auteur): void
    {
        $membre->loadMissing(['club', 'obligation.echeances']);
        $this->exigerClub($auteur, $membre->club);
        DB::transaction(function () use ($membre) {
            $membre->update(['jusqu_au' => CarbonImmutable::today()->toDateString()]);
            $obligation = $membre->obligation;
            if ($obligation !== null && $obligation->etat === EtatObligation::Active && (int) $obligation->echeances->sum('montant_regle') === 0) {
                $this->obligations->annuler($obligation, 'Départ du club '.$membre->club->nom);
            }
        });
    }

    /** @return Collection<int, Club> clubs dont l'élève est membre cette année (fiche de l'élève) */
    public function clubsDe(Inscription $inscription): Collection
    {
        return Club::query()->whereIn('id', MembreClub::query()->enCours()->where('inscription_id', $inscription->id)->pluck('club_id'))->orderBy('nom')->get()->toBase();
    }

    // --- Activités --------------------------------------------------------------------------------

    /** @param  array<string, mixed>  $donnees  titre, type, date_debut, date_fin, lieu, club_id, classes, autorisation_requise, type_frais_id, budget */
    public function enregistrerActivite(?Activite $activite, array $donnees, User $auteur): Activite
    {
        $club = ((int) ($donnees['club_id'] ?? 0)) ? Club::query()->findOrFail((int) $donnees['club_id']) : null;
        if (! $auteur->can('clubs.gerer') && ! $this->peutGererClub($auteur, $club)) {
            throw new RegleMetierException('Vous organisez les activités des clubs que vous encadrez : choisissez votre club.');
        }
        if ($activite !== null && $activite->validee_le !== null) {
            throw new RegleMetierException('Cette activité est validée : elle ne se modifie plus (annulez-la si besoin).');
        }
        $titre = trim((string) ($donnees['titre'] ?? ''));
        if ($titre === '') {
            throw new RegleMetierException('Indiquez le titre de l’activité.');
        }
        $type = TypeActivite::tryFrom((string) ($donnees['type'] ?? '')) ?? throw new RegleMetierException('Choisissez le type d’activité.');
        $debut = $this->dateHeure($donnees['date_debut'] ?? null) ?? throw new RegleMetierException('Indiquez la date et l’heure de début.');
        $fin = $this->dateHeure($donnees['date_fin'] ?? null);
        if ($fin !== null && $fin->lt($debut)) {
            throw new RegleMetierException('La fin de l’activité ne peut pas précéder son début.');
        }
        $saisieBudget = trim((string) ($donnees['budget'] ?? ''));
        $budget = $saisieBudget === '' ? null : (Montant::lire($saisieBudget) ?? throw new RegleMetierException('Le budget est un montant entier en francs CFA.'));
        $valeurs = [
            'titre' => mb_substr($titre, 0, 150), 'type' => $type, 'date_debut' => $debut, 'date_fin' => $fin,
            'lieu' => mb_substr(trim((string) ($donnees['lieu'] ?? '')), 0, 150) ?: null,
            'club_id' => $club?->id,
            'autorisation_requise' => (bool) ($donnees['autorisation_requise'] ?? true),
            'type_frais_id' => $this->typeFrais($donnees['type_frais_id'] ?? null)?->id,
            'budget' => $budget,
        ];
        $classes = array_values(array_unique(array_map('intval', array_filter((array) ($donnees['classes'] ?? [])))));
        if (Classe::query()->whereIn('id', $classes)->count() !== count($classes)) {
            throw new RegleMetierException('Une des classes choisies n’existe pas dans cet établissement : rechargez la page.');
        }

        return DB::transaction(function () use ($activite, $valeurs, $classes, $auteur) {
            if ($activite === null) {
                $activite = Activite::query()->create($valeurs + ['entite_id' => $this->entiteCourante->pourSaisie(), 'statut' => StatutReunion::Prevue, 'creee_par' => $auteur->id]);
                $activite->classes()->sync($classes);

                return $activite;
            }
            $activite->update($valeurs);
            $avant = $activite->classes()->allRelatedIds()->map(fn ($id) => (int) $id)->sort()->values()->all();
            $activite->classes()->sync($classes);
            $apres = collect($classes)->sort()->values()->all();
            if ($avant !== $apres) {
                $this->journal->noter($activite, 'public_modifie', null, ['avant' => ['classes' => $avant], 'apres' => ['classes' => $apres]]);
            }

            return $activite->refresh();
        });
    }

    /** Le directeur valide l'activité : les autorisations peuvent être recueillies et les frais demandés. */
    public function valider(Activite $activite, User $auteur): void
    {
        if (! $auteur->can('activites.valider')) {
            throw new RegleMetierException('Seul le directeur valide une activité.');
        }
        if ($activite->statut !== StatutReunion::Prevue || $activite->validee_le !== null) {
            throw new RegleMetierException('Cette activité n’est plus à valider.');
        }
        $activite->update(['validee_le' => now(), 'validee_par' => $auteur->id]);
    }

    /**
     * Inscrit des élèves à l'activité ; ses frais, s'il y en a, deviennent dus.
     *
     * @param  list<int>  $inscriptionIds
     */
    public function ajouterParticipants(Activite $activite, array $inscriptionIds, User $auteur): int
    {
        $this->exigerActivite($auteur, $activite);
        if ($activite->statut !== StatutReunion::Prevue) {
            throw new RegleMetierException('Cette activité est '.mb_strtolower($activite->statut->libelle()).'.');
        }
        $deja = ParticipantActivite::query()->where('activite_id', $activite->id)->pluck('inscription_id')->all();
        $inscriptions = Inscription::query()->with(['eleve', 'anneeScolaire'])->whereIn('id', array_diff($inscriptionIds, $deja))
            ->where('etat', EtatInscription::Active)->get();
        // Sprint 2.1 : sans le module « Frais scolaires », aucune participation n'est demandée.
        $type = $activite->type_frais_id && app(Modules::class)->actif('frais', $activite->entite_id) ? TypeFrais::query()->findOrFail($activite->type_frais_id) : null;

        return DB::transaction(function () use ($activite, $inscriptions, $type, $auteur) {
            foreach ($inscriptions as $inscription) {
                $obligation = $type !== null ? $this->obligations->ajouterFrais($inscription, $type, $auteur) : null;
                ParticipantActivite::query()->create(['activite_id' => $activite->id, 'inscription_id' => $inscription->id, 'obligation_id' => $obligation?->id]);
            }

            return $inscriptions->count();
        });
    }

    /** @return Collection<int, Inscription> élèves proposés : ceux des classes visées, ou les membres du club */
    public function elevesProposes(Activite $activite): Collection
    {
        $classes = $activite->classes()->allRelatedIds()->all();
        $requete = Inscription::query()->with(['eleve', 'classe'])->where('etat', EtatInscription::Active);
        if ($classes !== []) {
            $requete->whereIn('classe_id', $classes);
        } elseif ($activite->club_id !== null) {
            $requete->whereIn('id', MembreClub::query()->enCours()->where('club_id', $activite->club_id)->pluck('inscription_id'));
        } else {
            return collect();
        }

        return $requete->get()->sortBy(fn (Inscription $i) => [$i->classe->nom, mb_strtoupper($i->eleve->nom.' '.$i->eleve->prenoms)])->values()->toBase();
    }

    /** Autorisation saisie par le personnel d'après le coupon signé par le responsable. */
    public function enregistrerAutorisation(ParticipantActivite $participant, User $auteur): void
    {
        $participant->load(['activite.club', 'inscription.eleve.responsabilites']);
        $this->exigerActivite($auteur, $participant->activite);
        $this->exigerAutorisable($participant);
        $prioritaire = $participant->inscription->eleve->responsabilites->sortByDesc('contact_prioritaire')->first();
        $participant->update(['autorisee_le' => now(), 'autorisee_par' => $prioritaire?->tuteur_id, 'autorisation_saisie_par' => $auteur->id]);
    }

    /** Autorisation donnée par un responsable depuis le portail. */
    public function autoriserDepuisPortail(int $participantId, User $parent): ParticipantActivite
    {
        abort_if($parent->tuteur_id === null, 404);

        return $this->entiteCourante->sansCloisonnement(function () use ($participantId, $parent) {
            $participant = ParticipantActivite::query()->with(['activite', 'inscription'])->findOrFail($participantId);
            $responsable = Responsabilite::query()->where('eleve_id', $participant->inscription->eleve_id)
                ->whereIn('tuteur_id', app(Responsables::class)->tuteursDuCompte($parent))->where('acces_portail', true)->exists();
            abort_unless($responsable, 404);
            // Sprint 2.1 : module « Clubs et activités » désactivé dans son établissement : introuvable.
            abort_unless(app(Modules::class)->actif('clubs', $participant->inscription->entite_id), 404);
            if ($parent->exists && $participant->autorisee_le === null) {
                $this->exigerAutorisable($participant);
                $participant->update(['autorisee_le' => now(), 'autorisee_par' => $parent->tuteur_id]);
            }

            return $participant->refresh();
        });
    }

    /**
     * Autorisations attendues d'un responsable (portail) : activités validées à venir.
     *
     * @param  list<int>  $inscriptionIds
     * @return Collection<int, ParticipantActivite>
     */
    public function autorisationsDe(array $inscriptionIds): Collection
    {
        return $this->entiteCourante->sansCloisonnement(fn () => ParticipantActivite::query()->with('activite')->whereIn('inscription_id', $inscriptionIds)
            ->whereHas('activite', fn ($q) => $q->where('autorisation_requise', true)->whereNotNull('validee_le')
                ->where('statut', StatutReunion::Prevue)->where('date_debut', '>=', now()->startOfDay()))
            ->get()->sortBy(fn (ParticipantActivite $p) => $p->activite->date_debut)->values()->toBase());
    }

    /**
     * Départ et présences. RG-ETB-04 : un élève sans autorisation enregistrée ne part pas.
     *
     * @param  array<int|string, mixed>  $presences  [participant_id => bool]
     */
    public function noterPresences(Activite $activite, array $presences, User $auteur): void
    {
        $this->exigerActivite($auteur, $activite);
        if ($activite->validee_le === null) {
            throw new RegleMetierException('L’activité doit d’abord être validée par le directeur.');
        }
        if ($activite->statut === StatutReunion::Annulee) {
            throw new RegleMetierException('Cette activité est annulée.');
        }
        $participants = ParticipantActivite::query()->with('inscription.eleve')->where('activite_id', $activite->id)->get();
        $sansAutorisation = $participants->filter(fn (ParticipantActivite $p) => (bool) ($presences[$p->id] ?? false) && $activite->autorisation_requise && $p->autorisee_le === null);
        if ($sansAutorisation->isNotEmpty()) {
            throw new RegleMetierException('Sans autorisation de leur responsable, ces élèves ne partent pas : '
                .$sansAutorisation->map(fn (ParticipantActivite $p) => $p->inscription->eleve->nomComplet())->implode(', ').'.');
        }
        DB::transaction(function () use ($participants, $presences) {
            foreach ($participants as $participant) {
                $participant->update(['present' => (bool) ($presences[$participant->id] ?? false)]);
            }
        });
    }

    /** Bilan après l'activité : elle passe à « tenue ». */
    public function enregistrerBilan(Activite $activite, string $bilan, User $auteur): void
    {
        $this->exigerActivite($auteur, $activite);
        if ($activite->validee_le === null || $activite->statut === StatutReunion::Annulee) {
            throw new RegleMetierException('Seule une activité validée et non annulée a un bilan.');
        }
        if ($activite->date_debut->isFuture()) {
            throw new RegleMetierException('Le bilan se rédige après l’activité.');
        }
        $activite->update(['bilan' => trim($bilan) ?: null, 'statut' => StatutReunion::Tenue]);
    }

    public function annuler(Activite $activite, string $motif, User $auteur): void
    {
        $this->exigerActivite($auteur, $activite);
        if ($activite->statut !== StatutReunion::Prevue) {
            throw new RegleMetierException('Seule une activité prévue peut être annulée.');
        }
        if (mb_strlen(trim($motif)) < 3) {
            throw new RegleMetierException('Indiquez le motif de l’annulation.');
        }
        DB::transaction(function () use ($activite, $motif) {
            // Les frais non payés de l'activité sont annulés ; ceux déjà payés restent à rembourser par la comptabilité.
            foreach (ParticipantActivite::query()->with('obligation.echeances')->where('activite_id', $activite->id)->get() as $participant) {
                $obligation = $participant->obligation;
                if ($obligation instanceof Obligation && $obligation->etat === EtatObligation::Active && (int) $obligation->echeances->sum('montant_regle') === 0) {
                    $this->obligations->annuler($obligation, 'Activité annulée : '.$activite->titre);
                }
            }
            $activite->update(['statut' => StatutReunion::Annulee, 'motif_annulation' => mb_substr(trim($motif), 0, 255)]);
        });
    }

    /** @return Collection<int, TypeFrais> types de frais « Activités » actifs (cotisations et frais de sortie) */
    public function typesFraisActivites(): Collection
    {
        return TypeFrais::query()->actifs()->where('nature', NatureFrais::Activite)->orderBy('libelle')->get()->toBase();
    }

    // --- Interne ----------------------------------------------------------------------------------

    private function typeFrais(mixed $id): ?TypeFrais
    {
        if (! (int) $id) {
            return null;
        }
        $type = TypeFrais::query()->find((int) $id);
        if ($type === null || $type->nature !== NatureFrais::Activite) {
            throw new RegleMetierException('Choisissez un type de frais « Activités » créé par la comptabilité.');
        }

        return $type;
    }

    private function exigerClub(User $auteur, Club $club): void
    {
        if (! $this->peutGererClub($auteur, $club)) {
            throw new RegleMetierException('Vous gérez seulement les clubs que vous encadrez.');
        }
    }

    private function exigerActivite(User $auteur, Activite $activite): void
    {
        if (! $this->peutGererActivite($auteur, $activite)) {
            throw new RegleMetierException('Vous gérez seulement les activités des clubs que vous encadrez.');
        }
    }

    private function exigerAutorisable(ParticipantActivite $participant): void
    {
        $activite = $participant->activite;
        if ($activite->validee_le === null) {
            throw new RegleMetierException('L’activité n’est pas encore validée par le directeur.');
        }
        if ($activite->statut !== StatutReunion::Prevue) {
            throw new RegleMetierException('Cette activité est '.mb_strtolower($activite->statut->libelle()).'.');
        }
    }

    private function dateHeure(mixed $saisie): ?CarbonImmutable
    {
        $saisie = trim((string) $saisie);
        if ($saisie === '') {
            return null;
        }

        return CarbonImmutable::createFromFormat('Y-m-d\TH:i', $saisie) ?: throw new RegleMetierException('Date et heure invalides.');
    }
}
