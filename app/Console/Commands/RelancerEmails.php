<?php

namespace App\Console\Commands;

use App\Domaine\Communication\Services\EnvoiAutomatique;
use App\Domaine\VieScolaire\Services\NotificationsAbsences;
use Illuminate\Console\Command;

/**
 * CA-SOC-02 : relance des e-mails abandonnés pendant une coupure d'internet, puis envoi de tout ce
 * qui attend. L'application le fait d'elle-même après les pages (TravauxAutomatiques) ; la commande
 * sert au dépannage et au planificateur, s'il tourne.
 */
class RelancerEmails extends Command
{
    protected $signature = 'talensys:relancer-emails';

    protected $description = 'Relancer les e-mails abandonnés récemment (coupure d’internet) et envoyer ceux qui attendent';

    public function handle(EnvoiAutomatique $envois, NotificationsAbsences $absences): int
    {
        $relances = $envois->relancerAbandonnes();
        $absences->prevenirApresLesAppels();
        $envois->envoyerApresReponse();
        $partis = $envois->reprendre();
        $this->info("$relances e-mail(s) abandonné(s) relancé(s) ; $partis e-mail(s) parti(s).");

        return self::SUCCESS;
    }
}
