<?php

namespace App\Domaine\Communication\Services;

use App\Domaine\Communication\Notifications\AlerteAdministration;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Modeles\Sauvegarde;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** Alertes adressées aux administrateurs : cloche de l'application, et e-mail s'ils en ont un. */
final class Alertes
{
    public function __construct(
        private readonly Messagerie $messagerie,
        private readonly ModelesMessages $modeles,
    ) {}

    public function sauvegardeEchouee(Sauvegarde $sauvegarde): void
    {
        $date = $sauvegarde->demarree_le->translatedFormat('j F Y à H:i');
        $erreur = (string) $sauvegarde->erreur;

        foreach ($this->administrateurs() as $administrateur) {
            $administrateur->notify(new AlerteAdministration('Sauvegarde échouée', "La sauvegarde du $date a échoué.", 'sauvegardes'));

            if ($administrateur->email) {
                $this->messagerie->email(
                    $administrateur->email,
                    'TalentSys : la sauvegarde a échoué',
                    $this->modeles->rendre('sauvegarde_echouee', ['date' => $date, 'erreur' => $erreur]),
                    $sauvegarde,
                );
            }
        }
    }

    /** @return Collection<int, User> */
    private function administrateurs(): Collection
    {
        $ids = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', 'administrateur')
            ->where('model_has_roles.model_type', (new User)->getMorphClass())
            ->distinct()
            ->pluck('model_id');

        return User::query()->whereIn('id', $ids)->where('actif', true)->get();
    }
}
