<?php

namespace App\Domaine\Eleves\Services;

use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\Sequences;

/**
 * Matricule de l'élève (groupe) et numéro d'inscription (entité), selon les
 * formats paramétrés (RG-ELV-03). Un numéro n'est jamais réutilisé.
 */
final class Numerotation
{
    public function __construct(private readonly Sequences $sequences) {}

    public function matriculeEleve(AnneeScolaire $annee): string
    {
        return self::formater(
            (string) config('talensys.general.formats.matricule_eleve'),
            $annee,
            $this->sequences->suivant('matricule_eleve', null, $annee->libelle),
        );
    }

    public function numeroInscription(AnneeScolaire $annee, int $entiteId): string
    {
        return self::formater(
            (string) config('talensys.general.formats.numero_inscription'),
            $annee,
            $this->sequences->suivant('inscription', $entiteId, $annee->libelle),
        );
    }

    /** « {AA}-{NNNNN} », 2026-2027, 12 → « 26-00012 ». */
    public static function formater(string $format, AnneeScolaire $annee, int $numero): string
    {
        $rentree = substr($annee->libelle, 0, 4);

        $resultat = (string) preg_replace_callback('/\{(N+)\}/', fn (array $m) => str_pad((string) $numero, strlen($m[1]), '0', STR_PAD_LEFT), $format);

        return mb_substr(strtr($resultat, ['{AAAA}' => $rentree, '{AA}' => substr($rentree, 2)]), 0, 20);
    }
}
