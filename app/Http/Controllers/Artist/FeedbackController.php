<?php

namespace App\Http\Controllers\Artist;

use App\Http\Controllers\ArtworkController;
use App\Http\Controllers\Controller;
use App\Models\ArtworkQuestion;
use App\Models\Review;
use App\Services\FeedbackDesk;
use Illuminate\Http\Request;

/**
 * The artist's reviews and questions (step 5.1). Every query starts from this artist's artworks. Reviews show
 * here once the team has shown them; the buyer's name is shortened.
 */
class FeedbackController extends Controller
{
    public const TABS = ['reviews', 'questions'];

    public function __construct(private FeedbackDesk $desk) {}

    public function index(Request $request)
    {
        $artistId = $request->attributes->get('artistProfile')->id;
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'reviews';
        $own = fn ($q) => $q->withTrashed()->where('artist_profile_id', $artistId);

        $rows = $tab === 'reviews'
            ? Review::whereHas('artwork', $own)->where('status', Review::APPROVED)->with(['artwork.media', 'user:id,name', 'media'])
                ->orderByRaw('replied_at IS NULL DESC')->latest('id')->paginate(20)->withQueryString()
                ->through(fn (Review $r) => $this->review($r))
            : ArtworkQuestion::whereHas('artwork', $own)->whereIn('status', [ArtworkQuestion::PENDING, ArtworkQuestion::PUBLISHED])
                ->with(['artwork.media', 'user:id,name'])->orderByRaw("status = 'pending' DESC")->latest('id')->paginate(20)->withQueryString()
                ->through(fn (ArtworkQuestion $q) => $this->question($q));

        return inertia('ArtistPanel/Feedback', [
            'tab' => $tab,
            'rows' => $rows,
            'waiting' => ArtworkQuestion::whereHas('artwork', $own)->where('status', ArtworkQuestion::PENDING)->count(),
        ]);
    }

    public function reply(Request $request, Review $review)
    {
        $data = $request->validate(['reply' => ['required', 'string', 'min:2', 'max:1000']]);
        $this->desk->reply($review, $request->user(), $data['reply']);

        return back()->with('success', __('Reply saved. It shows under the review.'));
    }

    public function answer(Request $request, ArtworkQuestion $question)
    {
        $data = $request->validate(['answer' => ['required', 'string', 'min:2', 'max:1000']]);
        $this->desk->answer($question, $request->user(), $data['answer']);

        return back()->with('success', __('Answer saved. It shows on the artwork page.'));
    }

    public function setAside(Request $request, ArtworkQuestion $question)
    {
        $this->desk->hideQuestion($question, $request->user(), 'Not about the artwork (artist)', true);

        return back()->with('success', __('Question set aside. It is not shown.'));
    }

    private function review(Review $r): array
    {
        return [
            'id' => $r->id,
            'rating' => $r->rating,
            'title' => $r->title,
            'body' => $r->body,
            'name' => ArtworkController::shortName($r->user?->name),
            'reply' => $r->artist_reply,
            'photos' => $r->photoUrls(),
            'at' => $r->created_at->toIso8601String(),
            'artwork' => $this->artwork($r->artwork),
        ];
    }

    private function question(ArtworkQuestion $q): array
    {
        return [
            'id' => $q->id,
            'status' => $q->status,
            'question' => $q->question,
            'answer' => $q->answer,
            'name' => ArtworkController::shortName($q->user?->name),
            'at' => $q->created_at->toIso8601String(),
            'artwork' => $this->artwork($q->artwork),
        ];
    }

    private function artwork($a): ?array
    {
        return $a ? ['title' => $a->translated('title'), 'url' => $a->trashed() ? null : $a->publicUrl(false), 'image_url' => $a->imageUrl('thumb')] : null;
    }
}
