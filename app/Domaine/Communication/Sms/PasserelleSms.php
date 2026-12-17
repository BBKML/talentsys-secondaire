<?php

namespace App\Domaine\Communication\Sms;

/** Une seule interface pour tous les fournisseurs de SMS (POR-05). */
interface PasserelleSms
{
    /**
     * Remet un SMS au fournisseur. Lève une exception si le fournisseur le
     * refuse ou ne répond pas : l'envoi automatique fera une nouvelle tentative.
     *
     * @return string|null référence du fournisseur, si elle est connue
     */
    public function envoyer(string $numero, string $texte): ?string;

    /** Description lisible pour l'écran Communication. */
    public function description(): string;
}
