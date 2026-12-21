<?php

namespace App\Domaine\Socle\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Eleves\Enums\Regime;
use App\Domaine\Eleves\Enums\StatutAffectation;
use App\Domaine\Evaluations\Enums\Distinction;
use App\Domaine\Socle\Documents\Pdf;
use App\Domaine\Socle\Enums\DocumentSigne;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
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
        $image = fn (?string $chemin) => $chemin && Storage::disk('local')->exists($chemin)
            ? 'data:image/png;base64,'.base64_encode((string) Storage::disk('local')->get($chemin)) : null;
        $entete ??= $this->pour($entite);
        $signatures = app(Signatures::class);
        $signataire = $signatures->signataire(DocumentSigne::Bulletin, $entite->id);
        $parametres = app(Parametres::class);

        // Le vrai modèle de bulletin, rempli avec un élève fictif (critique des documents du 20/12/2026) :
        // ce qu'on vérifie ici est exactement ce qui sera imprimé, réglages du campus compris.
        $contenu = [
            'type' => 'periode',
            'entete' => $entete['lignes'],
            'etablissement' => $entete['etablissement'] + [
                'signataire_titre' => $signataire->fonction ?? ($entite->signataire_titre ?? 'Le chef d’établissement'),
                'signataire_nom' => $signataire !== null ? $signataire->nom : $entite->signataire_nom,
                'signataire_delegation' => (bool) $signataire?->par_delegation,
            ],
            'annee' => AnneeScolaire::active()->libelle ?? '2026-2027',
            'periode' => 'Premier trimestre',
            'classe' => '6e 1',
            'effectif' => 42,
            'professeur_principal' => 'M. KOUASSI Jean',
            'eleve' => [
                'nom' => 'ÉLÈVE EXEMPLE Aya', 'matricule' => '00000000A', 'matricule_national' => null, 'sexe' => 'Féminin',
                'naissance' => '12/03/2015 à Abidjan', 'redoublant' => false,
                'statut' => StatutAffectation::Affecte->libelle(), 'regime' => Regime::Externe->libelle(),
            ],
            'complements' => ['nationalite' => 'Ivoirienne', 'email' => $entite->email, 'rappel' => [], 'distinction_refusee' => false],
            'pied' => trim((string) $parametres->valeur('bulletins.pied', $entite->id)),
            'groupes' => [
                ['libelle' => 'Lettres', 'coefficients' => '7', 'points' => '85,50', 'moyenne' => '12,21', 'lignes' => [
                    self::ligneEssai('Français', '12,50', '3', '37,50', '8e', 'Assez bien'),
                    self::ligneEssai('Anglais', '11,00', '2', '22,00', '12e', 'Passable'),
                    self::ligneEssai('Histoire-Géographie', '13,00', '2', '26,00', '5e', 'Assez bien'),
                ]],
                ['libelle' => 'Sciences', 'coefficients' => '7', 'points' => '93,00', 'moyenne' => '13,29', 'lignes' => [
                    self::ligneEssai('Mathématiques', '14,00', '3', '42,00', '3e', 'Bien'),
                    self::ligneEssai('Physique-Chimie', '12,00', '2', '24,00', '9e', 'Assez bien'),
                    self::ligneEssai('Sciences de la vie et de la terre', '13,50', '2', '27,00', '6e', 'Assez bien'),
                ]],
                ['libelle' => 'Autres', 'coefficients' => '2', 'points' => '29,00', 'moyenne' => '14,50', 'lignes' => [
                    self::ligneEssai('Éducation physique et sportive', '15,00', '1', '15,00', '2e', 'Bien'),
                    self::ligneEssai('Éducation aux droits de l’homme et à la citoyenneté', '14,00', '1', '14,00', '4e', 'Bien'),
                ]],
            ],
            'total' => ['coefficients' => '16', 'points' => '207,50'],
            'moyenne' => '12,97',
            'rang' => '7e',
            'non_classe' => false,
            'classes' => 42,
            'statistiques' => ['moyenne' => '10,92', 'plus_forte' => '16,85', 'plus_faible' => '6,40'],
            'distinction' => Distinction::TableauHonneur->libelle(),
            'sanction_travail' => null,
            'sanction_conduite' => null,
            'appreciation' => 'Bon trimestre : continuez ainsi.',
            'assiduite' => ['justifiees' => '2 h', 'non_justifiees' => '0 h', 'exclusion' => null, 'retards' => 1, 'sanctions' => 0],
            'colonnes' => [
                'rang' => (bool) $parametres->valeur('bulletins.rang_matiere', $entite->id),
                'professeurs' => (bool) $parametres->valeur('bulletins.professeurs', $entite->id),
            ],
            'examen' => null,
        ];

        return app(Pdf::class)->depuisVue('pdf.evaluations.bulletins', [
            'bulletins' => [[
                'donnees' => ['contenu' => $contenu, 'rectificatif' => null, 'version' => 1, 'valide_le' => now()->format('d/m/Y')],
                'photo' => null,
                'signature' => $signatures->parId($signataire?->id),
            ]],
            'essai' => true,
            'logo' => $image($entite->logo_chemin),
            'cachet' => $image($entite->cachet_chemin),
            'titre' => 'Bulletin d’essai',
        ], 'portrait', 'a4', false);
    }

    /** @return array<string, ?string> une matière du bulletin d'essai */
    private static function ligneEssai(string $matiere, string $moyenne, string $coefficient, string $points, string $rang, string $appreciation): array
    {
        return ['matiere' => $matiere, 'moyenne' => $moyenne, 'coefficient' => $coefficient, 'points' => $points, 'rang' => $rang,
            'enseignant' => 'Professeur', 'appreciation' => $appreciation, 'moyenne_classe' => null];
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
