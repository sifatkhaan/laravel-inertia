<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Models\Artwork;
use App\Models\Review;
use App\Services\FeedbackDesk;
use Illuminate\Http\Request;

/** A buyer reviews what they received; anyone logged in asks about an artwork; review photos (step 5.1). */
class FeedbackController extends Controller
{
    public function __construct(private FeedbackDesk $desk) {}

    public function review(Request $request, string $number, int $item)
    {
        $order = $request->user()->orders()->where('number', $number)->firstOrFail();
        $line = $order->items()->findOrFail($item);
        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'title' => ['nullable', 'string', 'max:120'],
            'body' => ['required', 'string', 'min:10', 'max:2000'],
            'photos' => ['nullable', 'array', 'max:' . FeedbackDesk::MAX_PHOTOS],
            'photos.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ], ['body.min' => __('Write a little more (at least 10 letters).')]);
        $this->desk->write($line, $request->user(), (int) $data['rating'], $data['title'] ?? null, $data['body'], $data['photos'] ?? []);

        return back()->with('success', __('Thank you! Your review will show once our team has checked it.'));
    }

    public function ask(Request $request, int $artwork)
    {
        $data = $request->validate(['question' => ['required', 'string', 'min:10', 'max:500']],
            ['question.min' => __('Write a little more (at least 10 letters).')]);
        $this->desk->ask(Artwork::published()->findOrFail($artwork), $request->user(), $data['question']);

        return back()->with('success', __('Question sent. We will email you when the artist answers.'));
    }

    /**
     * A review photo: for everyone once the review is shown; before that only for its writer and the team.
     * Nothing else of the review (or who wrote it) can be reached from here.
     */
    public function photo(Request $request, int $review, int $media)
    {
        $r = Review::findOrFail($review);
        $user = $request->user();
        $public = $r->status === Review::APPROVED;
        abort_unless($public || ($user && ((int) $r->user_id === (int) $user->id || ($user->can(Permission::ModerateReviews->value) && app(\App\Services\StaffTwoStep::class)->passed(request(), $user)))), 404);
        $file = $r->getMedia('photos')->firstWhere('id', $media);
        abort_unless($file, 404);

        return response()->file($file->getPath(), [
            'Cache-Control' => $public ? 'public, max-age=86400' : 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
