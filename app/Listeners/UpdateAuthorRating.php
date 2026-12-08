<?php

namespace App\Listeners;

use App\Events\ItemSold;
use App\Models\AuthorRating;
use Illuminate\Support\Facades\DB;

class UpdateAuthorRating
{
    public function handle(ItemSold $event)
    {
        $author = $event->item->item->author;
        if (!$author) {
            return;
        }

        $totalSales = DB::table('sales')
            ->join('items', 'sales.item_id', '=', 'items.id')
            ->where('items.author_id', $author->id)
            ->sum('sales.quantity');

        // Column is an integer, so store a whole-number rating between 1 and 5.
        $newRating = (int) min(5, max(1, round($totalSales / 10)));

        AuthorRating::updateOrCreate(
            ['author_id' => $author->id],
            ['rating' => $newRating]
        );
    }
}
