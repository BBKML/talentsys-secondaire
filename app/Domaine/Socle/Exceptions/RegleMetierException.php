<?php

namespace App\Domaine\Socle\Exceptions;

use RuntimeException;

/**
 * Refus d'une règle de gestion. Le message est destiné à l'utilisateur :
 * en français courant, il dit ce qui bloque et comment corriger (UX-10).
 */
class RegleMetierException extends RuntimeException {}
