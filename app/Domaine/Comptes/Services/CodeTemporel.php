<?php

namespace App\Domaine\Comptes\Services;

use InvalidArgumentException;

/** Codes TOTP RFC 6238, compatibles avec les applications d'authentification hors ligne. */
final class CodeTemporel
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public function nouveauSecret(): string
    {
        return $this->encoder(random_bytes(20));
    }

    public function code(string $secret, int $horodatage, int $chiffres = 6): string
    {
        if ($chiffres < 6 || $chiffres > 8) {
            throw new InvalidArgumentException('Le nombre de chiffres TOTP doit être compris entre 6 et 8.');
        }

        $compteur = intdiv($horodatage, 30);
        $message = pack('N2', intdiv($compteur, 4_294_967_296), $compteur % 4_294_967_296);
        $empreinte = hash_hmac('sha1', $message, $this->decoder($secret), true);
        $offset = ord($empreinte[strlen($empreinte) - 1]) & 0x0F;
        $nombre = unpack('N', substr($empreinte, $offset, 4))[1] & 0x7FFFFFFF;
        $modulo = 10 ** $chiffres;

        return str_pad((string) ($nombre % $modulo), $chiffres, '0', STR_PAD_LEFT);
    }

    public function verifier(string $secret, string $code, ?int $horodatage = null): bool
    {
        return $this->pas($secret, $code, $horodatage) !== null;
    }

    /** Pas de 30 secondes auquel ce code correspond (une demi-minute de décalage admise), sinon null. */
    public function pas(string $secret, string $code, ?int $horodatage = null): ?int
    {
        $code = trim($code);
        if (! preg_match('/^\d{6}$/D', $code)) {
            return null;
        }

        $horodatage ??= time();
        foreach ([-1, 0, 1] as $decalage) {
            $instant = $horodatage + ($decalage * 30);
            if (hash_equals($this->code($secret, $instant), $code)) {
                return intdiv($instant, 30);
            }
        }

        return null;
    }

    private function encoder(string $octets): string
    {
        $sortie = '';
        $tampon = 0;
        $bits = 0;

        foreach (str_split($octets) as $octet) {
            $tampon = ($tampon << 8) | ord($octet);
            $bits += 8;
            while ($bits >= 5) {
                $bits -= 5;
                $sortie .= self::ALPHABET[($tampon >> $bits) & 31];
            }
        }
        if ($bits > 0) {
            $sortie .= self::ALPHABET[($tampon << (5 - $bits)) & 31];
        }

        return $sortie;
    }

    private function decoder(string $secret): string
    {
        $secret = strtoupper(str_replace('=', '', trim($secret)));
        if (! preg_match('/^[A-Z2-7]{16,128}$/D', $secret)) {
            throw new InvalidArgumentException('Le secret TOTP est invalide.');
        }

        $sortie = '';
        $tampon = 0;
        $bits = 0;
        foreach (str_split($secret) as $caractere) {
            $valeur = strpos(self::ALPHABET, $caractere);
            if ($valeur === false) {
                throw new InvalidArgumentException('Le secret TOTP est invalide.');
            }
            $tampon = ($tampon << 5) | $valeur;
            $bits += 5;
            if ($bits >= 8) {
                $bits -= 8;
                $sortie .= chr(($tampon >> $bits) & 255);
            }
        }

        if ($sortie === '') {
            throw new InvalidArgumentException('Le secret TOTP est invalide.');
        }

        return $sortie;
    }
}
