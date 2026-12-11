<?php

namespace App\Domaine\VieEtablissement\Services;

use App\Domaine\Communication\Services\AvisFamilles;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Finances\Modeles\TypeFrais;
use App\Domaine\Finances\Services\Tarifs;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\Modules;
use App\Domaine\VieEtablissement\Enums\StatutReunion;
use App\Domaine\VieEtablissement\Modeles\Activite;
use App\Domaine\VieEtablissement\Modeles\Club;
use App\Domaine\VieEtablissement\Modeles\DemandeClub;
use App\Domaine\VieEtablissement\Modeles\MembreClub;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;

/**
 * Entrer dans un club depuis le portail (décision du client du 07/12/2026) : l'élève demande,
 * l'encadreur du club ou la vie scolaire accepte ou refuse. Accepté, il devient membre par
 * ClubsEtActivites::ajouterMembre (ETB-03) : mêmes règles, et la cotisation du club, s'il en a
 * une, devient due à ce moment-là seulement. Ses parents voient la demande et sa réponse.
 * Membre, l'élève voit les activités à venir de ses clubs.
 */
final class AdhesionsClub
{
    public function __construct(
        private readonly ClubsEtActivites $clubs,
        private readonly Tarifs $tarifs,
    ) {}

    /**
     * Les clubs de l'établissement de l'élève, vus de son portail : membre ou non, sa dernière
     * demande, la cotisation qui lui serait demandée, les activités à venir.
     *
     * @return list<array{club: Club, membre: bool, demande: ?DemandeClub, cotisation: ?int, activites: Collection<int, Activite>}>
     */
    public function pourEleve(Inscription $inscription): array
    {
        $inscription->loadMissing(['classe', 'anneeScolaire']);
        $clubs = Club::query()->with(['encadreur', 'typeFrais'])->where('entite_id', $inscription->entite_id)->where('actif', true)->orderBy('nom')->get();
        $membreDe = MembreClub::query()->enCours()->where('inscription_id', $inscription->id)->pluck('club_id')->all();
        $demandes = DemandeClub::query()->where('inscription_id', $inscription->id)->orderByDesc('demandee_le')->orderByDesc('id')->get()
            ->unique('club_id')->keyBy('club_id');
        $activites = Activite::query()->whereIn('club_id', $membreDe)->where('statut', StatutReunion::Prevue)->whereNotNull('validee_le')
            ->where('date_debut', '>=', CarbonImmutable::today()->startOfDay())->orderBy('date_debut')->get()->groupBy('club_id');

        return $clubs->map(fn (Club $club) => [
            'club' => $club,
            'membre' => in_array($club->id, $membreDe, true),
            'demande' => $demandes->get($club->id),
            'cotisation' => $club->typeFrais ? $this->cotisation($inscription, $club->typeFrais) : null,
            'activites' => $activites->get($club->id, collect())->toBase(),
        ])->values()->all();
    }

