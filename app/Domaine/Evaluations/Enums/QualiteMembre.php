<?php

namespace App\Domaine\Evaluations\Enums;

/**
 * Qualité d'un membre du conseil de classe, selon la pratique des collèges et lycées ivoiriens :
 * présidé par le chef d'établissement (ou le censeur par délégation), il réunit le professeur
 * principal, les professeurs de la classe, l'éducateur de niveau, les délégués de la classe et un
 * représentant des parents ; l'inspecteur d'éducation, l'orientation et le service social
 * y siègent selon les besoins.
 */
enum QualiteMembre: string
{
    case President = 'president';
    case Adjoint = 'adjoint';
    case ProfesseurPrincipal = 'professeur_principal';
    case Enseignant = 'enseignant';
    case Educateur = 'educateur';
    case InspecteurEducation = 'inspecteur_education';
    case Orientation = 'orientation';
    case AssistantSocial = 'assistant_social';
    case Secretaire = 'secretaire';
    case DelegueEleve = 'delegue_eleve';
    case RepresentantParents = 'representant_parents';

    public function libelle(): string
    {
        return match ($this) {
            self::President => 'Président (chef d’établissement)',
            self::Adjoint => 'Adjoint au chef d’établissement',
            self::ProfesseurPrincipal => 'Professeur principal',
            self::Enseignant => 'Professeur',
            self::Educateur => 'Éducateur de niveau',
            self::InspecteurEducation => 'Inspecteur d’éducation',
            self::Orientation => 'Inspecteur ou conseiller d’orientation',
            self::AssistantSocial => 'Assistant social ou personnel spécialisé',
            self::Secretaire => 'Secrétaire de séance',
            self::DelegueEleve => 'Délégué de la classe',
            self::RepresentantParents => 'Représentant des parents d’élèves',
        };
    }

    /** Qui la remplit : une fiche du personnel, un élève de la classe ou un responsable d'élève. */
    public function source(): string
    {
        return match ($this) {
            self::DelegueEleve => 'eleve',
            self::RepresentantParents => 'tuteur',
            default => 'personnel',
        };
    }

    /** Une seule personne pour ces qualités. */
    public function estUnique(): bool
    {
        return in_array($this, [self::President, self::ProfesseurPrincipal, self::Secretaire], true);
    }

    /** Ordre d'affichage (liste de présence, procès-verbal). */
    public function rang(): int
    {
        return array_search($this, self::cases(), true);
    }
}
