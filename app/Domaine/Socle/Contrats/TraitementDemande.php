<?php

namespace App\Domaine\Socle\Contrats;

use App\Domaine\Socle\Modeles\DemandeValidation;

/** Service qui applique la décision prise sur une demande de validation. */
interface TraitementDemande
{
    public function appliquerDecision(DemandeValidation $demande, bool $validee): void;
}
