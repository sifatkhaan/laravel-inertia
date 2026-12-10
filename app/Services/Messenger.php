<?php

namespace App\Services;

use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Notifications\DealUpdate;
use App\Support\ContactMask;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Messages between a customer and an artist (step 3.9). Customers start a conversation from an artwork or
 * an artist's page; artists answer, they can't write to people who never wrote to them. Phone numbers,
 * emails, links and outside payment are hidden from the other side and flagged for the team; the sender's
 * account counts each flagged message.
 */
class Messenger
{
    public const MAX_LENGTH = 2000;

    /** Flagged messages after which an account is marked for the team to look at. */
    public const MARK_AFTER = 3;

    public function start(User $customer, ArtistProfile $artist, ?Artwork $artwork, string $body): Conversation
    {
        if (!$artist->isApproved()) {
            throw ValidationException::withMessages(['body' => __('This artist can\'t receive messages right now.')]);
        }
        if ((int) $artist->user_id === (int) $customer->id) {
            throw ValidationException::withMessages(['body' => __('You can\'t send a message to yourself.')]);
        }
        $conversation = Conversation::firstOrCreate(
            ['user_id' => $customer->id, 'artist_profile_id' => $artist->id],
            ['artwork_id' => $artwork?->id],
        );
        if ($artwork && $conversation->artwork_id !== $artwork->id) {
            $conversation->update(['artwork_id' => $artwork->id]); // the latest artwork they talk about
        }
        $this->send($conversation, $customer, $body);

        return $conversation;
    }

    public function send(Conversation $conversation, User $sender, string $body): Message
    {
        $asCustomer = $conversation->isCustomer($sender);
        abort_unless($asCustomer || $conversation->isArtist($sender), 404);

        $body = trim(preg_replace("/\r\n?/", "\n", $body));
        if ($body === '' || mb_strlen($body) > self::MAX_LENGTH) {
            throw ValidationException::withMessages(['body' => __('Write a message of up to :max characters.', ['max' => self::MAX_LENGTH])]);
        }
        $masked = ContactMask::apply($body);

        [$message, $notify] = DB::transaction(function () use ($conversation, $sender, $body, $masked, $asCustomer) {
            $c = Conversation::whereKey($conversation->id)->lockForUpdate()->firstOrFail();
            // Email the other side only when this is the first message they haven't read yet.
            $theirRead = $asCustomer ? $c->artist_read_at : $c->customer_read_at;
            $notify = !$c->last_message_at || ($theirRead && $theirRead->gte($c->last_message_at));

            $message = $c->messages()->create([
                'sender_id' => $sender->id,
                'body' => $body,
                'masked_body' => $masked['text'],
                'was_flagged' => $masked['flagged'],
            ]);
            $c->forceFill(['last_message_at' => $message->created_at, ($asCustomer ? 'customer_read_at' : 'artist_read_at') => $message->created_at])->save();
            if ($masked['flagged']) {
                User::whereKey($sender->id)->increment('contact_flags');
            }

            return [$message, $notify];
        });

        if ($notify) {
            $to = $asCustomer ? $conversation->artist->user : $conversation->customer;
            $to?->notify(new DealUpdate(DealUpdate::MESSAGE, $conversation));
        }

        return $message;
    }

    public function markRead(Conversation $conversation, User $reader): void
    {
        $column = $conversation->isCustomer($reader) ? 'customer_read_at' : 'artist_read_at';
        $conversation->forceFill([$column => now()])->save();
    }

    /**
     * Unread conversations where this person is the customer (the shop's "Messages" link). Messages about an
     * artist's own work are counted apart (artistUnreadCount) and read in the artist dashboard.
     */
    public static function unreadCount(User $user): int
    {
        return Conversation::query()->whereNotNull('last_message_at')->where('user_id', $user->id)
            ->where(fn ($q) => $q->whereNull('customer_read_at')->orWhereColumn('customer_read_at', '<', 'last_message_at'))
            ->count();
    }

    /** Unread conversations about this artist's work. */
    public static function artistUnreadCount(int $artistId): int
    {
        return Conversation::query()->whereNotNull('last_message_at')->where('artist_profile_id', $artistId)
            ->where(fn ($q) => $q->whereNull('artist_read_at')->orWhereColumn('artist_read_at', '<', 'last_message_at'))
            ->count();
    }
}
