<?php

namespace App\Domaine\Socle\Licence;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Licence hors ligne (D1, D7) : vérification de la signature Ed25519 avec la
 * clé publique de l'éditeur. Ne bloque jamais l'usage ; limite seulement le
 * nombre d'entités.
 *
 * Format du fichier :
 * {"donnees": {"identifiant": "...", "titulaire": "...", "entites_max": 2,
 *   "support_jusqu_au": "2027-12-31", "emise_le": "2026-11-30"}, "signature": "<base64>"}
 * La signature porte sur json_encode(donnees triées par clé, sans échappement).
 */
final class VerificateurLicence
{
    private ?EtatLicence $memo = null;

    public function etat(): EtatLicence
    {
        if ($this->memo !== null) {
            return $this->memo;
        }

        $fichier = config('talensys.general.licence.fichier');

        if (! Storage::disk('local')->exists($fichier)) {
            return $this->memo = new EtatLicence(EtatLicence::ABSENTE);
        }

        return $this->memo = $this->verifier(
            (string) Storage::disk('local')->get($fichier),
            config('talensys.general.licence.cle_publique'),
            CarbonImmutable::today(),
        );
    }

    public function limiteEntites(): int
    {
        $etat = $this->etat();

        return $etat->estAuthentique()
            ? max(1, (int) $etat->entitesMax)
            : (int) config('talensys.general.licence.entites_sans_licence');
    }

    public function oublier(): void
    {
        $this->memo = null;
    }

    public function verifier(string $contenu, ?string $clePubliqueBase64, CarbonImmutable $aujourdhui): EtatLicence
    {
        try {
            $json = json_decode($contenu, true, flags: JSON_THROW_ON_ERROR);
            $donnees = $json['donnees'] ?? null;
            $signature = base64_decode((string) ($json['signature'] ?? ''), true);
            $cle = base64_decode((string) $clePubliqueBase64, true);

            if (! is_array($donnees) || $signature === false || $cle === false
                || strlen($cle) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES) {
                return new EtatLicence(EtatLicence::INVALIDE);
            }

            if (! sodium_crypto_sign_verify_detached($signature, self::messageSigne($donnees), $cle)) {
                return new EtatLicence(EtatLicence::INVALIDE);
            }

            $support = CarbonImmutable::parse((string) $donnees['support_jusqu_au'])->startOfDay();

            return new EtatLicence(
                $support->lessThan($aujourdhui) ? EtatLicence::SUPPORT_EXPIRE : EtatLicence::VALIDE,
                (string) $donnees['titulaire'],
                (int) $donnees['entites_max'],
                $support,
            );
        } catch (Throwable) {
            return new EtatLicence(EtatLicence::INVALIDE);
        }
    }

    /** @param  array<string, mixed>  $donnees */
    public static function messageSigne(array $donnees): string
    {
        ksort($donnees);

        return json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
