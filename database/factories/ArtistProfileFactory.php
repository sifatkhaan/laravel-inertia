<?php

namespace Database\Factories;

use App\Enums\ArtistStatus;
use App\Models\ArtistProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<ArtistProfile> */
class ArtistProfileFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->name();

        return [
            'user_id' => User::factory()->artist(),
            'slug' => Str::slug($name) . '-' . Str::lower(Str::random(4)),
            'display_name' => $name,
            'bio' => fake()->sentence(12),
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'status' => ArtistStatus::Draft,
        ];
    }

    public function approved(): static
    {
        return $this->state(['status' => ArtistStatus::Approved, 'reviewed_at' => now()]);
    }
}
