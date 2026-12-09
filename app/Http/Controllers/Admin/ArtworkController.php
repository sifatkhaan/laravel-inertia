<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ArtistStatus;
use App\Enums\ArtworkStatus;
use App\Http\Controllers\Controller;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\Category;
use App\Models\Material;
use App\Jobs\ProcessArtworkVideo;
use App\Services\ArtworkImages;
use App\Services\ArtworkVideos;
use App\Services\InvalidVideo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ArtworkController extends Controller
{
    /** Sortable columns: request key => SQL column. */
    private const SORTABLE = [
        'id' => 'artworks.id',
        'title' => 'artworks.title',
        'price' => 'artwork_variants.price',
        'created_at' => 'artworks.created_at',
    ];

    public function index(Request $request)
    {
        $query = Artwork::query()
            ->select('artworks.id', 'artworks.title', 'artworks.status', 'artworks.orientation',
                'artworks.width', 'artworks.height', 'artworks.unit',
                'categories.name as category_name', 'artist_profiles.display_name as artist_name',
                'artwork_variants.price', 'artwork_variants.stock')
            ->leftJoin('categories', 'categories.id', '=', 'artworks.category_id')
            ->leftJoin('artist_profiles', 'artist_profiles.id', '=', 'artworks.artist_profile_id')
            ->leftJoin('artwork_variants', function ($join) {
                $join->on('artwork_variants.artwork_id', '=', 'artworks.id')
                    ->where('artwork_variants.type', 'original');
            });

        if ($request->filled('search')) {
            $search = '%' . $request->search . '%';
            $query->where(fn ($q) => $q->where('artworks.title', 'like', $search)
                ->orWhere('artist_profiles.display_name', 'like', $search));
        }

        $sortBy = array_key_exists($request->input('sortBy'), self::SORTABLE) ? $request->input('sortBy') : 'id';
        $sortOrder = strtolower((string) $request->input('sortOrder', 'desc')) === 'asc' ? 'asc' : 'desc';

        return inertia('Admin/item-details/ItemList', [
            'adminItems' => $query->orderBy(self::SORTABLE[$sortBy], $sortOrder)->paginate(10)->withQueryString(),
            'search' => $request->search,
            'sortBy' => $sortBy,
            'sortOrder' => $sortOrder,
        ]);
    }

    public function create()
    {
        return inertia('Admin/item-details/AddItem', [
            'categories' => Category::topLevel()->with('children:id,name,parent_id')->get(['id', 'name']),
            'artists' => ArtistProfile::where('status', ArtistStatus::Approved)->orderBy('display_name')->get(['id', 'display_name']),
            'materials' => Material::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'title_bn' => 'nullable|string|max:255',
            'artist_profile_id' => ['required', Rule::exists('artist_profiles', 'id')->where('status', ArtistStatus::Approved->value)],
            'category_id' => 'required|exists:categories,id',
            'price' => 'required|numeric|min:0|max:99999999',
            'stock' => 'required|integer|min:0|max:1000',
            'description' => 'required|string',
            'description_bn' => 'nullable|string',
            'surface' => 'nullable|in:paper,canvas,board,wood,metal,other',
            'orientation' => 'required|in:portrait,landscape,square',
            'width' => 'nullable|numeric|min:0|max:100000',
            'height' => 'nullable|numeric|min:0|max:100000',
            'depth' => 'nullable|numeric|min:0|max:100000',
            'unit' => 'required|in:cm,inch',
            'is_fragile' => 'boolean',
            'material_ids' => 'array',
            'material_ids.*' => 'exists:materials,id',
            'image' => 'required|image|mimes:jpeg,png,jpg,webp|max:20480', // 20 MB original
            // Path returned by uploadVideo() (the video is uploaded separately first).
            'video' => ['nullable', 'string', 'max:255', 'regex:/^incoming\/[A-Za-z0-9]{40}\.(mp4|mov)$/'],
        ]);

        DB::transaction(function () use ($request, $validated) {
            $artwork = new Artwork(collect($validated)->only([
                'title', 'title_bn', 'artist_profile_id', 'category_id', 'description', 'description_bn', 'surface', 'orientation',
                'width', 'height', 'depth', 'unit', 'is_fragile',
            ])->all());
            $artwork->slug = $this->uniqueSlug($validated['title']);
            // Set once the shop copy of the video is ready (App\Services\ArtworkVideos).
            $artwork->has_video = false;
            // Created by staff, so it goes live directly; artist uploads get a review queue in Phase 2.
            $artwork->forceFill([
                'status' => ArtworkStatus::Approved,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'published_at' => now(),
            ])->save();

            $artwork->variants()->create([
                'type' => 'original', 'label' => 'Original',
                'price' => $validated['price'], 'stock' => $validated['stock'],
            ]);
            $artwork->materials()->sync($validated['material_ids'] ?? []);

            // Same cleaning as artist uploads (upright, no metadata, fingerprint, colour); the original goes to
            // the private disk and the resized WebP copies are made by the queue.
            $images = app(ArtworkImages::class);
            $photo = $images->prepare($request->file('image'));
            try {
                $media = $artwork->addMedia($photo['path'])->usingFileName(ArtworkImages::randomName($photo['extension']))
                    ->usingName('photo')->toMediaCollection('images');
            } finally {
                @unlink($photo['path']);
            }
            $images->remember($media, $artwork, $photo['hash'], $photo['color'], $photo['family']);
            $images->refreshArtwork($artwork);
            if (!empty($validated['video']) && Storage::disk('originals')->exists($validated['video'])) {
                // Moves the file checked earlier by uploadVideo() into the library; the queue makes the shop copy.
                $media = $artwork->addMediaFromDisk($validated['video'], 'originals')
                    ->usingFileName(ArtworkImages::randomName(pathinfo($validated['video'], PATHINFO_EXTENSION)))
                    ->usingName('video')->withCustomProperties(['kind' => 'artwork'])->toMediaCollection('video');
                app(ArtworkVideos::class)->markProcessing($media);
                ProcessArtworkVideo::dispatch($media)->afterCommit();
            }
        });

        return redirect()->route('admin.item.index')->with('success', __('Artwork saved.'));
    }

    /** The video goes up first; it is checked and kept private until the artwork is saved. */
    public function uploadVideo(Request $request, ArtworkVideos $videos)
    {
        $request->validate(['video' => 'required|file|mimes:mp4,mov|max:' . ArtworkVideos::MAX_MB * 1024]);

        try {
            $videos->probe($request->file('video')->getRealPath());
        } catch (InvalidVideo $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $extension = strtolower($request->file('video')->getClientOriginalExtension()) === 'mov' ? 'mov' : 'mp4';
        $path = $request->file('video')->storeAs('incoming', Str::random(40) . '.' . $extension, 'originals');

        return response()->json(['path' => $path]);
    }

    private function uniqueSlug(string $title): string
    {
        $base = Str::slug($title) ?: Str::lower(Str::random(6));
        $slug = $base;
        for ($i = 2; Artwork::withTrashed()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
