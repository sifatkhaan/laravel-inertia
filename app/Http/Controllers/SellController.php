<?php

namespace App\Http\Controllers;

use App\Events\ItemSold;
use App\Models\Item;
use App\Models\ItemStock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SellController extends Controller
{
    public function sellItem(Request $request)
    {
        $validated = $request->validate([
            'item_id' => 'required|exists:items,id',
            'quantity' => 'required|integer|min:1',
        ]);

        $sold = DB::transaction(function () use ($validated) {
            // Lock the stock row so two buyers can't oversell the same item.
            $itemStock = ItemStock::where('item_id', $validated['item_id'])->lockForUpdate()->first();

            if (!$itemStock || $itemStock->quantity < $validated['quantity']) {
                return false;
            }

            event(new ItemSold($itemStock, (int) $validated['quantity']));
            return true;
        });

        if (!$sold) {
            return response()->json(['error' => 'Not enough stock!'], 400);
        }

        return response()->json(['message' => 'Item sold successfully!'], 200);
    }

    public function show(Item $item)
    {
        $item->load(['category', 'material', 'media', 'stock']);
        return inertia('SellItem', ['item' => $item]);
    }
}
