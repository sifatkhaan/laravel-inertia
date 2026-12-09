<?php

namespace App\Http\Controllers;

use App\Services\Catalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Suggestions for the search box while someone types. Public data only; the same answer is cached for 30
 * seconds per language and text, so fast typing (and many visitors) cost little.
 */
class SearchController extends Controller
{
    public const MIN_LENGTH = 2;

    public function suggest(Request $request, Catalog $catalog)
    {
        $text = $catalog->searchText($request->query('q'));
        $empty = ['artworks' => [], 'artists' => [], 'categories' => []];
        if ($text === null || mb_strlen($text) < self::MIN_LENGTH) {
            return response()->json($empty);
        }

        $key = 'search.suggest.' . app()->getLocale() . '.' . hash('sha256', mb_strtolower($text));
        $results = Cache::remember($key, now()->addSeconds(30), fn () => $catalog->suggest($text));

        return response()->json($results)->header('Cache-Control', 'private, max-age=30');
    }
}
