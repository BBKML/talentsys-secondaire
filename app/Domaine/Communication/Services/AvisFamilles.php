<?php

namespace App\Domaine\Communication\Services;

use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Socle\Modeles\Entite;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Avis à la famille d'une décision qui la concerne (pièce ou justification refusée, demande de
 * club refusée, reçu annulé), sur le canal de l'établissement. Il part une fois la décision
 * enregistrée ; une famille sans adresse ne reçoit rien (la réponse reste lisible sur le portail),
 * et un envoi impossible ne remet jamais la décision en cause.
 */
final class AvisFamilles
{
    public function __construct(private readonly MessagesFamilles $familles) {}

    /**
     * @param  array<string, string|int|null>|Closure(): array<string, string|int|null>  $variables  {nom} et {etablissement} sont ajoutés
     */
    public function prevenir(Inscription $inscription, string $cle, array|Closure $variables, Model $origine, bool $financierSeulement = false): void
    {
        DB::afterCommit(function () use ($inscription, $cle, $variables, $origine, $financierSeulement) {
            try {
                $inscription->loadMissing('eleve');
                $destinataire = $this->familles->destinataire(
                    $inscription->eleve->responsabilites()->with('tuteur')->get(), $inscription->entite_id, $financierSeulement,
                );
                if ($destinataire === null) {
                    return;
                }
                $variables = $variables instanceof Closure ? $variables() : $variables;
                $this->familles->envoyer($destinataire, $cle, $variables + [
                    'nom' => $inscription->eleve->nomComplet(),
                    'etablissement' => (string) Entite::query()->whereKey($inscription->entite_id)->value('nom'),
                ], $origine, $inscription->entite_id);
            } catch (Throwable $erreur) {
                report($erreur);
            }
        });
    }
}
