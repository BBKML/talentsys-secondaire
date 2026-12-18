<?php

namespace App\Domaine\Socle\Support;

use Symfony\Component\Process\ExecutableFinder;

/**
 * Localise mysqldump et mysql : configuration, PATH, puis installation Laragon. Ne sert plus qu'aux
 * outils de développement (talensys:schema-tests) : TalentSys ne fait plus de sauvegarde (17/12/2026).
 */
final class OutilsMysql
{
    public function chemin(string $outil): ?string
    {
        $configure = config("talensys.general.outils_mysql.$outil");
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
