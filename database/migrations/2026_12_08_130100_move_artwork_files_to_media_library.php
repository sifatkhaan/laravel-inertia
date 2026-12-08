<?php

use App\Models\Artwork;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Copies each artwork's image_path / video_path file into the media library
 * (original kept private, resized WebP copies made by the queue), then drops
 * the two path columns. Source files are left where they were.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('artworks', 'image_path')) {
            return;
        }

        $rows = DB::table('artworks')
            ->where(fn ($q) => $q->whereNotNull('image_path')->orWhereNotNull('video_path'))
            ->get(['id', 'image_path', 'video_path']);

        foreach ($rows as $row) {
            $artwork = Artwork::withTrashed()->find($row->id);
            $this->import($artwork, $row->image_path, 'images');
            $this->import($artwork, $row->video_path, 'video');
        }

        Schema::table('artworks', function (Blueprint $table) {
            $table->dropColumn(['image_path', 'video_path']);
        });
    }

    public function down(): void
    {
        Schema::table('artworks', function (Blueprint $table) {
            $table->string('image_path')->nullable();
            $table->string('video_path')->nullable();
        });
    }

    private function import(Artwork $artwork, ?string $path, string $collection): void
    {
        if (!$path || preg_match('#^(https?:)?//#', $path)) {
            return;
        }

        // "/images/x.png" lives in public/, anything else on the public storage disk.
        $file = str_starts_with($path, '/') ? public_path(ltrim($path, '/')) : storage_path('app/public/' . $path);
        if (!is_file($file)) {
            Log::warning('Artwork file not found while moving to media library', ['artwork_id' => $artwork->id, 'path' => $path]);

            return;
        }

        $artwork->addMedia($file)->preservingOriginal()->toMediaCollection($collection);
    }
};
