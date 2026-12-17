<?php

namespace App\Domaine\Socle\Sauvegardes;

use Symfony\Component\Process\ExecutableFinder;

/** Localise mysqldump et mysql : configuration, PATH, puis installation Laragon. */
final class OutilsMysql
{
    public function chemin(string $outil): ?string
    {
        $configure = config("talensys.general.sauvegarde.$outil");
        if (is_string($configure) && $configure !== '' && is_file($configure)) {
            return $configure;
        }

        $trouve = (new ExecutableFinder)->find($outil);
        if ($trouve !== null) {
            return $trouve;
        }

        foreach (glob('C:/laragon/bin/mysql/*/bin/'.$outil.'.exe') ?: [] as $candidat) {
            return $candidat;
        }

        return null;
    }
}
