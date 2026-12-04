<?php

namespace App\Console\Commands;

use App\Domaine\Pedagogie\Services\ChargeurReferentiels;
use Illuminate\Console\Command;

/** Ajoute les référentiels manquants (niveaux, séries, matières…) sans rien écraser. */
class ChargerReferentiels extends Command
{
    protected $signature = 'talensys:referentiels';

    protected $description = 'Ajoute les référentiels préchargés qui manquent (niveaux, séries, options, matières), sans modifier les existants';

    public function handle(ChargeurReferentiels $chargeur): int
    {
        $libelles = ['cycles' => 'Cycles', 'niveaux' => 'Niveaux', 'series' => 'Séries', 'options' => 'Options', 'matieres' => 'Matières', 'pieces' => 'Pièces du dossier'];

        foreach ($chargeur->charger() as $referentiel => $nombre) {
            $this->components->twoColumnDetail($libelles[$referentiel] ?? $referentiel, $nombre > 0 ? "$nombre ajouté(s)" : 'à jour');
        }

        return self::SUCCESS;
    }
}
