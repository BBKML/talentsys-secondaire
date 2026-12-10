<?php

namespace App\Console\Commands;

use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Modules;
use App\Domaine\Socle\Services\Parametres;
use App\Domaine\VieScolaire\Services\NotificationsAbsences;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * VIE-05 : récapitulatif quotidien des absences aux parents, à l'heure fixée par chaque
 * établissement. Lancée régulièrement par le planificateur ; un parent n'est prévenu
 * qu'une fois par enfant et par jour (RG-VIE-03), quel que soit le nombre de passages.
 */
class RecapitulatifAbsences extends Command
{
    protected $signature = 'talensys:absences-recapitulatif';

    protected $description = 'Prévient par e-mail les parents des absents du jour (établissements en récapitulatif quotidien)';

    public function handle(EntiteCourante $entiteCourante, Parametres $parametres, NotificationsAbsences $notifications): int
    {
        $maintenant = CarbonImmutable::now();
        $entites = $entiteCourante->sansCloisonnement(fn () => Entite::query()->where('actif', true)->get());
        foreach ($entites as $entite) {
            // S2-10 : module « Absences et appel » désactivé pour cet établissement : rien à envoyer.
            if (! app(Modules::class)->actif('absences', $entite->id)) {
                continue;
            }
            if ($parametres->valeur('vie_scolaire.avis_absence', $entite->id) !== 'recapitulatif'
                || $maintenant->format('H:i') < (string) $parametres->valeur('vie_scolaire.heure_recapitulatif', $entite->id)) {
                continue;
            }
            $resultat = $entiteCourante->pour($entite->id, fn () => $notifications->notifier($entite->id, $maintenant->startOfDay()));
            if ($resultat['envoyes'] > 0) {
                $this->info("{$entite->nom} : {$resultat['envoyes']} parent(s) prévenu(s).");
            }
        }

        return self::SUCCESS;
    }
}
