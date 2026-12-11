<?php

namespace App\Domaine\Eleves\Services;

use App\Domaine\Communication\Notifications\NotificationInterne;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Modeles\DepotPiece;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\PieceFournie;
use App\Domaine\Eleves\Modeles\PieceRequise;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Carbon\CarbonImmutable;
use finfo;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Pièces du dossier envoyées depuis le portail (demande du client du 07/12/2026) : la pièce oubliée
 * à l'inscription n'oblige plus à revenir à l'école. Le parent, ou l'élève, envoie la photo ou le
 * PDF de la pièce ; rien ne change au dossier tant que le secrétariat ne l'a pas acceptée. Acceptée,
 * elle est reçue comme si on l'avait cochée au guichet (ELV-05), avec le fichier ; refusée, la
 * famille lit le motif et la renvoie.
 */
final class PiecesEnLigne
{
    /** Une photo prise au téléphone pèse souvent 3 à 6 Mo. */
    public const POIDS_MAXIMUM = 8 * 1024 * 1024;

    /** Extension => types acceptés, lus dans le contenu du fichier. */
    private const FORMATS = ['pdf' => ['application/pdf'], 'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png']];

    public const MESSAGE_FORMAT = 'Envoyez une photo (JPG ou PNG) ou un PDF de 8 Mo au plus.';

    public function __construct(private readonly Inscriptions $inscriptions) {}

    /**
     * Le dossier vu par la famille : chaque pièce exigée et où elle en est (« recue »,
     * « en_attente » du secrétariat, « refusee » à renvoyer, « a_fournir »).
     *
     * @return list<array{piece: PieceRequise, etat: string, recue_le: ?CarbonImmutable, depot: ?DepotPiece}>
     */
    public function dossier(Inscription $inscription): array
    {
        $depots = DepotPiece::query()->where('inscription_id', $inscription->id)->orderByDesc('deposee_le')->orderByDesc('id')->get()
            ->unique('piece_requise_id')->keyBy('piece_requise_id');

        return $this->inscriptions->pieces($inscription)->map(function (array $ligne) use ($depots) {
            /** @var DepotPiece|null $depot */
            $depot = $depots->get($ligne['piece']->id);
            $etat = match (true) {
                $ligne['fournie'] !== null => 'recue',
                $depot?->statut === DepotPiece::EN_ATTENTE => 'en_attente',
                $depot?->statut === DepotPiece::REFUSEE => 'refusee',
                default => 'a_fournir',
            };

            return ['piece' => $ligne['piece'], 'etat' => $etat, 'recue_le' => $ligne['fournie']?->recue_le, 'depot' => $depot];
        })->values()->all();
    }

    /** Le parent (responsable de l'élève) ou l'élève lui-même envoie une pièce encore attendue. */
    public function deposer(User $deposant, Inscription $inscription, int $pieceId, UploadedFile $fichier): DepotPiece
    {
        if (! $deposant->exists) {
            throw new RegleMetierException('L’aperçu du portail ne permet pas d’envoyer de pièce.');
        }
        $inscription->loadMissing('anneeScolaire');
        $inscription->anneeScolaire->exigerModifiable();
        if ($inscription->etat !== EtatInscription::Active) {
            throw new RegleMetierException('Cette inscription n’est plus en cours : adressez-vous au secrétariat.');
        }
        $ligne = collect($this->dossier($inscription))->first(fn (array $l) => $l['piece']->id === $pieceId)
            ?? throw new RegleMetierException('Cette pièce n’est pas demandée pour ce dossier.');
        if ($ligne['etat'] === 'recue') {
            throw new RegleMetierException('Le secrétariat a déjà reçu cette pièce.');
        }
        if ($ligne['etat'] === 'en_attente') {
            throw new RegleMetierException('Cette pièce attend déjà la vérification du secrétariat.');
        }
        [$extension, $type, $taille] = $this->verifier($fichier);
        $chemin = $fichier->storeAs('eleves/pieces/'.$inscription->id, Str::uuid().'.'.$extension, 'local');
        if ($chemin === false) {
            throw new RegleMetierException('La pièce n’a pas pu être enregistrée : réessayez.');
        }
        $nom = trim((string) preg_replace('/[^A-Za-z0-9 ._-]+/', '-', Str::limit(Str::ascii(pathinfo($fichier->getClientOriginalName(), PATHINFO_FILENAME)), 120, '')), ' .-') ?: 'piece';

        try {
            $depot = DepotPiece::query()->create([
                'entite_id' => $inscription->entite_id, 'inscription_id' => $inscription->id, 'piece_requise_id' => $pieceId,
                'fichier_chemin' => $chemin, 'fichier_nom' => $nom.'.'.$extension, 'fichier_taille' => $taille, 'fichier_type' => $type,
                'statut' => DepotPiece::EN_ATTENTE, 'deposee_par' => $deposant->id, 'deposee_le' => now(),
            ]);
        } catch (Throwable $erreur) {
            // Pas de fichier orphelin si l'envoi n'est pas enregistré.
            Storage::disk('local')->delete($chemin);
            if ($erreur instanceof UniqueConstraintViolationException) {
                // Double envoi du formulaire : le premier suffit (index unique en_attente_unique).
                throw new RegleMetierException('Cette pièce attend déjà la vérification du secrétariat.');
            }
            throw $erreur;
        }
        $this->prevenirSecretariat($depot, $ligne['piece'], $deposant, $inscription);

        return $depot;
    }

    /**
     * Cloche du secrétariat (comptes qui vérifient les pièces : inscriptions.modifier dans
     * l'établissement de l'élève) : une pièce attend, la notification ouvre la fiche de l'élève.
     */
    private function prevenirSecretariat(DepotPiece $depot, PieceRequise $piece, User $deposant, Inscription $inscription): void
    {
        $inscription->loadMissing(['eleve', 'classe']);
        $ids = DB::table('model_has_roles')
            ->join('role_has_permissions', 'role_has_permissions.role_id', '=', 'model_has_roles.role_id')
            ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->where('permissions.name', 'inscriptions.modifier')
            ->where('model_has_roles.'.config('permission.column_names.team_foreign_key'), $depot->entite_id)
            ->where('model_has_roles.model_type', (new User)->getMorphClass())
            ->distinct()->pluck('model_has_roles.model_id');
        $notification = new NotificationInterne(
            'Pièce du dossier envoyée en ligne',
            $deposant->nomComplet().' a envoyé « '.$piece->libelle.' » pour '.$inscription->eleve->nomComplet().' ('.$inscription->classe->nom.') : à vérifier dans sa fiche.',
            'eleves.fiche',
            'attention',
            ['eleve' => $inscription->eleve_id],
        );
        User::query()->whereIn('id', $ids)->where('actif', true)->whereKeyNot($deposant->id)->get()
            ->each(fn (User $compte) => $compte->notify($notification));
    }

    /** Le secrétariat accepte : la pièce est reçue aujourd'hui, avec le fichier envoyé. */
    public function accepter(DepotPiece $depot, User $auteur): void
    {
        $this->exigerSecretariat($auteur, $depot);
        $depot->loadMissing(['inscription.anneeScolaire', 'pieceRequise']);
        $depot->inscription->anneeScolaire->exigerModifiable();

        DB::transaction(function () use ($depot, $auteur) {
            $this->inscriptions->marquerPiece($depot->inscription, $depot->pieceRequise, true, $auteur, $depot->fichier_chemin);
            $depot->update(['statut' => DepotPiece::ACCEPTEE, 'traitee_par' => $auteur->id, 'traitee_le' => now()]);
        });
    }

    public function refuser(DepotPiece $depot, string $motif, User $auteur): void
    {
        $this->exigerSecretariat($auteur, $depot);
        $motif = trim($motif);
        if ($motif === '' || mb_strlen($motif) > 255) {
            throw new RegleMetierException('Dites à la famille pourquoi la pièce est refusée, par exemple « photo floue, renvoyez-la mieux éclairée » (255 caractères au plus).');
        }
        $depot->update(['statut' => DepotPiece::REFUSEE, 'motif_refus' => $motif, 'traitee_par' => $auteur->id, 'traitee_le' => now()]);
    }

    /**
     * Pièces à vérifier, les plus anciennes d'abord ; d'une inscription, ou de tout l'établissement.
     *
     * @return Collection<int, DepotPiece>
     */
    public function enAttente(?Inscription $inscription = null, int $limite = 50): Collection
    {
        return DepotPiece::query()->with(['inscription.eleve', 'inscription.classe', 'pieceRequise', 'deposant'])
            ->where('statut', DepotPiece::EN_ATTENTE)
            ->when($inscription, fn ($q) => $q->where('inscription_id', $inscription?->id))
            ->orderBy('deposee_le')->limit($limite)->get()->toBase();
    }

    public function nombreEnAttente(): int
    {
        return DepotPiece::query()->where('statut', DepotPiece::EN_ATTENTE)->count();
    }

    /** Fichier d'une pièce envoyée, ou du scan d'une pièce reçue, sur le disque privé. */
    public function fichier(DepotPiece|PieceFournie $piece): ?string
    {
        $chemin = $piece->fichier_chemin;

        return $chemin !== null && Storage::disk('local')->exists($chemin) ? $chemin : null;
    }

    /** @return array{0: string, 1: string, 2: int} extension, type lu dans le contenu, taille */
    private function verifier(UploadedFile $fichier): array
    {
        $extension = mb_strtolower($fichier->getClientOriginalExtension());
        $taille = (int) $fichier->getSize();
        if (! isset(self::FORMATS[$extension]) || $taille > self::POIDS_MAXIMUM) {
            throw new RegleMetierException(self::MESSAGE_FORMAT);
        }
        if ($taille === 0) {
            throw new RegleMetierException('Ce fichier est vide.');
        }
        $type = (string) (new finfo(FILEINFO_MIME_TYPE))->file((string) $fichier->getRealPath());
        if (! in_array($type, self::FORMATS[$extension], true)) {
            throw new RegleMetierException(self::MESSAGE_FORMAT);
        }

        return [$extension === 'jpeg' ? 'jpg' : $extension, $type, $taille];
    }

    private function exigerSecretariat(User $auteur, DepotPiece $depot): void
    {
        if (! $auteur->can('inscriptions.modifier')) {
            throw new RegleMetierException('Seul le secrétariat vérifie les pièces envoyées par les familles.');
        }
        if ($depot->statut !== DepotPiece::EN_ATTENTE) {
            throw new RegleMetierException('Cette pièce a déjà été vérifiée.');
        }
    }
}
