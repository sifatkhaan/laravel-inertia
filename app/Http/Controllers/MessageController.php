<?php

namespace App\Http\Controllers;

use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Notifications\DealUpdate;
use App\Services\Messenger;
use App\Support\Seo;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Messages between customers and artists (step 3.9). The same conversations are shown on the customer's side
 * (/messages) and in the artist panel (/artist/messages); each side only ever gets the masked text.
 */
class MessageController extends Controller
{
    /** Messages shown in a thread (the latest ones). */
    public const THREAD = 100;

    public function __construct(private Messenger $messenger) {}

    public function index(Request $request)
    {
        return inertia('Messages/Index', $this->list($request, false))
            ->withViewData('seo', Seo::make(['title' => __('Messages'), 'noindex' => true]));
    }

    public function show(Request $request, int $conversation)
    {
        $c = Conversation::where('user_id', $request->user()->id)->find($conversation);
        if (!$c) {
            // A conversation about this person's own artwork (they are the artist in it): open it where artists read.
            $artistId = $request->user()->artistProfile?->id;
            abort_unless($artistId && Conversation::where('artist_profile_id', $artistId)->whereKey($conversation)->exists(), 404);

            return redirect()->route('artist.messages.show', $conversation);
        }

        return inertia('Messages/Thread', $this->thread($request, $c, false))
            ->withViewData('seo', Seo::make(['title' => __('Messages'), 'noindex' => true]));
    }

    /** A customer starts (or continues) a conversation from an artwork or an artist's page. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'artwork_id' => ['nullable', 'integer', 'required_without:artist'],
            'artist' => ['nullable', 'string', 'max:120', 'required_without:artwork_id'],
            'body' => ['required', 'string', 'max:' . Messenger::MAX_LENGTH],
        ]);
        $artwork = isset($data['artwork_id']) ? Artwork::published()->with('artist')->findOrFail($data['artwork_id']) : null;
        $artist = $artwork?->artist ?? ArtistProfile::where('slug', $data['artist'])->firstOrFail();
        $c = $this->messenger->start($request->user(), $artist, $artwork, $data['body']);

        return redirect()->route('messages.show', $c->id)->with('success', __('Message sent.'));
    }

    public function reply(Request $request, int $conversation)
    {
        $c = Conversation::where('user_id', $request->user()->id)->findOrFail($conversation);
        $data = $request->validate(['body' => ['required', 'string', 'max:' . Messenger::MAX_LENGTH]]);
        $this->messenger->send($c, $request->user(), $data['body']);

        return back();
    }

    public function artistIndex(Request $request)
    {
        return inertia('ArtistPanel/Messages/Index', $this->list($request, true));
    }

    public function artistShow(Request $request, int $conversation)
    {
        $c = Conversation::where('artist_profile_id', $this->artistId($request))->findOrFail($conversation);

        return inertia('ArtistPanel/Messages/Thread', $this->thread($request, $c, true));
    }

    public function artistReply(Request $request, int $conversation)
    {
        $c = Conversation::where('artist_profile_id', $this->artistId($request))->findOrFail($conversation);
        $data = $request->validate(['body' => ['required', 'string', 'max:' . Messenger::MAX_LENGTH]]);
        $this->messenger->send($c, $request->user(), $data['body']);

        return back();
    }

    private function artistId(Request $request): int
    {
        return $request->attributes->get('artistProfile')->id;
    }

    private function list(Request $request, bool $asArtist): array
    {
        $user = $request->user();
        $page = Conversation::query()
            ->when($asArtist, fn ($q) => $q->where('artist_profile_id', $this->artistId($request)), fn ($q) => $q->where('user_id', $user->id))
            ->whereNotNull('last_message_at')
            ->with(['artist.media', 'artist.user.media', 'customer:id,name', 'artwork.media',
                'messages' => fn ($q) => $q->latest('id')->limit(1)])
            ->latest('last_message_at')->paginate(20)->withQueryString();

        return [
            'conversations' => $page->through(fn (Conversation $c) => [
                'id' => $c->id,
                'name' => $asArtist ? DealUpdate::shortName($c->customer?->name) : $c->artist?->display_name,
                'photo' => $asArtist ? null : ($c->artist?->publicPhotoUrl() ?? $c->artist?->user?->avatarUrl()),
                'artwork' => $c->artwork?->translated('title'),
                'last' => Str::limit($this->lastOf($c), 90),
                'at' => $c->last_message_at?->toIso8601String(),
                'unread' => $asArtist
                    ? (!$c->artist_read_at || $c->artist_read_at->lt($c->last_message_at))
                    : (!$c->customer_read_at || $c->customer_read_at->lt($c->last_message_at)),
            ]),
        ];
    }

    private function lastOf(Conversation $c): string
    {
        return $c->messages->first()?->masked_body ?? '';
    }

    private function thread(Request $request, Conversation $c, bool $asArtist): array
    {
        $user = $request->user();
        $this->messenger->markRead($c, $user);
        $messages = $c->messages()->latest('id')->limit(self::THREAD)->get()->reverse()->values();
        $artwork = $c->artwork;

        return [
            'conversation' => [
                'id' => $c->id,
                'name' => $asArtist ? DealUpdate::shortName($c->customer?->name) : $c->artist?->display_name,
                'artist_url' => $asArtist ? null : ($c->artist ? route('artists.show', $c->artist->slug, false) : null),
                'artwork' => $artwork ? [
                    'title' => $artwork->translated('title'),
                    'url' => Artwork::published()->whereKey($artwork->id)->exists() ? $artwork->publicUrl(false) : null,
                    'image_url' => $artwork->imageUrl('thumb'),
                ] : null,
            ],
            'messages' => $messages->map(fn (Message $m) => [
                'id' => $m->id,
                'mine' => (int) $m->sender_id === (int) $user->id,
                'body' => $m->masked_body,
                // Only the sender is told their message was changed, so they know what the other side sees.
                'hidden' => (int) $m->sender_id === (int) $user->id && $m->was_flagged,
                'at' => $m->created_at->toIso8601String(),
            ]),
            'more' => $c->messages()->count() > self::THREAD,
            'maxLength' => Messenger::MAX_LENGTH,
        ];
    }
}
