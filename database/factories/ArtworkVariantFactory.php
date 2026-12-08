<?php

namespace Database\Factories;

use App\Models\Artwork;
use App\Models\ArtworkVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ArtworkVariant> */
class ArtworkVariantFactory extends Factory
{
    public function definition(): array
    {
        return [
            'artwork_id' => Artwork::factory(),
            'type' => 'original',
            'label' => 'Original',
            'price' => fake()->numberBetween(20, 300) * 100,
            'stock' => 1,
        ];
    }
}