    /** L'élève, connecté à son portail, demande à entrer dans un club. */
    public function demander(User $eleve, Inscription $inscription, int $clubId, ?string $message): DemandeClub
    {
        if (! $eleve->exists || $eleve->eleve_id === null || $eleve->eleve_id !== $inscription->eleve_id) {
            throw new RegleMetierException('Seul l’élève demande à entrer dans un club, depuis son propre portail.');
        }
        $inscription->loadMissing('anneeScolaire');
        $inscription->anneeScolaire->exigerModifiable();
        if ($inscription->etat !== EtatInscription::Active) {
            throw new RegleMetierException('Votre inscription n’est plus en cours : adressez-vous à la vie scolaire.');
        }
        $club = Club::query()->where('entite_id', $inscription->entite_id)->where('actif', true)->find($clubId)
            ?? throw new RegleMetierException('Ce club n’existe pas ou n’accueille plus de membres.');
        if (MembreClub::query()->enCours()->where('club_id', $club->id)->where('inscription_id', $inscription->id)->exists()) {
            throw new RegleMetierException("Vous êtes déjà membre du club {$club->nom}.");
        }
        $message = trim((string) $message);
        if (mb_strlen($message) > 300) {
            throw new RegleMetierException('Votre message tient en 300 caractères au plus.');
        }

        try {
            return DemandeClub::query()->create([
                'entite_id' => $inscription->entite_id, 'club_id' => $club->id, 'inscription_id' => $inscription->id,
                'message' => $message === '' ? null : $message, 'statut' => DemandeClub::EN_ATTENTE,
                'demandee_par' => $eleve->id, 'demandee_le' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new RegleMetierException("Votre demande pour le club {$club->nom} attend déjà la réponse de son encadreur.");
        }
    }

    /** L'élève renonce à sa demande avant la réponse. */
    public function retirer(User $eleve, DemandeClub $demande): void
    {
        $demande->loadMissing('inscription');
        if ($eleve->eleve_id === null || $eleve->eleve_id !== $demande->inscription->eleve_id) {
            throw new RegleMetierException('Seul l’élève retire sa demande.');
        }
        if ($demande->statut !== DemandeClub::EN_ATTENTE) {
            throw new RegleMetierException('Cette demande a déjà reçu sa réponse.');
        }
        $demande->update(['statut' => DemandeClub::RETIREE, 'traitee_par' => $eleve->id, 'traitee_le' => now()]);
    }

    /** L'encadreur ou la vie scolaire accepte : l'élève devient membre (cotisation due s'il y en a une). */
    public function accepter(DemandeClub $demande, User $auteur): MembreClub
    {
        $demande->loadMissing(['club', 'inscription']);
        $this->exigerGestion($auteur, $demande);

        // ajouterMembre passe la demande en attente à « acceptée », dans la même transaction.
        return $this->clubs->ajouterMembre($demande->club, $demande->inscription, $auteur);
    }

    public function refuser(DemandeClub $demande, string $motif, User $auteur): void
    {
        $demande->loadMissing('club');
        $this->exigerGestion($auteur, $demande);
        $motif = trim($motif);
        if ($motif === '' || mb_strlen($motif) > 255) {
            throw new RegleMetierException('Dites à l’élève pourquoi sa demande est refusée, par exemple « club complet cette année » (255 caractères au plus).');
        }
        $demande->update(['statut' => DemandeClub::REFUSEE, 'motif_refus' => $motif, 'traitee_par' => $auteur->id, 'traitee_le' => now()]);
        $demande->loadMissing('inscription');
        app(AvisFamilles::class)->prevenir($demande->inscription, 'club_refuse', ['club' => $demande->club->nom, 'motif' => $motif], $demande);
    }

    /** @return Collection<int, DemandeClub> demandes en attente d'un club, les plus anciennes d'abord */
    public function enAttente(Club $club): Collection
    {
        return DemandeClub::query()->with(['inscription.eleve', 'inscription.classe'])->where('club_id', $club->id)
            ->where('statut', DemandeClub::EN_ATTENTE)->orderBy('demandee_le')->get()->toBase();
    }

    /** @return array<int, int> club_id => demandes en attente, pour les clubs que ce compte gère */
    public function aTraiterPour(User $utilisateur): array
    {
        return DemandeClub::query()->with('club')->where('statut', DemandeClub::EN_ATTENTE)->get()
            ->filter(fn (DemandeClub $d) => $this->clubs->peutGererClub($utilisateur, $d->club))
            ->countBy('club_id')->all();
    }

    /** Montant de la cotisation pour cet élève, d'après la grille tarifaire (null si aucun tarif). */
    private function cotisation(Inscription $inscription, TypeFrais $type): ?int
    {
        // Sprint 2.1 : « Frais scolaires » désactivé : aucune cotisation n'est demandée.
        if (! app(Modules::class)->actif('frais', $inscription->entite_id)) {
            return null;
        }
        $ligne = $this->tarifs->ligneApplicable($this->tarifs->lignes($inscription->anneeScolaire, $type), $inscription->classe->niveau_id,
            $inscription->classe->serie_id, $inscription->statut_affectation, $inscription->regime);

        return $ligne !== null && $ligne->montant > 0 ? $ligne->montant : null;
    }

    private function exigerGestion(User $auteur, DemandeClub $demande): void
    {
        if (! $this->clubs->peutGererClub($auteur, $demande->club)) {
            throw new RegleMetierException('Seuls l’encadreur du club et la vie scolaire répondent aux demandes.');
        }
        if ($demande->statut !== DemandeClub::EN_ATTENTE) {
            throw new RegleMetierException('Cette demande a déjà reçu sa réponse.');
        }
    }
}
