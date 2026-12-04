<?php

namespace App\Domaine\VieEtablissement\Enums;

/** Types de réunion (ETB-02, référentiel §9). */
enum TypeReunion: string
{
    case Parents = 'parents';
    case ConseilEnseignement = 'conseil_enseignement';
    case Personnel = 'personnel';
    case AgCoges = 'ag_coges';
    case Autre = 'autre';

    public function libelle(): string
    {
        return match ($this) {
            self::Parents => 'Réunion de parents',
            self::ConseilEnseignement => 'Conseil d’enseignement',
            self::Personnel => 'Réunion du personnel',
            self::AgCoges => 'Assemblée générale du COGES',
            self::Autre => 'Autre réunion',
        };
    }

    /** Les parents des classes choisies sont convoqués. */
    public function convoqueParents(): bool
    {
        return in_array($this, [self::Parents, self::Autre], true);
    }

    /** Le personnel choisi (tout le personnel actif si aucun choix) est convoqué. */
    public function convoquePersonnel(): bool
    {
        return in_array($this, [self::ConseilEnseignement, self::Personnel, self::Autre], true);
    }
}
