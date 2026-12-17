<?php

namespace App\Domaine\Socle\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Enums\DocumentSigne;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Modeles\Signature;
use App\Domaine\Socle\Modeles\SignatureDocument;
use App\Domaine\Socle\Support\ImagePng;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Signatures des documents (demande du responsable du 17/12/2026, sur le modèle de TalentSys
 * Supérieur, Paramétrage › Signatures électroniques) : le campus enregistre ses signataires
 * (nom, fonction, image, délégation) et choisit qui signe chaque document de DocumentSigne. Un
 * document a un seul signataire par campus ; sans signataire actif, il garde le signataire de
 * Paramètres › Établissement et se signe à la main. L'image s'imprime telle quelle : c'est une
 * signature numérisée, pas une signature électronique certifiée.
 */
final class Signatures
{
    public const DELEGATION = 'Pour le chef d’établissement et par délégation';

    /** Taille maximale de l'image déposée. */
    public const OCTETS = 2 * 1024 * 1024;

    public function __construct(
        private readonly EntiteCourante $entiteCourante,
    ) {}

    /** @return Collection<int, Signature> signatures du campus ouvert, actives d'abord */
    public function liste(): Collection
    {
        return Signature::query()->with('documents')->orderByDesc('actif')->orderBy('nom')->get()->toBase();
    }

    /** @return array<string, Signature> document => signature qui le signe (active ou non) dans le campus ouvert */
    public function attributions(): array
    {
        return SignatureDocument::query()->with('signature')->get()
            ->mapWithKeys(fn (SignatureDocument $ligne) => [$ligne->document->value => $ligne->signature])->all();
    }

    /**
     * Ajoute ou modifie une signature. Un document déjà signé par quelqu'un d'autre passe à
     * cette signature ; un document décoché n'a plus de signature (il se signe à la main).
     *
     * @param  array{nom?: mixed, fonction?: mixed, par_delegation?: mixed, documents?: mixed}  $donnees
     * @return array{signature: Signature, deplaces: list<string>} deplaces : « Certificat de scolarité (KONÉ Ibrahim) »
     */
    public function enregistrer(?Signature $signature, array $donnees, ?string $image, User $auteur): array
    {
        $this->exigerDroit($auteur);
        $nom = trim((string) ($donnees['nom'] ?? ''));
        $fonction = trim((string) ($donnees['fonction'] ?? ''));
        if ($nom === '' || mb_strlen($nom) > 120) {
            throw new RegleMetierException('Indiquez le nom du signataire (120 caractères au plus).');
        }
        if ($fonction === '' || mb_strlen($fonction) > 120) {
            throw new RegleMetierException('Indiquez sa fonction telle qu’elle s’imprime, par exemple « Le Proviseur » (120 caractères au plus).');
        }
        $documents = [];
        foreach ((array) ($donnees['documents'] ?? []) as $cle) {
            $documents[] = DocumentSigne::tryFrom((string) $cle) ?? throw new RegleMetierException('Document inconnu.');
        }
        if ($documents === []) {
            throw new RegleMetierException('Cochez au moins un document que cette personne signe.');
        }
        if ($signature === null && $image === null) {
            throw new RegleMetierException('Déposez l’image de la signature : une photo ou un scan, en PNG ou JPEG.');
        }
        if ($image !== null && ! ImagePng::acceptable($image, self::OCTETS)) {
            throw new RegleMetierException('La signature doit être une image PNG ou JPEG de 2 Mo au plus.');
        }

        $entiteId = $signature->entite_id ?? $this->entiteCourante->pourSaisie();
        $nouveauChemin = null;
        if ($image !== null) {
            $nouveauChemin = 'signatures/'.$entiteId.'/'.Str::uuid().'.png';
            Storage::disk('local')->put($nouveauChemin, ImagePng::normaliser($image, 800));
        }
        $ancienChemin = $nouveauChemin !== null ? $signature?->image_chemin : null;

        try {
            $resultat = DB::transaction(function () use ($signature, $entiteId, $nom, $fonction, $donnees, $nouveauChemin, $documents, $auteur) {
                $valeurs = ['nom' => $nom, 'fonction' => $fonction, 'par_delegation' => (bool) ($donnees['par_delegation'] ?? false)];
                if ($signature === null) {
                    $signature = Signature::query()->create($valeurs + ['entite_id' => $entiteId, 'image_chemin' => (string) $nouveauChemin, 'actif' => true, 'cree_par' => $auteur->id]);
                } else {
                    $signature->update($valeurs + ($nouveauChemin !== null ? ['image_chemin' => $nouveauChemin] : []) + ['modifie_par' => $auteur->id]);
                }

                $existantes = SignatureDocument::query()->with('signature')->where('entite_id', $entiteId)->lockForUpdate()->get()
                    ->keyBy(fn (SignatureDocument $ligne) => $ligne->document->value);
                $deplaces = [];
                foreach ($documents as $document) {
                    $ligne = $existantes->get($document->value);
                    if ($ligne === null) {
                        SignatureDocument::query()->create(['entite_id' => $entiteId, 'document' => $document, 'signature_id' => $signature->id]);
                    } elseif ($ligne->signature_id !== $signature->id) {
                        if ($ligne->signature->actif) {
                            $deplaces[] = $document->libelle().' ('.$ligne->signature->nom.')';
                        }
                        $ligne->update(['signature_id' => $signature->id]);
                    }
                }
                $gardes = array_map(fn (DocumentSigne $d) => $d->value, $documents);
                foreach ($existantes as $cle => $ligne) {
                    if ($ligne->signature_id === $signature->id && ! in_array($cle, $gardes, true)) {
                        $ligne->delete();
                    }
                }

                return ['signature' => $signature, 'deplaces' => $deplaces];
            });
        } catch (Throwable $erreur) {
            if ($nouveauChemin !== null) {
                Storage::disk('local')->delete($nouveauChemin);
            }
            throw $erreur;
        }
        if ($ancienChemin) {
            Storage::disk('local')->delete($ancienChemin);
        }

        return $resultat;
    }

