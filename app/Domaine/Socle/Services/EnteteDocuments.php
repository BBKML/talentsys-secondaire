<?php

namespace App\Domaine\Socle\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Socle\Documents\Pdf;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use Illuminate\Support\Facades\Storage;

/**
 * S2-04 : en-tête officiel des documents (bulletins, certificats, procès-verbaux, listes).
 * Chaque établissement règle sa DRENA, son IEPP, son code MENA, son n° d'autorisation et
 * 3 à 5 lignes d'en-tête ; sans réglage, l'en-tête officiel par défaut s'applique.
 * Les bulletins figent leur en-tête à la validation : un changement ne les touche pas.
 */
class EnteteDocuments
{
    public const MIN_LIGNES = 3;

    public const MAX_LIGNES = 5;

    /** En-tête officiel par défaut (à valider par le client). */
    public const LIGNES_PAR_DEFAUT = [
        'RÉPUBLIQUE DE CÔTE D’IVOIRE',
        'Union – Discipline – Travail',
        'MINISTÈRE DE L’ÉDUCATION NATIONALE ET DE L’ALPHABÉTISATION',
    ];

    /** @return list<string> lignes imprimées, de haut en bas */
    public function lignes(Entite $entite): array
    {
        $lignes = array_values(array_filter((array) $entite->entete_lignes, fn ($ligne) => trim((string) $ligne) !== ''));

        return $lignes !== [] ? $lignes : $this->lignesParDefaut($entite->drena);
    }

    /** @return list<string> */
    public function lignesParDefaut(?string $drena): array
    {
        $drena = trim((string) $drena);

        return $drena === '' ? self::LIGNES_PAR_DEFAUT : [...self::LIGNES_PAR_DEFAUT, $this->ligneDrena($drena)];
    }

    /** « DRENA de Bouaké », « DRENA d’Abidjan 1 ». */
    public function ligneDrena(string $drena): string
    {
        return preg_match('/^[AEIOUYÂÉÈÊÎÔ]/iu', $drena) === 1 ? 'DRENA d’'.$drena : 'DRENA de '.$drena;
    }

    /**
     * Ce que le composant `x-pdf.entete` imprime : les lignes officielles à gauche,
     * l'établissement à droite.
     *
     * @return array{lignes: list<string>, etablissement: array<string, ?string>}
     */
    public function pour(Entite $entite): array
    {
        return [
            'lignes' => $this->lignes($entite),
            'etablissement' => [
                'nom' => $entite->nom,
                'adresse' => $entite->adresse,
                'telephone' => $entite->telephone ? Telephone::formater($entite->telephone) : null,
                'autorisation' => $entite->numero_autorisation,
                'code_mena' => $entite->code_mena,
                'iepp' => $entite->iepp,
            ],
        ];
    }

    /**
     * @param  array{drena?: ?string, iepp?: ?string, code_mena?: ?string, numero_autorisation?: ?string, lignes?: array<int, ?string>}  $reglages
     */
    public function enregistrer(Entite $entite, array $reglages, User $auteur): void
    {
        $texte = fn (string $cle, int $max) => $this->texte($reglages[$cle] ?? null, $max);
        $lignes = array_values(array_filter(array_map(fn ($ligne) => trim((string) $ligne), $reglages['lignes'] ?? []), fn (string $ligne) => $ligne !== ''));
        if (count($lignes) < self::MIN_LIGNES || count($lignes) > self::MAX_LIGNES) {
            throw new RegleMetierException('L’en-tête compte de 3 à 5 lignes : complétez ou retirez des lignes ('.count($lignes).' aujourd’hui).');
        }
        foreach ($lignes as $ligne) {
            if (mb_strlen($ligne) > 120) {
                throw new RegleMetierException('Une ligne d’en-tête tient en 120 caractères au plus : raccourcissez « '.mb_substr($ligne, 0, 30).'… ».');
            }
        }
        $drena = $texte('drena', 120);
        if (! $auteur->can('etablissement.entete')) {
            throw new RegleMetierException('Seuls le directeur et l’administrateur règlent l’en-tête des documents.');
        }

        $entite->update([
            'drena' => $drena,
            'iepp' => $texte('iepp', 120),
            'code_mena' => $texte('code_mena', 30),
            'numero_autorisation' => $texte('numero_autorisation', 80),
            // L'en-tête par défaut n'est pas recopié : il suivra la DRENA si elle change.
            'entete_lignes' => $lignes === $this->lignesParDefaut($drena) ? null : $lignes,
        ]);
    }

    /**
     * Bulletin d'essai (élève fictif, sans valeur) pour vérifier l'en-tête avant de l'utiliser.
     *
     * @param  array{lignes: list<string>, etablissement: array<string, ?string>}|null  $entete  en-tête à essayer (par défaut, celui enregistré)
     */
    public function bulletinEssai(Entite $entite, ?array $entete = null): string
    {
        $logo = $entite->logo_chemin && Storage::disk('local')->exists($entite->logo_chemin)
            ? 'data:image/png;base64,'.base64_encode((string) Storage::disk('local')->get($entite->logo_chemin)) : null;

        return app(Pdf::class)->depuisVue('pdf.socle.bulletin-essai', [
            'entete' => $entete ?? $this->pour($entite),
            'logo' => $logo,
        ], 'portrait', 'a4', false);
    }

    private function texte(?string $valeur, int $max): ?string
    {
        $valeur = trim((string) $valeur);
        if (mb_strlen($valeur) > $max) {
            throw new RegleMetierException("Ce champ tient en $max caractères au plus : « ".mb_substr($valeur, 0, 30).'… ».');
        }

        return $valeur === '' ? null : $valeur;
    }
}
