<?php

namespace App\Domaine\Socle\Enums;

/**
 * Documents que l'établissement signe et dont la signature peut s'imprimer (Paramètres ›
 * Signatures, demande du 17/12/2026). Les documents que signe une autre personne (parent,
 * salarié, membres d'un conseil, enseignant) n'y sont pas : ils se signent toujours à la main.
 */
enum DocumentSigne: string
{
    case CertificatScolarite = 'certificat_scolarite';
    case CertificatSortie = 'certificat_sortie';
    case AttestationFrequentation = 'attestation_frequentation';
    case ParcoursScolaire = 'parcours_scolaire';
    case CarnetCorrespondance = 'carnet_correspondance';
    case FicheInscription = 'fiche_inscription';
    case Bulletin = 'bulletin';
    case EmploiDuTemps = 'emploi_du_temps';
    case ListeCandidats = 'liste_candidats';
    case ConvocationDiscipline = 'convocation_discipline';
    case LettreSanction = 'lettre_sanction';
    case BilletEntree = 'billet_entree';
    case Contrat = 'contrat';
    case BulletinPaie = 'bulletin_paie';
    case FicheVacation = 'fiche_vacation';
    case DeclarationCnps = 'declaration_cnps';

    public function libelle(): string
    {
        return match ($this) {
            self::CertificatScolarite => 'Certificat de scolarité',
            self::CertificatSortie => 'Certificat de sortie (exeat)',
            self::AttestationFrequentation => 'Attestation de fréquentation',
            self::ParcoursScolaire => 'Parcours scolaire',
            self::CarnetCorrespondance => 'Carnet de correspondance',
            self::FicheInscription => 'Fiche d’inscription (côté secrétariat)',
            self::Bulletin => 'Bulletin de notes (chef d’établissement)',
            self::EmploiDuTemps => 'Emploi du temps publié (le censeur)',
            self::ListeCandidats => 'Liste des candidats aux examens',
            self::ConvocationDiscipline => 'Convocation au conseil de discipline',
            self::LettreSanction => 'Lettre de sanction aux parents',
            self::BilletEntree => 'Billet d’entrée après un retard',
            self::Contrat => 'Contrat de travail (pour l’établissement)',
            self::BulletinPaie => 'Bulletin de paie',
            self::FicheVacation => 'Fiche de vacation',
            self::DeclarationCnps => 'Déclaration des salariés à la CNPS',
        };
    }

    public function groupe(): string
    {
        return match ($this) {
            self::ConvocationDiscipline, self::LettreSanction, self::BilletEntree => 'Vie scolaire',
            self::Contrat, self::BulletinPaie, self::FicheVacation, self::DeclarationCnps => 'Personnel',
            default => 'Élèves',
        };
    }

    /** @return array<string, list<self>> groupe => documents, dans l'ordre d'affichage */
    public static function parGroupe(): array
    {
        $groupes = [];
        foreach (self::cases() as $document) {
            $groupes[$document->groupe()][] = $document;
        }

        return $groupes;
    }
}
