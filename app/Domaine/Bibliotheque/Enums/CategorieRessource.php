<?php

namespace App\Domaine\Bibliotheque\Enums;

/** Catégories de la bibliothèque, numérique et papier (décisions du client du 06/12/2026 et, pour « Programme officiel », du 08/12/2026). */
enum CategorieRessource: string
{
    case ProgrammeOfficiel = 'programme_officiel';
    case Manuel = 'manuel';
    case Cours = 'cours';
    case SujetExamen = 'sujet_examen';
    case Exercices = 'exercices';
    case Lecture = 'lecture';
    case Documentaire = 'documentaire';
    case Autre = 'autre';

    public function libelle(): string
    {
        return match ($this) {
            self::ProgrammeOfficiel => 'Programme officiel',
            self::Manuel => 'Manuel scolaire',
            self::Cours => 'Cours et fiches',
            self::SujetExamen => 'Sujet d’examen (BEPC, BAC)',
            self::Exercices => 'Exercices et corrigés',
            self::Lecture => 'Roman et lecture',
            self::Documentaire => 'Documentaire',
            self::Autre => 'Autre',
        };
    }
}