    /** Désactivée, la signature ne s'imprime plus ; réactivée, elle reprend ses documents. */
    public function changerEtat(Signature $signature, bool $actif, User $auteur): void
    {
        $this->exigerDroit($auteur);
        $signature->update(['actif' => $actif, 'modifie_par' => $auteur->id]);
    }

    /**
     * La signature active qui signe ce document dans le campus ; null : il se signe à la main
     * (signataire de Paramètres › Établissement).
     *
     * @return array{id: int, nom: string, fonction: string, delegation: bool, image: ?string}|null
     */
    public function pour(DocumentSigne $document, int $entiteId): ?array
    {
        $signature = $this->signataire($document, $entiteId);

        return $signature !== null ? $this->donnees($signature) : null;
    }

    /** Le signataire actif du document dans le campus, sans son image (données figées des bulletins). */
    public function signataire(DocumentSigne $document, int $entiteId): ?Signature
    {
        $ligne = SignatureDocument::query()->with('signature')->where('entite_id', $entiteId)->where('document', $document->value)->first();

        return $ligne !== null && $ligne->signature->actif ? $ligne->signature : null;
    }

    /**
     * Bulletins : la signature retenue à leur génération (donnée figée). Elle reste, même désactivée
     * depuis : un bulletin réimprimé seul est identique au PDF de la classe conservé à la validation.
     *
     * @return array{id: int, nom: string, fonction: string, delegation: bool, image: ?string}|null
     */
    public function parId(?int $id): ?array
    {
        $signature = $id ? Signature::query()->find($id) : null;

        return $signature !== null ? $this->donnees($signature) : null;
    }

    /** Le cachet du campus, à imprimer avec une signature (image, ou null). */
    public function cachet(Entite $entite): ?string
    {
        $disque = Storage::disk('local');

        return $entite->cachet_chemin && $disque->exists($entite->cachet_chemin)
            ? 'data:image/png;base64,'.base64_encode((string) $disque->get($entite->cachet_chemin)) : null;
    }

    /** @return array{id: int, nom: string, fonction: string, delegation: bool, image: ?string} */
    private function donnees(Signature $signature): array
    {
        $disque = Storage::disk('local');

        return [
            'id' => $signature->id,
            'nom' => $signature->nom,
            'fonction' => $signature->fonction,
            'delegation' => $signature->par_delegation,
            'image' => $disque->exists($signature->image_chemin) ? 'data:image/png;base64,'.base64_encode((string) $disque->get($signature->image_chemin)) : null,
        ];
    }

    private function exigerDroit(User $auteur): void
    {
        if (! $auteur->can('signatures.gerer')) {
            throw new RegleMetierException('La gestion des signatures est réservée au chef d’établissement et à l’administrateur.');
        }
    }
}
