<?php

namespace App\Domaine\Pedagogie\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Pedagogie\Enums\TypePiecePersonnel;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Pedagogie\Modeles\PiecePersonnel;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Dossier du personnel (30/12/2026, écoles privées) : diplôme, autorisation d'enseigner et autres pièces. */
final class DossiersPersonnel
{
    /** @return Collection<int, PiecePersonnel> */
    public function pieces(Personnel $personnel, User $utilisateur): Collection
    {
        $this->exigerDroit($personnel, $utilisateur);

        return PiecePersonnel::query()->auDossier()->where('personnel_id', $personnel->id)->orderBy('type')->orderByDesc('delivree_le')->get();
    }

    /** @param  array<string, mixed>  $donnees  type, intitule, reference, delivree_le, expire_le */
    public function ajouter(Personnel $personnel, array $donnees, ?string $chemin, User $auteur): PiecePersonnel
    {
        $this->exigerDroit($personnel, $auteur);
        $type = TypePiecePersonnel::tryFrom((string) ($donnees['type'] ?? '')) ?? throw new RegleMetierException('Choisissez le type de pièce.');
        $intitule = trim((string) ($donnees['intitule'] ?? ''));
        $reference = trim((string) ($donnees['reference'] ?? ''));
        $delivree = $this->date($donnees['delivree_le'] ?? null);
        $expire = $this->date($donnees['expire_le'] ?? null);
        if (in_array($type, [TypePiecePersonnel::Diplome, TypePiecePersonnel::Autre], true) && $intitule === '') {
            throw new RegleMetierException($type === TypePiecePersonnel::Diplome ? 'Indiquez le nom du diplôme (par exemple « Licence de mathématiques »).' : 'Indiquez de quelle pièce il s’agit.');
        }
        if ($type === TypePiecePersonnel::Autorisation && $reference === '' && $chemin === null) {
            throw new RegleMetierException('Indiquez le numéro de l’autorisation d’enseigner, ou joignez le document.');
        }
        if ($delivree !== null && $delivree->isFuture()) {
            throw new RegleMetierException('La date de délivrance ne peut pas être dans le futur.');
        }
        if ($delivree !== null && $expire !== null && $expire->lt($delivree)) {
            throw new RegleMetierException('La fin de validité doit suivre la date de délivrance.');
        }

        return PiecePersonnel::query()->create([
            'personnel_id' => $personnel->id, 'type' => $type, 'intitule' => mb_substr($intitule, 0, 150) ?: null, 'reference' => mb_substr($reference, 0, 80) ?: null,
            'delivree_le' => $delivree?->toDateString(), 'expire_le' => $expire?->toDateString(), 'chemin' => $chemin, 'ajoutee_par' => $auteur->id,
        ]);
    }

    public function retirer(PiecePersonnel $piece, User $auteur): void
    {
        $this->exigerDroit($piece->personnel()->firstOrFail(), $auteur);
        $piece->update(['retiree_le' => now(), 'retiree_par' => $auteur->id]);
    }

    /** Les fiches n'ont pas d'établissement : la personne doit travailler dans celui de l'utilisateur. */
    public function exigerDroit(Personnel $personnel, User $utilisateur): void
    {
        if (! $utilisateur->can('personnel.dossier') || ! Personnel::query()->deLEntiteCourante()->whereKey($personnel->id)->exists()) {
            throw new RegleMetierException('Votre rôle ne permet pas de voir le dossier de cette personne.');
        }
    }

    private function date(mixed $saisie): ?CarbonImmutable
    {
        $texte = trim((string) $saisie);
        if ($texte === '') {
            return null;
        }
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $texte) === 1 ? CarbonImmutable::createFromFormat('!Y-m-d', $texte) : null;

        return $date ?: throw new RegleMetierException('Date invalide : utilisez le calendrier.');
    }
}
