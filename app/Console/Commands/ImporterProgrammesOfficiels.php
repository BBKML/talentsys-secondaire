<?php

namespace App\Console\Commands;

use App\Domaine\Bibliotheque\Services\ImportProgrammesOfficiels;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use Illuminate\Console\Command;

/** Publie les programmes éducatifs officiels (PDF) dans la bibliothèque d'un campus (décision du client du 08/12/2026). */
class ImporterProgrammesOfficiels extends Command
{
    protected $signature = 'talensys:importer-programmes
        {dossier : dossier qui contient les PDF des programmes (sous-dossiers compris)}
        {--entite= : code du campus (facultatif s’il n’y en a qu’un)}
        {--auteur= : téléphone ou adresse e-mail du compte qui publie (bibliothécaire, administrateur)}
        {--tous : visibles aussi des élèves et des parents (par défaut : personnel seul)}';

    protected $description = 'Publier les programmes éducatifs officiels dans la bibliothèque, rangés par matière et par niveau';

    public function handle(ImportProgrammesOfficiels $import): int
    {
        $entites = Entite::query()->where('actif', true)->get();
        $code = trim((string) $this->option('entite'));
        $entite = $code !== '' ? $entites->firstWhere('code', $code) : ($entites->count() === 1 ? $entites->first() : null);
        if ($entite === null) {
            $this->components->error($code !== ''
                ? "Aucun campus actif avec le code « $code »."
                : 'Plusieurs campus : précisez lequel avec --entite= ('.$entites->pluck('code')->implode(', ').').');

            return self::FAILURE;
        }

        $identifiant = trim((string) $this->option('auteur'));
        $auteur = match (true) {
            $identifiant === '' => null,
            str_contains($identifiant, '@') => User::query()->where('email', mb_strtolower($identifiant))->first(),
            default => User::query()->where('telephone', Telephone::normaliser($identifiant))->first(),
        };
        if ($auteur === null) {
            $this->components->error($identifiant === ''
                ? 'Indiquez le compte qui publie avec --auteur= (téléphone ou adresse e-mail).'
                : "Aucun compte avec l'identifiant « $identifiant ».");

            return self::FAILURE;
        }

        try {
            $resultat = $import->importer((string) $this->argument('dossier'), $entite->id, $auteur, $this->option('tous') ? 'tous' : 'personnel');
        } catch (RegleMetierException $refus) {
            $this->components->error($refus->getMessage());

            return self::FAILURE;
        }

        $this->components->info(count($resultat['publies']).' programme(s) publié(s) dans la bibliothèque de '.$entite->nom.'.');
        if ($resultat['deja'] !== []) {
            $this->components->warn(count($resultat['deja']).' déjà présent(s), laissé(s) tel(s) quel(s).');
        }
        foreach ($resultat['inconnus'] as $fichier) {
            $this->components->warn("Fichier non identifié, non publié : $fichier (ajoutez-le à config/talensys/programmes-officiels.php).");
        }
        foreach ($resultat['refuses'] as $fichier => $motif) {
            $this->components->error("$fichier : $motif");
        }

        return $resultat['refuses'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
