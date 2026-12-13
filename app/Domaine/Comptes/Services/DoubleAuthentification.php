<?php

namespace App\Domaine\Comptes\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\Parametres;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use LogicException;

final class DoubleAuthentification
{
    public const CLE_SESSION = 'deux_facteurs_verifie_pour';

    public function __construct(
        private readonly CodeTemporel $codes,
        private readonly Parametres $parametres,
    ) {}

    /** @return list<string> */
    public function rolesObligatoires(): array
    {
        $roles = $this->parametres->valeur('securite.deux_facteurs.roles_obligatoires');
        $rolesConnus = array_keys(app(RolesEtPermissions::class)->tous());

        if (! is_array($roles) || array_diff($roles, $rolesConnus) !== []) {
            throw new LogicException('La liste des rôles imposant la double authentification est invalide.');
        }

        return array_values(array_unique($roles));
    }

    public function estObligatoire(User $utilisateur): bool
    {
        $roles = $utilisateur->attributions()->flatMap(fn (array $attribution) => $attribution)->all();

        return array_intersect($roles, $this->rolesObligatoires()) !== [];
    }

    public function estActive(User $utilisateur): bool
    {
        if (! array_key_exists('deux_facteurs_active_le', $utilisateur->getAttributes())) {
            $utilisateur->refresh();
        }

        return $utilisateur->deux_facteurs_active_le !== null && $utilisateur->deux_facteurs_secret !== null;
    }

    public function doitPasserParUneEtape(User $utilisateur): bool
    {
        return $this->estActive($utilisateur) || $this->estObligatoire($utilisateur);
    }

    public function secretEnCours(User $utilisateur): ?string
    {
        return $this->estActive($utilisateur) ? null : $utilisateur->deux_facteurs_secret;
    }

    public function commencer(User $utilisateur): string
    {
        if ($this->estActive($utilisateur)) {
            throw new RegleMetierException('La double authentification est déjà activée sur ce compte.');
        }

        $secret = $utilisateur->deux_facteurs_secret ?: $this->codes->nouveauSecret();
        $utilisateur->forceFill(['deux_facteurs_secret' => $secret, 'deux_facteurs_codes' => null])->save();

        return $secret;
    }

    /** @return list<string> Codes de secours à montrer une seule fois à l'utilisateur. */
    public function activer(User $utilisateur, string $code): array
    {
        $active = $this->estActive($utilisateur);
        $secret = $utilisateur->deux_facteurs_secret;
        if (! $secret || $active || ! $this->premiereUtilisation($utilisateur, $this->codes->pas($secret, $code))) {
            throw new RegleMetierException('Le code est invalide ou expiré. Saisissez le code actuel de votre application, puis réessayez.');
        }

        $codesSecours = [];
        $hachages = [];
        for ($i = 0; $i < 10; $i++) {
            $codeSecours = strtoupper(bin2hex(random_bytes(5)));
            $codesSecours[] = $codeSecours;
            $hachages[] = Hash::make($codeSecours);
        }

        $utilisateur->forceFill([
            'deux_facteurs_codes' => $hachages,
            'deux_facteurs_active_le' => now(),
        ])->save();

        return $codesSecours;
    }

    public function verifierEtConsommer(User $utilisateur, string $code): bool
    {
        if (! $this->estActive($utilisateur)) {
            return false;
        }
        $pas = $this->codes->pas((string) $utilisateur->deux_facteurs_secret, $code);
        if ($pas !== null) {
            return $this->premiereUtilisation($utilisateur, $pas);
        }

        $code = strtoupper(trim($code));
        $codes = $utilisateur->deux_facteurs_codes ?? [];
        foreach ($codes as $index => $hachage) {
            if (Hash::check($code, $hachage)) {
                unset($codes[$index]);
                $utilisateur->forceFill(['deux_facteurs_codes' => array_values($codes)])->save();

                return true;
            }
        }

        return false;
    }

    /**
     * Audit de sécurité S-04 : un code temporel ne sert qu'une fois (un code vu par-dessus l'épaule ou
     * intercepté ne rouvre pas une session). La marque dure le temps où le code reste valable.
     */
    private function premiereUtilisation(User $utilisateur, ?int $pas): bool
    {
        return $pas !== null && Cache::add('deux-facteurs-utilise:'.$utilisateur->id.':'.$pas, true, now()->addMinutes(3));
    }

    public function desactiver(User $utilisateur, string $code): void
    {
        if ($this->estObligatoire($utilisateur)) {
            throw new RegleMetierException('La double authentification est obligatoire pour un de vos rôles. Demandez à l’administrateur de modifier la politique des rôles.');
        }
        if (! $this->verifierEtConsommer($utilisateur, $code)) {
            throw new RegleMetierException('Code invalide. Saisissez un code actuel ou un code de secours pour désactiver la protection.');
        }

        $utilisateur->forceFill([
            'deux_facteurs_secret' => null,
            'deux_facteurs_codes' => null,
            'deux_facteurs_active_le' => null,
        ])->save();
    }

    /** @param list<string> $roles */
    public function definirRolesObligatoires(array $roles): void
    {
        $rolesConnus = array_keys(app(RolesEtPermissions::class)->tous());
        if (array_diff($roles, $rolesConnus) !== []) {
            throw new RegleMetierException('La sélection contient un rôle inconnu. Actualisez la page et réessayez.');
        }

        $this->parametres->definir('securite.deux_facteurs.roles_obligatoires', array_values(array_unique($roles)));
    }
}
