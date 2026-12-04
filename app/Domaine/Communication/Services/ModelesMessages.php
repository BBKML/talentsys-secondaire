<?php

namespace App\Domaine\Communication\Services;

use App\Domaine\Communication\Modeles\ModeleMessage;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\EntiteCourante;

/**
 * Texte des modèles : version de l'entité, sinon version du groupe, sinon texte
 * livré (config/talensys/messages.php).
 */
final class ModelesMessages
{
    public function __construct(private readonly EntiteCourante $entiteCourante) {}

    public function texte(string $cle, ?int $entiteId = null): string
    {
        $definition = config("talensys.messages.$cle") ?? throw new RegleMetierException("Modèle de message inconnu : $cle.");

        $personnalise = $this->entiteCourante->sansCloisonnement(fn () => ModeleMessage::query()
            ->where('cle', $cle)
            ->where('canal', $definition['canal'])
            ->where('actif', true)
            ->where(fn ($q) => $q->whereNull('entite_id')->when($entiteId, fn ($q2) => $q2->orWhere('entite_id', $entiteId)))
            ->orderByRaw('entite_id IS NULL')
            ->value('contenu'));

        return $personnalise ?? $definition['contenu'];
    }

    /** @param  array<string, string|int|null>  $variables */
    public function rendre(string $cle, array $variables, ?int $entiteId = null): string
    {
        $remplacements = [];
        foreach ($variables as $nom => $valeur) {
            $remplacements['{'.$nom.'}'] = (string) $valeur;
        }

        return strtr($this->texte($cle, $entiteId), $remplacements);
    }

    /** Personnalise le texte d'un modèle pour l'entité active (ou le groupe). */
    public function personnaliser(string $cle, string $contenu, ?int $entiteId): ModeleMessage
    {
        $definition = config("talensys.messages.$cle") ?? throw new RegleMetierException("Modèle de message inconnu : $cle.");
        $contenu = trim($contenu);

        if ($contenu === '') {
            throw new RegleMetierException('Le texte du message ne peut pas être vide.');
        }

        preg_match_all('/\{([a-z_]+)\}/', $contenu, $marqueurs);
        $inconnus = array_diff($marqueurs[1], $definition['variables']);
        if ($inconnus !== []) {
            throw new RegleMetierException('Marqueur inconnu : {'.implode('}, {', $inconnus).'}. Marqueurs possibles : {'.implode('}, {', $definition['variables']).'}.');
        }

        return ModeleMessage::query()->updateOrCreate(
            ['entite_id' => $entiteId, 'cle' => $cle, 'canal' => $definition['canal']],
            ['contenu' => $contenu, 'actif' => true],
        );
    }

    public function retablir(string $cle, ?int $entiteId): void
    {
        ModeleMessage::query()->where('cle', $cle)->where('entite_id', $entiteId)->get()->each->delete();
    }
}
