<?php

namespace App\Http\Controllers;

use App\Http\Resources\ArtworkResource;
use App\Models\Artwork;
use App\Services\QuickSaleService;
use Illuminate\Http\Request;

class SellController extends Controller
{
    public function show(int $artwork)
    {
        $artwork = Artwork::published()->with(['mainVariant', 'media'])->findOrFail($artwork);

        return inertia('SellItem', ['item' => ArtworkResource::make($artwork)->resolve()]);
    }

    public function sellItem(Request $request, QuickSaleService $sales)
    {
        $validated = $request->validate([
            'artwork_id' => 'required|integer',
            'quantity' => 'required|integer|min:1|max:100',
        ]);

        $artwork = Artwork::published()->with('mainVariant', 'artist.user')->findOrFail($validated['artwork_id']);

        if (!$sales->sell($artwork, (int) $validated['quantity'])) {
            return response()->json(['error' => 'Not enough stock!'], 400);
        }

        return response()->json(['message' => 'Item sold successfully!']);
    }
}
