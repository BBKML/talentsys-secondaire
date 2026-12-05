<?php

namespace App\Console\Commands;

use App\Domaine\Communication\Services\Messagerie;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Console\Command;

/** CA-SOC-02 : relance des e-mails abandonnés pendant une coupure d'internet. */
class RelancerEmails extends Command
{
    protected $signature = 'talensys:relancer-emails';

    protected $description = 'Remettre dans la file les e-mails abandonnés récemment (coupure d’internet)';

    public function handle(Messagerie $messagerie, EntiteCourante $entite): int
    {
        $nombre = $entite->sansCloisonnement(fn () => $messagerie->relancerAbandonnes());
        $this->info("$nombre e-mail(s) remis dans la file.");

        return self::SUCCESS;
    }
}
