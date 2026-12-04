<?php

namespace App\Domaine\Communication\Sms;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** Pilote d'essai : le SMS est écrit dans le journal de l'application, rien n'est envoyé. */
final class PiloteJournal implements PasserelleSms
{
    public function envoyer(string $numero, string $texte): string
    {
        $reference = 'journal-'.Str::lower(Str::random(10));
        Log::info("SMS (pilote journal) vers $numero : $texte", ['reference' => $reference]);

        return $reference;
    }

    public function description(): string
    {
        return 'Mode essai : les SMS sont écrits dans le journal de l’application, aucun n’est réellement envoyé.';
    }
}
