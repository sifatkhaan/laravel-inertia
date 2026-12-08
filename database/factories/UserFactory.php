<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => 'password',
            'phone' => fake()->unique()->numerify('017########'),
            'remember_token' => Str::random(10),
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn () => ['email_verified_at' => null]);
    }

    public function role(Role $role): static
    {
        return $this->afterCreating(fn (User $user) => $user->assignRole($role->value));
    }

    public function customer(): static
    {
        return $this->role(Role::Customer);
    }

    public function artist(): static
    {
        return $this->role(Role::Artist);
    }

    public function moderator(): static
    {
        return $this->role(Role::Moderator);
    }

    public function admin(): static
    {
        return $this->role(Role::Admin);
    }
}
