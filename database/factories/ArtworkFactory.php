<?php

namespace Database\Factories;

use App\Enums\ArtworkStatus;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Artwork> */
class ArtworkFactory extends Factory
{
    public function definition(): array
    {
        $title = Str::title(fake()->words(3, true));

        return [
            'artist_profile_id' => ArtistProfile::factory()->approved(),
            'title' => $title,
            'slug' => Str::slug($title) . '-' . Str::lower(Str::random(5)),
            'description' => fake()->paragraph(),
            'kind' => 'painting',
            'surface' => 'paper',
            'width' => 30,
            'height' => 40,
            'orientation' => 'portrait',
            'status' => ArtworkStatus::Draft,
        ];
    }

    public function published(): static
    {
        return $this->state(['status' => ArtworkStatus::Approved, 'published_at' => now()]);
    }
}
