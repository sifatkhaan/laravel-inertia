<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ArtworkQuestion;
use App\Models\Review;
use App\Services\FeedbackDesk;
use Illuminate\Http\Request;

/**
 * Checking reviews before they show, and hiding reviews or questions that break the rules (step 5.1).
 * Needs `moderate reviews`. Nobody checks a review of their own work or their own review.
 */
class FeedbackController extends Controller
{
    public const TABS = ['pending', 'approved', 'hidden', 'questions'];

    public function __construct(private FeedbackDesk $desk) {}

    public function index(Request $request)
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'pending';
        $rows = $tab === 'questions'
            ? ArtworkQuestion::with(['artwork.artist:id,display_name', 'user:id,name'])->latest('id')->paginate(30)->withQueryString()
                ->through(fn (ArtworkQuestion $q) => [
                    'id' => $q->id, 'status' => $q->status, 'question' => $q->question, 'answer' => $q->answer,
                    'name' => $q->user?->name, 'hidden_reason' => $q->hidden_reason, 'at' => $q->created_at->toIso8601String(),
                    'artwork' => $q->artwork ? ['title' => $q->artwork->translated('title'), 'url' => $q->artwork->trashed() ? null : $q->artwork->publicUrl(false), 'artist' => $q->artwork->artist?->display_name] : null,
                ])
            : Review::where('status', $tab)->with(['artwork.artist:id,display_name', 'user:id,name', 'media', 'moderator:id,name'])
                ->orderBy('id', $tab === 'pending' ? 'asc' : 'desc')->paginate(30)->withQueryString()
                ->through(fn (Review $r) => [
                    'id' => $r->id, 'status' => $r->status, 'rating' => $r->rating, 'title' => $r->title, 'body' => $r->body,
                    'name' => $r->user?->name, 'verified' => $r->isVerifiedPurchase(), 'photos' => $r->photoUrls(),
                    'reply' => $r->artist_reply, 'hidden_reason' => $r->hidden_reason, 'by' => $r->moderator?->name,
                    'at' => $r->created_at->toIso8601String(),
                    'artwork' => $r->artwork ? ['title' => $r->artwork->translated('title'), 'url' => $r->artwork->trashed() ? null : $r->artwork->publicUrl(false), 'artist' => $r->artwork->artist?->display_name] : null,
                ]);

        return inertia('Admin/Feedback/Index', [
            'tab' => $tab,
            'rows' => $rows,
            'pending' => Review::where('status', Review::PENDING)->count(),
        ]);
    }

    public function approve(Request $request, Review $review)
    {
        $this->desk->approve($review, $request->user());

        return back()->with('success', __('Review shown.'));
    }

    public function hide(Request $request, Review $review)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']]);
        $this->desk->hide($review, $request->user(), strip_tags($data['reason']));

        return back()->with('success', __('Review hidden. The buyer was told why.'));
    }

    public function hideQuestion(Request $request, ArtworkQuestion $question)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']]);
        $this->desk->hideQuestion($question, $request->user(), strip_tags($data['reason']), false);

        return back()->with('success', __('Question hidden.'));
    }
}
