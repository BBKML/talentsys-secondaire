<?php

namespace App\Domaine\Eleves\Enums;

/** Documents délivrés aux élèves (ELV-10). */
enum TypeDocument: string
{
    case CertificatScolarite = 'certificat_scolarite';
    case AttestationFrequentation = 'attestation_frequentation';
    case CertificatSortie = 'certificat_sortie';
    case CarteScolaire = 'carte_scolaire';
    case FicheInscription = 'fiche_inscription';
    case CarnetCorrespondance = 'carnet_correspondance';
    case ParcoursScolaire = 'parcours_scolaire';

    public function libelle(): string
    {
        return match ($this) {
            self::CertificatScolarite => 'Certificat de scolarité',
            self::AttestationFrequentation => 'Attestation de fréquentation',
            self::CertificatSortie => 'Certificat de sortie (exeat)',
            self::CarteScolaire => 'Carte scolaire',
            self::FicheInscription => "Fiche d'inscription",
            self::CarnetCorrespondance => 'Carnet de correspondance',
            self::ParcoursScolaire => 'Parcours scolaire',
        };
    }

    /** Préfixe du numéro d'ordre : « CS-2026-00012 ». */
    public function prefixe(): string
    {
        return match ($this) {
            self::CertificatScolarite => 'CS',
            self::AttestationFrequentation => 'AF',
            self::CertificatSortie => 'CE',
            self::CarteScolaire => 'CA',
            self::FicheInscription => 'FI',
            self::CarnetCorrespondance => 'CC',
            self::ParcoursScolaire => 'PS',
        };
    }
}
