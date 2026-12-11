<?php

namespace App\Domaine\VieScolaire\Services;

use App\Domaine\Communication\Notifications\NotificationInterne;
use App\Domaine\Communication\Services\AvisFamilles;
use App\Domaine\Communication\Services\Destinataires;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\VieScolaire\Enums\StatutAbsence;
use App\Domaine\VieScolaire\Modeles\Absence;
use App\Domaine\VieScolaire\Modeles\DemandeJustification;
use App\Domaine\VieScolaire\Modeles\MotifAbsence;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Justification d'absence en ligne (portail des familles, validée le 06/12/2026) : le responsable
 * dépose un motif et, s'il le souhaite, la photo du justificatif ; rien ne change dans l'assiduité
 * tant que la vie scolaire n'a pas accepté. L'acceptation passe par `Absences::justifier` (VIE-03) :
 * mêmes règles, même journée entière justifiée. Un élève ne justifie pas lui-même ses absences.
 */
final class JustificationsEnLigne
{
    /** Délai, en jours, pour justifier en ligne une absence (proposé, validé le 06/12/2026). */
    public const DELAI_JOURS = 30;

    public function __construct(private readonly Absences $absences) {}

    /**
     * Journées que ce responsable peut encore justifier : absences ou retards non justifiés des
     * 30 derniers jours, sans demande en attente.
     *
     * @return list<CarbonImmutable>
     */
    public function journeesAJustifier(Inscription $inscription): array
    {
        $enAttente = DemandeJustification::query()->where('inscription_id', $inscription->id)->where('statut', DemandeJustification::EN_ATTENTE)
            ->pluck('date_absence')->map(fn ($d) => CarbonImmutable::parse($d)->toDateString())->all();

        return Absence::query()->where('inscription_id', $inscription->id)->where('statut', StatutAbsence::NonJustifiee)
            ->where('date_absence', '>=', CarbonImmutable::today()->subDays(self::DELAI_JOURS)->toDateString())
            ->orderByDesc('date_absence')->pluck('date_absence')
            ->map(fn ($d) => CarbonImmutable::parse($d)->startOfDay())
            ->unique(fn (CarbonImmutable $d) => $d->toDateString())
            ->reject(fn (CarbonImmutable $d) => in_array($d->toDateString(), $enAttente, true))
            ->values()->all();
    }

    /** @return Collection<int, DemandeJustification> */
    public function demandesDe(Inscription $inscription): Collection
    {
        return DemandeJustification::query()->with('motif')->where('inscription_id', $inscription->id)
            ->orderByDesc('deposee_le')->limit(10)->get()->toBase();
    }

    /** @return Collection<int, DemandeJustification> */
    public function enAttente(): Collection
    {
        return DemandeJustification::query()->with(['inscription.eleve', 'inscription.classe', 'motif', 'tuteur'])
            ->where('statut', DemandeJustification::EN_ATTENTE)->orderBy('deposee_le')->get()->toBase();
    }

    /** Le responsable (compte du portail relié à un tuteur) dépose sa demande pour une journée. */
    public function deposer(User $parent, Inscription $inscription, string $date, int $motifId, ?string $commentaire, ?UploadedFile $piece): DemandeJustification
    {
        if (($parent->tuteur_id ?? null) === null || ! $parent->exists) {
            throw new RegleMetierException('Seul un responsable de l’élève peut justifier une absence en ligne.');
        }
        $jour = $this->journeesAJustifier($inscription);
        $choisi = collect($jour)->first(fn (CarbonImmutable $d) => $d->toDateString() === $date)
            ?? throw new RegleMetierException('Choisissez une journée d’absence non justifiée des '.self::DELAI_JOURS.' derniers jours.');
        $motif = MotifAbsence::query()->where('actif', true)->find($motifId) ?? throw new RegleMetierException('Choisissez le motif de l’absence.');
        $commentaire = trim((string) $commentaire);
        if (mb_strlen($commentaire) > 500) {
            throw new RegleMetierException('Le message tient en 500 caractères au plus.');
        }
        if ($piece !== null && (! in_array(strtolower($piece->getClientOriginalExtension()), ['jpg', 'jpeg', 'png', 'pdf'], true) || $piece->getSize() > 5 * 1024 * 1024)) {
            throw new RegleMetierException('Joignez une photo JPG ou PNG, ou un PDF, de 5 Mo au plus.');
        }
        $chemin = $piece?->store('vie-scolaire/justificatifs', 'local');
        $chemin = is_string($chemin) ? $chemin : null;

        try {
            $demande = DemandeJustification::query()->create([
                'entite_id' => $inscription->entite_id, 'inscription_id' => $inscription->id, 'date_absence' => $choisi->toDateString(),
                'motif_absence_id' => $motif->id, 'commentaire' => $commentaire === '' ? null : $commentaire,
                'justificatif_chemin' => $chemin, 'statut' => DemandeJustification::EN_ATTENTE,
                'tuteur_id' => $parent->tuteur_id, 'deposee_par' => $parent->id, 'deposee_le' => now(),
            ]);
        } catch (Throwable $erreur) {
            // Pas de pièce orpheline sur le disque si la demande n'est pas enregistrée.
            if ($chemin !== null) {
                Storage::disk('local')->delete($chemin);
            }
            if ($erreur instanceof UniqueConstraintViolationException) {
                // Double envoi du formulaire : la première demande suffit (index unique en_attente_unique).
                throw new RegleMetierException('Une justification de cette journée attend déjà la vie scolaire.');
            }
            throw $erreur;
        }
        $this->prevenirVieScolaire($parent, $inscription, $choisi, $motif);

        return $demande;
    }

