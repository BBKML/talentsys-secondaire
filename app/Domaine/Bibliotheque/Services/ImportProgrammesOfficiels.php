<?php

namespace App\Domaine\Bibliotheque\Services;

use App\Domaine\Bibliotheque\Enums\CategorieRessource;
use App\Domaine\Bibliotheque\Modeles\Ressource;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Http\UploadedFile;
use Normalizer;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\Finder\Finder;

/**
 * Publie dans la bibliothèque d'un campus les programmes éducatifs officiels (décision du client
 * du 08/12/2026), en passant par le catalogue : mêmes contrôles de format et de poids qu'une
 * publication à l'écran. Chaque fichier est identifié par config/talensys/programmes-officiels.php ;
 * un fichier inconnu n'est pas publié, et une ressource déjà publiée sous le même titre non plus.
 */
final class ImportProgrammesOfficiels
{
    public function __construct(private readonly Catalogue $catalogue, private readonly EntiteCourante $entiteCourante) {}

    /**
     * @return array{publies: list<string>, deja: list<string>, inconnus: list<string>, refuses: array<string, string>}
     */
    public function importer(string $dossier, int $entiteId, User $auteur, string $visibilite = Ressource::VISIBLE_PERSONNEL): array
    {
        if (! is_dir($dossier)) {
            throw new RegleMetierException("Le dossier « $dossier » n’existe pas.");
        }
        if (! in_array($visibilite, [Ressource::VISIBLE_PERSONNEL, Ressource::VISIBLE_TOUS], true)) {
            throw new RegleMetierException('Visibilité : « personnel » (enseignants et administration) ou « tous ».');
        }
        $connus = [];
        foreach (config('talensys.programmes-officiels', []) as $nom => $description) {
            $connus[$this->cle((string) $nom)] = $description;
        }

        $registre = app(PermissionRegistrar::class);
        $equipe = $registre->getPermissionsTeamId();
        $registre->setPermissionsTeamId($entiteId);
        $auteur->unsetRelation('roles')->unsetRelation('permissions');

        try {
            return $this->entiteCourante->pour($entiteId, function () use ($dossier, $connus, $auteur, $visibilite) {
                if (! $this->catalogue->peutPublier($auteur)) {
                    throw new RegleMetierException('Ce compte ne publie pas dans la bibliothèque de ce campus : choisissez le bibliothécaire, un administrateur ou un super administrateur.');
                }
                $resultat = ['publies' => [], 'deja' => [], 'inconnus' => [], 'refuses' => []];
                $fichiers = Finder::create()->files()->in($dossier)->name('/\.pdf$/i')->sortByName();
                foreach ($fichiers as $fichier) {
                    $nom = $fichier->getFilename();
                    $description = $connus[$this->cle($nom)] ?? null;
                    if ($description === null) {
                        $resultat['inconnus'][] = $fichier->getRelativePathname();

                        continue;
                    }
                    [$matiereCode, $niveauCode, $precision] = $description;
                    $matiere = $matiereCode ? Matiere::query()->where('code', $matiereCode)->first() : null;
                    $niveau = $niveauCode ? Niveau::query()->where('code', $niveauCode)->first() : null;
                    $titre = $this->titre($matiere, $niveauCode, $precision);
                    if (Ressource::query()->where('categorie', CategorieRessource::ProgrammeOfficiel)->where('titre', $titre)->whereNull('archivee_le')->exists()) {
                        $resultat['deja'][] = $titre;

                        continue;
                    }
                    try {
                        $this->catalogue->publier([
                            'titre' => $titre,
                            'auteurs' => 'Ministère de l’Éducation nationale (Côte d’Ivoire)',
                            'categorie' => CategorieRessource::ProgrammeOfficiel->value,
                            'matiere_id' => $matiere?->id,
                            'niveau_id' => $niveau?->id,
                            'description' => 'Programme éducatif et guide d’exécution officiels. Fichier d’origine : '.$nom.'.',
                            'visibilite' => $visibilite,
                        ], new UploadedFile($fichier->getPathname(), $nom, 'application/pdf', null, true), $auteur);
                        $resultat['publies'][] = $titre;
                    } catch (RegleMetierException $refus) {
                        $resultat['refuses'][$nom] = $refus->getMessage();
                    }
                }

                return $resultat;
            });
        } finally {
            $registre->setPermissionsTeamId($equipe);
            $auteur->unsetRelation('roles')->unsetRelation('permissions');
        }
    }

    private function titre(?Matiere $matiere, ?string $niveau, ?string $precision): string
    {
        $classe = trim(($niveau ?? '').' '.($precision ?? ''));

        return 'Programme éducatif – '.($matiere->libelle ?? $precision ?? 'document').($niveau !== null ? ' – '.$classe : ($matiere ? ' – '.$precision : ''));
    }

    /** Nom comparable : même forme Unicode (un nom de fichier peut arriver décomposé), sans casse. */
    private function cle(string $nom): string
    {
        $forme = class_exists(Normalizer::class) ? Normalizer::normalize($nom, Normalizer::FORM_C) : false;

        return mb_strtolower($forme ?: $nom);
    }
}
