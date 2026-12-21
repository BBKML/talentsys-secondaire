<?php

namespace App\Http\Middleware;

use App\Domaine\Socle\Services\JournalAudit;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Audit B-04 : chaque fichier exporté (listes d'élèves, de parents, paie…) laisse une ligne au
 * journal d'audit — qui, quand, quel export, avec quels filtres. Posé sur toute route d'export
 * (vérifié par tests/Feature/Socle/JournalExportsTest).
 */
class JournaliserExport
{
    /** Libellé de chaque route d'export, tel qu'il apparaît dans le journal. */
    public const LIBELLES = [
        'eleves.excel' => 'Liste des élèves (Excel)',
        'eleves.pdf' => 'Liste des élèves (PDF)',
        'classes.export' => 'Liste de classe (Excel)',
        'parents.excel' => 'Liste des parents (Excel)',
        'parents.pdf' => 'Liste des parents (PDF)',
        'bourses.export' => 'Liste des boursiers (Excel)',
        'groupe.excel' => 'Tableau de bord du groupe (Excel)',
        'conseils.pv.excel' => 'Procès-verbal du conseil de classe (Excel)',
        'personnel.excel' => 'Liste du personnel (Excel)',
        'personnel.pdf' => 'Liste du personnel (PDF)',
        'heures-enseignants.export' => 'Heures des vacataires',
        'personnel-paie.cnps.excel' => 'Permanents déclarés à la CNPS (Excel)',
        'personnel-paie.cnps.pdf' => 'Permanents déclarés à la CNPS (PDF)',
        'personnel-paie.livre.excel' => 'Livre de paie (Excel)',
        'personnel-paie.livre.pdf' => 'État de paie (PDF)',
        'rapports.export' => 'Rapport financier (Excel)',
        'stock.export' => 'État du stock',
    ];

    public function __construct(private readonly JournalAudit $journal) {}

    public function handle(Request $requete, Closure $suite): Response
    {
        $reponse = $suite($requete);

        if ($reponse->isSuccessful()) {
            $nom = (string) $requete->route()?->getName();
            $parametres = array_map(
                fn ($valeur) => $valeur instanceof Model ? $valeur->getKey() : $valeur,
                $requete->route()?->parameters() ?? [],
            );
            $this->journal->noterExport(self::LIBELLES[$nom] ?? $nom, $parametres + $requete->except('page'));
        }

        return $reponse;
    }
}