    /** Cloche de la vie scolaire (absences.gerer dans l'établissement) : la demande attend dans « Vie scolaire ». */
    private function prevenirVieScolaire(User $parent, Inscription $inscription, CarbonImmutable $jour, MotifAbsence $motif): void
    {
        $inscription->loadMissing(['eleve', 'classe']);
        $notification = new NotificationInterne(
            'Justification d’absence envoyée en ligne',
            $parent->nomComplet().' justifie l’absence de '.$inscription->eleve->nomComplet().' ('.$inscription->classe->nom.') du '.$jour->format('d/m/Y').' : '.$motif->libelle.'. À vérifier dans « Vie scolaire ».',
            'vie-scolaire',
            'attention',
        );
        app(Destinataires::class)->avecPermission('absences.gerer', $inscription->entite_id, $parent)
            ->each(fn (User $compte) => $compte->notify($notification));
    }

    /** La vie scolaire accepte : la journée devient justifiée (VIE-03), avec la pièce jointe. */
    public function accepter(DemandeJustification $demande, User $auteur): int
    {
        $this->exigerVieScolaire($auteur, $demande);
        $ids = Absence::query()->where('inscription_id', $demande->inscription_id)->whereDate('date_absence', $demande->date_absence->toDateString())
            ->where('statut', StatutAbsence::NonJustifiee)->pluck('id')->map(fn ($id) => (int) $id)->all();

        return DB::transaction(function () use ($demande, $auteur, $ids) {
            $nombre = $ids === [] ? 0 : $this->absences->justifier($ids, $demande->motif_absence_id,
                $demande->commentaire === null ? 'Justifiée en ligne par la famille' : mb_substr('En ligne : '.$demande->commentaire, 0, 255),
                $demande->justificatif_chemin, $auteur);
            $demande->update(['statut' => DemandeJustification::ACCEPTEE, 'traitee_par' => $auteur->id, 'traitee_le' => now()]);

            return $nombre;
        });
    }

    public function refuser(DemandeJustification $demande, string $motif, User $auteur): void
    {
        $this->exigerVieScolaire($auteur, $demande);
        $motif = trim($motif);
        if ($motif === '' || mb_strlen($motif) > 255) {
            throw new RegleMetierException('Indiquez à la famille pourquoi la justification est refusée (255 caractères au plus).');
        }
        $demande->update(['statut' => DemandeJustification::REFUSEE, 'motif_refus' => $motif, 'traitee_par' => $auteur->id, 'traitee_le' => now()]);
        $demande->loadMissing('inscription');
        app(AvisFamilles::class)->prevenir($demande->inscription, 'justification_refusee', ['date' => $demande->date_absence->format('d/m/Y'), 'motif' => $motif], $demande);
    }

    /** Lecture de la pièce jointe d'une demande (photo ou PDF) sur le disque privé. */
    public function piece(DemandeJustification $demande): ?string
    {
        $chemin = $demande->justificatif_chemin;

        return $chemin !== null && Storage::disk('local')->exists($chemin) ? $chemin : null;
    }

    private function exigerVieScolaire(User $auteur, DemandeJustification $demande): void
    {
        if (! $auteur->can('absences.gerer')) {
            throw new RegleMetierException('Seule la vie scolaire traite les justifications envoyées par les familles.');
        }
        if ($demande->statut !== DemandeJustification::EN_ATTENTE) {
            throw new RegleMetierException('Cette demande a déjà été traitée.');
        }
    }
}
