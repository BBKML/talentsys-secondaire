<?php

namespace App\Domaine\VieEtablissement\Services;

use App\Domaine\Socle\Exceptions\RegleMetierException;
use Carbon\CarbonImmutable;

/**
 * Salle de visioconférence Jitsi Meet des réunions en ligne, sur le modèle de TalentSys Supérieur
 * (JitsiJaasService). Trois façons de la fournir (config/talensys/general.php, « visio ») :
 *  - JaaS (8x8) : salle intégrée à la page sur 8x8.vc ; un jeton signé lie l'accès à CETTE salle
 *    et expire à sa fermeture : connaître le nom de la salle ne suffit plus pour y entrer ;
 *  - serveur Jitsi Meet de l'établissement : salle intégrée à la page ;
 *  - meet.jit.si (service public, par défaut) : il n'accepte plus d'être intégré dans une autre
 *    page au-delà de quelques minutes ; la salle s'ouvre donc dans un nouvel onglet. Le nom de la
 *    salle, tiré au hasard, n'est montré qu'aux personnes convoquées.
 */
final class SalleVisio
{
    public const PUBLIC = 'meet.jit.si';

    public const JAAS = '8x8.vc';

    public function jaas(): bool
    {
        return filled(config('talensys.general.visio.jaas_app_id'))
            && filled(config('talensys.general.visio.jaas_cle_id'))
            && filled(config('talensys.general.visio.jaas_cle_privee'));
    }

    /** La salle s'affiche dans la page de TalentSys ; sinon elle s'ouvre dans un nouvel onglet. */
    public function integree(): bool
    {
        return $this->jaas() || $this->domaine() !== self::PUBLIC;
    }

    public function domaine(): string
    {
        if ($this->jaas()) {
            return self::JAAS;
        }
        $domaine = strtolower(trim((string) config('talensys.general.visio.domaine')));

        // Un nom de serveur seul (ni https://, ni chemin) : il entre aussi dans la politique de sécurité du contenu.
        return preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+(:\d{2,5})?$/', $domaine) ? $domaine : self::PUBLIC;
    }

    public function origine(): string
    {
        return 'https://'.$this->domaine();
    }

    /** Nom de la salle à donner à Jitsi (préfixé par l'identifiant de l'application JaaS). */
    public function nomSalle(string $salle): string
    {
        return $this->jaas() ? config('talensys.general.visio.jaas_app_id').'/'.$salle : $salle;
    }

    /** Adresse de la salle dans un nouvel onglet : nom affiché et langue française préremplis. */
    public function lienDirect(string $salle, string $nom): string
    {
        return $this->origine().'/'.$salle
            .'#userInfo.displayName='.rawurlencode((string) json_encode($nom, JSON_UNESCAPED_UNICODE))
            .'&config.defaultLanguage=%22fr%22&config.prejoinPageEnabled=true';
    }

    /**
     * Jeton JaaS (JWT RS256) lié à cette salle seule et valable jusqu'à sa fermeture ; null sans JaaS.
     * Pas d'enregistrement, de diffusion ni de transcription.
     */
    public function jeton(string $salle, string $nom, ?string $email, bool $moderateur, CarbonImmutable $expiration): ?string
    {
        if (! $this->jaas()) {
            return null;
        }
        $appId = (string) config('talensys.general.visio.jaas_app_id');
        $cleId = (string) config('talensys.general.visio.jaas_cle_id');
        $chemin = (string) config('talensys.general.visio.jaas_cle_privee');
        if (! preg_match('#^([A-Za-z]:)?[\\\\/]#', $chemin)) {
            $chemin = base_path($chemin);
        }
        $cle = is_file($chemin) && is_readable($chemin) ? openssl_pkey_get_private((string) file_get_contents($chemin)) : false;
        if ($cle === false) {
            throw new RegleMetierException('La salle de réunion ne peut pas s’ouvrir : sa clé (JaaS) est illisible. Demandez à votre technicien de vérifier TALENSYS_JAAS_CLE_PRIVEE.');
        }

        $maintenant = CarbonImmutable::now();
        $entete = ['alg' => 'RS256', 'kid' => $appId.'/'.$cleId, 'typ' => 'JWT'];
        $charge = [
            'aud' => 'jitsi',
            'iss' => 'chat',
            'sub' => $appId,
            'room' => $salle,
            'iat' => $maintenant->getTimestamp(),
            // Quelques secondes de marge pour une horloge de serveur en léger retard.
            'nbf' => $maintenant->getTimestamp() - 30,
            'exp' => $expiration->getTimestamp(),
            'context' => [
                'features' => ['livestreaming' => false, 'recording' => false, 'transcription' => false, 'outbound-call' => false],
                'user' => ['hidden-from-recorder' => false, 'moderator' => $moderateur, 'name' => $nom, 'email' => (string) $email],
            ],
        ];
        $donnees = self::base64Url((string) json_encode($entete)).'.'.self::base64Url((string) json_encode($charge, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $signature = '';
        if (! openssl_sign($donnees, $signature, $cle, OPENSSL_ALGO_SHA256)) {
            throw new RegleMetierException('La salle de réunion ne peut pas s’ouvrir : la signature de son jeton a échoué. Demandez à votre technicien de vérifier la clé JaaS.');
        }

        return $donnees.'.'.self::base64Url($signature);
    }

    private static function base64Url(string $valeur): string
    {
        return rtrim(strtr(base64_encode($valeur), '+/', '-_'), '=');
    }
}
