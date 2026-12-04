<?php

namespace App\Domaine\Communication\Sms;

/**
 * Nombre de SMS facturés pour un texte (RG-POR-03).
 *
 * Alphabet GSM 7 bits : 160 caractères pour un SMS seul, 153 par partie au-delà.
 * Un seul caractère hors alphabet (ê, ç minuscule, œ, emoji…) fait passer tout
 * le message en UCS-2 : 70 caractères, puis 67 par partie.
 */
final class CompteurSms
{
    private const GSM_BASE = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";

    /** Caractères de l'extension GSM : ils comptent double. */
    private const GSM_EXTENSION = '^{}\\[~]|€';

    /** Remplacements pour rester dans l'alphabet GSM, et donc à 160 caractères. */
    private const SIMPLIFICATIONS = [
        'â' => 'a', 'ê' => 'e', 'î' => 'i', 'ô' => 'o', 'û' => 'u', 'ë' => 'e', 'ï' => 'i', 'ÿ' => 'y',
        'ç' => 'c', 'á' => 'a', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
        'Â' => 'A', 'Ê' => 'E', 'Î' => 'I', 'Ô' => 'O', 'Û' => 'U', 'Ë' => 'E', 'Ï' => 'I', 'À' => 'A', 'È' => 'E', 'Ù' => 'U',
        'œ' => 'oe', 'Œ' => 'OE', '’' => "'", '‘' => "'", '«' => '"', '»' => '"', '“' => '"', '”' => '"',
        '–' => '-', '—' => '-', '…' => '...', "\u{00A0}" => ' ', "\u{202F}" => ' ',
    ];

    /** @return array{encodage: string, unites: int, sms: int} */
    public function compter(string $texte): array
    {
        $caracteres = mb_str_split($texte);
        $gsm = true;
        $unites = 0;

        foreach ($caracteres as $caractere) {
            if (str_contains(self::GSM_EXTENSION, $caractere)) {
                $unites += 2;
            } elseif (str_contains(self::GSM_BASE, $caractere)) {
                $unites++;
            } else {
                $gsm = false;
                break;
            }
        }

        if (! $gsm) {
            $unites = count($caracteres);

            return ['encodage' => 'UCS-2', 'unites' => $unites, 'sms' => $unites <= 70 ? 1 : (int) ceil($unites / 67)];
        }

        return ['encodage' => 'GSM-7', 'unites' => $unites, 'sms' => $unites <= 160 ? 1 : (int) ceil($unites / 153)];
    }

    public function simplifier(string $texte): string
    {
        return strtr($texte, self::SIMPLIFICATIONS);
    }
}
