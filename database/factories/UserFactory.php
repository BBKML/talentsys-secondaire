<?php

namespace Database\Factories;

use App\Domaine\Comptes\Modeles\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        return [
            'nom' => mb_strtoupper(fake()->lastName()),
            'prenoms' => fake()->firstName(),
            'telephone' => '+22507'.fake()->unique()->numerify('########'),
            'email' => null,
            'password' => 'MotDePasse-Test-1',
            'actif' => true,
            'doit_changer_mdp' => false,
            // Comme un compte lu en base : la colonne existe, vide pour un compte sans fiche du personnel.
            'personnel_id' => null,
        ];
    }

    public function doitChangerMotDePasse(): static
    {
        return $this->state(fn () => ['doit_changer_mdp' => true]);
    }

    public function inactif(): static
    {
        return $this->state(fn () => ['actif' => false]);
    }
}
